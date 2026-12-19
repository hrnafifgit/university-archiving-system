<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Support\StaffConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EmployeePermissionVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_elevating_employee_self_role_in_matrix_without_apply_scope_checkbox_upgrades_self_user_and_shows_all_granted_screens(): void
    {
        $org = $this->createOrgHierarchy();
        $empSelf = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'موظف اختبار الصلاحيات']);
        $empOther = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'زميل الكلية المرقى']);

        $admin = $this->actingAsSuperAdmin();
        $empUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empSelf, 'self');
        $employeeRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();

        $permIds = AppPermission::whereIn('permission_code', [
            'dashboard.view',
            'employees.view',
            'decisions.view',
            'reports.view',
            'archive.view',
            'change_requests.view',
            'master_data.view',
        ])->pluck('permission_id')->all();

        $this->post(route('users.role_permissions.update'), [
            'role_id' => $employeeRole->role_id,
            'default_scope_level' => 'university',
            'allowed_staff_types' => array_keys(StaffConstants::STAFF_CATEGORY_OPTIONS),
            'scope_configured' => '1',
            'permissions' => $permIds,
        ])->assertRedirect();

        $empUser->refresh();
        $this->assertSame('university', $empUser->scope_level);
        $this->assertFalse($empUser->isSelfOnly());
        $this->assertTrue($empUser->hasElevatedPermissions());
        $this->assertTrue($empUser->canAccessEmployeesDirectory());
        $this->assertContains('dashboard.view', $empUser->effectivePermissions());
        $this->assertContains('decisions.view', $empUser->effectivePermissions());
        $this->assertContains('reports.view', $empUser->effectivePermissions());
        $this->assertContains('master_data.view', $empUser->effectivePermissions());

        $this->actingAsAppUser($empUser);

        $dashboard = $this->get(route('dashboard'));
        $dashboard->assertStatus(200);
        $dashboard->assertDontSee('بوابة الكادر الذاتية');
        $dashboard->assertSee('href="'.route('dashboard').'"', false);
        $dashboard->assertSee('href="'.route('employees.index').'"', false);
        $dashboard->assertSee('href="'.route('decisions.index').'"', false);
        $dashboard->assertSee('href="'.route('reports.index', ['type' => 'individual']).'"', false);
        $dashboard->assertSee('href="'.route('archive.index').'"', false);
        $dashboard->assertSee('href="'.route('change_requests.index').'"', false);
        $dashboard->assertSee('href="'.route('master_data.index').'"', false);
        $dashboard->assertDontSee('href="'.route('users.index').'"', false);
        $dashboard->assertDontSee('href="'.route('maintenance.backups.index').'"', false);

        $this->get(route('employees.index', ['search' => $empOther->full_name_ar]))
            ->assertStatus(200)
            ->assertSee($empOther->full_name_ar);

        $this->get(route('decisions.index'))->assertStatus(200);
        $this->get(route('reports.index', ['type' => 'individual']))->assertStatus(200);
        $this->get(route('archive.index'))->assertStatus(200);
        $this->get(route('change_requests.index'))->assertStatus(200);
        $this->get(route('master_data.index'))->assertStatus(200);
    }

    public function test_granting_direct_permissions_to_employee_user_preserves_dashboard_view_and_shows_all_granted_screens_even_at_self_scope(): void
    {
        $org = $this->createOrgHierarchy();
        $empSelf = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'موظف مباشر الصلاحيات']);

        $admin = $this->actingAsSuperAdmin();
        $empUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empSelf, 'self');

        // محاكاة مصفوفة المستخدمين: صلاحيات الكادر/الأرشيف موروثة من الدور وتُرسل فقط الصلاحيات الإضافية المباشرة
        $directIds = AppPermission::whereIn('permission_code', [
            'dashboard.view',
            'decisions.view',
            'reports.view',
            'master_data.view',
        ])->pluck('permission_id')->all();

        $this->post(route('users.direct_permissions.update', $empUser->user_id), [
            'scope_level' => 'self',
            'scope_configured' => '1',
            'allowed_staff_types' => [],
            'permissions' => $directIds,
        ])->assertRedirect();

        $empUser->refresh();
        $this->assertTrue($empUser->hasElevatedPermissions());
        $this->assertTrue($empUser->canAccessEmployeesDirectory());
        $this->assertTrue($empUser->canAccessArchiveDirectory());
        $this->assertContains('dashboard.view', $empUser->directPermissionCodes());
        $this->assertContains('decisions.view', $empUser->directPermissionCodes());
        $this->assertContains('reports.view', $empUser->directPermissionCodes());
        $this->assertNotContains('master_data.view', $empUser->directPermissionCodes());

        $this->actingAsAppUser($empUser);

        $dashboard = $this->get(route('dashboard'));
        $dashboard->assertStatus(200);
        $dashboard->assertDontSee('بوابة الكادر الذاتية');
        $dashboard->assertSee('href="'.route('dashboard').'"', false);
        $dashboard->assertSee('href="'.route('employees.index').'"', false);
        $dashboard->assertSee('href="'.route('decisions.index').'"', false);
        $dashboard->assertSee('href="'.route('reports.index', ['type' => 'individual']).'"', false);
        $dashboard->assertSee('href="'.route('archive.index').'"', false);
        $dashboard->assertSee('href="'.route('change_requests.index').'"', false);
        $dashboard->assertDontSee('href="'.route('master_data.index').'"', false);

        $this->get(route('employees.index'))->assertStatus(200);
        $this->get(route('decisions.index'))->assertStatus(200);
        $this->get(route('reports.index', ['type' => 'individual']))->assertStatus(200);
        $this->get(route('archive.index'))->assertStatus(200);
        $this->get(route('master_data.index'))->assertRedirect(route('dashboard'));
    }

    public function test_permissions_matrix_renders_dashboard_screen_for_employee_self_role_and_user_modes(): void
    {
        $org = $this->createOrgHierarchy();
        $empSelf = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $admin = $this->actingAsSuperAdmin();
        $empUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empSelf, 'self');
        $employeeRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();

        $roleMatrix = $this->get(route('users.index', [
            'tab' => 'matrix',
            'mode' => 'roles',
            'role_id' => $employeeRole->role_id,
        ]));
        $roleMatrix->assertStatus(200);
        $roleMatrix->assertSee('data-perm-code="dashboard.view"', false);
        $roleMatrix->assertSee('data-perm-code="decisions.view"', false);
        $roleMatrix->assertSee('data-perm-code="reports.view"', false);
        $roleMatrix->assertSee('data-perm-code="master_data.view"', false);

        $userMatrix = $this->get(route('users.index', [
            'tab' => 'matrix',
            'mode' => 'users',
            'user_id' => $empUser->user_id,
        ]));
        $userMatrix->assertStatus(200);
        $userMatrix->assertSee('data-perm-code="dashboard.view"', false);
        $userMatrix->assertSee('data-perm-code="decisions.view"', false);
        $userMatrix->assertSee('data-perm-code="reports.view"', false);
        $userMatrix->assertSee('data-perm-code="master_data.view"', false);
    }

    public function test_untouched_default_employee_self_user_remains_strictly_isolated_in_self_portal(): void
    {
        $org = $this->createOrgHierarchy();
        $empSelf = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empSelf, 'self');

        $this->assertFalse($selfUser->hasElevatedPermissions());
        $this->assertFalse($selfUser->canAccessEmployeesDirectory());
        $this->assertFalse($selfUser->canAccessArchiveDirectory());

        $this->actingAsAppUser($selfUser);

        $this->get(route('dashboard'))->assertRedirect(route('profile.self'));
        $profile = $this->get(route('profile.self'));
        $profile->assertStatus(200);
        $profile->assertDontSee('بوابة الكادر الذاتية');
        $profile->assertSee('href="'.route('profile.self').'"', false);
        $profile->assertSee('href="'.route('change_requests.index').'"', false);
        $profile->assertDontSee('href="'.route('employees.index').'"', false);
        $profile->assertDontSee('href="'.route('decisions.index').'"', false);
        $profile->assertDontSee('href="'.route('reports.index', ['type' => 'individual']).'"', false);
        $profile->assertDontSee('href="'.route('master_data.index').'"', false);
        $profile->assertDontSee('href="'.route('maintenance.backups.index').'"', false);
        $profile->assertDontSee('href="'.route('users.index').'"', false);
        $profile->assertSee('data-nav-tab="profile"', false);
        $profile->assertSee('data-nav-tab="account"', false);
        $profile->assertDontSee('id="header-alerts-popover"', false);

        // عند التنقل عبر PJAX إلى الاعتمادات تبقى التبويبات الإضافية ظاهرة
        $pjaxChanges = $this->withHeaders(['X-Pjax-Partial' => '1'])
            ->get(route('change_requests.index'))
            ->assertOk();
        $pjaxChanges->assertSee('data-nav-tab="profile"', false);
        $pjaxChanges->assertSee('data-nav-tab="account"', false);

        $this->get(route('employees.index'))->assertRedirect(route('profile.self'));
    }

    public function test_user_with_employees_update_without_create_receives_shared_edit_modals_on_employee_show(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $role = AppRole::create([
            'role_code' => 'EDITOR_ONLY_TEST',
            'role_name' => 'محرر اختباري',
            'default_scope_level' => 'university',
        ]);
        $permIds = AppPermission::whereIn('permission_code', ['employees.view', 'employees.update'])
            ->pluck('permission_id')
            ->all();
        $role->permissions()->sync($permIds);

        $editor = $this->createScopedUser('university', 'EDITOR_ONLY_TEST', null, null, 'all', [
            'employees.view',
            'employees.update',
        ]);
        $this->assertTrue($editor->hasPermission('employees.update'));
        $this->assertFalse($editor->hasPermission('employees.create'));
        $this->actingAsAppUser($editor);

        $response = $this->get(route('employees.show', $emp->employee_id))->assertOk();
        $response->assertSee('id="modal-contract"', false);
        $response->assertSee('id="modal-unit-assignment"', false);
        $response->assertSee('id="modal-rank-history"', false);
        $response->assertDontSee('id="modal-new-assignment"', false);
        $response->assertDontSee('id="modal-new-qual"', false);
    }
}
