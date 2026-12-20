<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\EmployeeUnitAssignment;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenPhaseSecurityRemediationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_employee_search_never_exposes_plaintext_national_id_and_gates_masked_id(): void
    {
        $org = $this->createOrgHierarchy();
        $marker = 'SEARCHPII'.Str::upper(Str::random(4));
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف بحث '.$marker,
            'national_id' => '0199887766',
            'phone_number' => '777654321',
        ]);

        // 1. مستخدم يملك archive.create فقط (بدون employees.view) لا يحصل على national_id ولا masked
        $archiveOnlyRole = AppRole::create([
            'role_code' => 'ARC_ONLY_'.Str::upper(Str::random(4)),
            'role_name' => 'أرشفة فقط',
            'default_scope_level' => 'faculty',
            'default_scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $archiveCreatePerm = AppPermission::where('permission_code', 'archive.create')->firstOrFail();
        $archiveOnlyRole->permissions()->sync([$archiveCreatePerm->permission_id]);

        $archiveUser = AppUser::create([
            'username' => 'arc_only_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $archiveUser->roles()->sync([$archiveOnlyRole->role_id]);

        $this->actingAsAppUser($archiveUser->fresh(['roles.permissions']));
        $resNoView = $this->getJson(route('employees.search', ['q' => $marker]))->assertOk();
        $this->assertStringNotContainsString('0199887766', $resNoView->getContent());
        $this->assertNull($resNoView->json('0.national_id'));
        $this->assertNull($resNoView->json('0.national_id_masked'));

        // 2. مستخدم يملك employees.view يحصل على الرقم مقنّعاً فقط دون النص الصريح
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);
        $resWithView = $this->getJson(route('employees.search', ['q' => $marker]))->assertOk();
        $this->assertStringNotContainsString('0199887766', $resWithView->getContent());
        $this->assertNull($resWithView->json('0.national_id'));
        $this->assertSame(EncryptionAtRestService::maskIdentifier('0199887766'), $resWithView->json('0.national_id_masked'));
    }

    public function test_global_search_blocks_employee_and_unit_enumeration_without_permissions(): void
    {
        $org = $this->createOrgHierarchy();
        $marker = 'GLOBSEC'.Str::upper(Str::random(4));
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف محمي '.$marker,
        ]);

        $crOnlyRole = AppRole::create([
            'role_code' => 'CR_ONLY_'.Str::upper(Str::random(4)),
            'role_name' => 'طلبات فقط',
            'default_scope_level' => 'faculty',
            'default_scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $crViewPerm = AppPermission::where('permission_code', 'change_requests.view')->firstOrFail();
        $crOnlyRole->permissions()->sync([$crViewPerm->permission_id]);

        $crUser = AppUser::create([
            'username' => 'cr_only_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $crUser->roles()->sync([$crOnlyRole->role_id]);

        $this->actingAsAppUser($crUser->fresh(['roles.permissions']));
        $res = $this->getJson(route('search.global', ['q' => $marker]))
            ->assertOk()
            ->assertJsonCount(0, 'groups.employees')
            ->assertJsonCount(0, 'groups.decisions')
            ->assertJsonCount(0, 'groups.documents')
            ->assertJsonCount(0, 'groups.units');

        $this->assertStringNotContainsString($emp->employee_id, $res->getContent());
    }

    public function test_ai_internal_bridge_enforces_hmac_signature_and_ip_allowlist(): void
    {
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', [
            'ai_assistant.view', 'dashboard.view', 'employees.view',
        ]);

        config([
            'services.ai.secret' => 'strong-internal-secret-value-1234',
            'services.ai.require_hmac' => true,
            'services.ai.hmac_ttl' => 120,
            'services.ai.allowed_ips' => ['127.0.0.1'],
        ]);

        // 1. بدون توقيع HMAC يُرفض عند تفعيل require_hmac
        $this->withHeaders([
            'X-AI-Internal-Secret' => 'strong-internal-secret-value-1234',
            'X-AI-User-Id' => (string) $user->user_id,
        ])->getJson('/api/internal/ai/summary')->assertStatus(401);

        // 2. بتوقيع HMAC مزور يُرفض
        $ts = (string) time();
        $this->withHeaders([
            'X-AI-Internal-Secret' => 'strong-internal-secret-value-1234',
            'X-AI-User-Id' => (string) $user->user_id,
            'X-AI-Timestamp' => $ts,
            'X-AI-Signature' => str_repeat('0', 64),
        ])->getJson('/api/internal/ai/summary')->assertStatus(401);

        // 3. بتوقيع HMAC صحيح ينجح
        $canonical = $ts.'|'.$user->user_id.'|GET|/api/internal/ai/summary';
        $sig = hash_hmac('sha256', $canonical, 'strong-internal-secret-value-1234');
        $this->withHeaders([
            'X-AI-Internal-Secret' => 'strong-internal-secret-value-1234',
            'X-AI-User-Id' => (string) $user->user_id,
            'X-AI-Timestamp' => $ts,
            'X-AI-Signature' => $sig,
        ])->getJson('/api/internal/ai/summary')->assertOk()->assertJsonPath('ok', true);

        // 4. عنوان IP غير مصرح به يُرفض بـ 403
        config(['services.ai.allowed_ips' => ['10.20.30.40']]);
        $this->withHeaders([
            'X-AI-Internal-Secret' => 'strong-internal-secret-value-1234',
            'X-AI-User-Id' => (string) $user->user_id,
            'X-AI-Timestamp' => $ts,
            'X-AI-Signature' => $sig,
        ])->getJson('/api/internal/ai/summary')->assertStatus(403);
    }

    public function test_user_controller_enforces_mixed_case_password_and_role_cache_invalidation(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();

        // رفض كلمة مرور بأحرف صغيرة فقط عند إنشاء مستخدم من الإدارة
        $this->post(route('users.store'), [
            'username' => 'weak_lower_'.Str::lower(Str::random(5)),
            'password' => 'lowercase123',
            'scope_level' => 'self',
            'role_ids' => [$selfRole->role_id],
        ])->assertSessionHasErrors('password');

        // إبطال كاش الصلاحيات فوراً حتى لمستخدمي الخدمة الذاتية عند تعديل الدور
        $customRole = AppRole::create([
            'role_code' => 'CACHE_TEST_'.Str::upper(Str::random(4)),
            'role_name' => 'دور اختبار الكاش',
            'default_scope_level' => 'faculty',
            'default_scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $empView = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $customRole->permissions()->sync([$empView->permission_id]);

        $targetUser = AppUser::create([
            'username' => 'cache_usr_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $targetUser->roles()->sync([$customRole->role_id]);

        // تعبئة الكاش المسبق ثم تعديل صلاحيات الدور عبر RoleManagementController
        $targetUser->hydratedAuthPayload();
        $this->assertTrue(Cache::has(AppUser::authCacheKey((string) $targetUser->user_id)));

        $this->post(route('users.role_permissions.update'), [
            'role_id' => $customRole->role_id,
            'permissions' => [],
        ])->assertRedirect();

        $this->assertFalse(Cache::has(AppUser::authCacheKey((string) $targetUser->user_id)));
    }

    public function test_change_request_store_ignores_client_old_values_and_uses_server_snapshot(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'address' => 'Real Original Address',
        ]);

        $this->actingAsAppUser($facultyAdmin);
        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'target_table' => 'employees',
            'requested_values' => [
                'address' => 'Updated Server Address',
            ],
            'old_values' => [
                'address' => 'Forged Client Old Value',
            ],
        ])->assertRedirect();

        $created = ChangeRequest::where('employee_id', $emp->employee_id)->latest('submitted_at')->firstOrFail();
        $this->assertSame('Real Original Address', $created->old_values['address'] ?? null);
        $this->assertSame('Updated Server Address', $created->requested_values['address'] ?? null);
    }

    public function test_resubmit_preserves_staged_file_when_revising_document_request(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $superAdmin = $this->actingAsSuperAdmin();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $docType = DocumentType::first() ?? DocumentType::create([
            'type_code' => 'TEST_DOC_'.Str::upper(Str::random(4)),
            'type_name_ar' => 'وثيقة اختبار',
            'applies_to' => 'employee',
            'is_active' => true,
        ]);

        $pdfFile = UploadedFile::fake()->createWithContent(
            'credential.pdf',
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"
        );

        $this->actingAsAppUser($facultyAdmin);
        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'target_table' => 'documents',
            'requested_values' => [
                'document_type_id' => (string) $docType->document_type_id,
                'document_title' => 'عنوان أولي للوثيقة',
            ],
            'document_file' => $pdfFile,
        ])->assertRedirect();

        $cr = ChangeRequest::where('employee_id', $emp->employee_id)->latest('submitted_at')->firstOrFail();
        $originalStaged = $cr->requested_values['_staged_file'] ?? null;
        $this->assertIsArray($originalStaged);
        $this->assertNotEmpty($originalStaged['storage_key'] ?? null);

        // إعادة الطلب للتعديل من المراجع
        $this->actingAsAppUser($superAdmin);
        WorkflowService::processApproval($cr, $superAdmin, 'revision_requested', WorkflowService::resolveApprovalLevel($superAdmin), 'يرجى تعديل العنوان فقط');

        // إعادة الإرسال دون رفع ملف جديد، مع محاولة حقن _staged_file مزور يجب تجاهلها
        $this->actingAsAppUser($facultyAdmin);
        $this->put(route('change_requests.resubmit', $cr->request_id), [
            'requested_values' => [
                'document_type_id' => (string) $docType->document_type_id,
                'document_title' => 'عنوان الوثيقة المصحح',
                '_staged_file' => [
                    'storage_key' => '../../etc/passwd',
                    'original_file_name' => 'hack.pdf',
                ],
            ],
        ])->assertRedirect();

        $cr->refresh();
        $this->assertSame('عنوان الوثيقة المصحح', $cr->requested_values['document_title'] ?? null);
        $this->assertSame($originalStaged['storage_key'], $cr->requested_values['_staged_file']['storage_key'] ?? null);
    }

    public function test_ai_assistant_start_task_rejects_spoofed_image_signature(): void
    {
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', [
            'ai_assistant.view',
        ]);
        $this->actingAsAppUser($user);

        // 1. ملف PHP متنكر بامتداد .jpg يجب رفضه عند بوابة التحقق
        $spoofed = UploadedFile::fake()->createWithContent('payload.jpg', '<?php system($_GET["c"]); ?>');
        $this->postJson(route('ai_assistant.tasks.start'), [
            'message' => 'اقرأ الصورة',
            'image' => $spoofed,
        ])->assertStatus(422)->assertJsonValidationErrors('image');

        // 2. صورة PNG حقيقية تمر من ValidFileSignature وتصل للخدمة
        Http::fake([
            '*' => Http::response([
                'ok' => true,
                'task_id' => 'taskok123',
            ], 200),
        ]);

        $validPng = UploadedFile::fake()->image('scan.png', 24, 24);
        $this->postJson(route('ai_assistant.tasks.start'), [
            'message' => 'اقرأ الصورة',
            'image' => $validPng,
        ])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_employee_documents_zip_download_sets_no_store_cache_headers(): void
    {
        $org = $this->createOrgHierarchy();
        $superAdmin = $this->actingAsSuperAdmin();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $docType = DocumentType::first() ?? DocumentType::create([
            'type_code' => 'ZIP_DOC_'.Str::upper(Str::random(4)),
            'type_name_ar' => 'وثيقة أرشيف',
            'applies_to' => 'employee',
            'is_active' => true,
        ]);

        $pdfFile = UploadedFile::fake()->createWithContent(
            'archive_copy.pdf',
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"
        );
        DocumentStorageService::storeEmployeeDocument($emp, $pdfFile, [
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'ملف أرشيفي للحزمة',
            'document_date' => now()->toDateString(),
            'is_confidential' => false,
        ]);

        $this->actingAsAppUser($superAdmin);
        $response = $this->get(route('employees.documents.zip', $emp->employee_id));
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_change_request_process_rejects_approver_when_latest_assignment_is_outside_scope(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAdminA = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['change_requests.approve']
        );
        $this->assertTrue($facultyAdminA->hasPermission('change_requests.approve'));
        $superAdmin = $this->actingAsSuperAdmin();

        // The schema models transfers by the latest primary assignment; it has no assignment end_date.
        $emp = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id);
        EmployeeUnitAssignment::create([
            'employee_id' => $emp->employee_id,
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'is_primary_unit' => true,
            'start_date' => '2023-01-01',
        ]);

        $cr = ChangeRequest::create([
            'employee_id' => $emp->employee_id,
            'requested_by_user_id' => $superAdmin->user_id,
            'request_type' => 'modification',
            'target_table' => 'employees',
            'target_record_id' => $emp->employee_id,
            'requested_values' => ['address' => 'موقع جديد'],
            'old_values' => ['address' => 'موقع قديم'],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->assertFalse(WorkflowService::userCanAccessChangeRequestTarget($facultyAdminA, $cr));
        $this->actingAsAppUser($facultyAdminA);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
        ])->assertStatus(403);
    }

    public function test_decision_store_rejects_pending_or_rejected_employee(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $unapprovedReq = ChangeRequest::create([
            'employee_id' => null,
            'requested_by_user_id' => $this->actingAsSuperAdmin()->user_id,
            'request_type' => 'accreditation',
            'target_table' => 'employees',
            'requested_values' => ['full_name_ar' => 'طلب اعتماد مرفوض غير مدرج', 'staff_type' => 'administrative'],
            'status' => 'rejected',
            'submitted_at' => now(),
        ]);
        $decisionType = DecisionType::first() ?? DecisionType::create([
            'type_code' => 'DEC_TEST_'.Str::upper(Str::random(4)),
            'type_name_ar' => 'قرار اختباري',
            'is_active' => true,
        ]);

        $this->post(route('decisions.store'), [
            'decision_number' => 'DEC-'.Str::upper(Str::random(6)),
            'decision_type_id' => $decisionType->decision_type_id,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'issuing_authority' => 'رئاسة الجامعة',
            'employee_id' => $unapprovedReq->request_id,
        ])->assertSessionHasErrors('employee_id');
    }
}
