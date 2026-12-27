<?php

namespace App\Jobs;

use App\Events\Realtime\OperationalAlertsUpdated;
use App\Services\OperationalAlertService;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * مهمة طابور لإعادة فحص وتحديث لقطة التنبيهات التشغيلية في الخلفية.
 */
class ScanOperationalAlertsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function handle(OperationalAlertService $alertService): void
    {
        $alertService->scanDailyPersistedAlerts();
        $alertService->scanAndCache(true);

        RealtimeDispatcher::dispatch(new OperationalAlertsUpdated('background_scan'));
    }
}
