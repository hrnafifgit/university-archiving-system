<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Services\DocumentStorageService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class OperationsAndExcelLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_unit_rank_and_assignment_delete_lifecycle_with_last_record_guards(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $firstUnit = $emp->unitAssignments()->firstOrFail();
        $firstRank = $emp->academicStaff->rankHistories()->firstOrFail();
        $firstAssign = $emp->employmentRecords()->firstOrFail();

        // 1. منع حذف آخر حركة وحدة تنظيمية أو آخر سجل وظيفي
        $this->delete(route('employees.units.destroy', [$emp->employee_id, $firstUnit->unit_assignment_id]))
            ->assertSessionHasErrors('unit_assignment');

        $this->delete(route('employees.assignments.destroy', [$emp->employee_id, $firstAssign->employment_record_id]))
            ->assertSessionHasErrors('employment_record');

        // 2. إضافة وحدة ثانية وترقية ورتبة وسجل وظيفي ثانٍ ثم حذف الأحدث والتحقق من إعادة ترقية السجل الأقدم
        $this->post(route('employees.units.store', $emp->employee_id), [
            'organizational_unit_id' => $org['deptA2']->organizational_unit_id,
            'start_date' => '2026-05-01',
            'is_primary_unit' => 1,
        ])->assertRedirect();

        $secondUnit = EmployeeUnitAssignment::where('employee_id', $emp->employee_id)
            ->where('organizational_unit_id', $org['deptA2']->organizational_unit_id)
            ->firstOrFail();
        $this->assertTrue((bool) $secondUnit->is_primary_unit);

        $this->delete(route('employees.units.destroy', [$emp->employee_id, $secondUnit->unit_assignment_id]))
            ->assertRedirect();
        $this->assertTrue((bool) $firstUnit->fresh()->is_primary_unit);

        // 3. التدرج بالرتبة العلمية: حذف الرتبة الجديدة يعيد تفعيل الرتبة السابقة ثم يسمح بحذف الأخيرة
        $assocRankId = AcademicRank::where('rank_code', 'ASSOC_PROF')->value('academic_rank_id');
        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $assocRankId,
            'start_date' => '2026-06-01',
            'is_current' => 1,
        ])->assertRedirect();

        $secondRank = $emp->academicStaff->rankHistories()->where('academic_rank_id', $assocRankId)->firstOrFail();
        $this->delete(route('employees.ranks.destroy', [$emp->employee_id, $secondRank->rank_history_id]))
            ->assertRedirect();
        $this->assertTrue((bool) $firstRank->fresh()->is_current);
        $this->assertNull($firstRank->fresh()->end_date);

        $this->delete(route('employees.ranks.destroy', [$emp->employee_id, $firstRank->rank_history_id]))
            ->assertRedirect();
        $this->assertEquals(0, $emp->academicStaff->rankHistories()->count());

        // 4. السجل الوظيفي: حذف سجل حديث يعيد تنشيط الأساسي السابق ومزامنة حالة النشاط
        $retiredStatusId = EmploymentStatus::where('status_code', 'RETIRED')->value('employment_status_id');
        $this->post(route('employees.assignments.store', $emp->employee_id), [
            'employment_status_id' => $retiredStatusId,
            'start_date' => '2026-07-01',
        ])->assertRedirect();

        $secondAssign = EmploymentRecord::where('employee_id', $emp->employee_id)
            ->where('employment_status_id', $retiredStatusId)
            ->firstOrFail();

        $this->assertFalse((bool) $emp->fresh()->is_active_record);

        $this->delete(route('employees.assignments.destroy', [$emp->employee_id, $secondAssign->employment_record_id]))
            ->assertRedirect();

        $this->assertTrue((bool) $firstAssign->fresh()->is_primary);
        $this->assertEquals(1, $emp->employmentRecords()->count());
    }

    public function test_archive_version_activation_deletion_and_employee_zip_download(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. ليلى أرشيف',
        ]);
        $docType = DocumentType::firstOrFail();

        // 1. رفع وثيقة v1
        $this->post(route('archive.store'), [
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'قرار التعيين الأصلي',
            'auto_link_number' => 'ARC-ZIP-01',
            'document_file' => $this->fakePdf('contract_v1.pdf'),
        ])->assertRedirect(route('archive.index'));

        $doc = Document::where('employee_id', $emp->employee_id)
            ->where('auto_link_number', 'ARC-ZIP-01')
            ->with('versions')
            ->firstOrFail();
        $v1 = $doc->versions->firstOrFail();

        // محاولة حذف الإصدار الوحيد تُرفض
        $this->delete(route('archive.versions.destroy', [$doc->document_id, $v1->document_version_id]))
            ->assertSessionHasErrors('version');

        // 2. ترقية الوثيقة إلى v2
        $this->post(route('archive.versions.store', $doc->document_id), [
            'document_file' => $this->fakePdf('contract_v2.pdf'),
        ])->assertRedirect();

        $doc->refresh()->load('versions');
        $v2 = $doc->versions->firstWhere('version_number', 2);
        $this->assertNotNull($v2);
        $this->assertTrue((bool) $v2->is_current);
        $this->assertFalse((bool) $v1->fresh()->is_current);

        // 3. إعادة اعتماد v1 ثم حذف v2
        $this->post(route('archive.versions.activate', [$doc->document_id, $v1->document_version_id]))
            ->assertRedirect();
        $this->assertTrue((bool) $v1->fresh()->is_current);
        $this->assertFalse((bool) $v2->fresh()->is_current);

        $v2StorageKey = $v2->storage_key;
        $this->delete(route('archive.versions.destroy', [$doc->document_id, $v2->document_version_id]))
            ->assertRedirect();
        $this->assertDatabaseMissing('document_versions', ['document_version_id' => $v2->document_version_id]);
        Storage::disk('local')->assertMissing($v2StorageKey);

        // 4. تنزيل حزمة ZIP للوثائق المتاحة والتحقق من محتواها والفهرس
        $zipResp = $this->get(route('employees.documents.zip', $emp->employee_id));
        $zipResp->assertStatus(200);
        $zipPath = $zipResp->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertNotFalse($zip->getFromName('INDEX_MANIFEST.txt'));
        $this->assertStringContainsString('قرار التعيين الأصلي', (string) $zip->getFromName('INDEX_MANIFEST.txt'));
        $this->assertGreaterThanOrEqual(2, $zip->numFiles);
        $zip->close();
        @unlink($zipPath);

        // 5. تعطيل الوثيقة في الأرشيف عبر is_active=false مع بقاء السجل وملفه محفوظين
        $v1StorageKey = $v1->storage_key;
        $this->delete(route('archive.destroy', $doc->document_id))
            ->assertRedirect(route('archive.index'));
        $this->assertDatabaseHas('documents', [
            'document_id' => $doc->document_id,
            'is_active' => false,
        ]);
        Storage::disk('local')->assertExists($v1StorageKey);
        $this->assertNotNull(DocumentStorageService::resolvePhysicalPath($v1));
    }

    public function test_only_approved_reports_excel_export_is_available(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ.د. ياسمين التصدير',
        ]);

        $this->assertFalse(Route::has('employees.export'));
        $this->assertFalse(Route::has('employees.bulk_export'));
        $this->assertFalse(Route::has('reports.matrix.export'));
        $this->assertFalse(Route::has('archive.export'));

        $xlsxResponse = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertStatus(200);
        $this->assertStringStartsWith(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxResponse->headers->get('Content-Type')
        );
        $parsedRows = app(XlsxSpreadsheetService::class)->parseSpreadsheetRows(
            $xlsxResponse->baseResponse->getFile()->getPathname(),
            'xlsx'
        );
        $flatContent = implode(' ', array_map(static fn (array $r): string => implode(' ', $r), $parsedRows));
        $this->assertStringContainsString($emp->full_name_ar, $flatContent);

        $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'csv',
        ]))->assertNotFound();

        $this->get(route('reports.export', [
            'type' => 'custom_builder',
            'format' => 'xlsx',
        ]))->assertOk();

        $this->get(route('reports.export', [
            'type' => 'contractors',
            'format' => 'xlsx',
        ]))->assertOk();

        $this->get(route('reports.export', [
            'type' => 'matrices',
            'format' => 'xlsx',
        ]))->assertNotFound();

        $this->get(route('reports.index', ['type' => 'roster_19']))
            ->assertStatus(200)
            ->assertSee('data-excel-export', false)
            ->assertDontSee('تنزيل كشف الكادر بصيغة CSV');

        $this->get(route('reports.index', ['type' => 'matrices']))
            ->assertStatus(200)
            ->assertDontSee('data-excel-export', false)
            ->assertDontSee('تنزيل CSV');
    }

    public function test_excel_import_template_preview_validation_and_atomic_commit(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        // 1. شاشة الاستيراد وتنزيل القالب القياسي
        $this->get(route('employees.import.index'))->assertStatus(200);

        $tplResp = $this->get(route('employees.import.template'));
        $tplResp->assertStatus(200);
        $tplPath = $tplResp->getFile()->getPathname();
        $xlsxService = app(XlsxSpreadsheetService::class);
        $tplParsed = $xlsxService->parseSpreadsheet($tplPath, 'xlsx');
        @unlink($tplPath);
        $this->assertContains('الاسم الكامل', $tplParsed['headers']);

        // 2. بناء ملف Excel يحتوي سطراً سليماً (مزدوج) وسطراً خاطئاً (بلا تصنيف ISA)
        $importPath = $xlsxService->generateXlsx(
            [
                'الرقم الوظيفي',
                'الاسم الكامل',
                'الرقم الوطني',
                'الجنس',
                'تصنيف الكادر',
                'الكلية / الجهة',
                'القسم / الإدارة',
                'الرتبة العلمية',
                'الموقف الوظيفي',
                'الحالة الوظيفية',
                'المسمى الوظيفي',
                'الدرجة الوظيفية',
                'تاريخ التعيين',
                'رقم الهاتف',
                'التخصص الدقيق',
                'الحالة بكشف الراتب',
            ],
            [
                [
                    'IMP-'.$suffix,
                    'د. نادر المستورد '.$suffix,
                    'NAT-IMP-'.$suffix,
                    'ذكر',
                    'مزدوج',
                    $org['facultyA']->unit_name_ar,
                    $org['deptA1']->unit_name_ar,
                    'أستاذ مساعد',
                    'مثبت',
                    'موجود',
                    'رئيس قسم',
                    'الأولى',
                    '2022-09-01',
                    '777000111',
                    'الذكاء الاصطناعي',
                    'يصرف',
                ],
                [
                    'BAD-'.$suffix,
                    'سجل ناقص التصنيف',
                    '',
                    'أنثى',
                    '',
                    $org['facultyA']->unit_name_ar,
                    $org['deptA1']->unit_name_ar,
                    '',
                    '',
                    '',
                    '',
                    '',
                    '2022-09-01',
                    '',
                    '',
                    '',
                ],
            ],
            'ImportTest'
        );

        $uploadedFile = new UploadedFile(
            $importPath,
            'staff_import.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $previewResp = $this->post(route('employees.import.preview'), [
            'excel_file' => $uploadedFile,
            'mode' => 'skip_existing',
            'default_staff_type' => '',
        ]);
        @unlink($importPath);

        $previewResp->assertStatus(200);
        $previewData = $previewResp->viewData('preview');
        $this->assertEquals(2, $previewData['stats']['total']);
        $this->assertEquals(1, $previewData['stats']['valid_create']);
        $this->assertEquals(1, $previewData['stats']['errors']);

        // 3. تنفيذ الاستيراد الذري والتحقق من كافة الكيانات المولدة
        $this->post(route('employees.import.commit'), [
            'import_token' => $previewData['token'],
        ])->assertRedirect(route('employees.index'));

        $imported = Employee::where('employee_number', 'IMP-'.$suffix)->firstOrFail();
        $this->assertTrue($imported->isAcademic());
        $this->assertTrue($imported->hasDualNote());
        $this->assertFalse($imported->isAdministrative());
        $this->assertFalse($imported->isHourly());
        $this->assertEquals($org['deptA1']->organizational_unit_id, $imported->current_unit?->organizational_unit_id);
        $this->assertNotNull($imported->latestPayroll);
        $this->assertDatabaseHas('audit_logs', ['action_code' => 'EMPLOYEE_EXCEL_IMPORT']);
        $this->assertDatabaseMissing('employees', ['employee_number' => 'BAD-'.$suffix]);

        // 4. تحقق الحصر الأمني: غير مدير النظام لا يستطيع الوصول لواجهة الاستيراد إطلاقاً
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $this->get(route('employees.import.index'))->assertRedirect(route('dashboard'));
        $this->get(route('employees.import.template'))->assertRedirect(route('dashboard'));
        $this->postJson(route('employees.import.preview'), [])->assertStatus(403);
        $this->postJson(route('employees.import.commit'), [])->assertStatus(403);
        $this->assertEquals(1, $crossData['stats']['errors']);
    }
}
