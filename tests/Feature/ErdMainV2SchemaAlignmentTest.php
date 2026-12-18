<?php

namespace Tests\Feature;

use App\Models\AdministrativeGradeHistory;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\JobGrade;
use App\Models\QualificationGrade;
use App\Models\QualificationLevel;
use App\Models\University;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ErdMainV2SchemaAlignmentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_schema_columns_and_tables_match_erd_main_v2(): void
    {
        $this->assertTrue(Schema::hasColumns('employees', ['address', 'email']));
        $this->assertTrue(Schema::hasColumns('employee_decisions', ['annual_number', 'decision_year', 'statement']));
        $this->assertTrue(Schema::hasTable('employee_decision_members'));
        $this->assertTrue(Schema::hasTable('administrative_grade_histories'));
        $this->assertFalse(Schema::hasColumn('employment_records', 'job_grade_id'));
        $this->assertTrue(Schema::hasColumn('employee_qualifications', 'dispatch_decision_id'));
        $this->assertTrue(Schema::hasColumn('app_users', 'data_domain'));
    }

    public function test_employee_address_email_admin_grade_history_collective_decision_and_dispatch_qual(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $this->actingAsAppUser($admin);

        // 1. إنشاء كادر إداري مع العنوان والبريد الإلكتروني والدرجة الوظيفية (ينال_درجة M:N)
        $empNum = 'V2-ADM-'.random_int(1000, 9999);
        $this->post(route('employees.store'), [
            'full_name_ar' => 'أ. طارق الإداري',
            'employee_number' => $empNum,
            'gender' => 'male',
            'phone_number' => '771112233',
            'address' => 'إب - شارع الجامعة',
            'email' => 'tareq@ibb.edu.ye',
            'staff_type' => 'administrative',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'job_title_id' => $lookups['jobTitle']->job_title_id,
            'job_grade_id' => $lookups['jobGrade']->job_grade_id,
            'start_date' => '2026-01-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $empAdm = Employee::where('employee_number', $empNum)->firstOrFail();
        $this->assertSame('إب - شارع الجامعة', $empAdm->address);
        $this->assertSame('tareq@ibb.edu.ye', $empAdm->email);
        $this->assertSame($lookups['jobGrade']->job_grade_id, $empAdm->current_job_grade?->job_grade_id);

        // ترقية الدرجة الوظيفية للإداري تغلق الدرجة السابقة وتحافظ على سجل واحد حالي
        $grade2 = JobGrade::create(['grade_code' => 'GRD-V2-'.Str::random(4), 'grade_name_ar' => 'الدرجة الثانية V2']);
        $this->put(route('employees.update.administrative', $empAdm->employee_id), [
            'job_grade_id' => $grade2->job_grade_id,
            'grade_start_date' => '2026-06-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(
            1,
            AdministrativeGradeHistory::where('employee_id', $empAdm->employee_id)
                ->whereNull('end_date')
                ->count()
        );
        $this->assertSame($grade2->job_grade_id, $empAdm->fresh()->current_job_grade?->job_grade_id);

        // 2. قرار إداري جماعي (يشمل M:N) يشمل موظفين اثنين مع الرقم السنوي والسنة والبيان
        $empOther = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $decType = DecisionType::first() ?? DecisionType::create(['type_code' => 'COMM-V2', 'type_name_ar' => 'تشكيل لجنة']);

        $this->post(route('decisions.store'), [
            'employee_ids' => [$empAdm->employee_id, $empOther->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-M2N-'.random_int(100, 999),
            'annual_number' => '45',
            'decision_year' => 2026,
            'issue_date' => '2026-02-01',
            'effective_start_date' => '2026-02-01',
            'statement' => 'لجنة فحص ومطابقة الأرشيف',
            'is_valid' => '1',
            'decision_file' => UploadedFile::fake()->createWithContent('m2n-decision.pdf', "%PDF-1.4\n%Test\n"),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $decision = EmployeeDecision::where('annual_number', '45')->where('decision_year', 2026)->firstOrFail();
        $this->assertCount(2, $decision->employees);
        $this->assertTrue($empAdm->decisions()->where('employee_decisions.decision_id', $decision->decision_id)->exists());
        $this->assertTrue($empOther->decisions()->where('employee_decisions.decision_id', $decision->decision_id)->exists());

        // 3. مؤهل علمي مرتبط بقرار الإيفاد (بقرار_إيفاد N:1) مع التسلسل الأكاديمي
        $bachelorLevel = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        $masterLevel = QualificationLevel::where('level_code', 'MASTER')->firstOrFail();
        $university = University::firstOrFail();
        $ql = QualificationLevel::whereIn('level_code', ['DOCTORATE', 'PHD'])->first()
            ?? QualificationLevel::create(['level_code' => 'PHD-V2', 'level_name_ar' => 'دكتوراه', 'level_order' => 9]);
        EmployeeQualification::create([
            'employee_id' => $empAdm->employee_id,
            'qualification_level_id' => $bachelorLevel->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'university_id' => $university->university_id,
            'graduation_date' => '2016-06-01',
        ]);
        EmployeeQualification::create([
            'employee_id' => $empAdm->employee_id,
            'qualification_level_id' => $masterLevel->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'university_id' => $university->university_id,
            'graduation_date' => '2019-06-01',
        ]);
        $this->post(route('employees.qualifications.store', $empAdm->employee_id), [
            'qualification_level_id' => $ql->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'university_id' => $university->university_id,
            'graduation_date' => '2024-06-01',
            'dispatch_decision_id' => $decision->decision_id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $qual = EmployeeQualification::where('employee_id', $empAdm->employee_id)
            ->where('qualification_level_id', $ql->qualification_level_id)
            ->firstOrFail();
        $this->assertSame($decision->decision_id, $qual->dispatch_decision_id);

        // 4. عزل مجال البيانات القطاعي (data_domain = academic)
        $acadEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $acadUser = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER', null, null, 'academic');

        $this->assertTrue($acadUser->fresh()->canAccessEmployee($acadEmp));
        $this->assertFalse($acadUser->fresh()->canAccessEmployee($empAdm));
        $this->assertTrue(Employee::visibleTo($acadUser->fresh())->where('employee_id', $acadEmp->employee_id)->exists());
        $this->assertFalse(Employee::visibleTo($acadUser->fresh())->where('employee_id', $empAdm->employee_id)->exists());

        // التحقق من عمل View الموحد مع الجدول الجديد
        $viewRow = DB::table('v_employee_current_primary_employment')->where('employee_id', $empAdm->employee_id)->first();
        $this->assertNotNull($viewRow);
        $this->assertSame($grade2->grade_name_ar, $viewRow->grade_name_ar);

        // 5. إنشاء كادر مع عدة مؤهلات (1:N) واختيار الجامعة من الكيان المرتبط بالدولة
        $country = Country::firstOrCreate(['country_name_ar' => 'اليمن']);
        $univ = University::create([
            'university_name_ar' => 'جامعة إب - اختبار '.Str::random(4),
            'country_id' => $country->country_id,
            'is_active' => true,
        ]);
        $multiNum = 'MULTI-Q-'.random_int(1000, 9999);
        $this->post(route('employees.store'), [
            'full_name_ar' => 'د. متعددة المؤهلات',
            'employee_number' => $multiNum,
            'gender' => 'female',
            'staff_type' => 'academic',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'start_date' => '2026-01-01',
            'appointment_qual_level_id' => $bachelorLevel->qualification_level_id,
            'qualifications' => [
                [
                    'qualification_level_id' => $bachelorLevel->qualification_level_id,
                    'specialization_id' => $lookups['spec']->specialization_id,
                    'university_id' => $univ->university_id,
                    'graduation_date' => '2018-06-01',
                    'qualification_grade_id' => QualificationGrade::value('qualification_grade_id'),
                ],
                [
                    'qualification_level_id' => $masterLevel->qualification_level_id,
                    'specialization_id' => $lookups['spec']->specialization_id,
                    'university_id' => $univ->university_id,
                    'graduation_date' => '2022-06-01',
                ],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $multiEmp = Employee::with('qualifications.university')->where('employee_number', $multiNum)->firstOrFail();
        $this->assertCount(2, $multiEmp->qualifications);
        $this->assertSame(1, $multiEmp->qualifications->where('is_highest_qualification', true)->count());
        $this->assertSame($country->country_id, $multiEmp->qualifications->first()->university?->country_id);
    }
}
