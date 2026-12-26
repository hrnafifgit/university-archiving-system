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
    private const MAX_ARCHIVE_ZIP_FILES = 200;

    private const MAX_ARCHIVE_ZIP_BYTES = 262144000; // 250 MB

    public static function diskName(): string
    {
        return 'local';
    }

    /**
     * التحقق من ارتباط القرار الإداري بكادر محدد سواءً مباشرة أو عبر جدول أعضاء القرارات (M:N).
     */
    public static function decisionBelongsToEmployee(string $decisionId, string $employeeId): bool
    {
        return EmployeeDecision::where('decision_id', $decisionId)
            ->whereHas('employees', fn ($eq) => $eq->where('employees.employee_id', $employeeId))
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
                ['type_name_ar' => 'وثيقة رسمية عامة'],
                ['applies_to' => 'employee']
            )->document_type_id;

        $docTitle = $data['document_title'] ?? 'وثيقة رسمية مؤرشفة';

        EncryptionAtRestService::encryptUploadedFileToDisk($file, 'local', $storageKey, 'document');

        try {
            $document = DB::transaction(function () use ($employee, $docTypeId, $data, $docTitle, $storageKey, $file, $sha256) {
                $document = Document::create([
                    'employee_id' => $employee->employee_id,
                    'document_type_id' => $docTypeId,
                    'qualification_id' => $data['qualification_id'] ?? null,
                    'decision_id' => $data['decision_id'] ?? null,
                    'contract_id' => $data['contract_id'] ?? null,
                    'document_title' => $docTitle,
                    'document_date' => $data['document_date'] ?? now()->toDateString(),
                    'is_confidential' => ! empty($data['is_confidential']),
                ]);

                DocumentVersion::create([
                    'document_id' => $document->document_id,
                    'version_number' => 1,
                    'storage_key' => $storageKey,
                    'original_file_name' => $file->getClientOriginalName(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
                ]);

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storageKey);
            throw $e;
        }

        AuditLogService::log('DOCUMENT_UPLOAD', 'documents', $document->document_id, null, [
            'document_title' => $document->document_title,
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
            ['type_name_ar' => 'الصورة الشخصية الرسمية'],
            ['applies_to' => 'employee']
        );

        $pUuid = (string) Str::uuid();
        $ext = strtolower($photo->getClientOriginalExtension() ?: 'jpg');
        $pFolder = 'photos/'.self::resolveEmployeeFolderSegment($employee);
        $pFileName = $pUuid.'.'.$ext;
        $pStorageKey = $pFolder.'/'.$pFileName;

        $sha256 = self::computeUploadedChecksum($photo);
        EncryptionAtRestService::encryptUploadedFileToDisk($photo, 'local', $pStorageKey, 'document');

        try {
            return DB::transaction(function () use ($employee, $photoDocType, $pStorageKey, $photo, $sha256) {
                Document::where('employee_id', $employee->employee_id)
                    ->where('document_type_id', $photoDocType->document_type_id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                $docPhoto = Document::create([
                    'employee_id' => $employee->employee_id,
                    'document_type_id' => $photoDocType->document_type_id,
                    'document_title' => 'الصورة الشخصية الرسمية',
                    'document_date' => now()->toDateString(),
                    'is_confidential' => false,
                ]);

                DocumentVersion::create([
                    'document_id' => $docPhoto->document_id,
                    'version_number' => 1,
                    'storage_key' => $pStorageKey,
                    'original_file_name' => $photo->getClientOriginalName(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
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
            ['type_name_ar' => 'قرار إداري رسمي'],
            ['applies_to' => 'decision']
        );

        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $folder = 'archives/decisions';
        $fileName = $uuid.'.'.$ext;
        $storageKey = $folder.'/'.$fileName;

        $sha256 = self::computeUploadedChecksum($file);
        EncryptionAtRestService::encryptUploadedFileToDisk($file, 'local', $storageKey, 'document');

        try {
            return DB::transaction(function () use ($decision, $docType, $storageKey, $file, $sha256) {
                $primaryEmployeeId = $decision->employees()->orderByPivot('is_primary', 'desc')->value('employees.employee_id');
                $document = Document::create([
                    'employee_id' => $primaryEmployeeId,
                    'document_type_id' => $docType->document_type_id,
                    'decision_id' => $decision->decision_id,
                    'document_title' => 'وثيقة قرار إداري: '.$decision->decision_number,
                    'document_date' => $decision->issue_date,
                    'is_confidential' => true,
                ]);

                DocumentVersion::create([
                    'document_id' => $document->document_id,
                    'version_number' => 1,
                    'storage_key' => $storageKey,
                    'original_file_name' => $file->getClientOriginalName(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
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
            $version = DB::transaction(function () use ($document, $employee, $file, $uuid, $ext, $sha256, &$storedKey) {
                // Serialize version creation for this document so concurrent uploads cannot choose the same number.
                $lockedDocument = Document::query()
                    ->whereKey($document->document_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $nextVersionNum = (DocumentVersion::where('document_id', $lockedDocument->document_id)->max('version_number') ?? 0) + 1;
                $folder = 'archives/'.self::resolveEmployeeFolderSegment($employee);
                $fileName = $uuid.'_v'.$nextVersionNum.'.'.$ext;
                $storedKey = $folder.'/'.$fileName;

                EncryptionAtRestService::encryptUploadedFileToDisk($file, 'local', $storedKey, 'document');

                return DocumentVersion::create([
                    'document_id' => $document->document_id,
                    'version_number' => $nextVersionNum,
                    'storage_key' => $storedKey,
                    'original_file_name' => $file->getClientOriginalName(),
                    'checksum_sha256' => $sha256,
                    'uploaded_at' => now(),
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

        if (Storage::disk('local')->exists($version->storage_key)) {
            return Storage::disk('local')->path($version->storage_key);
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
            ->orderBy('document_date')
            ->get()
            ->filter(function (Document $doc) use ($user) {
                if (! $doc->is_confidential) {
                    return true;
                }

                return $user && $user->canAccessConfidentialDocument($doc);
            });

        $filesToPack = [];
        $totalPackedBytes = 0;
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

            if (count($filesToPack) >= self::MAX_ARCHIVE_ZIP_FILES) {
                throw new \RuntimeException('يتجاوز عدد الوثائق الحد الأقصى المسموح لضغط حزمة واحدة (200 ملف).');
            }

            $fileBytes = (int) (@filesize($physicalPath) ?: 0);
            $totalPackedBytes += $fileBytes;
            if ($totalPackedBytes > self::MAX_ARCHIVE_ZIP_BYTES) {
                throw new \RuntimeException('يتجاوز الحجم الإجمالي للوثائق الحد الأقصى المسموح لتنزيل حزمة واحدة (250 MB).');
            }

            $rawName = $version->original_file_name ?: basename($physicalPath);
            $safeName = preg_replace('/[^\p{L}\p{N}\-_\.\(\) ]/u', '_', $rawName) ?: ('document_'.$counter.'.bin');
            $entryName = sprintf('%02d_%s', $counter, $safeName);

            $filesToPack[] = [
                'physical' => $physicalPath,
                'entry' => $entryName,
                'checksum' => $version->checksum_sha256,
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
            mkdir($tmpDir, 0700, true);
        }
        EncryptionAtRestService::cleanupExpiredTempFiles();

        $zipPath = $tmpDir.DIRECTORY_SEPARATOR.'emp_zip_'.Str::uuid().'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('تعذر إنشاء ملف الأرشيف المضغوط (ZIP).');
        }

        $tempDecryptedFiles = [];
        try {
            foreach ($filesToPack as $item) {
                $tempDecrypted = EncryptionAtRestService::decryptToTempFile($item['physical'], 'document', $item['checksum']);
                $tempDecryptedFiles[] = $tempDecrypted;
                $zip->addFile($tempDecrypted, $item['entry']);
            }
            $zip->addFromString('INDEX_MANIFEST.txt', implode("\r\n", $manifestLines)."\r\n");
            $zip->close();
            @chmod($zipPath, 0600);
        } finally {
            foreach ($tempDecryptedFiles as $tempFile) {
                if (is_string($tempFile) && file_exists($tempFile)) {
                    @unlink($tempFile);
                }
            }
        }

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

    /**
     * حفظ ملف وثيقة مؤقتاً في مسار انتظار سير العمل لحين الاعتماد النهائي.
     *
     * @return array{storage_key: string, original_file_name: string, mime_type: string, file_size_bytes: int, checksum_sha256: string}
     */
    public static function stagePendingWorkflowDocument(?Employee $employee, UploadedFile $file, array $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'], string $inputName = 'document_file'): array
    {
        $canonicalMime = FileSignatureValidator::assertValidOrFail($file, $allowedExtensions, $inputName);

        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $folder = 'pending_workflow_docs/'.self::resolveEmployeeFolderSegment($employee);
        $storageKey = $folder.'/'.$uuid.'.'.$ext;
        $sha256 = self::computeUploadedChecksum($file);

        EncryptionAtRestService::encryptUploadedFileToDisk($file, 'local', $storageKey, 'document');

        return [
            'storage_key' => $storageKey,
            'original_file_name' => $file->getClientOriginalName(),
            'mime_type' => $canonicalMime,
            'file_size_bytes' => (int) $file->getSize(),
            'checksum_sha256' => $sha256,
        ];
    }

    /**
     * ترحيل وثيقة مرفوعة مؤقتاً إلى المستودع الرقمي الرسمي بعد اعتماد طلب الأرشفة.
     *
     * @param  array<string, mixed>  $stagedMeta
     * @param  array<string, mixed>  $docFields
     */
    public static function promoteStagedDocument(Employee $employee, array $stagedMeta, array $docFields): Document
    {
        $stagedKey = (string) ($stagedMeta['storage_key'] ?? '');
        if (! self::isSafeRelativeStorageKey($stagedKey) || ! str_starts_with($stagedKey, 'pending_workflow_docs/') || ! Storage::disk('local')->exists($stagedKey)) {
            throw new \RuntimeException('تعذر العثور على الملف المؤقت للوثيقة المطلوب أرشفتها.');
        }

        $ext = strtolower(pathinfo($stagedKey, PATHINFO_EXTENSION) ?: 'pdf');
        $targetKey = 'archives/'.self::resolveEmployeeFolderSegment($employee).'/'.Str::uuid().'.'.$ext;

        $docTypeId = $docFields['document_type_id']
            ?? DocumentType::first()?->document_type_id
            ?? DocumentType::firstOrCreate(
                ['type_name_ar' => 'وثيقة رسمية عامة'],
                ['applies_to' => 'employee']
            )->document_type_id;

        Storage::disk('local')->move($stagedKey, $targetKey);

        try {
            $document = DB::transaction(function () use ($employee, $docTypeId, $docFields, $targetKey, $stagedMeta) {
                $document = Document::create([
                    'employee_id' => $employee->employee_id,
                    'document_type_id' => $docTypeId,
                    'qualification_id' => ! empty($docFields['qualification_id']) ? $docFields['qualification_id'] : null,
                    'decision_id' => ! empty($docFields['decision_id']) ? $docFields['decision_id'] : null,
                    'contract_id' => ! empty($docFields['contract_id']) ? $docFields['contract_id'] : null,
                    'document_title' => $docFields['document_title'] ?? 'وثيقة رسمية مؤرشفة',
                    'document_date' => $docFields['document_date'] ?? now()->toDateString(),
                    'is_confidential' => ! empty($docFields['is_confidential']),
                ]);

                DocumentVersion::create([
                    'document_id' => $document->document_id,
                    'version_number' => 1,
                    'storage_key' => $targetKey,
                    'original_file_name' => (string) ($stagedMeta['original_file_name'] ?? basename($targetKey)),
                    'checksum_sha256' => (string) ($stagedMeta['checksum_sha256'] ?? ''),
                    'uploaded_at' => now(),
                ]);

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->move($targetKey, $stagedKey);
            throw $e;
        }

        AuditLogService::log('DOCUMENT_UPLOAD', 'documents', $document->document_id, null, [
            'document_title' => $document->document_title,
            'employee_id' => $employee->employee_id,
        ]);

        return $document;
    }

    public static function promoteStagedVersion(Document $document, array $stagedMeta): DocumentVersion
    {
        $stagedKey = (string) ($stagedMeta['storage_key'] ?? '');
        if (! self::isSafeRelativeStorageKey($stagedKey) || ! str_starts_with($stagedKey, 'pending_workflow_docs/') || ! Storage::disk('local')->exists($stagedKey)) {
            throw new \RuntimeException('تعذر العثور على الملف المؤقت للإصدار الجديد المطلوب اعتماده.');
        }

        $ext = strtolower(pathinfo($stagedKey, PATHINFO_EXTENSION) ?: 'pdf');
        $targetKey = null;
        $moved = false;

        try {
            $version = DB::transaction(function () use ($document, $stagedMeta, $stagedKey, $ext, &$targetKey, &$moved) {
                $lockedDocument = Document::query()
                    ->whereKey($document->document_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $nextVersionNum = (DocumentVersion::where('document_id', $lockedDocument->document_id)->max('version_number') ?? 0) + 1;
                $targetKey = 'archives/'.self::resolveEmployeeFolderSegment($lockedDocument->employee).'/'.Str::uuid().'_v'.$nextVersionNum.'.'.$ext;

                Storage::disk('local')->move($stagedKey, $targetKey);
                $moved = true;

                return DocumentVersion::create([
                    'document_id' => $lockedDocument->document_id,
                    'version_number' => $nextVersionNum,
                    'storage_key' => $targetKey,
                    'original_file_name' => (string) ($stagedMeta['original_file_name'] ?? basename($targetKey)),
                    'checksum_sha256' => (string) ($stagedMeta['checksum_sha256'] ?? ''),
                    'uploaded_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            if ($moved && $targetKey) {
                Storage::disk('local')->move($targetKey, $stagedKey);
            }
            throw $e;
        }

        AuditLogService::log('DOCUMENT_VERSION_UPGRADE', 'documents', $document->document_id, null, [
            'version_number' => $version->version_number,
            'file_name' => $version->original_file_name,
            'checksum' => $version->checksum_sha256,
        ]);

        return $version;
    }

    public static function promoteStagedPhoto(Employee $employee, array $stagedMeta): Document
    {
        $stagedKey = (string) ($stagedMeta['storage_key'] ?? '');
        if (! self::isSafeRelativeStorageKey($stagedKey) || ! str_starts_with($stagedKey, 'pending_workflow_docs/') || ! Storage::disk('local')->exists($stagedKey)) {
            throw new \RuntimeException('تعذر العثور على الصورة المؤقتة.');
        }

        $ext = strtolower(pathinfo($stagedKey, PATHINFO_EXTENSION) ?: 'jpg');
        $targetKey = 'photos/'.self::resolveEmployeeFolderSegment($employee).'/'.Str::uuid().'.'.$ext;

        $photoDocType = DocumentType::firstOrCreate(
            ['type_name_ar' => 'الصورة الشخصية الرسمية'],
            ['applies_to' => 'employee']
        );

        Storage::disk('local')->move($stagedKey, $targetKey);

        try {
            return DB::transaction(function () use ($employee, $photoDocType, $targetKey, $stagedMeta) {
                Document::where('employee_id', $employee->employee_id)
                    ->where('document_type_id', $photoDocType->document_type_id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                $docPhoto = Document::create([
                    'employee_id' => $employee->employee_id,
                    'document_type_id' => $photoDocType->document_type_id,
                    'document_title' => 'الصورة الشخصية الرسمية',
                    'document_date' => now()->toDateString(),
                    'is_confidential' => false,
                ]);

                DocumentVersion::create([
                    'document_id' => $docPhoto->document_id,
                    'version_number' => 1,
                    'storage_key' => $targetKey,
                    'original_file_name' => (string) ($stagedMeta['original_file_name'] ?? basename($targetKey)),
                    'checksum_sha256' => (string) ($stagedMeta['checksum_sha256'] ?? ''),
                    'uploaded_at' => now(),
                ]);

                return $docPhoto;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->move($targetKey, $stagedKey);
            throw $e;
        }
    }

    public static function deleteStagedWorkflowDocument(?array $stagedMeta): void
    {
        $stagedKey = (string) ($stagedMeta['storage_key'] ?? '');
        if ($stagedKey !== '' && self::isSafeRelativeStorageKey($stagedKey) && str_starts_with($stagedKey, 'pending_workflow_docs/')) {
            Storage::disk('local')->delete($stagedKey);
        }
    }

    /**
     * فك تشفير وقراءة ملف وثيقة مؤقتة أثناء مراجعته في دورة الاعتماد.
     *
     * @param  array<string, mixed>  $stagedMeta
     * @return array{bytes: string, mime: string, file_name: string}|null
     */
    public static function decryptStagedWorkflowDocument(array $stagedMeta): ?array
    {
        $stagedKey = (string) ($stagedMeta['storage_key'] ?? '');
        if ($stagedKey === '' || ! self::isSafeRelativeStorageKey($stagedKey) || ! str_starts_with($stagedKey, 'pending_workflow_docs/')) {
            return null;
        }
        if (! Storage::disk('local')->exists($stagedKey)) {
            return null;
        }

        $path = Storage::disk('local')->path($stagedKey);
        $bytes = EncryptionAtRestService::decryptFileContents(
            $path,
            'document',
            isset($stagedMeta['checksum_sha256']) ? (string) $stagedMeta['checksum_sha256'] : null
        );

        return [
            'bytes' => $bytes,
            'mime' => (string) ($stagedMeta['mime_type'] ?? 'application/pdf'),
            'file_name' => (string) ($stagedMeta['original_file_name'] ?? basename($stagedKey)),
        ];
    }

    public static function sanitizeDownloadFilename(?string $name, string $fallback = 'document'): string
    {
        $clean = basename(str_replace('\\', '/', (string) ($name ?: $fallback)));
        $clean = preg_replace('/[\r\n\x00"]/', '_', $clean);

        return ($clean !== null && $clean !== '') ? $clean : $fallback;
    }

    public static function isSafeRelativeStorageKey(string $storageKey): bool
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
