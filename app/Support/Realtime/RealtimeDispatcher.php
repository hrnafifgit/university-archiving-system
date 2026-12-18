<?php

namespace App\Support\Realtime;

use App\Events\Realtime\SidebarTabUpdated;
use App\Services\ActivityNotificationService;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * منسّق البث اللحظي الموحد:
 * - ينفذ البث بعد التزام قاعدة البيانات (afterCommit) لضمان قراءة البيانات الحديثة.
 * - يدعم كبت الضجيج أثناء الاستيراد الجماعي (withoutBurst) وتخفيف التكرار (throttle).
 * - يعزل أخطاء الاتصال بخادم البث حتى لا تتعطل أي معاملة أعمال أساسية.
 */
final class RealtimeDispatcher
{
    private static int $burstDepth = 0;

    public static function isSuppressed(): bool
    {
        return self::$burstDepth > 0;
    }

    /**
     * تنفيذ عملية مجمعة مع كبت البث الفردي المتكرر داخلها.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutBurst(callable $callback): mixed
    {
        self::$burstDepth++;
        try {
            return $callback();
        } finally {
            self::$burstDepth = max(0, self::$burstDepth - 1);
        }
    }

    /**
     * بث الحدث بعد التزام المعاملة الحالية في قاعدة البيانات (إن وُجدت).
     */
    public static function dispatch(ShouldBroadcast $event, bool $respectBurstSuppression = true): void
    {
        if ($respectBurstSuppression && self::$burstDepth > 0) {
            return;
        }

        $send = static function () use ($event): void {
            if ($event instanceof SidebarTabUpdated && ($event->notificationId === null || $event->notificationId === '')) {
                ActivityNotificationService::enrichAndPersistEvent($event);
            }

            if (config('broadcasting.default', 'null') === 'null') {
                return;
            }

            if ($event instanceof SidebarTabUpdated && is_array($event->targetUserIds) && empty($event->targetUserIds)) {
                return;
            }

            if (Cache::has('uas_reverb_circuit_open')) {
                return;
            }

            try {
                event($event);
            } catch (Throwable $e) {
                Cache::put('uas_reverb_circuit_open', 1, 15);
                Log::warning('تعذر بث الحدث اللحظي ['.class_basename($event).']: '.$e->getMessage());
            }
        };

        try {
            if (DB::transactionLevel() > 0) {
                DB::afterCommit($send);

                return;
            }
        } catch (Throwable) {
            // في حال عدم تهيئة اتصال قاعدة البيانات أثناء اختبارات معزولة
        }

        $send();
    }

    /**
     * بث مشروط بعتبة زمنية قصيرة لتجميع الإشارات المتتالية لنفس النطاق.
     */
    public static function dispatchThrottled(string $throttleKey, int $seconds, callable $eventFactory): void
    {
        if (self::$burstDepth > 0) {
            return;
        }

        $send = static function () use ($throttleKey, $seconds, $eventFactory): void {
            try {
                $cacheKey = 'uas_rt_throttle:'.$throttleKey;
                if (! Cache::add($cacheKey, 1, max(1, $seconds))) {
                    return;
                }
                $event = $eventFactory();
                if (! ($event instanceof ShouldBroadcast)) {
                    return;
                }
                if ($event instanceof SidebarTabUpdated && ($event->notificationId === null || $event->notificationId === '')) {
                    ActivityNotificationService::enrichAndPersistEvent($event);
                }
                if (config('broadcasting.default', 'null') === 'null') {
                    return;
                }
                if ($event instanceof SidebarTabUpdated && is_array($event->targetUserIds) && empty($event->targetUserIds)) {
                    return;
                }
                if (Cache::has('uas_reverb_circuit_open')) {
                    return;
                }
                event($event);
            } catch (Throwable $e) {
                Cache::put('uas_reverb_circuit_open', 1, 15);
                Log::warning('تعذر البث المؤقت ['.$throttleKey.']: '.$e->getMessage());
            }
        };

        try {
            if (DB::transactionLevel() > 0) {
                DB::afterCommit($send);

                return;
            }
        } catch (Throwable) {
            // fallback
        }

        $send();
    }
}
