<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Services\EmployeeImportService;
use App\Services\EncryptionAtRestService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RbacSecurityOverhaulTest extends TestCase
{
    use DatabaseTransactions;

    public function test_custom_role_with_system_scope_cannot_escalate_to_super_admin_or_view_confidential_docs(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $docType = DocumentType::where('type_code', 'PERSONAL_ID')->first()
            ?? DocumentType::create([
                'type_code' => 'PERSONAL_ID',
                'type_name_ar' => 'الهوية',
                'applies_to' => 'employee',
                'is_required_by_default' => true,
                'is_active' => true,
            ]);

        $secretDoc = Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة سرية اختبار تصعيد',
            'is_confidential' => true,
        ]);

        $customRole = AppRole::create([
            'role_code' => 'CUSTOM_SYS_'.Str::upper(Str::random(4)),
            'role_name' => 'دور مخصص بنطاق system',
            'default_scope_level' => 'system',
            'allowed_staff_types' => ['all'],
        ]);
        $empViewPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $customRole->permissions()->sync([$empViewPerm->permission_id]);

        $spoofUser = AppUser::create([
            'username' => 'spoof_sys_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'system',
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $spoofUser->roles()->sync([$customRole->role_id]);
        $spoofUser = $spoofUser->fresh(['roles.permissions', 'directPermissions']);

        $this->assertFalse($spoofUser->isSuperAdmin());
        $this->assertFalse($spoofUser->canViewConfidentialDocuments());
        $this->assertFalse($spoofUser->canAccessConfidentialDocument($secretDoc));

        $this->actingAsAppUser($spoofUser);
        $this->getJson(route('users.index'))->assertStatus(403);
        $this->getJson(route('audit_logs.index'))->assertStatus(403);
        $this->getJson(route('archive.viewer_meta', $secretDoc->document_id))->assertStatus(403);
    }

    public function test_user_controller_blocks_system_scope_for_non_super_admin_strips_system_permissions_and_protects_built_in_roles(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();

        $facultyRole = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $entryRole = AppRole::where('role_code', 'COLLEGE_DATA_ENTRY')->firstOrFail();

        $empViewPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $usersViewPerm = AppPermission::where('permission_code', 'users.view')->firstOrFail();
        $rolesCreatePerm = AppPermission::where('permission_code', 'roles.create')->firstOrFail();
        $auditViewPerm = AppPermission::where('permission_code', 'audit_logs.view')->firstOrFail();

        $suffix = Str::lower(Str::random(5));

        // 1. منع إسناد scope_level=system لغير SUPER_ADMIN
        $this->post(route('users.store'), [
            'username' => 'blocked_sys_'.$suffix,
            'password' => 'Pass12345',
            'role_ids' => [$facultyRole->role_id],
            'scope_level' => 'system',
            'allowed_staff_types' => ['all'],
        ])->assertSessionHasErrors('scope_level');

        $this->assertDatabaseMissing('app_users', ['username' => 'blocked_sys_'.$suffix]);

        // 2. إزالة صلاحيات الشاشات السيادية (users/roles/audit_logs) من direct_permission_ids لغير SUPER_ADMIN
        $this->post(route('users.store'), [
            'username' => 'safe_dept_'.$suffix,
            'password' => 'Pass12345',
            'role_ids' => [$facultyRole->role_id],
            'scope_level' => 'department',
            'scope_unit_id' => $org['deptA1']->organizational_unit_id,
            'allowed_staff_types' => ['academic'],
            'direct_permission_ids' => [
                $empViewPerm->permission_id,
                $usersViewPerm->permission_id,
                $rolesCreatePerm->permission_id,
                $auditViewPerm->permission_id,
            ],
        ])->assertSessionHas('success');

        $createdUser = AppUser::where('username', 'safe_dept_'.$suffix)->firstOrFail();
        $directCodes = $createdUser->directPermissions()->pluck('permission_code')->all();
        $this->assertContains('employees.view', $directCodes);
        $this->assertNotContains('users.view', $directCodes);
        $this->assertNotContains('roles.create', $directCodes);
        $this->assertNotContains('audit_logs.view', $directCodes);

        // 3. في update() كذلك: منع system scope وتجريد صلاحيات مدير النظام الاستثنائية
        $this->put(route('users.update', $createdUser->user_id), [
            'username' => $createdUser->username,
            'role_ids' => [$facultyRole->role_id],
            'scope_level' => 'system',
        ])->assertSessionHasErrors('scope_level');

        $this->put(route('users.update', $createdUser->user_id), [
            'username' => $createdUser->username,
            'role_ids' => [$facultyRole->role_id],
            'scope_level' => 'department',
            'scope_unit_id' => $org['deptA1']->organizational_unit_id,
            'allowed_staff_types' => ['academic'],
            'sync_direct_permissions' => 1,
            'direct_permission_ids' => [$empViewPerm->permission_id, $usersViewPerm->permission_id],
        ])->assertSessionHas('success');

        $this->assertSame(['employees.view'], $createdUser->fresh()->directPermissions()->pluck('permission_code')->all());

        // 4. حفظ المصفوفة للدور يرفض system لغير SUPER_ADMIN ولا يطمس نطاق المستخدمين دون تفعيل apply_scope_to_users
        $this->post(route('users.role_permissions.update'), [
            'role_id' => $facultyRole->role_id,
            'permissions' => [$empViewPerm->permission_id],
            'scope_configured' => 1,
            'default_scope_level' => 'system',
            'allowed_staff_types' => ['all'],
        ])->assertSessionHas('error');

        $this->post(route('users.role_permissions.update'), [
            'role_id' => $facultyRole->role_id,
            'permissions' => $facultyRole->permissions()->pluck('app_permissions.permission_id')->all(),
            'scope_configured' => 1,
            'default_scope_level' => 'faculty',
            'allowed_staff_types' => ['all'],
        ])->assertSessionHas('success');

        $this->assertSame('department', $createdUser->fresh()->scope_level);
        $this->assertSame($org['deptA1']->organizational_unit_id, $createdUser->fresh()->scope_unit_id);

        // 5. حماية الأدوار القياسية الـ 9 من الحذف حتى لو كان عدد المستخدمين المرتبطين بها صفراً
        $tempEntryUser = $entryRole->users()->pluck('app_users.user_id')->all();
        $entryRole->users()->detach();
        $this->delete(route('users.roles.destroy', $entryRole->role_id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('app_roles', ['role_id' => $entryRole->role_id]);
        if (! empty($tempEntryUser)) {
            $entryRole->users()->sync($tempEntryUser);
        }
    }

    public function test_college_data_entry_locked_to_entry_only_and_import_enforces_pending_accreditation(): void
    {
        $org = $this->createOrgHierarchy();
        $entryRole = AppRole::where('role_code', 'COLLEGE_DATA_ENTRY')->firstOrFail();
        $entryPerms = $entryRole->permissions()->pluck('permission_code')->all();
        $this->assertNotContains('employees.update', $entryPerms);
        $this->assertNotContains('archive.update', $entryPerms);

        $entryUser = $this->createScopedUser('faculty', 'COLLEGE_DATA_ENTRY', $org['facultyA']->organizational_unit_id);
        $existingEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'employee_number' => 'LOCK-'.Str::upper(Str::random(4)),
            'full_name_ar' => 'كادر قائم مقفل التعديل',
        ], 'academic');

        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'PERSONAL_ID'],
            ['type_name_ar' => 'الهوية', 'applies_to' => 'employee', 'is_required_by_default' => true, 'is_active' => true]
        );
        $doc = Document::create([
            'employee_id' => $existingEmp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة غير قابلة للتعديل من المدخل',
            'is_confidential' => false,
        ]);

        $this->actingAsAppUser($entryUser);

        // 1. المنع من التعديل المباشر والنقل الجماعي وتحديث الأرشيف
        $this->postJson(route('employees.bulk_transfer'), [
            'employee_ids' => [$existingEmp->employee_id],
            'target_unit_id' => $org['deptA2']->organizational_unit_id,
            'start_date' => '2026-09-01',
        ])->assertStatus(403);

        $this->putJson(route('employees.update.basic', $existingEmp->employee_id), [
            'full_name_ar' => 'محاولة تعديل مباشر',
            'gender' => 'male',
        ])->assertStatus(403);

        $this->putJson(route('archive.update_metadata', $doc->document_id), [
            'document_title' => 'تعديل غير مصرح',
        ])->assertStatus(403);

        // 2. إنشاء متعاقد عبر مدخل بيانات الكلية يدخل بحالة pending وطلب اعتماد لـ hr
        $suffix = Str::upper(Str::random(4));
        $this->post(route('employees.store'), [
            'full_name_ar' => 'متعاقد مدخل بيانات '.$suffix,
            'gender' => 'male',
            'staff_type' => 'hourly',
            'approval_status' => 'approved',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect();

        $createdHourly = Employee::where('full_name_ar', 'متعاقد مدخل بيانات '.$suffix)->firstOrFail();
        $this->assertSame('pending', $createdHourly->approval_status);
        $cr = $createdHourly->changeRequests()->where('request_type', 'accreditation')->firstOrFail();
        $this->assertSame('hr', $cr->competent_authority);

        // 3. استيراد Excel: صف جديد يُعتمد مبدئياً pending + CR لـ academic_affairs، وصف التحديث يُرفض دون employees.update
        $xlsxService = app(XlsxSpreadsheetService::class);
        $importPath = $xlsxService->generateXlsx(
            ['الرقم الوظيفي', 'الاسم الكامل', 'الرقم الوطني', 'الجنس', 'تصنيف الكادر', 'الكلية / الجهة', 'القسم / الإدارة'],
            [
                ['IMP-NEW-'.$suffix, 'د. وارد استيراد '.$suffix, 'NAT-NEW-'.$suffix, 'ذكر', 'أكاديمي', $org['facultyA']->unit_name_ar, $org['deptA1']->unit_name_ar],
                [$existingEmp->employee_number, 'اسم محدث غير مصرح', 'NAT-UPD-'.$suffix, 'ذكر', 'أكاديمي', $org['facultyA']->unit_name_ar, $org['deptA1']->unit_name_ar],
            ]
        );

        try {
            $importService = app(EmployeeImportService::class);
            $preview = $importService->analyze($importPath, 'xlsx', $entryUser, 'update_existing');

            $this->assertSame(1, $preview['stats']['valid_create']);
            $this->assertSame(0, $preview['stats']['valid_update']);
            $this->assertSame(1, $preview['stats']['errors']);

            $result = $importService->commit($preview['token'], $entryUser);
            $this->assertSame(1, $result['created']);
            $this->assertSame(0, $result['updated']);

            $imported = Employee::where('employee_number', 'IMP-NEW-'.$suffix)->firstOrFail();
            $this->assertSame('pending', $imported->approval_status);
            $impCr = $imported->changeRequests()->where('request_type', 'accreditation')->firstOrFail();
            $this->assertSame('academic_affairs', $impCr->competent_authority);
            $this->assertSame('كادر قائم مقفل التعديل', $existingEmp->fresh()->full_name_ar);
        } finally {
            @unlink($importPath);
        }
    }

    public function test_employee_self_approval_blocked_and_revision_requested_resubmit_flow(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['phone_number' => '771111111'], 'administrative');

        $hrSelf = $this->createScopedUser('university', 'HR_MANAGER', null, $empA, 'administrative');
        $entryUser = $this->createScopedUser('faculty', 'COLLEGE_DATA_ENTRY', $org['facultyA']->organizational_unit_id);

        // 1. مدخل الكلية يرفع طلب تعديل على بيانات الموظف A
        $this->actingAsAppUser($entryUser);
        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'personal_data',
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '772222222'],
        ])->assertRedirect();

        $cr = ChangeRequest::where('employee_id', $empA->employee_id)->latest('submitted_at')->firstOrFail();

        // 2. الموظف A (حتى لو كان يحمل دور HR_MANAGER!) يُمنع من اعتماد طلب مرتبط بملفه الشخصي
        $this->actingAsAppUser($hrSelf);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'محاولة اعتماد ذاتي على ملفي',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('pending', $cr->fresh()->status);

        // 3. مدير موارد بشرية مستقل يعيد الطلب للمراجعة (revision_requested) ثم يعيد مقدم الطلب إرساله عبر PUT
        $independentHr = $this->createScopedUser('university', 'HR_MANAGER', null, null, 'administrative');
        $this->actingAsAppUser($independentHr);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'revision_requested',
            'approval_level' => 'university',
            'notes' => 'يرجى تصحيح رقم الهاتف',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAsAppUser($entryUser);
        $this->put(route('change_requests.resubmit', $cr->request_id), [
            'requested_values' => ['phone_number' => '773333333'],
            'notes' => 'تم تصحيح الرقم وإعادة الإرسال',
        ])->assertRedirect()->assertSessionHas('success');

        $freshCr = $cr->fresh();
        $encryptedPhone = (string) ($freshCr->requested_values['phone_number'] ?? '');
        $this->assertStringStartsWith(EncryptionAtRestService::STRING_PREFIX, $encryptedPhone);
        $this->assertSame('773333333', EncryptionAtRestService::decryptString($encryptedPhone, 'pii'));
        $this->assertTrue(AuditLog::where('action_code', 'RESUBMIT_CHANGE_REQUEST')->where('entity_id', $cr->request_id)->exists());
    }

    public function test_employee_self_portal_ui_isolation_and_dashboard_self_metrics(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أ. موظف البوابة الذاتية'], 'administrative');

        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $empA);
        $this->actingAsAppUser($selfUser);

        $dash = $this->get(route('dashboard'));
        $dash->assertStatus(200)
            ->assertSee('أ. موظف البوابة الذاتية')
            ->assertSee('بوابة الكادر الذاتية')
            ->assertSee('اكتمال الملف')
            ->assertDontSee('href="'.route('users.index').'"', false)
            ->assertDontSee('href="'.route('reports.index').'"', false)
            ->assertDontSee('href="'.route('employees.index').'"', false);

        $this->get(route('employees.index'))->assertRedirect(route('profile.self'));
    }

    public function test_hourly_contractors_belong_strictly_to_hr_manager_and_are_blocked_for_academic_affairs_manager(): void
    {
        $org = $this->createOrgHierarchy();
        $hourlyEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أ. متعاقد موارد بشرية فقط'], 'hourly');

        $acadManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER', null, null, 'academic');
        $hrManager = $this->createScopedUser('university', 'HR_MANAGER', null, null, 'administrative');

        $this->actingAsAppUser($acadManager);
        $this->assertFalse($acadManager->canAccessEmployee($hourlyEmp));
        $this->postJson(route('employees.contracts.store', $hourlyEmp->employee_id), [
            'wage_system' => 'hourly',
            'contract_start_date' => '2026-08-01',
            'weekly_hours' => 12,
        ])->assertStatus(403);

        $this->actingAsAppUser($hrManager);
        $this->assertTrue($hrManager->canAccessEmployee($hourlyEmp));
        $this->post(route('employees.contracts.store', $hourlyEmp->employee_id), [
            'wage_system' => 'hourly',
            'contract_start_date' => '2026-08-01',
            'weekly_hours' => 12,
        ])->assertRedirect()->assertSessionHas('success');
    }

    public function test_core_admin_protection_role_conflict_cleanup_and_pending_employee_isolation(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::lower(Str::random(5));

        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();
        $facultyRole = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();
        $dashPerm = AppPermission::where('permission_code', 'dashboard.view')->firstOrFail();
        $empViewPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();

        // 1. حماية حساب admin الأساسي من التعطيل أو سحب دور SUPER_ADMIN أو خفض نطاقه
        $coreAdmin = AppUser::where('username', 'admin')->first();
        if ($coreAdmin) {
            $this->put(route('users.update', $coreAdmin->user_id), [
                'username' => 'admin',
                'role_ids' => [$facultyRole->role_id],
                'scope_level' => 'faculty',
                'scope_unit_id' => $org['facultyA']->organizational_unit_id,
                'is_active' => 1,
            ])->assertSessionHasErrors('role_ids');

            $this->put(route('users.update', $coreAdmin->user_id), [
                'username' => 'admin',
                'role_ids' => [$superRole->role_id],
                'scope_level' => 'system',
                'is_active' => 0,
            ])->assertSessionHas('error');
            $this->assertTrue((bool) $coreAdmin->fresh()->is_active);
        }

        // 2. منع خلط SUPER_ADMIN مع EMPLOYEE_SELF أو نطاق غير system
        $this->post(route('users.store'), [
            'username' => 'mixed_super_'.$suffix,
            'password' => 'Pass12345',
            'role_ids' => [$superRole->role_id, $selfRole->role_id],
            'scope_level' => 'system',
        ])->assertSessionHasErrors('role_ids');

        $this->post(route('users.store'), [
            'username' => 'scoped_super_'.$suffix,
            'password' => 'Pass12345',
            'role_ids' => [$superRole->role_id],
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
        ])->assertSessionHasErrors('scope_level');

        // 3. عند تحويل مستخدم إلى EMPLOYEE_SELF بدون تمرير direct_permission_ids تُزال الصلاحيات المستبعدة (dashboard.view)
        $targetUser = AppUser::create([
            'username' => 'cleanup_user_'.$suffix,
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $targetUser->roles()->sync([$facultyRole->role_id]);
        $targetUser->directPermissions()->sync([$dashPerm->permission_id, $empViewPerm->permission_id]);

        $this->put(route('users.update', $targetUser->user_id), [
            'username' => $targetUser->username,
            'role_ids' => [$selfRole->role_id],
            'scope_level' => 'self',
            'is_active' => 1,
        ])->assertSessionHas('success');

        $remainingDirect = $targetUser->fresh()->directPermissions()->pluck('permission_code')->all();
        $this->assertNotContains('dashboard.view', $remainingDirect);
        $this->assertContains('employees.view', $remainingDirect);

        // 4. الموظف بحالة pending لا يظهر في دليل الكوادر ولا في إحصائيات لوحة التحكم ولا في API قبل الاعتماد النهائي
        $pendingEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. كادر غير معتمد '.$suffix,
            'approval_status' => 'pending',
        ], 'academic');

        $this->get(route('employees.index', ['search' => $suffix]))
            ->assertOk()
            ->assertDontSee($pendingEmp->full_name_ar);

        $apiUser = $this->createScopedUser('system', 'SUPER_ADMIN');
        $token = $this->postJson('/api/v1/auth/token', [
            'username' => $apiUser->username,
            'password' => 'secret123',
            'abilities' => 'read,write',
        ])->assertStatus(201)->json('token');

        $this->withToken($token)
            ->getJson("/api/v1/employees/{$pendingEmp->employee_id}")
            ->assertStatus(404);
    }
}
