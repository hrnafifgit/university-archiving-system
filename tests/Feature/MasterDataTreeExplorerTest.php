<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Models\University;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MasterDataTreeExplorerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rank_validation_errors_are_arabic_and_reopen_the_form_with_submitted_values(): void
    {
        $this->actingAsSuperAdmin();
        $this->app->setLocale('ar');

        $existingRank = AcademicRank::query()->firstOrFail();
        $rankName = 'رتبة اختبارية '.Str::upper(Str::random(5));

        $addResponse = $this->followingRedirects()
            ->from(route('master_data.index', ['tab' => 'ranks']))
            ->post(route('master_data.ranks.store'), [
                '_modal_validation_context' => 'rank.add',
                'rank_name_ar' => $rankName,
                'rank_order' => $existingRank->rank_order,
            ]);

        $addResponse->assertOk()
            ->assertSee('data-validation-open="true"', false)
            ->assertSee('data-validation-errors="true"', false)
            ->assertSee('value="'.$rankName.'"', false)
            ->assertSee('قيمة ترتيب الرتبة العلمية مستخدمة بالفعل. أدخل قيمة أخرى.')
            ->assertSee('form-add-rank-rank_order-error', false);

        $rankToUpdate = AcademicRank::query()
            ->where('academic_rank_id', '!=', $existingRank->academic_rank_id)
            ->firstOrFail();
        $updatedRankName = 'رتبة معدلة '.Str::upper(Str::random(5));

        $editResponse = $this->followingRedirects()
            ->from(route('master_data.index', ['tab' => 'ranks']))
            ->put(route('master_data.ranks.update', $rankToUpdate->academic_rank_id), [
                '_modal_validation_context' => 'rank.edit',
                '_modal_validation_record_id' => $rankToUpdate->academic_rank_id,
                'rank_name_ar' => $updatedRankName,
                'rank_order' => $existingRank->rank_order,
            ]);

        $editResponse->assertOk()
            ->assertSee('id="modal-edit-rank"', false)
            ->assertSee('data-validation-open="true"', false)
            ->assertSee('value="'.$updatedRankName.'"', false)
            ->assertSee('action="'.route('master_data.ranks.update', $rankToUpdate->academic_rank_id).'"', false);
    }

    public function test_master_data_renders_the_selected_tab_and_crud_routes_work(): void
    {
        $this->actingAsSuperAdmin();

        $tabs = [
            'org_units',
            'unit_types',
            'ranks',
            'grades',
            'statuses',
            'job_positions',
            'payroll_statuses',
            'doc_types',
            'job_titles',
            'decision_types',
            'specializations',
            'qualification_levels',
            'countries',
        ];

        foreach ($tabs as $tab) {
            $resp = $this->get(route('master_data.index', ['tab' => $tab]));
            $resp->assertStatus(200);
            $html = $resp->getContent();
            $this->assertStringContainsString('data-tab-panel="'.$tab.'"', $html);
            $this->assertStringContainsString('id="master-header-add-btn"', $html);
            $this->assertSame(1, substr_count($html, 'data-tab-panel='));

            if ($tab === 'org_units') {
                $this->assertStringContainsString('id="system-subnav-header"', $html);
                $this->assertStringContainsString('id="master-data-structure-actions"', $html);
                $this->assertStringContainsString('id="org-tree-search"', $html);
                $this->assertStringNotContainsString('toggleAllOrgNodes', $html);
                $this->assertStringContainsString('title="تعديل"', $html);
                $this->assertStringContainsString('title="حذف"', $html);
                $this->assertSame(1, substr_count($html, 'id="org-tree-search"'));
            }
            if ($tab === 'job_positions') {
                $this->assertStringContainsString('lazy-reference-root', $html);
                $this->assertStringContainsString('id="org-tree-search"', $html);
            }
            if ($tab === 'countries') {
                $this->assertStringContainsString('lazy-reference-root', $html);
                $this->assertStringContainsString('master-data/tree/nodes', $html);
                $this->assertStringContainsString('rd-edit-trigger-university', $html);
                $this->assertStringContainsString('rd-edit-trigger-qualification_level', $html);
                $this->assertStringContainsString('الجامعات والدول', $html);
                $this->assertStringContainsString('master-header-add-university-btn', $html);
            }
            $this->assertStringNotContainsString('تحميل 10 التالية', $html);
            if ($tab !== 'org_units') {
                $this->assertStringContainsString('reference-detail-panel', $html);
                $this->assertStringContainsString('rd-btn-edit', $html);
                $this->assertStringContainsString('rd-form-delete', $html);
                $this->assertStringContainsString('rd-chart-ring', $html);
                $this->assertStringNotContainsString('rd-statistics-wrap', $html);
            }
        }

        $hiddenMasterDataFields = [
            'org_units' => ['unit_code', 'unit_name_en'],
            'unit_types' => ['type_code', 'type_name_en'],
            'ranks' => ['rank_code', 'rank_name_en'],
            'grades' => ['grade_code', 'grade_name_en'],
            'statuses' => ['status_code', 'status_name_en'],
            'job_positions' => ['position_code', 'position_name_en'],
            'payroll_statuses' => ['status_code'],
            'doc_types' => ['type_code', 'type_name_en'],
            'job_titles' => ['title_name_en'],
            'decision_types' => ['type_code', 'type_name_en'],
            'specializations' => ['specialization_name_en'],
            'qualification_levels' => ['level_code', 'level_name_en'],
            'countries' => ['country_name_en', 'iso_code'],
        ];
        foreach ($hiddenMasterDataFields as $tab => $fields) {
            $html = $this->get(route('master_data.index', ['tab' => $tab]))->assertOk()->getContent();
            foreach ($fields as $field) {
                $this->assertStringNotContainsString('name="'.$field.'"', $html, "{$field} should be hidden on {$tab}");
            }
        }

        $suffix = Str::upper(Str::random(5));

        // 1. Organizational Units
        $this->post(route('master_data.units.store'), [
            'unit_name_ar' => 'كلية الاختبار '.$suffix,
            'unit_name_en' => 'Test Faculty '.$suffix,
            'unit_type' => 'faculty',
        ])->assertRedirect();
        $unit = OrganizationalUnit::where('unit_name_ar', 'كلية الاختبار '.$suffix)->firstOrFail();
        $generatedUnitCode = $unit->unit_code;
        $this->assertNotEmpty($generatedUnitCode);

        $this->put(route('master_data.units.update', $unit->organizational_unit_id), [
            'unit_name_ar' => 'كلية المعدلة '.$suffix,
            'unit_type' => 'college',
        ])->assertRedirect();
        $this->assertSame($generatedUnitCode, $unit->fresh()->unit_code);
        $this->assertSame('Test Faculty '.$suffix, $unit->fresh()->unit_name_en);

        $this->post(route('master_data.unit_types.store'), [
            'type_name_ar' => 'نوع وحدة اختباري '.$suffix,
            'type_name_en' => 'Test Unit Type '.$suffix,
        ])->assertRedirect();
        $unitType = UnitType::where('type_name_ar', 'نوع وحدة اختباري '.$suffix)->firstOrFail();
        $generatedUnitTypeCode = $unitType->type_code;
        $this->assertNotEmpty($generatedUnitTypeCode);
        $this->put(route('master_data.unit_types.update', $unitType->unit_type_id), [
            'type_name_ar' => 'نوع وحدة معدل '.$suffix,
        ])->assertRedirect();
        $this->assertSame($generatedUnitTypeCode, $unitType->fresh()->type_code);
        $this->assertSame('Test Unit Type '.$suffix, $unitType->fresh()->type_name_en);

        // 2. Job Positions (جديد وفق المخطط)
        $this->post(route('master_data.positions.store'), [
            'position_name_ar' => 'موقف اختباري '.$suffix,
        ])->assertRedirect();
        $pos = JobPosition::where('position_name_ar', 'موقف اختباري '.$suffix)->firstOrFail();
        $generatedPositionCode = $pos->position_code;

        $this->put(route('master_data.positions.update', $pos->job_position_id), [
            'position_name_ar' => 'موقف محدث '.$suffix,
        ])->assertRedirect();
        $this->assertSame($generatedPositionCode, $pos->fresh()->position_code);

        // 3. Payroll Statuses (جديد وفق المخطط)
        $this->post(route('master_data.payroll_statuses.store'), [
            'status_name_ar' => 'حالة صرف اختبارية '.$suffix,
            'scope' => 'all',
        ])->assertRedirect();
        $ps = PayrollStatus::where('status_name_ar', 'حالة صرف اختبارية '.$suffix)->firstOrFail();
        $this->assertNotEmpty($ps->status_code);

        // 4. Job Titles (بدون employee_category_id)
        $this->post(route('master_data.jobtitles.store'), [
            'title_name_ar' => 'مسمى اختباري '.$suffix,
            'title_name_en' => 'Test Title '.$suffix,
        ])->assertRedirect();
        $jt = JobTitle::where('title_name_ar', 'مسمى اختباري '.$suffix)->firstOrFail();

        $this->put(route('master_data.jobtitles.update', $jt->job_title_id), [
            'title_name_ar' => 'مسمى محدث '.$suffix,
        ])->assertRedirect();
        $this->assertSame('Test Title '.$suffix, $jt->fresh()->title_name_en);

        // 5. Ranks, Grades, Statuses, DocTypes, DecisionTypes, Universities, Specializations, QualLevels
        $this->post(route('master_data.ranks.store'), [
            'rank_name_ar' => 'رتبة اختبارية '.$suffix,
            'rank_order' => 10,
        ])->assertRedirect();
        $rank = AcademicRank::where('rank_name_ar', 'رتبة اختبارية '.$suffix)->firstOrFail();
        $generatedRankCode = $rank->rank_code;
        $this->assertNotEmpty($generatedRankCode);
        $this->put(route('master_data.ranks.update', $rank->academic_rank_id), [
            'rank_name_ar' => 'رتبة معدلة '.$suffix,
            'rank_order' => 10,
        ])->assertRedirect();
        $this->assertSame($generatedRankCode, $rank->fresh()->rank_code);

        $this->post(route('master_data.grades.store'), [
            'grade_name_ar' => 'درجة اختبارية '.$suffix,
        ])->assertRedirect();
        $grade = JobGrade::where('grade_name_ar', 'درجة اختبارية '.$suffix)->firstOrFail();
        $generatedGradeCode = $grade->grade_code;
        $this->assertNotEmpty($generatedGradeCode);
        $this->put(route('master_data.grades.update', $grade->job_grade_id), [
            'grade_name_ar' => 'درجة معدلة '.$suffix,
        ])->assertRedirect();
        $this->assertSame($generatedGradeCode, $grade->fresh()->grade_code);

        $this->post(route('master_data.statuses.store'), [
            'status_name_ar' => 'حالة اختبارية '.$suffix,
            'is_active_status' => 1,
        ])->assertRedirect();
        $status = EmploymentStatus::where('status_name_ar', 'حالة اختبارية '.$suffix)->firstOrFail();
        $generatedStatusCode = $status->status_code;
        $this->assertNotEmpty($generatedStatusCode);
        $this->put(route('master_data.statuses.update', $status->employment_status_id), [
            'status_name_ar' => 'حالة معدلة '.$suffix,
            'is_active_status' => 1,
        ])->assertRedirect();
        $this->assertSame($generatedStatusCode, $status->fresh()->status_code);

        $this->post(route('master_data.doctypes.store'), [
            'type_name_ar' => 'نوع وثيقة '.$suffix,
            'applies_to' => 'employee',
        ])->assertRedirect();
        $dt = DocumentType::where('type_name_ar', 'نوع وثيقة '.$suffix)->firstOrFail();
        $generatedDocumentTypeCode = $dt->type_code;
        $this->assertNotEmpty($generatedDocumentTypeCode);
        $this->put(route('master_data.doctypes.update', $dt->document_type_id), [
            'type_name_ar' => 'نوع وثيقة معدل '.$suffix,
            'applies_to' => 'employee',
        ])->assertRedirect();
        $this->assertSame($generatedDocumentTypeCode, $dt->fresh()->type_code);

        $this->post(route('master_data.decisiontypes.store'), [
            'type_name_ar' => 'نوع قرار '.$suffix,
        ])->assertRedirect();
        $decT = DecisionType::where('type_name_ar', 'نوع قرار '.$suffix)->firstOrFail();
        $generatedDecisionTypeCode = $decT->type_code;
        $this->assertNotEmpty($generatedDecisionTypeCode);
        $this->put(route('master_data.decisiontypes.update', $decT->decision_type_id), [
            'type_name_ar' => 'نوع قرار معدل '.$suffix,
        ])->assertRedirect();
        $this->assertSame($generatedDecisionTypeCode, $decT->fresh()->type_code);

        $this->post(route('master_data.universities.store'), [
            'university_name_ar' => 'جامعة اختبارية '.$suffix,
        ])->assertRedirect();
        $univ = University::where('university_name_ar', 'جامعة اختبارية '.$suffix)->firstOrFail();

        $this->post(route('master_data.specializations.store'), [
            'specialization_name_ar' => 'تخصص اختباري '.$suffix,
            'specialization_name_en' => 'Test Specialization '.$suffix,
            'specialization_type' => 'general',
        ])->assertRedirect();
        $spec = Specialization::where('specialization_name_ar', 'تخصص اختباري '.$suffix)->firstOrFail();
        $this->put(route('master_data.specializations.update', $spec->specialization_id), [
            'specialization_name_ar' => 'تخصص معدل '.$suffix,
            'specialization_type' => 'general',
        ])->assertRedirect();
        $this->assertSame('Test Specialization '.$suffix, $spec->fresh()->specialization_name_en);

        $this->post(route('master_data.quallevels.store'), [
            'level_name_ar' => 'مستوى اختباري '.$suffix,
            'level_order' => 48,
        ])->assertRedirect();
        $ql = QualificationLevel::where('level_name_ar', 'مستوى اختباري '.$suffix)->firstOrFail();
        $generatedLevelCode = $ql->level_code;
        $this->assertNotEmpty($generatedLevelCode);
        $this->put(route('master_data.quallevels.update', $ql->qualification_level_id), [
            'level_name_ar' => 'مستوى معدل '.$suffix,
            'level_order' => 48,
        ])->assertRedirect();
        $this->assertSame($generatedLevelCode, $ql->fresh()->level_code);

        $this->post(route('master_data.countries.store'), [
            'country_name_ar' => 'دولة اختبارية '.$suffix,
            'country_name_en' => 'Test Country '.$suffix,
            'iso_code' => substr($suffix, 0, 2),
        ])->assertRedirect();
        $country = Country::where('country_name_ar', 'دولة اختبارية '.$suffix)->firstOrFail();
        $this->put(route('master_data.countries.update', $country->country_id), [
            'country_name_ar' => 'دولة معدلة '.$suffix,
        ])->assertRedirect();
        $this->assertSame('Test Country '.$suffix, $country->fresh()->country_name_en);
        $this->assertSame(substr($suffix, 0, 2), $country->fresh()->iso_code);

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

    public function test_org_tree_preserves_descendant_search_and_branch_member_totals(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'approval_status' => 'approved',
            'gender' => 'male',
        ]);
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'approval_status' => 'approved',
            'gender' => 'female',
        ]);
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'approval_status' => 'approved',
            'gender' => null,
        ]);

        $html = $this->get(route('master_data.index'))
            ->assertStatus(200)
            ->getContent();

        $this->assertStringContainsString($org['deptA1']->unit_name_ar, $html);
        preg_match_all('/data-unit="([^"]+)"/', $html, $matches);

        $facultyPayload = null;
        foreach ($matches[1] as $encodedPayload) {
            $payload = json_decode(html_entity_decode($encodedPayload, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if (($payload['id'] ?? null) === $org['facultyA']->organizational_unit_id) {
                $facultyPayload = $payload;
                break;
            }
        }

        $this->assertNotNull($facultyPayload);
        $this->assertSame(3, $facultyPayload['members_count']);
        $this->assertSame(0, $facultyPayload['direct_members_count']);
        $this->assertSame(3, $facultyPayload['academic_count']);
        $this->assertSame(3, $facultyPayload['units_count']);
        $this->assertSame(3, $facultyPayload['active_units_count']);
        $this->assertStringContainsString('id="od-members"', $html);

        $departmentPayload = null;
        foreach ($matches[1] as $encodedPayload) {
            $payload = json_decode(html_entity_decode($encodedPayload, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if (($payload['id'] ?? null) === $org['deptA1']->organizational_unit_id) {
                $departmentPayload = $payload;
                break;
            }
        }

        $this->assertNotNull($departmentPayload);
        $this->assertSame(3, $departmentPayload['direct_members_count']);
        $this->assertSame(1, $departmentPayload['direct_gender_male_count']);
        $this->assertSame(1, $departmentPayload['direct_gender_female_count']);
        $this->assertSame(1, $departmentPayload['direct_gender_unspecified_count']);
    }

    public function test_master_data_sidebar_counts_active_staff_and_scopes_reference_statistics(): void
    {
        $org = $this->createOrgHierarchy();
        $this->ensureLookupFixtures();
        $suffix = Str::upper(Str::random(5));
        $rank = AcademicRank::create([
            'rank_code' => 'STAT_RANK_'.$suffix,
            'rank_name_ar' => 'رتبة إحصائية '.$suffix,
            'rank_order' => (int) AcademicRank::max('rank_order') + 1,
        ]);
        $position = JobPosition::create([
            'position_code' => 'STAT_POS_'.$suffix,
            'position_name_ar' => 'موقف إحصائي '.$suffix,
        ]);
        $grade = JobGrade::create([
            'grade_code' => 'STAT_GRADE_'.$suffix,
            'grade_name_ar' => 'درجة إحصائية '.$suffix,
        ]);
        $documentType = DocumentType::create([
            'type_code' => 'STAT_DOC_'.$suffix,
            'type_name_ar' => 'نوع وثيقة إحصائي '.$suffix,
            'applies_to' => 'employee',
            'is_active' => true,
        ]);
        $decisionType = DecisionType::create([
            'type_code' => 'STAT_DEC_'.$suffix,
            'type_name_ar' => 'نوع قرار إحصائي '.$suffix,
            'is_active' => true,
        ]);
        $activeEmployee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'approval_status' => 'approved',
        ]);
        $inactiveEmployee = $this->createEmployeeInUnit($org['deptA2']->organizational_unit_id, [
            'approval_status' => 'approved',
            'is_active_record' => false,
        ]);
        EmploymentRecord::where('employee_id', $inactiveEmployee->employee_id)->update([
            'employment_status_id' => EmploymentStatus::where('status_code', 'RETIRED')->value('employment_status_id'),
        ]);
        $outsideEmployee = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'approval_status' => 'approved',
        ], 'administrative');
        $employeeIds = [
            $activeEmployee->employee_id,
            $inactiveEmployee->employee_id,
            $outsideEmployee->employee_id,
        ];
        DB::table('academic_rank_histories')
            ->whereIn('employee_id', [$activeEmployee->employee_id, $inactiveEmployee->employee_id])
            ->update(['academic_rank_id' => $rank->academic_rank_id]);
        EmploymentRecord::whereIn('employee_id', $employeeIds)->update([
            'job_position_id' => $position->job_position_id,
        ]);
        DB::table('administrative_grade_histories')
            ->where('employee_id', $outsideEmployee->employee_id)
            ->update(['job_grade_id' => $grade->job_grade_id]);
        DB::table('payroll_records')->where('employee_id', $outsideEmployee->employee_id)->update([
            'job_grade_id' => $grade->job_grade_id,
        ]);

        foreach ([$activeEmployee, $inactiveEmployee, $outsideEmployee] as $employee) {
            Document::create([
                'employee_id' => $employee->employee_id,
                'document_type_id' => $documentType->document_type_id,
                'document_title' => 'وثيقة إحصائية '.Str::upper(Str::random(5)),
            ]);
        }
        $decision = EmployeeDecision::create([
            'decision_type_id' => $decisionType->decision_type_id,
            'decision_number' => 'STAT-DEC-'.$suffix,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
        ]);
        $decision->employees()->sync([
            $activeEmployee->employee_id => ['is_primary' => true],
            $inactiveEmployee->employee_id => ['is_primary' => false],
            $outsideEmployee->employee_id => ['is_primary' => false],
        ]);

        $this->actingAsSuperAdmin();

        $html = $this->get(route('master_data.index'))
            ->assertOk()
            ->getContent();
        preg_match_all('/data-unit="([^"]+)"/', $html, $matches);

        $payloads = collect($matches[1])->map(fn (string $encodedPayload): array => json_decode(
            html_entity_decode($encodedPayload, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            true
        ));
        $facultyPayload = $payloads->firstWhere('id', $org['facultyA']->organizational_unit_id);
        $departmentPayload = $payloads->firstWhere('id', $org['deptA1']->organizational_unit_id);

        $this->assertSame(1, $facultyPayload['members_count']);
        $this->assertSame(2, $facultyPayload['docs_count']);
        $this->assertSame(1, $departmentPayload['direct_members_count']);
        $this->assertSame(1, $departmentPayload['direct_academic_count']);

        $academicUser = $this->createScopedUser(
            'university',
            'ACADEMIC_AFFAIRS_MANAGER',
            dataDomain: 'academic',
            directPermissionCodes: ['master_data.view']
        );
        $academicUser->update(['allowed_staff_types' => ['academic']]);
        $this->actingAsAppUser($academicUser->fresh(['roles.permissions', 'directPermissions']));

        $rankNode = collect($this->getJson(route('master_data.tree.nodes', [
            'tab' => 'ranks',
            'level' => 'root',
        ]))->assertOk()->json('items'))->firstWhere('id', (string) $rank->academic_rank_id);
        $rankStatistics = collect($rankNode['statistics'])->keyBy('label');

        $this->assertSame(1, $rankNode['members_count']);
        $this->assertSame(1, $rankStatistics['شاغلو الرتبة حاليًا']['value']);
        $this->assertSame(2, $rankStatistics['سجلات التدرج التاريخية']['value']);
        $this->assertSame($rankNode['members_count'], $rankNode['chart']['value']);
        $this->assertGreaterThanOrEqual($rankNode['chart']['value'], $rankNode['chart']['total']);

        $positionNode = collect($this->getJson(route('master_data.tree.nodes', [
            'tab' => 'job_positions',
            'level' => 'root',
        ]))->assertOk()->json('items'))->firstWhere('id', (string) $position->job_position_id);
        $positionStatistics = collect($positionNode['statistics'])->keyBy('label');
        $this->assertSame(2, $positionStatistics['السجلات الوظيفية']['value']);
        $this->assertSame(1, $positionStatistics['الموظفون النشطون في موقف حالي']['value']);

        $decisionNode = collect($this->getJson(route('master_data.tree.nodes', [
            'tab' => 'decision_types',
            'level' => 'root',
        ]))->assertOk()->json('items'))->firstWhere('id', (string) $decisionType->decision_type_id);
        $decisionStatistics = collect($decisionNode['statistics'])->keyBy('label');
        $this->assertSame(1, $decisionNode['members_count']);
        $this->assertSame(1, $decisionStatistics['القرارات المرتبطة بكادر مرئي']['value']);
        $this->assertSame(2, $decisionStatistics['الموظفون المرتبطون']['value']);

        $documentTypeNode = collect($this->getJson(route('master_data.tree.nodes', [
            'tab' => 'doc_types',
            'level' => 'root',
        ]))->assertOk()->json('items'))->firstWhere('id', (string) $documentType->document_type_id);
        $documentStatistics = collect($documentTypeNode['statistics'])->keyBy('label');

        $this->assertSame(2, $documentTypeNode['members_count']);
        $this->assertSame(2, $documentStatistics['الوثائق المسجلة']['value']);
        $this->assertSame(2, $documentStatistics['الموظفون أصحاب الوثائق']['value']);

        $administrativeUser = $this->createScopedUser(
            'university',
            'HR_MANAGER',
            dataDomain: 'administrative',
            directPermissionCodes: ['master_data.view']
        );
        $administrativeUser->update(['allowed_staff_types' => ['administrative']]);
        $this->actingAsAppUser($administrativeUser->fresh(['roles.permissions', 'directPermissions']));

        $gradeNode = collect($this->getJson(route('master_data.tree.nodes', [
            'tab' => 'grades',
            'level' => 'root',
        ]))->assertOk()->json('items'))->firstWhere('id', (string) $grade->job_grade_id);
        $gradeStatistics = collect($gradeNode['statistics'])->keyBy('label');
        $this->assertSame(1, $gradeStatistics['سجلات الرواتب بالدرجة']['value']);
        $this->assertSame(1, $gradeStatistics['الموظفون في سجلات الرواتب']['value']);
    }

    public function test_org_units_sidebar_count_uses_total_units_on_every_tab(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['approval_status' => 'approved'], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['approval_status' => 'approved'], 'administrative');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['approval_status' => 'approved'], 'hourly');

        $user = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER', directPermissionCodes: ['master_data.view']);
        $user->update(['allowed_staff_types' => ['academic']]);
        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));

        $html = $this->get(route('master_data.index'))
            ->assertOk()
            ->getContent();

        preg_match('/data-tab-btn="org_units".*?class="md-sidebar-count[^"]*">\s*(\d+)/s', $html, $matches);
        $expectedCount = OrganizationalUnit::query()->count();

        $this->assertSame($expectedCount, (int) ($matches[1] ?? -1));

        $otherTabHtml = $this->get(route('master_data.index', ['tab' => 'ranks']))
            ->assertOk()
            ->getContent();
        preg_match('/data-tab-btn="org_units".*?class="md-sidebar-count[^"]*">\s*(\d+)/s', $otherTabHtml, $otherTabMatches);

        $this->assertSame($expectedCount, (int) ($otherTabMatches[1] ?? -1));
    }

    public function test_org_tree_icons_represent_branch_and_small_unit_types(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $smallUnit = OrganizationalUnit::create([
            'parent_unit_id' => $org['deptA1']->organizational_unit_id,
            'unit_code' => 'ICON_UNIT_'.Str::upper(Str::random(5)),
            'unit_name_ar' => 'وحدة أيقونة اختبارية',
            'unit_type' => 'unit',
            'is_active' => true,
        ]);
        OrganizationalUnit::create([
            'parent_unit_id' => $smallUnit->organizational_unit_id,
            'unit_code' => 'ICON_OFFICE_'.Str::upper(Str::random(5)),
            'unit_name_ar' => 'مكتب أيقونة اختباري',
            'unit_type' => 'office',
            'is_active' => true,
        ]);

        $html = $this->get(route('master_data.index', ['tab' => 'org_units']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('org-folder-icon fa-solid fa-building-columns', $html);
        $this->assertStringContainsString('dept-folder-icon fa-solid fa-sitemap', $html);
        $this->assertStringContainsString('dept-folder-icon fa-solid fa-building', $html);
    }

    public function test_lazy_master_data_roots_return_complete_main_entries(): void
    {
        $this->actingAsSuperAdmin();

        $response = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'root',
            'offset' => 0,
            'limit' => 10,
        ]));

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('offset', 0);

        $this->assertSame((int) $response->json('total'), count($response->json('items')));
        $this->assertFalse($response->json('has_more'));
    }

    public function test_all_lazy_master_data_roots_return_usable_batches(): void
    {
        $this->actingAsSuperAdmin();

        foreach ([
            'unit_types',
            'ranks',
            'grades',
            'statuses',
            'job_positions',
            'payroll_statuses',
            'doc_types',
            'job_titles',
            'decision_types',
            'specializations',
            'qualification_levels',
            'countries',
        ] as $tab) {
            $response = $this->getJson(route('master_data.tree.nodes', [
                'tab' => $tab,
                'level' => 'root',
                'offset' => 0,
                'limit' => 10,
            ]));

            $response->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('offset', 0);
            $this->assertSame((int) $response->json('total'), count($response->json('items')), $tab);
            $this->assertFalse($response->json('has_more'), $tab);
            foreach ($response->json('items') as $item) {
                $this->assertIsArray($item['statistics'] ?? null, "{$tab} statistics");
                foreach ($item['statistics'] as $stat) {
                    $this->assertArrayHasKey('label', $stat, "{$tab} statistic label");
                    $this->assertArrayHasKey('value', $stat, "{$tab} statistic value");
                }
            }
        }

        $suffix = Str::upper(Str::random(5));
        foreach (range(1, 12) as $index) {
            Specialization::create([
                'specialization_name_ar' => "جذر رئيسي {$suffix} {$index}",
                'specialization_type' => 'general',
                'is_active' => true,
            ]);
        }
        $specializations = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'specializations',
            'limit' => 10,
        ]))->assertOk();
        $this->assertGreaterThan(10, $specializations->json('total'));
        $this->assertCount($specializations->json('total'), $specializations->json('items'));
        $this->assertFalse($specializations->json('has_more'));
    }

    public function test_document_type_tree_shows_matching_units_with_ancestors_and_subtree_counts(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));
        $documentType = DocumentType::create([
            'type_code' => 'TREE_'.$suffix,
            'type_name_ar' => 'نوع شجرة '.$suffix,
            'applies_to' => 'employee',
            'is_active' => true,
        ]);
        $employeeA1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $employeeB1 = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id);

        foreach ([$employeeA1, $employeeA1, $employeeB1] as $employee) {
            Document::create([
                'employee_id' => $employee->employee_id,
                'document_type_id' => $documentType->document_type_id,
                'document_title' => 'وثيقة '.$suffix,
            ]);
        }

        $documentTypeRoot = collect($this->getJson(route('master_data.tree.nodes', [
            'tab' => 'doc_types',
            'level' => 'root',
        ]))->assertOk()->json('items'))->firstWhere('id', $documentType->document_type_id);

        $this->assertSame(2, $documentTypeRoot['children_count']);
        $this->assertSame(3, $documentTypeRoot['members_count']);

        $faculties = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'doc_types',
            'level' => 'reference_units',
            'parent_id' => $documentType->document_type_id,
        ]))->assertOk()->json('items');
        $facultyA = collect($faculties)->firstWhere('id', $org['facultyA']->organizational_unit_id);
        $facultyB = collect($faculties)->firstWhere('id', $org['facultyB']->organizational_unit_id);
        $this->assertSame(2, $facultyA['members_count']);
        $this->assertSame(1, $facultyA['children_count']);
        $this->assertSame(1, $facultyB['members_count']);
        $this->assertSame(1, $facultyB['children_count']);

        $departments = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'doc_types',
            'level' => 'reference_unit_children',
            'parent_id' => $org['facultyA']->organizational_unit_id,
            'reference_id' => $documentType->document_type_id,
        ]))->assertOk()->json('items');

        $this->assertSame([$org['deptA1']->organizational_unit_id], collect($departments)->pluck('id')->all());
        $this->assertSame(2, $departments[0]['members_count']);
        $this->assertSame(2, $departments[0]['statistics'][0]['value']);
    }

    public function test_document_type_tree_respects_employee_scope_and_confidentiality(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));
        $documentType = DocumentType::create([
            'type_code' => 'SCOPE_'.$suffix,
            'type_name_ar' => 'نوع محدود '.$suffix,
            'applies_to' => 'employee',
            'is_active' => true,
        ]);
        $employeeA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $employeeB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'administrative');

        Document::create([
            'employee_id' => $employeeA->employee_id,
            'document_type_id' => $documentType->document_type_id,
            'document_title' => 'وثيقة عامة '.$suffix,
            'is_confidential' => false,
        ]);
        Document::create([
            'employee_id' => $employeeA->employee_id,
            'document_type_id' => $documentType->document_type_id,
            'document_title' => 'وثيقة سرية '.$suffix,
            'is_confidential' => true,
        ]);
        Document::create([
            'employee_id' => $employeeB->employee_id,
            'document_type_id' => $documentType->document_type_id,
            'document_title' => 'وثيقة كلية أخرى '.$suffix,
            'is_confidential' => false,
        ]);

        $universityUser = $this->createScopedUser(
            'university',
            'ACADEMIC_AFFAIRS_MANAGER',
            directPermissionCodes: ['master_data.view']
        );
        $universityUser->update(['allowed_staff_types' => ['academic']]);
        $this->actingAsAppUser($universityUser->fresh(['roles.permissions', 'directPermissions']));

        $documentTypeRoot = collect($this->getJson(route('master_data.tree.nodes', [
            'tab' => 'doc_types',
            'level' => 'root',
        ]))->assertOk()->json('items'))->firstWhere('id', $documentType->document_type_id);
        $faculties = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'doc_types',
            'level' => 'reference_units',
            'parent_id' => $documentType->document_type_id,
        ]))->assertOk()->json('items');

        $this->assertSame(1, $documentTypeRoot['members_count']);
        $this->assertSame([$org['facultyA']->organizational_unit_id], collect($faculties)->pluck('id')->all());
        $this->assertSame(1, $faculties[0]['members_count']);
    }

    public function test_reference_category_trees_follow_org_hierarchy_without_showing_university_root(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $suffix = Str::upper(Str::random(5));
        $employee = $this->createEmployeeInUnit(
            $org['deptA1']->organizational_unit_id,
            ['approval_status' => 'approved'],
        );
        $smallUnit = OrganizationalUnit::create([
            'parent_unit_id' => $org['deptA1']->organizational_unit_id,
            'unit_code' => 'ICON_UNIT_'.Str::upper(Str::random(5)),
            'unit_name_ar' => 'وحدة صغيرة '.$suffix,
            'unit_type' => 'unit',
            'is_active' => true,
        ]);
        $smallOffice = OrganizationalUnit::create([
            'parent_unit_id' => $smallUnit->organizational_unit_id,
            'unit_code' => 'ICON_OFFICE_'.Str::upper(Str::random(5)),
            'unit_name_ar' => 'مكتب صغير '.$suffix,
            'unit_type' => 'office',
            'is_active' => true,
        ]);
        $this->createEmployeeInUnit(
            $smallOffice->organizational_unit_id,
            ['approval_status' => 'approved'],
        );
        $documentType = DocumentType::create([
            'type_code' => 'REF_TREE_'.$suffix,
            'type_name_ar' => 'نوع مستند '.$suffix,
            'applies_to' => 'employee',
            'is_active' => true,
        ]);
        Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => $documentType->document_type_id,
            'document_title' => 'وثيقة '.$suffix,
        ]);
        $decisionType = DecisionType::create([
            'type_code' => 'REF_TREE_'.$suffix,
            'type_name_ar' => 'قرار '.$suffix,
            'is_active' => true,
        ]);
        $decision = EmployeeDecision::create([
            'decision_type_id' => $decisionType->decision_type_id,
            'decision_number' => 'REF-TREE-'.$suffix,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
            'created_at' => now(),
        ]);
        $decision->employees()->attach($employee->employee_id, ['is_primary' => true]);
        $references = [
            'unit_types' => UnitType::query()->where('type_code', 'faculty')->value('unit_type_id'),
            'ranks' => $lookups['rank']->academic_rank_id,
            'grades' => $lookups['jobGrade']->job_grade_id,
            'statuses' => $lookups['status']->employment_status_id,
            'job_positions' => $lookups['jobPosition']->job_position_id,
            'payroll_statuses' => $lookups['payrollStatus']->payroll_status_id,
            'doc_types' => $documentType->document_type_id,
            'job_titles' => $lookups['jobTitle']->job_title_id,
            'decision_types' => $decisionType->decision_type_id,
            'specializations' => $employee->exact_specialization_id,
            'qualification_levels' => $employee->appointment_qual_level_id,
        ];
        $referenceIcons = [
            'unit_types' => 'fa-tags',
            'ranks' => 'fa-award',
            'grades' => 'fa-briefcase',
            'statuses' => 'fa-user-check',
            'job_positions' => 'fa-user-tie',
            'payroll_statuses' => 'fa-money-bill-wave',
            'doc_types' => 'fa-file-lines',
            'job_titles' => 'fa-id-badge',
            'decision_types' => 'fa-gavel',
            'specializations' => 'fa-flask',
            'qualification_levels' => 'fa-graduation-cap',
        ];

        foreach ($references as $tab => $referenceId) {
            $roots = $this->getJson(route('master_data.tree.nodes', [
                'tab' => $tab,
                'level' => 'root',
            ]))->assertOk()->json('items');
            $referenceNode = collect($roots)->firstWhere('id', (string) $referenceId);
            $this->assertNotNull($referenceNode, "{$tab} reference should be present");
            $this->assertSame($referenceIcons[$tab], $referenceNode['icon'], "{$tab} should use its tab icon");
            $this->assertGreaterThan(0, $referenceNode['children_count'], "{$tab} should show organizational branches");

            $faculties = $this->getJson(route('master_data.tree.nodes', [
                'tab' => $tab,
                'level' => 'reference_units',
                'parent_id' => $referenceId,
                'limit' => 100,
            ]))->assertOk()->json('items');
            $facultyIds = collect($faculties)->pluck('id')->all();
            $this->assertContains($org['facultyA']->organizational_unit_id, $facultyIds, "{$tab} should start at its faculty");
            $this->assertNotContains($org['root']->organizational_unit_id, $facultyIds, "{$tab} must not expose the university root");
            $facultyNode = collect($faculties)->firstWhere('id', $org['facultyA']->organizational_unit_id);
            $this->assertSame('fa-building-columns', $facultyNode['icon'], "{$tab} faculty icon");

            if ($tab !== 'unit_types') {
                $departments = $this->getJson(route('master_data.tree.nodes', [
                    'tab' => $tab,
                    'level' => 'reference_unit_children',
                    'parent_id' => $org['facultyA']->organizational_unit_id,
                    'reference_id' => $referenceId,
                ]))->assertOk()->json('items');
                $this->assertContains($org['deptA1']->organizational_unit_id, collect($departments)->pluck('id')->all(), "{$tab} should continue down the hierarchy");
                $departmentNode = collect($departments)->firstWhere('id', $org['deptA1']->organizational_unit_id);
                $this->assertSame('fa-sitemap', $departmentNode['icon'], "{$tab} department icon");
            }
        }

        $rankId = $references['ranks'];
        $smallUnits = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'ranks',
            'level' => 'reference_unit_children',
            'parent_id' => $org['deptA1']->organizational_unit_id,
            'reference_id' => $rankId,
        ]))->assertOk()->json('items');
        $smallUnitNode = collect($smallUnits)->firstWhere('id', $smallUnit->organizational_unit_id);
        $this->assertSame('fa-building', $smallUnitNode['icon']);
        $this->assertSame(1, $smallUnitNode['children_count']);

        $smallOffices = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'ranks',
            'level' => 'reference_unit_children',
            'parent_id' => $smallUnit->organizational_unit_id,
            'reference_id' => $rankId,
        ]))->assertOk()->json('items');
        $smallOfficeNode = collect($smallOffices)->firstWhere('id', $smallOffice->organizational_unit_id);
        $this->assertSame('fa-building', $smallOfficeNode['icon']);
    }

    public function test_universities_and_countries_tree_ends_at_qualification_levels_without_exposing_employees(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));
        $country = Country::create([
            'country_name_ar' => 'دولة الشجرة '.$suffix,
            'country_name_en' => 'Tree Country '.$suffix,
            'iso_code' => substr($suffix, 0, 2),
        ]);
        $university = University::create([
            'university_name_ar' => 'جامعة الشجرة '.$suffix,
            'country_id' => $country->country_id,
        ]);
        $unassignedUniversity = University::create([
            'university_name_ar' => 'جامعة بلا دولة '.$suffix,
        ]);
        foreach (range(1, 11) as $index) {
            University::create([
                'university_name_ar' => "جامعة إضافية {$suffix} {$index}",
                'country_id' => $country->country_id,
            ]);
        }
        $general = Specialization::create([
            'specialization_name_ar' => 'عام الشجرة '.$suffix,
            'specialization_type' => 'general',
            'is_active' => true,
        ]);
        $precise = Specialization::create([
            'parent_specialization_id' => $general->specialization_id,
            'specialization_name_ar' => 'دقيق الشجرة '.$suffix,
            'specialization_type' => 'sub',
            'is_active' => true,
        ]);
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف الشجرة '.$suffix,
            'approval_status' => 'approved',
            'exact_specialization_id' => $precise->specialization_id,
        ]);
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        EmployeeQualification::create([
            'employee_id' => $employee->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'specialization_id' => $precise->specialization_id,
            'university_id' => $university->university_id,
            'country_id' => $country->country_id,
            'study_mode' => 'internal',
            'is_highest_qualification' => true,
        ]);

        $universityRoots = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'search' => 'دولة الشجرة '.$suffix,
        ]))
            ->assertOk()->json('items');
        $countryRoot = collect($universityRoots)->firstWhere('id', (string) $country->country_id);
        $this->assertSame('fa-earth-americas', $countryRoot['icon']);
        $this->assertSame(12, $countryRoot['children_count']);
        $this->assertSame(1, $countryRoot['members_count']);
        $this->assertSame(12, collect($countryRoot['statistics'])->firstWhere('label', 'الجامعات النشطة')['value']);
        $this->assertSame(1, collect($countryRoot['statistics'])->firstWhere('label', 'المؤهلات المرتبطة')['value']);
        $this->assertSame(1, $countryRoot['chart']['value']);
        $this->assertSame(1, $countryRoot['chart']['total']);
        $this->assertTrue($countryRoot['can_manage']);

        $universityNodes = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'universities',
            'parent_id' => $country->country_id,
            'search' => 'جامعة الشجرة '.$suffix,
        ]))->assertOk()->json('items');
        $universityNode = collect($universityNodes)->firstWhere('id', $university->university_id);
        $this->assertSame('fa-building-columns', $universityNode['icon']);
        $this->assertSame(1, $universityNode['children_count']);
        $this->assertSame(1, $universityNode['members_count']);
        $this->assertSame(1, collect($universityNode['statistics'])->firstWhere('label', 'المؤهلات المسجلة')['value']);
        $this->assertSame(1, collect($universityNode['statistics'])->firstWhere('label', 'الموظفون المرتبطون')['value']);
        $this->assertSame(1, $universityNode['chart']['value']);
        $this->assertSame(1, $universityNode['chart']['total']);
        $this->assertNotEmpty($universityNode['update_url']);

        $universityPageOne = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'universities',
            'parent_id' => $country->country_id,
            'limit' => 10,
        ]))->assertOk();
        $this->assertCount(10, $universityPageOne->json('items'));
        $this->assertSame(12, $universityPageOne->json('total'));
        $this->assertTrue($universityPageOne->json('has_more'));

        $universityPageTwo = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'universities',
            'parent_id' => $country->country_id,
            'offset' => 10,
            'limit' => 10,
        ]))->assertOk();
        $this->assertCount(2, $universityPageTwo->json('items'));
        $this->assertFalse($universityPageTwo->json('has_more'));

        $specializationRoots = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'specializations',
            'search' => 'دقيق الشجرة '.$suffix,
        ]))
            ->assertOk()->json('items');
        $preciseNode = collect($specializationRoots)->firstWhere('id', $precise->specialization_id);
        $this->assertSame(1, $preciseNode['children_count']);
        $this->assertSame(1, $preciseNode['members_count']);
        $specializationStatistics = collect($preciseNode['statistics'])->keyBy('label');
        $this->assertSame(1, $specializationStatistics['سجلات المؤهلات بالتخصص']['value']);
        $this->assertSame(1, $specializationStatistics['الموظفون المرتبطون بالتخصص']['value']);

        $specializationUnits = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'specializations',
            'level' => 'reference_units',
            'parent_id' => $precise->specialization_id,
        ]))->assertOk()->json('items');
        $this->assertSame([$org['facultyA']->organizational_unit_id], collect($specializationUnits)->pluck('id')->all());

        $countriesRoot = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'search' => 'دولة الشجرة '.$suffix,
        ]))
            ->assertOk()->json('items');
        $this->assertSame(1, collect($countriesRoot)->firstWhere('id', (string) $country->country_id)['members_count']);

        $countryUniversities = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'universities',
            'parent_id' => $country->country_id,
            'search' => 'جامعة الشجرة '.$suffix,
        ]))->assertOk()->json('items');
        $countryUniversity = collect($countryUniversities)->firstWhere('id', $university->university_id);
        $this->assertSame(1, $countryUniversity['children_count']);

        $qualificationNodes = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'qualification_levels',
            'parent_id' => $university->university_id,
        ]))->assertOk()->json('items');
        $bachelorNode = collect($qualificationNodes)->firstWhere('id', (string) $bachelor->qualification_level_id);
        $this->assertSame('qualification_level', $bachelorNode['entity_type']);
        $this->assertSame('fa-graduation-cap', $bachelorNode['icon']);
        $this->assertSame('بكالوريوس', $bachelorNode['name']);
        $this->assertSame(0, $bachelorNode['children_count']);
        $this->assertSame(1, $bachelorNode['members_count']);
        $this->assertSame(1, collect($bachelorNode['statistics'])->firstWhere('label', 'سجلات المؤهل')['value']);
        $this->assertSame(1, $bachelorNode['chart']['value']);
        $this->assertSame(1, $bachelorNode['chart']['total']);

        $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'employees',
            'parent_id' => $bachelor->qualification_level_id,
            'university_id' => $university->university_id,
        ]))->assertNotFound();

        $allCountryRoots = $this->getJson(route('master_data.tree.nodes', ['tab' => 'countries']))
            ->assertOk()->json('items');
        $unassignedGroup = collect($allCountryRoots)->firstWhere('id', 'unassigned-universities');
        $this->assertNull($unassignedUniversity->fresh()->country_id);
        $this->assertNotNull($unassignedGroup, json_encode($allCountryRoots));
        $this->assertGreaterThanOrEqual(1, $unassignedGroup['children_count']);

        $unassignedNodes = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'universities',
            'parent_id' => 'unassigned-universities',
        ]))->assertOk()->json('items');
        $this->assertNotNull(
            collect($unassignedNodes)->firstWhere('id', (string) $unassignedUniversity->university_id)
        );
    }

    public function test_master_data_loads_only_the_requested_tab_panel(): void
    {
        $this->actingAsSuperAdmin();

        foreach ([
            'org_units', 'unit_types', 'ranks', 'grades', 'statuses', 'job_positions',
            'payroll_statuses', 'doc_types', 'job_titles', 'decision_types',
            'specializations', 'qualification_levels', 'countries',
        ] as $tab) {
            $html = $this->get(route('master_data.index', ['tab' => $tab]))
                ->assertStatus(200)
                ->getContent();

            $this->assertStringContainsString('data-tab-panel="'.$tab.'"', $html);
            $this->assertSame(1, substr_count($html, 'data-tab-panel='));
        }
    }
}
