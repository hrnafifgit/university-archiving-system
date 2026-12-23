<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReturnedApprovalAndUnitTreeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_returned_for_revision_request_is_visible_to_requester_and_can_be_resubmitted(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار الإعادة '.$suffix,
        ], 'academic');

        // مقدم الطلب هو مشرف كلية (له صلاحية اعتماد، فكانت القائمة الافتراضية my_turn تخفي طلبه)
        $requester = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        $cr = WorkflowService::submitChangeRequest(
            $requester,
            $emp,
            'personal_data',
            ['phone_number' => '771112223'],
            'employees',
            $emp->employee_id,
            ['phone_number' => '770000000'],
            'تعديل رقم الهاتف',
            'modification'
        );

        // مدير النظام يعيد الطلب للمراجعة والتعديل مع ملاحظة واضحة
        $this->actingAsAppUser($superAdmin);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'revision_requested',
            'notes' => 'يرجى التأكد من رقم الهاتف الصحيح',
        ])->assertRedirect();

        $cr->refresh();
        $this->assertTrue($cr->isReturnedForRevision());
        $this->assertSame('يرجى التأكد من رقم الهاتف الصحيح', $cr->revision_reason);

        // 1. الطلب لا يُحسب في انتظار مراجعة مدير النظام بعد إعادته لمقدم الطلب
        $this->assertSame(0, $this->get(route('change_requests.index', ['queue' => 'my_turn']))->assertOk()->viewData('requests')->where('request_id', $cr->request_id)->count());

        // 2. مقدم الطلب يرى الطلب المُعاد وتظهر له شارة وملاحظة المراجع وزر التعديل وإعادة الإرسال
        $this->actingAsAppUser($requester);
        $defaultResp = $this->get(route('change_requests.index'))->assertOk();
        $defaultResp->assertSee('مُعاد للتعديل')
            ->assertSee('يرجى التأكد من رقم الهاتف الصحيح')
            ->assertSee('تعديل وإرسال');

        $returnedResp = $this->get(route('change_requests.index', ['queue' => 'returned']))->assertOk();
        $returnedResp->assertSee($emp->full_name_ar)
            ->assertSee('يرجى التأكد من رقم الهاتف الصحيح');

        // 3. تفاصيل الطلب تُرجع حالة الإعادة وسببها للنافذة
        $this->getJson(route('change_requests.details', $cr->request_id))
            ->assertOk()
            ->assertJsonPath('data.is_returned_for_revision', true)
            ->assertJsonPath('data.revision_reason', 'يرجى التأكد من رقم الهاتف الصحيح');

        // 4. شاشة ملف الكادر تعرض أيضاً حالة الإعادة وملاحظة المراجع وزر تعديل وإرسال
        $this->get(route('employees.show', $emp->employee_id))
            ->assertOk()
            ->assertSee('مُعاد للتعديل')
            ->assertSee('يرجى التأكد من رقم الهاتف الصحيح')
            ->assertSee('تعديل وإرسال');

        // 5. إعادة الإرسال تُزيل حالة الإعادة وتعيد الطلب إلى مسار الاعتماد
        $this->putJson(route('change_requests.resubmit', $cr->request_id), [
            'requested_values' => ['phone_number' => '779998887'],
            'notes' => 'تم تصحيح الرقم وإعادة الإرسال',
        ])->assertOk()->assertJsonPath('ok', true);

        $cr->refresh();
        $this->assertFalse($cr->isReturnedForRevision());
        $this->assertSame('pending', $cr->status);
    }

    public function test_employee_create_renders_single_dynamic_unit_tree_including_sub_units_under_department(): void
    {
        $org = $this->createOrgHierarchy();
        $unitType = UnitType::ensureByCode('unit');
        $subUnit = OrganizationalUnit::create([
            'parent_unit_id' => $org['deptA1']->organizational_unit_id,
            'unit_name_ar' => 'وحدة المختبرات الفرعية اختبار',
            'unit_type_id' => $unitType->unit_type_id,
            'is_active' => true,
        ]);

        $this->actingAsSuperAdmin();

        $this->get(route('employees.create'))
            ->assertOk()
            ->assertSee('data-unit-tree-dropdown', false)
            ->assertSee('id="create_unit_tree"', false)
            ->assertDontSee('id="create_faculty_select"', false)
            ->assertDontSee('id="create_dept_select"', false)
            ->assertSee($subUnit->unit_name_ar)
            ->assertSee($subUnit->organizational_unit_id, false);
    }

    public function test_account_password_update_returns_json_ok_and_enables_live_reset(): void
    {
        $org = $this->createOrgHierarchy();
        $user = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($user);

        $this->get(route('account.show'))
            ->assertOk()
            ->assertSee('data-live-reset="true"', false)
            ->assertSee('data-live-refresh-target="#account-security-workspace"', false);

        $this->postJson(route('account.password.update'), [
            'current_password' => 'secret123',
            'password' => 'StrongPass99',
            'password_confirmation' => 'StrongPass99',
        ])->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_decision_change_request_details_schema_and_resubmit_preserve_dropdown_and_members(): void
    {
        $org = $this->createOrgHierarchy();
        $emp1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. قرار أول اختبار',
        ], 'academic');
        $emp2 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. قرار ثاني اختبار',
        ], 'academic');

        $type1 = DecisionType::orderBy('decision_type_id')->firstOrFail();
        $type2 = DecisionType::where('decision_type_id', '!=', $type1->decision_type_id)->orderBy('decision_type_id')->firstOrFail();

        $requester = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        $cr = WorkflowService::submitChangeRequest(
            $requester,
            $emp1,
            'decision',
            [
                'decision_type_id' => $type1->decision_type_id,
                'decision_number' => '999-TEST',
                'issue_date' => '2024-01-10',
                'effective_start_date' => '2024-01-15',
                'effective_end_date' => '2025-01-15',
                'is_valid' => true,
                'statement' => 'منطوق أولي',
                '_employee_ids' => [$emp1->employee_id, $emp2->employee_id],
            ],
            'employee_decisions',
            null,
            null,
            'طلب قرار إداري',
            'modification'
        );

        $this->actingAsAppUser($superAdmin);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'revision_requested',
            'notes' => 'يرجى تحديث نوع القرار',
        ])->assertRedirect();

        $this->actingAsAppUser($requester);
        $detailsResp = $this->getJson(route('change_requests.details', $cr->request_id))
            ->assertOk()
            ->assertJsonPath('data.category', 'القرارات الإدارية');

        $schema = collect($detailsResp->json('data.fields_schema'))->keyBy('name');
        $this->assertSame('select', $schema->get('decision_type_id')['type'] ?? null);
        $this->assertNotEmpty($schema->get('decision_type_id')['options'] ?? []);
        $this->assertContains(
            (string) $type1->decision_type_id,
            array_column($schema->get('decision_type_id')['options'], 'value')
        );
        $this->assertSame('date', $schema->get('issue_date')['type'] ?? null);
        $this->assertSame('date', $schema->get('effective_start_date')['type'] ?? null);
        $this->assertSame('date', $schema->get('effective_end_date')['type'] ?? null);
        $this->assertSame('select', $schema->get('is_valid')['type'] ?? null);
        $this->assertSame('textarea', $schema->get('statement')['type'] ?? null);

        $this->putJson(route('change_requests.resubmit', $cr->request_id), [
            'proposed_changes_raw' => json_encode([
                'decision_type_id' => (string) $type2->decision_type_id,
                'decision_number' => '999-TEST',
                'issue_date' => '2024-01-10',
                'effective_start_date' => '2024-01-15',
                'effective_end_date' => '2025-01-15',
                'is_valid' => '0',
                'statement' => 'منطوق محدّث',
            ], JSON_THROW_ON_ERROR),
            'notes' => 'تم تغيير نوع القرار وحالة السريان',
        ])->assertOk()->assertJsonPath('ok', true);

        $cr->refresh();
        $this->assertSame((string) $type2->decision_type_id, (string) ($cr->requested_values['decision_type_id'] ?? ''));
        $this->assertSame('0', (string) ($cr->requested_values['is_valid'] ?? ''));
        $this->assertSame([$emp1->employee_id, $emp2->employee_id], $cr->requested_values['_employee_ids'] ?? []);
    }
}
