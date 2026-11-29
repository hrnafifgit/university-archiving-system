<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\OrganizationalUnit;
use App\Models\PayrollStatus;
use App\Models\University;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaUiParityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_stage1_countries_crud_and_master_data_bilingual_active_fields(): void
    {
        $this->actingAsSuperAdmin();
        $suffix = Str::upper(Str::random(4));
        $iso = chr(random_int(65, 90)).chr(random_int(65, 90));

        // ضمان عدم تعارض رمز ISO مع صف موجود
        while (Country::where('iso_code', $iso)->exists()) {
            $iso = chr(random_int(65, 90)).chr(random_int(65, 90));
        }

        // 1. شاشة الدول والجنسيات تعرض التبويب والجدول الكامل
        $this->get(route('master_data.index', ['tab' => 'countries']))
            ->assertStatus(200)
            ->assertSee('دليل الدول والجنسيات')
            ->assertSee('modal-add-country');

        // إنشاء دولة
        $this->post(route('master_data.countries.store'), [
            'country_name_ar' => 'جمهورية اختبار '.$suffix,
            'country_name_en' => 'Test Republic '.$suffix,
            'iso_code' => strtolower($iso),
        ])->assertRedirect(route('master_data.index', ['tab' => 'countries']));

        $country = Country::where('iso_code', $iso)->firstOrFail();
        $this->assertSame('Test Republic '.$suffix, $country->country_name_en);

        // تعديل الدولة
        $this->put(route('master_data.countries.update', $country->country_id), [
            'country_name_ar' => 'دولة معدلة '.$suffix,
            'country_name_en' => 'Updated Country '.$suffix,
            'iso_code' => $iso,
        ])->assertRedirect(route('master_data.index', ['tab' => 'countries']));
        $this->assertSame('Updated Country '.$suffix, $country->fresh()->country_name_en);

        // حماية الحذف عند الارتباط بجامعة
        $univ = University::create([
            'university_name_ar' => 'جامعة مرتبطة '.$suffix,
            'country_id' => $country->country_id,
            'is_active' => true,
        ]);
        $this->delete(route('master_data.countries.destroy', $country->country_id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('countries', ['country_id' => $country->country_id]);

        $univ->delete();
        $this->delete(route('master_data.countries.destroy', $country->country_id))
            ->assertRedirect(route('master_data.index', ['tab' => 'countries']))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('countries', ['country_id' => $country->country_id]);

        // 2. الحقول ثنائية اللغة وحالة النشاط في البيانات المرجعية
        $this->post(route('master_data.units.store'), [
            'unit_name_ar' => 'كلية الحوسبة '.$suffix,
            'unit_name_en' => 'College of Computing '.$suffix,
            'unit_code' => 'CMP_'.$suffix,
            'unit_type' => 'faculty',
            'is_active' => '0',
        ])->assertRedirect();

        $unit = OrganizationalUnit::where('unit_code', 'CMP_'.$suffix)->firstOrFail();
        $this->assertSame('College of Computing '.$suffix, $unit->unit_name_en);
        $this->assertFalse((bool) $unit->is_active);

        $this->post(route('master_data.doctypes.store'), [
            'type_code' => 'DTP_'.$suffix,
            'type_name_ar' => 'مستند اختباري '.$suffix,
            'type_name_en' => 'Test Doc '.$suffix,
            'applies_to' => 'qualification',
            'is_required_by_default' => '1',
            'is_active' => '1',
        ])->assertRedirect();

        $docType = DocumentType::where('type_code', 'DTP_'.$suffix)->firstOrFail();
        $this->assertSame('Test Doc '.$suffix, $docType->type_name_en);
        $this->assertTrue((bool) $docType->is_required_by_default);
        $this->assertTrue((bool) $docType->is_active);

        $this->post(route('master_data.grades.store'), [
            'grade_code' => 'G_'.$suffix,
            'grade_name_ar' => 'درجة اختبارية '.$suffix,
            'grade_name_en' => 'Grade '.$suffix,
        ])->assertRedirect();
        $this->assertSame('Grade '.$suffix, JobGrade::where('grade_code', 'G_'.$suffix)->value('grade_name_en'));

        $this->post(route('master_data.statuses.store'), [
            'status_code' => 'ST_'.$suffix,
            'status_name_ar' => 'حالة اختبارية '.$suffix,
            'status_name_en' => 'Status '.$suffix,
            'is_active_status' => '1',
        ])->assertRedirect();
        $this->assertSame('Status '.$suffix, EmploymentStatus::where('status_code', 'ST_'.$suffix)->value('status_name_en'));

        $this->post(route('master_data.decisiontypes.store'), [
            'type_code' => 'DCT_'.$suffix,
            'type_name_ar' => 'قرار اختباري '.$suffix,
            'type_name_en' => 'Decision '.$suffix,
            'requires_end_date' => '1',
            'is_active' => '1',
        ])->assertRedirect();
        $decType = DecisionType::where('type_code', 'DCT_'.$suffix)->firstOrFail();
        $this->assertSame('Decision '.$suffix, $decType->type_name_en);
        $this->assertTrue((bool) $decType->requires_end_date);

        $this->post(route('master_data.positions.store'), [
            'position_code' => 'PS_'.$suffix,
            'position_name_ar' => 'موقف '.$suffix,
            'is_active' => '0',
        ])->assertRedirect();
        $this->assertFalse((bool) JobPosition::where('position_code', 'PS_'.$suffix)->value('is_active'));

        $this->post(route('master_data.payroll_statuses.store'), [
            'status_code' => 'PR_'.$suffix,
            'status_name_ar' => 'صرف '.$suffix,
            'scope' => 'academic',
            'is_active' => '0',
        ])->assertRedirect();
        $this->assertFalse((bool) PayrollStatus::where('status_code', 'PR_'.$suffix)->value('is_active'));
    }

    public function test_stage2_employee_360_qualification_verification_and_decisions_tab(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        // التحقق من شاشة الإنشاء: البيانات الأساسية المشتركة + الأنواع الأربعة + البيانات المرتبطة (الوحدة، الوضع الوظيفي، المؤهل، الراتب، المرفقات)
        $this->get(route('employees.create'))
            ->assertStatus(200)
            ->assertSee('value="academic"', false)
            ->assertSee('value="administrative"', false)
            ->assertSee('value="dual"', false)
            ->assertSee('value="hourly"', false)
            ->assertSee('full_name_ar')
            ->assertSee('approval_status')
            ->assertSee('panel-academic')
            ->assertSee('panel-administrative')
            ->assertSee('panel-hourly')
            ->assertSee('academic_rank_id')
            ->assertSee('job_grade_id')
            ->assertSee('first_contract_date')
            ->assertSee('job_classification')
            ->assertSee('contract_number')
            ->assertSee('wage_system')
            ->assertSee('approved_wage')
            ->assertSee('organizational_unit_id')
            ->assertSee('employment_status_id')
            ->assertSee('payroll_status_id')
            ->assertSee('qualification_level_id')
            ->assertDontSee('dual_role_notes');

        // إنشاء كادر مزدوج (أكاديمي وإداري) مع حالة اعتماد pending وتسكين تنظيمي
        $minNum = 'MIN-DUAL-'.random_int(1000, 9999);
        $this->post(route('employees.store'), [
            'staff_type' => 'dual',
            'full_name_ar' => 'د. نبيل المزدوج',
            'gender' => 'male',
            'employee_number' => $minNum,
            'email' => 'nabil@ibb.edu.ye',
            'address' => 'إب',
            'approval_status' => 'pending',
            'academic_appointment_date' => '2024-01-15',
            'academic_rank_id' => $lookups['rank']->academic_rank_id,
            'admin_appointment_date' => '2024-02-01',
            'job_grade_id' => $lookups['jobGrade']->job_grade_id,
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect();

        $minEmp = Employee::where('employee_number', $minNum)->firstOrFail();
        $this->assertTrue($minEmp->isAcademic());
        $this->assertTrue($minEmp->isAdministrative());
        $this->assertSame('pending', $minEmp->approval_status);
        $this->assertSame($lookups['rank']->academic_rank_id, $minEmp->current_academic_rank?->academic_rank_id);
        $this->assertSame($lookups['jobGrade']->job_grade_id, $minEmp->current_job_grade?->job_grade_id);
        $this->assertCount(0, $minEmp->qualifications);
        $this->assertCount(1, $minEmp->unitAssignments);
        $this->assertCount(0, $minEmp->employmentRecords);

        // إنشاء متعاقد بدون رقم وظيفي ومع بيانات كيان المتعاقد وعقد المتعاقد
        $this->post(route('employees.store'), [
            'staff_type' => 'hourly',
            'full_name_ar' => 'أ. طلال المتعاقد',
            'gender' => 'male',
            'first_contract_date' => '2026-01-01',
            'job_classification' => 'أكاديمي',
            'contract_number' => 'CNT-TEST-99',
            'wage_system' => 'hourly',
            'approved_wage' => '3500.50',
            'weekly_hours' => 10,
            'contract_start_date' => '2026-02-01',
            'contract_end_date' => '2026-12-31',
        ])->assertRedirect();

        $minHourly = Employee::where('full_name_ar', 'أ. طلال المتعاقد')->firstOrFail();
        $this->assertNull($minHourly->employee_number);
        $this->assertTrue($minHourly->isHourly());
        $this->assertSame('أكاديمي', $minHourly->hourlyContractor->job_classification);
        $contract = $minHourly->hourlyContractor->latestContract;
        $this->assertNotNull($contract);
        $this->assertSame('CNT-TEST-99', $contract->contract_number);
        $this->assertSame('hourly', $contract->wage_system);
        $this->assertSame('3500.50', (string) $contract->approved_wage);

        // إضافة مؤهل بحالة تحقق "قيد المراجعة" ثم تحديثها إلى "موثق"
        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'degree_title' => 'دكتوراه هندسة البرمجيات',
            'specialization_id' => $lookups['spec']->specialization_id,
            'verification_status' => 'pending',
            'is_highest' => '1',
        ])->assertRedirect(route('employees.show', $emp->employee_id));

        $qual = EmployeeQualification::where('employee_id', $emp->employee_id)
            ->where('degree_title', 'دكتوراه هندسة البرمجيات')
            ->firstOrFail();
        $this->assertSame('pending', $qual->verification_status);

        $this->put(route('employees.qualifications.update', [$emp->employee_id, $qual->qualification_id]), [
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'degree_title' => 'دكتوراه هندسة البرمجيات',
            'verification_status' => 'verified',
            'is_highest' => '1',
        ])->assertRedirect(route('employees.show', $emp->employee_id));
        $this->assertSame('verified', $qual->fresh()->verification_status);

        // إصدار قرار إداري من داخل ملف الكادر 360° والعودة لتبويب القرارات
        $this->post(route('decisions.store'), [
            'employee_id' => $emp->employee_id,
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'decision_number' => 'DEC-360-99',
            'issue_date' => '2026-05-01',
            'effective_start_date' => '2026-05-01',
            'effective_end_date' => '2027-05-01',
            'is_valid' => '1',
            'notes' => 'قرار اختباري من تبويب الكادر',
            'redirect_to' => 'employee',
        ])->assertRedirect(route('employees.show', ['id' => $emp->employee_id, 'tab' => 'decisions']));

        $this->assertDatabaseHas('employee_decisions', [
            'employee_id' => $emp->employee_id,
            'decision_number' => 'DEC-360-99',
        ]);

        // التحقق من عرض التبويب والشارات في ملف الكادر 360°
        $this->get(route('employees.show', $emp->employee_id))
            ->assertStatus(200)
            ->assertSee('content-tab-decisions')
            ->assertSee('DEC-360-99')
            ->assertSee('موثق ومطابق')
            ->assertSee('openEditDocMetaModal');
    }

    public function test_stage3_and_4_archive_metadata_update_users_filter_audit_diff_and_nav_links(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id);

        $qualA = EmployeeQualification::create([
            'employee_id' => $empA->employee_id,
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'degree_title' => 'دكتوراه ربط',
            'is_highest_qualification' => true,
            'verification_status' => 'verified',
        ]);
        $qualB = EmployeeQualification::create([
            'employee_id' => $empB->employee_id,
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'degree_title' => 'دكتوراه لكادر آخر',
            'is_highest_qualification' => true,
            'verification_status' => 'verified',
        ]);
        $decA = EmployeeDecision::create([
            'employee_id' => $empA->employee_id,
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'decision_number' => 'LINK-101',
            'issue_date' => '2026-01-01',
            'effective_start_date' => '2026-01-01',
            'is_valid' => true,
        ]);

        $doc = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'وثيقة قبل التعديل',
            'auto_link_number' => 'OLD-1',
            'document_date' => '2026-01-01',
            'is_confidential' => false,
            'created_at' => now(),
        ]);
        DocumentVersion::create([
            'document_id' => $doc->document_id,
            'version_number' => 1,
            'storage_key' => 'archives/dummy/test_v1.pdf',
            'original_file_name' => 'test.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'checksum_sha256' => hash('sha256', 'dummy'),
            'uploaded_at' => now(),
            'is_current' => true,
        ]);

        // منع ربط وثيقة كادر بمؤهل يعود لكادر آخر
        $this->put(route('archive.update_metadata', $doc->document_id), [
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'محاولة ربط خاطئة',
            'qualification_id' => $qualB->qualification_id,
        ])->assertSessionHasErrors('qualification_id');

        // تحديث البيانات الوصفية والربط وسرية الوثيقة بنجاح
        $this->put(route('archive.update_metadata', $doc->document_id), [
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'وثيقة محدثة ومربوطة',
            'auto_link_number' => 'LINK-101',
            'document_date' => '2026-06-15',
            'qualification_id' => $qualA->qualification_id,
            'decision_id' => $decA->decision_id,
            'is_confidential' => '1',
            'redirect_to' => 'employee',
        ])->assertRedirect(route('employees.show', ['id' => $empA->employee_id, 'tab' => 'docs']));

        $doc->refresh();
        $this->assertSame('وثيقة محدثة ومربوطة', $doc->document_title);
        $this->assertSame($qualA->qualification_id, $doc->qualification_id);
        $this->assertSame($decA->decision_id, $doc->decision_id);
        $this->assertTrue((bool) $doc->is_confidential);

        $this->assertDatabaseHas('audit_logs', [
            'action_code' => 'DOCUMENT_METADATA_UPDATE',
            'entity_id' => $doc->document_id,
        ]);

        // فحص واجهة المستخدمين (تصفية الحالة + التجميع بالشاشة + البحث) وسجل التدقيق (جدول الفروقات) والتنقل العالمي
        $this->get(route('users.index', ['status' => 'active']))
            ->assertStatus(200)
            ->assertSee('filterPermissionCards')
            ->assertSee('الحسابات النشطة');

        $this->get(route('audit_logs.index'))
            ->assertStatus(200)
            ->assertSee('AUDIT_FIELD_LABELS')
            ->assertSee('auditDiffTableWrap')
            ->assertSee('openPayloadModalFromBtn');

        $this->get(route('dashboard'))
            ->assertStatus(200)
            ->assertDontSee(route('archive.compliance'))
            ->assertSee(route('maintenance.system.index'))
            ->assertSee(route('developer.api_docs'))
            ->assertSee(route('account.show'));
    }
}
