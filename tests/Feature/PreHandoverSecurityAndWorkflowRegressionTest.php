<?php

namespace Tests\Feature;

use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Services\AuditLogService;
use App\Services\EncryptionAtRestService;
use App\Services\StatisticsService;
use App\Services\WorkflowService;
use App\Services\XlsxSpreadsheetService;
use Database\Seeders\SystemAuthSeeder;
use Database\Seeders\UasDemoDatasetSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PreHandoverSecurityAndWorkflowRegressionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_public_registration_blocks_existing_employee_hijack_and_requires_admin_activation(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::lower(Str::random(6));
        $existingEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'employee_number' => 'EMP-EXIST-'.$suffix,
            'national_id' => 'NAT-EXIST-'.$suffix,
            'phone_number' => '770123456',
        ], 'academic');

        // 1. محاولة ربط رقم وظيفي لموظف قائم تُرفض دون تعديل الهاتف أو إنشاء حساب (مع منع تعداد الموظفين عبر رسالة عامة)
        $this->post(route('register.post'), [
            'full_name_ar' => 'منتحل رقم وظيفي',
            'username' => 'hijack_emp_'.$suffix,
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
            'staff_type' => 'academic',
            'employee_number' => $existingEmp->employee_number,
            'national_id' => 'NAT-NEW-'.$suffix,
            'phone_number' => '779999999',
            'gender' => 'male',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertNull(AppUser::where('employee_id', $existingEmp->employee_id)->first());
        $this->assertSame('770123456', $existingEmp->fresh()->phone_number);

        // 2. محاولة ربط رقم وطني لموظف قائم تُرفض أيضاً دون كشف الحقل المطابق
        $this->post(route('register.post'), [
            'full_name_ar' => 'منتحل رقم وطني',
            'username' => 'hijack_nid_'.$suffix,
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
            'staff_type' => 'academic',
            'employee_number' => 'EMP-OTHER-'.$suffix,
            'national_id' => 'NAT-EXIST-'.$suffix,
            'phone_number' => '779999998',
            'gender' => 'male',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertNull(AppUser::where('username', 'hijack_nid_'.$suffix)->first());
        $this->assertDatabaseHas('audit_logs', [
            'action_code' => 'REGISTER_EXISTING_MATCH_BLOCKED',
            'entity_id' => $existingEmp->employee_id,
        ]);

        // 3. التسجيل النظيف يُنشئ سجلاً معلقاً غير نشط بانتظار المراجعة
        $this->post(route('register.post'), [
            'full_name_ar' => 'متقدم جديد '.$suffix,
            'username' => 'pending_user_'.$suffix,
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
            'staff_type' => 'academic',
            'employee_number' => 'EMP-PEND-'.$suffix,
            'national_id' => 'NAT-PEND-'.$suffix,
            'phone_number' => '771222333',
            'gender' => 'male',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect(route('login'));

        $createdUser = AppUser::where('username', 'pending_user_'.$suffix)->firstOrFail();
        $this->assertFalse((bool) $createdUser->is_active);
        $this->assertNull($createdUser->employee_id);
        $this->assertDatabaseMissing('employees', ['employee_number' => 'EMP-PEND-'.$suffix]);
        $pendingReq = ChangeRequest::where('request_type', 'accreditation')
            ->where('requested_by_user_id', $createdUser->user_id)
            ->firstOrFail();
        $this->assertSame('pending', $pendingReq->status);
        $this->assertSame($createdUser->user_id, $pendingReq->requested_values['_activate_user_id'] ?? null);
    }

    public function test_privilege_escalation_admin_rename_and_session_token_rotation_guards(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::lower(Str::random(5));
        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();
        $facultyRole = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();

        // 1. مستخدم مفوض بصلاحيات إدارة المستخدمين لا يستطيع منح دور SUPER_ADMIN
        $delegatedManager = $this->createScopedUser(
            'university',
            'HR_MANAGER',
            null,
            null,
            'all',
            ['users.view', 'users.create', 'users.update', 'roles.update']
        );
        $this->actingAsAppUser($delegatedManager);

        $this->post(route('users.store'), [
            'username' => 'escalated_'.$suffix,
            'password' => 'Pass12345',
            'role_ids' => [$superRole->role_id],
            'scope_level' => 'system',
        ])->assertStatus(403);

        // 2. منع إعادة تسمية المستخدم الأساسي admin حتى من قبل SUPER_ADMIN
        $admin = $this->actingAsSuperAdmin();
        $coreAdmin = AppUser::where('username', 'admin')->firstOrFail();
        $this->put(route('users.update', $coreAdmin->user_id), [
            'username' => 'renamed_admin_'.$suffix,
            'role_ids' => [$superRole->role_id],
            'scope_level' => 'system',
            'is_active' => 1,
        ])->assertSessionHasErrors('username');
        $this->assertSame('admin', $coreAdmin->fresh()->username);

        // 3. عند تعديل الصلاحيات المباشرة لمستخدم دون تمرير allowed_staff_types لا يتصعد النطاق إلى all
        $scopedUser = AppUser::create([
            'username' => 'preserve_types_'.$suffix,
            'password_hash' => bcrypt('Pass12345'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'academic',
            'allowed_staff_types' => ['academic'],
        ]);
        $scopedUser->roles()->sync([$facultyRole->role_id]);

        $this->post(route('users.direct_permissions.update', $scopedUser->user_id), [
            'direct_permission_ids' => [],
        ])->assertRedirect();

        $this->assertSame(['academic'], $scopedUser->fresh()->allowed_staff_types);

        // 4. تغيير كلمة المرور ذاتياً يدور الجلسة النشطة
        $this->actingAsAppUser($delegatedManager);
        $oldHash = $delegatedManager->fresh()->active_session_id;

        $this->post(route('account.password.update'), [
            'current_password' => 'secret123',
            'password' => 'StrongPass99',
            'password_confirmation' => 'StrongPass99',
        ])->assertRedirect(route('account.show'));

        $this->assertNotSame($oldHash, $delegatedManager->fresh()->active_session_id);
    }

    public function test_workflow_encrypts_pii_in_change_requests_and_updates_blind_indexes_on_apply(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));
        $requester = $this->createScopedUser(
            'department',
            'UNIVERSITY_LEADERSHIP',
            $org['deptA1']->organizational_unit_id,
            null,
            'all',
            ['change_requests.create']
        );
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'national_id' => 'OLD-NAT-'.$suffix,
            'phone_number' => '771000111',
        ], 'academic');

        $cr = WorkflowService::submitChangeRequest(
            $requester,
            $emp,
            'personal_data',
            [
                'national_id' => 'NEW-NAT-'.$suffix,
                'phone_number' => '778999000',
            ],
            'employees',
            $emp->employee_id,
            [
                'national_id' => 'OLD-NAT-'.$suffix,
                'phone_number' => '771000111',
            ],
            'تحديث بيانات حساسة مشفرة'
        );

        $rawRequested = DB::table('change_requests')->where('request_id', $cr->request_id)->value('requested_values');
        $this->assertStringNotContainsString('NEW-NAT-'.$suffix, (string) $rawRequested);
        $this->assertStringNotContainsString('778999000', (string) $rawRequested);

        $applied = WorkflowService::applyApprovedChanges($cr);
        $this->assertTrue($applied);

        $emp->refresh();
        $this->assertSame('NEW-NAT-'.$suffix, $emp->national_id);
        $this->assertSame('778999000', $emp->phone_number);
        $this->assertSame(
            EncryptionAtRestService::blindIndex('NEW-NAT-'.$suffix, 'pii'),
            $emp->national_id_hash
        );

        $rawDbNid = DB::table('employees')->where('employee_id', $emp->employee_id)->value('national_id');
        $this->assertStringStartsWith('enc:v1:', (string) $rawDbNid);
    }

    public function test_audit_logs_stats_cache_and_xlsx_exports_protect_sensitive_data_and_formulas(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'national_id' => null,
            'phone_number' => '775123789',
        ]);

        // 1. تعقيم الحمولة الحساسة في سجل التدقيق
        $log = AuditLogService::log('SECURITY_CHECK', 'app_users', $emp->employee_id, null, [
            'password' => 'PlainSecret123',
            'active_session_id' => 'abc123session',
            'national_id' => '987654321',
            'phone_number' => '775123789',
            'national_id_hash' => 'somehashvalue',
        ]);

        $this->assertNotNull($log);
        $this->assertSame('[REDACTED]', $log->new_values['password']);
        $this->assertSame('[REDACTED]', $log->new_values['active_session_id']);
        $this->assertSame('[HASHED]', $log->new_values['national_id_hash']);
        $this->assertSame(EncryptionAtRestService::maskIdentifier('987654321'), $log->new_values['national_id']);
        $this->assertSame(EncryptionAtRestService::maskIdentifier('775123789'), $log->new_values['phone_number']);

        // 2. كاش الإحصائيات لا يخزن أرقاماً وطنية أو هواتف صريحة
        $metrics = app(StatisticsService::class)->getDashboardMetrics([], true);
        foreach ($metrics['incompleteEmployees'] as $row) {
            $rowArr = (array) $row;
            $this->assertArrayNotHasKey('national_id', $rowArr);
            $this->assertArrayNotHasKey('phone_number', $rowArr);
            $this->assertArrayHasKey('has_national_id', $rowArr);
            $this->assertArrayHasKey('has_phone_number', $rowArr);
        }

        // 3. تحييد حقن الصيغ في الجداول (Spreadsheet Formula Injection)
        $xlsx = app(XlsxSpreadsheetService::class);
        $this->assertSame("'=CMD|'/C calc'!A0", XlsxSpreadsheetService::sanitizeSpreadsheetCell("=CMD|'/C calc'!A0"));
        $this->assertSame("'+SUM(A1:A2)", XlsxSpreadsheetService::sanitizeSpreadsheetCell('+SUM(A1:A2)'));

        $generatedPath = $xlsx->generateXlsx(['الاسم'], [['=1+1']], 'FormulaSafe');
        try {
            $parsed = $xlsx->parseSpreadsheet($generatedPath, 'xlsx');
            $this->assertSame("'=1+1", $parsed['rows'][0][0] ?? null);
        } finally {
            @unlink($generatedPath);
        }
    }

    public function test_scoped_user_operations_queue_workflow_requests_instead_of_direct_db_writes(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $hrManager = $this->createScopedUser('university', 'HR_MANAGER', null, null, 'administrative');
        $adminEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');

        $this->actingAsAppUser($hrManager);

        $beforePayrolls = $adminEmp->payrollRecords()->count();
        $this->post(route('employees.payrolls.store', $adminEmp->employee_id), [
            'payroll_month' => '2026-09',
            'payroll_status_id' => $lookups['payrollStatus']->payroll_status_id,
            'job_title_id' => $lookups['jobTitle']->job_title_id,
            'job_grade_id' => $lookups['jobGrade']->job_grade_id,
            'notes' => 'كشف راتب عبر سير العمل',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame($beforePayrolls, $adminEmp->fresh()->payrollRecords()->count());
        $this->assertTrue(
            ChangeRequest::where('employee_id', $adminEmp->employee_id)
                ->where('target_table', 'payroll_records')
                ->where('status', 'pending')
                ->exists()
        );
    }

    public function test_untrusted_proxy_headers_are_ignored_and_production_seed_guards_hold(): void
    {
        // طلب من IP خارجي غير موثوق يرسل X-Forwarded-Proto: https يجب تجاهله
        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
            ->withHeaders([
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'evil.example.com',
            ])
            ->get('http://127.0.0.1:8000/login');

        $response->assertStatus(200);
        $response->assertHeaderMissing('Strict-Transport-Security');

        // التحقق من حرس البذور في بيئة الإنتاج
        $originalEnv = app()['env'];
        app()['env'] = 'production';
        try {
            $this->expectException(\RuntimeException::class);
            app(UasDemoDatasetSeeder::class)->run();
        } finally {
            app()['env'] = $originalEnv;
        }
    }

    public function test_system_auth_seeder_refuses_empty_admin_password_in_production_when_admin_missing(): void
    {
        $prevPass = env('UAS_ADMIN_DEFAULT_PASSWORD');
        putenv('UAS_ADMIN_DEFAULT_PASSWORD=');
        $_ENV['UAS_ADMIN_DEFAULT_PASSWORD'] = '';

        // نتأكد من عدم وجود المستخدم admin داخل معاملة الاختبار فقط لاختبار الحرس
        $adminUser = AppUser::where('username', 'admin')->first();
        if ($adminUser) {
            DB::table('system_critical_owners')->where('user_id', $adminUser->user_id)->delete();
            DB::table('user_roles')->where('user_id', $adminUser->user_id)->delete();
            DB::table('user_permissions')->where('user_id', $adminUser->user_id)->delete();
            DB::table('audit_logs')->where('user_id', $adminUser->user_id)->update(['user_id' => null]);
            DB::table('change_request_approvals')->where('approver_user_id', $adminUser->user_id)->delete();
            $requestedCrIds = DB::table('change_requests')
                ->where('requested_by_user_id', $adminUser->user_id)
                ->pluck('request_id')
                ->all();
            if (! empty($requestedCrIds)) {
                DB::table('change_request_approvals')->whereIn('request_id', $requestedCrIds)->delete();
            }
            DB::table('change_requests')->where('requested_by_user_id', $adminUser->user_id)->delete();
            DB::table('app_users')->where('user_id', $adminUser->user_id)->delete();
        }

        $originalEnv = app()['env'];
        app()['env'] = 'production';

        try {
            $this->expectException(\RuntimeException::class);
            app(SystemAuthSeeder::class)->run();
        } finally {
            app()['env'] = $originalEnv;
            if ($prevPass === false || $prevPass === null) {
                putenv('UAS_ADMIN_DEFAULT_PASSWORD');
                unset($_ENV['UAS_ADMIN_DEFAULT_PASSWORD']);
            } else {
                putenv('UAS_ADMIN_DEFAULT_PASSWORD='.$prevPass);
                $_ENV['UAS_ADMIN_DEFAULT_PASSWORD'] = $prevPass;
            }
        }
    }
}
