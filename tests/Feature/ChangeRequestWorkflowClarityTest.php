<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChangeRequestWorkflowClarityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_academic_self_employee_sees_all_own_categories_in_change_request_modal_and_can_preview_route(): void
    {
        $org = $this->createOrgHierarchy();
        $acadEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. أستاذ طلب تعديل',
        ], 'academic');
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $acadEmp, 'self', [
            'profile.update',
            'change_requests.view',
        ]);

        $this->actingAsAppUser($selfUser);

        $profile = $this->get(route('profile.self'))->assertOk();
        $profile->assertSee('طلب تعديل');
        $profile->assertSee('value="academic_profile"', false);
        $profile->assertSee('value="rank"', false);
        $profile->assertSee('value="qualification"', false);
        $profile->assertSee('value="document"', false);
        $profile->assertSee('سجل طلبات التعديل (0)');

        $this->getJson(route('change_requests.preview_route', [
            'employee_id' => $acadEmp->employee_id,
            'target_table' => 'academic_rank_histories',
            'change_category' => 'rank_data',
        ]))->assertOk()->assertJsonPath('ok', true);

        $this->get(route('change_requests.index'))
            ->assertOk()
            ->assertSee('طلب تعديل لملفي')
            ->assertDontSee('بانتظاري');
    }

    public function test_change_request_button_remains_visible_when_user_also_has_employees_update(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp, 'self', [
            'employees.view',
            'employees.update',
        ]);

        $this->actingAsAppUser($user);
        $this->get(route('profile.self'))
            ->assertOk()
            ->assertSee('طلب تعديل')
            ->assertSee('تعديل');
    }

    public function test_custom_academic_approver_role_is_not_blocked_by_hardcoded_role_codes(): void
    {
        $org = $this->createOrgHierarchy();
        $acadEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $requester = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $acadEmp, 'self');

        $customRole = AppRole::create([
            'role_code' => 'CUSTOM_ACAD_'.Str::upper(Str::random(5)),
            'role_name' => 'شؤون أكاديمية مخصصة '.Str::random(4),
            'default_scope_level' => 'university',
            'data_domain' => 'academic',
            'is_active' => true,
        ]);
        $customRole->permissions()->sync(
            AppPermission::whereIn('permission_code', [
                'employees.view',
                'employees.update',
                'change_requests.view',
                'change_requests.approve',
            ])->pluck('permission_id')->all()
        );
        $customApprover = AppUser::create([
            'username' => 'custom_acad_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('secret123'),
            'scope_level' => 'university',
            'scope_unit_id' => $org['root']->organizational_unit_id,
            'data_domain' => 'academic',
            'is_active' => true,
        ]);
        $customApprover->roles()->sync([$customRole->role_id]);

        $cr = WorkflowService::submitChangeRequest(
            $requester,
            $acadEmp,
            'academic_data',
            ['academic_appointment_date' => '2020-01-01'],
            'academic_staff',
            $acadEmp->employee_id,
            null,
            'اختبار دور مخصص',
            'modification',
            'academic_affairs'
        );

        $this->assertNull(WorkflowService::competentAuthorityError($customApprover, $cr));
        $this->assertTrue(WorkflowService::isWaitingForUser($cr, $customApprover));

        // التأكد من ظهور اسم الجهة المختصة الدقيق في جدول الاعتمادات
        $this->actingAsAppUser($customApprover);
        $this->get(route('change_requests.index', ['queue' => 'all']))
            ->assertOk()
            ->assertSee('بانتظاري')
            ->assertSee('الشؤون الأكاديمية');
    }

    public function test_archive_request_requires_archive_permission_not_hardcoded_archive_officer_role(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $requester = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp, 'self');
        $hrWithArchive = $this->createScopedUser('university', 'HR_MANAGER', $org['root']->organizational_unit_id, null, 'administrative', [
            'archive.create',
            'archive.update',
        ]);

        $cr = WorkflowService::submitChangeRequest(
            $requester,
            $emp,
            'document_upload',
            ['document_title' => 'مرفق اختبار'],
            'documents',
            null,
            null,
            'طلب أرشفة',
            'document_attachment',
            'archive'
        );

        $this->assertNull(WorkflowService::competentAuthorityError($hrWithArchive, $cr));
    }

    public function test_permissions_matrix_locks_change_requests_approve_on_self_scope(): void
    {
        $this->actingAsSuperAdmin();
        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();
        $selfRole->update(['default_scope_level' => 'self', 'data_domain' => 'self']);

        $html = $this->get(route('users.index', [
            'tab' => 'matrix',
            'mode' => 'roles',
            'role_id' => $selfRole->role_id,
        ]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-perm-code="change_requests\.approve"[^>]*disabled/', $html);
        $this->assertStringNotContainsString('data-perm-code="change_requests.create"', $html);
        $this->assertDatabaseMissing('app_permissions', ['permission_code' => 'change_requests.create']);
    }

    public function test_change_requests_create_is_removed_and_source_permissions_control_submission(): void
    {
        $this->assertNotContains('change_requests.create', StaffConstants::ALL_PERMISSIONS);
        $this->assertSame(['view', 'approve'], StaffConstants::PERMISSION_SCREENS['change_requests']['actions']);
        $this->assertDatabaseMissing('app_permissions', ['permission_code' => 'change_requests.create']);

        $org = $this->createOrgHierarchy();
        $targetEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['phone_number' => '770111222'], 'administrative');

        // 1. مستخدم يملك employees.view + change_requests.view فقط -> يُرفض (403)
        $viewerOnlyRole = AppRole::create([
            'role_code' => 'CR_VIEWER_'.Str::upper(Str::random(5)),
            'role_name' => 'مستعرض فقط '.Str::random(4),
            'default_scope_level' => 'faculty',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $viewerOnlyRole->permissions()->sync(
            AppPermission::whereIn('permission_code', ['employees.view', 'change_requests.view'])
                ->pluck('permission_id')->all()
        );
        $viewerOnlyUser = AppUser::create([
            'username' => 'cr_viewer_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('secret123'),
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $viewerOnlyUser->roles()->sync([$viewerOnlyRole->role_id]);

        $this->actingAsAppUser($viewerOnlyUser);
        $this->postJson(route('change_requests.store'), [
            'employee_id' => $targetEmp->employee_id,
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '770999888'],
        ])->assertForbidden();

        // 2. مستخدم يملك employees.update ضمن النطاق -> ينجح بدون change_requests.create
        $editorRole = AppRole::create([
            'role_code' => 'EMP_EDITOR_'.Str::upper(Str::random(5)),
            'role_name' => 'محرر كادر '.Str::random(4),
            'default_scope_level' => 'faculty',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $editorRole->permissions()->sync(
            AppPermission::whereIn('permission_code', ['employees.view', 'employees.update'])
                ->pluck('permission_id')->all()
        );
        $editorUser = AppUser::create([
            'username' => 'emp_editor_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('secret123'),
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $editorUser->roles()->sync([$editorRole->role_id]);

        $this->actingAsAppUser($editorUser);
        $this->postJson(route('change_requests.store'), [
            'employee_id' => $targetEmp->employee_id,
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '770555666'],
        ])->assertOk();

        // 3. مستخدم يملك archive.create فقط -> لا يستطيع تعديل employees ولكن يستطيع طلب معاينة documents
        $archRole = AppRole::create([
            'role_code' => 'ARCH_ONLY_'.Str::upper(Str::random(5)),
            'role_name' => 'أرشيفي '.Str::random(4),
            'default_scope_level' => 'faculty',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $archRole->permissions()->sync(
            AppPermission::whereIn('permission_code', ['archive.view', 'archive.create'])
                ->pluck('permission_id')->all()
        );
        $archUser = AppUser::create([
            'username' => 'arch_only_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('secret123'),
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $archUser->roles()->sync([$archRole->role_id]);

        $this->assertFalse($archUser->canSubmitChangeRequestFor($targetEmp, 'employees', 'personal_data'));
        $this->assertTrue($archUser->canSubmitChangeRequestFor($targetEmp, 'documents', 'document_upload'));

        // 4. مستخدم يملك decisions.create فقط -> يستطيع طلب employee_decisions فقط
        $decRole = AppRole::create([
            'role_code' => 'DEC_ONLY_'.Str::upper(Str::random(5)),
            'role_name' => 'قانوني '.Str::random(4),
            'default_scope_level' => 'faculty',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $decRole->permissions()->sync(
            AppPermission::whereIn('permission_code', ['decisions.view', 'decisions.create'])
                ->pluck('permission_id')->all()
        );
        $decUser = AppUser::create([
            'username' => 'dec_only_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('secret123'),
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $decUser->roles()->sync([$decRole->role_id]);

        $this->assertFalse($decUser->canSubmitChangeRequestFor($targetEmp, 'employees', 'personal_data'));
        $this->assertTrue($decUser->canSubmitChangeRequestFor($targetEmp, 'employee_decisions', 'decision_data'));
    }
}
