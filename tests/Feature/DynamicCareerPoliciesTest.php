<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\QualificationLevel;
use App\Models\SystemPolicy;
use App\Services\CareerProgressionService;
use App\Services\SystemPolicyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class DynamicCareerPoliciesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rank_compatibility_is_driven_strictly_by_db_min_max_and_policy_mode(): void
    {
        $service = app(CareerProgressionService::class);
        $bachelor = QualificationLevel::where('level_order', 6)->firstOrFail();
        $master = QualificationLevel::where('level_order', 8)->firstOrFail();
        $doctorate = QualificationLevel::where('level_order', 9)->firstOrFail();

        $rank = AcademicRank::create([
            'rank_name_ar' => 'رتبة ديناميكية '.Str::random(5),
            'rank_order' => 45,
            'min_qualification_level_id' => null,
            'max_qualification_level_id' => null,
            'is_active' => true,
        ]);

        // بدون قيود min/max في قاعدة البيانات لا يوجد أي منع ثابت يعتمد على أسماء الرتب
        $this->assertNull($service->validateRankQualificationCompatibility($rank, $bachelor));
        $this->assertNull($service->validateRankQualificationCompatibility($rank, $doctorate));

        // تفعيل min = بكالوريوس و max = ماجستير
        $rank->update([
            'min_qualification_level_id' => $bachelor->qualification_level_id,
            'max_qualification_level_id' => $master->qualification_level_id,
        ]);

        SystemPolicy::where('policy_key', 'rank_qual_compatibility_mode')->update(['policy_value' => 'block']);
        SystemPolicyService::clearCache();

        $this->assertNull($service->validateRankQualificationCompatibility($rank, $bachelor));
        $this->assertNull($service->validateRankQualificationCompatibility($rank, $master));
        $error = $service->validateRankQualificationCompatibility($rank, $doctorate);
        $this->assertNotNull($error);
        $this->assertStringContainsString($rank->rank_name_ar, $error);

        // عند تعطيل السياسة من قاعدة البيانات يسمح بالتعيين فوراً
        SystemPolicy::where('policy_key', 'rank_qual_compatibility_mode')->update(['policy_value' => 'off']);
        SystemPolicyService::clearCache();
        $this->assertNull($service->validateRankQualificationCompatibility($rank, $doctorate));
    }

    public function test_master_data_updates_rank_min_max_and_rejects_inverted_range(): void
    {
        $this->actingAsSuperAdmin();
        $bachelor = QualificationLevel::where('level_order', 6)->firstOrFail();
        $doctorate = QualificationLevel::where('level_order', 9)->firstOrFail();

        $rank = AcademicRank::create([
            'rank_name_ar' => 'رتبة تعديل '.Str::random(5),
            'rank_order' => 46,
            'is_active' => true,
        ]);

        // رفض نطاق معكوس (أعلى مؤهل أصغر من أدنى مؤهل)
        $this->putJson(route('master_data.ranks.update', $rank->academic_rank_id), [
            'rank_name_ar' => $rank->rank_name_ar,
            'rank_order' => 46,
            'min_qualification_level_id' => $doctorate->qualification_level_id,
            'max_qualification_level_id' => $bachelor->qualification_level_id,
        ])->assertStatus(422);

        // حفظ نطاق صحيح
        $this->putJson(route('master_data.ranks.update', $rank->academic_rank_id), [
            'rank_name_ar' => $rank->rank_name_ar,
            'rank_order' => 46,
            'min_qualification_level_id' => $bachelor->qualification_level_id,
            'max_qualification_level_id' => $doctorate->qualification_level_id,
        ])->assertOk()->assertJsonPath('ok', true);

        $rank->refresh();
        $this->assertSame((int) $bachelor->qualification_level_id, (int) $rank->min_qualification_level_id);
        $this->assertSame((int) $doctorate->qualification_level_id, (int) $rank->max_qualification_level_id);
    }

    public function test_master_data_policies_tab_updates_dynamic_rules_and_employee_create_embeds_them(): void
    {
        $this->actingAsSuperAdmin();
        $service = app(CareerProgressionService::class);

        $this->get(route('maintenance.system.index'))
            ->assertOk()
            ->assertSee('سياسات وضوابط الكادر')
            ->assertSee('توافق الرتبة العلمية مع المؤهل');

        $this->putJson(route('maintenance.system.policies.update'), [
            'policies' => [
                'rank_qual_compatibility_mode' => 'warn',
                'rank_progression_strict_mode' => 'off',
                'qual_prerequisite_mode' => 'warn',
                'min_age_academic' => 22,
                'min_age_administrative' => 19,
                'min_graduation_age' => 16,
            ],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('warn', SystemPolicyService::mode('rank_qual_compatibility_mode'));
        $this->assertSame('off', SystemPolicyService::mode('rank_progression_strict_mode'));
        $this->assertSame(22, $service->minLegalAgeForStaff('academic'));
        $this->assertSame(19, $service->minLegalAgeForStaff('administrative'));

        $bachelor = QualificationLevel::where('level_order', 6)->firstOrFail();
        $master = QualificationLevel::where('level_order', 8)->firstOrFail();
        $customRank = AcademicRank::create([
            'rank_name_ar' => 'رتبة واجهة '.Str::random(5),
            'rank_order' => 47,
            'min_qualification_level_id' => $bachelor->qualification_level_id,
            'max_qualification_level_id' => $master->qualification_level_id,
            'is_active' => true,
        ]);

        $this->get(route('employees.create'))
            ->assertOk()
            ->assertSee('data-policies=', false)
            ->assertSee('min_age_academic', false)
            ->assertSee('data-min-qual-order="'.$bachelor->level_order.'"', false)
            ->assertSee('data-max-qual-order="'.$master->level_order.'"', false)
            ->assertSee($customRank->rank_name_ar);
    }
}
