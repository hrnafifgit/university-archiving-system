<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\ArabicSearchService;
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

        $logs = $query->latest('occurred_at')->paginate(25)->withQueryString();
        $logs->getCollection()->transform(function (AuditLog $log): AuditLog {
            return $log->redactPayloads();
        });

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            $html = view('audit_logs._rows', compact('logs'))->render();
            $mobileHtml = view('audit_logs._mobile_cards', compact('logs'))->render();

            return response()->json([
                'html' => $html,
                'mobile_html' => $mobileHtml,
                'hasMore' => $logs->hasMorePages(),
                'nextPage' => $logs->currentPage() + 1,
                'loadedCount' => min($logs->currentPage() * $logs->perPage(), $logs->total()),
                'total' => $logs->total(),
            ]);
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

        return view('audit_logs.index', compact('logs', 'actionCodes', 'entityNames'));
    }
}
