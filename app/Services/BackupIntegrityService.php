<?php

namespace App\Services;

use App\Models\DocumentVersion;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * خدمة النسخ الاحتياطي الشامل (قاعدة البيانات + كافة ملفات التخزين + الإعدادات غير السرية + بيانات AI الاختيارية)
 * وفحص سلامة الوثائق والبصمة الرقمية SHA-256.
 */
class BackupIntegrityService
{
    public const BACKUP_SCHEMA_VERSION = 2;

    public const BACKUP_FILENAME_REGEX = '/^uas_backup_(?:\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}_[a-z0-9-]+_(?:sql|json)|\d{8}_\d{6})(?:_[a-zA-Z0-9]+)?\.zip$/';

    private const SNAPSHOT_EXCLUDED_TABLES = ['sessions', 'cache', 'cache_locks'];

    private const MAX_RESTORE_ENTRIES = 50000;

    private const MAX_RESTORE_ENTRY_BYTES = 536870912; // 512 MB

    private const MAX_RESTORE_TOTAL_BYTES = 4294967296; // 4 GB

    private const DANGEROUS_RESTORE_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'exe', 'dll', 'com', 'bat', 'cmd', 'sh', 'bash', 'ps1', 'vbs',
        'js', 'mjs', 'cjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz',
        'jsp', 'asp', 'aspx', 'cgi', 'pl', 'py', 'rb', 'htaccess', 'htpasswd',
        'user', 'ini', 'env', 'jar', 'swf', 'hta', 'lnk', 'scr',
    ];

    private const PUBLIC_RESTORE_ALLOWED_EXTENSIONS = [
        'pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'ico', 'txt', 'woff', 'woff2', 'ttf', 'eot', 'css',
    ];

    /**
     * خريطة مجلدات التخزين والأصول داخل حزمة v2 (ZIP prefix => مسار مطلق على القرص).
     *
     * @return array<string, string>
     */
    public function storageDirectoryMap(): array
    {
        return [
            'storage/private_archives' => storage_path('app/private/archives'),
            'storage/private_photos' => storage_path('app/private/photos'),
            'storage/pending_workflow_docs' => storage_path('app/private/pending_workflow_docs'),
            'storage/private_alerts' => storage_path('app/private/alerts'),
            'storage/private_imports' => storage_path('app/private/imports'),
            'storage/public_archives' => storage_path('app/public/archives'),
            'storage/public_photos' => storage_path('app/public/photos'),
            'assets/public_images' => public_path('images'),
        ];
    }

    /**
     * خريطة التوافق مع حزم النسخ القديمة (v1).
     *
     * @return array<string, string>
     */
    public function legacyDirectoryMap(): array
    {
        return [
            'storage_archives' => storage_path('app/private/archives'),
            'storage_photos' => storage_path('app/private/photos'),
            'storage_photos_legacy' => storage_path('app/public/photos'),
        ];
    }

    /**
     * إنشاء نسخة احتياطية كاملة في مجلد storage/app/private/backups وحساب SHA-256 وHMAC.
     *
     * @return array<string, mixed>
     */
    public function createBackup(
        bool $includeArchives = true,
        string $actorName = 'system',
        bool $includeAi = true,
        bool $includeSettings = true,
        bool $strictPgDump = false
    ): array {
        $backupDir = $this->backupDirectory();
        if (! is_dir($backupDir)) {
            mkdir($backupDir, 0700, true);
        }

        $capturedAt = now();
        $tmpDir = storage_path('app/private/tmp/bkp_'.Str::uuid());
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0700, true);
        }
        $tmpZipPath = $tmpDir.DIRECTORY_SEPARATOR.'pending_backup.zip';

        $warnings = [];
        $sections = [];
        $checksumEntries = [];

        try {
            $dbDumpInfo = $this->dumpDatabase($tmpDir, $strictPgDump, $warnings);
            $dbMeta = $this->collectDatabaseMetadata();
            $zipFilename = $this->buildStandardBackupFilename(
                $capturedAt,
                $includeArchives,
                $includeAi,
                $dbDumpInfo['method'],
                $backupDir
            );
            $zipPath = $backupDir.DIRECTORY_SEPARATOR.$zipFilename;
            $dbMetaPath = $tmpDir.DIRECTORY_SEPARATOR.'db_meta.json';
            file_put_contents($dbMetaPath, json_encode($dbMeta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

            $zip = new ZipArchive;
            if ($zip->open($tmpZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('تعذر فتح حزمة النسخ الاحتياطي (ZIP).');
            }

            $addFileWithChecksum = static function (string $realPath, string $entryName) use ($zip, &$checksumEntries): int {
                $zip->addFile($realPath, $entryName);
                $hash = @hash_file('sha256', $realPath);
                if (is_string($hash) && $hash !== '') {
                    $checksumEntries[$entryName] = $hash;
                }

                return is_file($realPath) ? (int) (filesize($realPath) ?: 0) : 0;
            };

            $addStringWithChecksum = static function (string $content, string $entryName) use ($zip, &$checksumEntries): int {
                $zip->addFromString($entryName, $content);
                $checksumEntries[$entryName] = hash('sha256', $content);

                return strlen($content);
            };

            // 1. قاعدة البيانات + وصفها المعماري
            $dbEntry = 'database/'.$dbDumpInfo['entry'];
            $dbBytes = $addFileWithChecksum($dbDumpInfo['path'], $dbEntry);
            $dbBytes += $addFileWithChecksum($dbMetaPath, 'database/db_meta.json');
            $sections['database'] = [
                'method' => $dbDumpInfo['method'],
                'entry' => $dbEntry,
                'files_count' => 2,
                'bytes' => $dbBytes,
                'tables_count' => $dbMeta['tables_count'] ?? 0,
                'views_count' => $dbMeta['views_count'] ?? 0,
                'functions_count' => $dbMeta['functions_count'] ?? 0,
                'triggers_count' => $dbMeta['triggers_count'] ?? 0,
            ];

            // 2. ملفات التخزين (الوثائق + الصور + المرفقات قيد الاعتماد + التنبيهات + الاستيراد + الأصول)
            $archiveFilesCount = 0;
            $archiveBytes = 0;
            if ($includeArchives) {
                foreach ($this->storageDirectoryMap() as $zipPrefix => $sourceDir) {
                    $packed = $this->packDirectoryIntoZip($zip, $sourceDir, $zipPrefix, $checksumEntries);
                    $archiveFilesCount += $packed['count'];
                    $archiveBytes += $packed['bytes'];
                    $sectionKey = str_replace('/', '_', $zipPrefix);
                    $sections[$sectionKey] = [
                        'files_count' => $packed['count'],
                        'bytes' => $packed['bytes'],
                    ];
                }
            }

            // 3. الإعدادات غير السرية ومعلومات البيئة وبصمة مفتاح التشفير (بدون .env أو APP_KEY صريح)
            $settingsFilesCount = 0;
            if ($includeSettings) {
                $systemInfoJson = (string) json_encode($this->buildSystemInfoSnapshot(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                $configSnapJson = (string) json_encode($this->buildSafeConfigSnapshot(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                $settingsBytes = $addStringWithChecksum($systemInfoJson, 'settings/system_info.json');
                $settingsBytes += $addStringWithChecksum($configSnapJson, 'settings/config_snapshot.json');
                $settingsFilesCount = 2;
                $sections['settings'] = [
                    'files_count' => $settingsFilesCount,
                    'bytes' => $settingsBytes,
                ];
            }

            // 4. بيانات خدمة الذكاء الاصطناعي (اختيارية — عبر SQLite VACUUM INTO دون نسخ .wal/.shm/.log)
            $aiFilesCount = 0;
            $aiBytes = 0;
            if ($includeAi) {
                $aiPacked = $this->packAiServiceData($zip, $tmpDir, $checksumEntries, $warnings);
                $aiFilesCount = $aiPacked['files_count'];
                $aiBytes = $aiPacked['bytes'];
                $sections['ai'] = [
                    'files_count' => $aiFilesCount,
                    'bytes' => $aiBytes,
                    'sqlite_count' => $aiPacked['sqlite_count'],
                    'rag_count' => $aiPacked['rag_count'],
                ];
            }

            $keyFingerprint = EncryptionAtRestService::keyFingerprint();

            $manifest = [
                'schema_version' => self::BACKUP_SCHEMA_VERSION,
                'app_name' => (string) config('app.name', 'UAS'),
                'created_at' => $capturedAt->toIso8601String(),
                'timezone' => (string) config('app.timezone', 'Asia/Aden'),
                'created_by' => $actorName,
                'db_connection' => config('database.default'),
                'db_dump_method' => $dbDumpInfo['method'],
                'db_dump_entry' => $dbEntry,
                'key_fingerprint' => $keyFingerprint,
                'include_archives' => $includeArchives,
                'include_settings' => $includeSettings,
                'include_ai' => $includeAi,
                'archived_files_count' => $archiveFilesCount,
                'archived_bytes' => $archiveBytes,
                'settings_files_count' => $settingsFilesCount,
                'ai_files_count' => $aiFilesCount,
                'ai_bytes' => $aiBytes,
                'total_inner_files' => count($checksumEntries) + 2,
                'is_complete' => $dbDumpInfo['method'] === 'pg_dump_sql' && $includeArchives && $includeSettings,
                'sections' => $sections,
                'warnings' => $warnings,
                'db_summary' => [
                    'tables_count' => $dbMeta['tables_count'] ?? 0,
                    'views_count' => $dbMeta['views_count'] ?? 0,
                    'functions_count' => $dbMeta['functions_count'] ?? 0,
                    'triggers_count' => $dbMeta['triggers_count'] ?? 0,
                    'extensions' => $dbMeta['extensions'] ?? [],
                ],
            ];

            $manifestJson = (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $addStringWithChecksum($manifestJson, 'manifest.json');

            ksort($checksumEntries);
            $checksumLines = [];
            foreach ($checksumEntries as $entryName => $entryHash) {
                $checksumLines[] = "{$entryHash}  {$entryName}";
            }
            $zip->addFromString('checksums.sha256', implode("\n", $checksumLines)."\n");
            $zip->close();

            EncryptionAtRestService::encryptFileInPlace($tmpZipPath, 'backup');
            if (! @rename($tmpZipPath, $zipPath)) {
                copy($tmpZipPath, $zipPath);
                @unlink($tmpZipPath);
            }

            $sha256 = (string) hash_file('sha256', $zipPath);
            $hmacSha256 = EncryptionAtRestService::computeFileHmac($zipPath, 'backup');
            $sizeBytes = (int) (filesize($zipPath) ?: 0);

            $meta = array_merge($manifest, [
                'filename' => $zipFilename,
                'size_bytes' => $sizeBytes,
                'sha256' => $sha256,
                'hmac_sha256' => $hmacSha256,
                'encrypted' => true,
                'cipher' => EncryptionAtRestService::CIPHER_NAME,
            ]);

            file_put_contents(
                $zipPath.'.meta.json',
                json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                LOCK_EX
            );
            @chmod($zipPath.'.meta.json', 0600);

            AuditLogService::log('SYSTEM_BACKUP_CREATE', 'system_backups', null, null, [
                'filename' => $zipFilename,
                'schema_version' => self::BACKUP_SCHEMA_VERSION,
                'size_bytes' => $sizeBytes,
                'sha256' => $sha256,
                'method' => $dbDumpInfo['method'],
                'key_fingerprint' => $keyFingerprint,
                'archived_files_count' => $archiveFilesCount,
                'ai_files_count' => $aiFilesCount,
                'warnings_count' => count($warnings),
            ]);

            OperationalAlertService::clearSnapshotCache();

            return $meta;
        } finally {
            $this->cleanupTempDirectory($tmpDir);
        }
    }

    /**
     * حذف النسخ الأقدم مع الإبقاء على أحدث N نسخة احتياطية.
     */
    public function pruneOldBackups(int $keep = 14): int
    {
        $backups = $this->listBackups();
        if (count($backups) <= $keep) {
            return 0;
        }

        $deleted = 0;
        foreach (array_slice($backups, $keep) as $old) {
            $this->deleteBackup($old['filename']);
            $deleted++;
        }

        return $deleted;
    }

    /**
     * سرد جميع النسخ الاحتياطية المتوفرة مرتبة من الأحدث للأقدم.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listBackups(): array
    {
        $dir = $this->backupDirectory();
        if (! is_dir($dir)) {
            return [];
        }

        $files = glob($dir.DIRECTORY_SEPARATOR.'uas_backup_*.zip') ?: [];
        $items = [];

        foreach ($files as $path) {
            $name = basename($path);
            if (! preg_match(self::BACKUP_FILENAME_REGEX, $name)) {
                continue;
            }

            $metaPath = $path.'.meta.json';
            $meta = file_exists($metaPath)
                ? (json_decode(file_get_contents($metaPath) ?: '{}', true) ?: [])
                : [];

            $mtime = filemtime($path) ?: time();
            $method = (string) ($meta['db_dump_method'] ?? 'unknown');
            $includeArchives = (bool) ($meta['include_archives'] ?? true);
            $includeSettings = (bool) ($meta['include_settings'] ?? false);
            $includeAi = (bool) ($meta['include_ai'] ?? false);
            $schemaVersion = (int) ($meta['schema_version'] ?? 1);

            $items[] = [
                'filename' => $name,
                'schema_version' => $schemaVersion,
                'size_bytes' => $meta['size_bytes'] ?? (filesize($path) ?: 0),
                'sha256' => $meta['sha256'] ?? hash_file('sha256', $path),
                'db_dump_method' => $method,
                'key_fingerprint' => $meta['key_fingerprint'] ?? null,
                'include_archives' => $includeArchives,
                'include_settings' => $includeSettings,
                'include_ai' => $includeAi,
                'archived_files_count' => (int) ($meta['archived_files_count'] ?? 0),
                'ai_files_count' => (int) ($meta['ai_files_count'] ?? 0),
                'is_complete' => (bool) ($meta['is_complete'] ?? ($method === 'pg_dump_sql' && $includeArchives && $schemaVersion >= 2)),
                'sections' => is_array($meta['sections'] ?? null) ? $meta['sections'] : [],
                'warnings' => is_array($meta['warnings'] ?? null) ? $meta['warnings'] : [],
                'db_summary' => is_array($meta['db_summary'] ?? null) ? $meta['db_summary'] : [],
                'created_by' => $meta['created_by'] ?? 'system',
                'created_at' => $meta['created_at'] ?? Carbon::createFromTimestamp($mtime)->toIso8601String(),
                'timestamp' => $mtime,
            ];
        }

        usort($items, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        return $items;
    }

    public function resolveSafeBackupPath(string $filename): string
    {
        $base = basename($filename);
        if (! preg_match(self::BACKUP_FILENAME_REGEX, $base)) {
            abort(404, 'ملف النسخة الاحتياطية غير صالح.');
        }

        $full = $this->backupDirectory().DIRECTORY_SEPARATOR.$base;
        if (! file_exists($full)) {
            abort(404, 'النسخة الاحتياطية غير موجودة.');
        }

        return $full;
    }

    /**
     * التحقق من سلامة النسخة الاحتياطية (تطابق بصمة SHA-256 و HMAC وفحص ZIP الداخلي وبصمات checksums.sha256 وتوافق مفتاح التشفير).
     *
     * @return array<string, mixed>
     */
    public function verifyBackupChecksum(string $filename): array
    {
        $path = $this->resolveSafeBackupPath($filename);
        $metaPath = $path.'.meta.json';
        $metaValid = is_file($metaPath) && is_readable($metaPath);
        $meta = $metaValid ? json_decode(file_get_contents($metaPath) ?: '', true) : null;
        if (! is_array($meta)) {
            $meta = [];
            $metaValid = false;
        }

        $actualSha = (string) hash_file('sha256', $path);
        $expectedSha = ($metaValid && is_string($meta['sha256'] ?? null) && $meta['sha256'] !== '')
            ? $meta['sha256']
            : null;
        $checksumMatch = $expectedSha !== null
            ? hash_equals(strtolower($expectedSha), strtolower($actualSha))
            : false;

        $expectedHmac = ($metaValid && is_string($meta['hmac_sha256'] ?? null) && $meta['hmac_sha256'] !== '')
            ? $meta['hmac_sha256']
            : null;
        $hmacMatch = $expectedHmac !== null
            ? EncryptionAtRestService::verifyFileHmac($path, $expectedHmac, 'backup')
            : false;

        $zipPathToCheck = $path;
        $tempDecrypted = null;
        $decryptOk = EncryptionAtRestService::isEncryptedFile($path);
        $zipIntact = false;
        $innerChecksumsMatch = true;
        $innerChecksumsPresent = false;
        $innerMismatches = [];
        $keyFingerprintMatch = null;
        $manifest = null;

        try {
            if ($decryptOk) {
                try {
                    $tempDecrypted = EncryptionAtRestService::decryptToTempFile($path, 'backup');
                    $zipPathToCheck = $tempDecrypted;
                } catch (\Throwable) {
                    $decryptOk = false;
                }
            }

            if ($decryptOk) {
                $zip = new ZipArchive;
                $zipIntact = $zip->open($zipPathToCheck, ZipArchive::CHECKCONS) === true;
                if ($zipIntact) {
                    $rawManifest = $zip->getFromName('manifest.json');
                    if (is_string($rawManifest) && $rawManifest !== '') {
                        $decodedManifest = json_decode($rawManifest, true);
                        if (is_array($decodedManifest)) {
                            $manifest = $decodedManifest;
                        }
                    }

                    if (is_array($manifest) && ! empty($manifest['key_fingerprint'])) {
                        $keyFingerprintMatch = EncryptionAtRestService::matchesKeyFingerprint((string) $manifest['key_fingerprint']);
                    }

                    $rawChecksums = $zip->getFromName('checksums.sha256');
                    if (is_string($rawChecksums) && trim($rawChecksums) !== '') {
                        $innerChecksumsPresent = true;
                        $lines = preg_split('/\r?\n/', trim($rawChecksums)) ?: [];
                        foreach ($lines as $line) {
                            if (! preg_match('/^([a-fA-F0-9]{64})\s{2}(.+)$/', $line, $m)) {
                                continue;
                            }
                            $expectedEntryHash = strtolower($m[1]);
                            $entryName = $m[2];
                            $stream = $zip->getStream($entryName);
                            if ($stream === false) {
                                $innerChecksumsMatch = false;
                                $innerMismatches[] = "missing:{$entryName}";

                                continue;
                            }
                            $ctx = hash_init('sha256');
                            hash_update_stream($ctx, $stream);
                            fclose($stream);
                            $actualEntryHash = hash_final($ctx);
                            if (! hash_equals($expectedEntryHash, $actualEntryHash)) {
                                $innerChecksumsMatch = false;
                                $innerMismatches[] = "mismatch:{$entryName}";
                            }
                        }
                    }

                    $zip->close();
                }
            }
        } finally {
            if ($tempDecrypted && file_exists($tempDecrypted)) {
                @unlink($tempDecrypted);
            }
        }

        $valid = $checksumMatch && $hmacMatch && $decryptOk && $zipIntact && $innerChecksumsMatch;

        AuditLogService::log('SYSTEM_BACKUP_VERIFY', 'system_backups', null, null, [
            'filename' => basename($path),
            'valid' => $valid,
            'checksum_match' => $checksumMatch,
            'hmac_match' => $hmacMatch,
            'zip_intact' => $zipIntact,
            'inner_checksums_present' => $innerChecksumsPresent,
            'inner_checksums_match' => $innerChecksumsMatch,
            'key_fingerprint_match' => $keyFingerprintMatch,
        ]);

        return [
            'valid' => $valid,
            'filename' => basename($path),
            'checksum_match' => $checksumMatch,
            'hmac_match' => $hmacMatch,
            'zip_intact' => $zipIntact,
            'inner_checksums_present' => $innerChecksumsPresent,
            'inner_checksums_match' => $innerChecksumsMatch,
            'inner_mismatches' => array_slice($innerMismatches, 0, 20),
            'key_fingerprint_match' => $keyFingerprintMatch,
            'schema_version' => (int) ($manifest['schema_version'] ?? $meta['schema_version'] ?? 1),
            'db_dump_method' => $manifest['db_dump_method'] ?? ($meta['db_dump_method'] ?? 'unknown'),
            'actual_sha256' => $actualSha,
            'expected_sha256' => $expectedSha,
        ];
    }

    public function deleteBackup(string $filename): void
    {
        $path = $this->resolveSafeBackupPath($filename);
        $metaPath = $path.'.meta.json';

        @unlink($path);
        if (file_exists($metaPath)) {
            @unlink($metaPath);
        }

        AuditLogService::log('SYSTEM_BACKUP_DELETE', 'system_backups', null, ['filename' => basename($path)], null);
        OperationalAlertService::clearSnapshotCache();
    }

    /**
     * فحص سلامة وتطابق ملفات الأرشيف الرقمي الفيزيائية مع بصمات SHA-256 المخزنة في document_versions.
     * يفصل بصرياً وإحصائياً بين ملفات البذور التجريبية (seeded/) وملفات الإنتاج الفعلية.
     *
     * @return array<string, mixed>
     */
    public function verifyArchiveIntegrity(): array
    {
        $versions = DocumentVersion::with('document.employee')->orderByDesc('uploaded_at')->get();

        $healthy = 0;
        $missingFiles = [];
        $realMissingFiles = [];
        $seededMissingCount = 0;
        $checksumMismatches = [];

        foreach ($versions as $version) {
            $physicalPath = DocumentStorageService::resolvePhysicalPath($version);
            if (! $physicalPath || ! file_exists($physicalPath)) {
                $isSeeded = str_starts_with(ltrim((string) $version->storage_key, '/'), 'seeded/');
                $entry = [
                    'version_id' => $version->document_version_id,
                    'document_title' => $version->document?->document_title ?? 'غير محدد',
                    'employee_name' => $version->document?->employee?->full_name_ar ?? 'سجل عام',
                    'file_name' => $version->original_file_name,
                    'storage_key' => $version->storage_key,
                    'is_seeded' => $isSeeded,
                ];
                $missingFiles[] = $entry;
                if ($isSeeded) {
                    $seededMissingCount++;
                } else {
                    $realMissingFiles[] = $entry;
                }

                continue;
            }

            if (! empty($version->checksum_sha256)) {
                $actual = EncryptionAtRestService::computePlaintextSha256($physicalPath, 'document');
                if (! hash_equals(strtolower($version->checksum_sha256), strtolower($actual))) {
                    $checksumMismatches[] = [
                        'version_id' => $version->document_version_id,
                        'document_title' => $version->document?->document_title ?? 'غير محدد',
                        'employee_name' => $version->document?->employee?->full_name_ar ?? 'سجل عام',
                        'file_name' => $version->original_file_name,
                        'expected' => substr((string) $version->checksum_sha256, 0, 16),
                        'actual' => substr($actual, 0, 16),
                    ];

                    continue;
                }
            }

            $healthy++;
        }

        $report = [
            'checked_at' => now()->toIso8601String(),
            'total_versions' => $versions->count(),
            'healthy_count' => $healthy,
            'missing_count' => count($missingFiles),
            'real_missing_count' => count($realMissingFiles),
            'seeded_missing_count' => $seededMissingCount,
            'mismatch_count' => count($checksumMismatches),
            'issues_count' => count($missingFiles) + count($checksumMismatches),
            'real_issues_count' => count($realMissingFiles) + count($checksumMismatches),
            'missing_files' => array_slice(array_merge($realMissingFiles, array_values(array_filter($missingFiles, fn ($m) => ! empty($m['is_seeded'])))), 0, 50),
            'checksum_mismatches' => array_slice($checksumMismatches, 0, 50),
        ];

        $dir = $this->backupDirectory();
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $reportPath = $dir.DIRECTORY_SEPARATOR.'last_integrity_report.json';
        file_put_contents(
            $reportPath,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        @chmod($reportPath, 0600);

        AuditLogService::log('ARCHIVE_INTEGRITY_SCAN', 'document_versions', null, null, [
            'total_versions' => $report['total_versions'],
            'healthy_count' => $report['healthy_count'],
            'real_missing_count' => $report['real_missing_count'],
            'seeded_missing_count' => $report['seeded_missing_count'],
            'issues_count' => $report['issues_count'],
        ]);

        OperationalAlertService::clearSnapshotCache();

        return $report;
    }

    public function getLatestIntegrityReport(): ?array
    {
        $path = $this->backupDirectory().DIRECTORY_SEPARATOR.'last_integrity_report.json';
        if (! file_exists($path)) {
            return null;
        }

        $decoded = json_decode(file_get_contents($path) ?: '{}', true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * ملخص سريع لصحة النسخ الاحتياطي وسلامة الأرشيف (مقروء من نظام التنبيهات).
     *
     * @return array{needs_backup: bool, backup_message: string, integrity_issues_count: int, integrity_checked_at: ?string}
     */
    public function latestHealthSnapshot(): array
    {
        $backups = $this->listBackups();
        $latestBackup = $backups[0] ?? null;

        $needsBackup = false;
        $backupMsg = 'توجد نسخة احتياطية حديثة.';

        if (! $latestBackup) {
            $needsBackup = true;
            $backupMsg = 'لم يتم إنشاء أي نسخة احتياطية حتى الآن.';
        } else {
            $ageHours = Carbon::parse($latestBackup['created_at'])->diffInHours(now());
            if ($ageHours >= 24) {
                $needsBackup = true;
                $backupMsg = "مرّ {$ageHours} ساعة منذ آخر نسخة احتياطية ({$latestBackup['filename']}).";
            } elseif (($latestBackup['db_dump_method'] ?? '') !== 'pg_dump_sql' && config('database.default') === 'pgsql') {
                $needsBackup = true;
                $backupMsg = "آخر نسخة احتياطية ({$latestBackup['filename']}) استُخدم فيها json_snapshot وليست pg_dump_sql الكاملة.";
            }
        }

        $integrity = $this->getLatestIntegrityReport();

        return [
            'needs_backup' => $needsBackup,
            'backup_message' => $backupMsg,
            'integrity_issues_count' => (int) ($integrity['real_issues_count'] ?? $integrity['issues_count'] ?? 0),
            'integrity_checked_at' => $integrity['checked_at'] ?? null,
        ];
    }

    public function backupDirectory(): string
    {
        return storage_path('app/private/backups');
    }

    /**
     * توليد اسم ملف قياسي قابل للفرز الزمني وآمن لأنظمة Windows وLinux:
     * uas_backup_YYYY-MM-DD_HH-MM-SS_{scope}_{sql|json}.zip
     */
    public function buildStandardBackupFilename(
        \DateTimeInterface $timestamp,
        bool $includeArchives,
        bool $includeAi,
        string $dbDumpMethod,
        ?string $targetDir = null
    ): string {
        $datePart = $timestamp->format('Y-m-d_H-i-s');
        $scopeTag = match (true) {
            $includeArchives && $includeAi => 'full',
            $includeArchives && ! $includeAi => 'core',
            ! $includeArchives && $includeAi => 'db-ai',
            default => 'db-only',
        };
        $dumpTag = $dbDumpMethod === 'pg_dump_sql' ? 'sql' : 'json';
        $filename = "uas_backup_{$datePart}_{$scopeTag}_{$dumpTag}.zip";

        if ($targetDir !== null && file_exists(rtrim($targetDir, '\\/').DIRECTORY_SEPARATOR.$filename)) {
            $filename = "uas_backup_{$datePart}_{$scopeTag}_{$dumpTag}_".Str::lower(Str::random(4)).'.zip';
        }

        return $filename;
    }

    /**
     * المسار الجذري لخدمة الذكاء الاصطناعي المجاورة لتطبيق Laravel.
     */
    public function aiRootDirectory(): string
    {
        $configured = config('services.backup.ai_root_path');
        if (is_string($configured) && trim($configured) !== '') {
            return rtrim(trim($configured), '\\/');
        }

        return dirname(base_path()).DIRECTORY_SEPARATOR.'AI';
    }

    /**
     * استخراج إعدادات الاتصال بقاعدة PostgreSQL لأدوات pg_dump / psql.
     *
     * @return array{host: string, port: string, db: string, user: string, pass: string, env: array<string, string>}
     */
    public function resolvePgsqlConnectionParams(): array
    {
        $conn = config('database.connections.pgsql', []);
        $databaseUrl = config('database.connections.pgsql.url');
        $host = (string) ($conn['host'] ?? '127.0.0.1');
        $port = (string) ($conn['port'] ?? '5432');
        $db = (string) ($conn['database'] ?? 'postgres');
        $user = (string) ($conn['username'] ?? 'postgres');
        $pass = (string) ($conn['password'] ?? '');
        $extraEnv = [];

        if (! empty($databaseUrl) && is_string($databaseUrl)) {
            $parsed = parse_url($databaseUrl);
            if (is_array($parsed)) {
                if (! empty($parsed['host'])) {
                    $host = (string) $parsed['host'];
                }
                if (! empty($parsed['port'])) {
                    $port = (string) $parsed['port'];
                }
                if (isset($parsed['user']) && $parsed['user'] !== '') {
                    $user = rawurldecode((string) $parsed['user']);
                }
                if (isset($parsed['pass'])) {
                    $pass = rawurldecode((string) $parsed['pass']);
                }
                if (! empty($parsed['path']) && $parsed['path'] !== '/') {
                    $db = rawurldecode(ltrim((string) $parsed['path'], '/'));
                }
                if (! empty($parsed['query'])) {
                    $queryParams = [];
                    parse_str((string) $parsed['query'], $queryParams);
                    if (! empty($queryParams['sslmode']) && is_string($queryParams['sslmode'])) {
                        $extraEnv['PGSSLMODE'] = $queryParams['sslmode'];
                    }
                }
            }
        }

        $extraEnv['PGPASSWORD'] = $pass;

        return [
            'host' => $host,
            'port' => $port,
            'db' => $db,
            'user' => $user,
            'pass' => $pass,
            'env' => $this->buildProcessEnvironment($extraEnv),
        ];
    }

    public function resolvePgDumpBinary(): ?string
    {
        return $this->resolvePostgresBinary('pg_dump', 'PG_DUMP_PATH');
    }

    public function resolvePsqlBinary(): ?string
    {
        return $this->resolvePostgresBinary('psql', 'PSQL_PATH');
    }

    /**
     * تصدير قاعدة البيانات عبر pg_dump إن أمكن، أو كلقطة JSON مهيكلة عند عدم توفر الأداة (مع تسجيل الخطأ صراحةً).
     *
     * @param  list<string>  $warnings
     * @return array{path: string, entry: string, method: string}
     */
    private function dumpDatabase(string $tmpDir, bool $strictPgDump, array &$warnings): array
    {
        $driver = config('database.default');
        $pgDumpBin = $this->resolvePgDumpBinary();

        if ($driver === 'pgsql' && $pgDumpBin === null) {
            $msg = 'أداة pg_dump غير متوفرة في مسار النظام أو متغير PG_DUMP_PATH.';
            Log::warning('Backup pg_dump binary not found', ['driver' => $driver]);
            if ($strictPgDump) {
                throw new \RuntimeException($msg);
            }
            $warnings[] = $msg.' تم استخدام لقطة JSON البديلة (لا تشمل الـ Views/الدوال/Triggers).';
        }

        if ($driver === 'pgsql' && $pgDumpBin !== null) {
            $sqlPath = $tmpDir.DIRECTORY_SEPARATOR.'database_backup.sql';
            $pg = $this->resolvePgsqlConnectionParams();
            $args = [
                $pgDumpBin,
                '-h', $pg['host'],
                '-p', $pg['port'],
                '-U', $pg['user'],
                '--no-owner',
                '--no-privileges',
                '-f', $sqlPath,
                $pg['db'],
            ];

            try {
                $result = $this->runExternalCommand($args, $pg['env'], $tmpDir, 180);

                if ($result['exit_code'] === 0 && file_exists($sqlPath) && filesize($sqlPath) > 0) {
                    return [
                        'path' => $sqlPath,
                        'entry' => 'database_backup.sql',
                        'method' => 'pg_dump_sql',
                    ];
                }

                $errDetail = trim($result['stderr'] !== '' ? $result['stderr'] : $result['stdout']);
                Log::error('Backup pg_dump failed', [
                    'exit_code' => $result['exit_code'],
                    'stderr' => Str::limit($errDetail, 1000),
                    'binary' => $pgDumpBin,
                    'host' => $pg['host'],
                    'port' => $pg['port'],
                    'database' => $pg['db'],
                ]);
                $msg = 'فشل تشغيل pg_dump (exit '.$result['exit_code'].'): '.($errDetail !== '' ? Str::limit($errDetail, 180) : 'ملف فارغ');
                if ($strictPgDump) {
                    throw new \RuntimeException($msg);
                }
                $warnings[] = $msg.' — تم التراجع إلى لقطة JSON البديلة (لا تشمل البنية الكاملة DDL/Views/Functions/Triggers).';
            } catch (\Throwable $e) {
                if ($strictPgDump) {
                    throw $e;
                }
                Log::error('Backup pg_dump threw exception', [
                    'exception' => $e->getMessage(),
                    'binary' => $pgDumpBin,
                ]);
                $warnings[] = 'تعذر تشغيل pg_dump: '.Str::limit($e->getMessage(), 180).' — تم التراجع إلى لقطة JSON البديلة.';
            }
        }

        // مسار بديل: لقطة JSON متدفقة للجداول النظامية (دون جداول الجلسات والكاش)
        $jsonPath = $tmpDir.DIRECTORY_SEPARATOR.'database_snapshot.json';
        $tables = Schema::getTableListing();

        $fh = fopen($jsonPath, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('تعذر إنشاء ملف لقطة قاعدة البيانات المؤقت.');
        }

        try {
            $headerJson = json_encode([
                'exported_at' => now()->toIso8601String(),
                'driver' => $driver,
            ], JSON_UNESCAPED_UNICODE);
            fwrite($fh, substr((string) $headerJson, 0, -1).',"tables":{');

            $firstTable = true;
            foreach ($tables as $table) {
                $cleanTable = str_contains($table, '.') ? substr($table, strpos($table, '.') + 1) : $table;
                if (in_array(strtolower($cleanTable), self::SNAPSHOT_EXCLUDED_TABLES, true)) {
                    continue;
                }

                if (! $firstTable) {
                    fwrite($fh, ',');
                }
                $firstTable = false;

                fwrite($fh, (string) json_encode($cleanTable, JSON_UNESCAPED_UNICODE).':[');

                $firstRow = true;
                foreach (DB::table($cleanTable)->cursor() as $row) {
                    if (! $firstRow) {
                        fwrite($fh, ',');
                    }
                    $firstRow = false;
                    fwrite($fh, (string) json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                }

                fwrite($fh, ']');
            }

            fwrite($fh, '}}');
        } finally {
            fclose($fh);
        }

        return [
            'path' => $jsonPath,
            'entry' => 'database_snapshot.json',
            'method' => 'json_snapshot',
        ];
    }

    /**
     * جمع وصف معماري لقاعدة البيانات للتحقق بعد الاستعادة.
     *
     * @return array<string, mixed>
     */
    private function collectDatabaseMetadata(): array
    {
        $driver = config('database.default');
        $meta = [
            'driver' => $driver,
            'captured_at' => now()->toIso8601String(),
            'tables_count' => 0,
            'views_count' => 0,
            'functions_count' => 0,
            'triggers_count' => 0,
            'extensions' => [],
            'table_row_counts' => [],
        ];

        try {
            if ($driver === 'pgsql') {
                $tables = DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY table_name");
                $meta['tables_count'] = count($tables);
                $meta['views_count'] = count(DB::select("SELECT 1 FROM information_schema.views WHERE table_schema = 'public'"));
                $meta['functions_count'] = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'public'")->c ?? 0);
                $meta['triggers_count'] = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM information_schema.triggers WHERE trigger_schema = 'public'")->c ?? 0);
                $meta['extensions'] = array_values(array_column(DB::select('SELECT extname FROM pg_extension ORDER BY extname'), 'extname'));

                foreach ($tables as $t) {
                    $name = (string) $t->table_name;
                    if (in_array(strtolower($name), self::SNAPSHOT_EXCLUDED_TABLES, true)) {
                        continue;
                    }
                    try {
                        $meta['table_row_counts'][$name] = (int) DB::table($name)->count();
                    } catch (\Throwable) {
                        $meta['table_row_counts'][$name] = -1;
                    }
                }
            } else {
                $tables = Schema::getTableListing();
                $meta['tables_count'] = count($tables);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to collect database metadata for backup', ['exception' => $e->getMessage()]);
        }

        return $meta;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSystemInfoSnapshot(): array
    {
        return [
            'captured_at' => now()->toIso8601String(),
            'app_name' => (string) config('app.name', 'UAS'),
            'app_env' => (string) config('app.env'),
            'php_version' => PHP_VERSION,
            'os_family' => PHP_OS_FAMILY,
            'laravel_version' => app()->version(),
            'db_driver' => (string) config('database.default'),
            'key_fingerprint' => EncryptionAtRestService::keyFingerprint(),
            'cipher' => EncryptionAtRestService::CIPHER_NAME,
            'php_extensions' => [
                'sodium' => extension_loaded('sodium'),
                'zip' => extension_loaded('zip'),
                'pdo_pgsql' => extension_loaded('pdo_pgsql'),
                'sqlite3' => extension_loaded('sqlite3'),
                'mbstring' => extension_loaded('mbstring'),
                'gd' => extension_loaded('gd'),
                'intl' => extension_loaded('intl'),
            ],
            'backup_schema_version' => self::BACKUP_SCHEMA_VERSION,
            'note' => 'لا يحتوي هذا الملف أو ملف config_snapshot.json على APP_KEY أو كلمات المرور أو ملف .env حفاظاً على الأمان.',
        ];
    }

    /**
     * لقطة إعدادات غير سرية فقط (بدون كلمات مرور أو مفاتيح API أو APP_KEY).
     *
     * @return array<string, mixed>
     */
    private function buildSafeConfigSnapshot(): array
    {
        return [
            'app' => [
                'name' => (string) config('app.name'),
                'timezone' => (string) config('app.timezone'),
                'locale' => (string) config('app.locale'),
                'fallback_locale' => (string) config('app.fallback_locale'),
                'url' => (string) config('app.url'),
            ],
            'filesystems' => [
                'default' => (string) config('filesystems.default'),
            ],
            'database' => [
                'default' => (string) config('database.default'),
            ],
            'cache' => [
                'default' => (string) config('cache.default'),
            ],
            'queue' => [
                'default' => (string) config('queue.default'),
            ],
            'session' => [
                'driver' => (string) config('session.driver'),
                'lifetime' => (int) config('session.lifetime'),
            ],
            'broadcasting' => [
                'default' => (string) config('broadcasting.default'),
            ],
            'mail' => [
                'default' => (string) config('mail.default'),
            ],
            'logging' => [
                'default' => (string) config('logging.default'),
            ],
        ];
    }

    /**
     * نسخ بيانات خدمة الذكاء الاصطناعي بأمان (SQLite عبر VACUUM INTO دون ملفات .wal/.shm/.log).
     *
     * @param  array<string, string>  $checksumEntries
     * @param  list<string>  $warnings
     * @return array{files_count: int, bytes: int, sqlite_count: int, rag_count: int}
     */
    private function packAiServiceData(ZipArchive $zip, string $tmpDir, array &$checksumEntries, array &$warnings): array
    {
        $aiRoot = $this->aiRootDirectory();
        if (! is_dir($aiRoot)) {
            $warnings[] = 'مجلد خدمة الذكاء الاصطناعي (AI/) غير موجود على المسار المتوقع؛ تم تخطيه.';

            return ['files_count' => 0, 'bytes' => 0, 'sqlite_count' => 0, 'rag_count' => 0];
        }

        $filesCount = 0;
        $bytes = 0;
        $sqliteCount = 0;
        $ragCount = 0;

        $aiDataDir = $aiRoot.DIRECTORY_SEPARATOR.'data';
        if (is_dir($aiDataDir)) {
            $sqliteTmpDir = $tmpDir.DIRECTORY_SEPARATOR.'ai_sqlite';
            if (! is_dir($sqliteTmpDir)) {
                mkdir($sqliteTmpDir, 0700, true);
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($aiDataDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $fullPath = $file->getPathname();
                $rel = str_replace('\\', '/', substr($fullPath, strlen($aiDataDir) + 1));
                $lowerRel = strtolower($rel);

                // تجاهل السجلات وملفات WAL/SHM والملفات المؤقتة
                if (
                    str_starts_with($lowerRel, 'logs/')
                    || str_ends_with($lowerRel, '.log')
                    || str_ends_with($lowerRel, '-wal')
                    || str_ends_with($lowerRel, '-shm')
                    || str_ends_with($lowerRel, '.gitkeep')
                ) {
                    continue;
                }

                $ext = strtolower($file->getExtension());
                if (in_array($ext, ['sqlite', 'sqlite3', 'db'], true)) {
                    $snapPath = $this->snapshotSqliteDatabase($fullPath, $sqliteTmpDir, $rel, $warnings);
                    if ($snapPath !== null && is_file($snapPath)) {
                        $entryName = 'ai/sqlite/'.$rel;
                        $zip->addFile($snapPath, $entryName);
                        $hash = @hash_file('sha256', $snapPath);
                        if (is_string($hash) && $hash !== '') {
                            $checksumEntries[$entryName] = $hash;
                        }
                        $filesCount++;
                        $sqliteCount++;
                        $bytes += (int) (filesize($snapPath) ?: 0);
                    }

                    continue;
                }

                if (in_array($ext, ['json', 'txt', 'yaml', 'yml', 'toml', 'md'], true)) {
                    $entryName = 'ai/data/'.$rel;
                    $zip->addFile($fullPath, $entryName);
                    $hash = @hash_file('sha256', $fullPath);
                    if (is_string($hash) && $hash !== '') {
                        $checksumEntries[$entryName] = $hash;
                    }
                    $filesCount++;
                    $bytes += (int) (filesize($fullPath) ?: 0);
                }
            }
        }

        $aiRagDir = $aiRoot.DIRECTORY_SEPARATOR.'RAG';
        if (is_dir($aiRagDir)) {
            $packedRag = $this->packDirectoryIntoZip($zip, $aiRagDir, 'ai/rag', $checksumEntries);
            $ragCount = $packedRag['count'];
            $filesCount += $packedRag['count'];
            $bytes += $packedRag['bytes'];
        }

        return [
            'files_count' => $filesCount,
            'bytes' => $bytes,
            'sqlite_count' => $sqliteCount,
            'rag_count' => $ragCount,
        ];
    }

    /**
     * أخذ لقطة متسقة لقاعدة SQLite باستخدام VACUUM INTO (تدمج WAL بأمان دون إقفال طويل).
     *
     * @param  list<string>  $warnings
     */
    private function snapshotSqliteDatabase(string $sourcePath, string $tmpDir, string $relName, array &$warnings): ?string
    {
        $targetPath = $tmpDir.DIRECTORY_SEPARATOR.str_replace('/', '__', $relName);
        if (file_exists($targetPath)) {
            @unlink($targetPath);
        }

        if (class_exists(\SQLite3::class)) {
            try {
                $db = new \SQLite3($sourcePath, \SQLITE3_OPEN_READONLY);
                $db->busyTimeout(5000);
                $escaped = str_replace("'", "''", str_replace('\\', '/', $targetPath));
                $ok = $db->exec("VACUUM INTO '{$escaped}'");
                $db->close();
                if ($ok && is_file($targetPath) && filesize($targetPath) > 0) {
                    return $targetPath;
                }
            } catch (\Throwable $e) {
                Log::warning('SQLite VACUUM INTO failed during backup', [
                    'source' => $sourcePath,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        $warnings[] = "تعذر أخذ لقطة متسقة (VACUUM INTO) لقاعدة AI ({$relName})؛ تم نسخها احتياطياً بشكل مباشر.";
        if (@copy($sourcePath, $targetPath) && is_file($targetPath)) {
            return $targetPath;
        }

        return null;
    }

    private function resolvePostgresBinary(string $name, string $envKey): ?string
    {
        $configured = match ($envKey) {
            'PG_DUMP_BINARY' => config('services.backup.pg_dump_binary'),
            'PSQL_BINARY' => config('services.backup.psql_binary'),
            default => null,
        };
        if (is_string($configured) && $configured !== '' && file_exists($configured)) {
            return $configured;
        }

        $candidates = [
            $name,
            "/usr/bin/{$name}",
            "/usr/local/bin/{$name}",
        ];

        $winPattern = "C:\\Program Files\\PostgreSQL\\*\\bin\\{$name}.exe";
        foreach (glob($winPattern) ?: [] as $winPath) {
            $candidates[] = $winPath;
        }

        $processEnv = $this->buildProcessEnvironment();

        foreach ($candidates as $bin) {
            if (str_contains($bin, DIRECTORY_SEPARATOR) || str_contains($bin, '/')) {
                if (file_exists($bin)) {
                    return $bin;
                }

                continue;
            }

            $pathBin = $this->findExecutableInPath($bin, $processEnv);
            if ($pathBin !== null) {
                return $pathBin;
            }
        }

        return null;
    }

    /**
     * تشغيل أمر خارجي عبر proc_open مع إعادة توجيه stdout/stderr مباشرةً إلى ملفات داخل storage/app/private/tmp
     * لتجنّب خطأ Symfony Process الشهير على خوادم Windows: fopen(C:\WINDOWS\sf_proc_00.out.lock): Permission denied.
     *
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     * @return array{exit_code: int, stdout: string, stderr: string}
     */
    public function runExternalCommand(array $args, array $env, string $tmpDir, int $timeoutSeconds = 180): array
    {
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0700, true);
        }

        $tag = Str::lower(Str::random(8));
        $stdoutFile = $tmpDir.DIRECTORY_SEPARATOR."cmd_{$tag}.out";
        $stderrFile = $tmpDir.DIRECTORY_SEPARATOR."cmd_{$tag}.err";
        $devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

        $descriptors = [
            0 => ['file', $devNull, 'r'],
            1 => ['file', $stdoutFile, 'w'],
            2 => ['file', $stderrFile, 'w'],
        ];

        $pipes = [];
        $options = PHP_OS_FAMILY === 'Windows' ? ['bypass_shell' => true] : [];
        $proc = @proc_open($args, $descriptors, $pipes, base_path(), $env, $options);
        if (! is_resource($proc)) {
            throw new \RuntimeException('تعذر بدء العملية الخارجية: '.($args[0] ?? 'unknown'));
        }

        $deadline = microtime(true) + max(5, $timeoutSeconds);
        $exitCode = -1;
        while (true) {
            $status = proc_get_status($proc);
            if (! $status['running']) {
                $exitCode = (int) $status['exitcode'];
                break;
            }
            if (microtime(true) >= $deadline) {
                @proc_terminate($proc);
                @proc_close($proc);
                $stderr = is_file($stderrFile) ? (string) file_get_contents($stderrFile) : '';
                @unlink($stdoutFile);
                @unlink($stderrFile);
                throw new \RuntimeException("انتهت مهلة تنفيذ العملية ({$timeoutSeconds}s). ".Str::limit(trim($stderr), 160));
            }
            usleep(100000);
        }

        $closeCode = proc_close($proc);
        if ($exitCode === -1) {
            $exitCode = $closeCode;
        }

        $stdout = is_file($stdoutFile) ? (string) file_get_contents($stdoutFile) : '';
        $stderr = is_file($stderrFile) ? (string) file_get_contents($stderrFile) : '';
        @unlink($stdoutFile);
        @unlink($stderrFile);

        return [
            'exit_code' => $exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }

    /**
     * فحص ملف حزمة نسخة احتياطية على القرص (يقبل ZIP مشفّر أو ZIP مفكوك التشفير من زر التنزيل).
     *
     * @return array<string, mixed>
     */
    public function inspectArchiveFile(string $archivePath): array
    {
        if (! is_file($archivePath) || ! is_readable($archivePath)) {
            throw new \RuntimeException('ملف النسخة الاحتياطية غير موجود أو غير قابل للقراءة.');
        }

        $isEncrypted = EncryptionAtRestService::isEncryptedFile($archivePath);
        if (! $isEncrypted) {
            return [
                'is_encrypted' => false,
                'decrypt_ok' => false,
                'zip_intact' => false,
                'manifest' => null,
                'schema_version' => 0,
                'db_dump_method' => 'unknown',
                'db_dump_entry' => '',
                'key_fingerprint' => null,
                'key_fingerprint_match' => false,
                'inner_checksums_present' => false,
                'inner_checksums_match' => false,
                'inner_mismatches' => ['unencrypted_archive_rejected'],
                'planned_files_count' => 0,
                'planned_ai_files_count' => 0,
                'valid' => false,
            ];
        }
        $zipPathToCheck = $archivePath;
        $tempDecrypted = null;
        $decryptOk = true;
        $zipIntact = false;
        $innerChecksumsPresent = false;
        $innerChecksumsMatch = true;
        $innerMismatches = [];
        $keyFingerprintMatch = null;
        $manifest = null;
        $plannedFiles = 0;
        $plannedAiFiles = 0;

        try {
            if ($isEncrypted) {
                try {
                    $tempDecrypted = EncryptionAtRestService::decryptToTempFile($archivePath, 'backup');
                    $zipPathToCheck = $tempDecrypted;
                } catch (\Throwable $e) {
                    $decryptOk = false;
                    Log::warning('Failed to decrypt backup archive during inspect', ['exception' => $e->getMessage()]);
                }
            }

            if ($decryptOk) {
                $zip = new ZipArchive;
                $zipIntact = $zip->open($zipPathToCheck, ZipArchive::CHECKCONS) === true;
                if ($zipIntact) {
                    $rawManifest = $zip->getFromName('manifest.json');
                    if (is_string($rawManifest) && $rawManifest !== '') {
                        $decoded = json_decode($rawManifest, true);
                        if (is_array($decoded)) {
                            $manifest = $decoded;
                        }
                    }

                    if (is_array($manifest) && ! empty($manifest['key_fingerprint'])) {
                        $keyFingerprintMatch = EncryptionAtRestService::matchesKeyFingerprint((string) $manifest['key_fingerprint']);
                    }

                    $schemaVersion = (int) ($manifest['schema_version'] ?? 1);
                    $dirMap = $schemaVersion >= 2 ? $this->storageDirectoryMap() : $this->legacyDirectoryMap();

                    if ($zip->numFiles > self::MAX_RESTORE_ENTRIES) {
                        $zip->close();
                        throw new \RuntimeException('عدد الملفات داخل الحزمة يتجاوز الحد الأمني المسموح به.');
                    }

                    $totalUncompressedBytes = 0;
                    $zipEntryNames = [];
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $name = $zip->getNameIndex($i);
                        if (! is_string($name) || str_ends_with($name, '/')) {
                            continue;
                        }
                        if (! $this->isSafeZipEntry($name)) {
                            $zip->close();
                            throw new \RuntimeException("تم اكتشاف مسار غير آمن داخل الحزمة: {$name}");
                        }
                        $stat = $zip->statIndex($i);
                        $entrySize = (int) ($stat['size'] ?? 0);
                        if ($entrySize < 0 || $entrySize > self::MAX_RESTORE_ENTRY_BYTES) {
                            $zip->close();
                            throw new \RuntimeException("حجم ملف داخل الحزمة يتجاوز الحد الأمني المسموح به: {$name}");
                        }
                        $totalUncompressedBytes += $entrySize;
                        if ($totalUncompressedBytes > self::MAX_RESTORE_TOTAL_BYTES) {
                            $zip->close();
                            throw new \RuntimeException('إجمالي حجم الحزمة بعد فك الضغط يتجاوز الحد الأمني المسموح به.');
                        }
                        $zipEntryNames[] = $name;

                        foreach (array_keys($dirMap) as $prefix) {
                            if (str_starts_with($name, $prefix.'/')) {
                                $this->assertSafeRestoreEntryExtension($prefix, $name);
                                $plannedFiles++;
                                break;
                            }
                        }
                        if (str_starts_with($name, 'ai/sqlite/') || str_starts_with($name, 'ai/data/') || str_starts_with($name, 'ai/rag/')) {
                            $this->assertSafeRestoreEntryExtension('ai', $name);
                            $plannedAiFiles++;
                        }
                    }

                    $rawChecksums = $zip->getFromName('checksums.sha256');
                    $verifiedEntries = [];
                    if (is_string($rawChecksums) && trim($rawChecksums) !== '') {
                        $innerChecksumsPresent = true;
                        $lines = preg_split('/\r?\n/', trim($rawChecksums)) ?: [];
                        foreach ($lines as $line) {
                            if (! preg_match('/^([a-fA-F0-9]{64})\s{2}(.+)$/', $line, $m)) {
                                continue;
                            }
                            $expectedHash = strtolower($m[1]);
                            $entryName = $m[2];
                            $stream = $zip->getStream($entryName);
                            if ($stream === false) {
                                $innerChecksumsMatch = false;
                                $innerMismatches[] = "missing:{$entryName}";

                                continue;
                            }
                            $ctx = hash_init('sha256');
                            hash_update_stream($ctx, $stream);
                            fclose($stream);
                            if (! hash_equals($expectedHash, hash_final($ctx))) {
                                $innerChecksumsMatch = false;
                                $innerMismatches[] = "mismatch:{$entryName}";
                            } else {
                                $verifiedEntries[$entryName] = true;
                            }
                        }
                    } else {
                        $innerChecksumsMatch = false;
                        $innerMismatches[] = 'missing:checksums.sha256';
                    }

                    if ($innerChecksumsPresent) {
                        foreach ($zipEntryNames as $entryName) {
                            if ($entryName === 'checksums.sha256') {
                                continue;
                            }
                            if (! isset($verifiedEntries[$entryName])) {
                                $innerChecksumsMatch = false;
                                $innerMismatches[] = "unlisted:{$entryName}";
                            }
                        }
                    }

                    $zip->close();
                }
            }
        } finally {
            if ($tempDecrypted && is_file($tempDecrypted)) {
                @unlink($tempDecrypted);
            }
        }

        return [
            'is_encrypted' => $isEncrypted,
            'decrypt_ok' => $decryptOk,
            'zip_intact' => $zipIntact,
            'manifest' => $manifest,
            'schema_version' => (int) ($manifest['schema_version'] ?? 1),
            'db_dump_method' => (string) ($manifest['db_dump_method'] ?? 'unknown'),
            'db_dump_entry' => (string) ($manifest['db_dump_entry'] ?? ''),
            'key_fingerprint' => $manifest['key_fingerprint'] ?? null,
            'key_fingerprint_match' => $keyFingerprintMatch,
            'inner_checksums_present' => $innerChecksumsPresent,
            'inner_checksums_match' => $innerChecksumsMatch,
            'inner_mismatches' => array_slice($innerMismatches, 0, 20),
            'planned_files_count' => $plannedFiles,
            'planned_ai_files_count' => $plannedAiFiles,
            'valid' => $decryptOk && $zipIntact && $manifest !== null && $innerChecksumsMatch,
        ];
    }

    /**
     * استعادة كاملة للنظام من ملف حزمة ZIP (مشفّر أو مفكوك التشفير).
     * تأخذ تلقائياً نسخة أمان قبل أي تعديل وتستخدم proc_open لتفادي أخطاء WindowsPipes.
     *
     * @param  array{restore_db?: bool, restore_files?: bool, restore_ai?: bool, ignore_key_mismatch?: bool, actor?: string, source_name?: string, create_safety_backup?: bool, use_maintenance_mode?: bool}  $options
     * @return array<string, mixed>
     */
    public function restoreFromArchiveFile(string $archivePath, array $options = []): array
    {
        $restoreDb = (bool) ($options['restore_db'] ?? true);
        $restoreFiles = (bool) ($options['restore_files'] ?? true);
        $restoreAi = (bool) ($options['restore_ai'] ?? true);
        $ignoreKeyMismatch = (bool) ($options['ignore_key_mismatch'] ?? false);
        $actor = (string) ($options['actor'] ?? 'admin');
        $sourceName = (string) ($options['source_name'] ?? basename($archivePath));
        $createSafetyBackup = (bool) ($options['create_safety_backup'] ?? true);
        $useMaintenanceMode = (bool) ($options['use_maintenance_mode'] ?? true);

        $inspection = $this->inspectArchiveFile($archivePath);
        if (! $inspection['is_encrypted']) {
            throw new \RuntimeException('تم رفض النسخة الاحتياطية: لا يُقبل استرداد ملفات غير مشفّرة بالكامل بتشفير النظام المعتمد (XChaCha20-Poly1305).');
        }
        if (! $inspection['decrypt_ok']) {
            throw new \RuntimeException('تعذر فك تشفير ملف النسخة الاحتياطية باستخدام مفتاح الخادم الحالي (APP_KEY).');
        }
        if (! $inspection['zip_intact']) {
            throw new \RuntimeException('ملف ZIP تالف أو غير مكتمل.');
        }
        if (! is_array($inspection['manifest'])) {
            throw new \RuntimeException('الحزمة لا تحتوي على ملف manifest.json صالح.');
        }
        if (! $inspection['inner_checksums_match']) {
            throw new \RuntimeException('فشل التحقق من بصمات الملفات الداخلية (checksums.sha256): '.implode(', ', $inspection['inner_mismatches']));
        }
        if ($inspection['key_fingerprint_match'] === false && ! $ignoreKeyMismatch) {
            throw new \RuntimeException('بصمة مفتاح التشفير (APP_KEY) في هذه النسخة لا تطابق الخادم الحالي؛ لا يمكن فك تشفير الوثائق والصور وحقول الهوية بدون المفتاح الأصلي.');
        }

        $manifest = $inspection['manifest'];
        $schemaVersion = $inspection['schema_version'];
        $dbDumpMethod = $inspection['db_dump_method'];
        $dbEntry = $inspection['db_dump_entry'] !== ''
            ? $inspection['db_dump_entry']
            : ($dbDumpMethod === 'pg_dump_sql' ? ($schemaVersion >= 2 ? 'database/database_backup.sql' : 'database_backup.sql') : 'database_snapshot.json');

        if ($restoreDb && $dbDumpMethod !== 'pg_dump_sql') {
            throw new \RuntimeException("هذه النسخة تستخدم {$dbDumpMethod} وليست pg_dump_sql الكاملة؛ لا يمكن استعادة بنية قاعدة البيانات تلقائياً.");
        }

        $safetyMeta = null;
        if ($createSafetyBackup) {
            $safetyMeta = $this->createBackup(true, 'pre-restore:'.$actor, $restoreAi, true, false);
        }

        $tmpDir = storage_path('app/private/tmp/restore_'.Str::uuid());
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0700, true);
        }

        $tempDecrypted = null;
        $zip = new ZipArchive;
        $zipOpened = false;
        $wentDown = false;
        $tablesRestored = 0;
        $filesRestored = 0;
        $aiFilesRestored = 0;

        try {
            $zipPath = $archivePath;
            if ($inspection['is_encrypted']) {
                $tempDecrypted = EncryptionAtRestService::decryptToTempFile($archivePath, 'backup');
                $zipPath = $tempDecrypted;
            }

            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('تعذر فتح حزمة ZIP للاستعادة.');
            }
            $zipOpened = true;

            if ($useMaintenanceMode) {
                Artisan::call('down');
                $wentDown = true;
            }

            if ($restoreDb) {
                $psqlBin = $this->resolvePsqlBinary();
                if ($psqlBin === null) {
                    throw new \RuntimeException('أداة psql غير متوفرة في النظام أو متغير PSQL_PATH.');
                }

                $sqlStream = $zip->getStream($dbEntry);
                if ($sqlStream === false) {
                    throw new \RuntimeException("تعذر قراءة ملف قاعدة البيانات ({$dbEntry}) من داخل الحزمة.");
                }
                $sqlTmpPath = $tmpDir.DIRECTORY_SEPARATOR.'restore.sql';
                $out = fopen($sqlTmpPath, 'wb');
                if ($out === false) {
                    fclose($sqlStream);
                    throw new \RuntimeException('تعذر إنشاء ملف SQL مؤقت للاستعادة.');
                }
                stream_copy_to_stream($sqlStream, $out);
                fclose($sqlStream);
                fclose($out);

                $this->assertSafePostgresDumpFile($sqlTmpPath);

                $pg = $this->resolvePgsqlConnectionParams();
                $canDropPublic = $this->canResetPublicSchemaDirectly();

                if ($canDropPublic) {
                    $resetRes = $this->runExternalCommand(
                        [$psqlBin, '-h', $pg['host'], '-p', $pg['port'], '-U', $pg['user'], '-d', $pg['db'], '-v', 'ON_ERROR_STOP=1', '-c', 'DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;'],
                        $pg['env'],
                        $tmpDir,
                        120
                    );
                    if ($resetRes['exit_code'] !== 0) {
                        throw new \RuntimeException('فشل تهيئة المخطط public قبل الاستعادة: '.Str::limit(trim($resetRes['stderr']), 240));
                    }
                } else {
                    $this->prepareSqlDumpForPreservedPublicSchema($sqlTmpPath);
                    $resetSql = $this->buildNonOwnerPublicSchemaResetSql();
                    $resetFile = $tmpDir.DIRECTORY_SEPARATOR.'reset_public_objects.sql';
                    file_put_contents($resetFile, $resetSql);
                    $resetRes = $this->runExternalCommand(
                        [$psqlBin, '-h', $pg['host'], '-p', $pg['port'], '-U', $pg['user'], '-d', $pg['db'], '-v', 'ON_ERROR_STOP=1', '-f', $resetFile],
                        $pg['env'],
                        $tmpDir,
                        120
                    );
                    if ($resetRes['exit_code'] !== 0) {
                        throw new \RuntimeException('فشل تفريغ كائنات المخطط public قبل الاستعادة: '.Str::limit(trim($resetRes['stderr']), 240));
                    }
                }

                $restoreRes = $this->runExternalCommand(
                    [$psqlBin, '-h', $pg['host'], '-p', $pg['port'], '-U', $pg['user'], '-d', $pg['db'], '-v', 'ON_ERROR_STOP=1', '-f', $sqlTmpPath],
                    $pg['env'],
                    $tmpDir,
                    300
                );
                if ($restoreRes['exit_code'] !== 0) {
                    throw new \RuntimeException('فشل استعادة قاعدة البيانات: '.Str::limit(trim($restoreRes['stderr']), 320));
                }

                DB::reconnect();
                $tablesRestored = count(DB::select("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'"));
            }

            if ($restoreFiles) {
                $dirMap = $schemaVersion >= 2 ? $this->storageDirectoryMap() : $this->legacyDirectoryMap();
                $filesRestored = $this->restoreMappedDirectories($zip, $dirMap);
            }

            if ($restoreAi && $inspection['planned_ai_files_count'] > 0) {
                $aiRoot = $this->aiRootDirectory();
                $aiMap = [
                    'ai/sqlite' => $aiRoot.DIRECTORY_SEPARATOR.'data',
                    'ai/data' => $aiRoot.DIRECTORY_SEPARATOR.'data',
                    'ai/rag' => $aiRoot.DIRECTORY_SEPARATOR.'RAG',
                ];
                $aiFilesRestored = $this->restoreMappedDirectories($zip, $aiMap);
            }

            try {
                Artisan::call('cache:clear');
                Artisan::call('view:clear');
                StaffConstants::clearStatsCache();
                OperationalAlertService::clearSnapshotCache();
            } catch (\Throwable $cacheErr) {
                Log::warning('Post-restore cache clear warning', ['exception' => $cacheErr->getMessage()]);
            }

            AuditLogService::log('SYSTEM_BACKUP_RESTORE', 'system_backups', null, null, [
                'source' => $sourceName,
                'safety_backup' => $safetyMeta['filename'] ?? null,
                'tables_restored' => $tablesRestored,
                'files_restored' => $filesRestored,
                'ai_files_restored' => $aiFilesRestored,
                'restore_db' => $restoreDb,
                'restore_files' => $restoreFiles,
                'restore_ai' => $restoreAi,
            ]);

            return [
                'source' => $sourceName,
                'schema_version' => $schemaVersion,
                'db_dump_method' => $dbDumpMethod,
                'tables_restored' => $tablesRestored,
                'files_restored' => $filesRestored,
                'ai_files_restored' => $aiFilesRestored,
                'safety_backup' => $safetyMeta['filename'] ?? null,
            ];
        } finally {
            if ($zipOpened) {
                $zip->close();
            }
            if ($wentDown) {
                Artisan::call('up');
            }
            if ($tempDecrypted && is_file($tempDecrypted)) {
                @unlink($tempDecrypted);
            }
            $this->cleanupTempDirectory($tmpDir);
        }
    }

    private function canResetPublicSchemaDirectly(): bool
    {
        try {
            $row = DB::selectOne("
                SELECT (
                    r.rolsuper
                    OR pg_get_userbyid(n.nspowner) = current_user
                ) AS can_drop
                FROM pg_namespace n
                CROSS JOIN pg_roles r
                WHERE n.nspname = 'public'
                  AND r.rolname = current_user
            ");

            return (bool) ($row->can_drop ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * توليد سكربت PL/pgSQL لتفريغ كائنات المستخدم داخل المخطط public بأمان
     * دون حذف المخطط نفسه أو الإضافات المملوكة لـ postgres (موافق لصلاحيات PostgreSQL 15+).
     */
    private function buildNonOwnerPublicSchemaResetSql(): string
    {
        return <<<'SQL'
DO $$
DECLARE
    r RECORD;
BEGIN
    FOR r IN
        SELECT c.relname, c.relkind
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public'
          AND c.relkind IN ('m', 'v', 'r', 'p', 'f')
          AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.objid = c.oid AND d.deptype = 'e')
    LOOP
        IF r.relkind = 'm' THEN
            EXECUTE format('DROP MATERIALIZED VIEW IF EXISTS public.%I CASCADE', r.relname);
        ELSIF r.relkind = 'v' THEN
            EXECUTE format('DROP VIEW IF EXISTS public.%I CASCADE', r.relname);
        ELSIF r.relkind = 'f' THEN
            EXECUTE format('DROP FOREIGN TABLE IF EXISTS public.%I CASCADE', r.relname);
        ELSE
            EXECUTE format('DROP TABLE IF EXISTS public.%I CASCADE', r.relname);
        END IF;
    END LOOP;

    FOR r IN
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public'
          AND c.relkind = 'S'
          AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.objid = c.oid AND d.deptype = 'e')
    LOOP
        EXECUTE format('DROP SEQUENCE IF EXISTS public.%I CASCADE', r.relname);
    END LOOP;

    FOR r IN
        SELECT p.oid::regprocedure AS proc_sig, p.prokind
        FROM pg_proc p
        JOIN pg_namespace n ON n.oid = p.pronamespace
        WHERE n.nspname = 'public'
          AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.objid = p.oid AND d.deptype = 'e')
    LOOP
        IF r.prokind = 'p' THEN
            EXECUTE format('DROP PROCEDURE IF EXISTS %s CASCADE', r.proc_sig);
        ELSIF r.prokind = 'a' THEN
            EXECUTE format('DROP AGGREGATE IF EXISTS %s CASCADE', r.proc_sig);
        ELSE
            EXECUTE format('DROP FUNCTION IF EXISTS %s CASCADE', r.proc_sig);
        END IF;
    END LOOP;

    FOR r IN
        SELECT t.typname, t.typtype
        FROM pg_type t
        JOIN pg_namespace n ON n.oid = t.typnamespace
        WHERE n.nspname = 'public'
          AND t.typtype IN ('e', 'd', 'c', 'r')
          AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.objid = t.oid AND d.deptype = 'e')
          AND NOT EXISTS (SELECT 1 FROM pg_class c WHERE c.reltype = t.oid AND c.relkind IN ('r', 'v', 'm', 'S', 'f', 'p'))
    LOOP
        IF r.typtype = 'd' THEN
            EXECUTE format('DROP DOMAIN IF EXISTS public.%I CASCADE', r.typname);
        ELSE
            EXECUTE format('DROP TYPE IF EXISTS public.%I CASCADE', r.typname);
        END IF;
    END LOOP;
END $$;
SQL;
    }

    /**
     * تصفية عبارات الامتدادات والمخطط التي تتطلب صلاحية المالك أو superuser من ملف pg_dump
     * عند الاستعادة داخل مخطط public محفوظ، بأسلوب streaming حفاظاً على الذاكرة.
     */
    public function prepareSqlDumpForPreservedPublicSchema(string $sqlPath): void
    {
        $installedExts = [];
        $commentableExts = [];
        try {
            $rows = DB::select('
                SELECT e.extname,
                       (r.rolsuper OR pg_get_userbyid(e.extowner) = current_user) AS can_comment
                FROM pg_extension e
                CROSS JOIN pg_roles r
                WHERE r.rolname = current_user
            ');
            foreach ($rows as $row) {
                $name = strtolower((string) $row->extname);
                $installedExts[$name] = true;
                if ((bool) $row->can_comment) {
                    $commentableExts[$name] = true;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Could not query pg_extension before SQL restore', ['exception' => $e->getMessage()]);
        }

        $sanitizedPath = $sqlPath.'.sanitized';
        $in = fopen($sqlPath, 'rb');
        $out = fopen($sanitizedPath, 'wb');
        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }
            if (is_resource($out)) {
                fclose($out);
            }

            return;
        }

        try {
            while (($line = fgets($in)) !== false) {
                $trimmed = ltrim($line);

                if (preg_match('/^CREATE\s+EXTENSION\s+IF\s+NOT\s+EXISTS\s+"?([A-Za-z0-9_]+)"?/i', $trimmed, $m)) {
                    $ext = strtolower($m[1]);
                    if (isset($installedExts[$ext])) {
                        fwrite($out, "-- [uas-restore skipped existing extension: {$ext}]\n");

                        continue;
                    }
                } elseif (preg_match('/^COMMENT\s+ON\s+EXTENSION\s+"?([A-Za-z0-9_]+)"?/i', $trimmed, $m)) {
                    $ext = strtolower($m[1]);
                    if (! isset($commentableExts[$ext])) {
                        fwrite($out, "-- [uas-restore skipped extension comment: {$ext}]\n");

                        continue;
                    }
                } elseif (preg_match('/^(CREATE|DROP|ALTER)\s+SCHEMA\s+"?public"?\b/i', $trimmed)) {
                    fwrite($out, "-- [uas-restore skipped preserved schema statement]\n");

                    continue;
                }

                fwrite($out, $line);
            }
        } finally {
            fclose($in);
            fclose($out);
        }

        @rename($sanitizedPath, $sqlPath);
    }

    /**
     * @param  array<string, string>  $dirMap
     */
    private function restoreMappedDirectories(ZipArchive $zip, array $dirMap): int
    {
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (! is_string($entryName) || str_ends_with($entryName, '/') || ! $this->isSafeZipEntry($entryName)) {
                continue;
            }

            foreach ($dirMap as $prefix => $targetRoot) {
                $prefixSlash = $prefix.'/';
                if (! str_starts_with($entryName, $prefixSlash)) {
                    continue;
                }

                $rel = substr($entryName, strlen($prefixSlash));
                if ($rel === '' || ! $this->isSafeZipEntry($rel)) {
                    continue;
                }
                $this->assertSafeRestoreEntryExtension($prefix, $entryName);

                $destPath = rtrim($targetRoot, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
                $destDir = dirname($destPath);
                if (! is_dir($destDir)) {
                    mkdir($destDir, str_starts_with($prefix, 'storage/private') || str_starts_with($prefix, 'storage/pending') ? 0700 : 0755, true);
                }

                $stream = $zip->getStream($entryName);
                if ($stream === false) {
                    continue;
                }
                $tmpTarget = $destPath.'.restore_tmp';
                $out = fopen($tmpTarget, 'wb');
                if ($out === false) {
                    fclose($stream);

                    continue;
                }
                $bytesWritten = 0;
                while (! feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false) {
                        fclose($stream);
                        fclose($out);
                        @unlink($tmpTarget);
                        throw new \RuntimeException("تعذر قراءة الملف من الحزمة: {$entryName}");
                    }
                    $bytesWritten += strlen($chunk);
                    if ($bytesWritten > self::MAX_RESTORE_ENTRY_BYTES) {
                        fclose($stream);
                        fclose($out);
                        @unlink($tmpTarget);
                        throw new \RuntimeException("حجم الملف المستخرج يتجاوز الحد الأمني: {$entryName}");
                    }
                    fwrite($out, $chunk);
                }
                fclose($stream);
                fclose($out);
                @rename($tmpTarget, $destPath);
                if (str_starts_with($prefix, 'storage/private') || str_starts_with($prefix, 'storage/pending')) {
                    @chmod($destPath, 0600);
                }
                $count++;
                break;
            }
        }

        return $count;
    }

    private function assertSafeRestoreEntryExtension(string $prefix, string $entryName): void
    {
        $base = basename(str_replace('\\', '/', $entryName));
        $lowerBase = strtolower($base);
        if ($lowerBase === '.htaccess' || $lowerBase === '.htpasswd' || $lowerBase === '.user.ini' || $lowerBase === '.env') {
            throw new \RuntimeException("تم رفض ملف إعدادات حساس أو غير آمن داخل الحزمة: {$entryName}");
        }

        $parts = explode('.', $lowerBase);
        $ext = count($parts) > 1 ? end($parts) : '';
        if ($ext !== '' && in_array($ext, self::DANGEROUS_RESTORE_EXTENSIONS, true)) {
            throw new \RuntimeException("تم رفض ملف ذي امتداد محظور داخل الحزمة: {$entryName}");
        }

        if (count($parts) > 2) {
            for ($i = 1; $i < count($parts) - 1; $i++) {
                if (in_array($parts[$i], self::DANGEROUS_RESTORE_EXTENSIONS, true)) {
                    throw new \RuntimeException("تم رفض ملف ذي امتداد مزدوج محظور داخل الحزمة: {$entryName}");
                }
            }
        }

        $isPublicTarget = in_array($prefix, ['assets/public_images', 'storage/public_archives', 'storage/public_photos'], true);
        if ($isPublicTarget && $ext !== '' && ! in_array($ext, self::PUBLIC_RESTORE_ALLOWED_EXTENSIONS, true)) {
            throw new \RuntimeException("تم رفض ملف بامتداد غير مسموح به في المجلد العام: {$entryName}");
        }
    }

    /**
     * التحقق من خلو ملف SQL من أوامر psql الميتا الخطرة (تنفيذ أوامر نظام التشغيل أو تضمين ملفات خارجية).
     */
    private function assertSafePostgresDumpFile(string $sqlPath): void
    {
        $fh = @fopen($sqlPath, 'rb');
        if ($fh === false) {
            throw new \RuntimeException('تعذر فتح ملف قاعدة البيانات للفحص الأمني.');
        }

        try {
            $inCopyData = false;
            while (($line = fgets($fh)) !== false) {
                if ($inCopyData) {
                    if (rtrim($line, "\r\n") === '\\.') {
                        $inCopyData = false;
                    }

                    continue;
                }

                $trimmed = ltrim($line);
                if (preg_match('/^COPY\s+.+\s+FROM\s+stdin\b/i', $trimmed)) {
                    $inCopyData = true;

                    continue;
                }

                if (preg_match('/^\\\\(?:!|i\b|ir\b|include\b|include_relative\b|o\s*\||g\s*\||w\s*\||copy\s+.*\bprogram\b)/i', $trimmed)) {
                    throw new \RuntimeException('تم رفض ملف قاعدة البيانات لاحتوائه على أوامر psql تنفيذية أو غير آمنة.');
                }

                if (preg_match('/\bCOPY\b[^;]*\b(?:FROM|TO)\s+PROGRAM\b/i', $trimmed)) {
                    throw new \RuntimeException('تم رفض ملف قاعدة البيانات لاحتوائه على تعليمة COPY PROGRAM غير الآمنة.');
                }
            }
        } finally {
            fclose($fh);
        }
    }

    private function isSafeZipEntry(string $name): bool
    {
        if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || str_starts_with($name, '\\')) {
            return false;
        }
        if (preg_match('/^[a-zA-Z]:/', $name)) {
            return false;
        }
        $normalized = str_replace('\\', '/', $name);
        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * تهيئة متغيرات البيئة اللازمة لتشغيل العمليات الفرعية (خاصة على Windows).
     *
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private function buildProcessEnvironment(array $extra = []): array
    {
        $env = [];
        foreach (['PATH', 'Path', 'SystemRoot', 'SYSTEMROOT', 'TEMP', 'TMP', 'USERPROFILE', 'HOME', 'PATHEXT', 'ComSpec'] as $key) {
            $val = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);
            if (is_string($val) && $val !== '') {
                $env[$key] = $val;
            }
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $fallbackTmp = storage_path('app/private/tmp');
            if (! is_dir($fallbackTmp)) {
                @mkdir($fallbackTmp, 0700, true);
            }
            $currentTemp = $env['TEMP'] ?? ($env['TMP'] ?? '');
            if ($currentTemp === '' || stripos($currentTemp, 'WINDOWS') !== false || ! is_writable($currentTemp)) {
                $env['TEMP'] = $fallbackTmp;
                $env['TMP'] = $fallbackTmp;
            }
            if (empty($env['SystemRoot']) && empty($env['SYSTEMROOT'])) {
                $env['SystemRoot'] = 'C:\\Windows';
            }
            if (! isset($env['PATH']) && isset($env['Path'])) {
                $env['PATH'] = $env['Path'];
            }
        }

        return array_merge($env, $extra);
    }

    /**
     * @param  array<string, string>  $env
     */
    private function findExecutableInPath(string $binary, array $env): ?string
    {
        $pathVar = $env['PATH'] ?? ($env['Path'] ?? '');
        if ($pathVar === '') {
            return null;
        }

        $names = PHP_OS_FAMILY === 'Windows' && ! str_ends_with(strtolower($binary), '.exe')
            ? [$binary.'.exe', $binary]
            : [$binary];

        foreach (explode(PATH_SEPARATOR, $pathVar) as $dir) {
            $cleanDir = rtrim(trim($dir, " \t\n\r\0\x0B\""), '\\/');
            if ($cleanDir === '') {
                continue;
            }
            foreach ($names as $name) {
                $candidate = $cleanDir.DIRECTORY_SEPARATOR.$name;
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $checksumEntries
     * @return array{count: int, bytes: int}
     */
    private function packDirectoryIntoZip(ZipArchive $zip, string $sourceDir, string $zipPrefix, array &$checksumEntries): array
    {
        if (! is_dir($sourceDir)) {
            return ['count' => 0, 'bytes' => 0];
        }

        $count = 0;
        $bytes = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $pathname = $file->getPathname();
            $rel = str_replace('\\', '/', substr($pathname, strlen($sourceDir) + 1));
            $entryName = $zipPrefix.'/'.$rel;
            $zip->addFile($pathname, $entryName);
            $hash = @hash_file('sha256', $pathname);
            if (is_string($hash) && $hash !== '') {
                $checksumEntries[$entryName] = $hash;
            }
            $count++;
            $bytes += (int) (filesize($pathname) ?: 0);
        }

        return ['count' => $count, 'bytes' => $bytes];
    }

    private function cleanupTempDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
