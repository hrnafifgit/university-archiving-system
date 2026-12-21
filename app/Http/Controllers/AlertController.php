<?php

namespace App\Http\Controllers;

use App\Events\Realtime\OperationalAlertsUpdated;
use App\Jobs\ScanOperationalAlertsJob;
use App\Models\Alert;
use App\Models\AppUser;
use App\Models\Employee;
use App\Services\OperationalAlertService;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertController extends Controller
{
    public function __construct(
        private readonly OperationalAlertService $alertService
    ) {}

    /**
     * واجهة مركز الإشعارات والتنبيهات التشغيلية المستقلة.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(403, 'غير مصرح لك بعرض الإشعارات.');
        }

        $alertsData = $this->alertService->alertsForUser($user, 100);
        $allAlerts = collect($alertsData['alerts'] ?? []);

        $selectedCategory = (string) $request->query('category', 'all');
        $selectedSeverity = (string) $request->query('severity', 'all');
        $searchQuery = trim((string) $request->query('search', ''));

        $categoryCounts = $allAlerts->countBy('category')->all();
        $severityCounts = $allAlerts->countBy('severity')->all();

        $filteredAlerts = $allAlerts
            ->when($selectedCategory !== 'all' && $selectedCategory !== '', fn ($col) => $col->where('category', $selectedCategory))
            ->when($selectedSeverity !== 'all' && $selectedSeverity !== '', fn ($col) => $col->where('severity', $selectedSeverity))
            ->when($searchQuery !== '', function ($col) use ($searchQuery) {
                $needle = mb_strtolower($searchQuery);

                return $col->filter(function (array $item) use ($needle): bool {
                    $haystack = mb_strtolower(($item['title'] ?? '').' '.($item['summary'] ?? ''));

                    return str_contains($haystack, $needle);
                });
            })
            ->values();

        $canScan = ! $user->isSelfOnly() && $user->hasPermission('dashboard.view');

        $selectedPersistedType = (string) $request->query('alert_type', 'all');
        $selectedPersistedStatus = (string) $request->query('status', 'open_all');
        $activeTab = (string) $request->query('tab', 'all');
        $persistedData = $this->alertService->persistedAlertsForUser(
            $user,
            $selectedPersistedType,
            $selectedPersistedStatus,
            $searchQuery,
            15
        );

        $viewData = [
            'alerts' => $filteredAlerts,
            'totalActiveCount' => (int) ($alertsData['unread_count'] ?? $allAlerts->count()),
            'dismissedCount' => (int) ($alertsData['dismissed_count'] ?? 0),
            'scannedAt' => (string) ($alertsData['scanned_at'] ?? ''),
            'categoryCounts' => $categoryCounts,
            'severityCounts' => $severityCounts,
            'selectedCategory' => $selectedCategory,
            'selectedSeverity' => $selectedSeverity,
            'searchQuery' => $searchQuery,
            'canScan' => $canScan,
            'persistedAlerts' => $persistedData['paginator'],
            'persistedTypeCounts' => $persistedData['type_counts'],
            'persistedStatusCounts' => $persistedData['status_counts'],
            'persistedOpenCount' => $persistedData['open_count'],
            'selectedPersistedType' => $selectedPersistedType,
            'selectedPersistedStatus' => $selectedPersistedStatus,
            'activeTab' => $activeTab,
        ];

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->boolean('ajax'))) {
            return response()->json([
                'ok' => true,
                'html' => view('alerts._workspace', $viewData)->render(),
                'total_active_count' => $viewData['totalActiveCount'],
                'filtered_count' => $filteredAlerts->count(),
            ]);
        }

        return view('alerts.index', $viewData);
    }

    /**
     * إرجاع ملخص التنبيهات التشغيلية المخزنة مؤقتاً للمستخدم الحالي بشكل غير متزامن.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['message' => 'غير مصرح لك بعرض التنبيهات.'], 403);
        }

        return response()->json($this->alertService->alertsForUser($user));
    }

    /**
     * تحديث وفحص التنبيهات التشغيلية فوراً
     */
    public function scan(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user || $user->isSelfOnly() || ! $user->hasPermission('dashboard.view')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'غير مصرح لك بتشغيل فحص التنبيهات العام.'], 403);
            }

            abort(403, 'غير مصرح لك بتشغيل فحص التنبيهات العام.');
        }

        if ($request->boolean('async')) {
            ScanOperationalAlertsJob::dispatch();
        } else {
            $this->alertService->scanAndCache(true);
            $this->alertService->scanMonthlyPersistedAlerts();
            RealtimeDispatcher::dispatch(new OperationalAlertsUpdated('manual_scan'));
        }

        if ($request->expectsJson()) {
            return response()->json($this->alertService->alertsForUser($user));
        }

        return back()->with('success', 'تم تحديث فحص التنبيهات التشغيلية.');
    }

    /**
     * إخفاء تنبيه محدد أو كافة التنبيهات الحالية للمستخدم
     */
    public function dismiss(Request $request)
    {
        $request->validate([
            'alert_key' => 'required|string|max:160',
        ]);

        $user = AppUser::current($request);
        if (! $user) {
            abort(403);
        }

        $this->alertService->dismissForUser($user, (string) $request->input('alert_key'));
        $summary = $this->alertService->alertsForUser($user);
        RealtimeDispatcher::dispatch(new OperationalAlertsUpdated('dismiss', (string) $user->user_id, null, (int) ($summary['unread_count'] ?? 0)));

        if ($request->expectsJson()) {
            return response()->json($summary);
        }

        return back();
    }

    /**
     * استعادة عرض التنبيهات المخفية للمستخدم
     */
    public function reset(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(403);
        }

        $this->alertService->resetDismissedForUser($user);
        $summary = $this->alertService->alertsForUser($user);
        RealtimeDispatcher::dispatch(new OperationalAlertsUpdated('reset', (string) $user->user_id, null, (int) ($summary['unread_count'] ?? 0)));

        if ($request->expectsJson()) {
            return response()->json($summary);
        }

        return back()->with('success', 'تمت استعادة كافة التنبيهات المتاحة.');
    }

    /**
     * إرجاع تنبيهات كادر محدد (المدمجة من جدول alerts + التنبيهات الحية) وفق صلاحيات المستخدم.
     */
    public function forEmployee(Request $request, string $id): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['message' => 'غير مصرح لك بعرض التنبيهات.'], 403);
        }

        $isOwnProfile = $user->employee_id && (string) $user->employee_id === (string) $id;
        if (! $isOwnProfile && ! $user->hasPermission('employees.view')) {
            return response()->json(['message' => 'غير مصرح لك بعرض تنبيهات هذا الكادر.'], 403);
        }

        $employee = $isOwnProfile
            ? Employee::findOrFail($id)
            : Employee::query()->visibleTo($user)->where('employee_id', $id)->firstOrFail();

        return response()->json($this->alertService->alertsForEmployee($user, $employee));
    }

    /**
     * تحديث حالة تنبيه دوري محفوظ في جدول alerts
     */
    public function updateStatus(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = AppUser::current($request);
        if (! $user || $user->isSelfOnly() || ! $user->hasPermission('employees.update|change_requests.approve|archive.update|decisions.update|users.update')) {
            abort(403, 'لا تملك صلاحية تعديل حالة التنبيهات التشغيلية.');
        }

        $validated = $request->validate([
            'status' => 'required|string|in:open,in_progress,resolved,dismissed',
        ]);

        $alert = $this->alertService->updatePersistedAlertStatus($user, $id, (string) $validated['status']);
        RealtimeDispatcher::dispatch(new OperationalAlertsUpdated('persisted_status'));

        if ($request->expectsJson()) {
            return response()->json([
                'alert_id' => $alert->alert_id,
                'status' => $alert->status,
                'status_label' => Alert::STATUS_LABELS[$alert->status] ?? $alert->status,
                'handled_by' => $alert->handledBy?->employee?->full_name_ar ?? $alert->handledBy?->username,
                'handled_at' => $alert->handled_at?->format('Y-m-d H:i'),
            ]);
        }

        return back()->with('success', 'تم تحديث حالة التنبيه بنجاح.');
    }
}
