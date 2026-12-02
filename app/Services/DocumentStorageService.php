<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class DocumentStorageService
{
    /**
     * التحقق من ارتباط القرار الإداري بكادر محدد سواءً مباشرة أو عبر جدول أعضاء القرارات (M:N).
     */
    public static function decisionBelongsToEmployee(string $decisionId, string $employeeId): bool
    {
        return EmployeeDecision::where('decision_id', $decisionId)
            ->where(function ($q) use ($employeeId) {
                $q->where('employee_id', $employeeId)
                    ->orWhereHas('employees', fn ($eq) => $eq->where('employees.employee_id', $employeeId));
            })
            ->exists();
    }

    /**
     * حفظ وتخزين وثيقة أرشيفية لموظف مع رقم الربط الآلي والبصمة الرقمية
     */
    public static function storeEmployeeDocument(Employee $employee, UploadedFile $file, array $data): Document
    {
        $canonicalMime = FileSignatureValidator::assertValidOrFail($file, ['pdf', 'jpg', 'jpeg', 'png'], 'document_file');

        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $folder = 'archives/'.self::resolveEmployeeFolderSegment($employee);
        $fileName = $uuid.'.'.$ext;
        $storageKey = $folder.'/'.$fileName;

        $sha256 = self::computeUploadedChecksum($file);

        $docTypeId = $data['document_type_id']
            ?? DocumentType::first()?->document_type_id
            ?? DocumentType::firstOrCreate(
                ['type_code' => 'OTHER'],
                ['type_name_ar' => 'وثيقة رسمية عامة', 'applies_to' => 'employee', 'is_active' => true]
            )->document_type_id;

        $docTitle = $data['document_title'] ?? 'وثيقة رسمية مؤرشفة';
        $autoLink = $data['auto_link_number'] ?? ($data['document_number'] ?? null);

        EncryptionAtRestService::encryptUploadedFileToDisk($file, 'local', $storageKey, 'document');

        try {
            $document = DB::transaction(function () use ($employee, $docTypeId, $data, $docTitle, $autoLink, $storageKey, $file, $canonicalMime, $sha256) {
                $document = Document::create([
                    'employee_id' => $employee->employee_id,
                    'document_type_id' => $docTypeId,
                    'qualification_id' => $data['qualification_id'] ?? null,
                    'decision_id' => $data['decision_id'] ?? null,
                    'contract_id' => $data['contract_id'] ?? null,
                    'document_title' => $docTitle,
                    'auto_link_number' => $autoLink,
                    'document_date' => $data['document_date'] ?? now()->toDateString(),
                    'is_confidential' => ! empty($data['is_confidential']),
                ]);

                DocumentVersion::create([
                    'document_id' => $document->document_id,
                    'version_number' => 1,
                    'storage_key' => $storageKey,
                    'original_file_name' => $file->getClientOriginalName(),
                    'mime_type' => $canonicalMime,
                    'file_size_bytes' => $file->getSize(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
                    'is_current' => true,
                ]);

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storageKey);
            throw $e;
        }

        AuditLogService::log('DOCUMENT_UPLOAD', 'documents', $document->document_id, null, [
            'document_title' => $document->document_title,
            'auto_link_number' => $document->auto_link_number,
            'employee_id' => $employee->employee_id,
        ]);

        return $document;
    }

    /**
     * حفظ وتخزين الصورة الشخصية للموظف كوثيقة أرشيفية من نوع PHOTO
     */
    public static function storeEmployeePhoto(Employee $employee, UploadedFile $photo): Document
    {
        $canonicalMime = FileSignatureValidator::assertValidOrFail($photo, ['jpg', 'jpeg', 'png'], 'photo_file');

        $photoDocType = DocumentType::firstOrCreate(
            ['type_code' => 'PHOTO'],
            ['type_name_ar' => 'الصورة الشخصية الرسمية', 'applies_to' => 'employee', 'is_active' => true]
        );

        $pUuid = (string) Str::uuid();
        $ext = strtolower($photo->getClientOriginalExtension() ?: 'jpg');
        $pFolder = 'photos/'.self::resolveEmployeeFolderSegment($employee);
        $pFileName = $pUuid.'.'.$ext;
        $pStorageKey = $pFolder.'/'.$pFileName;

        $sha256 = self::computeUploadedChecksum($photo);
        EncryptionAtRestService::encryptUploadedFileToDisk($photo, 'local', $pStorageKey, 'document');

        try {
            return DB::transaction(function () use ($employee, $photoDocType, $pStorageKey, $photo, $canonicalMime, $sha256) {
                $docPhoto = Document::create([
                    'employee_id' => $employee->employee_id,
                    'document_type_id' => $photoDocType->document_type_id,
                    'document_title' => 'الصورة الشخصية الرسمية',
                    'auto_link_number' => $employee->employee_number,
                    'document_date' => now()->toDateString(),
                    'is_confidential' => false,
                ]);

                DocumentVersion::create([
                    'document_id' => $docPhoto->document_id,
                    'version_number' => 1,
                    'storage_key' => $pStorageKey,
                    'original_file_name' => $photo->getClientOriginalName(),
                    'mime_type' => $canonicalMime,
                    'file_size_bytes' => $photo->getSize(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
                    'is_current' => true,
                ]);

                return $docPhoto;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($pStorageKey);
            throw $e;
        }
    }

    /**
     * حفظ وتخزين وثيقة قرار إداري مرتبطة مباشرة بالقرار عبر decision_id
     */
    public static function storeDecisionDocument(EmployeeDecision $decision, UploadedFile $file): Document
    {
        $canonicalMime = FileSignatureValidator::assertValidOrFail($file, ['pdf', 'jpg', 'jpeg', 'png'], 'decision_file');

        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'DECISION_DOC'],
            ['type_name_ar' => 'قرار إداري رسمي', 'applies_to' => 'decision', 'is_active' => true]
        );

        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $folder = 'archives/decisions';
        $fileName = $uuid.'.'.$ext;
        $storageKey = $folder.'/'.$fileName;

        $sha256 = self::computeUploadedChecksum($file);
        EncryptionAtRestService::encryptUploadedFileToDisk($file, 'local', $storageKey, 'document');

        try {
            return DB::transaction(function () use ($decision, $docType, $storageKey, $file, $canonicalMime, $sha256) {
                $document = Document::create([
                    'employee_id' => $decision->employee_id,
                    'document_type_id' => $docType->document_type_id,
                    'decision_id' => $decision->decision_id,
                    'document_title' => 'وثيقة قرار إداري: '.$decision->decision_number,
                    'auto_link_number' => $decision->decision_number,
                    'document_date' => $decision->issue_date,
                    'is_confidential' => true,
                ]);

                DocumentVersion::create([
                    'document_id' => $document->document_id,
                    'version_number' => 1,
                    'storage_key' => $storageKey,
                    'original_file_name' => $file->getClientOriginalName(),
                    'mime_type' => $canonicalMime,
                    'file_size_bytes' => $file->getSize(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
                    'is_current' => true,
                ]);

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storageKey);
            throw $e;
        }
    }

    /**
     * ترقية وثيقة أرشيفية بإصدار جديد مع حساب البصمة وحماية المعاملة.
     */
    public static function storeNewVersion(
        Document $document,
        UploadedFile $file,
        string $auditAction = 'DOCUMENT_VERSION_UPGRADE'
    ): DocumentVersion {
        $canonicalMime = FileSignatureValidator::assertValidOrFail($file, ['pdf', 'jpg', 'jpeg', 'png'], 'document_file');

        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $employee = $document->employee;
        $sha256 = self::computeUploadedChecksum($file);

        $storedKey = null;

        try {
            $version = DB::transaction(function () use ($document, $employee, $file, $uuid, $ext, $sha256, $canonicalMime, &$storedKey) {
                DocumentVersion::where('document_id', $document->document_id)->update(['is_current' => false]);

                $nextVersionNum = (DocumentVersion::where('document_id', $document->document_id)->max('version_number') ?? 0) + 1;
                $folder = 'archives/'.self::resolveEmployeeFolderSegment($employee);
                $fileName = $uuid.'_v'.$nextVersionNum.'.'.$ext;
                $storedKey = $folder.'/'.$fileName;

                EncryptionAtRestService::encryptUploadedFileToDisk($file, 'local', $storedKey, 'document');

                return DocumentVersion::create([
                    'document_id' => $document->document_id,
                    'version_number' => $nextVersionNum,
                    'storage_key' => $storedKey,
                    'original_file_name' => $file->getClientOriginalName(),
                    'mime_type' => $canonicalMime,
                    'file_size_bytes' => $file->getSize(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
                    'is_current' => true,
                ]);
            });
        } catch (\Throwable $e) {
            if ($storedKey) {
                Storage::disk('local')->delete($storedKey);
            }
            throw $e;
        }

        AuditLogService::log($auditAction, 'documents', $document->document_id, null, [
            'version_number' => $version->version_number,
            'file_name' => $version->original_file_name,
            'checksum' => $version->checksum_sha256,
        ]);

        return $version;
    }

    /**
     * التحقق من المسار الفيزيائي الفعلي لإصدار الوثيقة على أقراص التخزين المحلية.
     */
    public static function resolvePhysicalPath(DocumentVersion $version): ?string
    {
        if (empty($version->storage_key) || ! self::isSafeRelativeStorageKey((string) $version->storage_key)) {
            return null;
        }

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($version->storage_key)) {
                return Storage::disk($disk)->path($version->storage_key);
            }
        }

        if (Storage::disk('local')->exists('public/'.$version->storage_key)) {
            return Storage::disk('local')->path('public/'.$version->storage_key);
        }

        return null;
    }

    /**
     * حذف آمن لملف فيزيائي من الأقراص فقط عند عدم مشاركة مساره مع إصدارات أخرى.
     */
    public static function deletePhysicalFileIfUnreferenced(?string $storageKey, ?string $exceptVersionId = null): void
    {
        if (empty($storageKey) || ! self::isSafeRelativeStorageKey($storageKey)) {
            return;
        }

        $stillReferenced = DocumentVersion::where('storage_key', $storageKey)
            ->when($exceptVersionId, fn ($q) => $q->where('document_version_id', '!=', $exceptVersionId))
            ->exists();

        if ($stillReferenced) {
            return;
        }

        Storage::disk('public')->delete($storageKey);
        Storage::disk('local')->delete($storageKey);
        Storage::disk('local')->delete('public/'.$storageKey);
    }

    /**
     * حذف آمن للوثيقة وإصداراتها الفيزيائية.
     */
    public static function deleteDocument(Document $doc): void
    {
        $doc->loadMissing('versions');

        foreach ($doc->versions as $version) {
            self::deletePhysicalFileIfUnreferenced($version->storage_key, $version->document_version_id);
        }

        $doc->versions()->delete();
        $doc->delete();

        AuditLogService::log('DOCUMENT_DELETE', 'documents', $doc->document_id, [
            'document_title' => $doc->document_title,
            'employee_id' => $doc->employee_id,
        ], null);
    }

    /**
     * تجميع كافة ملفات الأرشيف الفعلية للكادر في حزمة ZIP مؤقتة مع فهرس SHA-256.
     *
     * @return array{path: ?string, filename: string, count: int}
     */
    public static function buildEmployeeArchiveZip(Employee $employee, ?AppUser $user): array
    {
        $documents = $employee->documents()
            ->with(['documentType', 'currentVersion', 'versions'])
            ->orderBy('created_at')
            ->get()
            ->filter(function (Document $doc) use ($user) {
                if (! $doc->is_confidential) {
                    return true;
                }

                return ! $user || $user->canAccessConfidentialDocument($doc);
            });

        $filesToPack = [];
        $manifestLines = [
            'University Archiving System (UAS) — Employee Digital Archive Manifest',
            "Employee: {$employee->full_name_ar}",
            'Employee Number: '.($employee->employee_number ?? 'N/A'),
            'Generated At: '.now()->toDateTimeString(),
            str_repeat('=', 72),
        ];

        $counter = 1;
        foreach ($documents as $doc) {
            $version = $doc->currentVersion ?? $doc->versions->first();
            if (! $version) {
                continue;
            }

            $physicalPath = self::resolvePhysicalPath($version);
            if (! $physicalPath || ! file_exists($physicalPath)) {
                continue;
            }

            $rawName = $version->original_file_name ?: basename($physicalPath);
            $safeName = preg_replace('/[^\p{L}\p{N}\-_\.\(\) ]/u', '_', $rawName) ?: ('document_'.$counter.'.bin');
            $entryName = sprintf('%02d_%s', $counter, $safeName);

            $filesToPack[] = [
                'physical' => $physicalPath,
                'entry' => $entryName,
            ];

            $manifestLines[] = sprintf(
                '%02d. %s | Type: %s | Version: v%d | File: %s | SHA-256: %s',
                $counter,
                $doc->document_title,
                $doc->documentType?->type_name_ar ?? 'عام',
                (int) $version->version_number,
                $entryName,
                $version->checksum_sha256 ?? 'N/A'
            );

            $counter++;
        }

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '_', (string) ($employee->employee_number ?: $employee->employee_id));
        $downloadName = "archive_{$safeCode}_".now()->format('Ymd_His').'.zip';

        if (empty($filesToPack)) {
            return [
                'path' => null,
                'filename' => $downloadName,
                'count' => 0,
            ];
        }

        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }
        EncryptionAtRestService::cleanupExpiredTempFiles();

        $zipPath = $tmpDir.DIRECTORY_SEPARATOR.'emp_zip_'.Str::uuid().'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('تعذر إنشاء ملف الأرشيف المضغوط (ZIP).');
        }

        foreach ($filesToPack as $item) {
            $plainBytes = EncryptionAtRestService::decryptFileContents($item['physical'], 'document');
            $zip->addFromString($item['entry'], $plainBytes);
        }
        $zip->addFromString('INDEX_MANIFEST.txt', implode("\r\n", $manifestLines)."\r\n");
        $zip->close();

        return [
            'path' => $zipPath,
            'filename' => $downloadName,
            'count' => count($filesToPack),
        ];
    }

    private static function computeUploadedChecksum(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();
        $sha256 = ($realPath && file_exists($realPath)) ? hash_file('sha256', $realPath) : null;
        if (! $sha256 || $sha256 === 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855') {
            $sha256 = hash('sha256', $file->getContent());
        }

        return $sha256;
    }

    /**
     * استخراج اسم مجلد آمن وخالٍ من مسارات التنقل لموظف محدد.
     */
    private static function resolveEmployeeFolderSegment(?Employee $employee): string
    {
        if ($employee === null) {
            return 'general';
        }

        $empNum = trim((string) ($employee->employee_number ?? ''));
        if ($empNum !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $empNum)) {
            return $empNum;
        }

        $empId = trim((string) ($employee->employee_id ?? ''));
        if ($empId !== '' && Str::isUuid($empId)) {
            return $empId;
        }

        return 'general';
    }

    private static function isSafeRelativeStorageKey(string $storageKey): bool
    {
        if ($storageKey === '' || str_contains($storageKey, "\0") || str_contains($storageKey, '\\')) {
            return false;
        }

        if (str_starts_with($storageKey, '/') || str_contains($storageKey, '..')) {
            return false;
        }

        return true;
    }
}
