<?php

namespace App\Console\Commands;

use App\Jobs\ScanOperationalAlertsJob;
use App\Services\OperationalAlertService;
use Illuminate\Console\Command;

class ScanOperationalAlertsCommand extends Command
{
    protected $signature = 'uas:alerts-scan {--daily : تشغيل الفحص اليومي وتحديث/حذف تنبيهات جدول alerts} {--monthly : اسم بديل للفحص الدوري لتحديث وحذف تنبيهات جدول alerts} {--queue : Dispatch scan onto the queue instead of running synchronously}';

    protected $description = 'فحص وتحديث التنبيهات اليومية والتشغيلية (استحقاق التقاعد: سن 60 للذكر/55 للأنثى أو 35 سنة خدمة، عقود الساعات، الوثائق الإلزامية، الهوية، الصورة، المؤهلات بدون وثيقة، الصلاحيات، طلبات التعديل)';

    public function handle(OperationalAlertService $alertService): int
    {
        if ($this->option('queue')) {
            ScanOperationalAlertsJob::dispatch();
            $this->info('تمت جدولة مهمة فحص التنبيهات في الطابور بنجاح.');

            return self::SUCCESS;
        }

        if ($this->option('daily') || $this->option('monthly')) {
            $stats = $alertService->scanDailyPersistedAlerts();
            $this->info("اكتمل الفحص اليومي للتنبيهات: تم إنشاء/تحديث {$stats['upserted']} تنبيه، وحذف {$stats['deleted']} تنبيه تمت معالجته.");

            return self::SUCCESS;
        }

        $stats = $alertService->scanDailyPersistedAlerts();
        $result = $alertService->scanAndCache(true);
        $this->info('اكتمل فحص التنبيهات: رُصد '.count($result['items'])." تنبيه فوري، حُدّث {$stats['upserted']}، وحُذف {$stats['deleted']}.");

        return self::SUCCESS;
    }
}
