<?php

namespace Tests\Feature;

use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Services\BackupIntegrityService;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EncryptionAtRestTest extends TestCase
{
    use DatabaseTransactions;

    public function test_document_path_resolution_never_falls_back_to_public_disk(): void
    {
        Storage::fake('public');
        $storageKey = 'archives/private-resolution-'.Str::uuid().'/document.pdf';
        Storage::disk('public')->put($storageKey, 'public-file');
        $version = new DocumentVersion(['storage_key' => $storageKey]);

        $this->assertNull(DocumentStorageService::resolvePhysicalPath($version));
    }

    public function test_uploaded_document_is_encrypted_on_disk_and_decrypted_on_preview_download_and_integrity_check(): void
    {
        Storage::fake('local');

        $admin = $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. وثيقة مشفرة']);

        $pdfPayload = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $uploaded = UploadedFile::fake()->createWithContent('secret_decree.pdf', $pdfPayload);

        $doc = DocumentStorageService::storeEmployeeDocument($emp, $uploaded, [
            'document_title' => 'قرار سري مشفر',
            'is_confidential' => true,
        ]);

        $version = $doc->currentVersion;
        $physicalPath = DocumentStorageService::resolvePhysicalPath($version);
        $this->assertNotNull($physicalPath);
        $this->assertFileExists($physicalPath);

        // 1. الملف على القرص مشفر فعلياً ولا يحتوي النص الصريح
        $onDisk = file_get_contents($physicalPath);
        $this->assertTrue(EncryptionAtRestService::isEncryptedBlob($onDisk));
        $this->assertStringNotContainsString('%PDF-1.4', $onDisk);
        $this->assertSame(hash('sha256', $pdfPayload), $version->checksum_sha256);

        // 2. المعاينة والتنزيل تفك التشفير لحظياً وتعيد المحتوى الأصلي
        $previewResp = $this->get(route('archive.preview', $version->document_version_id));
        $previewResp->assertStatus(200);
        $this->assertSame($pdfPayload, $previewResp->getContent());

        $downloadResp = $this->get(route('archive.download', $version->document_version_id));
        $downloadResp->assertStatus(200);
        $this->assertSame($pdfPayload, $downloadResp->streamedContent());

        // 3. فحص سلامة الأرشيف يطابق البصمة الأصلية بعد فك التشفير (مع حفظ التقرير الأصلي واستعادته)
        $backupService = app(BackupIntegrityService::class);
        $reportPath = $backupService->backupDirectory().DIRECTORY_SEPARATOR.'last_integrity_report.json';
        $prevReport = file_exists($reportPath) ? file_get_contents($reportPath) : null;
        try {
            $integrity = $backupService->verifyArchiveIntegrity();
            $this->assertSame(0, $integrity['mismatch_count']);
        } finally {
            if ($prevReport !== null) {
                file_put_contents($reportPath, $prevReport);
            }
        }
    }

    public function test_backup_encryption_and_hmac_verification_detects_tampering(): void
    {
        $this->actingAsSuperAdmin();
        $backupService = app(BackupIntegrityService::class);

        $meta = $backupService->createBackup(false, 'encryption_test');
        $filename = $meta['filename'];

        try {
            $this->assertTrue($meta['encrypted'] ?? false);
            $this->assertSame(EncryptionAtRestService::CIPHER_NAME, $meta['cipher'] ?? null);
            $this->assertNotEmpty($meta['hmac_sha256'] ?? null);

            $path = $backupService->resolveSafeBackupPath($filename);
            $this->assertTrue(EncryptionAtRestService::isEncryptedFile($path));

            $verifyOk = $backupService->verifyBackupChecksum($filename);
            $this->assertTrue($verifyOk['valid']);

            // العبث ببايت واحد داخل النسخة المشفرة يكشفه التوقيع ويفشل التحقق
            $raw = file_get_contents($path);
            $raw[strlen($raw) - 5] = chr(ord($raw[strlen($raw) - 5]) ^ 0xFF);
            file_put_contents($path, $raw);

            $verifyTampered = $backupService->verifyBackupChecksum($filename);
            $this->assertFalse($verifyTampered['valid']);
            $this->assertFalse($verifyTampered['checksum_match']);
        } finally {
            $backupService->deleteBackup($filename);
        }
    }

    public function test_employee_pii_columns_are_encrypted_with_blind_index_search_and_uniqueness(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. اختبار التشفير العمودي',
            'national_id' => '01010998877',
            'phone_number' => '777888999',
        ]);

        // 1. القيم المخزنة في قاعدة البيانات مشفرة ولا تحتوي النص الصريح
        $rawRow = DB::table('employees')->where('employee_id', $emp->employee_id)->first();
        $this->assertStringStartsWith(EncryptionAtRestService::STRING_PREFIX, (string) $rawRow->national_id);
        $this->assertStringStartsWith(EncryptionAtRestService::STRING_PREFIX, (string) $rawRow->phone_number);
        $this->assertStringNotContainsString('01010998877', (string) $rawRow->national_id);
        $this->assertSame(EncryptionAtRestService::blindIndex('01010998877', 'pii'), $rawRow->national_id_hash);
        $this->assertSame(EncryptionAtRestService::blindIndex('777888999', 'pii'), $rawRow->phone_number_hash);

        // 2. القراءة عبر النموذج تفك التشفير تلقائياً
        $fresh = Employee::findOrFail($emp->employee_id);
        $this->assertSame('01010998877', $fresh->national_id);
        $this->assertSame('777888999', $fresh->phone_number);

        // 3. البحث عبر الفهرس الأعمى يجد السجل بالرقم الوطني أو الهاتف
        $this->assertTrue(Employee::search('01010998877', false)->where('employee_id', $emp->employee_id)->exists());
        $this->assertTrue(Employee::search('777888999', true)->where('employee_id', $emp->employee_id)->exists());

        // 4. منع تكرار الرقم الوطني عبر الفهرس الأعمى
        $this->post(route('employees.store'), [
            'full_name_ar' => 'أ. اختبار تكرار الرقم الوطني',
            'staff_type' => 'academic',
            'gender' => 'male',
            'national_id' => '01010998877',
        ])->assertSessionHasErrors('national_id');
    }
}
