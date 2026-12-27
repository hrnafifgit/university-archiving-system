<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\SystemPolicy;
use App\Services\AuditLogService;
use App\Services\BackupIntegrityService;
use App\Services\OperationalAlertService;
use App\Services\ReferenceCacheService;
use App\Services\SystemPolicyService;
use App\Support\Realtime\RealtimeDispatcher;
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
    public function index(Request $request, BackupIntegrityService $backupService)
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

        $policies = SystemPolicyService::all()->values();

        $viewData = compact(
            'dbHealth',
            'queueStats',
            'cacheStats',
            'runtime',
            'scheduledTasks',
            'policies'
        );

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            return response()->json([
                'ok' => true,
                'html' => view('maintenance.partials._system_workspace', $viewData)->render(),
            ]);
        }

        return view('maintenance.system', $viewData);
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
                $stats = $alertService->scanDailyPersistedAlerts();
                $snapshot = $alertService->scanAndCache(true);
                $message = 'تم مسح وتحديث كافة تنبيهات النظام ('.count($snapshot['items'] ?? [])." تنبيه، حُدّث {$stats['upserted']}، حُذف {$stats['deleted']}).";
                break;

            case 'verify_archive':
                $report = $backupService->verifyArchiveIntegrity();
                $message = "تم فحص الأرشيف: {$report['healthy_count']} سليم من أصل {$report['total_versions']}.";
                break;

            default:
                $message = 'تم التنفيذ.';
        }

        AuditLogService::log('SYSTEM_MAINTENANCE_RUN', 'system', null, null, ['task' => $task]);
        $user = $this->currentUser();
        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'task' => $task, 'message' => $message]);
        }

        return redirect()->route('maintenance.system.index')->with('success', $message);
    }

    public function retryFailed(string $id)
    {
        $user = $this->authorizeSystemOwner();
        if (! Schema::hasTable('failed_jobs')) {
            if (request()->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'جدول المهام الفاشلة غير متاح.'], 422);
            }

            return back()->with('error', 'جدول المهام الفاشلة غير متاح.');
        }

        if (ctype_digit($id)) {
            $job = DB::table('failed_jobs')->where('id', (int) $id)->first();
        } elseif (Str::isUuid($id)) {
            $job = DB::table('failed_jobs')->where('uuid', $id)->first();
        } else {
            if (request()->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'معرف المهمة الفاشلة غير صالح.'], 422);
            }

            return back()->with('error', 'معرف المهمة الفاشلة غير صالح.');
        }
        if (! $job) {
            if (request()->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'المهمة الفاشلة غير موجودة.'], 404);
            }

            return back()->with('error', 'المهمة الفاشلة غير موجودة.');
        }

        Artisan::call('queue:retry', ['id' => [$job->uuid ?: (string) $job->id]]);
        AuditLogService::log('FAILED_JOB_RETRY', 'failed_jobs', (string) $job->id);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        $message = 'تمت إعادة جدولة المهمة في الطابور بنجاح.';
        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function flushFailed()
    {
        $user = $this->authorizeSystemOwner();
        Artisan::call('queue:flush');
        AuditLogService::log('FAILED_JOBS_FLUSH', 'failed_jobs', null);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        $message = 'تم تفريغ سجل المهام الفاشلة بالكامل.';
        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function updatePolicies(Request $request)
    {
        $user = $this->authorizeSystemOwner();
        $policies = SystemPolicy::all()->keyBy('policy_key');
        $rules = [];
        foreach ($policies as $key => $policy) {
            if ($policy->value_type === 'mode') {
                $rules["policies.{$key}"] = 'required|in:block,warn,off';
            } elseif ($policy->value_type === 'integer') {
                $rules["policies.{$key}"] = 'required|integer|min:0|max:100';
            } else {
                $rules["policies.{$key}"] = 'nullable|in:0,1';
            }
        }

        $validated = $request->validate($rules);
        $now = now();
        $updated = [];
        foreach ($policies as $key => $policy) {
            if (! array_key_exists($key, $validated['policies'] ?? [])) {
                continue;
            }
            $newVal = (string) $validated['policies'][$key];
            if ($policy->policy_value !== $newVal) {
                $policy->update([
                    'policy_value' => $newVal,
                    'updated_at' => $now,
                ]);
                $updated[$key] = $newVal;
            }
        }

        SystemPolicyService::clearCache();
        ReferenceCacheService::clearCache();
        AuditLogService::log('SYSTEM_POLICIES_UPDATE', 'system_policies', null, null, $updated);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        $message = 'تم حفظ سياسات وضوابط الكادر بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'updated' => $updated]);
        }

        return redirect()->route('maintenance.system.index')->with('success', $message);
    }
}
