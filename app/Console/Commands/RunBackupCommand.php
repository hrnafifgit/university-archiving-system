<?php

namespace App\Console\Commands;

use App\Services\BackupIntegrityService;
use Illuminate\Console\Command;

class RunBackupCommand extends Command
{
    protected $signature = 'uas:backup {--no-archives : النسخ الاحتياطي لقاعدة البيانات فقط دون ملفات الأرشيف} {--keep=14 : عدد النسخ المحتفظ بها}';

    protected $description = 'إنشاء نسخة احتياطية مضغوطة لقاعدة البيانات والأرشيف مع بصمة SHA-256 وتنظيف النسخ الأقدم';

    public function handle(BackupIntegrityService $backupService): int
    {
        $includeArchives = ! $this->option('no-archives');
        $keep = max(1, (int) $this->option('keep'));

        $meta = $backupService->createBackup($includeArchives, 'scheduler');
        $pruned = $backupService->pruneOldBackups($keep);

        $this->info("تم إنشاء النسخة الاحتياطية: {$meta['filename']} ({$meta['db_dump_method']}) — SHA256: {$meta['sha256']}");
        if ($pruned > 0) {
            $this->comment("تم تدوير وحذف {$pruned} نسخة قديمة.");
        }

        return self::SUCCESS;
    }
}
