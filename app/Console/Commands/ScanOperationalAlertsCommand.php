<?php

namespace App\Console\Commands;

use App\Jobs\ScanOperationalAlertsJob;
use App\Services\OperationalAlertService;
use Illuminate\Console\Command;

class ScanOperationalAlertsCommand extends Command
{
    protected $signature = 'uas:alerts-scan {--monthly : توليد وتحديث تنبيهات جدول alerts الشهرية} {--queue : Dispatch scan onto the queue instead of running synchronously}';

    protected $description = 'فحص وتحديث التنبيهات التشغيلية والشهرية (التقاعد 35 سنة، عقود الساعات، الوثائق الإلزامية، الصلاحيات، طلبات التعديل)';

    public function handle(OperationalAlertService $alertService): int
    {
        if ($this->option('queue')) {
            ScanOperationalAlertsJob::dispatch();
            $this->info('تمت جدولة مهمة فحص التنبيهات في الطابور بنجاح.');

            return self::SUCCESS;
        }

        if ($this->option('monthly')) {
            $stats = $alertService->scanMonthlyPersistedAlerts();
            $this->info("اكتمل الفحص الشهري للتنبيهات: تم إنشاء/تحديث {$stats['upserted']} تنبيه.");

            return self::SUCCESS;
        }

        $alertService->scanMonthlyPersistedAlerts();
        $result = $alertService->scanAndCache(true);
        $this->info('اكتمل فحص التنبيهات التشغيلية: تم رصد '.count($result['items']).' تنبيه.');

        return self::SUCCESS;
    }
}
