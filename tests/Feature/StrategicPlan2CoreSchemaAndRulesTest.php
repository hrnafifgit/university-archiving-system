<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AppointingAuthority;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\QualificationLevel;
use App\Models\University;
use App\Services\WorkflowService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class StrategicPlan2CoreSchemaAndRulesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dropped_columns_new_columns_and_views_exist_cleanly(): void
    {
        // Dropped legacy columns
        $this->assertFalse(Schema::hasColumn('employees', 'approval_status'));
        $this->assertFalse(Schema::hasColumn('employees', 'is_active_record'));
        $this->assertFalse(Schema::hasColumn('unit_types', 'type_code'));
        $this->assertFalse(Schema::hasColumn('organizational_units', 'unit_code'));
        $this->assertFalse(Schema::hasColumn('job_titles', 'allowed_unit_type_codes'));
        $this->assertFalse(Schema::hasColumn('employee_qualifications', 'degree_title'));
        $this->assertFalse(Schema::hasColumn('employee_qualifications', 'study_mode'));
        $this->assertFalse(Schema::hasColumn('employee_qualifications', 'award_date'));
        $this->assertFalse(Schema::hasColumn('employee_qualifications', 'is_highest_qualification'));
        $this->assertFalse(Schema::hasColumn('employee_qualifications', 'verification_status'));
        $this->assertFalse(Schema::hasColumn('employee_qualifications', 'country_id'));
        $this->assertFalse(Schema::hasColumn('document_versions', 'mime_type'));
        $this->assertFalse(Schema::hasColumn('document_versions', 'file_size_bytes'));
        $this->assertFalse(Schema::hasColumn('document_versions', 'is_current'));
        $this->assertFalse(Schema::hasColumn('change_requests', 'change_category'));
        $this->assertFalse(Schema::hasColumn('change_requests', 'competent_authority'));
        $this->assertFalse(Schema::hasColumn('change_requests', 'request_channel'));
        $this->assertFalse(Schema::hasColumn('change_requests', 'resolved_at'));
        $this->assertFalse(Schema::hasColumn('change_requests', 'rejection_reason'));
        $this->assertFalse(Schema::hasColumn('change_request_approvals', 'digital_signature'));
        $this->assertFalse(Schema::hasColumn('academic_staff', 'is_department_head'));
        $this->assertFalse(Schema::hasColumn('administrative_staff', 'contract_type'));
        $this->assertFalse(Schema::hasColumn('contractor_contracts', 'wage_system'));
        $this->assertFalse(Schema::hasColumn('contractor_contracts', 'approved_wage'));
        $this->assertFalse(Schema::hasColumn('employment_statuses', 'allows_active_payroll'));

        // New Plan 2 columns
        $this->assertTrue(Schema::hasColumn('academic_rank_histories', 'decision_id'));
        $this->assertTrue(Schema::hasColumn('administrative_grade_histories', 'decision_id'));
        $this->assertTrue(Schema::hasColumn('job_titles', 'allowed_unit_type_ids'));

        // Updated PostgreSQL views execute without referencing dropped columns
        foreach ([
            'v_employee_current_primary_employment',
            'v_ai_employees',
            'v_ai_qualifications',
            'v_ai_contracts',
            'v_ai_units',
        ] as $viewName) {
            $rows = DB::select("SELECT * FROM {$viewName} LIMIT 1");
            $this->assertIsArray($rows);
        }
    }

    public function test_derived_flags_and_initial_career_attributes(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        // Derived is_active_record from employment_records
        $this->assertTrue($emp->fresh()->is_active_record);
        $this->assertEquals(1, Employee::active()->where('employee_id', $emp->employee_id)->count());

        EmploymentRecord::where('employee_id', $emp->employee_id)
            ->update(['end_date' => now()->toDateString()]);
        $this->assertFalse($emp->fresh()->is_active_record);
        $this->assertEquals(0, Employee::active()->where('employee_id', $emp->employee_id)->count());

        // Derived initial & current academic rank
        $lowerRank = AcademicRank::orderByDesc('rank_order')->firstOrFail();
        $higherRank = AcademicRank::where('academic_rank_id', '!=', $lowerRank->academic_rank_id)
            ->orderBy('rank_order')
            ->firstOrFail();

        AcademicRankHistory::where('employee_id', $emp->employee_id)->delete();
        $oldHist = AcademicRankHistory::create([
            'employee_id' => $emp->employee_id,
            'academic_rank_id' => $lowerRank->academic_rank_id,
            'start_date' => '2021-01-01',
            'end_date' => '2025-01-01',
        ]);
        $currHist = AcademicRankHistory::create([
            'employee_id' => $emp->employee_id,
            'academic_rank_id' => $higherRank->academic_rank_id,
            'start_date' => '2025-01-01',
            'end_date' => null,
        ]);

        $this->assertFalse((bool) $oldHist->fresh()->is_current);
        $this->assertTrue((bool) $currHist->fresh()->is_current);
        $this->assertEquals(
            $oldHist->rank_history_id,
            $emp->academicStaff->fresh()->initialRankAssignment?->rank_history_id
        );

        // Derived country and is_highest_qualification
        $country = Country::first() ?? Country::create([
            'country_code' => 'YE',
            'country_name_ar' => 'اليمن',
            'is_active' => true,
        ]);
        $univ = University::create([
            'university_name_ar' => 'جامعة اختبارية '.Str::random(4),
            'country_id' => $country->country_id,
            'is_active' => true,
        ]);

        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        $phd = QualificationLevel::where('level_code', 'DOCTORATE')->first()
            ?? QualificationLevel::where('level_code', 'MASTER')->firstOrFail();

        $qLow = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'university_id' => $univ->university_id,
            'graduation_date' => '2018-06-01',
        ]);
        $qHigh = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $phd->qualification_level_id,
            'university_id' => $univ->university_id,
            'graduation_date' => '2023-06-01',
        ]);

        $this->assertEquals($country->country_id, $qHigh->fresh()->country_id);
        $this->assertTrue($qHigh->fresh()->is_highest_qualification);
        if ($phd->qualification_level_id !== $bachelor->qualification_level_id) {
            $this->assertFalse($qLow->fresh()->is_highest_qualification);
        }
    }

    public function test_non_super_admin_employee_creation_is_deferred_until_final_approval(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, null, 'all', ['employees.create']);
        $superAdmin = $this->actingAsSystemOwner();

        $authority = AppointingAuthority::first() ?? AppointingAuthority::create([
            'name_ar' => 'وزارة الخدمة المدنية',
            'is_active' => true,
        ]);
        $status = EmploymentStatus::where('is_active_status', true)->firstOrFail();
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->first()
            ?? QualificationLevel::orderBy('level_order')->firstOrFail();

        $uniqueName = 'كادر مؤجل '.Str::random(6);
        $uniqueEmpNo = 'DEF'.random_int(10000, 99999);

        // 1. Submit as Faculty Admin -> ZERO employees created!
        $this->actingAsAppUser($facultyAdmin);
        $response = $this->post(route('employees.store'), [
            'full_name_ar' => $uniqueName,
            'employee_number' => $uniqueEmpNo,
            'gender' => 'male',
            'staff_type' => 'administrative',
            'first_appointment_date' => '2024-01-15',
            'appointing_authority_id' => $authority->appointing_authority_id,
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'employment_status_id' => $status->employment_status_id,
            'start_date' => '2024-01-15',
            'appointment_qual_level_id' => $bachelor->qualification_level_id,
            'document_file' => $this->fakePdf('onboarding_deferred.pdf'),
            'document_title' => 'مسوغ تعيين مؤجل',
        ]);

        $response->assertRedirect(route('change_requests.index'));
        $this->assertDatabaseMissing('employees', ['employee_number' => $uniqueEmpNo]);

        $cr = ChangeRequest::whereNull('employee_id')
            ->where('target_table', 'employees')
            ->where('request_type', 'accreditation')
            ->latest('submitted_at')
            ->firstOrFail();

        $this->assertEquals($facultyAdmin->user_id, $cr->requested_by_user_id);

        // If an eligible central/university approver exists before system stage, pass that intermediate stage and assert employee is STILL deferred!
        $stage = WorkflowService::currentStage($cr);
        if ($stage !== 'system') {
            $hrManager = $this->createScopedUser('university', 'HR_MANAGER', $org['root']->organizational_unit_id, null, 'administrative', ['change_requests.approve']);
            $this->actingAsAppUser($hrManager);
            $midResp = $this->post(route('change_requests.process', $cr->request_id), [
                'action' => 'approved',
                'notes' => 'موافقة الموارد البشرية',
            ]);
            $midResp->assertSessionHasNoErrors();
            $this->assertNull($midResp->getSession()->get('error'));
            $this->assertDatabaseMissing('employees', ['employee_number' => $uniqueEmpNo]);
        }

        // 2. Final approval by SUPER_ADMIN materializes employee + staged doc + updates CR employee_id
        $this->actingAsAppUser($superAdmin);
        $approveResp = $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'notes' => 'موافقة نهائية على إنشاء الملف',
        ]);
        $approveResp->assertSessionHasNoErrors();
        $this->assertNull($approveResp->getSession()->get('error'));

        $created = Employee::where('employee_number', $uniqueEmpNo)->first();
        $this->assertNotNull($created);
        $this->assertEquals($created->employee_id, $cr->fresh()->employee_id);
        $this->assertNotNull($cr->fresh()->resolved_at);
        $this->assertDatabaseHas('documents', [
            'employee_id' => $created->employee_id,
            'document_title' => 'مسوغ تعيين مؤجل',
        ]);
    }

    public function test_business_rules_for_documents_decisions_and_contracts(): void
    {
        $admin = $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'hourly');
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');

        $decType = DecisionType::firstOrFail();
        $docType = DocumentType::firstOrFail();

        // 1. Decision without document is blocked at controller and DB trigger levels
        $failDecisionResp = $this->post(route('decisions.store'), [
            'employee_id' => $empB->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-NODOC-1',
            'annual_number' => '9901',
            'decision_year' => 2026,
            'issue_date' => '2026-06-01',
            'effective_start_date' => '2026-06-01',
        ]);
        $failDecisionResp->assertSessionHasErrors('decision_file');

        // 2. Decision WITH uploaded document succeeds; duplicate (decision_year, annual_number) fails cleanly
        $okDecisionResp = $this->post(route('decisions.store'), [
            'employee_id' => $empB->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-2026-8801',
            'annual_number' => '8801',
            'decision_year' => 2026,
            'issue_date' => '2026-06-01',
            'effective_start_date' => '2026-06-01',
            'decision_file' => $this->fakePdf('decision_8801.pdf'),
        ]);
        $okDecisionResp->assertSessionHasNoErrors();
        $decision = EmployeeDecision::where('annual_number', '8801')->where('decision_year', 2026)->firstOrFail();

        $dupAnnualResp = $this->post(route('decisions.store'), [
            'employee_id' => $empB->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-2026-8801-DUP',
            'annual_number' => '8801',
            'decision_year' => 2026,
            'issue_date' => '2026-06-02',
            'effective_start_date' => '2026-06-02',
            'decision_file' => $this->fakePdf('decision_8801_dup.pdf'),
        ]);
        $dupAnnualResp->assertSessionHasErrors('annual_number');

        // 3. Contractor contract requires contract_end_date
        $missingEndResp = $this->post(route('employees.contracts.store', $empA->employee_id), [
            'contract_number' => 'CNT-MISSING-END',
            'weekly_hours' => 10,
            'contract_start_date' => '2028-06-01',
        ]);
        $missingEndResp->assertSessionHasErrors('contract_end_date');

        $okContractResp = $this->post(route('employees.contracts.store', $empA->employee_id), [
            'contract_number' => 'CNT-VALID-2026',
            'weekly_hours' => 12,
            'contract_start_date' => '2028-06-01',
            'contract_end_date' => '2028-12-31',
        ]);
        $okContractResp->assertSessionHasNoErrors();
        $contract = ContractorContract::where('employee_id', $empA->employee_id)
            ->where('contract_number', 'CNT-VALID-2026')
            ->firstOrFail();

        $baseQualLevel = QualificationLevel::whereNull('prerequisite_level_id')->orderBy('level_order')->first()
            ?? QualificationLevel::orderBy('level_order')->firstOrFail();

        // 4. Document exclusive entity linking & DB ownership check
        $multiLinkResp = $this->post(route('employees.documents.store', $empB->employee_id), [
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة بربط مزدوج',
            'qualification_id' => EmployeeQualification::create([
                'employee_id' => $empB->employee_id,
                'qualification_level_id' => $baseQualLevel->qualification_level_id,
            ])->qualification_id,
            'decision_id' => $decision->decision_id,
            'document_file' => $this->fakePdf('multi_link.pdf'),
        ]);
        $multiLinkResp->assertSessionHasErrors('qualification_id');

        // Verify PG constraint rejects mismatched contract_id ownership at DB level
        $this->expectException(QueryException::class);
        DB::transaction(function () use ($empB, $docType, $contract) {
            Document::create([
                'employee_id' => $empB->employee_id,
                'document_type_id' => $docType->document_type_id,
                'document_title' => 'تجاوز ملكية عقد',
                'contract_id' => $contract->contract_id,
            ]);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        });
    }
}
