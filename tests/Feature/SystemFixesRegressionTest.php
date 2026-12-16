<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Services\OperationalAlertService;
use App\Services\ReportMatrixService;
use App\Services\StatisticsService;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemFixesRegressionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_hr_and_academic_managers_have_university_approval_levels_and_contractor_routes_to_hr(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));

        $hrManager = $this->createScopedUser('university', 'HR_MANAGER');
        $acadManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $leadership = $this->createScopedUser('university', 'UNIVERSITY_LEADERSHIP');

        $this->assertSame(['dept', 'faculty', 'university'], WorkflowService::allowedApprovalLevels($hrManager));
        $this->assertSame(['dept', 'faculty', 'university'], WorkflowService::allowedApprovalLevels($acadManager));
        $this->assertSame([], WorkflowService::allowedApprovalLevels($leadership));

        // 1. متعاقد يُنشأ بحالة pending يُحال إلى hr ويمكن لمدير الموارد البشرية اعتماده، بينما يُرفض من الشؤون الأكاديمية
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $targetName = 'أ. متعاقد اعتماد '.$suffix;
        $this->post(route('employees.store'), [
            'full_name_ar' => $targetName,
            'gender' => 'male',
            'staff_type' => 'hourly',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect();

        // الإنشاء المؤجل: لا يُدرج في employees قبل الاعتماد النهائي
        $this->assertNull(Employee::where('full_name_ar', $targetName)->first());
        $cr = ChangeRequest::whereNull('employee_id')
            ->where('request_type', 'accreditation')
            ->where('target_table', 'employees')
            ->latest('submitted_at')
            ->firstOrFail();
        $this->assertSame('hr', $cr->competent_authority);

        $this->actingAsAppUser($acadManager);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'محاولة اعتماد متعاقد من الشؤون الأكاديمية',
        ])->assertRedirect()->assertSessionHas('error');

        $this->actingAsAppUser($hrManager);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'تأكيد ومراجعة المتعاقد من الموارد البشرية',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('in_review', $cr->fresh()->status);
        $this->assertNull(Employee::where('full_name_ar', $targetName)->first());

        // الاعتماد النهائي الإلزامي من مدير النظام ينشئ الموظف ويربطه بالطلب
        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'notes' => 'اعتماد المتعاقد النهائي من مدير النظام',
        ])->assertRedirect()->assertSessionHas('success');

        $freshCr = $cr->fresh();
        $this->assertSame('applied', $freshCr->status);
        $contractor = Employee::where('full_name_ar', $targetName)->firstOrFail();
        $this->assertSame($contractor->employee_id, $freshCr->employee_id);
    }

    public function test_statistics_service_filters_academic_and_contractor_and_administrative_domains(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. إحصاء أكاديمي'], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'م. إحصاء إداري'], 'administrative');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أ. إحصاء متعاقد'], 'hourly');

        $stats = app(StatisticsService::class);
        $scopeUnitIds = [$org['deptA1']->organizational_unit_id];

        $acadAndContract = $stats->getDashboardMetrics([
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => 'academic_and_contractor',
        ], true);

        $this->assertSame(2, $acadAndContract['totalEmployees']);
        $this->assertSame(1, $acadAndContract['academicCount']);
        $this->assertSame(0, $acadAndContract['adminCount']);
        $this->assertSame(1, $acadAndContract['contractCount']);

        $academicOnly = $stats->getDashboardMetrics([
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => 'academic',
        ], true);

        $this->assertSame(1, $academicOnly['totalEmployees']);
        $this->assertSame(1, $academicOnly['academicCount']);
        $this->assertSame(0, $academicOnly['adminCount']);
        $this->assertSame(0, $academicOnly['contractCount']);

        $adminAndHourly = $stats->getDashboardMetrics([
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => 'administrative',
        ], true);

        $this->assertSame(2, $adminAndHourly['totalEmployees']);
        $this->assertSame(0, $adminAndHourly['academicCount']);
        $this->assertSame(1, $adminAndHourly['adminCount']);
        $this->assertSame(1, $adminAndHourly['contractCount']);
    }

    public function test_statistics_staff_categories_are_mutually_exclusive_for_dual_and_hourly_staff(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. أكاديمي حصري'], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'م. إداري حصري'], 'administrative');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'م. متعاقد حصري'], 'hourly');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. كادر مزدوج'], 'dual');

        $stats = app(StatisticsService::class);
        $metrics = $stats->getDashboardMetrics([
            'scope_unit_ids' => [$org['deptA1']->organizational_unit_id],
            'allowed_staff_types' => ['all'],
            'data_domain' => 'all',
        ], true);

        $categories = $metrics['staffCategories'];

        $this->assertSame(4, $categories['total']);
        $this->assertSame(2, $categories['academic_only']);
        $this->assertSame(1, $categories['administrative_only']);
        $this->assertSame(1, $categories['contractor_only']);
        $this->assertSame(1, $categories['dual_noted']);
        $this->assertSame(0, $categories['academic_administrative']);
        $this->assertSame(0, $categories['multiple']);
        $this->assertSame(2, $categories['academic']);
        $this->assertSame(2, $categories['administrative']);
        $this->assertSame(1, $categories['contractor']);
        $this->assertSame(
            $categories['total'],
            $categories['academic_only']
                + $categories['administrative_only']
                + $categories['contractor_only']
                + $categories['unspecified']
                + $categories['multiple']
        );

        $this->actingAsSuperAdmin();
        $response = $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('dashboard-summary-grid')
            ->assertSee('--summary-card-count:', false)
            ->assertSee('data-dashboard-executive-root', false)
            ->assertSee('الكادر فقط')
            ->assertSee('توزيع الكادر حسب الفئة')
            ->assertSee('غير نشط / متقاعد');

        $this->assertSame(2, substr_count($response->getContent(), 'غير نشط / متقاعد'));
        $this->assertStringContainsString('--summary-card-count: 7;', $response->getContent());
        $response->assertDontSee('المزدوجون');
    }

    public function test_dashboard_staff_cards_count_approved_records_in_exclusive_categories(): void
    {
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $this->createEmployeeInUnit($unitId, [], 'academic');
        $inactiveAcademic = $this->createEmployeeInUnit($unitId, [], 'academic');
        $this->createEmployeeInUnit($unitId, [], 'dual');
        $inactiveAdmin = $this->createEmployeeInUnit($unitId, [], 'administrative');
        $inactiveContractor = $this->createEmployeeInUnit($unitId, [], 'hourly');
        ChangeRequest::create([
            'employee_id' => null,
            'requested_by_user_id' => $this->actingAsSuperAdmin()->user_id,
            'request_type' => 'accreditation',
            'target_table' => 'employees',
            'requested_values' => ['full_name_ar' => 'معلق إحصاءات 1', 'staff_type' => 'academic', 'organizational_unit_id' => $unitId],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $retiredStatusId = EmploymentStatus::where('status_code', 'RETIRED')->value('employment_status_id');
        $inactiveStatusId = EmploymentStatus::where('status_code', 'DISCONTINUED')->value('employment_status_id');
        EmploymentRecord::where('employee_id', $inactiveAcademic->employee_id)->update(['employment_status_id' => $retiredStatusId]);
        EmploymentRecord::where('employee_id', $inactiveAdmin->employee_id)->update(['employment_status_id' => $inactiveStatusId]);
        ContractorContract::where('employee_id', $inactiveContractor->employee_id)->update(['contract_end_date' => now()->subDay()->toDateString()]);

        $counts = app(StatisticsService::class)->getDashboardStaffCounts([$unitId], ['all'], 'all');

        $this->assertSame(5, $counts['total']);
        $this->assertSame(3, $counts['academic']);
        $this->assertSame(1, $counts['admin']);
        $this->assertSame(1, $counts['contract']);
        $this->assertSame(0, $counts['multiple']);
        $this->assertSame(3, $counts['inactive']);
        $this->assertSame(1, $counts['academic_inactive']);
        $this->assertSame(1, $counts['admin_inactive']);
        $this->assertSame(1, $counts['contract_inactive']);
        $this->assertSame(0, $counts['multiple_inactive']);
        $this->assertSame($counts['total'], $counts['academic'] + $counts['admin'] + $counts['contract']);
    }

    public function test_employee_statistics_share_approved_population_including_inactive_and_retired_staff(): void
    {
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $this->createEmployeeInUnit($unitId, [], 'academic');
        $inactiveAcademic = $this->createEmployeeInUnit($unitId, [], 'academic');
        $retiredAcademic = $this->createEmployeeInUnit($unitId, [], 'academic');
        $this->createEmployeeInUnit($unitId, [], 'administrative');
        ChangeRequest::create([
            'employee_id' => null,
            'requested_by_user_id' => $this->actingAsSuperAdmin()->user_id,
            'request_type' => 'accreditation',
            'target_table' => 'employees',
            'requested_values' => ['full_name_ar' => 'معلق إحصاءات 2', 'staff_type' => 'academic', 'organizational_unit_id' => $unitId],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $retiredStatusId = EmploymentStatus::where('status_code', 'RETIRED')->value('employment_status_id');
        $inactiveStatusId = EmploymentStatus::where('status_code', 'DISCONTINUED')->value('employment_status_id');
        EmploymentRecord::where('employee_id', $retiredAcademic->employee_id)
            ->update(['employment_status_id' => $retiredStatusId]);
        EmploymentRecord::where('employee_id', $inactiveAcademic->employee_id)
            ->update(['employment_status_id' => $inactiveStatusId]);
        $this->assertFalse($inactiveAcademic->fresh()->is_active_record);
        $this->assertFalse($retiredAcademic->fresh()->is_active_record);

        $statistics = app(StatisticsService::class);
        $decision = EmployeeDecision::create([
            'decision_type_id' => DecisionType::firstOrFail()->decision_type_id,
            'decision_number' => 'STAT-'.Str::upper(Str::random(6)),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
        ]);
        $decision->employees()->attach($retiredAcademic->employee_id, ['is_primary' => true]);
        Document::create([
            'employee_id' => $retiredAcademic->employee_id,
            'document_type_id' => DocumentType::firstOrFail()->document_type_id,
            'document_title' => 'وثيقة كادر متقاعد',
        ]);

        $metrics = $statistics->getDashboardMetrics([
            'scope_unit_ids' => [$unitId],
            'allowed_staff_types' => ['all'],
            'data_domain' => 'all',
        ], true);
        $cards = $statistics->getDashboardStaffCounts([$unitId], ['all'], 'all');
        $matrixService = app(ReportMatrixService::class);
        $reportMatrix = $matrixService->getMatrixEh1([$unitId], ['all'], 'all');
        $legalMatrix = $matrixService->getLegalAffairsStar1(null, [$unitId], ['all'], 'all');
        $archiveMatrix = $matrixService->getArchiveOfficerStar1(null, [$unitId], ['all'], 'all');

        $this->assertSame(4, $cards['total']);
        $this->assertSame(2, $cards['inactive']);
        $this->assertSame(4, $metrics['totalEmployees']);
        $this->assertSame(4, $metrics['excelMatrices']['gender']['total']);
        $this->assertSame(3, $metrics['excelMatrices']['ranks']['total']);
        $this->assertSame(1, $metrics['totalDecisions']);
        $this->assertSame(4, $reportMatrix['grandTotal']);
        $this->assertSame(1, $legalMatrix['totalStaff']);
        $this->assertSame(1, $legalMatrix['matrices']['academicStatus']['total']);
        $this->assertSame(1, $archiveMatrix['totalStaff']);
        $this->assertSame(1, $archiveMatrix['matrices']['academicStatus']['total']);
    }

    public function test_specialized_dashboard_roles_use_staff_summary_and_academic_role_sees_only_permitted_card(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'dual');
        $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');

        $matrixService = \Mockery::mock(ReportMatrixService::class);
        $matrixService->shouldReceive('getSummaryStar1')->zeroOrMoreTimes()->andReturn([
            'matrices' => [
                'ranks' => [
                    'col_label' => 'الرتبة العلمية',
                    'chart_title' => 'إحصائية بحسب الرتبة العلمية',
                    'rows' => [],
                    'total' => 0,
                ],
            ],
        ]);
        $matrixService->shouldReceive('getArchiveOfficerStar1')->zeroOrMoreTimes()->andReturn([
            'totalStaff' => 0,
            'matrices' => [
                'gender' => ['col_label' => 'التوزيع', 'rows' => [], 'total' => 0],
                'ranks' => ['col_label' => 'النوع', 'rows' => [], 'total' => 0],
                'academicStatus' => ['col_label' => 'التصنيف', 'rows' => [], 'total' => 0],
                'payroll' => ['col_label' => 'الحالة', 'rows' => [], 'total' => 0],
            ],
        ]);
        $matrixService->shouldReceive('getLegalAffairsStar1')->zeroOrMoreTimes()->andReturn([
            'totalStaff' => 0,
            'matrices' => [
                'gender' => ['col_label' => 'النفاذ', 'rows' => [], 'total' => 0],
                'ranks' => ['col_label' => 'النوع', 'rows' => [], 'total' => 0],
                'payroll' => ['col_label' => 'التوثيق', 'rows' => [], 'total' => 0],
            ],
        ]);
        $this->app->instance(ReportMatrixService::class, $matrixService);

        foreach (['ARCHIVE_OFFICER' => 3, 'LEGAL_AFFAIRS' => 4] as $roleCode => $expectedCardCount) {
            $user = $this->createScopedUser('university', $roleCode);
            $this->actingAsAppUser($user);

            $response = $this->get(route('dashboard'))->assertOk();
            $this->assertStringContainsString('الكادر فقط', $response->getContent());
            $this->assertStringNotContainsString('المزدوجون', $response->getContent());
            $this->assertStringContainsString("--summary-card-count: {$expectedCardCount};", $response->getContent());
        }

        $academicUser = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $academicUser->update(['allowed_staff_types' => ['academic']]);
        $this->actingAsAppUser($academicUser->fresh(['roles.permissions', 'directPermissions']));

        $response = $this->get(route('dashboard'))->assertOk();
        $this->assertStringContainsString('--summary-card-count: 4;', $response->getContent());
        $this->assertStringContainsString('أكاديمي', $response->getContent());
        $this->assertStringNotContainsString('data-staff-category="administrative"', $response->getContent());

        $hybridUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $hybridUser->update(['allowed_staff_types' => ['academic', 'administrative']]);
        $hybridUser = $hybridUser->fresh(['roles.permissions', 'directPermissions']);
        $this->actingAsAppUser($hybridUser);

        $response = $this->get(route('dashboard'))->assertOk();
        $this->assertStringContainsString('--summary-card-count: 4;', $response->getContent());
        $cardLabels = ['الكادر فقط', 'أكاديمي', 'إداري'];
        $labelPositions = array_map(fn ($label) => strpos($response->getContent(), $label), $cardLabels);
        $this->assertNotContains(false, $labelPositions);
        $this->assertSame($labelPositions, array_values(array_unique($labelPositions)));
        $sortedPositions = $labelPositions;
        sort($sortedPositions);
        $this->assertSame($sortedPositions, $labelPositions);

        $counts = app(StatisticsService::class)->getDashboardStaffCounts(
            $hybridUser->accessibleUnitIds(),
            $hybridUser->effectiveStaffTypes(),
            $hybridUser->data_domain
        );
        $this->assertSame(3, $counts['total']);
        $this->assertSame(2, $counts['academic']);
        $this->assertSame(1, $counts['admin']);
        $this->assertSame(0, $counts['multiple']);
        $this->assertSame(1, $counts['dual_noted']);
    }

    public function test_collective_decision_without_primary_employee_enforces_scope_and_triggers_alert(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $decType = DecisionType::where('requires_end_date', true)->firstOrFail();

        $decision = EmployeeDecision::create([
            'employee_id' => null,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'GRP-MN-'.Str::upper(Str::random(4)),
            'annual_number' => '901',
            'decision_year' => (int) date('Y'),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'effective_end_date' => now()->addDays(5)->toDateString(),
            'is_valid' => true,
            'created_at' => now(),
        ]);
        $decision->employees()->sync([$empA->employee_id]);

        // مسؤول الكلية B ممنوع من تعديل أو حذف قرار جماعي يخص الكلية A حتى مع employee_id = null
        $facultyB = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id);
        $this->actingAsAppUser($facultyB);

        $this->put(route('decisions.update', $decision->decision_id), [
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $decision->decision_number,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'effective_end_date' => now()->addDays(5)->toDateString(),
        ])->assertStatus(403);

        $this->delete(route('decisions.destroy', $decision->decision_id))->assertStatus(403);

        // تنبيه انتهاء القرار الجماعي يُرصد في OperationalAlertService
        $alerts = app(OperationalAlertService::class)->scanAndCache(true);
        $found = collect($alerts['items'])->contains(
            fn ($item) => $item['category'] === 'decision_expiry'
                && str_contains((string) $item['alert_key'], $decision->decision_id)
        );
        $this->assertTrue($found);
    }
}
