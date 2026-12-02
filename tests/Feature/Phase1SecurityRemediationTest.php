<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\ApiToken;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApproval;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\PayrollRecord;
use App\Services\BackupIntegrityService;
use App\Services\DocumentStorageService;
use App\Services\EmployeeImportService;
use App\Services\EncryptionAtRestService;
use App\Services\FileSignatureValidator;
use App\Services\WorkflowService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class Phase1SecurityRemediationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_csp_nonces_safe_json_and_user_dom_projection_protect_against_xss_and_session_leak(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::lower(Str::random(5));

        $xssRank = AcademicRank::create([
            'rank_code' => 'XSS_RANK_'.Str::upper($suffix),
            'rank_name_ar' => 'رتبة </script><script>alert("xss")</script> '.$suffix,
            'rank_order' => 99,
        ]);

        $targetUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $targetUser->forceFill([
            'active_session_id' => hash('sha256', 'secret-session-lock-'.$suffix),
            'last_login_ip' => '10.20.30.40',
            'last_user_agent' => 'SecretBrowserAgent/9.9',
        ])->save();

        // 1. فحص ترويسة CSP الصارمة + وسم meta للـ nonce على الشاشات
        $usersResp = $this->get(route('users.index'));
        $usersResp->assertStatus(200);

        $csp = (string) $usersResp->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+'/", $csp);
        $this->assertMatchesRegularExpression("/script-src-elem 'self' 'nonce-[A-Za-z0-9+\/=]+'/", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringNotContainsString("script-src-elem 'self' 'unsafe-inline'", $csp);

        preg_match("/'nonce-([^']+)'/", $csp, $nonceMatch);
        $cspNonce = $nonceMatch[1] ?? '';
        $this->assertNotSame('', $cspNonce);

        $usersHtml = $usersResp->getContent();
        $this->assertStringContainsString('<meta name="csp-nonce" content="'.$cspNonce.'">', $usersHtml);
        $this->assertStringContainsString('<script nonce="'.$cspNonce.'">', $usersHtml);

        // 2. التحقق من أن data-user لا يحتوي active_session_id أو last_login_ip أو last_user_agent أو password_hash
        $this->assertStringNotContainsString('active_session_id', $usersHtml);
        $this->assertStringNotContainsString('10.20.30.40', $usersHtml);
        $this->assertStringNotContainsString('SecretBrowserAgent/9.9', $usersHtml);
        $this->assertStringNotContainsString('onsubmit="return confirm(', $usersHtml);

        // 3. التحقق من تهريب </script> داخل JSON الخاص برسومات المصفوفات (_star1_scripts)
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        AcademicRankHistory::where('employee_id', $emp->employee_id)
            ->update(['academic_rank_id' => $xssRank->academic_rank_id]);

        $reportsResp = $this->get(route('reports.index', ['type' => 'matrices', 'matrix' => 'star1']));
        $reportsResp->assertStatus(200);
        $this->assertStringNotContainsString('</script><script>alert("xss")</script>', $reportsResp->getContent());
    }

    public function test_db_audit_trigger_and_audit_log_output_redact_secrets_hashes_and_pii(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::lower(Str::random(6));

        $createdUser = AppUser::create([
            'username' => 'trig_user_'.$suffix,
            'password_hash' => Hash::make('StrongPass123!'),
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'active_session_id' => hash('sha256', 'raw-session-token-'.$suffix),
            'is_active' => true,
        ]);

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'national_id' => '9988776655',
            'phone_number' => '774455667',
        ]);

        $cr = ChangeRequest::create([
            'employee_id' => $emp->employee_id,
            'requested_by_user_id' => $admin->user_id,
            'request_type' => 'modification',
            'change_category' => 'personal_data',
            'competent_authority' => 'system_admin',
            'target_table' => 'employees',
            'requested_values' => [
                'phone_number' => '771122334',
                'national_id_hash' => 'deadbeefhash',
                'password_hash' => '$2y$12$secret',
            ],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        if (DB::getDriverName() === 'pgsql') {
            $userTriggerRow = DB::table('audit_logs')
                ->where('action_code', 'DB_INSERT')
                ->where('entity_name', 'app_users')
                ->where('entity_id', $createdUser->user_id)
                ->latest('occurred_at')
                ->first();

            $this->assertNotNull($userTriggerRow);
            $decodedUserNew = json_decode((string) $userTriggerRow->new_values, true);
            $this->assertArrayNotHasKey('password_hash', $decodedUserNew);
            $this->assertArrayNotHasKey('active_session_id', $decodedUserNew);

            $empTriggerRow = DB::table('audit_logs')
                ->where('action_code', 'DB_INSERT')
                ->where('entity_name', 'employees')
                ->where('entity_id', $emp->employee_id)
                ->latest('occurred_at')
                ->first();

            $this->assertNotNull($empTriggerRow);
            $decodedEmpNew = json_decode((string) $empTriggerRow->new_values, true);
            $this->assertArrayNotHasKey('national_id_hash', $decodedEmpNew);
            $this->assertArrayNotHasKey('phone_number_hash', $decodedEmpNew);

            $crTriggerRow = DB::table('audit_logs')
                ->where('action_code', 'DB_INSERT')
                ->where('entity_name', 'change_requests')
                ->where('entity_id', $cr->request_id)
                ->latest('occurred_at')
                ->first();

            $this->assertNotNull($crTriggerRow);
            $decodedCrNew = json_decode((string) $crTriggerRow->new_values, true);
            $this->assertSame('[REDACTED]', $decodedCrNew['requested_values']['phone_number'] ?? null);
            $this->assertSame('[HASHED]', $decodedCrNew['requested_values']['national_id_hash'] ?? null);
            $this->assertSame('[REDACTED]', $decodedCrNew['requested_values']['password_hash'] ?? null);
        }

        // التحقق من تنقيح المخرجات في AuditLog::payloadMeta و AuditLog::toArray و AuditLogController
        $rawLegacyLog = AuditLog::create([
            'user_id' => $admin->user_id,
            'action_code' => 'LEGACY_LEAK_CHECK',
            'entity_name' => 'app_users',
            'entity_id' => $createdUser->user_id,
            'occurred_at' => now(),
            'old_values' => [
                'password_hash' => '$2y$12$leakedhash',
                'active_session_id' => 'leaked-session-id',
                'requested_values' => [
                    'phone_number' => '779988776',
                    'national_id_hash' => 'leaked-nid-hash',
                ],
            ],
            'new_values' => [
                'token_hash' => 'leaked-token-hash',
                'app_key' => 'base64:leakedkey',
            ],
        ]);

        $meta = $rawLegacyLog->fresh()->payloadMeta();
        $this->assertSame('[REDACTED]', $meta['old']['password_hash'] ?? null);
        $this->assertSame('[REDACTED]', $meta['old']['active_session_id'] ?? null);
        $this->assertSame('[HASHED]', $meta['old']['requested_values']['national_id_hash'] ?? null);
        $this->assertStringNotContainsString('779988776', (string) json_encode($meta));
        $this->assertSame('[REDACTED]', $meta['new']['token_hash'] ?? null);
        $this->assertSame('[REDACTED]', $meta['new']['app_key'] ?? null);

        $ajaxResp = $this->get(route('audit_logs.index', ['action_code' => 'LEGACY_LEAK_CHECK', 'ajax' => 1]), [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $ajaxResp->assertStatus(200);
        $htmlPayload = (string) ($ajaxResp->json('html') ?? '');
        $this->assertStringNotContainsString('leakedhash', $htmlPayload);
        $this->assertStringNotContainsString('leaked-session-id', $htmlPayload);
        $this->assertStringNotContainsString('leaked-token-hash', $htmlPayload);
        $this->assertStringNotContainsString('base64:leakedkey', $htmlPayload);
    }

    public function test_quick_login_is_gated_by_config_blocks_super_admin_and_is_throttled(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $this->post(route('logout'));

        // معطل افتراضياً
        config(['app.allow_quick_login' => false]);
        $this->post(route('login.quick_role'), [
            'target' => 'role:FACULTY_ADMIN',
        ])->assertStatus(404);

        // عند التفعيل في التطوير: يمنع SUPER_ADMIN سواء عبر role: أو user:
        config(['app.allow_quick_login' => true]);
        $this->post(route('login.quick_role'), [
            'target' => 'role:SUPER_ADMIN',
        ])->assertStatus(403);

        $this->post(route('login.quick_role'), [
            'target' => 'user:'.$admin->user_id,
        ])->assertStatus(403);

        // تقييد المعدل throttle:login على quick-role
        $target = 'user:'.Str::uuid();
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('login.quick_role'), [
                'target' => $target,
            ])->assertStatus(302);
        }

        $this->post(route('login.quick_role'), [
            'target' => $target,
        ])->assertStatus(429);
    }

    public function test_ip_spray_rate_limiting_account_throttling_and_alerts_scan_authorization(): void
    {
        // 1. دلو رش كلمات المرور على مستوى IP في login (20 محاولة/دقيقة عبر أسماء مستخدمين مختلفة)
        $sprayIp = '10.99.0.1';
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $sprayIp])
                ->post(route('login.post'), [
                    'username' => 'spray_web_'.$i.'_'.Str::random(4),
                    'password' => 'WrongPass123',
                ])->assertStatus(302);
        }

        $this->withServerVariables(['REMOTE_ADDR' => $sprayIp])
            ->post(route('login.post'), [
                'username' => 'spray_web_overflow_'.Str::random(4),
                'password' => 'WrongPass123',
            ])->assertStatus(429);

        // 2. دلو رش كلمات المرور على مستوى IP في api-token (20 محاولة/دقيقة)
        $apiSprayIp = '10.99.0.2';
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $apiSprayIp])
                ->postJson('/api/v1/auth/token', [
                    'username' => 'spray_api_'.$i.'_'.Str::random(4),
                    'password' => 'WrongPass123',
                ])->assertStatus(401);
        }

        $this->withServerVariables(['REMOTE_ADDR' => $apiSprayIp])
            ->postJson('/api/v1/auth/token', [
                'username' => 'spray_api_overflow_'.Str::random(4),
                'password' => 'WrongPass123',
            ])->assertStatus(429);

        // 3. منع alerts.scan عن EMPLOYEE_SELF وعن من يفتقد صلاحية dashboard.view
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $emp);
        $this->actingAsAppUser($selfUser);
        $this->postJson(route('alerts.scan'))->assertStatus(403);

        $noDashRole = AppRole::create([
            'role_name' => 'موظف أرشفة بدون لوحة '.Str::random(4),
            'role_code' => 'NO_DASH_'.Str::upper(Str::random(5)),
            'default_scope_level' => 'faculty',
            'allowed_staff_types' => ['academic'],
        ]);
        $empViewPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $noDashRole->permissions()->sync([$empViewPerm->permission_id]);

        $noDashUser = $this->createScopedUser('faculty', $noDashRole->role_code, $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($noDashUser);
        $this->postJson(route('alerts.scan'))->assertStatus(403);

        // 4. تقييد معدل عمليات الأمان على /account/tokens (10 محاولات/دقيقة)
        $accountIp = '10.99.0.3';
        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $accountIp])
                ->post(route('account.tokens.store'), [
                    'token_name' => 'RateCheck '.$i,
                    'abilities' => 'read',
                    'expires_days' => 30,
                ])->assertRedirect(route('account.show'));
        }

        $this->withServerVariables(['REMOTE_ADDR' => $accountIp])
            ->post(route('account.tokens.store'), [
                'token_name' => 'RateCheck Overflow',
                'abilities' => 'read',
                'expires_days' => 30,
            ])->assertStatus(429);
    }

    public function test_workflow_resubmit_encryption_filtering_stage_enforcement_and_delete_blocks(): void
    {
        Storage::fake('local');

        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'dual');

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $hrManager = $this->createScopedUser('university', 'HR_MANAGER', null, null, 'all');

        // 1. غير مدير النظام لا يمكنه تمرير competent_authority = system_admin لتخطي مرحلة الجامعة
        $this->actingAsAppUser($facultyAdmin);
        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'change_category' => 'personal_data',
            'competent_authority' => 'system_admin',
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '775554443'],
        ])->assertSessionHasErrors('competent_authority');

        $token = $this->postJson('/api/v1/auth/token', [
            'username' => $facultyAdmin->username,
            'password' => 'secret123',
            'abilities' => 'read,write',
            'expires_days' => 7,
        ])->assertStatus(201)->json('token');

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/v1/change-requests', [
                'employee_id' => $emp->employee_id,
                'change_category' => 'personal_data',
                'competent_authority' => 'system_admin',
                'target_table' => 'employees',
                'requested_values' => ['phone_number' => '775554443'],
            ])->assertStatus(422);

        $serviceRejectedSystemAdmin = false;
        try {
            WorkflowService::submitChangeRequest(
                $facultyAdmin,
                $emp,
                'personal_data',
                ['phone_number' => '775554443'],
                'employees',
                null,
                null,
                null,
                'modification',
                'system_admin'
            );
        } catch (\InvalidArgumentException) {
            $serviceRejectedSystemAdmin = true;
        }
        $this->assertTrue($serviceRejectedSystemAdmin);

        $derivedCr = WorkflowService::submitChangeRequest(
            $facultyAdmin,
            $emp,
            'personal_data',
            ['phone_number' => '775554443'],
            'employees'
        );
        $this->assertNotSame('system_admin', $derivedCr->competent_authority);

        // 2. إعادة إرسال طلب بـ target_table فارغ يجب أن تصفي الحقول غير المصرح بها وتُشفر PII
        $nullTableCr = ChangeRequest::create([
            'employee_id' => $emp->employee_id,
            'requested_by_user_id' => $facultyAdmin->user_id,
            'request_type' => 'modification',
            'change_category' => 'personal_data',
            'competent_authority' => 'academic_affairs',
            'target_table' => null,
            'requested_values' => ['phone_number' => '770001111'],
            'status' => 'in_review',
            'submitted_at' => now(),
        ]);
        ChangeRequestApproval::create([
            'request_id' => $nullTableCr->request_id,
            'approval_level' => 'university',
            'approver_user_id' => $hrManager->user_id,
            'action' => 'revision_requested',
            'notes' => 'تعديل مطلوب',
            'acted_at' => now(),
        ]);

        $resubmitted = WorkflowService::resubmitChangeRequest($nullTableCr, $facultyAdmin, [
            'phone_number' => '776665554',
            'is_active_record' => false,
            'employee_number' => 'HIJACK-999',
            'nested_payload' => ['evil' => true],
            'arbitrary_evil_key' => 'hacked',
        ], 'إعادة إرسال مصفاة');

        $this->assertArrayNotHasKey('is_active_record', $resubmitted->requested_values);
        $this->assertArrayNotHasKey('employee_number', $resubmitted->requested_values);
        $this->assertArrayNotHasKey('nested_payload', $resubmitted->requested_values);
        $this->assertArrayNotHasKey('arbitrary_evil_key', $resubmitted->requested_values);
        $this->assertStringStartsWith(
            EncryptionAtRestService::STRING_PREFIX,
            (string) ($resubmitted->requested_values['phone_number'] ?? '')
        );
        $this->assertSame(
            '776665554',
            EncryptionAtRestService::decryptString((string) $resubmitted->requested_values['phone_number'], 'pii')
        );

        // 3. إغلاق مسارات الحذف المباشر السبعة أمام المستخدمين الخاضعين لسير العمل (403)
        HourlyContractor::firstOrCreate(
            ['employee_id' => $emp->employee_id],
            ['contract_start_date' => '2026-01-01', 'weekly_hours' => 8]
        );
        $contract = ContractorContract::create([
            'employee_id' => $emp->employee_id,
            'wage_system' => 'hourly',
            'contract_start_date' => '2026-01-01',
        ]);
        $qual = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'is_highest_qualification' => true,
        ]);
        $doc = DocumentStorageService::storeEmployeeDocument($emp, $this->fakePdf('del_guard.pdf'), [
            'document_title' => 'وثيقة محمية',
        ]);
        $unitAssign = EmployeeUnitAssignment::where('employee_id', $emp->employee_id)->firstOrFail();
        $rankHist = AcademicRankHistory::where('employee_id', $emp->employee_id)->firstOrFail();
        $empRecord = EmploymentRecord::where('employee_id', $emp->employee_id)->firstOrFail();
        $payroll = PayrollRecord::where('employee_id', $emp->employee_id)->firstOrFail();

        $this->actingAsAppUser($facultyAdmin);
        $this->delete(route('employees.qualifications.destroy', [$emp->employee_id, $qual->qualification_id]))->assertStatus(403);
        $this->delete(route('employees.documents.destroy', [$emp->employee_id, $doc->document_id]))->assertStatus(403);
        $this->delete(route('employees.units.destroy', [$emp->employee_id, $unitAssign->unit_assignment_id]))->assertStatus(403);
        $this->delete(route('employees.ranks.destroy', [$emp->employee_id, $rankHist->rank_history_id]))->assertStatus(403);
        $this->delete(route('employees.assignments.destroy', [$emp->employee_id, $empRecord->employment_record_id]))->assertStatus(403);

        $this->actingAsAppUser($hrManager);
        $this->delete(route('employees.contracts.destroy', [$emp->employee_id, $contract->contract_id]))->assertStatus(403);
        $this->delete(route('employees.payrolls.destroy', [$emp->employee_id, $payroll->payroll_id]))->assertStatus(403);
    }

    public function test_rbac_containment_protects_university_admin_roles_cross_unit_self_users_and_rotates_sessions(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        // 1. دور مخصص على مستوى الجامعة لا يكتسب isUniversityAdmin أو hasGlobalUnrestrictedAccess
        $customUnivRole = AppRole::create([
            'role_name' => 'مراجع جامعة مخصص '.$suffix,
            'role_code' => 'CUSTOM_UNIV_'.$suffix,
            'default_scope_level' => 'university',
            'allowed_staff_types' => ['all'],
        ]);
        $customUnivUser = $this->createScopedUser('university', $customUnivRole->role_code, null, null, 'all');
        $this->assertFalse($customUnivUser->isUniversityAdmin());
        $this->assertFalse($customUnivUser->hasGlobalUnrestrictedAccess());

        // 2. مستخدم جامعة مفوض لا يستطيع إنشاء/تعديل/حذف أو إسناد UNIVERSITY_ADMIN_ROLES
        $delegatedPerms = AppPermission::whereIn('permission_code', [
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
        ])->pluck('permission_code')->all();

        $delegatedUnivManager = $this->createScopedUser(
            'university',
            $customUnivRole->role_code,
            null,
            null,
            'all',
            $delegatedPerms
        );
        $this->actingAsAppUser($delegatedUnivManager);

        $this->post(route('users.roles.store'), [
            'role_name' => 'انتحال أدمن جامعة '.$suffix,
            'role_code' => 'UNIVERSITY_ADMIN',
            'default_scope_level' => 'university',
        ])->assertStatus(403);

        $editableRole = AppRole::create([
            'role_name' => 'دور فرعي '.$suffix,
            'role_code' => 'SUB_ROLE_'.$suffix,
            'default_scope_level' => 'faculty',
            'allowed_staff_types' => ['academic'],
        ]);

        $this->put(route('users.roles.update', $editableRole->role_id), [
            'role_name' => 'محاولة ترقية إلى مدير جامعة',
            'role_code' => 'HR_DIRECTOR',
            'default_scope_level' => 'university',
        ])->assertStatus(403);

        $seededUnivAdminRole = AppRole::firstOrCreate(
            ['role_code' => 'UNIVERSITY_ADMIN'],
            ['role_name' => 'مدير الجامعة', 'default_scope_level' => 'university', 'allowed_staff_types' => ['all']]
        );
        $this->delete(route('users.roles.destroy', $seededUnivAdminRole->role_id))->assertStatus(403);

        // 3. مدير الكلية أ لا يستطيع إدارة مستخدم EMPLOYEE_SELF في الكلية ب ولا ربط employee_id من الكلية ب
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');
        $selfUserB = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptB1']->organizational_unit_id, $empB);
        $unlinkedEmpB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');
        $facultyAdminA = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            $delegatedPerms
        );
        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();

        $this->actingAsAppUser($facultyAdminA);

        $this->post(route('users.store'), [
            'username' => 'bind_cross_emp_'.Str::lower($suffix),
            'password' => 'StrongPass123',
            'scope_level' => 'self',
            'role_ids' => [$selfRole->role_id],
            'employee_id' => $unlinkedEmpB->employee_id,
            'is_active' => 1,
        ])->assertStatus(403);

        $this->put(route('users.update', $selfUserB->user_id), [
            'username' => $selfUserB->username,
            'scope_level' => 'self',
            'role_ids' => [$selfRole->role_id],
            'is_active' => 1,
        ])->assertStatus(403);

        $this->post(route('users.direct_permissions.update', $selfUserB->user_id), [
            'permissions' => [],
        ])->assertStatus(403);

        $this->post(route('users.toggle', $selfUserB->user_id))->assertStatus(403);
        $this->delete(route('users.destroy', $selfUserB->user_id))->assertStatus(403);

        // 4. تحديث الصلاحيات المباشرة يدور active_session_id ويحذف رموز API للمستخدم المستهدف
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $targetUserA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, $empA);
        $initialSessionHash = hash('sha256', 'initial-active-session-'.$suffix);
        $targetUserA->forceFill(['active_session_id' => $initialSessionHash])->save();

        ApiToken::create([
            'user_id' => $targetUserA->user_id,
            'token_name' => 'Should Be Revoked',
            'token_hash' => hash_hmac('sha256', 'tok_'.$suffix, (string) config('app.key')),
            'abilities' => 'read,write',
            'expires_at' => now()->addDays(10),
        ]);

        $this->actingAsSuperAdmin();
        $empViewPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $this->post(route('users.direct_permissions.update', $targetUserA->user_id), [
            'permissions' => [$empViewPerm->permission_id],
        ])->assertRedirect();

        $this->assertNotSame($initialSessionHash, $targetUserA->fresh()->active_session_id);
        $this->assertDatabaseMissing('api_tokens', ['user_id' => $targetUserA->user_id]);
    }

    public function test_api_token_bounded_expiry_hmac_enforcement_and_failed_login_audit(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        // 1. رفض expires_days خارج النطاق (0، null، 366) عبر API والويب
        $this->postJson('/api/v1/auth/token', [
            'username' => $facultyAdmin->username,
            'password' => 'secret123',
            'expires_days' => 0,
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/token', [
            'username' => $facultyAdmin->username,
            'password' => 'secret123',
            'expires_days' => null,
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/token', [
            'username' => $facultyAdmin->username,
            'password' => 'secret123',
            'expires_days' => 366,
        ])->assertStatus(422);

        $this->actingAsAppUser($facultyAdmin);
        $this->post(route('account.tokens.store'), [
            'token_name' => 'Bad Zero Expiry',
            'abilities' => 'read',
            'expires_days' => 0,
        ])->assertSessionHasErrors('expires_days');

        $this->post(route('account.tokens.store'), [
            'token_name' => 'Bad Over Expiry',
            'abilities' => 'read',
            'expires_days' => 366,
        ])->assertSessionHasErrors('expires_days');

        // 2. تسجيل LOGIN_FAILED عند فشل مصادقة API Token
        $badUsername = 'api_fail_'.Str::lower(Str::random(6));
        $this->postJson('/api/v1/auth/token', [
            'username' => $badUsername,
            'password' => 'wrong-secret',
        ])->assertStatus(401);

        $failedAudit = AuditLog::where('action_code', 'LOGIN_FAILED')
            ->latest('occurred_at')
            ->first();
        $this->assertNotNull($failedAudit);
        $this->assertSame($badUsername, $failedAudit->new_values['attempted_username'] ?? null);
        $this->assertSame('api_v1', $failedAudit->new_values['channel'] ?? null);

        // 3. رفض الرموز غير المملحة القديمة (SHA-256)
        $legacyPlain = 'legacy_unsalted_'.Str::random(32);
        ApiToken::create([
            'user_id' => $facultyAdmin->user_id,
            'token_name' => 'Legacy Sha256',
            'token_hash' => hash('sha256', $legacyPlain),
            'abilities' => 'read',
            'expires_at' => now()->addDays(5),
        ]);
        $this->withHeaders(['Authorization' => 'Bearer '.$legacyPlain])
            ->getJson('/api/v1/me')
            ->assertStatus(401);

        // 4. إعادة فحص canIssueWriteToken في EnsureApiHasPermission عند سحب صلاحية الكتابة
        $writePlain = 'write_tok_'.Str::random(32);
        ApiToken::create([
            'user_id' => $facultyAdmin->user_id,
            'token_name' => 'Active Write Token',
            'token_hash' => hash_hmac('sha256', $writePlain, (string) config('app.key')),
            'abilities' => 'read,write',
            'expires_at' => now()->addDays(5),
        ]);

        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();
        $decisionCreatePerm = AppPermission::where('permission_code', 'decisions.create')->firstOrFail();
        $facultyAdmin->forceFill(['scope_level' => 'self', 'scope_unit_id' => null])->save();
        $facultyAdmin->roles()->sync([$selfRole->role_id]);
        $facultyAdmin->directPermissions()->sync([$decisionCreatePerm->permission_id]);

        $this->withHeaders(['Authorization' => 'Bearer '.$writePlain])
            ->postJson('/api/v1/decisions', [])
            ->assertStatus(403);
    }

    public function test_upload_hardening_csv_sanitization_and_confidential_preview_headers(): void
    {
        Storage::fake('local');

        $admin = $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $xlsxService = app(XlsxSpreadsheetService::class);

        // 1. رفض مرجع عمود يتجاوز الحد (ZZZZZ1) ورفض DOCTYPE/ENTITY في XLSX ورفض .xlsm/vbaProject.bin
        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        $badColXlsx = $tmpDir.'/bad_col_'.Str::random(6).'.xlsx';
        $baseXlsx = $xlsxService->generateXlsx(['الاسم'], [['موظف']], 'Sheet1');
        copy($baseXlsx, $badColXlsx);
        @unlink($baseXlsx);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($badColXlsx) === true);
        $zip->addFromString(
            'xl/worksheets/sheet1.xml',
            '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="ZZZZZ1" t="str"><v>Boom</v></c></row></sheetData></worksheet>'
        );
        $zip->close();

        $badColRejected = false;
        try {
            $xlsxService->parseSpreadsheet($badColXlsx, 'xlsx');
        } catch (\RuntimeException) {
            $badColRejected = true;
        } finally {
            @unlink($badColXlsx);
        }
        $this->assertTrue($badColRejected);

        $xxeXlsx = $tmpDir.'/xxe_'.Str::random(6).'.xlsx';
        $baseXlsx2 = $xlsxService->generateXlsx(['الاسم'], [['موظف']], 'Sheet1');
        copy($baseXlsx2, $xxeXlsx);
        @unlink($baseXlsx2);

        $zipXxe = new ZipArchive;
        $this->assertTrue($zipXxe->open($xxeXlsx) === true);
        $zipXxe->addFromString(
            'xl/worksheets/sheet1.xml',
            '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE foo [<!ENTITY xxe "bad">]><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="str"><v>ok</v></c></row></sheetData></worksheet>'
        );
        $zipXxe->close();

        $xxeRejected = false;
        try {
            $xlsxService->parseSpreadsheet($xxeXlsx, 'xlsx');
        } catch (\RuntimeException) {
            $xxeRejected = true;
        } finally {
            @unlink($xxeXlsx);
        }
        $this->assertTrue($xxeRejected);

        // رفض .xlsm في مستورد الإكسل و vbaProject.bin في FileSignatureValidator
        $macroZipPath = $tmpDir.'/macro_'.Str::random(6).'.xlsx';
        $baseXlsx3 = $xlsxService->generateXlsx(['الاسم'], [['موظف']], 'Sheet1');
        copy($baseXlsx3, $macroZipPath);
        @unlink($baseXlsx3);
        $zipMacro = new ZipArchive;
        $this->assertTrue($zipMacro->open($macroZipPath) === true);
        $zipMacro->addFromString('xl/vbaProject.bin', 'VBA');
        $zipMacro->close();

        try {
            $macroUpload = new UploadedFile(
                $macroZipPath,
                'macros.xlsm',
                'application/vnd.ms-excel.sheet.macroEnabled.12',
                null,
                true
            );
            $this->post(route('employees.import.preview'), [
                'excel_file' => $macroUpload,
                'mode' => 'skip_existing',
            ])->assertSessionHasErrors('excel_file');

            $extSigCheck = FileSignatureValidator::validate($macroUpload, null, ['xlsx']);
            $this->assertFalse($extSigCheck['valid']);
            $vbaSigCheck = FileSignatureValidator::validate($macroUpload, 'xlsx', ['xlsx']);
            $this->assertFalse($vbaSigCheck['valid']);
        } finally {
            @unlink($macroZipPath);
        }

        // رفض ZIP لا يحتوي بنية OOXML
        $plainZipPath = $tmpDir.'/plain_'.Str::random(6).'.xlsx';
        $plainZip = new ZipArchive;
        $this->assertTrue($plainZip->open($plainZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $plainZip->addFromString('hello.txt', 'not an excel workbook');
        $plainZip->close();
        try {
            $fakeXlsx = new UploadedFile($plainZipPath, 'fake.xlsx', 'application/zip', null, true);
            $this->assertFalse(FileSignatureValidator::validate($fakeXlsx, 'xlsx', ['xlsx'])['valid']);
        } finally {
            @unlink($plainZipPath);
        }

        // فحص CSV كامل يرفض <script> بعد البايت 4096
        $csvPayload = "name,code\n".str_repeat("safe_row,100\n", 450)."<script>alert(1)</script>,999\n";
        $badCsv = UploadedFile::fake()->createWithContent('late_xss.csv', $csvPayload);
        $this->assertFalse(FileSignatureValidator::validate($badCsv, 'csv', ['csv'])['valid']);

        // 2. إخفاء التطابق خارج النطاق في analyze وإعادة فحص النطاق في commit
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'employee_number' => 'CROSS-B-'.Str::upper(Str::random(4)),
            'national_id' => 'NAT-B-'.Str::upper(Str::random(4)),
        ]);
        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        $crossXlsx = $xlsxService->generateXlsx(
            ['الرقم الوظيفي', 'الاسم الكامل', 'الرقم الوطني', 'الجنس', 'تصنيف الكادر', 'الكلية / الجهة', 'القسم / الإدارة'],
            [[$empB->employee_number, 'تجربة تقاطع', $empB->national_id, 'ذكر', 'أكاديمي', $org['facultyA']->unit_name_ar, $org['deptA1']->unit_name_ar]]
        );
        try {
            $importService = app(EmployeeImportService::class);
            $preview = $importService->analyze($crossXlsx, 'xlsx', $facultyAdminA, 'skip_existing');
            $this->assertNull($preview['rows'][0]['matched_employee_id']);
            $this->assertSame('error', $preview['rows'][0]['action']);
        } finally {
            @unlink($crossXlsx);
        }

        $scopedCreateXlsx = $xlsxService->generateXlsx(
            ['الرقم الوظيفي', 'الاسم الكامل', 'الجنس', 'تصنيف الكادر', 'الكلية / الجهة', 'القسم / الإدارة'],
            [['IMP-TOCTOU-'.Str::upper(Str::random(4)), 'د. متغير النطاق', 'ذكر', 'أكاديمي', $org['facultyA']->unit_name_ar, $org['deptA1']->unit_name_ar]]
        );
        try {
            $importService = app(EmployeeImportService::class);
            $createPreview = $importService->analyze($scopedCreateXlsx, 'xlsx', $facultyAdminA, 'skip_existing');
            $this->assertSame(1, $createPreview['stats']['valid_create']);

            // تغيير نطاق المستخدم قبل التنفيذ (TOCTOU)
            $facultyAdminA->forceFill(['scope_unit_id' => $org['facultyB']->organizational_unit_id])->save();
            $freshActor = $facultyAdminA->fresh(['roles.permissions', 'directPermissions', 'scopeUnit']);
            $commitRes = $importService->commit($createPreview['token'], $freshActor);
            $this->assertSame(0, $commitRes['created']);
            $this->assertSame(1, $commitRes['skipped']);
        } finally {
            @unlink($scopedCreateXlsx);
        }

        // 3. اتساق التحقق من employee_number في UpdateEmployeeBasicRequest
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $this->actingAsAppUser($admin);
        $this->put(route('employees.update.basic', $empA->employee_id), [
            'full_name_ar' => $empA->full_name_ar,
            'employee_number' => 'EMP/../TRAVERSAL',
            'gender' => 'male',
        ])->assertSessionHasErrors('employee_number');

        // 4. تحييد حقن الصيغ في CSV للأرشيف وترويسات المعاينة السرية والأنواع الخطرة
        $evilDoc = DocumentStorageService::storeEmployeeDocument(
            $empA,
            $this->fakePdf('secret_formula.pdf'),
            [
                'document_title' => '=CMD|"/C calc"!A0',
                'is_confidential' => true,
            ]
        );
        $csvResp = $this->get(route('archive.export', ['format' => 'csv']));
        $csvResp->assertStatus(200);
        $csvBody = $csvResp->streamedContent();
        $this->assertStringContainsString("'=CMD|", $csvBody);

        $secretPdfVer = $evilDoc->currentVersion()->firstOrFail();
        $previewSecret = $this->get(route('archive.preview', $secretPdfVer->document_version_id));
        $previewSecret->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $previewSecret->headers->get('Cache-Control'));
        $this->assertSame('no-cache', (string) $previewSecret->headers->get('Pragma'));

        // مستند بمحتوى HTML مُشفر على القرص رغم mime_type مسجل application/pdf -> يفرض attachment + octet-stream
        $htmlStorageKey = 'archives/'.$empA->employee_id.'/spoofed_'.Str::random(6).'.html';
        $htmlBlob = EncryptionAtRestService::encryptBytes('<html><script>alert(1)</script></html>', 'document');
        Storage::disk('local')->put($htmlStorageKey, $htmlBlob);
        $spoofDoc = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $evilDoc->document_type_id,
            'document_title' => 'محتوى غير مسموح بالعرض المباشر',
            'is_confidential' => true,
        ]);
        $spoofVer = DocumentVersion::create([
            'document_id' => $spoofDoc->document_id,
            'version_number' => 1,
            'storage_key' => $htmlStorageKey,
            'original_file_name' => 'payload.html',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => strlen('<html><script>alert(1)</script></html>'),
            'checksum_sha256' => hash('sha256', '<html><script>alert(1)</script></html>'),
            'uploaded_at' => now(),
            'is_current' => true,
        ]);

        $spoofPreview = $this->get(route('archive.preview', $spoofVer->document_version_id));
        $spoofPreview->assertStatus(200)
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $spoofPreview->headers->get('Content-Disposition'));
    }

    public function test_backup_checksum_fails_closed_without_meta_and_encryption_rejects_empty_app_key(): void
    {
        $backupService = app(BackupIntegrityService::class);
        $backupDir = $backupService->backupDirectory();
        if (! is_dir($backupDir)) {
            mkdir($backupDir, 0775, true);
        }

        $orphanFilename = 'uas_backup_20261202_235959_nometa.zip';
        $orphanPath = $backupDir.DIRECTORY_SEPARATOR.$orphanFilename;
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($orphanPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('manifest.json', '{}');
        $zip->close();
        EncryptionAtRestService::encryptFileInPlace($orphanPath, 'backup');

        try {
            $verify = $backupService->verifyBackupChecksum($orphanFilename);
            $this->assertFalse($verify['valid']);
            $this->assertFalse($verify['checksum_match']);
            $this->assertFalse($verify['hmac_match']);
        } finally {
            @unlink($orphanPath);
        }

        $originalKey = config('app.key');
        try {
            config(['app.key' => '']);
            $this->expectException(\RuntimeException::class);
            EncryptionAtRestService::encryptString('sensitive-value', 'pii');
        } finally {
            config(['app.key' => $originalKey]);
        }
    }
}
