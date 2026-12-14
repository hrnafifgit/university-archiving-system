<?php

namespace Tests\Feature;

use App\Models\AcademicStaff;
use App\Models\AdministrativeStaff;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use App\Services\AiBridgeService;
use App\Services\ArchiveComplianceService;
use App\Services\ReferenceCacheService;
use App\Services\StatisticsService;
use App\Services\UserAccessPolicyService;
use App\Support\StaffConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Round4DynamicScopeAndDisjointIsaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_db_disjoint_isa_trigger_blocks_inserting_two_subtypes_for_one_employee(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $this->expectException(\Throwable::class);

        AdministrativeStaff::create([
            'employee_id' => $emp->employee_id,
            'admin_appointment_date' => now()->toDateString(),
        ]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_dual_onboarding_records_single_academic_subtype_with_dual_note(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $response = $this->post(route('employees.store'), [
            'full_name_ar' => 'د. أحمد محمد المزدوج الاختباري',
            'gender' => 'male',
            'staff_type' => 'dual',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ]);

        $response->assertRedirect();
        $emp = Employee::where('full_name_ar', 'د. أحمد محمد المزدوج الاختباري')->firstOrFail();

        $this->assertTrue(AcademicStaff::where('employee_id', $emp->employee_id)->exists());
        $this->assertFalse(AdministrativeStaff::where('employee_id', $emp->employee_id)->exists());
        $this->assertStringContainsString('مزدوج', (string) $emp->notes);
    }

    public function test_contractor_visibility_follows_academic_vs_administrative_classification(): void
    {
        $org = $this->createOrgHierarchy();
        $acadContractor = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'job_classification' => 'أكاديمي',
        ], 'hourly');

        $adminContractor = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'job_classification' => 'إداري',
        ], 'hourly');

        $academicUser = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER', null, null, 'academic');
        $hrUser = $this->createScopedUser('university', 'HR_MANAGER', null, null, 'administrative');

        $this->assertTrue($academicUser->canAccessEmployee($acadContractor));
        $this->assertFalse($academicUser->canAccessEmployee($adminContractor));

        $this->assertTrue($hrUser->canAccessEmployee($adminContractor));
        $this->assertFalse($hrUser->canAccessEmployee($acadContractor));

        $acadVisibleIds = Employee::visibleTo($academicUser)->pluck('employees.employee_id')->all();
        $this->assertContains($acadContractor->employee_id, $acadVisibleIds);
        $this->assertNotContains($adminContractor->employee_id, $acadVisibleIds);

        $hrVisibleIds = Employee::visibleTo($hrUser)->pluck('employees.employee_id')->all();
        $this->assertContains($adminContractor->employee_id, $hrVisibleIds);
        $this->assertNotContains($acadContractor->employee_id, $hrVisibleIds);
    }

    public function test_retirement_status_does_not_hide_academic_or_admin_employees(): void
    {
        $org = $this->createOrgHierarchy();
        $retiredAcad = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $retiredStatus = EmploymentStatus::where('status_code', 'RETIRED')->first();
        if ($retiredStatus) {
            EmploymentRecord::where('employee_id', $retiredAcad->employee_id)
                ->update(['employment_status_id' => $retiredStatus->employment_status_id]);
        }

        $academicUser = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER', null, null, 'academic');
        $this->assertTrue($academicUser->canAccessEmployee($retiredAcad->fresh()));

        $stats = app(StatisticsService::class)->getDashboardStaffCounts(
            [$org['deptA1']->organizational_unit_id],
            ['academic'],
            'academic'
        );
        $this->assertSame(1, $stats['total']);
        $this->assertSame(1, $stats['academic']);
        $this->assertSame(1, $stats['inactive']);
    }

    public function test_dynamic_unit_type_scope_enabled_drives_assignable_scopes_and_single_unit_manager(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $deptType = UnitType::where('scope_level', 'department')->firstOrFail();
        $this->assertFalse((bool) $deptType->is_scope_enabled);
        $this->assertArrayNotHasKey('department', StaffConstants::assignableScopeLevels(false));

        // 1. Dynamically enabling department scope unlocks 'department' without code change
        $deptType->update(['is_scope_enabled' => true]);
        ReferenceCacheService::clearCache();
        $this->assertArrayHasKey('department', StaffConstants::assignableScopeLevels(false));

        // 2. Single active unit manager enforcement via UserController
        $facultyRole = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $this->post(route('users.store'), [
            'username' => 'unit_mgr_one',
            'password' => 'Passw0rd123',
            'role_id' => $facultyRole->role_id,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'is_unit_manager' => 1,
            'allowed_staff_types' => ['academic', 'administrative'],
            'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(AppUser::where('username', 'unit_mgr_one')->value('is_unit_manager'));

        // Assigning a SECOND active unit manager on the exact same unit must be blocked
        $this->post(route('users.store'), [
            'username' => 'unit_mgr_two',
            'password' => 'Passw0rd123',
            'role_id' => $facultyRole->role_id,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'is_unit_manager' => 1,
            'allowed_staff_types' => ['academic'],
            'is_active' => 1,
        ])->assertSessionHasErrors(['scope_unit_id']);

        $this->assertFalse(AppUser::where('username', 'unit_mgr_two')->exists());
    }

    public function test_faculty_admin_downgraded_to_self_follows_scope_level_strictly(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $otherEmp = $this->createEmployeeInUnit($org['deptA2']->organizational_unit_id, [], 'academic');

        $downgradedUser = $this->createScopedUser(
            'self',
            'FACULTY_ADMIN',
            null,
            $empA,
            'self'
        );

        $this->assertTrue($downgradedUser->isSelfOnly());
        $this->assertFalse($downgradedUser->isFacultyAdmin());
        $this->assertFalse($downgradedUser->isUniversityAdmin());
        $this->assertTrue($downgradedUser->canAccessEmployee($empA));
        $this->assertFalse($downgradedUser->canAccessEmployee($otherEmp));

        $archiveUser = $this->createScopedUser('university', 'ARCHIVE_OFFICER');
        $this->assertTrue($archiveUser->hasGlobalUnrestrictedAccess());
    }

    public function test_statistics_counts_are_non_overlapping_under_disjoint_isa(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'job_classification' => 'academic',
        ], 'hourly');

        $stats = app(StatisticsService::class);
        $unitIds = [$org['deptA1']->organizational_unit_id];

        $cards = $stats->getDashboardStaffCounts($unitIds, ['all'], 'all');
        $this->assertSame(3, $cards['total']);
        $this->assertSame(1, $cards['academic']);
        $this->assertSame(1, $cards['admin']);
        $this->assertSame(1, $cards['contract']);
        $this->assertSame(0, $cards['multiple']);
        $this->assertSame($cards['total'], $cards['academic'] + $cards['admin'] + $cards['contract']);

        $exclusive = $stats->getExclusiveStaffCategoryCounts($unitIds, ['all'], 'all');
        $this->assertSame(2, $exclusive['academic']);
        $this->assertSame(1, $exclusive['administrative']);
        $this->assertSame(1, $exclusive['contractor_academic']);
        $this->assertSame(0, $exclusive['academic_administrative']);
    }

    public function test_one_to_many_root_university_scope_anchors_super_admin_and_university_roles(): void
    {
        $org = $this->createOrgHierarchy();
        $admin = $this->actingAsSuperAdmin();
        $rootUnit = OrganizationalUnit::rootUnit();
        $this->assertNotNull($rootUnit);

        $this->assertSame('university', $admin->scope_level);
        $this->assertSame($rootUnit->organizational_unit_id, $admin->scope_unit_id);
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertNull($admin->accessibleUnitIds());

        // Multiple university-tier users share the exact same root unit (1:N) without conflict
        $hrRole = AppRole::where('role_code', 'HR_MANAGER')->firstOrFail();
        $acadRole = AppRole::where('role_code', 'ACADEMIC_AFFAIRS_MANAGER')->firstOrFail();

        $this->post(route('users.store'), [
            'username' => 'univ_hr_shared_1',
            'password' => 'Passw0rd123',
            'role_id' => $hrRole->role_id,
            'scope_unit_id' => $rootUnit->organizational_unit_id,
            'allowed_staff_types' => ['administrative'],
            'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->post(route('users.store'), [
            'username' => 'univ_acad_shared_2',
            'password' => 'Passw0rd123',
            'role_id' => $acadRole->role_id,
            'scope_unit_id' => $rootUnit->organizational_unit_id,
            'allowed_staff_types' => ['academic'],
            'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $hrUser = AppUser::where('username', 'univ_hr_shared_1')->firstOrFail();
        $acadUser = AppUser::where('username', 'univ_acad_shared_2')->firstOrFail();

        $this->assertSame('university', $hrUser->scope_level);
        $this->assertSame('university', $acadUser->scope_level);
        $this->assertSame($rootUnit->organizational_unit_id, $hrUser->scope_unit_id);
        $this->assertSame($rootUnit->organizational_unit_id, $acadUser->scope_unit_id);
        $this->assertGreaterThanOrEqual(3, $rootUnit->scopedUsers()->count());

        // Creating a custom role and generalizing its unit scope via apply_scope_to_users updates linked users' unit & level
        $customRole = AppRole::create([
            'role_code' => 'CUSTOM_FAC_'.Str::upper(Str::random(4)),
            'role_name' => 'مسؤول وحدة مخصص',
            'default_scope_level' => 'university',
            'default_scope_unit_id' => $rootUnit->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $customUser = $this->createScopedUser('university', $customRole->role_code);

        $this->post(route('users.role_permissions.update'), [
            'role_id' => $customRole->role_id,
            'default_scope_level' => 'faculty',
            'default_scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'allowed_staff_types' => ['academic'],
            'apply_scope_to_users' => 1,
            'scope_configured' => 1,
        ])->assertSessionHas('success');

        $customUser->refresh();
        $this->assertSame('faculty', $customUser->scope_level);
        $this->assertSame($org['facultyA']->organizational_unit_id, $customUser->scope_unit_id);
        $this->assertSame(['academic'], $customUser->effectiveStaffTypes());
    }

    public function test_unit_type_scope_level_and_enable_toggle_can_be_updated_while_root_university_stays_locked(): void
    {
        $this->actingAsSuperAdmin();

        $deptType = UnitType::where('scope_level', 'department')->firstOrFail();
        $this->put(route('master_data.unit_types.update', $deptType->unit_type_id), [
            'type_name_ar' => $deptType->type_name_ar,
            'scope_level' => 'department',
            'is_scope_enabled' => 1,
            'is_active' => 1,
        ])->assertSessionHas('success');

        $deptType->refresh();
        $this->assertTrue((bool) $deptType->is_scope_enabled);
        $this->assertSame('department', $deptType->scope_level);
        $this->assertArrayHasKey('department', StaffConstants::assignableScopeLevels());

        // Root university type must stay active, university-level, and scope-enabled
        $univType = UnitType::where('scope_level', 'university')->firstOrFail();
        $this->put(route('master_data.unit_types.update', $univType->unit_type_id), [
            'type_name_ar' => $univType->type_name_ar,
            'scope_level' => 'faculty',
            'is_scope_enabled' => 0,
            'is_active' => 0,
        ])->assertSessionHas('success');

        $univType->refresh();
        $this->assertTrue((bool) $univType->is_scope_enabled);
        $this->assertTrue((bool) $univType->is_active);
        $this->assertSame('university', $univType->scope_level);
    }

    public function test_deactivating_unit_with_active_scoped_users_or_root_university_is_blocked(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsSuperAdmin();

        $this->put(route('master_data.units.update', $org['facultyA']->organizational_unit_id), [
            'unit_name_ar' => $org['facultyA']->unit_name_ar,
            'unit_type_id' => $org['facultyA']->unit_type_id,
            'parent_unit_id' => $org['facultyA']->parent_unit_id,
            'is_active' => 0,
        ])->assertSessionHas('error');

        $org['facultyA']->refresh();
        $this->assertTrue((bool) $org['facultyA']->is_active);

        $this->put(route('master_data.units.update', $org['root']->organizational_unit_id), [
            'unit_name_ar' => $org['root']->unit_name_ar,
            'unit_type_id' => $org['root']->unit_type_id,
            'is_active' => 0,
        ])->assertSessionHas('error');

        $org['root']->refresh();
        $this->assertTrue((bool) $org['root']->is_active);
    }

    public function test_archive_compliance_cache_key_isolates_staff_types_in_same_unit(): void
    {
        $org = $this->createOrgHierarchy();
        $acadEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $adminEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');

        $user = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, null, 'academic');
        $user->update(['allowed_staff_types' => ['academic']]);
        $user->refresh();

        $service = app(ArchiveComplianceService::class);
        $acadRows = collect($service->analyze($user)['rows'])->pluck('employee_id')->all();
        $this->assertContains($acadEmp->employee_id, $acadRows);
        $this->assertNotContains($adminEmp->employee_id, $acadRows);

        // Mutate staff types without changing user_id / scope_unit_id — cache key must miss!
        $user->update([
            'allowed_staff_types' => ['administrative'],
            'data_domain' => 'administrative',
        ]);
        $user->refresh();

        $adminRows = collect($service->analyze($user)['rows'])->pluck('employee_id')->all();
        $this->assertContains($adminEmp->employee_id, $adminRows);
        $this->assertNotContains($acadEmp->employee_id, $adminRows);
    }

    public function test_custom_university_role_gets_all_branches_in_reports_and_deep_subunit_resolves_parent_branch(): void
    {
        $org = $this->createOrgHierarchy();
        $reportsPerm = AppPermission::where('permission_code', 'reports.view')->firstOrFail();

        $customUnivRole = AppRole::create([
            'role_code' => 'CUSTOM_UNIV_'.Str::upper(Str::random(4)),
            'role_name' => 'مراجع جامعة مخصص',
            'default_scope_level' => 'university',
            'default_scope_unit_id' => $org['root']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $customUnivRole->permissions()->sync([$reportsPerm->permission_id]);

        $univUser = $this->createScopedUser('university', $customUnivRole->role_code, $org['root']->organizational_unit_id);
        $this->actingAsAppUser($univUser);

        $resp = $this->get(route('reports.index', ['type' => 'roster_19']));
        $resp->assertOk();
        $faculties = $resp->viewData('faculties');
        $this->assertTrue($faculties->contains('organizational_unit_id', $org['facultyA']->organizational_unit_id));
        $this->assertTrue($faculties->contains('organizational_unit_id', $org['facultyB']->organizational_unit_id));

        // 2+ levels below facultyA: facultyA -> deptA1 -> subSection
        $subSection = OrganizationalUnit::create([
            'parent_unit_id' => $org['deptA1']->organizational_unit_id,
            'unit_name_ar' => 'شعبة البرمجيات الاختبارية',
            'unit_type_id' => UnitType::idForCode('department'),
            'is_active' => true,
        ]);

        $empCreatePerm = AppPermission::where('permission_code', 'employees.create')->firstOrFail();
        $subRole = AppRole::create([
            'role_code' => 'SUB_SEC_'.Str::upper(Str::random(4)),
            'role_name' => 'مسؤول شعبة مخصص',
            'default_scope_level' => 'department',
            'default_scope_unit_id' => $subSection->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $subRole->permissions()->sync([$empCreatePerm->permission_id]);

        $subUser = $this->createScopedUser('department', $subRole->role_code, $subSection->organizational_unit_id);
        $topBranches = OrganizationalUnit::accessibleTopBranches($subUser->accessibleUnitIds());
        $this->assertTrue($topBranches->contains('organizational_unit_id', $org['facultyA']->organizational_unit_id));
        $this->assertFalse($topBranches->contains('organizational_unit_id', $org['facultyB']->organizational_unit_id));

        $this->actingAsAppUser($subUser);
        $createResp = $this->get(route('employees.create'));
        $createResp->assertOk();
        $createColleges = $createResp->viewData('colleges');
        $this->assertTrue($createColleges->contains('organizational_unit_id', $org['facultyA']->organizational_unit_id));
        $this->assertFalse($createColleges->contains('organizational_unit_id', $org['facultyB']->organizational_unit_id));
    }

    public function test_ai_bridge_builds_anchored_user_context_with_super_admin_and_university_flags(): void
    {
        $org = $this->createOrgHierarchy();
        $bridge = app(AiBridgeService::class);

        $superAdmin = $this->createScopedUser('university', 'SUPER_ADMIN', $org['root']->organizational_unit_id);
        $superCtx = $bridge->buildUserContext($superAdmin);
        $this->assertTrue($superCtx['is_super_admin']);
        $this->assertTrue($superCtx['is_university_scoped']);
        $this->assertSame('university', $superCtx['scope_level']);
        $this->assertSame(['all'], $superCtx['allowed_staff_types']);

        $facUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, null, 'academic');
        $facUser->update(['allowed_staff_types' => ['academic']]);
        $facUser->refresh();

        $facCtx = $bridge->buildUserContext($facUser);
        $this->assertFalse($facCtx['is_super_admin']);
        $this->assertFalse($facCtx['is_university_scoped']);
        $this->assertSame('faculty', $facCtx['scope_level']);
        $this->assertSame($org['facultyA']->organizational_unit_id, $facCtx['scope_unit_id']);
        $this->assertSame(['academic'], $facCtx['allowed_staff_types']);
    }

    public function test_ai_bridge_serializes_allowed_staff_types_as_a_list(): void
    {
        $org = $this->createOrgHierarchy();
        $superAdmin = $this->createScopedUser('university', 'SUPER_ADMIN', $org['root']->organizational_unit_id);
        $facultyUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, null, 'academic');
        $facultyUser->update(['allowed_staff_types' => ['academic']]);
        $facultyUser->refresh();

        $bridge = app(AiBridgeService::class);

        $this->assertSame(['all'], $bridge->buildUserContext($superAdmin)['allowed_staff_types']);
        $this->assertSame(['academic'], $bridge->buildUserContext($facultyUser)['allowed_staff_types']);
    }

    public function test_custom_university_role_sees_all_faculties_in_contractors_report_and_unit_scope_rank_works(): void
    {
        $org = $this->createOrgHierarchy();
        $reportsPerm = AppPermission::where('permission_code', 'reports.view')->firstOrFail();

        $customUnivRole = AppRole::create([
            'role_code' => 'CUSTOM_CONT_'.Str::upper(Str::random(4)),
            'role_name' => 'مراجع عقود مخصص',
            'default_scope_level' => 'university',
            'default_scope_unit_id' => $org['root']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $customUnivRole->permissions()->sync([$reportsPerm->permission_id]);

        $univUser = $this->createScopedUser('university', $customUnivRole->role_code, $org['root']->organizational_unit_id);
        $this->actingAsAppUser($univUser);

        $resp = $this->get(route('reports.contractors'));
        $resp->assertOk();
        $faculties = $resp->viewData('faculties');
        $this->assertTrue($faculties->contains('organizational_unit_id', $org['facultyA']->organizational_unit_id));
        $this->assertTrue($faculties->contains('organizational_unit_id', $org['facultyB']->organizational_unit_id));

        $policy = app(UserAccessPolicyService::class);
        $this->assertSame(2, $policy->scopeLevelRank('unit'));
        $this->assertGreaterThan($policy->scopeLevelRank('self'), $policy->scopeLevelRank('unit'));
    }
}
