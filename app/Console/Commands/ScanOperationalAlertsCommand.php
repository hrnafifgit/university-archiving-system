<?php

namespace App\Console\Commands;

use App\Jobs\ScanOperationalAlertsJob;
use App\Services\OperationalAlertService;
use Illuminate\Console\Command;

class ScanOperationalAlertsCommand extends Command
{
    protected $signature = 'uas:alerts-scan {--queue : Dispatch scan onto the queue instead of running synchronously}';

    protected $description = 'فحص وتحديث التنبيهات التشغيلية (عقود الساعات، طلبات التعديل، كشوف الرواتب، صحة النسخ الاحتياطي)';

    public function handle(OperationalAlertService $alertService): int
    {
        if ($this->option('queue')) {
            ScanOperationalAlertsJob::dispatch();
            $this->info('تمت جدولة مهمة فحص التنبيهات في الطابور بنجاح.');

            return self::SUCCESS;
        }

        $result = $alertService->scanAndCache(true);
        $this->info('اكتمل فحص التنبيهات التشغيلية: تم رصد ' . count($result['items']) . ' تنبيه.');

        return self::SUCCESS;
    }
}
