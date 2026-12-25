<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Services\DashboardStatisticsService;
use App\Support\DashboardContext;
use App\Support\StaffConstants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardStatisticsService $dashboardStatsService
    ) {}

    public function index(Request $request)
    {
        $user = AppUser::current($request);
        $context = DashboardContext::fromUser($user, $request->get('college_id'));

        // الدخول إلى الرئيسية محكوم بصلاحية dashboard.view فقط؛ وعند غيابها يُحوَّل المستخدم إلى أول شاشة مصرح بها
        if (! $context->canViewDashboard) {
            $landing = $user?->defaultLandingRoute();
            if ($landing && $landing !== route('dashboard')) {
                return redirect($landing);
            }

            abort(403, 'عذراً! ليس لديك صلاحية لعرض لوحة المؤشرات والإحصائيات المركزية (يتطلب صلاحية: dashboard.view).');
        }

        if ($request->boolean('refresh')) {
            $cooldownKey = 'dashboard_manual_refresh:'.($user?->user_id ?? $request->ip());
            if ($user?->isSuperAdmin() || Cache::add($cooldownKey, 1, 20)) {
                StaffConstants::clearStatsCache();
            }
        }

        $metrics = $this->buildMetrics($user, $context);

        return response()
            ->view('dashboard', $metrics)
            ->header('Cache-Control', 'no-cache, no-store, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    /**
     * نقطة نهاية التحديث اللحظي للوحة المؤشرات بدون إعادة تحميل الصفحة.
     */
    public function liveData(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $context = DashboardContext::fromUser($user, $request->get('college_id'));

        if (! $context->canViewDashboard) {
            return response()->json(['ok' => false, 'message' => 'غير مصرح.'], 403);
        }

        $metrics = $this->buildMetrics($user, $context);
        $metrics['omitScripts'] = true;

        return response()->json([
            'ok' => true,
            'is_self' => false,
            'html' => view('dashboard._admin', $metrics)->render(),
            'staff_counts' => $metrics['staffCounts'] ?? [],
        ]);
    }

    /**
     * نقطة نهاية خفيفة ومستهدفة لتحديث إحصائيات سجل التدقيق فقط دون إعادة بناء بقية وحدات اللوحة.
     */
    public function liveAuditStats(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $context = DashboardContext::fromUser($user, $request->get('college_id'));

        if (! $context->canViewDashboard || ! $context->hasModule('audit_logs')) {
            return response()->json(['ok' => false, 'message' => 'غير مصرح.'], 403);
        }

        $payload = $this->dashboardStatsService->buildAuditLogsLivePayload($context);

        return response()->json(array_merge(['ok' => true], $payload));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMetrics(?AppUser $user, DashboardContext $context): array
    {
        $metrics = [
            'isSelf' => false,
            'canViewEmployees' => $context->can('employees'),
            'canViewDecisions' => $context->can('decisions'),
            'canViewArchive' => $context->can('archive'),
            'canViewChangeRequests' => $context->can('change_requests'),
            'dataDomain' => $context->dataDomain,
            'matrixCode' => 'star1',
            'star1Variant' => 'none',
            'densityMode' => 'detailed',
            'matrixData' => [],
            'topCards' => [],
            'modulePanels' => [],
            'hasStatsModules' => false,
            'staffCounts' => [
                'total' => 0,
                'academic' => 0,
                'admin' => 0,
                'contract' => 0,
                'inactive' => 0,
            ],
            'dashboardStaffTypes' => $context->normalizedStaffTypes,
        ];

        $adminPayload = $this->dashboardStatsService->buildAdminDashboardPayload($context);
        $metrics = array_merge($metrics, $adminPayload);

        $metrics['dashboardScopeInfo'] = [
            'spatial_label' => $context->spatialLabel,
            'category_label' => $context->categoryLabel,
            'enabled_modules_count' => $context->moduleCount(),
        ];

        return $metrics;
    }
}
