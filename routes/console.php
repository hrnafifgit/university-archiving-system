<?php

use Illuminate\Support\Facades\Schedule;

// المهام المجدولة الدورية للنظام
$backupDailyAt = (string) env('BACKUP_DAILY_AT', '00:00');
$backupKeepCount = max(1, (int) env('BACKUP_KEEP_COUNT', 30));
Schedule::command('uas:alerts-scan')->hourly()->withoutOverlapping();
Schedule::command('uas:alerts-scan --daily')
    ->dailyAt('01:00')
    ->timezone((string) config('app.timezone', 'Asia/Aden'))
    ->withoutOverlapping();
Schedule::command("uas:backup --strict-pg-dump --keep={$backupKeepCount}")
    ->dailyAt($backupDailyAt)
    ->timezone((string) config('app.timezone', 'Asia/Aden'))
    ->withoutOverlapping();
Schedule::command('uas:verify-archive')->dailyAt('03:00')->withoutOverlapping();
