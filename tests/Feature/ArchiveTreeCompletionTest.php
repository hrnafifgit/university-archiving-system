<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArchiveTreeCompletionTest extends TestCase
{
    use DatabaseTransactions;

    private const EMPLOYEE_NAME = 'سعيد اختبار الأرشيف';

    public function test_employee_documents_include_compliance_groups_and_titles_without_repeated_name(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => self::EMPLOYEE_NAME]);
        [$idDoc, $decisionDoc] = $this->archiveIdAndPaperDecision($employee);

        $this->actingAsSuperAdmin();
        $response = $this->getJson(route('archive.employee_documents', $employee->employee_id))
            ->assertOk()
            ->assertJsonPath('compliance.completion_pct', 25)
            ->assertJsonPath('compliance.scanned_pillars', 1)
            ->assertJsonPath('compliance.total_pillars', 4);

        $pillarStates = collect($response->json('compliance.pillars'))->pluck('state', 'key');
        $this->assertSame('scanned', $pillarStates['personal_id']);
        $this->assertSame('paper_only', $pillarStates['decision_doc']);
        $this->assertSame('missing', $pillarStates['photo']);
        $this->assertSame('missing', $pillarStates['qualification_doc']);

        $documents = collect($response->json('documents'))->keyBy('document_id');
        $this->assertSame('البطاقة الشخصية', $documents[$idDoc->document_id]['display_title']);
        $this->assertSame('identity', $documents[$idDoc->document_id]['group']);
        $this->assertSame('قرار تعيين (معيد)', $documents[$decisionDoc->document_id]['display_title']);
        $this->assertSame('decisions', $documents[$decisionDoc->document_id]['group']);
        $this->assertSame('قرار تعيين (معيد) - '.self::EMPLOYEE_NAME, $documents[$decisionDoc->document_id]['document_title']);
    }

    public function test_unit_employees_and_archive_tree_report_completion_rolled_up_to_parent_units(): void
    {
        $org = $this->createOrgHierarchy();
        $deptId = $org['deptA1']->organizational_unit_id;
        $facultyId = $org['facultyA']->organizational_unit_id;
        $employee = $this->createEmployeeInUnit($deptId, ['full_name_ar' => self::EMPLOYEE_NAME]);
        $this->archiveIdAndPaperDecision($employee);

        $this->actingAsSuperAdmin();

        $row = collect($this->getJson(route('archive.unit_employees', $deptId))->assertOk()->json('data'))
            ->firstWhere('employee_id', $employee->employee_id);
        $this->assertSame(25, $row['completion_pct']);
        $this->assertSame(3, $row['missing_count']);

        $this->get(route('archive.index'))
            ->assertOk()
            ->assertViewHas('unitCompletion', function (array $completion) use ($deptId, $facultyId): bool {
                return $completion[$deptId] === ['pct' => 25, 'employees' => 1]
                    && $completion[$facultyId]['pct'] === 25
                    && $completion[$facultyId]['employees'] >= 1;
            });
    }

    public function test_completion_ignores_confidential_documents_the_viewer_cannot_see(): void
    {
        $org = $this->createOrgHierarchy();
        $deptId = $org['deptA1']->organizational_unit_id;
        $employee = $this->createEmployeeInUnit($deptId, ['full_name_ar' => self::EMPLOYEE_NAME]);
        [$idDoc] = $this->archiveIdAndPaperDecision($employee);
        $idDoc->update(['is_confidential' => true]);

        $this->actingAsAppUser($this->createScopedUser('university', 'ARCHIVE_OFFICER'));
        $row = collect($this->getJson(route('archive.unit_employees', $deptId))->assertOk()->json('data'))
            ->firstWhere('employee_id', $employee->employee_id);
        $this->assertSame(0, $row['completion_pct']);
        $this->assertSame(4, $row['missing_count']);

        $this->actingAsSuperAdmin();
        $row = collect($this->getJson(route('archive.unit_employees', $deptId))->assertOk()->json('data'))
            ->firstWhere('employee_id', $employee->employee_id);
        $this->assertSame(25, $row['completion_pct']);
    }

    /**
     * يؤرشف هوية ممسوحة إلكترونياً وقرار تعيين ورقياً فقط (بدون نسخة ممسوحة).
     *
     * @return array{0: Document, 1: Document}
     */
    private function archiveIdAndPaperDecision(Employee $employee): array
    {
        $idType = DocumentType::firstOrCreate(
            ['type_name_ar' => 'الهوية (اختبار الشجرة)'],
            ['document_type_id' => Str::uuid()->toString(), 'applies_to' => 'employee', 'is_required_by_default' => true]
        );
        $decisionType = DocumentType::firstOrCreate(
            ['type_name_ar' => 'أصل قرار التعيين (اختبار الشجرة)'],
            ['document_type_id' => Str::uuid()->toString(), 'applies_to' => 'decision', 'is_required_by_default' => true]
        );

        $idDoc = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => $idType->document_type_id,
            'document_title' => 'البطاقة الشخصية - '.self::EMPLOYEE_NAME,
        ]);
        DocumentVersion::create(['document_id' => $idDoc->document_id, 'version_number' => 1, 'storage_key' => 'archives/test/id.pdf', 'original_file_name' => 'id.pdf']);

        $decisionDoc = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => $decisionType->document_type_id,
            'document_title' => 'قرار تعيين (معيد) - '.self::EMPLOYEE_NAME,
        ]);

        return [$idDoc, $decisionDoc];
    }
}
