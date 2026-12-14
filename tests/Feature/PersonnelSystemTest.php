<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AppointingAuthority;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\PayrollRecord;
use App\Models\QualificationLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonnelSystemTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_create_academic_admin_dual_and_hourly_employees(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();

        $ibbAuthority = AppointingAuthority::firstOrCreate(['name_ar' => 'جامعة إب'], ['is_active' => true]);
        $ministryAuthority = AppointingAuthority::firstOrCreate(['name_ar' => 'وزارة الخدمة'], ['is_active' => true]);

        // 1. Academic employee + unit + rank + payroll + qual + doc
        $acadNum = 'ACAD-'.random_int(1000, 9999);
        $this->post(route('employees.store'), [
            'full_name_ar' => 'د. خالد الأكاديمي',
            'employee_number' => $acadNum,
            'national_id' => 'NAT-AC-'.random_int(1000, 9999),
            'gender' => 'male',
            'first_appointment_date' => '2020-02-01',
            'appointing_authority_id' => $ibbAuthority->appointing_authority_id,
            'exact_specialization_id' => $lookups['spec']->specialization_id,
            'appointment_qual_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'staff_type' => 'academic',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'job_position_id' => $lookups['jobPosition']->job_position_id,
            'start_date' => '2024-09-01',
            'academic_rank_id' => $lookups['rank']->academic_rank_id,
            'academic_appointment_date' => '2020-02-01',
            'payroll_month' => '2026-01',
            'payroll_status_id' => $lookups['payrollStatus']->payroll_status_id,
            'qualifications' => [
                [
                    'qualification_level_id' => QualificationLevel::where('level_code', 'BACHELOR')->value('qualification_level_id') ?? $lookups['qualLevelPhd']->qualification_level_id,
                    'graduation_date' => '2014-06-01',
                ],
                [
                    'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
                    'graduation_date' => '2019-06-01',
                ],
            ],
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'ملف تعيين دكتوراه',
            'document_file' => $this->fakePdf('degree.pdf'),
        ])->assertRedirect();

        $acadEmp = Employee::where('employee_number', $acadNum)->firstOrFail();
        $this->assertTrue($acadEmp->isAcademic());
        $this->assertFalse($acadEmp->isAdministrative());
        $this->assertEquals($org['deptA1']->organizational_unit_id, $acadEmp->current_unit->organizational_unit_id);
        $this->assertEquals($lookups['rank']->academic_rank_id, $acadEmp->current_academic_rank->academic_rank_id);
        $this->assertEquals($ibbAuthority->appointing_authority_id, $acadEmp->appointing_authority_id);
        $this->assertEquals('جامعة إب', $acadEmp->appointingAuthority?->name_ar);
        $this->assertEquals($lookups['payrollStatus']->payroll_status_id, $acadEmp->latestPayroll->payroll_status_id);
        $this->assertCount(2, $acadEmp->qualifications);
        $this->assertCount(1, $acadEmp->documents);

        // 2. Administrative employee
        $admNum = 'ADM-'.random_int(1000, 9999);
        $this->post(route('employees.store'), [
            'full_name_ar' => 'أ. سارة الإدارية',
            'employee_number' => $admNum,
            'gender' => 'female',
            'staff_type' => 'administrative',
            'organizational_unit_id' => $org['facultyA']->organizational_unit_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'job_position_id' => $lookups['jobPosition']->job_position_id,
            'job_title_id' => $lookups['jobTitle']->job_title_id,
            'job_grade_id' => $lookups['jobGrade']->job_grade_id,
            'start_date' => '2023-05-01',
        ])->assertRedirect();

        $admEmp = Employee::where('employee_number', $admNum)->firstOrFail();
        $this->assertTrue($admEmp->isAdministrative());
        $this->assertFalse($admEmp->isAcademic());
        $this->assertEquals('2023-05-01', $admEmp->administrativeStaff->admin_appointment_date?->toDateString());

        // 3. Dual employee (Disjoint ISA: single academic subtype + dual note in employees.notes)
        $dualNum = 'DUAL-'.random_int(1000, 9999);
        $this->post(route('employees.store'), [
            'full_name_ar' => 'د. فهد العميد',
            'employee_number' => $dualNum,
            'gender' => 'male',
            'staff_type' => 'dual',
            'organizational_unit_id' => $org['deptA2']->organizational_unit_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'academic_rank_id' => $lookups['rank']->academic_rank_id,
            'job_title_id' => $lookups['jobTitle']->job_title_id,
            'job_grade_id' => $lookups['jobGrade']->job_grade_id,
            'start_date' => '2025-01-01',
        ])->assertRedirect();

        $dualEmp = Employee::where('employee_number', $dualNum)->firstOrFail();
        $this->assertTrue($dualEmp->isAcademic());
        $this->assertFalse($dualEmp->isAdministrative());
        $this->assertTrue($dualEmp->hasDualNote());
        $this->assertEquals('أكاديمي', $dualEmp->staff_type_label);

        // 4. Hourly contractor
        $hrName = 'م. سامي المتعاقد '.Str::upper(Str::random(4));
        $this->post(route('employees.store'), [
            'full_name_ar' => $hrName,
            'gender' => 'male',
            'staff_type' => 'hourly',
            'job_classification' => 'academic',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'contract_start_date' => '2026-01-01',
            'contract_end_date' => '2026-12-31',
            'weekly_hours' => 12,
        ])->assertRedirect();

        $hrEmp = Employee::where('full_name_ar', $hrName)->firstOrFail();
        $this->assertTrue($hrEmp->isHourly());
        $this->assertEquals('academic', $hrEmp->hourlyContractor->job_classification);
        $this->assertEquals(12, $hrEmp->hourlyContractor->latestContract?->weekly_hours);
    }

    public function test_employee_360_operations_archive_and_decisions_lifecycle(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $ministryAuthority = AppointingAuthority::firstOrCreate(['name_ar' => 'وزارة الخدمة'], ['is_active' => true]);
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        // Update Basic (ERD attributes only)
        $this->put(route('employees.update.basic', $emp->employee_id), [
            'full_name_ar' => 'د. موظف محدث',
            'gender' => 'male',
            'phone_number' => '777123456',
            'first_appointment_date' => '2018-03-15',
            'appointing_authority_id' => $ministryAuthority->appointing_authority_id,
            'notes' => 'ملاحظة اختبارية',
        ])->assertRedirect();
        $this->assertEquals($ministryAuthority->appointing_authority_id, $emp->fresh()->appointing_authority_id);
        $this->assertEquals('وزارة الخدمة', $emp->fresh()->appointingAuthority?->name_ar);

        // Update Subtypes (activate administrative alongside academic)
        $this->put(route('employees.update.administrative', $emp->employee_id), [
            'admin_appointment_date' => '2025-02-01',
        ])->assertRedirect();
        $this->assertTrue($emp->fresh()->isAdministrative());

        // Add Historical Unit Transfer + Employment Record + Payroll Record
        $this->post(route('employees.assignments.store', $emp->employee_id), [
            'organizational_unit_id' => $org['deptA2']->organizational_unit_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'job_position_id' => $lookups['jobPosition']->job_position_id,
            'start_date' => '2026-02-01',
            'decision_number' => 'MOV-99/2026',
            'decision_file' => $this->fakePdf('mov99.pdf'),
        ])->assertRedirect();
        $this->assertEquals($org['deptA2']->organizational_unit_id, $emp->fresh()->current_unit->organizational_unit_id);

        $this->post(route('employees.payrolls.store', $emp->employee_id), [
            'payroll_month' => '2026-02',
            'payroll_status_id' => $lookups['payrollStatus']->payroll_status_id,
            'job_title_id' => $lookups['jobTitle']->job_title_id,
            'notes' => 'كشف فبراير',
        ])->assertRedirect();
        $payroll = PayrollRecord::where('employee_id', $emp->employee_id)->where('payroll_month', '2026-02')->firstOrFail();

        // Qualification CRUD (ضمان وجود بكالوريوس كمتطلب مسبق للدكتوراه وفق قاعدة التدرج)
        if ($bachelorId = QualificationLevel::where('level_code', 'BACHELOR')->value('qualification_level_id')) {
            EmployeeQualification::create([
                'employee_id' => $emp->employee_id,
                'qualification_level_id' => $bachelorId,
                'graduation_date' => '2016-06-01',
            ]);
        }

        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'university_name' => 'جامعة عدن',
            'graduation_date' => '2020-06-01',
        ])->assertRedirect();
        $qual = EmployeeQualification::where('employee_id', $emp->employee_id)
            ->where('qualification_level_id', $lookups['qualLevelPhd']->qualification_level_id)
            ->firstOrFail();

        $this->put(route('employees.qualifications.update', [$emp->employee_id, $qual->qualification_id]), [
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'graduation_date' => '2021-07-15',
        ])->assertRedirect();
        $this->assertEquals('2021-07-15', $qual->fresh()->graduation_date?->toDateString());

        // Archive direct upload + version upgrade + download
        $this->post(route('archive.store'), [
            'employee_id' => $emp->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'نسخة قرار النقل',
            'auto_link_number' => 'ARC-77',
            'document_file' => $this->fakePdf('doc_v1.pdf', 'v1'),
        ])->assertRedirect();
        $doc = Document::where('employee_id', $emp->employee_id)->where('document_title', 'نسخة قرار النقل')->firstOrFail();

        $this->post(route('archive.versions.store', $doc->document_id), [
            'document_file' => $this->fakePdf('doc_v2.pdf', 'v2'),
        ])->assertRedirect();
        $this->assertEquals(2, $doc->fresh()->versions()->count());

        $v2 = $doc->fresh()->currentVersion;
        $this->get(route('archive.download', $v2->document_version_id))->assertStatus(200);

        // Decisions with simplified is_valid (0/1)
        $this->post(route('decisions.store'), [
            'employee_id' => $emp->employee_id,
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'decision_number' => 'DEC-101/2026',
            'issue_date' => '2026-03-01',
            'effective_start_date' => '2026-03-01',
            'is_valid' => 1,
            'notes' => 'قرار تكليف رسمي',
            'decision_file' => $this->fakePdf('dec.pdf'),
        ])->assertRedirect();
        $dec = EmployeeDecision::where('decision_number', 'DEC-101/2026')->firstOrFail();
        $this->assertTrue($dec->is_valid);

        $this->put(route('decisions.update', $dec->decision_id), [
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'decision_number' => 'DEC-101/2026',
            'issue_date' => '2026-03-01',
            'effective_start_date' => '2026-03-01',
            'is_valid' => 0,
            'notes' => 'قرار منتهي النفاذ',
        ])->assertRedirect();
        $this->assertFalse($dec->fresh()->is_valid);

        // Soft deactivate & restore employee
        $this->delete(route('employees.destroy', $emp->employee_id))->assertRedirect();
        $this->assertFalse((bool) $emp->fresh()->is_active_record);
        $this->post(route('employees.restore', $emp->employee_id))->assertRedirect();
        $this->assertTrue((bool) $emp->fresh()->is_active_record);

        // Payroll cleanup
        $this->delete(route('employees.payrolls.destroy', [$emp->employee_id, $payroll->payroll_id]))->assertRedirect();
        $this->assertDatabaseMissing('payroll_records', ['payroll_id' => $payroll->payroll_id]);
    }

    public function test_promotion_history_and_direct_document_links_work(): void
    {
        Storage::fake('local');

        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $ministryAuthority = AppointingAuthority::firstOrCreate(['name_ar' => 'وزارة الخدمة'], ['is_active' => true]);
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        if ($bachelorId = QualificationLevel::where('level_code', 'BACHELOR')->value('qualification_level_id')) {
            EmployeeQualification::create([
                'employee_id' => $emp->employee_id,
                'qualification_level_id' => $bachelorId,
                'graduation_date' => '2016-06-01',
            ]);
        }

        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'graduation_date' => '2021-06-01',
        ])->assertRedirect();
        $qual = EmployeeQualification::where('employee_id', $emp->employee_id)
            ->where('qualification_level_id', $lookups['qualLevelPhd']->qualification_level_id)
            ->firstOrFail();

        $this->post(route('decisions.store'), [
            'employee_id' => $emp->employee_id,
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'decision_number' => 'PROMO-2026',
            'issue_date' => '2026-03-01',
            'effective_start_date' => '2026-03-01',
            'is_valid' => 1,
            'notes' => 'ترقية علمية',
            'decision_file' => $this->fakePdf('promo.pdf'),
        ])->assertRedirect();
        $decision = EmployeeDecision::where('decision_number', 'PROMO-2026')->firstOrFail();

        $newRank = AcademicRank::where('rank_code', 'ASSOC_PROF')->first()
            ?? AcademicRank::create([
                'rank_code' => 'ASSOC_'.Str::upper(Str::random(4)),
                'rank_name_ar' => 'أستاذ مشارك '.Str::random(3),
                'rank_order' => 2,
            ]);

        // ترقية عبر علاقة يتدرج_برتبة
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $newRank->academic_rank_id,
            'start_date' => '2026-03-01',
        ])->assertRedirect();

        $freshEmp = $emp->fresh(['academicStaff.rankHistories', 'academicStaff.currentRankAssignment']);
        $this->assertEquals($newRank->academic_rank_id, $freshEmp->current_academic_rank->academic_rank_id);
        $this->assertCount(2, $freshEmp->academicStaff->rankHistories);

        // ربط الوثيقة بالمؤهل وبقرار مستقل (وفق قاعدة الحصرية: وثيقة واحدة لكل كيان مرتبط)
        $this->post(route('employees.documents.store', $emp->employee_id), [
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'شهادة الترقية المرتبطة بالمؤهل',
            'auto_link_number' => 'PROMO-2026-QUAL',
            'qualification_id' => $qual->qualification_id,
            'document_file' => $this->fakePdf('promo_qual.pdf'),
        ])->assertRedirect();

        $qualDoc = Document::where('employee_id', $emp->employee_id)
            ->where('document_title', 'شهادة الترقية المرتبطة بالمؤهل')
            ->firstOrFail();

        $this->post(route('employees.documents.store', $emp->employee_id), [
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'مرفق قرار الترقية',
            'auto_link_number' => 'PROMO-2026-DEC',
            'decision_id' => $decision->decision_id,
            'document_file' => $this->fakePdf('promo_dec.pdf'),
        ])->assertRedirect();

        $decDoc = Document::where('employee_id', $emp->employee_id)
            ->where('document_title', 'مرفق قرار الترقية')
            ->firstOrFail();

        $this->assertEquals($qual->qualification_id, $qualDoc->qualification_id);
        $this->assertNull($qualDoc->decision_id);
        $this->assertEquals($decision->decision_id, $decDoc->decision_id);
        $this->assertNull($decDoc->qualification_id);
    }
}
