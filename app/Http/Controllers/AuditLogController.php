<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\ArabicSearchService;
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

        if ($request->filled('action_result')) {
            $query->where('action_result', (string) $request->action_result);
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

        $paged = BrowseLimitService::paginate($query->latest('occurred_at'), $request, 25);
        $logs = $paged['paginator'];
        $auditHasMore = $paged['hasMore'];
        $auditCapReached = $paged['capReached'];
        $auditActualTotal = $paged['actualTotal'];
        $logs->getCollection()->transform(function (AuditLog $log): AuditLog {
            return $log->redactPayloads();
        });

        $auditStats = Cache::remember('audit_logs_summary_stats', 60, static function (): array {
            $todayStart = now()->startOfDay();
            $summary = DB::table('audit_logs')
                ->selectRaw("
                    COUNT(*) as total_logs,
                    SUM(CASE WHEN occurred_at >= ? THEN 1 ELSE 0 END) as today_logs,
                    SUM(CASE WHEN UPPER(action_code) LIKE '%CREATE%' OR UPPER(action_code) LIKE '%INSERT%' OR UPPER(action_code) LIKE '%STORE%' OR UPPER(action_code) LIKE '%UPDATE%' OR UPPER(action_code) LIKE '%UPLOAD%' OR UPPER(action_code) LIKE '%APPROVE%' THEN 1 ELSE 0 END) as mutation_logs,
                    SUM(CASE WHEN UPPER(action_code) LIKE '%DELETE%' OR UPPER(action_code) LIKE '%DESTROY%' OR UPPER(action_code) LIKE '%REVOKE%' OR UPPER(action_code) LIKE '%REJECT%' OR UPPER(action_code) LIKE '%FAILED%' OR action_result <> 'success' THEN 1 ELSE 0 END) as critical_logs
                ", [$todayStart])
                ->first();

            return [
                'total' => (int) ($summary->total_logs ?? 0),
                'today' => (int) ($summary->today_logs ?? 0),
                'mutations' => (int) ($summary->mutation_logs ?? 0),
                'critical' => (int) ($summary->critical_logs ?? 0),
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
            return AuditLog::select('action_code')
                ->distinct()
                ->whereNotNull('action_code')
                ->pluck('action_code')
                ->sortBy(fn ($code) => AuditLog::actionLabelFor($code), SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        }));

        $entityNames = collect(Cache::remember('audit_logs_distinct_entity_names', 60, static function (): array {
            return AuditLog::select('entity_name')
                ->distinct()
                ->whereNotNull('entity_name')
                ->pluck('entity_name')
                ->sortBy(fn ($entity) => AuditLog::entityLabelFor($entity), SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        }));

        $mostActiveEmployeesData = Cache::remember('audit_logs_most_active_employees_v2', 60, static function (): array {
            return DB::table('v_most_active_employees')
                ->limit(10)
                ->get()
                ->map(static fn (object $row): array => (array) $row)
                ->all();
        });

        $mostActiveEmployees = collect($mostActiveEmployeesData)->map(static fn (array $row): object => (object) $row);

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
