<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\EmployeeDecision;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use App\Services\AiAnalyticsService;
use App\Services\AiDataQualityService;
use App\Services\StatisticsService;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComprehensiveAuditRegressionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_decision_update_with_existing_document_id_enforces_confidentiality_without_undefined_member_ids(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $decision = EmployeeDecision::createForAssignment(
            $emp,
            'DEC-UPD-'.Str::upper(Str::random(4)),
            [
                'decision_type_id' => $lookups['decType']->decision_type_id,
                'issue_date' => '2025-01-01',
                'effective_start_date' => '2025-01-01',
                'is_valid' => true,
            ]
        );

        $publicDoc = Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'وثيقة قرار عامة',
            'document_date' => '2025-01-01',
            'is_confidential' => false,
        ]);

        $confidentialDoc = Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'وثيقة سرية مقيدة',
            'document_date' => '2025-01-01',
            'is_confidential' => true,
        ]);

        $updater = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['decisions.view', 'decisions.update', 'employees.view', 'archive.update']
        );
        $this->actingAsAppUser($updater);

        // 1. Non-privileged user cannot attach a confidential existing document.
        $blockedResp = $this->put(route('decisions.update', $decision->decision_id), [
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'issue_date' => '2025-01-02',
            'effective_start_date' => '2025-01-02',
            'is_valid' => '1',
            'existing_document_id' => $confidentialDoc->document_id,
        ]);
        $blockedResp->assertForbidden();

        // 2. Attaching an accessible non-confidential document succeeds cleanly.
        $okResp = $this->put(route('decisions.update', $decision->decision_id), [
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'issue_date' => '2025-01-03',
            'effective_start_date' => '2025-01-03',
            'is_valid' => '1',
            'existing_document_id' => $publicDoc->document_id,
        ]);
        $okResp->assertRedirect();
        $okResp->assertSessionHasNoErrors();

        $publicDoc->refresh();
        $this->assertSame($decision->decision_id, $publicDoc->decision_id);
    }

    public function test_confidential_documents_are_hidden_from_employee_show_decisions_and_reports_for_regular_staff(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();

        $contractor = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'job_classification' => 'أكاديمي',
        ], 'hourly');

        $contract = ContractorContract::create([
            'employee_id' => $contractor->employee_id,
            'contract_number' => 'CNT-SEC-'.Str::upper(Str::random(4)),
            'weekly_hours' => 10,
            'contract_start_date' => '2025-01-01',
            'contract_end_date' => '2026-01-01',
        ]);

        $decision = EmployeeDecision::createForAssignment(
            $contractor,
            'DEC-SEC-'.Str::upper(Str::random(4)),
            [
                'decision_type_id' => $lookups['decType']->decision_type_id,
                'issue_date' => '2025-01-01',
                'effective_start_date' => '2025-01-01',
                'is_valid' => true,
            ]
        );

        Document::create([
            'employee_id' => $contractor->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'decision_id' => $decision->decision_id,
            'document_title' => 'وثيقة قرار عامة مرئية',
            'document_date' => '2025-01-01',
            'is_confidential' => false,
        ]);

        Document::create([
            'employee_id' => $contractor->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'decision_id' => $decision->decision_id,
            'document_title' => 'مرفق قرار سري للغاية لا يظهر',
            'document_date' => '2025-01-01',
            'is_confidential' => true,
        ]);

        Document::create([
            'employee_id' => $contractor->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'contract_id' => $contract->contract_id,
            'document_title' => 'وثيقة عقد عامة مرئية',
            'document_date' => '2025-01-01',
            'is_confidential' => false,
        ]);

        Document::create([
            'employee_id' => $contractor->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'contract_id' => $contract->contract_id,
            'document_title' => 'مرفق عقد سري للغاية لا يظهر',
            'document_date' => '2025-01-01',
            'is_confidential' => true,
        ]);

        $regularViewer = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['employees.view', 'decisions.view', 'reports.view', 'reports.export']
        );
        $this->actingAsAppUser($regularViewer);

        $empShow = $this->get(route('employees.show', $contractor->employee_id));
        $empShow->assertOk();
        $viewEmp = $empShow->viewData('employee');
        $this->assertFalse($viewEmp->documents->contains('is_confidential', true));
        $this->assertFalse($viewEmp->decisions->first()->documents->contains('is_confidential', true));
        $this->assertFalse($viewEmp->hourlyContractor->contracts->first()->documents->contains('is_confidential', true));

        $decIndex = $this->get(route('decisions.index', ['search' => $decision->decision_number]));
        $decIndex->assertOk();
        $decRow = collect($decIndex->viewData('decisions')->items())->firstWhere('decision_id', $decision->decision_id);
        $this->assertNotNull($decRow);
        $this->assertFalse($decRow->documents->contains('is_confidential', true));

        $indReport = $this->get(route('reports.index', [
            'type' => 'individual',
            'employee_id' => $contractor->employee_id,
            'print' => 1,
        ]));
        $indReport->assertOk();
        $indEmp = $indReport->viewData('employee');
        $this->assertNotNull($indEmp);
        $this->assertFalse($indEmp->documents->contains('is_confidential', true));
    }

    public function test_ai_self_cache_isolation_bridge_approved_only_and_qwen3_5_model_validation(): void
    {
        Cache::flush();
        $org = $this->createOrgHierarchy();
        $uniqueTag = 'تستفريد'.Str::lower(Str::random(6));
        $empOne = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'gender' => 'male',
            'full_name_ar' => 'موظف معتمد '.$uniqueTag,
        ], 'academic');
        $empTwo = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'gender' => 'female',
            'full_name_ar' => 'موظفة ثانية ذاتية',
        ], 'academic');
        $pendingEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف غير نشط '.$uniqueTag,
        ], 'academic');
        $retiredStatusId = EmploymentStatus::where('is_active_status', false)->value('employment_status_id');
        EmploymentRecord::where('employee_id', $pendingEmp->employee_id)->update([
            'employment_status_id' => $retiredStatusId,
        ]);

        $selfUserOne = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empOne, 'all', ['ai_assistant.view']);
        $selfUserTwo = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empTwo, 'all', ['ai_assistant.view']);

        /** @var AiAnalyticsService $aiAnalytics */
        $aiAnalytics = app(AiAnalyticsService::class);
        /** @var AiDataQualityService $aiQuality */
        $aiQuality = app(AiDataQualityService::class);

        $searchOne = $aiAnalytics->advancedSearch($selfUserOne, []);
        $searchTwo = $aiAnalytics->advancedSearch($selfUserTwo, []);
        $this->assertSame([$empOne->employee_id], collect($searchOne['employees'])->pluck('employee_id')->all());
        $this->assertSame([$empTwo->employee_id], collect($searchTwo['employees'])->pluck('employee_id')->all());

        // Cached executiveDiagnostic & scan include employee_id in cache key for self users.
        $aiAnalytics->executiveDiagnostic($selfUserOne);
        $aiAnalytics->executiveDiagnostic($selfUserTwo);
        $aiQuality->scan($selfUserOne);
        $aiQuality->scan($selfUserTwo);

        $version = (int) Cache::get('uas_stats_version', 1);
        $diagKeyOne = 'uas_v'.$version.'_ai_diag_'.md5(json_encode([
            $selfUserOne->isSuperAdmin(),
            $selfUserOne->resolveAnchoredScopeLevel(),
            $selfUserOne->scope_unit_id,
            $selfUserOne->employee_id,
            $selfUserOne->data_domain,
            $selfUserOne->effectiveStaffTypes(),
        ]));
        $diagKeyTwo = 'uas_v'.$version.'_ai_diag_'.md5(json_encode([
            $selfUserTwo->isSuperAdmin(),
            $selfUserTwo->resolveAnchoredScopeLevel(),
            $selfUserTwo->scope_unit_id,
            $selfUserTwo->employee_id,
            $selfUserTwo->data_domain,
            $selfUserTwo->effectiveStaffTypes(),
        ]));
        $this->assertNotSame($diagKeyOne, $diagKeyTwo);
        $this->assertTrue(Cache::has($diagKeyOne));
        $this->assertTrue(Cache::has($diagKeyTwo));

        // Internal AI bridge /employees/search respects approvedOnly().
        config(['services.ai.secret' => 'test-ai-secret']);
        $superAdmin = $this->createScopedUser('university', 'SUPER_ADMIN', $org['root']->organizational_unit_id, null, 'all', ['ai_assistant.view']);

        $searchResp = $this->getJson('/api/internal/ai/employees/search?query='.urlencode($uniqueTag), [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => $superAdmin->user_id,
        ]);
        $searchResp->assertOk();
        $returnedIds = collect($searchResp->json('employees'))->pluck('employee_id')->all();
        $this->assertContains($empOne->employee_id, $returnedIds);
        $this->assertNotContains($pendingEmp->employee_id, $returnedIds);

        // AiAssistantController model allow-list includes qwen3.5:9b.
        $this->actingAsAppUser($superAdmin);
        $sessionResp = $this->postJson(route('ai_assistant.sessions.store'), [
            'title' => 'جلسة نموذج 3.5',
            'model' => 'qwen3.5:9b',
        ]);
        $sessionResp->assertCreated();
        $this->assertSame('qwen3.5:9b', $sessionResp->json('session.model'));
    }

    public function test_statistics_service_gates_staff_counts_and_audit_summary_and_aligns_official_matrix_cache(): void
    {
        Cache::flush();
        $org = $this->createOrgHierarchy();
        $subSection = OrganizationalUnit::create([
            'parent_unit_id' => $org['deptA1']->organizational_unit_id,
            'unit_name_ar' => 'وحدة إحصاء عميقة',
            'unit_type_id' => UnitType::idForCode('department'),
            'is_active' => true,
        ]);

        $this->createEmployeeInUnit($subSection->organizational_unit_id, [], 'academic');
        $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'administrative');

        /** @var StatisticsService $statsService */
        $statsService = app(StatisticsService::class);

        $acadStats = $statsService->getDashboardMetrics([
            'allowed_staff_types' => ['academic'],
            'data_domain' => 'academic',
            'include_audit_summary' => true,
        ]);
        $this->assertGreaterThanOrEqual(1, (int) $acadStats['academicCount']);
        $this->assertSame(0, (int) $acadStats['adminCount']);
        $this->assertSame(0, (int) $acadStats['totalAuditLogs']);
        $this->assertSame([], $acadStats['recentAuditLogs']);

        $collegeRow = collect($acadStats['collegesStats'] ?? [])->firstWhere('organizational_unit_id', $org['facultyA']->organizational_unit_id);
        $this->assertNotNull($collegeRow);
        $this->assertGreaterThanOrEqual(1, (int) $collegeRow->staff_count);

        $statsService->computeOfficialMatrices(null, null, ['all'], 'all', null);
        $version = (int) Cache::get('uas_stats_version', 1);
        $matrixKey = 'uas_v'.$version.'_official_matrices_population'.StatisticsService::EMPLOYEE_POPULATION_CACHE_VERSION.'_'.md5(json_encode([null, null, ['all'], 'all', null]));
        $this->assertTrue(Cache::has($matrixKey));
    }

    public function test_unit_manager_exclusivity_enforced_when_designated_manager_exists_and_unit_maps_to_dept(): void
    {
        $org = $this->createOrgHierarchy();
        $approvePerm = AppPermission::where('permission_code', 'change_requests.approve')->firstOrFail();

        $unitRole = AppRole::create([
            'role_code' => 'UNIT_APPROVER_'.Str::upper(Str::random(4)),
            'role_name' => 'معتمد وحدة اختباري',
            'default_scope_level' => 'unit',
            'default_scope_unit_id' => $org['deptA1']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $unitRole->permissions()->sync([$approvePerm->permission_id]);

        $designatedManager = $this->createScopedUser('unit', $unitRole->role_code, $org['deptA1']->organizational_unit_id);
        $designatedManager->update(['is_unit_manager' => true]);

        $nonManagerPeer = $this->createScopedUser('unit', $unitRole->role_code, $org['deptA1']->organizational_unit_id);
        $nonManagerPeer->update(['is_unit_manager' => false]);

        $deptA2User = $this->createScopedUser('unit', $unitRole->role_code, $org['deptA2']->organizational_unit_id);
        $deptA2User->update(['is_unit_manager' => false]);

        Cache::forget('uas_active_approver_candidate_ids_v3');
        request()->attributes->remove('_uas_active_approvers');

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $reqUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp);

        $changeReq = WorkflowService::submitChangeRequest(
            $reqUser,
            $emp,
            'personal_data',
            ['phone_number' => '777999888'],
            'employees',
            $emp->employee_id,
            ['phone_number' => '777000111']
        );

        // Non-manager peer in a unit with a designated manager is blocked.
        try {
            WorkflowService::processApproval($changeReq->fresh(), $nonManagerPeer, 'approved', 'dept', 'رفض مرفوض');
            $this->fail('Expected non-manager peer to be blocked when unit has an active designated unit manager.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('مدير الوحدة', $e->getMessage());
        }

        // Designated unit manager succeeds at 'dept' level mapped from 'unit' scope.
        WorkflowService::processApproval($changeReq->fresh(), $designatedManager, 'approved', 'dept', 'موافقة مدير الوحدة');
        $this->assertTrue(
            $changeReq->approvals()->where('approval_level', 'dept')->where('action', 'approved')->exists()
        );

        // Fallback: deptA2 has NO designated unit manager -> peer manager still allowed.
        $empTwo = $this->createEmployeeInUnit($org['deptA2']->organizational_unit_id, [], 'academic');
        $reqUserTwo = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empTwo);

        $changeReqTwo = WorkflowService::submitChangeRequest(
            $reqUserTwo,
            $empTwo,
            'personal_data',
            ['phone_number' => '777888777'],
            'employees',
            $empTwo->employee_id,
            ['phone_number' => '777000111']
        );
        WorkflowService::processApproval($changeReqTwo->fresh(), $deptA2User, 'approved', 'dept', 'احتياطي القسم بدون مدير معين');

        $this->assertTrue(
            $changeReqTwo->approvals()->where('approval_level', 'dept')->where('action', 'approved')->exists()
        );
    }

    public function test_unit_assignment_request_blocks_out_of_scope_target_unit(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $facAdmin = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['employees.view', 'employees.create', 'employees.update']
        );
        $this->actingAsAppUser($facAdmin);

        $resp = $this->post(route('employees.units.store', $empA->employee_id), [
            'organizational_unit_id' => $org['deptB1']->organizational_unit_id,
            'start_date' => '2025-02-01',
            'is_primary_unit' => '1',
        ]);

        $resp->assertForbidden();
    }
}
