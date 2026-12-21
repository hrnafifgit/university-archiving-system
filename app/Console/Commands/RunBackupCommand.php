<?php

namespace App\Console\Commands;

use App\Services\BackupIntegrityService;
use Illuminate\Console\Command;

class RunBackupCommand extends Command
{
    protected $signature = 'uas:backup
        {--no-archives : النسخ الاحتياطي لقاعدة البيانات فقط دون ملفات الأرشيف}
        {--no-ai : استبعاد بيانات خدمة الذكاء الاصطناعي (AI/data + AI/RAG)}
        {--no-settings : استبعاد لقطة الإعدادات غير السرية ومعلومات البيئة}
        {--strict-pg-dump : إيقاف النسخ كفشل صريح بدلاً من التراجع إلى json_snapshot عند تعذر pg_dump}
        {--keep=14 : عدد النسخ المحتفظ بها}';

    protected $description = 'إنشاء نسخة احتياطية شاملة ومشفّرة (PostgreSQL + الأرشيف + الصور + المعلّق + الإعدادات + AI) مع بصمة SHA-256 وHMAC';

    public function handle(BackupIntegrityService $backupService): int
    {
        $includeArchives = ! $this->option('no-archives');
        $includeAi = ! $this->option('no-ai');
        $includeSettings = ! $this->option('no-settings');
        $strictPgDump = (bool) $this->option('strict-pg-dump');
        $keep = max(1, (int) $this->option('keep'));

        $meta = $backupService->createBackup($includeArchives, 'scheduler', $includeAi, $includeSettings, $strictPgDump);
        $pruned = $backupService->pruneOldBackups($keep);

        $this->info("تم إنشاء النسخة الاحتياطية: {$meta['filename']} (v{$meta['schema_version']} / {$meta['db_dump_method']}) — أرشيف: {$meta['archived_files_count']} — AI: {$meta['ai_files_count']} — SHA256: {$meta['sha256']}");
        if (! empty($meta['warnings'])) {
            foreach ($meta['warnings'] as $warning) {
                $this->warn("تحذير: {$warning}");
            }
        }
        if ($pruned > 0) {
            $this->comment("تم تدوير وحذف {$pruned} نسخة قديمة.");
        }

        return self::SUCCESS;
    }
}
