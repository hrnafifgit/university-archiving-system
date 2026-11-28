<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\QualificationLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase4DecisionsAndConflictTest extends TestCase
{
    use DatabaseTransactions;

    public function test_flexible_decision_types_annual_numbering_group_decisions_dispatch_and_dual_conflict(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $admin = $this->actingAsSuperAdmin();

        $emp1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. أول تضارب'], 'administrative');
        $emp2 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أ. عضو لجنة'], 'academic');

        // 1. إضافة نوع قرار مرن عبر QuickAdd
        $this->postJson(route('quick.add.decisiontype'), [
            'type_name_ar' => 'قرار لجنة خاصة '.Str::random(4),
        ])->assertStatus(200)->assertJsonPath('success', true);

        // 2. قرار جماعي مع الترقيم السنوي التلقائي والبيان (M:N)
        $decType = DecisionType::where('type_code', 'COMMITTEES')->firstOrFail();
        $this->post(route('decisions.store'), [
            'employee_ids' => [$emp1->employee_id, $emp2->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-GRP-'.Str::random(4),
            'decision_year' => 2026,
            'issue_date' => '2026-11-28',
            'effective_start_date' => '2026-11-28',
            'effective_end_date' => '2026-12-30',
            'is_valid' => '1',
            'statement' => 'تشكيل لجنة مراجعة السجلات',
        ])->assertRedirect(route('decisions.index'));

        $dec = EmployeeDecision::where('statement', 'تشكيل لجنة مراجعة السجلات')->firstOrFail();
        $this->assertNotEmpty($dec->annual_number);
        $this->assertSame(2026, (int) $dec->decision_year);
        $this->assertCount(2, $dec->employees);

        // التحقق من فلتر السنة والبحث بالبيان في سجل القرارات
        $this->get(route('decisions.index', ['decision_year' => 2026, 'search' => 'مراجعة السجلات']))
            ->assertStatus(200)
            ->assertSee('قرار جماعي (2 كوادر)');

        // 3. رصد تضارب المسار (إداري + دكتوراه) وربط المؤهل بقرار إيفاد خارجي
        $phdLevel = QualificationLevel::whereIn('level_code', ['DOCTORATE', 'PHD'])->firstOrFail();
        EmployeeQualification::create([
            'employee_id' => $emp1->employee_id,
            'qualification_level_id' => $phdLevel->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'degree_title' => 'دكتوراه نظم معلومات',
            'study_mode' => 'external',
            'dispatch_decision_id' => $dec->decision_id,
            'is_highest_qualification' => true,
            'verification_status' => 'verified',
        ]);

        $this->assertTrue($emp1->fresh()->hasDualRoleConflict());
        $this->get(route('employees.show', $emp1->employee_id))
            ->assertStatus(200)
            ->assertSee('تضارب مسار')
            ->assertSee('تنبيه تضارب مسار:');

        $this->get(route('employees.index', ['conflict' => 1]))
            ->assertStatus(200)
            ->assertSee('د. أول تضارب')
            ->assertSee('تضارب مسار');

        // 4. API v1 للقرارات الجماعية والترقيم السنوي
        $facUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $token = $this->postJson('/api/v1/auth/token', [
            'username' => $facUser->username,
            'password' => 'secret123',
            'abilities' => 'read,write',
        ])->assertStatus(201)->json('token');

        $this->withToken($token)
            ->postJson('/api/v1/decisions', [
                'employee_ids' => [$emp1->employee_id, $emp2->employee_id],
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => 'API-GRP-'.Str::random(4),
                'annual_number' => '77',
                'decision_year' => 2026,
                'issue_date' => '2026-11-28',
                'effective_start_date' => '2026-11-28',
                'effective_end_date' => '2026-12-31',
                'statement' => 'قرار لجنة عبر API',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.annual_number', '77')
            ->assertJsonPath('data.decision_year', 2026)
            ->assertJsonPath('data.statement', 'قرار لجنة عبر API')
            ->assertJsonCount(2, 'data.members');
    }
}
