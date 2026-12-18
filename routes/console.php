<?php

use Illuminate\Support\Facades\Schedule;

// المهام المجدولة الدورية للنظام
Schedule::command('uas:alerts-scan')->hourly()->withoutOverlapping();
Schedule::command('uas:alerts-scan --monthly')->monthly()->withoutOverlapping();
Schedule::command('uas:backup --keep=14')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('uas:verify-archive')->dailyAt('03:00')->withoutOverlapping();
