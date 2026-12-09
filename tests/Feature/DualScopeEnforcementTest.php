<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\DecisionType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Services\ReportMatrixService;
use App\Services\StatisticsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DualScopeEnforcementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_collective_decision_member_names_are_limited_to_visible_staff(): void
    {
        $org = $this->createOrgHierarchy();
        $employeeA = $this->createEmployeeInUnit(
            $org['deptA1']->organizational_unit_id,
            ['full_name_ar' => 'داخل نطاق الكلية أ'],
            'academic'
        );
        $employeeB = $this->createEmployeeInUnit(
            $org['deptB1']->organizational_unit_id,
            ['full_name_ar' => 'خارج نطاق الكلية أ'],
            'academic'
        );

        $decision = EmployeeDecision::create([
            'employee_id' => $employeeA->employee_id,
            'decision_type_id' => DecisionType::query()->value('decision_type_id'),
            'decision_number' => 'COLLECTIVE-SCOPE-'.Str::upper(Str::random(5)),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
            'created_at' => now(),
        ]);
        $decision->employees()->sync([$employeeA->employee_id, $employeeB->employee_id]);

        $user = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id
        );
        $this->actingAsAppUser($user);

        $response = $this->get(route('decisions.index'));
        $response->assertOk();
        $response->assertSee($employeeA->full_name_ar);
        $response->assertDontSee($employeeB->full_name_ar);

        $this->get(route('decisions.index', ['search' => $employeeB->full_name_ar]))
            ->assertOk()
            ->assertDontSee($decision->decision_number);
    }

    public function test_master_data_permissions_are_removed_for_non_university_scope_in_role_and_user_matrices(): void
    {
        $this->actingAsSuperAdmin();
        $role = AppRole::create([
            'role_code' => 'MATRIX_FACULTY_'.Str::upper(Str::random(4)),
            'role_name' => 'دور مصفوفة كلية '.Str::random(4),
            'default_scope_level' => 'faculty',
            'allowed_staff_types' => ['academic'],
        ]);
        $masterView = AppPermission::where('permission_code', 'master_data.view')->firstOrFail();
        $employeeView = AppPermission::where('permission_code', 'employees.view')->firstOrFail();

        $this->post(route('users.role_permissions.update'), [
            'role_id' => $role->role_id,
            'scope_configured' => '1',
            'default_scope_level' => 'faculty',
            'allowed_staff_types' => ['academic'],
            'permissions' => [$masterView->permission_id, $employeeView->permission_id],
        ])->assertRedirect();

        $role->refresh();
        $this->assertTrue($role->permissions->contains('permission_id', $employeeView->permission_id));
        $this->assertFalse($role->permissions->contains('permission_id', $masterView->permission_id));

        $user = AppUser::create([
            'username' => 'matrix_department_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'self',
            'allowed_staff_types' => ['administrative'],
        ]);

        $this->post(route('users.direct_permissions.update', $user->user_id), [
            'scope_configured' => '1',
            'scope_level' => 'self',
            'allowed_staff_types' => ['administrative'],
            'permissions' => [$masterView->permission_id, $employeeView->permission_id],
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->directPermissions->contains('permission_id', $employeeView->permission_id));
        $this->assertFalse($user->fresh()->directPermissions->contains('permission_id', $masterView->permission_id));
    }

    public function test_master_data_is_closed_when_scope_is_not_university_wide(): void
    {
        $role = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();
        $permission = AppPermission::where('permission_code', 'master_data.view')->first();

        $user = AppUser::create([
            'username' => 'faculty_master_scope_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'data_domain' => 'all',
        ]);
        $user->roles()->sync([$role->role_id]);
        if ($permission) {
            $user->directPermissions()->sync([$permission->permission_id]);
        }
        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));

        $this->get(route('master_data.index'))->assertRedirect(route('dashboard'));
        $this->getJson(route('master_data.tree.nodes'))->assertStatus(403);

        $user->update(['scope_level' => 'department']);
        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));
        $this->get(route('master_data.index'))->assertRedirect(route('dashboard'));

        $user->update(['scope_level' => 'self']);
        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));
        $this->get(route('master_data.index'))->assertRedirect(route('dashboard'));

        $user->update(['scope_level' => 'university']);
        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));
        $this->get(route('master_data.index'))->assertOk();
    }

    public function test_academic_affairs_dashboard_and_star1_matrices_exclude_administrative_and_retired_staff(): void
    {
        $org = $this->createOrgHierarchy();
        $acadA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. أكاديمي نطاق'], 'academic');
        $admA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'م. إداري نطاق'], 'administrative');

        $retired = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. متقاعد نطاق', 'is_active_record' => false], 'academic');
        $retiredStatus = EmploymentStatus::where('status_code', 'RETIRED')->firstOrFail();
        EmploymentRecord::where('employee_id', $retired->employee_id)->update([
            'employment_status_id' => $retiredStatus->employment_status_id,
        ]);

        $acadUser = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $acadUser->update(['allowed_staff_types' => ['academic']]);
        $this->actingAsAppUser($acadUser->fresh(['roles.permissions', 'directPermissions']));

        $facultyUnitIds = [$org['facultyA']->organizational_unit_id, $org['deptA1']->organizational_unit_id, $org['deptA2']->organizational_unit_id];

        $stats = app(StatisticsService::class);
        $metrics = $stats->getDashboardMetrics([
            'scope_unit_ids' => $facultyUnitIds,
            'allowed_staff_types' => ['academic'],
            'data_domain' => 'academic',
        ], true);

        $this->assertSame(2, $metrics['totalEmployees']);
        $this->assertSame(2, $metrics['academicCount']);
        $this->assertSame(0, $metrics['adminCount']);
        $this->assertSame(2, $metrics['excelMatrices']['gender']['total']);
        $this->assertSame(2, $metrics['excelMatrices']['ranks']['total']);
        $this->assertSame(2, $metrics['excelMatrices']['academicStatus']['total']);

        $star1 = app(ReportMatrixService::class)->getSummaryStar1(null, $facultyUnitIds, ['academic'], 'academic');
        $this->assertSame(2, $star1['totalStaff']);

        // الشاشة الرئيسية للمستخدم تعرض نطاق العرض والبيانات المفلترة فقط
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('أكاديمي')
            ->assertDontSee($admA->full_name_ar);
    }

    public function test_multi_select_categories_with_college_scope_enforces_visibility_and_blocks_cross_scope_writes(): void
    {
        $org = $this->createOrgHierarchy();
        $acadA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. كلية أ أكاديمي'], 'academic');
        $admA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'م. كلية أ إداري'], 'administrative');
        $acadB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, ['full_name_ar' => 'د. كلية ب أكاديمي'], 'academic');

        $retiredA = $this->createEmployeeInUnit($org['deptA2']->organizational_unit_id, ['full_name_ar' => 'د. كلية أ متقاعد', 'is_active_record' => false], 'academic');
        $retiredStatus = EmploymentStatus::where('status_code', 'RETIRED')->firstOrFail();
        EmploymentRecord::where('employee_id', $retiredA->employee_id)->update([
            'employment_status_id' => $retiredStatus->employment_status_id,
        ]);

        // مستخدم على نطاق كلية أ + فئة الأكاديميين (تشمل المتقاعدين الأكاديميين ولا تعزلهم، وتشمل المتعاقدين الأكاديميين)
        $user = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $user->update([
            'allowed_staff_types' => ['academic'],
            'data_domain' => 'academic',
        ]);
        $user->refresh();
        $this->actingAsAppUser($user);

        // يرى الأكاديمي والمتقاعد الأكاديمي في كلية أ، ولا يرى الإداري في كلية أ ولا الأكاديمي في كلية ب
        $visibleIds = Employee::visibleTo($user)->pluck('employee_id')->all();
        $this->assertContains($acadA->employee_id, $visibleIds);
        $this->assertContains($retiredA->employee_id, $visibleIds);
        $this->assertNotContains($admA->employee_id, $visibleIds);
        $this->assertNotContains($acadB->employee_id, $visibleIds);

        // إحصائيات الكلية تشمل الأكاديمي + المتقاعد الأكاديمي = 2
        $metrics = app(StatisticsService::class)->getDashboardMetrics([
            'scope_unit_ids' => $user->accessibleUnitIds(),
            'allowed_staff_types' => $user->effectiveStaffTypes(),
        ], true);
        $this->assertSame(2, $metrics['totalEmployees']);

        // يُمنع من تعديل موظف إداري في نفس الكلية أو موظف في كلية أخرى
        $this->put(route('employees.update.basic', $admA->employee_id), [
            'full_name_ar' => 'محاولة تعديل إداري',
            'gender' => 'male',
        ])->assertStatus(403);

        $this->put(route('employees.update.basic', $acadB->employee_id), [
            'full_name_ar' => 'محاولة تعديل كلية أخرى',
            'gender' => 'male',
        ])->assertStatus(403);

        // يُمنع من إنشاء موظف إداري ضمن نطاق أكاديمي فقط
        $status = EmploymentStatus::where('status_code', 'ACTIVE')->firstOrFail();
        $this->post(route('employees.store'), [
            'full_name_ar' => 'موظف إداري مرفوض',
            'gender' => 'male',
            'staff_type' => 'administrative',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'employment_status_id' => $status->employment_status_id,
            'start_date' => '2026-01-01',
        ])->assertSessionHasErrors('staff_type');
    }

    public function test_permissions_matrix_saves_role_and_user_dual_scope_and_api_enforces_it(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. api أكاديمي'], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'م. api إداري'], 'administrative');

        $role = AppRole::create([
            'role_code' => 'CUSTOM_FAC_SCOPE_'.Str::upper(Str::random(4)),
            'role_name' => 'دور مزدوج '.Str::random(4),
        ]);
        $viewDashPerm = AppPermission::where('permission_code', 'dashboard.view')->firstOrFail();
        $viewEmpPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $viewRepPerm = AppPermission::where('permission_code', 'reports.view')->firstOrFail();

        // حفظ النطاق المزدوج للدور من مصفوفة الصلاحيات (أكاديمي + إداري = ['all'])
        $this->post(route('users.role_permissions.update'), [
            'role_id' => $role->role_id,
            'scope_configured' => '1',
            'default_scope_level' => 'faculty',
            'allowed_staff_types' => ['academic', 'administrative'],
            'permissions' => [$viewDashPerm->permission_id, $viewEmpPerm->permission_id, $viewRepPerm->permission_id],
        ])->assertRedirect();

        $role->refresh();
        $this->assertSame('faculty', $role->default_scope_level);
        $this->assertSame(['all'], $role->allowed_staff_types);

        // إنشاء مستخدم بهذا الدور وتخصيص الكلية أ له، ثم التحقق من effectiveStaffTypes و visibleTo
        $user = AppUser::create([
            'username' => 'dual_api_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'scope_level' => 'department',
            'scope_unit_id' => $org['deptA1']->organizational_unit_id,
            'data_domain' => 'administrative',
            'allowed_staff_types' => ['administrative'],
            'is_active' => true,
        ]);
        $user->roles()->sync([$role->role_id]);

        $this->assertSame(['administrative'], $user->effectiveStaffTypes());
        $this->assertSame(1, Employee::visibleTo($user)->count());
    }
}
