<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\QualificationLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EmployeeCreationValidationGuardrailsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rejects_birth_date_after_appointment_date_or_under_18(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        // 1. تاريخ الميلاد بعد تاريخ التعيين (غير ممكن منطقياً)
        $response = $this->post(route('employees.store'), [
            'full_name_ar' => 'أحمد علي اختبار',
            'gender' => 'male',
            'staff_type' => 'administrative',
            'organizational_unit_id' => $unitId,
            'date_of_birth' => '2005-01-01',
            'first_appointment_date' => '2000-01-01',
        ]);
        $response->assertSessionHasErrors('first_appointment_date');

        // 2. العمر عند التعيين أقل من 18 عاماً (مثلاً 12 سنة)
        $response2 = $this->post(route('employees.store'), [
            'full_name_ar' => 'أحمد علي اختبار',
            'gender' => 'male',
            'staff_type' => 'administrative',
            'organizational_unit_id' => $unitId,
            'date_of_birth' => '2010-01-01',
            'first_appointment_date' => '2022-01-01',
        ]);
        $response2->assertSessionHasErrors('first_appointment_date');
    }

    public function test_rejects_doctorate_appointed_as_teaching_assistant(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $docQual = QualificationLevel::whereIn('level_code', ['DOCTORATE', 'PHD'])->firstOrFail();
        $teachingAsstRank = AcademicRank::where('rank_code', 'TEACHING_ASST')->firstOrFail();

        // محاولة تسجيل دكتور برتبة معيد (ممنوع نظامياً ومنطقياً)
        $response = $this->post(route('employees.store'), [
            'full_name_ar' => 'د. محمد عبدالله اختبار',
            'gender' => 'male',
            'staff_type' => 'academic',
            'organizational_unit_id' => $unitId,
            'date_of_birth' => '1985-05-01',
            'first_appointment_date' => '2020-01-01',
            'appointment_qual_level_id' => $docQual->qualification_level_id,
            'academic_rank_id' => $teachingAsstRank->academic_rank_id,
            'rank_histories' => [
                [
                    'academic_rank_id' => $teachingAsstRank->academic_rank_id,
                    'start_date' => '2020-01-01',
                    'is_current' => 1,
                ],
            ],
        ]);

        $response->assertSessionHasErrors(['academic_rank_id', 'appointment_qual_level_id']);
    }

    public function test_rejects_bachelor_appointed_as_assistant_professor(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $bachelorQual = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        $asstProfRank = AcademicRank::where('rank_code', 'ASST_PROF')->firstOrFail();

        // محاولة تسجيل بكالوريوس برتبة أستاذ مساعد (تشترط الدكتوراه)
        $response = $this->post(route('employees.store'), [
            'full_name_ar' => 'سالم قاسم اختبار',
            'gender' => 'male',
            'staff_type' => 'academic',
            'organizational_unit_id' => $unitId,
            'date_of_birth' => '1995-05-01',
            'first_appointment_date' => '2022-01-01',
            'appointment_qual_level_id' => $bachelorQual->qualification_level_id,
            'academic_rank_id' => $asstProfRank->academic_rank_id,
        ]);

        $response->assertSessionHasErrors(['academic_rank_id', 'appointment_qual_level_id']);
    }

    public function test_rejects_rank_end_date_before_start_date(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $teachingAsstRank = AcademicRank::where('rank_code', 'TEACHING_ASST')->firstOrFail();
        $bachelorQual = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();

        // تاريخ الانتهاء يسبق تاريخ البدء في سجل الرتب
        $response = $this->post(route('employees.store'), [
            'full_name_ar' => 'عادل علي اختبار',
            'gender' => 'male',
            'staff_type' => 'academic',
            'organizational_unit_id' => $unitId,
            'date_of_birth' => '1995-05-01',
            'first_appointment_date' => '2020-01-01',
            'appointment_qual_level_id' => $bachelorQual->qualification_level_id,
            'rank_histories' => [
                [
                    'academic_rank_id' => $teachingAsstRank->academic_rank_id,
                    'start_date' => '2022-01-01',
                    'end_date' => '2020-01-01', // قبل البدء
                    'is_current' => 1,
                ],
            ],
        ]);

        $response->assertSessionHasErrors('rank_histories.0.end_date');
    }

    public function test_accepts_compatible_academic_appointment(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $docQual = QualificationLevel::whereIn('level_code', ['DOCTORATE', 'PHD'])->firstOrFail();
        $asstProfRank = AcademicRank::where('rank_code', 'ASST_PROF')->firstOrFail();

        // دكتور برتبة أستاذ مساعد وتواريخ متناسقة منطقية
        $response = $this->post(route('employees.store'), [
            'full_name_ar' => 'د. نجيب حسان اختبار',
            'gender' => 'male',
            'staff_type' => 'academic',
            'organizational_unit_id' => $unitId,
            'date_of_birth' => '1985-05-01',
            'first_appointment_date' => '2020-01-01',
            'appointment_qual_level_id' => $docQual->qualification_level_id,
            'rank_histories' => [
                [
                    'academic_rank_id' => $asstProfRank->academic_rank_id,
                    'start_date' => '2020-01-01',
                    'is_current' => 1,
                ],
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('employees', [
            'full_name_ar' => 'د. نجيب حسان اختبار',
        ]);
    }
}
