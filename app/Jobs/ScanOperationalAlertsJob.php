<?php

namespace App\Jobs;

use App\Services\OperationalAlertService;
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
        $alertService->scanAndCache(true);
    }
}
