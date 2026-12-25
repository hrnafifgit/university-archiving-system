<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AppRole;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeUnitAssignment;
use App\Models\JobGrade;
use App\Services\MasterDataTreeService;
use App\Services\OperationalAlertService;
use App\Services\ReportMatrixService;
use App\Services\StatisticsService;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComprehensiveAuditRemediationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_workflow_blocks_cross_employee_document_version_idor_and_preserves_notes(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');

        $docType = DocumentType::where('type_name_ar', '!=', 'الصورة الشخصية الرسمية')->firstOrFail();
        $docB = Document::create([
            'employee_id' => $empB->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة خاصة بالموظف ب',
            'document_date' => '2025-01-10',
            'is_confidential' => true,
        ]);
        $verB1 = DocumentVersion::create([
            'document_id' => $docB->document_id,
            'version_number' => 1,
            'storage_key' => 'test/ver1.pdf',
            'original_file_name' => 'ver1.pdf',
            'uploaded_at' => now(),
        ]);
        DocumentVersion::create([
            'document_id' => $docB->document_id,
            'version_number' => 2,
            'storage_key' => 'test/ver2.pdf',
            'original_file_name' => 'ver2.pdf',
            'uploaded_at' => now(),
        ]);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        // محاولة استهداف وثيقة موظف آخر عبر واجهة طلب التعديل تُرفض بـ 403
        $this->actingAsAppUser($facultyAdminA);
        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'document_upload',
            'target_table' => 'document_versions',
            'target_record_id' => $docB->document_id,
            'requested_values' => [
                'document_id' => $docB->document_id,
                'document_version_id' => $verB1->document_version_id,
            ],
            'notes' => 'محاولة تجاوز حدود الصلاحية',
        ])->assertStatus(403);

        // وحتى لو أنشئ الطلب برمجياً، فإن applyApprovedChanges تتحقق من ملكية الوثيقة للموظف وتمنع تطبيقه
        $maliciousCr = WorkflowService::submitChangeRequest(
            $facultyAdminA,
            $empA,
            'document_upload',
            [
                'document_id' => $docB->document_id,
                'document_version_id' => $verB1->document_version_id,
            ],
            'document_versions',
            $docB->document_id,
            null,
            'ملاحظة اختبار حفظ الملاحظات',
            'modification',
            null,
            'college_office'
        );

        $freshCr = $maliciousCr->fresh();
        $this->assertSame('ملاحظة اختبار حفظ الملاحظات', $freshCr->notes);
        $this->assertSame('مكتب الكلية', $freshCr->request_channel_label);
        $this->assertSame('archive', $freshCr->competent_authority);

        $applied = WorkflowService::applyApprovedChanges($freshCr);
        $this->assertFalse($applied);
        $this->assertSame(1, (int) $verB1->fresh()->version_number);
    }

    public function test_confidential_document_counts_are_isolated_in_employee_directory(): void
    {
        $org = $this->createOrgHierarchy();
        $uniqueName = 'د. اختبار سرية الأعداد '.Str::upper(Str::random(5));
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => $uniqueName,
        ], 'academic');

        $docType = DocumentType::where('type_name_ar', '!=', 'الصورة الشخصية الرسمية')->firstOrFail();
        Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة عامة',
            'document_date' => '2025-01-01',
            'is_confidential' => false,
        ]);
        Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة سرية',
            'document_date' => '2025-01-02',
            'is_confidential' => true,
        ]);

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $res = $this->get(route('employees.index', ['search' => $uniqueName]))->assertOk();
        $employeesPaginator = $res->viewData('employees');
        $foundEmp = collect($employeesPaginator->items())->firstWhere('employee_id', $emp->employee_id);
        $this->assertNotNull($foundEmp);
        $this->assertSame(1, (int) $foundEmp->documents_count);
    }

    public function test_composite_key_unit_assignment_workflow_queues_validates_and_applies_in_place(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $assignment = EmployeeUnitAssignment::where('employee_id', $emp->employee_id)->firstOrFail();
        $compositeKey = $assignment->organizational_unit_id.'|'.$assignment->start_date->format('Y-m-d');

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $this->putJson(route('employees.units.update', [$emp->employee_id, $compositeKey]), [
            'organizational_unit_id' => $org['deptA2']->organizational_unit_id,
            'start_date' => '2024-06-01',
            'is_primary_unit' => true,
        ])->assertOk()->assertJsonPath('ok', true);

        $cr = ChangeRequestQueryHelper::latestUnitCr($emp->employee_id);
        $this->assertNotNull($cr);
        $this->assertSame($assignment->organizational_unit_id, $cr->target_record_id);
        $this->assertSame($compositeKey, $cr->requested_values['_target_composite'] ?? null);

        $validationErrors = WorkflowService::validateChangeRequestPayload(
            $emp,
            'employee_organizational_units',
            $cr->target_record_id,
            (array) $cr->requested_values,
            'unit_data'
        );
        $this->assertSame([], $validationErrors);
        $this->assertTrue(WorkflowService::applyApprovedChanges($cr));

        $assignments = EmployeeUnitAssignment::where('employee_id', $emp->employee_id)->get();
        $this->assertCount(1, $assignments);
        $this->assertSame($org['deptA2']->organizational_unit_id, $assignments->first()->organizational_unit_id);
    }

    public function test_hourly_contractor_alerts_org_tree_counts_and_historical_report_deduplication(): void
    {
        $org = $this->createOrgHierarchy();
        $contractor = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'hourly');

        // تحديث تاريخ انتهاء العقد ليصبح ضمن نافذة التنبيه (خلال 10 أيام) مع بقائه سارياً اليوم
        ContractorContract::where('employee_id', $contractor->employee_id)->update([
            'contract_start_date' => now()->subMonths(6)->toDateString(),
            'contract_end_date' => now()->addDays(10)->toDateString(),
        ]);

        $orgTreeData = app(MasterDataTreeService::class)->buildOrgUnitsDashboardData(
            $this->actingAsSystemOwner()
        );
        $deptStat = $orgTreeData['orgNodeStatsById'][$org['deptA1']->organizational_unit_id] ?? null;
        $this->assertNotNull($deptStat);
        $this->assertGreaterThanOrEqual(1, (int) ($deptStat['contractors'] ?? 0));

        $alerts = app(OperationalAlertService::class)->scanAndCache(true);
        $hasContractorAlert = collect($alerts['items'])->contains(
            fn ($a) => ($a['employee_id'] ?? null) === $contractor->employee_id
        );
        $this->assertTrue($hasContractorAlert);

        // التحقق من عدم احتساب الموظف المنقول أو المرقّى في وحدته/رتبته القديمة بالتقارير
        $prof = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $oldRankId = AcademicRankHistory::where('employee_id', $prof->employee_id)->value('academic_rank_id');
        $higherRank = AcademicRank::where('academic_rank_id', '!=', $oldRankId)->orderByDesc('rank_order')->first();

        EmployeeUnitAssignment::where('employee_id', $prof->employee_id)->update(['is_primary_unit' => false]);
        EmployeeUnitAssignment::create([
            'employee_id' => $prof->employee_id,
            'organizational_unit_id' => $org['deptB1']->organizational_unit_id,
            'start_date' => '2025-02-01',
            'is_primary_unit' => true,
        ]);

        if ($higherRank) {
            AcademicRankHistory::create([
                'employee_id' => $prof->employee_id,
                'academic_rank_id' => $higherRank->academic_rank_id,
                'start_date' => '2025-02-01',
            ]);
        }

        $deptAReportHtml = $this->get(route('reports.index', [
            'department_id' => $org['deptA1']->organizational_unit_id,
        ]))->assertOk()->getContent();
        $this->assertStringNotContainsString($prof->full_name_ar, $deptAReportHtml);
    }

    public function test_disabling_role_invalidates_assigned_user_sessions(): void
    {
        $this->actingAsSystemOwner();
        $role = AppRole::create([
            'role_name' => 'دور اختباري لإبطال الجلسة '.Str::random(5),
            'role_code' => 'CUSTOM_'.Str::upper(Str::random(8)),
            'default_scope_level' => 'faculty',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $org = $this->createOrgHierarchy();
        $targetUser = $this->createScopedUser('faculty', $role->role_code, $org['facultyA']->organizational_unit_id);
        Cache::forget("user_permissions_updated_at:{$targetUser->user_id}");

        $this->deleteJson(route('users.roles.destroy', $role->role_id))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertTrue(Cache::has("user_permissions_updated_at:{$targetUser->user_id}"));
    }

    public function test_bulk_status_and_dual_filter_and_period_statistics_execute_without_errors(): void
    {
        $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();
        $emp1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $emp2 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');

        $this->postJson(route('employees.bulk_status'), [
            'action' => 'archive',
            'employee_ids' => [$emp1->employee_id, $emp2->employee_id],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertFalse((bool) Employee::withoutGlobalScopes()->find($emp1->employee_id)->is_active);
        $this->assertFalse((bool) Employee::withoutGlobalScopes()->find($emp2->employee_id)->is_active);

        $this->postJson(route('employees.bulk_status'), [
            'action' => 'restore',
            'employee_ids' => [$emp1->employee_id, $emp2->employee_id],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertTrue((bool) Employee::withoutGlobalScopes()->find($emp1->employee_id)->is_active);

        $this->get(route('employees.index', ['staff_type' => 'dual']))->assertOk();

        $metrics = app(StatisticsService::class)->getDashboardMetrics([
            'scope_unit_ids' => [$org['deptA1']->organizational_unit_id],
            'period' => '30d',
        ], true);
        $this->assertIsArray($metrics);
        $this->assertArrayHasKey('totalDocuments', $metrics);
    }

    public function test_dynamic_job_grades_matrix_and_countries_tree_permissions_and_backups_csp_nonce(): void
    {
        $org = $this->createOrgHierarchy();
        $matrix = app(ReportMatrixService::class)->getMatrixEh4(
            [$org['deptA1']->organizational_unit_id],
            ['all'],
            'all'
        );

        $firstGradeName = JobGrade::where('is_active', true)->value('grade_name_ar');
        $this->assertNotNull($firstGradeName);
        $this->assertContains($firstGradeName, $matrix['columns']);

        $leadership = $this->createScopedUser(
            'university',
            'UNIVERSITY_LEADERSHIP',
            null,
            null,
            'all',
            ['master_data.view']
        );
        $this->actingAsAppUser($leadership);
        $treeRes = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'root',
        ]))->assertOk()->json();

        if (! empty($treeRes['items'])) {
            $firstCountry = collect($treeRes['items'])->firstWhere('entity_type', 'country');
            if ($firstCountry) {
                $this->assertFalse((bool) $firstCountry['can_manage']);
                $this->assertFalse((bool) $firstCountry['can_delete']);
            }
        }

        $this->actingAsSystemOwner();
        $backupsHtml = $this->get(route('maintenance.backups.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<script\s+nonce="[^"]+"/i', $backupsHtml);
        $this->assertStringContainsString('minlength="12"', $backupsHtml);
    }
}

class ChangeRequestQueryHelper
{
    public static function latestUnitCr(string $employeeId): ?ChangeRequest
    {
        return ChangeRequest::where('employee_id', $employeeId)
            ->where('target_table', 'employee_organizational_units')
            ->latest('submitted_at')
            ->first();
    }
}
