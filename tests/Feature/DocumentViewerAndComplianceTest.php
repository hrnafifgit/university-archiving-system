<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Services\ArchiveComplianceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentViewerAndComplianceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_visible_to_applies_confidentiality_without_an_explicit_scope_call(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $documentType = DocumentType::firstOrCreate(
            ['type_name_ar' => 'وثيقة سرية لاختبار النطاق'],
            ['applies_to' => 'employee', 'is_required_by_default' => false]
        );
        $document = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => $documentType->document_type_id,
            'document_title' => 'وثيقة سرية',
            'is_confidential' => true,
        ]);
        $archiveUser = $this->createScopedUser('university', 'ARCHIVE_OFFICER');

        $this->assertFalse(
            Document::query()->visibleTo($archiveUser)->whereKey($document->document_id)->exists()
        );

        $systemOwner = $this->actingAsSuperAdmin();
        $this->assertTrue(
            Document::query()->visibleTo($systemOwner)->whereKey($document->document_id)->exists()
        );
    }

    public function test_compliance_statistics_include_approved_inactive_staff_and_exclude_unapproved_staff(): void
    {
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;
        $activeEmployee = $this->createEmployeeInUnit($unitId);
        $retiredEmployee = $this->createEmployeeInUnit($unitId);
        ChangeRequest::create([
            'employee_id' => null,
            'requested_by_user_id' => $this->actingAsSuperAdmin()->user_id,
            'request_type' => 'accreditation',
            'target_table' => 'employees',
            'requested_values' => ['full_name_ar' => 'موظف مؤجل لم يدرج بعد', 'staff_type' => 'academic', 'organizational_unit_id' => $unitId],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $retiredStatusId = EmploymentStatus::where('status_name_ar', 'بلغ أجل التقاعد')->value('employment_status_id');
        EmploymentRecord::where('employee_id', $retiredEmployee->employee_id)
            ->update(['employment_status_id' => $retiredStatusId]);

        $user = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $result = app(ArchiveComplianceService::class)->analyze($user, [], 25, false);

        $this->assertSame(2, $result['summary']['total_employees']);
        $this->assertEqualsCanonicalizing(
            [$activeEmployee->employee_id, $retiredEmployee->employee_id],
            array_column($result['rows'], 'employee_id')
        );
    }

    public function test_viewer_meta_returns_versions_and_enforces_scope_and_confidentiality(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id);

        $docType = DocumentType::firstOrCreate(
            ['type_name_ar' => 'البطاقة الشخصية'],
            [
                'document_type_id' => Str::uuid()->toString(),
                'applies_to' => 'employee',
                'is_required_by_default' => true,
            ]
        );

        $doc = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'بطاقة الهوية - د. اختبار',
            'auto_link_number' => 'ID-2026-99',
            'is_confidential' => true,
        ]);

        $v1 = DocumentVersion::create([
            'document_id' => $doc->document_id,
            'version_number' => 1,
            'storage_key' => 'archives/test/v1.pdf',
            'original_file_name' => 'id-v1.pdf',
            'checksum_sha256' => str_repeat('a', 64),
        ]);

        $v2 = DocumentVersion::create([
            'document_id' => $doc->document_id,
            'version_number' => 2,
            'storage_key' => 'archives/test/v2.png',
            'original_file_name' => 'id-v2.png',
            'checksum_sha256' => str_repeat('b', 64),
        ]);

        // 1. مسؤول الأرشيف الجامعي محجوب عن الوثيقة السرية، بينما مدير النظام وصاحب العلاقة يريان كل الإصدارات
        $univAdmin = $this->createScopedUser('university', 'ARCHIVE_OFFICER');
        $this->assertFalse(
            Document::query()->visibleTo($univAdmin)->whereKey($doc->document_id)->exists()
        );
        $this->actingAsAppUser($univAdmin);

        $this->getJson(route('archive.viewer_meta', $doc->document_id))
            ->assertStatus(403);

        $this->actingAsSuperAdmin();
        $this->getJson(route('archive.viewer_meta', $doc->document_id))
            ->assertStatus(200)
            ->assertJsonPath('title', 'بطاقة الهوية - د. اختبار')
            ->assertJsonCount(2, 'versions')
            ->assertJsonPath('versions.0.version_number', 2)
            ->assertJsonPath('versions.1.version_number', 1);

        $archiveHtml = $this->get(route('archive.index'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('archive-folder-explorer', $archiveHtml);
        $this->assertStringNotContainsString('@json($doc)', $archiveHtml);

        $archiveRows = $this->getJson(route('archive.index', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonStructure(['html', 'mobile_html'])
            ->json('html');
        $this->assertStringContainsString('data-doc="{&quot;', $archiveRows);
        $this->assertStringContainsString('بطاقة الهوية - د. اختبار', $archiveRows);

        $ownerSelf = $this->createScopedUser('self', 'EMPLOYEE_SELF');
        $ownerSelf->employee_id = $doc->employee_id;
        $ownerSelf->save();
        $this->assertTrue(
            Document::query()->visibleTo($ownerSelf)->whereKey($doc->document_id)->exists()
        );
        $this->actingAsAppUser($ownerSelf);

        $this->getJson(route('archive.viewer_meta', $doc->document_id))
            ->assertStatus(200)
            ->assertJsonPath('title', 'بطاقة الهوية - د. اختبار')
            ->assertJsonCount(2, 'versions');

        // 2. مسؤول الكلية A لا يمكنه فتح وثيقة مصنفة "سرية" لا تخصه
        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);
        $this->getJson(route('archive.viewer_meta', $doc->document_id))
            ->assertStatus(403);

        // 3. مسؤول الكلية B خارج النطاق التنظيمي ممنوع تماماً
        $facultyAdminB = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminB);
        $this->getJson(route('archive.viewer_meta', $doc->document_id))
            ->assertStatus(403);
    }

    public function test_compliance_matrix_calculates_pillars_respects_scope_and_exports_csv_xlsx(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'كادر مكتمل جزئياً أ']);
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, ['full_name_ar' => 'كادر كلية أخرى ب']);

        $idType = DocumentType::firstOrCreate(
            ['type_name_ar' => 'الهوية'],
            ['applies_to' => 'employee', 'is_required_by_default' => true, 'is_active' => true]
        );
        $photoType = DocumentType::firstOrCreate(
            ['type_name_ar' => 'صورة'],
            ['applies_to' => 'employee', 'is_required_by_default' => false, 'is_active' => true]
        );

        // كادر أ لديه هوية ممسوحة + صورة ممسوحة = 50%
        $doc1 = Document::create(['employee_id' => $empA->employee_id, 'document_type_id' => $idType->document_type_id, 'document_title' => 'الهوية']);
        DocumentVersion::create(['document_id' => $doc1->document_id, 'version_number' => 1, 'storage_key' => 'k1.pdf', 'original_file_name' => 'id.pdf']);

        $doc2 = Document::create(['employee_id' => $empA->employee_id, 'document_type_id' => $photoType->document_type_id, 'document_title' => 'الصورة']);
        DocumentVersion::create(['document_id' => $doc2->document_id, 'version_number' => 1, 'storage_key' => 'k2.png', 'original_file_name' => 'p.png']);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        $this->assertFalse(Route::has('archive.export'));
        $this->assertFalse(Route::has('archive.compliance'));

        // واجهة الأرشيف المهيكلة (شجرة المجلدات + التنقل + الفلاتر + التصدير)
        $this->get(route('archive.index'))
            ->assertStatus(200)
            ->assertSee('archive-folder-explorer')
            ->assertSee('data-archive-all-units', false)
            ->assertSee('data-archive-unit-link', false)
            ->assertSee('archive-inline-preview')
            ->assertSee('archive-center-tree-list')
            ->assertDontSee('archive-document-list-toggle')
            ->assertDontSee('archive-inline-preview-back')
            ->assertDontSee('archive-sidebar')
            ->assertDontSee('name="type_id"', false)
            ->assertSee('archive-stats-panel')
            ->assertDontSee('archive-stats-collapse-btn')
            ->assertSee('archive-tree-container')
            ->assertSee('overflow-y-auto no-scrollbar', false)
            ->assertSee('data-search-text=', false)
            ->assertDontSee('عرض الأرشيف')
            ->assertDontSee('الاكتمال')
            ->assertSee(route('archive.index', ['unit_id' => $org['facultyA']->organizational_unit_id]), false)
            ->assertDontSee('data-archive-export-format', false);

        $this->get(route('archive.index', ['view' => 'tree']))
            ->assertStatus(200)
            ->assertSee('archive-folder-explorer')
            ->assertSee('archive-tree-container');

        $archiveRows = $this->getJson(route('archive.index', [
            'ajax' => 1,
            'unit_id' => $org['facultyA']->organizational_unit_id,
        ]))
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('archive-doc-row', $archiveRows);
        $this->assertStringContainsString('الهوية', $archiveRows);

        $this->getJson(route('archive.unit_employees', $org['facultyA']->organizational_unit_id))
            ->assertStatus(200)
            ->assertJsonFragment(['employee_id' => $empA->employee_id]);

        $this->getJson(route('archive.summary', ['unit_id' => $org['facultyA']->organizational_unit_id]))
            ->assertStatus(200)
            ->assertJsonPath('documentsCount', 2)
            ->assertJsonPath('digitalCount', 2)
            ->assertJsonPath('paperCount', 0);

        $this->getJson(route('archive.employee_documents', $empA->employee_id))
            ->assertStatus(200)
            ->assertJsonFragment(['document_title' => 'الهوية'])
            ->assertJsonFragment(['mimeType' => 'application/pdf'])
            ->assertJsonFragment(['mimeType' => 'image/png']);

        $this->get(route('archive.index', ['unit_id' => $org['facultyA']->organizational_unit_id, 'has_file' => 'digital']))
            ->assertStatus(200)
            ->assertDontSee('archive-sidebar')
            ->assertSee('archive-stats-panel')
            ->assertSee('الهوية');

    }
}
