<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\ArabicSearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditLogController extends Controller
{
    /**
     * سجل التدقيق والرقابة الأمنية والعمليات (Audit Trail)
     */
    public function index(Request $request)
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

            $query->where(function ($q) use ($s, $pattern, $op, $isPgsql) {
                $q->where('action_code', $op, $pattern)
                    ->orWhere('entity_name', $op, $pattern);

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

        if ($request->ajax() || $request->get('ajax') == '1') {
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

        $actionCodes = AuditLog::select('action_code')->distinct()->pluck('action_code');
        $entityNames = AuditLog::select('entity_name')->distinct()->pluck('entity_name');

        return view('audit_logs.index', compact('logs', 'actionCodes', 'entityNames'));
    }
}
