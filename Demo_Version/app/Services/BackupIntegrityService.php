<?php

namespace App\Services;

use App\Models\DocumentVersion;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * خدمة النسخ الاحتياطي المؤتمت (PostgreSQL + ملفات الأرشيف) وفحص سلامة الوثائق والبصمة الرقمية SHA-256.
 */
class BackupIntegrityService
{
    public const BACKUP_FILENAME_REGEX = '/^uas_backup_[0-9]{8}_[0-9]{6}(?:_[a-zA-Z0-9]+)?\.zip$/';

    /**
     * إنشاء نسخة احتياطية كاملة في مجلد storage/app/private/backups وحساب SHA-256 لها.
     *
     * @return array<string, mixed>
     */
    public function createBackup(bool $includeArchives = true, string $actorName = 'system'): array
    {
        $backupDir = $this->backupDirectory();
        if (! is_dir($backupDir)) {
            mkdir($backupDir, 0775, true);
        }

        $stamp = now()->format('Ymd_His');
        $zipFilename = "uas_backup_{$stamp}.zip";
        if (file_exists($backupDir.DIRECTORY_SEPARATOR.$zipFilename)) {
            $zipFilename = "uas_backup_{$stamp}_".Str::lower(Str::random(4)).'.zip';
        }
        $zipPath = $backupDir.DIRECTORY_SEPARATOR.$zipFilename;

        $tmpDir = storage_path('app/private/tmp/bkp_'.Str::uuid());
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        try {
            $dbDumpInfo = $this->dumpDatabase($tmpDir);
            $archiveFilesCount = 0;

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('تعذر فتح حزمة النسخ الاحتياطي (ZIP).');
            }

            $zip->addFile($dbDumpInfo['path'], $dbDumpInfo['entry']);

            if ($includeArchives) {
                $archiveFilesCount += $this->packDirectoryIntoZip(
                    $zip,
                    storage_path('app/private/archives'),
                    'storage_archives'
                );
                $archiveFilesCount += $this->packDirectoryIntoZip(
                    $zip,
                    storage_path('app/private/photos'),
                    'storage_photos'
                );
                $archiveFilesCount += $this->packDirectoryIntoZip(
                    $zip,
                    storage_path('app/public/photos'),
                    'storage_photos_legacy'
                );
            }

            $manifest = [
                'app_name' => config('app.name', 'UAS'),
                'created_at' => now()->toIso8601String(),
                'created_by' => $actorName,
                'db_connection' => config('database.default'),
                'db_dump_method' => $dbDumpInfo['method'],
                'db_dump_entry' => $dbDumpInfo['entry'],
                'include_archives' => $includeArchives,
                'archived_files_count' => $archiveFilesCount,
            ];

            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $zip->close();

            EncryptionAtRestService::encryptFileInPlace($zipPath, 'backup');

            $sha256 = hash_file('sha256', $zipPath);
            $hmacSha256 = EncryptionAtRestService::computeFileHmac($zipPath, 'backup');
            $sizeBytes = filesize($zipPath) ?: 0;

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
                json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );

