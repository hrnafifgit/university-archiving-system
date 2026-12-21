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

    public function test_effective_start_date_cannot_be_before_issue_date_on_store_or_update(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSystemOwner();

        $decType = DecisionType::firstOrFail();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $this->post(route('decisions.store'), [
            'employee_ids' => [$emp->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-DATE-'.Str::upper(Str::random(5)),
            'issue_date' => '2025-06-01',
            'effective_start_date' => '2022-06-01',
            'is_valid' => '1',
            'decision_file' => $this->fakePdf('decision.pdf'),
        ])->assertSessionHasErrors('effective_start_date');

        $decision = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-DATE-'.Str::upper(Str::random(5)),
            'annual_number' => (string) random_int(5000, 9999),
            'decision_year' => 2025,
            'issue_date' => '2025-06-01',
            'effective_start_date' => '2025-06-01',
            'is_valid' => true,
            'created_at' => now(),
        ]);
        $decision->employees()->sync([$emp->employee_id => ['is_primary' => true]]);

        $this->put(route('decisions.update', $decision->decision_id), [
            'employee_ids' => [$emp->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'issue_date' => '2025-06-01',
            'effective_start_date' => '2022-06-01',
            'is_valid' => '1',
        ])->assertSessionHasErrors('effective_start_date');
    }

    public function test_effective_status_distinguishes_active_expired_revoked_and_today_boundary(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSystemOwner();

        $decType = DecisionType::firstOrFail();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $prefix = 'DEC-STS-'.Str::upper(Str::random(4));

        $makeDec = function (string $suffix, ?string $endDate, bool $isValid) use ($decType, $emp, $prefix): EmployeeDecision {
            $d = EmployeeDecision::create([
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => "{$prefix}-{$suffix}",
                'annual_number' => (string) random_int(5000, 9999),
                'decision_year' => (int) date('Y'),
                'issue_date' => today()->subDays(10)->toDateString(),
                'effective_start_date' => today()->subDays(10)->toDateString(),
                'effective_end_date' => $endDate,
                'is_valid' => $isValid,
                'created_at' => now(),
            ]);
            $d->employees()->sync([$emp->employee_id => ['is_primary' => true]]);

            return $d;
        };

        $openActive = $makeDec('OPEN', null, true);
        $todayActive = $makeDec('TODAY', today()->toDateString(), true);
        $expired = $makeDec('EXP', today()->subDay()->toDateString(), true);
        $revoked = $makeDec('REV', today()->addMonth()->toDateString(), false);

        $this->assertSame(EmployeeDecision::STATUS_ACTIVE, $openActive->effective_status);
        $this->assertSame('سارٍ', $openActive->effective_status_label);
        $this->assertSame(EmployeeDecision::STATUS_ACTIVE, $todayActive->effective_status);
        $this->assertSame(EmployeeDecision::STATUS_EXPIRED, $expired->effective_status);
        $this->assertSame('منتهي المدة', $expired->effective_status_label);
        $this->assertSame('warning', $expired->effective_status_tone);
        $this->assertSame(EmployeeDecision::STATUS_REVOKED, $revoked->effective_status);
        $this->assertSame('غير سارٍ', $revoked->effective_status_label);

        $this->get(route('decisions.index', ['search' => $expired->decision_number]))
            ->assertOk()
            ->assertSee('منتهي المدة', false);

        $this->get(route('decisions.index', ['search' => $prefix, 'is_valid' => 'expired']))
            ->assertOk()
            ->assertSee($expired->decision_number, false)
            ->assertDontSee($openActive->decision_number, false)
            ->assertDontSee($todayActive->decision_number, false)
            ->assertDontSee($revoked->decision_number, false);

        $this->get(route('decisions.index', ['search' => $prefix, 'is_valid' => '1']))
            ->assertOk()
            ->assertSee($openActive->decision_number, false)
            ->assertSee($todayActive->decision_number, false)
            ->assertDontSee($expired->decision_number, false)
            ->assertDontSee($revoked->decision_number, false);

        $this->get(route('decisions.index', ['search' => $prefix, 'is_valid' => '0']))
            ->assertOk()
            ->assertSee($revoked->decision_number, false)
            ->assertDontSee($expired->decision_number, false)
            ->assertDontSee($openActive->decision_number, false);
    }

    public function test_decision_number_defaults_to_auto_supports_manual_and_enforces_db_uniqueness(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSystemOwner();

        $decType = DecisionType::firstOrFail();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $this->get(route('decisions.create'))
            ->assertOk()
            ->assertSee('id="decision_number_manual_toggle"', false)
            ->assertSee('data-auto-value=', false);

        // 1) تلقائي عند عدم إرسال رقم يدوي
        $this->post(route('decisions.store'), [
            'employee_ids' => [$emp->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'issue_date' => '2026-05-01',
            'effective_start_date' => '2026-05-01',
            'is_valid' => '1',
            'decision_file' => $this->fakePdf('auto.pdf'),
        ])->assertRedirect(route('decisions.index'))->assertSessionHasNoErrors();

        $autoDecision = EmployeeDecision::where('decision_number', 'like', '2026-%')
            ->orderByDesc('decision_number')
            ->firstOrFail();
        $this->assertNotEmpty($autoDecision->decision_number);

        // 2) يدوي فريد يُقبل كما هو
        $manualNumber = 'DEC-MAN-'.Str::upper(Str::random(6));
        $this->post(route('decisions.store'), [
            'employee_ids' => [$emp->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $manualNumber,
            'issue_date' => '2026-05-01',
            'effective_start_date' => '2026-05-01',
            'is_valid' => '1',
            'decision_file' => $this->fakePdf('manual.pdf'),
        ])->assertRedirect(route('decisions.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employee_decisions', ['decision_number' => $manualNumber]);

        // 3) رقم مكرر يُرفض في التحقق
        $this->post(route('decisions.store'), [
            'employee_ids' => [$emp->employee_id],
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $manualNumber,
            'issue_date' => '2026-05-01',
            'effective_start_date' => '2026-05-01',
            'is_valid' => '1',
            'decision_file' => $this->fakePdf('dup.pdf'),
        ])->assertSessionHasErrors('decision_number');

        // 4) قاعدة البيانات نفسها تمنع أي إدخال مكرر مباشرة
        $this->expectException(\Illuminate\Database\QueryException::class);
        \Illuminate\Support\Facades\DB::table('employee_decisions')->insert([
            'decision_id' => (string) Str::uuid(),
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $manualNumber,
            'issue_date' => '2026-05-01',
            'effective_start_date' => '2026-05-01',
            'is_valid' => true,
        ]);
    }

    public function test_decision_employee_browser_paginates_respects_scope_and_keeps_legacy_search_array(): void
    {
        $org = $this->createOrgHierarchy();
        $prefix = 'DECBRW'.Str::upper(Str::random(4));
        $empA = [];
        for ($i = 1; $i <= 18; $i++) {
            $empA[] = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
                'full_name_ar' => sprintf('%s أحمد %02d', $prefix, $i),
            ], 'academic');
        }
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => sprintf('%s خالد خارج النطاق', $prefix),
        ], 'academic');

        $facultyAUser = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'academic',
            ['decisions.view', 'decisions.create']
        );
        $this->actingAsAppUser($facultyAUser);

        // تمت إزالة قائمة التصفح الافتراضية والإبقاء على صندوق نتائج البحث عند الطلب فقط
        $this->get(route('decisions.create'))
            ->assertOk()
            ->assertSee('id="decision-emp-search-results"', false)
            ->assertDontSee('id="decision-emp-browser"', false)
            ->assertDontSee('id="decision-emp-scroll-container"', false)
            ->assertDontSee('id="decision-emp-browser-list"', false);

        // الصفحة الأولى: 15 عنصراً ضمن نطاق الكلية أ فقط (ولا يظهر كادر الكلية ب)
        $p1 = $this->getJson(route('employees.search', [
            'paginate' => 1,
            'page' => 1,
            'q' => $prefix,
        ]))->assertOk();
        $p1->assertJsonCount(15, 'items')
            ->assertJsonPath('hasMore', true)
            ->assertJsonPath('nextPage', 2)
            ->assertJsonPath('total', 18)
            ->assertJsonPath('browseCap', 100);
        $this->assertNotContains($empB->employee_id, collect($p1->json('items'))->pluck('employee_id')->all());

        // الصفحة الثانية: 3 عناصر متبقية
        $p2 = $this->getJson(route('employees.search', [
            'paginate' => 1,
            'page' => 2,
            'q' => $prefix,
        ]))->assertOk();
        $p2->assertJsonCount(3, 'items')
            ->assertJsonPath('hasMore', false)
            ->assertJsonPath('loadedCount', 18);

        // بدون paginate: يعيد مصفوفة مسطحة للحفاظ على توافق شاشة الأرشيف
        $legacy = $this->getJson(route('employees.search', ['q' => $prefix]))->assertOk();
        $this->assertIsArray($legacy->json());
        $this->assertArrayHasKey('employee_id', $legacy->json()[0]);
        $this->assertNotContains($empB->employee_id, collect($legacy->json())->pluck('employee_id')->all());

        // عند تمرير q فارغة مع paginate=1: يعيد قائمة الكادر ضمن نطاق المستخدم فقط
        $browse = $this->getJson(route('employees.search', ['paginate' => 1, 'page' => 1]))->assertOk();
        $browseIds = collect($browse->json('items'))->pluck('employee_id')->all();
        $this->assertNotEmpty($browseIds);
        $this->assertNotContains($empB->employee_id, $browseIds);
    }
}
