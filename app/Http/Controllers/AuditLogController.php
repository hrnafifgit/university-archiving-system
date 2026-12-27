<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\BrowseLimitService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AuditLogController extends Controller
{
    /**
     * سجل التدقيق والرقابة الأمنية والعمليات (Audit Trail)
     */
    public function index(Request $request): View|JsonResponse
    {
        $this->authorizeSystemOwner();
        $query = AuditLog::with('user.employee');

        if ($request->filled('action_code')) {
            $query->where('action_code', $request->action_code);
        }

        if ($request->filled('entity_name')) {
            $query->where('entity_name', $request->entity_name);
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $pattern = ArabicSearchService::likePattern($s);
            $isPgsql = DB::getDriverName() === 'pgsql';
            $op = $isPgsql ? 'ilike' : 'like';

            // مطابقة الكلمات المفتاحية باللغة العربية مع رموز العمليات والكيانات
            $matchingActions = [];
            foreach (AuditLog::ACTION_LABELS as $code => $label) {
                if (mb_stripos($label, $s) !== false) {
                    $matchingActions[] = $code;
                }
            }

            $matchingEntities = [];
            foreach (AuditLog::ENTITY_LABELS as $entity => $label) {
                if (mb_stripos($label, $s) !== false) {
                    $matchingEntities[] = $entity;
                }
            }

            $query->where(function ($q) use ($s, $pattern, $op, $isPgsql, $matchingActions, $matchingEntities) {
                $q->where('action_code', $op, $pattern)
                    ->orWhere('entity_name', $op, $pattern);

                if (! empty($matchingActions)) {
                    $q->orWhereIn('action_code', $matchingActions);
                }

                if (! empty($matchingEntities)) {
                    $q->orWhereIn('entity_name', $matchingEntities);
                }

                if ($isPgsql) {
                    $q->orWhereRaw('CAST(ip_address AS TEXT) ILIKE ?', [$pattern]);
                } else {
                    $q->orWhere('ip_address', 'like', $pattern);
                }

                $q->orWhereHas('user', function ($uq) use ($s, $pattern, $op) {
                    $uq->where('username', $op, $pattern)
                        ->orWhereHas('employee', fn ($eq) => $eq->search($s, false));
                });
            });
        }

        $paged = BrowseLimitService::paginate($query->latest('occurred_at'), $request, BrowseLimitService::DEFAULT_PER_PAGE);
        $logs = $paged['paginator'];
        $auditHasMore = $paged['hasMore'];
        $auditCapReached = $paged['capReached'];
        $auditActualTotal = $paged['actualTotal'];
        $logs->getCollection()->transform(function (AuditLog $log): AuditLog {
            return $log->redactPayloads();
        });

        $auditStats = Cache::remember(AuditLogService::SUMMARY_STATS_CACHE_KEY, 60, static function (): array {
            $summary = AuditLogService::getGlobalSummaryStats();

            return [
                'total' => $summary['total'],
                'today' => $summary['today'],
                'mutations' => $summary['mutations'],
                'critical' => $summary['critical'],
            ];
        });

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            $isEmptyAppendPage = $logs->isEmpty() && $logs->currentPage() > 1;
            $html = $isEmptyAppendPage ? '' : view('audit_logs._rows', compact('logs'))->render();
            $mobileHtml = $isEmptyAppendPage ? '' : view('audit_logs._mobile_cards', compact('logs'))->render();

            return response()->json(array_merge([
                'html' => $html,
                'mobile_html' => $mobileHtml,
                'audit_stats' => $auditStats,
            ], BrowseLimitService::jsonPaginationMeta($paged)));
        }

        $actionCodes = collect(Cache::remember('audit_logs_distinct_action_codes', 60, static function (): array {
            $codes = AuditLogService::hasRollupTables()
                ? AuditLogService::getDistinctDimensionKeys('action')
                : AuditLog::select('action_code')
                    ->distinct()
                    ->whereNotNull('action_code')
                    ->pluck('action_code')
                    ->all();

            return collect($codes)
                ->sortBy(fn ($code) => AuditLog::actionLabelFor($code), SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        }));

        $entityNames = collect(Cache::remember('audit_logs_distinct_entity_names', 60, static function (): array {
            $entities = AuditLogService::hasRollupTables()
                ? AuditLogService::getDistinctDimensionKeys('entity')
                : AuditLog::select('entity_name')
                    ->distinct()
                    ->whereNotNull('entity_name')
                    ->pluck('entity_name')
                    ->all();

            return collect($entities)
                ->sortBy(fn ($entity) => AuditLog::entityLabelFor($entity), SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        }));

        $mostActiveUsersData = Cache::remember('audit_logs_most_active_users_v1', 30, static function (): array {
            $rows = DB::table('audit_logs as al')
                ->join('app_users as u', 'u.user_id', '=', 'al.user_id')
                ->leftJoin('employees as e', 'e.employee_id', '=', 'u.employee_id')
                ->whereNotNull('al.user_id')
                ->groupBy('u.user_id', 'u.username', 'u.employee_id', 'e.full_name_ar', 'e.employee_number')
                ->selectRaw('
                    u.user_id,
                    u.username,
                    u.employee_id,
                    e.full_name_ar as employee_name_ar,
                    e.employee_number,
                    COUNT(*) as total_actions,
                    MAX(al.occurred_at) as last_activity_at
                ')
                ->orderByDesc('total_actions')
                ->orderByDesc('last_activity_at')
                ->limit(10)
                ->get();

            return $rows->map(static fn (object $row): array => (array) $row)->all();
        });

        $mostActiveEmployees = collect($mostActiveUsersData)->map(static fn (array $row): object => (object) $row);

        return view('audit_logs.index', compact(
            'logs',
            'auditHasMore',
            'auditCapReached',
            'auditActualTotal',
            'actionCodes',
            'entityNames',
            'auditStats',
            'mostActiveEmployees'
        ));
    }
}
