<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollRecord;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Services\CareerProgressionService;
use App\Services\WorkflowService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EntityIntegrityTriggersTest extends TestCase
{
    use DatabaseTransactions;

    private CareerProgressionService $career;

    protected function setUp(): void
    {
        parent::setUp();
        $this->career = app(CareerProgressionService::class);
    }

    private function createTestEmployee(string $suffix, string $dob = '1980-01-01', string $appt = '2008-09-01'): Employee
    {
        return Employee::create([
            'employee_number' => 'TST-'.$suffix.'-'.Str::random(5),
            'national_id' => '99'.random_int(10000000, 99999999),
            'full_name_ar' => 'اختبار '.$suffix,
            'gender' => 'male',
            'date_of_birth' => $dob,
            'first_appointment_date' => $appt,
        ]);
    }

    public function test_dean_and_dept_head_are_unique_per_unit_while_vice_dean_allows_multiple(): void
    {
        $faculty = OrganizationalUnit::where('unit_name_ar', 'كلية الطب والعلوم الصحية')->firstOrFail();
        $deanTitle = JobTitle::where('title_name_ar', 'عميد كلية')->firstOrFail();
        $viceDeanTitle = JobTitle::where('title_name_ar', 'نائب عميد')->firstOrFail();
        $activeStatus = EmploymentStatus::where('status_code', 'ACTIVE')->firstOrFail();
        $permPos = JobPosition::where('position_code', 'PERMANENT')->firstOrFail();

        $hasDean = DB::table('employment_records as er')
            ->join('employment_statuses as es', 'es.employment_status_id', '=', 'er.employment_status_id')
            ->join('employee_organizational_units as eou', 'eou.employee_id', '=', 'er.employee_id')
            ->where('er.job_title_id', $deanTitle->job_title_id)
            ->whereNull('er.end_date')
            ->where('es.is_active_status', true)
            ->whereNull('eou.end_date')
            ->where('eou.is_primary_unit', true)
            ->where('eou.organizational_unit_id', $faculty->organizational_unit_id)
            ->exists();
        if (! $hasDean) {
            $firstDean = $this->createTestEmployee('DEAN-INIT');
            EmployeeUnitAssignment::create([
                'employee_id' => $firstDean->employee_id,
                'organizational_unit_id' => $faculty->organizational_unit_id,
                'start_date' => '2024-01-01',
                'is_primary_unit' => true,
            ]);
            EmploymentRecord::create([
                'employee_id' => $firstDean->employee_id,
                'employment_status_id' => $activeStatus->employment_status_id,
                'job_position_id' => $permPos->job_position_id,
                'job_title_id' => $deanTitle->job_title_id,
                'start_date' => '2024-01-01',
                'is_primary' => true,
            ]);
        }

        // كلية الطب لديها عميد حالي بعد تسوية البيانات، لذا محاولة تعيين عميد ثانٍ يجب أن تُرفض
        $candidate = $this->createTestEmployee('DEAN-DUP');
        EmployeeUnitAssignment::create([
            'employee_id' => $candidate->employee_id,
            'organizational_unit_id' => $faculty->organizational_unit_id,
            'start_date' => '2025-01-01',
            'is_primary_unit' => true,
        ]);

        $err = $this->career->validateLeadershipTitleAssignment($candidate, $deanTitle->job_title_id, $faculty->organizational_unit_id);
        $this->assertNotNull($err);

        $this->expectException(QueryException::class);
        EmploymentRecord::create([
            'employee_id' => $candidate->employee_id,
            'employment_status_id' => $activeStatus->employment_status_id,
            'job_position_id' => $permPos->job_position_id,
            'job_title_id' => $deanTitle->job_title_id,
            'start_date' => '2025-01-01',
            'is_primary' => true,
        ]);

        // أما نائب العميد فيُسمح بتعدده في نفس الكلية
        $viceErr = $this->career->validateLeadershipTitleAssignment($candidate, $viceDeanTitle->job_title_id, $faculty->organizational_unit_id);
        $this->assertNull($viceErr);
    }

    public function test_vice_dean_allows_multiple_in_same_faculty(): void
    {
        $faculty = OrganizationalUnit::where('unit_name_ar', 'كلية الطب والعلوم الصحية')->firstOrFail();
        $viceDeanTitle = JobTitle::where('title_name_ar', 'نائب عميد')->firstOrFail();
        $activeStatus = EmploymentStatus::where('status_code', 'ACTIVE')->firstOrFail();
        $permPos = JobPosition::where('position_code', 'PERMANENT')->firstOrFail();

        $v1 = $this->createTestEmployee('VD1');
        $v2 = $this->createTestEmployee('VD2');

        foreach ([$v1, $v2] as $v) {
            EmployeeUnitAssignment::create([
                'employee_id' => $v->employee_id,
                'organizational_unit_id' => $faculty->organizational_unit_id,
                'start_date' => '2025-01-01',
                'is_primary_unit' => true,
            ]);
            $this->assertNull($this->career->validateLeadershipTitleAssignment($v, $viceDeanTitle->job_title_id, $faculty->organizational_unit_id));
            EmploymentRecord::create([
                'employee_id' => $v->employee_id,
                'employment_status_id' => $activeStatus->employment_status_id,
                'job_position_id' => $permPos->job_position_id,
                'job_title_id' => $viceDeanTitle->job_title_id,
                'start_date' => '2025-01-01',
                'is_primary' => true,
            ]);
        }

        $this->assertTrue(true);
    }

    public function test_qualification_prerequisite_direct_path_and_chronology_are_enforced(): void
    {
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        $doctorate = QualificationLevel::where('level_code', 'DOCTORATE')->firstOrFail();

        $emp = $this->createTestEmployee('QUAL', '1985-05-01', '2008-09-01');

        // 1. محاولة منح دكتوراه دون بكالوريوس تُرفض من الخدمة ومن DB Trigger
        $svcErr = $this->career->validateQualificationRules($emp, $doctorate->qualification_level_id, 'دكتوراه في الطب', true, null, '2015-06-01');
        $this->assertNotNull($svcErr);

        try {
            DB::transaction(function () use ($emp, $doctorate) {
                EmployeeQualification::create([
                    'employee_id' => $emp->employee_id,
                    'qualification_level_id' => $doctorate->qualification_level_id,
                    'graduation_date' => '2015-06-01',
                ]);
            });
            $this->fail('Expected DB trigger to reject Doctorate without Bachelor.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('المؤهل المتطلب', $e->getMessage());
        }

        // 2. تسجيل البكالوريوس أولاً ثم الدكتوراه (المسار المباشر) ينجح
        EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'graduation_date' => '2008-06-01',
        ]);

        // تاريخ تخرج الدكتوراه قبل البكالوريوس يُرفض
        $chronErr = $this->career->validateQualificationRules($emp, $doctorate->qualification_level_id, 'دكتوراه في الطب', true, null, '2007-06-01');
        $this->assertNotNull($chronErr);

        // تاريخ سليم ينجح
        $okErr = $this->career->validateQualificationRules($emp, $doctorate->qualification_level_id, 'دكتوراه في الطب', true, null, '2014-06-01');
        $this->assertNull($okErr);

        $docQual = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $doctorate->qualification_level_id,
            'graduation_date' => '2014-06-01',
        ]);
        $this->assertNotNull($docQual->qualification_id);
    }

    public function test_academic_rank_requires_matching_qualification_and_employee_min_age_is_enforced(): void
    {
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        $asstProf = AcademicRank::where('rank_code', 'ASST_PROF')->firstOrFail();

        // منع التعيين قبل سن 18
        $this->assertNotNull($this->career->validateAppointmentAge('2010-01-01', '2025-01-01'));
        try {
            DB::transaction(function () {
                $this->createTestEmployee('UNDER18', '2010-01-01', '2025-01-01');
            });
            $this->fail('Expected DB trigger to reject under-18 appointment.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('18', $e->getMessage());
        }

        // منع منح أستاذ مساعد لحامل البكالوريوس فقط
        $acad = $this->createTestEmployee('RANK', '1988-01-01', '2012-09-01');
        AcademicStaff::create(['employee_id' => $acad->employee_id, 'academic_appointment_date' => '2012-09-01']);
        EmployeeQualification::create([
            'employee_id' => $acad->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'graduation_date' => '2010-06-01',
        ]);

        $rankErr = $this->career->validateAcademicRankAssignment($acad, $asstProf->academic_rank_id, '2015-01-01');
        $this->assertNotNull($rankErr);

        $this->expectException(QueryException::class);
        AcademicRankHistory::create([
            'employee_id' => $acad->employee_id,
            'academic_rank_id' => $asstProf->academic_rank_id,
            'start_date' => '2015-01-01',
        ]);
    }

    public function test_retired_employee_cannot_receive_active_continuous_payroll(): void
    {
        $retiredStatus = EmploymentStatus::where('status_code', 'RETIRED')->firstOrFail();
        $continuousPayroll = PayrollStatus::where('status_code', 'CONTINUOUS')->firstOrFail();
        $permPos = JobPosition::where('position_code', 'PERMANENT')->firstOrFail();

        $emp = $this->createTestEmployee('RET-PAY', '1958-01-01', '1985-09-01');
        EmploymentRecord::create([
            'employee_id' => $emp->employee_id,
            'employment_status_id' => $retiredStatus->employment_status_id,
            'job_position_id' => $permPos->job_position_id,
            'start_date' => '2023-01-01',
            'is_primary' => true,
        ]);

        $this->assertNotNull($this->career->validatePayrollRules($emp, $continuousPayroll->payroll_status_id, null));

        $this->expectException(QueryException::class);
        PayrollRecord::create([
            'employee_id' => $emp->employee_id,
            'payroll_month' => now()->format('Y-m'),
            'payroll_status_id' => $continuousPayroll->payroll_status_id,
        ]);
    }

    public function test_phase2_admin_grade_trigger_active_sync_and_workflow_validation(): void
    {
        $retiredStatus = EmploymentStatus::where('status_code', 'RETIRED')->firstOrFail();
        $permPos = JobPosition::where('position_code', 'PERMANENT')->firstOrFail();
        $g5 = JobGrade::where('grade_code', 'G5')->firstOrFail();
        $g8 = JobGrade::where('grade_code', 'G8')->firstOrFail();
        $deanTitle = JobTitle::where('title_name_ar', 'عميد كلية')->firstOrFail();
        $medFaculty = OrganizationalUnit::where('unit_name_ar', 'كلية الطب والعلوم الصحية')->firstOrFail();

        // 1. اشتقاق النشاط من employment_statuses.is_active_status تلقائياً عند تعيين حالة التقاعد
        $activeStatus = EmploymentStatus::where('status_code', 'ACTIVE')->firstOrFail();
        $emp = $this->createTestEmployee('SYNC-ACT', '1960-01-01', '1988-09-01');
        $activeRec = EmploymentRecord::create([
            'employee_id' => $emp->employee_id,
            'employment_status_id' => $activeStatus->employment_status_id,
            'job_position_id' => $permPos->job_position_id,
            'start_date' => '1988-09-01',
            'is_primary' => true,
        ]);
        $this->assertTrue((bool) $emp->fresh()->is_active_record);
        $activeRec->update(['end_date' => '2023-12-31']);
        EmploymentRecord::create([
            'employee_id' => $emp->employee_id,
            'employment_status_id' => $retiredStatus->employment_status_id,
            'job_position_id' => $permPos->job_position_id,
            'start_date' => '2024-01-01',
            'is_primary' => true,
        ]);
        $this->assertFalse((bool) $emp->fresh()->is_active_record);

        // 2. منع منح درجة إدارية لغير administrative_staff ومنع خفض الدرجة الإدارية
        try {
            DB::transaction(function () use ($emp, $g5) {
                AdministrativeGradeHistory::create([
                    'employee_id' => $emp->employee_id,
                    'job_grade_id' => $g5->job_grade_id,
                    'start_date' => '2020-01-01',
                ]);
            });
            $this->fail('Expected DB trigger to reject admin grade without administrative_staff.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('administrative_staff', $e->getMessage());
        }

        AdministrativeStaff::create(['employee_id' => $emp->employee_id, 'admin_appointment_date' => '1988-09-01']);
        AdministrativeGradeHistory::create([
            'employee_id' => $emp->employee_id,
            'job_grade_id' => $g5->job_grade_id,
            'start_date' => '2015-01-01',
        ]);

        try {
            DB::transaction(function () use ($emp, $g8) {
                AdministrativeGradeHistory::create([
                    'employee_id' => $emp->employee_id,
                    'job_grade_id' => $g8->job_grade_id,
                    'start_date' => '2020-01-01',
                ]);
            });
            $this->fail('Expected DB trigger to reject admin grade demotion.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('خفض الدرجة', $e->getMessage());
        }

        // 3. رفض طلب الاعتماد في WorkflowService إذا خالف تفرد المنصب القيادي
        $activeStatus = EmploymentStatus::where('status_code', 'ACTIVE')->firstOrFail();
        $hasMedDean = DB::table('employment_records as er')
            ->join('employment_statuses as es', 'es.employment_status_id', '=', 'er.employment_status_id')
            ->join('employee_organizational_units as eou', 'eou.employee_id', '=', 'er.employee_id')
            ->where('er.job_title_id', $deanTitle->job_title_id)
            ->whereNull('er.end_date')
            ->where('es.is_active_status', true)
            ->whereNull('eou.end_date')
            ->where('eou.is_primary_unit', true)
            ->where('eou.organizational_unit_id', $medFaculty->organizational_unit_id)
            ->exists();
        if (! $hasMedDean) {
            $firstMedDean = $this->createTestEmployee('MED-DEAN-INIT');
            EmployeeUnitAssignment::create([
                'employee_id' => $firstMedDean->employee_id,
                'organizational_unit_id' => $medFaculty->organizational_unit_id,
                'start_date' => '2024-01-01',
                'is_primary_unit' => true,
            ]);
            EmploymentRecord::create([
                'employee_id' => $firstMedDean->employee_id,
                'employment_status_id' => $activeStatus->employment_status_id,
                'job_position_id' => $permPos->job_position_id,
                'job_title_id' => $deanTitle->job_title_id,
                'start_date' => '2024-01-01',
                'is_primary' => true,
            ]);
        }

        EmployeeUnitAssignment::create([
            'employee_id' => $emp->employee_id,
            'organizational_unit_id' => $medFaculty->organizational_unit_id,
            'start_date' => '2024-01-01',
            'is_primary_unit' => true,
        ]);
        $wfErrors = WorkflowService::validateChangeRequestPayload(
            $emp,
            'employment_records',
            null,
            [
                'employment_status_id' => $activeStatus->employment_status_id,
                'job_title_id' => $deanTitle->job_title_id,
                'start_date' => '2025-01-01',
                'is_primary' => true,
            ],
            'employment_data'
        );
        $this->assertNotEmpty($wfErrors);

        // 4. منع الحلقات الدائرية في الشجرة التنظيمية عبر DB Trigger
        $dept = OrganizationalUnit::where('unit_name_ar', 'قسم الطب البشري')->firstOrFail();
        try {
            DB::transaction(function () use ($medFaculty, $dept) {
                $medFaculty->update(['parent_unit_id' => $dept->organizational_unit_id]);
            });
            $this->fail('Expected DB trigger to prevent organizational unit cycle.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('حلقة دائرية', $e->getMessage());
        }
    }
}
