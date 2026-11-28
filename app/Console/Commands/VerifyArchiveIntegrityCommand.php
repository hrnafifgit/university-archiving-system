<?php

namespace App\Console\Commands;

use App\Services\BackupIntegrityService;
use Illuminate\Console\Command;

class VerifyArchiveIntegrityCommand extends Command
{
    protected $signature = 'uas:verify-archive';

    protected $description = 'فحص سلامة وتطابق ملفات الأرشيف الرقمي الفيزيائية مع بصمات SHA-256';

    public function handle(BackupIntegrityService $backupService): int
    {
        $report = $backupService->verifyArchiveIntegrity();
        $this->info("نتيجة فحص الأرشيف: الإجمالي {$report['total_versions']} | السليمة {$report['healthy_count']} | الملاحظات {$report['issues_count']}");

        return self::SUCCESS;
    }
}
