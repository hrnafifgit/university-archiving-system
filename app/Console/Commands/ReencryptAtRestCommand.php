<?php

namespace App\Console\Commands;

use App\Models\DocumentVersion;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReencryptAtRestCommand extends Command
{
    protected $signature = 'security:reencrypt-at-rest
                            {--rotate : إعادة تشفير السجلات المشفرة بمفتاح قديم باستخدام APP_KEY الحالي}
                            {--dry-run : فحص وإحصاء السجلات والملفات غير المشفرة دون تعديلها}';

    protected $description = 'تشفير السجلات والملفات التاريخية غير المشفرة وتدوير التشفير بمفتاح التطبيق الحالي';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rotate = (bool) $this->option('rotate');

        $empUpdated = $this->processEmployeePii($dryRun, $rotate);
        $chatUpdated = $this->processAiChatMessages($dryRun, $rotate);
        $docsEncrypted = $this->processDocumentFiles($dryRun, $rotate);
        $tmpCleaned = $dryRun ? 0 : EncryptionAtRestService::cleanupExpiredTempFiles(120);

        $modeLabel = $dryRun ? '[DRY-RUN]' : '[APPLIED]';
        $this->info("{$modeLabel} employees_pii={$empUpdated}, ai_chat_messages={$chatUpdated}, document_files={$docsEncrypted}, temp_cleaned={$tmpCleaned}");

        return self::SUCCESS;
    }

    private function processEmployeePii(bool $dryRun, bool $rotate): int
    {
        $updated = 0;
        DB::table('employees')
            ->select(['employee_id', 'national_id', 'phone_number', 'national_id_hash', 'phone_number_hash'])
            ->orderBy('employee_id')
            ->chunkById(200, function ($rows) use ($dryRun, $rotate, &$updated): void {
                foreach ($rows as $row) {
                    $changes = [];

                    foreach (['national_id' => 'national_id_hash', 'phone_number' => 'phone_number_hash'] as $col => $hashCol) {
                        $raw = $row->{$col};
                        if ($raw === null || $raw === '') {
                            continue;
                        }

                        $isPlain = ! str_starts_with((string) $raw, EncryptionAtRestService::STRING_PREFIX);
                        if (! $isPlain && ! $rotate) {
                            continue;
                        }

                        $plain = EncryptionAtRestService::decryptString((string) $raw, 'pii');
                        if ($plain === null || $plain === '') {
                            continue;
                        }

                        // إجبار إعادة التشفير عند التدوير بفك بادئة التشفير أولاً
                        $changes[$col] = EncryptionAtRestService::STRING_PREFIX.base64_encode(
                            EncryptionAtRestService::encryptBytes($plain, 'pii')
                        );
                        $changes[$hashCol] = EncryptionAtRestService::blindIndex($plain, 'pii');
                    }

                    if ($changes !== []) {
                        $updated++;
                        if (! $dryRun) {
                            DB::table('employees')->where('employee_id', $row->employee_id)->update($changes);
                        }
                    }
                }
            }, 'employee_id');

        return $updated;
    }

    private function processAiChatMessages(bool $dryRun, bool $rotate): int
    {
        $updated = 0;
        DB::table('ai_chat_messages')
            ->select(['message_id', 'content'])
            ->orderBy('message_id')
            ->chunkById(200, function ($rows) use ($dryRun, $rotate, &$updated): void {
                foreach ($rows as $row) {
                    $raw = $row->content;
                    if ($raw === null || $raw === '') {
                        continue;
                    }

                    $isPlain = ! str_starts_with((string) $raw, EncryptionAtRestService::STRING_PREFIX);
                    if (! $isPlain && ! $rotate) {
                        continue;
                    }

                    $plain = EncryptionAtRestService::decryptString((string) $raw, 'ai_chat');
                    if ($plain === null || $plain === '') {
                        continue;
                    }

                    $updated++;
                    if (! $dryRun) {
                        $cipher = EncryptionAtRestService::STRING_PREFIX.base64_encode(
                            EncryptionAtRestService::encryptBytes($plain, 'ai_chat')
                        );
                        DB::table('ai_chat_messages')->where('message_id', $row->message_id)->update(['content' => $cipher]);
                    }
                }
            }, 'message_id');

        return $updated;
    }

    private function processDocumentFiles(bool $dryRun, bool $rotate): int
    {
        $encrypted = 0;
        DocumentVersion::query()
            ->orderBy('document_version_id')
            ->chunkById(100, function ($versions) use ($dryRun, $rotate, &$encrypted): void {
                foreach ($versions as $version) {
                    $path = DocumentStorageService::resolvePhysicalPath($version);
                    if (! $path || ! is_file($path)) {
                        continue;
                    }

                    $isEncrypted = EncryptionAtRestService::isEncryptedFile($path);
                    if ($isEncrypted && ! $rotate) {
                        continue;
                    }

                    if (! $dryRun) {
                        if ($isEncrypted) {
                            $tmpDec = EncryptionAtRestService::decryptToTempFile($path, 'document', $version->checksum_sha256);
                            try {
                                EncryptionAtRestService::encryptFileInPlace($tmpDec, 'document');
                                if (! @rename($tmpDec, $path)) {
                                    copy($tmpDec, $path);
                                    @unlink($tmpDec);
                                }
                                @chmod($path, 0600);
                            } finally {
                                if (is_file($tmpDec)) {
                                    @unlink($tmpDec);
                                }
                            }
                        } else {
                            // التحقق من تطابق البصمة الرقمية قبل تشفير الملف التاريخي على القرص
                            if (! empty($version->checksum_sha256)) {
                                $actual = (string) hash_file('sha256', $path);
                                if (! hash_equals(strtolower((string) $version->checksum_sha256), strtolower($actual))) {
                                    $this->warn("تخطي ملف غير متطابق البصمة: {$version->document_version_id}");

                                    continue;
                                }
                            }
                            EncryptionAtRestService::encryptFileInPlace($path, 'document');
                        }
                    }

                    $encrypted++;
                }
            }, 'document_version_id');

        return $encrypted;
    }
}
