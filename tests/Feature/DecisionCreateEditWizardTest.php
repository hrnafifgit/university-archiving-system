<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\EmployeeDecision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class DecisionCreateEditWizardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_decision_create_uses_official_single_page_view_and_index_links_to_edit_view(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSystemOwner();

        $decType = DecisionType::firstOrFail();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $createResp = $this->get(route('decisions.create'))->assertOk();
        $createResp->assertDontSee('id="decision-step-tabs"', false);
        $createResp->assertDontSee('data-decision-step-pane=', false);
        $createResp->assertDontSee('id="btn-decision-step-next"', false);
        $createResp->assertSee('id="decision-emp-picker"', false);
        $createResp->assertSee('id="new_dec_type_select"', false);
        $createResp->assertSee('id="dec_issue_date"', false);
        $createResp->assertSee('id="dec_file_input"', false);
        $createResp->assertSee('data-is-edit="0"', false);

        $decNumber = 'DEC-WIZ-'.Str::upper(Str::random(5));
        $this->post(route('decisions.store'), [
            'employee_ids' => [$emp->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $decNumber,
            'issue_date' => '2026-05-01',
            'effective_start_date' => '2026-05-01',
            'is_valid' => '1',
            'statement' => 'بيان رسمي تجريبي للقرار',
            'notes' => 'ملاحظات القرار الاختباري',
            'decision_file' => $this->fakePdf('decision.pdf'),
        ])->assertRedirect(route('decisions.index'));

        $decision = EmployeeDecision::where('decision_number', $decNumber)->firstOrFail();

        $indexResp = $this->get(route('decisions.index', ['search' => $decNumber]))->assertOk();
        $indexResp->assertSee('data-edit-url="'.route('decisions.edit', $decision->decision_id).'"', false);
        $indexResp->assertDontSee('id="editDecisionModal"', false);

        $showResp = $this->get(route('employees.show', $emp->employee_id))->assertOk();
        $showResp->assertSee(route('decisions.edit', ['id' => $decision->decision_id, 'redirect_to' => 'employee']), false);
    }

    public function test_decision_edit_opens_unified_single_page_prepopulated_and_saves_updates_preserving_roles_and_scope(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSystemOwner();

        $decType = DecisionType::firstOrFail();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $decision = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-ED-'.Str::upper(Str::random(5)),
            'annual_number' => (string) random_int(5000, 9999),
            'decision_year' => (int) date('Y'),
            'issue_date' => '2026-04-10',
            'effective_start_date' => '2026-04-10',
            'is_valid' => true,
            'statement' => 'البيان الأول قبل التعديل',
            'notes' => 'ملاحظة قبل التعديل',
            'created_at' => now(),
        ]);
        $decision->employees()->sync([$empA->employee_id => ['is_primary' => true]]);

        $editResp = $this->get(route('decisions.edit', $decision->decision_id))->assertOk();
        $editResp->assertDontSee('id="decision-step-tabs"', false);
        $editResp->assertDontSee('data-decision-step-pane=', false);
        $editResp->assertSee('data-is-edit="1"', false);
        $editResp->assertSee('action="'.route('decisions.update', $decision->decision_id).'"', false);
        $editResp->assertSee('name="_method" value="PUT"', false);
        $editResp->assertSee($decision->decision_number, false);
        $editResp->assertSee('البيان الأول قبل التعديل', false);
        $editResp->assertSee('ملاحظة قبل التعديل', false);
        $editResp->assertSee($empA->employee_id, false);

        // تعديل القرار عبر نفس مسار update الحالي
        $this->put(route('decisions.update', $decision->decision_id), [
            'employee_ids' => [$empA->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'issue_date' => '2026-04-15',
            'effective_start_date' => '2026-04-15',
            'is_valid' => '0',
            'statement' => 'البيان المحدث من الواجهة الموحدة',
            'notes' => 'ملاحظة محدثة',
            'redirect_to' => 'employee',
        ])->assertRedirect(route('employees.show', ['id' => $empA->employee_id, 'tab' => 'decisions']))
            ->assertSessionHasNoErrors();

        $fresh = $decision->fresh();
        $this->assertFalse($fresh->is_valid);
        $this->assertSame('البيان المحدث من الواجهة الموحدة', $fresh->statement);
        $this->assertSame('ملاحظة محدثة', $fresh->notes);

        // التحقق من بقاء حوكمة الصلاحيات والنطاق المكاني كما هي تماماً
        $facultyBUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id, null, 'all', [
            'decisions.view', 'decisions.update',
        ]);
        $this->actingAsAppUser($facultyBUser);
        $this->get(route('decisions.edit', $decision->decision_id))->assertForbidden();

        $viewerOnly = $this->createScopedUser('university', 'EMPLOYEE_SELF', null, null, 'all', [
            'decisions.view',
        ]);
        $this->actingAsAppUser($viewerOnly);
        $this->get(route('decisions.edit', $decision->decision_id))->assertRedirect(route('dashboard'));
        $this->getJson(route('decisions.edit', $decision->decision_id))->assertForbidden();
    }

    public function test_employee_edit_wizard_renders_delegated_step_tabs_without_inline_onclick_race(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSystemOwner();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'date_of_birth' => now()->subYears(30)->toDateString(),
        ], 'academic');

        $resp = $this->get(route('employees.edit', $emp->employee_id))->assertOk();
        $resp->assertSee('id="create-step-tabs"', false);
        $resp->assertSee('data-step-tab="employment"', false);
        $resp->assertSee('id="btn-step-next"', false);
        $resp->assertSee('id="btn-step-prev"', false);
        $resp->assertDontSee('onclick="switchCreateTab(', false);
        $resp->assertDontSee('onclick="nextCreateTab()"', false);
        $resp->assertDontSee('onclick="prevCreateTab()"', false);
    }
}
