<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\University;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class MasterDataTreeExplorerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_master_data_renders_all_12_tabs_and_crud_routes_work(): void
    {
        $this->actingAsSuperAdmin();

        $tabs = [
            'org_units',
            'ranks',
            'grades',
            'statuses',
            'job_positions',
            'payroll_statuses',
            'doc_types',
            'job_titles',
            'decision_types',
            'universities',
            'specializations',
            'qualification_levels',
        ];

        foreach ($tabs as $tab) {
            $resp = $this->get(route('master_data.index', ['tab' => $tab]));
            $resp->assertStatus(200);
        }

        $suffix = Str::upper(Str::random(5));

        // 1. Organizational Units
        $this->post(route('master_data.units.store'), [
            'unit_name_ar' => 'كلية الاختبار ' . $suffix,
            'unit_code' => 'FAC_' . $suffix,
            'unit_type' => 'faculty',
        ])->assertRedirect();
        $unit = OrganizationalUnit::where('unit_code', 'FAC_' . $suffix)->firstOrFail();

        $this->put(route('master_data.units.update', $unit->organizational_unit_id), [
            'unit_name_ar' => 'كلية المعدلة ' . $suffix,
            'unit_code' => 'FAC_' . $suffix,
            'unit_type' => 'college',
        ])->assertRedirect();

        // 2. Job Positions (جديد وفق المخطط)
        $this->post(route('master_data.positions.store'), [
            'position_code' => 'POS_' . $suffix,
            'position_name_ar' => 'موقف اختباري ' . $suffix,
        ])->assertRedirect();
        $pos = JobPosition::where('position_code', 'POS_' . $suffix)->firstOrFail();

        $this->put(route('master_data.positions.update', $pos->job_position_id), [
            'position_code' => 'POS_' . $suffix,
            'position_name_ar' => 'موقف محدث ' . $suffix,
        ])->assertRedirect();

        // 3. Payroll Statuses (جديد وفق المخطط)
        $this->post(route('master_data.payroll_statuses.store'), [
            'status_code' => 'PAY_' . $suffix,
            'status_name_ar' => 'حالة صرف اختبارية ' . $suffix,
            'scope' => 'all',
        ])->assertRedirect();
        $ps = PayrollStatus::where('status_code', 'PAY_' . $suffix)->firstOrFail();

        // 4. Job Titles (بدون employee_category_id)
        $this->post(route('master_data.jobtitles.store'), [
            'title_name_ar' => 'مسمى اختباري ' . $suffix,
        ])->assertRedirect();
        $jt = JobTitle::where('title_name_ar', 'مسمى اختباري ' . $suffix)->firstOrFail();

        $this->put(route('master_data.jobtitles.update', $jt->job_title_id), [
            'title_name_ar' => 'مسمى محدث ' . $suffix,
        ])->assertRedirect();

        // 5. Ranks, Grades, Statuses, DocTypes, DecisionTypes, Universities, Specializations, QualLevels
        $this->post(route('master_data.ranks.store'), [
            'rank_code' => 'RNK_' . $suffix,
            'rank_name_ar' => 'رتبة اختبارية ' . $suffix,
            'rank_order' => 10,
        ])->assertRedirect();
        $rank = AcademicRank::where('rank_code', 'RNK_' . $suffix)->firstOrFail();

        $this->post(route('master_data.grades.store'), [
            'grade_code' => 'GRD_' . $suffix,
            'grade_name_ar' => 'درجة اختبارية ' . $suffix,
        ])->assertRedirect();
        $grade = JobGrade::where('grade_code', 'GRD_' . $suffix)->firstOrFail();

        $this->post(route('master_data.statuses.store'), [
            'status_code' => 'STS_' . $suffix,
            'status_name_ar' => 'حالة اختبارية ' . $suffix,
            'is_active_status' => 1,
        ])->assertRedirect();
        $status = EmploymentStatus::where('status_code', 'STS_' . $suffix)->firstOrFail();

        $this->post(route('master_data.doctypes.store'), [
            'type_code' => 'DOC_' . $suffix,
            'type_name_ar' => 'نوع وثيقة ' . $suffix,
            'applies_to' => 'employee',
        ])->assertRedirect();
        $dt = DocumentType::where('type_code', 'DOC_' . $suffix)->firstOrFail();

        $this->post(route('master_data.decisiontypes.store'), [
            'type_code' => 'DEC_' . $suffix,
            'type_name_ar' => 'نوع قرار ' . $suffix,
        ])->assertRedirect();
        $decT = DecisionType::where('type_code', 'DEC_' . $suffix)->firstOrFail();

        $this->post(route('master_data.universities.store'), [
            'university_name_ar' => 'جامعة اختبارية ' . $suffix,
        ])->assertRedirect();
        $univ = University::where('university_name_ar', 'جامعة اختبارية ' . $suffix)->firstOrFail();

        $this->post(route('master_data.specializations.store'), [
            'specialization_name_ar' => 'تخصص اختباري ' . $suffix,
            'specialization_type' => 'general',
        ])->assertRedirect();
        $spec = Specialization::where('specialization_name_ar', 'تخصص اختباري ' . $suffix)->firstOrFail();

        $this->post(route('master_data.quallevels.store'), [
            'level_code' => 'LVL_' . $suffix,
            'level_name_ar' => 'مستوى اختباري ' . $suffix,
            'level_order' => 8,
        ])->assertRedirect();
        $ql = QualificationLevel::where('level_code', 'LVL_' . $suffix)->firstOrFail();

        // 6. Clean Deletions
        $this->delete(route('master_data.quallevels.destroy', $ql->qualification_level_id))->assertRedirect();
        $this->delete(route('master_data.specializations.destroy', $spec->specialization_id))->assertRedirect();
        $this->delete(route('master_data.universities.destroy', $univ->university_id))->assertRedirect();
        $this->delete(route('master_data.decisiontypes.destroy', $decT->decision_type_id))->assertRedirect();
        $this->delete(route('master_data.doctypes.destroy', $dt->document_type_id))->assertRedirect();
        $this->delete(route('master_data.jobtitles.destroy', $jt->job_title_id))->assertRedirect();
        $this->delete(route('master_data.payroll_statuses.destroy', $ps->payroll_status_id))->assertRedirect();
        $this->delete(route('master_data.positions.destroy', $pos->job_position_id))->assertRedirect();
        $this->delete(route('master_data.statuses.destroy', $status->employment_status_id))->assertRedirect();
        $this->delete(route('master_data.grades.destroy', $grade->job_grade_id))->assertRedirect();
        $this->delete(route('master_data.ranks.destroy', $rank->academic_rank_id))->assertRedirect();
        $this->delete(route('master_data.units.destroy', $unit->organizational_unit_id))->assertRedirect();
    }
}
