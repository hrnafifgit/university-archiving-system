<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\BackupIntegrityService;
use App\Services\OperationalAlertService;
use App\Services\ReferenceCacheService;
use App\Support\StaffConstants;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * شاشة تشخيص صحة النظام، محرك البحث، الكاش، المهام المجدولة، والطوابير (Stage 9).
 */
class SystemHealthController extends Controller
{
    public function index(BackupIntegrityService $backupService)
    {
        $this->authorizeSystemOwner();
        $dbHealth = [
            'driver' => DB::getDriverName(),
            'version' => '—',
            'db_size_mb' => 0.0,
            'pg_trgm_version' => null,
            'pg_trgm_indexes' => 0,
            'active_connections' => null,
        ];

        try {
            if ($dbHealth['driver'] === 'pgsql') {
                $dbHealth['version'] = (string) (DB::selectOne('SELECT version() as v')?->v ?? 'PostgreSQL');
                $sizeRow = DB::selectOne('SELECT pg_database_size(current_database()) as bytes');
                $dbHealth['db_size_mb'] = round(((float) ($sizeRow->bytes ?? 0)) / (1024 * 1024), 2);
                $ext = DB::selectOne("SELECT extversion FROM pg_extension WHERE extname = 'pg_trgm'");
                $dbHealth['pg_trgm_version'] = $ext?->extversion ? (string) $ext->extversion : null;
                $idx = DB::selectOne("SELECT COUNT(*) as cnt FROM pg_indexes WHERE schemaname = 'public' AND indexdef ILIKE '%gin%trgm%'");
                $dbHealth['pg_trgm_indexes'] = (int) ($idx->cnt ?? 0);
                $conn = DB::selectOne('SELECT COUNT(*) as cnt FROM pg_stat_activity WHERE datname = current_database()');
                $dbHealth['active_connections'] = (int) ($conn->cnt ?? 0);
            }
        } catch (\Throwable) {
            // Keep safe fallback diagnostics
        }

        $queueStats = [
            'connection' => (string) config('queue.default', 'sync'),
            'pending_jobs' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0,
            'failed_jobs_count' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'failed_jobs' => Schema::hasTable('failed_jobs')
                ? DB::table('failed_jobs')->orderByDesc('failed_at')->limit(15)->get(['id', 'uuid', 'connection', 'queue', 'failed_at', 'exception'])
                : collect(),
        ];

        $cacheStats = [
            'driver' => (string) config('cache.default', 'database'),
            'stats_version' => (int) Cache::get('uas_stats_version', 1),
            'ref_version' => ReferenceCacheService::version(),
        ];

        $storagePath = storage_path('app/private');
        if (! is_dir($storagePath)) {
            $storagePath = base_path();
        }
        $freeBytes = @disk_free_space($storagePath) ?: 0;
        $totalBytes = @disk_total_space($storagePath) ?: 0;

        $runtime = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'app_env' => (string) config('app.env'),
            'app_debug' => (bool) config('app.debug'),
            'timezone' => (string) config('app.timezone'),
            'disk_free_gb' => round($freeBytes / (1024 * 1024 * 1024), 2),
            'disk_total_gb' => round($totalBytes / (1024 * 1024 * 1024), 2),
            'backups_count' => count($backupService->listBackups()),
        ];

        $scheduledTasks = [];
        try {
            $events = app(Schedule::class)->events();
            foreach ($events as $event) {
                $scheduledTasks[] = [
                    'command' => $event->command ?: ($event->description ?: 'Scheduled Closure'),
                    'expression' => $event->expression,
                    'timezone' => $event->timezone ?: config('app.timezone'),
                ];
            }
        } catch (\Throwable) {
            // ignore
        }

        return view('maintenance.system', compact(
            'dbHealth',
            'queueStats',
            'cacheStats',
            'runtime',
            'scheduledTasks'
        ));
    }

    public function runTask(Request $request, OperationalAlertService $alertService, BackupIntegrityService $backupService)
    {
        $this->authorizeSystemOwner();
        $validated = $request->validate([
            'task' => 'required|in:clear_cache,alerts_scan,verify_archive',
        ]);

        $task = $validated['task'];

        switch ($task) {
            case 'clear_cache':
                StaffConstants::clearStatsCache();
                ReferenceCacheService::clearCache();
                Artisan::call('view:clear');
                $message = 'تم تصفير ذاكرة الإحصاءات والمراجع والعروض المترجمة بنجاح.';
                break;

            case 'alerts_scan':
                $snapshot = $alertService->scanAndCache(true);
                $message = 'تم مسح وتحديث التنبيهات التشغيلية ('.count($snapshot['items'] ?? []).' تنبيه).';
                break;

            case 'verify_archive':
                $report = $backupService->verifyArchiveIntegrity();
                $message = "تم فحص الأرشيف: {$report['healthy_count']} سليم من أصل {$report['total_versions']}.";
                break;

            default:
                $message = 'تم التنفيذ.';
        }

        AuditLogService::log('SYSTEM_MAINTENANCE_RUN', 'system', null, null, ['task' => $task]);

        return redirect()->route('maintenance.system.index')->with('success', $message);
    }

    public function retryFailed(string $id)
    {
        $this->authorizeSystemOwner();
        if (! Schema::hasTable('failed_jobs')) {
            return back()->with('error', 'جدول المهام الفاشلة غير متاح.');
        }

        if (ctype_digit($id)) {
            $job = DB::table('failed_jobs')->where('id', (int) $id)->first();
        } elseif (Str::isUuid($id)) {
            $job = DB::table('failed_jobs')->where('uuid', $id)->first();
        } else {
            return back()->with('error', 'معرف المهمة الفاشلة غير صالح.');
        }
        if (! $job) {
            return back()->with('error', 'المهمة الفاشلة غير موجودة.');
        }

        Artisan::call('queue:retry', ['id' => [$job->uuid ?: (string) $job->id]]);
        AuditLogService::log('FAILED_JOB_RETRY', 'failed_jobs', (string) $job->id);

        return back()->with('success', 'تمت إعادة جدولة المهمة في الطابور بنجاح.');
    }

    public function flushFailed()
    {
        $this->authorizeSystemOwner();
        Artisan::call('queue:flush');
        AuditLogService::log('FAILED_JOBS_FLUSH', 'failed_jobs', null);

        return back()->with('success', 'تم تفريغ سجل المهام الفاشلة بالكامل.');
    }
}
