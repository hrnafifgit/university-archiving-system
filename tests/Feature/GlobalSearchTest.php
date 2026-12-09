<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\EmployeeDecision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use DatabaseTransactions;

    public function test_global_search_returns_grouped_results_and_respects_rbac_scope_and_confidentiality(): void
    {
        $org = $this->createOrgHierarchy();
        $marker = 'إب_بحث_'.Str::upper(Str::random(5));

        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أحمد '.$marker,
        ]);
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => 'خالد '.$marker,
        ]);

        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'APPOINTMENT'],
            ['type_name_ar' => 'تعيين', 'is_active' => true]
        );
        $decA = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-'.$marker,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
            'notes' => 'قرار اختبار '.$marker,
            'created_at' => now(),
        ]);
        $decA->employees()->attach($empA->employee_id, ['is_primary' => true]);

        $decB = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-B-'.$marker,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
            'notes' => 'قرار كلية أخرى '.$marker,
            'created_at' => now(),
        ]);
        $decB->employees()->attach($empB->employee_id, ['is_primary' => true]);

        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'PERSONAL_ID'],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'هوية', 'applies_to' => 'employee', 'is_required_by_default' => true, 'is_active' => true]
        );

        $publicDoc = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة عامة '.$marker,
            'is_confidential' => false,
        ]);
        DocumentVersion::create([
            'document_id' => $publicDoc->document_id,
            'version_number' => 1,
            'storage_key' => 'test/pub.pdf',
            'original_file_name' => 'pub.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'is_current' => true,
        ]);

        $secretDoc = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة سرية '.$marker,
            'is_confidential' => true,
        ]);
        DocumentVersion::create([
            'document_id' => $secretDoc->document_id,
            'version_number' => 1,
            'storage_key' => 'test/sec.pdf',
            'original_file_name' => 'sec.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'is_current' => true,
        ]);

        // 1. مسؤول الكلية A يرى كادر و قرار و وثيقة الكلية A العامة فقط (لا يرى الكلية B ولا الوثيقة السرية)
        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        $resA = $this->getJson(route('search.global', ['q' => $marker]))
            ->assertStatus(200)
            ->assertJsonCount(1, 'groups.employees')
            ->assertJsonPath('groups.employees.0.id', $empA->employee_id)
            ->assertJsonCount(1, 'groups.decisions')
            ->assertJsonCount(1, 'groups.documents')
            ->assertJsonPath('groups.documents.0.id', $publicDoc->document_id);

        $this->assertStringNotContainsString($secretDoc->document_id, $resA->getContent());
        $this->assertStringNotContainsString($empB->employee_id, $resA->getContent());

        // 2. مسؤول الأرشيف الجامعي يرى كلا الكادرين + القرارين + الوثيقة العامة فقط (تُحجب السرية عنه)
        $univAdmin = $this->createScopedUser('university', 'ARCHIVE_OFFICER');
        $this->actingAsAppUser($univAdmin);

        $resUniv = $this->getJson(route('search.global', ['q' => $marker]))
            ->assertStatus(200)
            ->assertJsonCount(2, 'groups.employees')
            ->assertJsonCount(2, 'groups.decisions')
            ->assertJsonCount(1, 'groups.documents')
            ->assertJsonPath('groups.documents.0.id', $publicDoc->document_id);

        $this->assertStringNotContainsString($secretDoc->document_id, $resUniv->getContent());

        // 2.5 مدير النظام يرى كل النتائج بما فيها الوثيقة السرية
        $this->actingAsSuperAdmin();
        $this->getJson(route('search.global', ['q' => $marker]))
            ->assertStatus(200)
            ->assertJsonCount(2, 'groups.employees')
            ->assertJsonCount(2, 'groups.decisions')
            ->assertJsonCount(2, 'groups.documents');

        // 3. أقل من حرفين يعيد استجابة فارغة دون استعلامات ثقيلة
        $this->getJson(route('search.global', ['q' => 'أ']))
            ->assertStatus(200)
            ->assertJsonPath('total', 0);
    }
}
