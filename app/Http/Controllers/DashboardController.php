<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Services\DashboardStatisticsService;
use App\Support\DashboardContext;
use App\Support\StaffConstants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardStatisticsService $dashboardStatsService
    ) {}

    public function index(Request $request)
    {
        $user = AppUser::current($request);
        $context = DashboardContext::fromUser($user, $request->get('college_id'));

        // التحويل السلس إلى الشاشة المخصصة لمن لا يملك صلاحية لوحة المؤشرات دون تنبيهات مزعجة
        if (! $context->showSelfPortal && ! $context->canViewDashboard) {
            $landing = $user?->defaultLandingRoute();
            if ($landing && $landing !== route('dashboard')) {
                return redirect($landing);
            }

            abort(403, 'عذراً! ليس لديك صلاحية لعرض لوحة المؤشرات والإحصائيات المركزية (يتطلب صلاحية: dashboard.view).');
        }

        if ($request->boolean('refresh')) {
            StaffConstants::clearStatsCache();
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

        if (! $context->showSelfPortal && ! $context->canViewDashboard) {
            return response()->json(['ok' => false, 'message' => 'غير مصرح.'], 403);
        }

        $metrics = $this->buildMetrics($user, $context);
        $metrics['omitScripts'] = true;

        $partial = ($metrics['isSelf'] ?? false) ? 'dashboard._self' : 'dashboard._admin';

        return response()->json([
            'ok' => true,
            'is_self' => (bool) ($metrics['isSelf'] ?? false),
            'html' => view($partial, $metrics)->render(),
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

        if ($context->showSelfPortal || ! $context->canViewDashboard || ! $context->hasModule('audit_logs')) {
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
            'isSelf' => $context->showSelfPortal,
            'canViewEmployees' => $context->can('employees'),
            'canViewDecisions' => $context->can('decisions'),
            'canViewArchive' => $context->can('archive'),
            'canViewChangeRequests' => $context->can('change_requests'),
            'dataDomain' => $context->dataDomain,
            'selfEmployee' => null,
            'selfChangeRequests' => collect(),
            'selfDecisions' => collect(),
            'selfDocuments' => collect(),
            'completionScore' => 0,
            'selfQualificationsCount' => 0,
            'selfDocumentsCount' => 0,
            'selfDecisionsCount' => 0,
            'selfChangeRequestsCount' => 0,
            'selfPendingCRCount' => 0,
            'selfApprovedCRCount' => 0,
            'canSubmitRequests' => false,
            'selfDecisionsHref' => '#',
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

        if ($context->showSelfPortal) {
            $this->populateSelfPortalMetrics($user, $metrics);
        } else {
            $adminPayload = $this->dashboardStatsService->buildAdminDashboardPayload($context);
            $metrics = array_merge($metrics, $adminPayload);
        }

        $metrics['dashboardScopeInfo'] = [
            'spatial_label' => $context->spatialLabel,
            'category_label' => $context->categoryLabel,
            'enabled_modules_count' => $context->moduleCount(),
        ];

        return $metrics;
    }

    /**
     * تعبئة مؤشرات بوابة الكادر الذاتية دون أي بيانات مؤسسية عامة.
     *
     * @param  array<string, mixed>  $metrics
     */
    private function populateSelfPortalMetrics(?AppUser $user, array &$metrics): void
    {
        $selfPerms = $user ? $user->effectivePermissions() : session('logged_permissions', []);
        $metrics['canSubmitRequests'] = in_array('change_requests.create', $selfPerms, true);
        $metrics['selfDecisionsHref'] = in_array('decisions.view', $selfPerms, true)
            ? route('decisions.index')
            : ($user?->employee_id ? route('employees.show', ['id' => $user->employee_id, 'tab' => 'decisions']) : '#');

        if ($user && $user->employee_id) {
            $selfEmployee = Employee::with([
                'currentUnitAssignment.organizationalUnit.parent',
                'latestUnitAssignment.organizationalUnit.parent',
                'currentEmployment.employmentStatus',
                'latestEmployment.employmentStatus',
                'photoDocument.currentVersion',
                'academicStaff',
                'administrativeStaff',
                'hourlyContractor',
                'qualifications',
                'documents.documentType',
                'documents.currentVersion',
                'decisions.type',
                'decisions.documents' => fn ($q) => $q->respectingConfidentiality($user)->with('currentVersion'),
            ])->find($user->employee_id);

            if ($selfEmployee) {
                $metrics['selfEmployee'] = $selfEmployee;
                $visibleDocs = $selfEmployee->documents
                    ->filter(fn ($doc) => $user->canAccessConfidentialDocument($doc))
                    ->sortByDesc('created_at')
                    ->values();
                $decisions = $selfEmployee->decisions->sortByDesc('issue_date')->values();
                $qualsCount = $selfEmployee->qualifications->count();

                $metrics['selfQualificationsCount'] = $qualsCount;
                $metrics['selfDocumentsCount'] = $visibleDocs->count();
                $metrics['selfDecisionsCount'] = $decisions->count();
                $metrics['selfDocuments'] = $visibleDocs->take(5);
                $metrics['selfDecisions'] = $decisions->take(5);

                $checks = [
                    ! empty($selfEmployee->full_name_ar),
                    ! empty($selfEmployee->national_id),
                    ! empty($selfEmployee->phone_number),
                    $selfEmployee->current_unit !== null,
                    $selfEmployee->active_employment !== null,
                    $qualsCount > 0,
                    $visibleDocs->isNotEmpty(),
                ];
                $metrics['completionScore'] = (int) round((count(array_filter($checks)) / count($checks)) * 100);
            }
        }

        if ($user) {
            $allSelfCRs = ChangeRequest::where(function ($q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id);
                if ($user->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            })->orderByDesc('submitted_at')->get();

            $metrics['selfChangeRequests'] = $allSelfCRs->take(5);
            $metrics['selfChangeRequestsCount'] = $allSelfCRs->count();
            $metrics['selfPendingCRCount'] = $allSelfCRs->whereIn('status', ['pending', 'in_review'])->count();
            $metrics['selfApprovedCRCount'] = $allSelfCRs->whereIn('status', ['approved', 'applied'])->count();
        }
    }
}
