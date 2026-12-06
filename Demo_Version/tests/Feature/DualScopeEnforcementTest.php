<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\ApiToken;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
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

        $this->assertSame(1, $metrics['totalEmployees']);
        $this->assertSame(1, $metrics['academicCount']);
        $this->assertSame(0, $metrics['adminCount']);
        $this->assertSame(1, $metrics['excelMatrices']['gender']['total']);
        $this->assertSame(1, $metrics['excelMatrices']['ranks']['total']);
        $this->assertSame(1, $metrics['excelMatrices']['academicStatus']['total']);

        $star1 = app(ReportMatrixService::class)->getSummaryStar1(null, $facultyUnitIds, ['academic'], 'academic');
        $this->assertSame(1, $star1['totalStaff']);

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

        // مستخدم على نطاق كلية أ + فئات متعددة (أكاديمي + متقاعدين)
        $user = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $user->update([
            'allowed_staff_types' => ['academic', 'retired'],
            'data_domain' => 'all',
        ]);
        $user->refresh();
        $this->actingAsAppUser($user);

        // يرى الأكاديمي والمتقاعد في كلية أ، ولا يرى الإداري في كلية أ ولا الأكاديمي في كلية ب
        $visibleIds = Employee::visibleTo($user)->pluck('employee_id')->all();
        $this->assertContains($acadA->employee_id, $visibleIds);
        $this->assertContains($retiredA->employee_id, $visibleIds);
        $this->assertNotContains($admA->employee_id, $visibleIds);
        $this->assertNotContains($acadB->employee_id, $visibleIds);

        // إحصائيات الكلية تشمل الأكاديمي + المتقاعد = 2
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

        // يُمنع من إنشاء موظف إداري ضمن نطاق أكاديمي+متقاعدين فقط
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

        // حفظ النطاق المزدوج للدور من مصفوفة الصلاحيات
        $this->post(route('users.role_permissions.update'), [
            'role_id' => $role->role_id,
            'scope_configured' => '1',
            'default_scope_level' => 'faculty',
            'allowed_staff_types' => ['academic', 'retired'],
            'permissions' => [$viewDashPerm->permission_id, $viewEmpPerm->permission_id, $viewRepPerm->permission_id],
        ])->assertRedirect();

        $role->refresh();
        $this->assertSame('faculty', $role->default_scope_level);
        $this->assertSame(['academic', 'retired'], $role->allowed_staff_types);

        // إنشاء مستخدم بهذا الدور وتخصيص الكلية أ له، ثم اختبار API stats و me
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

        $plainToken = 'test_dual_'.Str::random(32);
        ApiToken::create([
            'user_id' => $user->user_id,
            'token_name' => 'DualScopeTest',
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => 'read,write,admin',
            'expires_at' => now()->addDay(),
        ]);

        $headers = ['Authorization' => 'Bearer '.$plainToken];

        $this->getJson('/api/v1/me', $headers)
            ->assertOk()
            ->assertJsonPath('data.scope_level', 'department')
            ->assertJsonPath('data.allowed_staff_types', ['administrative']);

        $this->getJson('/api/v1/stats/dashboard', $headers)
            ->assertOk()
            ->assertJsonPath('data.total_employees', 1)
            ->assertJsonPath('data.academic_count', 0)
            ->assertJsonPath('data.admin_count', 1);
    }
}
