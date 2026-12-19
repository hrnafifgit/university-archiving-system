<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardPermissionEnforcementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_with_dashboard_view_can_access_admin_dashboard_and_sees_nav_link(): void
    {
        $role = AppRole::create([
            'role_code' => 'ROLE_WITH_DASH_'.Str::upper(Str::random(6)),
            'role_name' => 'دور مع رئيسية '.Str::random(8),
        ]);
        $dashPerm = AppPermission::where('permission_code', 'dashboard.view')->firstOrFail();
        $role->permissions()->sync([$dashPerm->permission_id]);

        $user = AppUser::create([
            'username' => 'u_dash_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('password'),
            'is_active' => true,
            'scope_level' => 'university',
        ]);
        $user->roles()->sync([$role->role_id]);

        $response = $this->withSession([
            'logged_user_id' => $user->user_id,
            'logged_username' => $user->username,
            'logged_role_code' => $role->role_code,
            'logged_role_codes' => [$role->role_code],
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => $user->effectivePermissions(),
        ])->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertSee('الرئيسية');
        $response->assertSee('لوحة التحكم والمؤشرات');
    }

    public function test_user_without_dashboard_view_is_redirected_to_fallback_and_cannot_see_nav_link(): void
    {
        $role = AppRole::create([
            'role_code' => 'ROLE_NO_DASH_'.Str::upper(Str::random(6)),
            'role_name' => 'دور بدون رئيسية '.Str::random(8),
        ]);
        $empPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $role->permissions()->sync([$empPerm->permission_id]);

        $user = AppUser::create([
            'username' => 'u_nodash_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('password'),
            'is_active' => true,
            'scope_level' => 'faculty',
        ]);
        $user->roles()->sync([$role->role_id]);

        $response = $this->withSession([
            'logged_user_id' => $user->user_id,
            'logged_username' => $user->username,
            'logged_role_code' => $role->role_code,
            'logged_role_codes' => [$role->role_code],
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => $user->effectivePermissions(),
        ])->get(route('dashboard'));

        $response->assertRedirect(route('employees.index'));
        $response->assertSessionMissing('error');

        // استعراض صفحة الكادر والتأكد من اختفاء رابط "الرئيسية"
        $employeesPage = $this->withSession([
            'logged_user_id' => $user->user_id,
            'logged_username' => $user->username,
            'logged_role_code' => $role->role_code,
            'logged_role_codes' => [$role->role_code],
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => $user->effectivePermissions(),
        ])->get(route('employees.index'));

        $employeesPage->assertStatus(200);
        $employeesPage->assertDontSee('>الرئيسية<', false);
    }

    public function test_self_employee_without_dashboard_view_still_sees_self_portal(): void
    {
        $user = AppUser::whereNotNull('employee_id')
            ->where('scope_level', 'self')
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('role_code', 'EMPLOYEE_SELF'))
            ->with(['roles', 'employee'])
            ->first();

        if (! $user) {
            $emp = Employee::whereDoesntHave('userAccount')->first()
                ?? $this->createEmployeeInUnit($this->createOrgHierarchy()['deptA1']->organizational_unit_id);
            $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp, 'self');
        }

        $response = $this->withSession([
            'logged_user_id' => $user->user_id,
            'logged_username' => $user->username,
            'logged_role_code' => 'EMPLOYEE_SELF',
            'logged_role_codes' => ['EMPLOYEE_SELF'],
            'logged_is_super_admin' => false,
            'logged_is_self' => true,
            'logged_employee_id' => $user->employee_id,
            'logged_permissions' => $user->effectivePermissions(),
        ])->get(route('dashboard'));

        $response->assertRedirect(route('profile.self'));
        $profileResp = $this->followingRedirects()->withSession([
            'logged_user_id' => $user->user_id,
            'logged_username' => $user->username,
            'logged_role_code' => 'EMPLOYEE_SELF',
            'logged_role_codes' => ['EMPLOYEE_SELF'],
            'logged_is_super_admin' => false,
            'logged_is_self' => true,
            'logged_employee_id' => $user->employee_id,
            'logged_permissions' => $user->effectivePermissions(),
        ])->get(route('dashboard'));
        $profileResp->assertOk();
        $profileResp->assertDontSee('بوابة الكادر الذاتية');
        $profileResp->assertDontSee('لوحة التحكم والمؤشرات');
    }

    public function test_self_only_user_with_dashboard_view_still_sees_only_self_portal(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $user = $this->createScopedUser(
            'self',
            'EMPLOYEE_SELF',
            $org['deptA1']->organizational_unit_id,
            $employee,
            'self',
            ['dashboard.view']
        );

        $this->actingAsAppUser($user);
        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('profile.self'));
        $profileResp = $this->get(route('profile.self'));
        $profileResp->assertOk();
        $profileResp->assertDontSee('بوابة الكادر الذاتية');
        $profileResp->assertDontSee('dashboard-summary-grid');
    }

    public function test_login_redirects_user_without_dashboard_view_directly_to_their_authorized_screen(): void
    {
        $role = AppRole::create([
            'role_code' => 'ROLE_LOGIN_TEST_'.Str::upper(Str::random(6)),
            'role_name' => 'دور تسجيل دخول '.Str::random(8),
        ]);
        $empPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $role->permissions()->sync([$empPerm->permission_id]);

        $plainPass = 'Secret123!';
        $user = AppUser::create([
            'username' => 'u_login_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make($plainPass),
            'is_active' => true,
            'scope_level' => 'faculty',
        ]);
        $user->roles()->sync([$role->role_id]);

        $response = $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => $plainPass,
        ]);

        // يُوجّه مباشرة وبسلاسة إلى شاشة الكادر المصرح له بها مع رسالة الترحيب ودون أي تحذيرات
        $response->assertRedirect(route('employees.index'));
        $response->assertSessionHas('success');
        $response->assertSessionMissing('error');
    }
}
