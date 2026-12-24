<?php

namespace App\Console\Commands;

use App\Services\BackupIntegrityService;
use Illuminate\Console\Command;

class RestoreBackupCommand extends Command
{
    protected $signature = 'uas:restore
        {filename : اسم ملف النسخة الاحتياطية (uas_backup_*.zip)}
        {--dry-run : فحص وتحليل النسخة فقط دون تعديل أي بيانات أو ملفات}
        {--skip-db : تخطي استعادة قاعدة البيانات}
        {--skip-files : تخطي استعادة ملفات الأرشيف والصور والأصول}
        {--skip-ai : تخطي استعادة بيانات خدمة الذكاء الاصطناعي}
        {--ignore-key-mismatch : المتابعة رغم اختلاف بصمة APP_KEY (خطر فقدان فك التشفير)}
        {--force : تخطي طلب التأكيد التفاعلي}';

    protected $description = 'استعادة نسخة احتياطية شاملة مع فحص SHA-256 وHMAC وchecksums وبصمة مفتاح التشفير وأخذ نسخة أمان قبل الاستعادة';

    public function handle(BackupIntegrityService $backupService): int
    {
        $filename = (string) $this->argument('filename');
        $dryRun = (bool) $this->option('dry-run');
        $skipDb = (bool) $this->option('skip-db');
        $skipFiles = (bool) $this->option('skip-files');
        $skipAi = (bool) $this->option('skip-ai');
        $ignoreKeyMismatch = (bool) $this->option('ignore-key-mismatch');
        $force = (bool) $this->option('force');

        $this->info("1) التحقق من سلامة الحزمة: {$filename}...");
        $verify = $backupService->verifyBackupChecksum($filename);
        if (! $verify['valid']) {
            $this->error('فشل التحقق من سلامة النسخة الاحتياطية!');
            $this->line('  checksum_match: '.($verify['checksum_match'] ? 'OK' : 'FAIL'));
            $this->line('  hmac_match: '.($verify['hmac_match'] ? 'OK' : 'FAIL'));
            $this->line('  zip_intact: '.($verify['zip_intact'] ? 'OK' : 'FAIL'));
            $this->line('  inner_checksums_match: '.($verify['inner_checksums_match'] ? 'OK' : 'FAIL'));
            if (! empty($verify['inner_mismatches'])) {
                $this->line('  mismatches: '.implode(', ', $verify['inner_mismatches']));
            }

            return self::FAILURE;
        }

        $zipFile = $backupService->resolveSafeBackupPath($filename);
        $inspection = $backupService->inspectArchiveFile($zipFile);
        $manifest = is_array($inspection['manifest']) ? $inspection['manifest'] : [];

        $this->info('2) ملخص محتويات النسخة:');
        $this->line('   - schema_version: v'.$inspection['schema_version']);
        $this->line('   - db_dump_method: '.$inspection['db_dump_method'].' ('.$inspection['db_dump_entry'].')');
        $this->line('   - ملفات تخزين وأصول جاهزة للاستعادة: '.$inspection['planned_files_count']);
        $this->line('   - ملفات ذكاء اصطناعي جاهزة للاستعادة: '.$inspection['planned_ai_files_count']);
        $this->line('   - key_fingerprint: '.($inspection['key_fingerprint'] ?? 'غير متوفرة (نسخة قديمة)'));
        if (! empty($manifest['warnings'])) {
            $this->warn('   - تحذيرات مسجلة في النسخة:');
            foreach ($manifest['warnings'] as $w) {
                $this->warn("     * {$w}");
            }
        }

        if ($inspection['key_fingerprint_match'] === false) {
            $this->error('تحذير أمني: بصمة مفتاح التشفير (APP_KEY) في هذه النسخة لا تطابق الخادم الحالي!');
            if (! $dryRun && ! $ignoreKeyMismatch) {
                return self::FAILURE;
            }
        }

        if (! $skipDb && $inspection['db_dump_method'] !== 'pg_dump_sql') {
            $this->error("هذه النسخة تستخدم {$inspection['db_dump_method']} وليست pg_dump_sql الكاملة؛ لا يمكن استعادة البنية الكاملة تلقائياً.");

            return $dryRun ? self::SUCCESS : self::FAILURE;
        }

        if ($dryRun) {
            $this->info('نتيجة الفحص الجاف (Dry-Run): الحزمة سليمة وجاهزة للاستعادة دون تنفيذ أي تعديل.');

            return self::SUCCESS;
        }

        if (! $force && ! $this->confirm('سيتم استبدال البيانات/الملفات الحالية بمحتويات النسخة المختارة (مع أخذ نسخة أمان تلقائية أولاً). هل تريد المتابعة؟')) {
            $this->info('تم إلغاء عملية الاستعادة.');

            return self::SUCCESS;
        }

        try {
            $this->info('3) تنفيذ الاستعادة الكاملة وتجهيز النظام...');
            $result = $backupService->restoreFromArchiveFile($zipFile, [
                'restore_db' => ! $skipDb,
                'restore_files' => ! $skipFiles,
                'restore_ai' => ! $skipAi,
                'ignore_key_mismatch' => $ignoreKeyMismatch,
                'actor' => 'cli',
                'source_name' => $filename,
                'create_safety_backup' => true,
                'use_maintenance_mode' => true,
            ]);

            $this->info("اكتملت الاستعادة بنجاح — الجداول: {$result['tables_restored']} | الملفات: {$result['files_restored']} | AI: {$result['ai_files_restored']} | نسخة الأمان: {$result['safety_backup']}");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('فشلت عملية الاستعادة: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
