<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Country;
use App\Models\Employee;
use App\Models\HourlyContractor;
use App\Models\UnitType;
use App\Services\ArchiveComplianceService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3BackendOptimizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rbac_auth_payload_caches_with_60s_ttl_and_invalidates_on_permission_change(): void
    {
        $org = $this->createOrgHierarchy();
        $scopedUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        AppUser::forgetAuthCache((string) $scopedUser->user_id);
        $cacheKey = AppUser::authCacheKey((string) $scopedUser->user_id);

        $this->assertFalse(Cache::has($cacheKey));

        $payload = $scopedUser->hydratedAuthPayload();
        $this->assertTrue(Cache::has($cacheKey));
        $this->assertContains('FACULTY_ADMIN', $payload['role_codes']);
        $grantPerm = AppPermission::where('action_key', 'view')
            ->whereNotIn('screen_key', StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS)
            ->orderBy('permission_code')
            ->get()
            ->first(fn (AppPermission $perm): bool => ! $scopedUser->hasPermission($perm->permission_code));

        $this->assertNotNull($grantPerm);
        $this->assertFalse($scopedUser->hasPermission($grantPerm->permission_code));

        $this->actingAsSuperAdmin();
        $this->post(route('users.direct_permissions.update', $scopedUser->user_id), [
            'permissions' => [$grantPerm->permission_id],
        ])->assertRedirect()->assertSessionMissing('error');

        $this->assertFalse(Cache::has($cacheKey));

        $reloadedUser = $scopedUser->fresh();
        $this->assertNotNull($reloadedUser);
        $this->assertTrue($reloadedUser->hasPermission($grantPerm->permission_code));
        $this->assertTrue(Cache::has($cacheKey));

        $this->post(route('users.direct_permissions.update', $scopedUser->user_id), [
            'permissions' => [],
        ])->assertRedirect();

        $this->assertFalse(Cache::has($cacheKey));
        $this->assertFalse($scopedUser->fresh()->hasPermission($grantPerm->permission_code));
    }

    public function test_workflow_contractor_contracts_syncs_primary_contract_without_duplicate_trigger_insert(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        $this->assertSame(0, HourlyContractor::where('employee_id', $employee->employee_id)->count());
        $this->assertSame(0, ContractorContract::where('employee_id', $employee->employee_id)->count());

        $contractStart = now()->toDateString();
        $contractEnd = now()->addMonths(6)->toDateString();

        $changeRequest = WorkflowService::submitChangeRequest(
            $facultyAdmin,
            $employee,
            'hourly_data',
            [
                'wage_system' => 'hourly',
                'approved_wage' => 6500,
                'weekly_hours' => 14,
                'contract_start_date' => $contractStart,
                'contract_end_date' => $contractEnd,
                'notes' => 'اختبار مزامنة العقد الأساسي بدون تكرار',
            ],
            'contractor_contracts'
        );

        $hrRole = AppRole::where('role_code', 'HR_MANAGER')->firstOrFail();
        $hrManager = AppUser::create([
            'username' => 'hr_p3_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'university',
            'data_domain' => 'administrative',
        ]);
        $hrManager->roles()->sync([$hrRole->role_id]);

        WorkflowService::processApproval($changeRequest, $hrManager, 'approved', 'university', 'اعتماد شؤون الموظفين');

        $superAdmin = $this->actingAsSuperAdmin();
        WorkflowService::processApproval($changeRequest->fresh(), $superAdmin, 'approved', 'system', 'اعتماد نهائي');

        $this->assertSame('applied', $changeRequest->fresh()?->status);
        $this->assertSame(1, HourlyContractor::where('employee_id', $employee->employee_id)->count());
        $this->assertSame(1, ContractorContract::where('employee_id', $employee->employee_id)->count());

        $contract = ContractorContract::where('employee_id', $employee->employee_id)->firstOrFail();
        $this->assertSame('hourly', $contract->wage_system);
        $this->assertEquals(6500.00, (float) $contract->approved_wage);
        $this->assertSame(14, (int) $contract->weekly_hours);
    }

    public function test_self_registration_dispatches_accreditation_and_final_approval_activates_employee_and_user(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::lower(Str::random(6));
        $username = 'selfreg_'.$suffix;
        $fullName = 'د. مسجل ذاتياً '.Str::upper($suffix);

        $this->post(route('register.post'), [
            'full_name_ar' => $fullName,
            'username' => $username,
            'password' => 'StrongPass99',
            'password_confirmation' => 'StrongPass99',
            'staff_type' => 'academic',
            'national_id' => '99'.random_int(10000000, 99999999),
            'employee_number' => 'REG-'.Str::upper($suffix),
            'phone_number' => '77'.random_int(1000000, 9999999),
            'gender' => 'male',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect(route('login'));

        $employee = Employee::where('full_name_ar', $fullName)->firstOrFail();
        $registeredUser = AppUser::where('username', $username)->firstOrFail();

        $this->assertSame('pending', $employee->approval_status);
        $this->assertFalse((bool) $employee->is_active_record);
        $this->assertFalse((bool) $registeredUser->is_active);

        $accreditationReq = ChangeRequest::where('employee_id', $employee->employee_id)
            ->where('request_type', 'accreditation')
            ->firstOrFail();
        $this->assertSame('pending', $accreditationReq->status);
        $this->assertSame('academic_affairs', $accreditationReq->competent_authority);

        $acadRole = AppRole::where('role_code', 'ACADEMIC_AFFAIRS_MANAGER')->firstOrFail();
        $acadManager = AppUser::create([
            'username' => 'acad_p3_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'university',
            'data_domain' => 'academic',
        ]);
        $acadManager->roles()->sync([$acadRole->role_id]);

        WorkflowService::processApproval($accreditationReq, $acadManager, 'approved', 'university', 'توصية الشؤون الأكاديمية');
        $this->assertFalse((bool) $registeredUser->fresh()?->is_active);

        $superAdmin = $this->actingAsSuperAdmin();
        WorkflowService::processApproval($accreditationReq->fresh(), $superAdmin, 'approved', 'system', 'اعتماد التسجيل الذاتي');

        $this->assertSame('applied', $accreditationReq->fresh()?->status);
        $this->assertSame('approved', $employee->fresh()?->approval_status);
        $this->assertTrue((bool) $employee->fresh()?->is_active_record);
        $this->assertTrue((bool) $registeredUser->fresh()?->is_active);
    }

    public function test_quick_add_unit_type_and_country_routes_work_and_enforce_permission(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $scopedUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($scopedUser);

        $this->postJson(route('quick-add.unit-type'), [
            'type_name_ar' => 'نوع غير مصرح '.$suffix,
        ])->assertStatus(403);

        $this->postJson(route('quick-add.country'), [
            'country_name_ar' => 'دولة غير مصرحة '.$suffix,
        ])->assertStatus(403);

        $this->actingAsSuperAdmin();

        $this->postJson(route('quick-add.unit-type'), [
            'type_name_ar' => 'وحدة بحثية '.$suffix,
            'type_code' => 'RESEARCH_'.$suffix,
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->assertTrue(UnitType::where('type_name_ar', 'وحدة بحثية '.$suffix)->exists());

        $iso = Str::upper(Str::random(2));
        $this->postJson(route('quick-add.country'), [
            'country_name_ar' => 'دولة اختبار '.$suffix,
            'country_name_en' => 'Test Country '.$suffix,
            'iso_code' => $iso,
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->assertTrue(Country::where('country_name_ar', 'دولة اختبار '.$suffix)->exists());
    }

    public function test_archive_compliance_service_uses_unit_type_id_and_performance_indexes_exist(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $superAdmin = $this->actingAsSuperAdmin();

        $result = app(ArchiveComplianceService::class)->analyze($superAdmin, [
            'unit_id' => $org['facultyA']->organizational_unit_id,
        ], 25, true);

        $this->assertGreaterThanOrEqual(1, (int) ($result['summary']['total_employees'] ?? 0));
        $this->get(route('archive.compliance'))->assertStatus(200);

        if (DB::getDriverName() === 'pgsql') {
            $indexes = DB::table('pg_indexes')
                ->where('schemaname', 'public')
                ->pluck('indexname')
                ->all();

            foreach ([
                'ix_employees_active_record',
                'ix_employees_exact_spec',
                'ix_decisions_issue_date',
                'ix_change_requests_submitted_at',
                'ix_audit_action_code',
                'ix_app_users_username_lower',
            ] as $indexName) {
                $this->assertContains($indexName, $indexes, "Missing performance index {$indexName}");
            }
        }
    }
}