            AuditLogService::log('SYSTEM_BACKUP_CREATE', 'system_backups', null, null, [
                'filename' => $zipFilename,
                'size_bytes' => $sizeBytes,
                'sha256' => $sha256,
                'method' => $dbDumpInfo['method'],
                'archived_files_count' => $archiveFilesCount,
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
            $items[] = [
                'filename' => $name,
                'size_bytes' => $meta['size_bytes'] ?? (filesize($path) ?: 0),
                'sha256' => $meta['sha256'] ?? hash_file('sha256', $path),
                'db_dump_method' => $meta['db_dump_method'] ?? 'unknown',
                'include_archives' => $meta['include_archives'] ?? true,
                'archived_files_count' => $meta['archived_files_count'] ?? 0,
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
     * التحقق من سلامة النسخة الاحتياطية (تطابق بصمة SHA-256 وفحص ZIP الداخلي).
     *
     * @return array{valid: bool, filename: string, checksum_match: bool, zip_intact: bool, actual_sha256: string, expected_sha256: ?string}
     */
    public function verifyBackupChecksum(string $filename): array
    {
        $path = $this->resolveSafeBackupPath($filename);
        $metaPath = $path.'.meta.json';
        $meta = file_exists($metaPath) ? json_decode(file_get_contents($metaPath) ?: '{}', true) : [];

        $actualSha = hash_file('sha256', $path);
        $expectedSha = $meta['sha256'] ?? null;
        $checksumMatch = $expectedSha ? hash_equals($expectedSha, $actualSha) : true;

        $expectedHmac = $meta['hmac_sha256'] ?? null;
        $hmacMatch = $expectedHmac
            ? hash_equals($expectedHmac, EncryptionAtRestService::computeFileHmac($path, 'backup'))
            : true;

        $zipPathToCheck = $path;
        $tempDecrypted = null;
        $decryptOk = true;
        if (EncryptionAtRestService::isEncryptedFile($path)) {
            try {
                $tempDecrypted = EncryptionAtRestService::decryptToTempFile($path, 'backup');
                $zipPathToCheck = $tempDecrypted;
            } catch (\Throwable) {
                $decryptOk = false;
            }
        }

        $zipIntact = false;
        if ($decryptOk) {
            $zip = new ZipArchive;
            $zipIntact = $zip->open($zipPathToCheck, ZipArchive::CHECKCONS) === true;
            if ($zipIntact) {
                $zip->close();
            }
        }
        if ($tempDecrypted && file_exists($tempDecrypted)) {
            @unlink($tempDecrypted);
        }

        $valid = $checksumMatch && $hmacMatch && $decryptOk && $zipIntact;

        AuditLogService::log('SYSTEM_BACKUP_VERIFY', 'system_backups', null, null, [
            'filename' => basename($path),
            'valid' => $valid,
            'checksum_match' => $checksumMatch,
            'zip_intact' => $zipIntact,
        ]);

        return [
            'valid' => $valid,
            'filename' => basename($path),
            'checksum_match' => $checksumMatch,
            'zip_intact' => $zipIntact,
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
     *
     * @return array<string, mixed>
     */
    public function verifyArchiveIntegrity(): array
    {
        $versions = DocumentVersion::with('document.employee')->orderByDesc('uploaded_at')->get();

        $healthy = 0;
        $missingFiles = [];
        $checksumMismatches = [];

        foreach ($versions as $version) {
            $physicalPath = DocumentStorageService::resolvePhysicalPath($version);
            if (! $physicalPath || ! file_exists($physicalPath)) {
                $missingFiles[] = [
                    'version_id' => $version->document_version_id,
                    'document_title' => $version->document?->document_title ?? 'غير محدد',
                    'employee_name' => $version->document?->employee?->full_name_ar ?? 'سجل عام',
                    'file_name' => $version->original_file_name,
                    'storage_key' => $version->storage_key,
                ];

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
            'mismatch_count' => count($checksumMismatches),
            'issues_count' => count($missingFiles) + count($checksumMismatches),
            'missing_files' => array_slice($missingFiles, 0, 50),
            'checksum_mismatches' => array_slice($checksumMismatches, 0, 50),
        ];

        $dir = $this->backupDirectory();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(
            $dir.DIRECTORY_SEPARATOR.'last_integrity_report.json',
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        AuditLogService::log('ARCHIVE_INTEGRITY_SCAN', 'document_versions', null, null, [
            'total_versions' => $report['total_versions'],
            'healthy_count' => $report['healthy_count'],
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
            }
        }

        $integrity = $this->getLatestIntegrityReport();

        return [
            'needs_backup' => $needsBackup,
            'backup_message' => $backupMsg,
            'integrity_issues_count' => (int) ($integrity['issues_count'] ?? 0),
            'integrity_checked_at' => $integrity['checked_at'] ?? null,
        ];
    }

    public function backupDirectory(): string
    {
        return storage_path('app/private/backups');
    }

    /**
     * تصدير قاعدة البيانات عبر pg_dump إن أمكن، أو كلقطة JSON مهيكلة عند عدم توفر الأداة.
     *
     * @return array{path: string, entry: string, method: string}
     */
    private function dumpDatabase(string $tmpDir): array
    {
        $driver = config('database.default');
        $pgDumpBin = $this->resolvePgDumpBinary();

        if ($driver === 'pgsql' && $pgDumpBin !== null) {
            $sqlPath = $tmpDir.DIRECTORY_SEPARATOR.'database_backup.sql';
            $conn = config('database.connections.pgsql', []);

            $databaseUrl = config('database.connections.pgsql.url');
            $env = [];

            if (! empty($databaseUrl)) {
                $args = [$pgDumpBin, '--no-owner', '--no-privileges', '-f', $sqlPath, $databaseUrl];
            } else {
                $host = $conn['host'] ?? '127.0.0.1';
                $port = (string) ($conn['port'] ?? '5432');
                $db = $conn['database'] ?? 'postgres';
                $user = $conn['username'] ?? 'postgres';
                $pass = (string) ($conn['password'] ?? '');

                $env['PGPASSWORD'] = $pass;
                $args = [
                    $pgDumpBin,
                    '-h', $host,
                    '-p', $port,
                    '-U', $user,
                    '--no-owner',
                    '--no-privileges',
                    '-f', $sqlPath,
                    $db,
                ];
            }

            $process = new Process($args, base_path(), $env, null, 120);
            $process->run();

            if ($process->isSuccessful() && file_exists($sqlPath) && filesize($sqlPath) > 0) {
                return [
                    'path' => $sqlPath,
                    'entry' => 'database_backup.sql',
                    'method' => 'pg_dump_sql',
                ];
            }
        }

        // مسار بديل موثوق: لقطة JSON لجميع الجداول النظامية إذا لم يتوفر pg_dump
        $jsonPath = $tmpDir.DIRECTORY_SEPARATOR.'database_snapshot.json';
        $tables = Schema::getTableListing();
        $dump = [
            'exported_at' => now()->toIso8601String(),
            'driver' => $driver,
            'tables' => [],
        ];

        foreach ($tables as $table) {
            $cleanTable = str_contains($table, '.') ? substr($table, strpos($table, '.') + 1) : $table;
            $dump['tables'][$cleanTable] = DB::table($cleanTable)->get()->map(fn ($r) => (array) $r)->all();
        }

        file_put_contents($jsonPath, json_encode($dump, JSON_UNESCAPED_UNICODE));

        return [
            'path' => $jsonPath,
            'entry' => 'database_snapshot.json',
            'method' => 'json_snapshot',
        ];
    }

    private function resolvePgDumpBinary(): ?string
    {
        $configured = env('PG_DUMP_PATH');
        if (! empty($configured) && file_exists($configured)) {
            return $configured;
        }

        $candidates = [
            'pg_dump',
            '/usr/bin/pg_dump',
            '/usr/local/bin/pg_dump',
        ];

        foreach (glob('C:\\Program Files\\PostgreSQL\\*\\bin\\pg_dump.exe') ?: [] as $winPath) {
            $candidates[] = $winPath;
        }

        foreach ($candidates as $bin) {
            if (str_contains($bin, DIRECTORY_SEPARATOR) || str_contains($bin, '/')) {
                if (file_exists($bin)) {
                    return $bin;
                }

                continue;
            }

            $check = new Process([PHP_OS_FAMILY === 'Windows' ? 'where' : 'which', $bin]);
            $check->run();
            if ($check->isSuccessful()) {
                return trim(strtok($check->getOutput(), "\r\n"));
            }
        }

        return null;
    }

    private function packDirectoryIntoZip(ZipArchive $zip, string $sourceDir, string $zipPrefix): int
    {
        if (! is_dir($sourceDir)) {
            return 0;
        }

        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($sourceDir) + 1));
            $zip->addFile($file->getPathname(), $zipPrefix.'/'.$rel);
            $count++;
        }

        return $count;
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
