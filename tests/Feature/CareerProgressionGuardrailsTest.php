<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\EmployeeQualification;
use App\Models\JobGrade;
use App\Models\QualificationLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class CareerProgressionGuardrailsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_academic_rank_blocks_demotion_duplicate_skipping_and_allows_sequential_promotion(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $emp->academicStaff->rankHistories()->delete();
        $emp->qualifications()->delete();

        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        $master = QualificationLevel::where('level_code', 'MASTER')->firstOrFail();
        $doctorate = QualificationLevel::where('level_code', 'DOCTORATE')->firstOrFail();

        EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'degree_title' => 'بكالوريوس',
            'graduation_date' => '2016-06-01',
            'is_highest_qualification' => true,
        ]);

        $teachingAsst = AcademicRank::where('rank_code', 'TEACHING_ASST')->firstOrFail();
        $lecturer = AcademicRank::where('rank_code', 'LECTURER')->firstOrFail();
        $asstProf = AcademicRank::where('rank_code', 'ASST_PROF')->firstOrFail();
        $assocProf = AcademicRank::where('rank_code', 'ASSOC_PROF')->firstOrFail();
        $prof = AcademicRank::where('rank_code', 'PROF')->firstOrFail();

        // 1. Initial direct jump to PROF is blocked
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $prof->academic_rank_id,
            'start_date' => '2024-01-01',
            'is_current' => 1,
        ])->assertSessionHasErrors('academic_rank_id');

        // 2. Valid initial rank (TEACHING_ASST) succeeds
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $teachingAsst->academic_rank_id,
            'start_date' => '2020-01-01',
            'is_current' => 1,
        ])->assertRedirect();

        // 3. Re-granting already-held rank is blocked
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $teachingAsst->academic_rank_id,
            'start_date' => '2021-01-01',
            'is_current' => 1,
        ])->assertSessionHasErrors('academic_rank_id');

        // 4. Skipping from TEACHING_ASST (5) straight to PROF (1) or ASST_PROF (3) is blocked
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $prof->academic_rank_id,
            'start_date' => '2022-01-01',
            'is_current' => 1,
        ])->assertSessionHasErrors('academic_rank_id');

        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $asstProf->academic_rank_id,
            'start_date' => '2022-01-01',
            'is_current' => 1,
        ])->assertSessionHasErrors('academic_rank_id');

        // 5. Sequential progression: TEACHING_ASST -> LECTURER (with Master) -> ASST_PROF (with Doctorate) -> ASSOC_PROF -> PROF
        EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $master->qualification_level_id,
            'degree_title' => 'ماجستير',
            'graduation_date' => '2020-06-01',
            'is_highest_qualification' => true,
        ]);

        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $lecturer->academic_rank_id,
            'start_date' => '2021-01-01',
            'is_current' => 1,
        ])->assertRedirect();

        // Demotion back to TEACHING_ASST is blocked
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $teachingAsst->academic_rank_id,
            'start_date' => '2022-01-01',
            'is_current' => 1,
        ])->assertSessionHasErrors('academic_rank_id');

        EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $doctorate->qualification_level_id,
            'degree_title' => 'دكتوراه',
            'graduation_date' => '2022-05-01',
            'is_highest_qualification' => true,
        ]);

        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $asstProf->academic_rank_id,
            'start_date' => '2022-06-01',
            'is_current' => 1,
        ])->assertRedirect();

        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $assocProf->academic_rank_id,
            'start_date' => '2024-06-01',
            'is_current' => 1,
        ])->assertRedirect();

        // Chronological guard: start_date earlier than current rank start_date is blocked
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $prof->academic_rank_id,
            'start_date' => '2023-01-01',
            'is_current' => 1,
        ])->assertSessionHasErrors('academic_rank_id');

        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $prof->academic_rank_id,
            'start_date' => '2026-06-01',
            'is_current' => 1,
        ])->assertRedirect();

        $this->assertSame($prof->academic_rank_id, $emp->fresh()->current_academic_rank?->academic_rank_id);
    }

    public function test_master_data_and_quick_add_reject_qualification_names_and_duplicate_rank_order(): void
    {
        $this->actingAsSuperAdmin();

        $this->post(route('master_data.ranks.store'), [
            'rank_code' => 'BK_TEST',
            'rank_name_ar' => 'بكالريوس',
            'rank_order' => 25,
        ])->assertSessionHasErrors('rank_name_ar');

        $this->postJson(route('quick.add.rank'), [
            'rank_name_ar' => 'ماجستير',
            'rank_order' => 26,
        ])->assertStatus(422);

        $existingOrder = AcademicRank::value('rank_order');
        $this->post(route('master_data.ranks.store'), [
            'rank_code' => 'DUP_ORD_'.Str::upper(Str::random(4)),
            'rank_name_ar' => 'رتبة مكررة '.Str::random(4),
            'rank_order' => $existingOrder,
        ])->assertSessionHasErrors('rank_order');
    }

    public function test_workflow_change_request_rejects_invalid_rank_jump(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $prof = AcademicRank::where('rank_code', 'PROF')->firstOrFail();

        // Employee starts at ASST_PROF (3); requesting PROF (1) via workflow must be rejected
        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'request_category' => 'academic_rank_update',
            'target_table' => 'academic_rank_histories',
            'requested_values' => [
                'academic_rank_id' => $prof->academic_rank_id,
                'start_date' => '2026-06-01',
            ],
            'reason' => 'طلب ترقية غير متسلسلة',
        ])->assertSessionHasErrors('requested_values');
    }

    public function test_qualification_highest_guard_and_auto_repromote_on_delete(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $phd = QualificationLevel::where('level_code', 'DOCTORATE')->firstOrFail();
        $master = QualificationLevel::where('level_code', 'MASTER')->firstOrFail();
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();

        // Grant BACHELOR first (prerequisite)
        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $bachelor->qualification_level_id,
            'degree_title' => 'بكالوريوس علوم الحاسوب',
            'graduation_date' => '2014-06-01',
            'is_highest' => 1,
        ])->assertRedirect();

        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $phd->qualification_level_id,
            'degree_title' => 'دكتوراه علوم الحاسوب',
            'graduation_date' => '2020-06-01',
            'award_date' => '2020-07-01',
            'is_highest' => 1,
        ])->assertRedirect();

        // Cannot mark MASTER as highest when DOCTORATE already exists
        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $master->qualification_level_id,
            'degree_title' => 'ماجستير علوم الحاسوب',
            'graduation_date' => '2017-06-01',
            'is_highest' => 1,
        ])->assertSessionHasErrors('qualification_level_id');

        // Adding MASTER with is_highest=0 succeeds
        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $master->qualification_level_id,
            'degree_title' => 'ماجستير علوم الحاسوب',
            'graduation_date' => '2017-06-01',
            'is_highest' => 0,
        ])->assertRedirect();

        // Deleting DOCTORATE auto-promotes MASTER to highest
        $phdRow = EmployeeQualification::where('employee_id', $emp->employee_id)
            ->where('qualification_level_id', $phd->qualification_level_id)
            ->firstOrFail();

        $this->delete(route('employees.qualifications.destroy', [$emp->employee_id, $phdRow->qualification_id]))
            ->assertRedirect();

        $masterRow = EmployeeQualification::where('employee_id', $emp->employee_id)
            ->where('qualification_level_id', $master->qualification_level_id)
            ->firstOrFail();

        $this->assertTrue((bool) $masterRow->is_highest_qualification);
    }

    public function test_admin_grade_blocks_demotion(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');

        $g7 = JobGrade::where('grade_code', 'G7')->firstOrFail();

        // Employee starts at G5; demoting to G7 must fail
        $this->put(route('employees.update.administrative', $emp->employee_id), [
            'job_grade_id' => $g7->job_grade_id,
            'grade_start_date' => '2026-06-01',
        ])->assertSessionHasErrors('job_grade_id');
    }
}
