<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Services\ReportMatrixService;
use App\Services\StatisticsService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected StatisticsService $statisticsService,
        protected ReportMatrixService $matrixService
    ) {}

    public function index(Request $request)
    {
        $user = AppUser::current($request);
        $isSelf = $user ? $user->isSelfOnly() : false;
        $hasDashboardView = $user && ($user->isSuperAdmin() || $user->hasPermission('dashboard.view'));
        $showSelfPortal = $isSelf && ! $hasDashboardView;

        // التحويل السلس إلى الشاشة المخصصة لمن لا يملك صلاحية لوحة المؤشرات دون تنبيهات مزعجة
        if (! $showSelfPortal && ! $hasDashboardView) {
            $landing = $user?->defaultLandingRoute();
            if ($landing && $landing !== route('dashboard')) {
                return redirect($landing);
            }

            abort(403, 'عذراً! ليس لديك صلاحية لعرض لوحة المؤشرات والإحصائيات المركزية (يتطلب صلاحية: dashboard.view).');
        }

        $scopeUnitIds = $user?->accessibleUnitIds();
        $collegeId = $request->get('college_id');
        if ($collegeId && $scopeUnitIds !== null && ! in_array($collegeId, $scopeUnitIds, true)) {
            $collegeId = null;
        }

        $allowedStaffTypes = $user ? $user->effectiveStaffTypes() : ['all'];
        $dataDomain = ($user && ! $user->isSuperAdmin()) ? ($user->data_domain ?? 'all') : 'all';

        $filters = [
            'college_id' => $collegeId,
            'rank_id' => $request->get('rank_id'),
            'period' => $request->get('period', 'all'),
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => $dataDomain,
            'allowed_staff_types' => $allowedStaffTypes,
            'employee_id' => $showSelfPortal ? ($user?->employee_id ?? '00000000-0000-0000-0000-000000000000') : null,
        ];
        $forceRefresh = $request->boolean('refresh');
        if ($forceRefresh) {
            StatisticsService::clearCache();
        }

        $metrics = [];
        $metrics['isSelf'] = $showSelfPortal;
        $metrics['selfEmployee'] = null;
        $metrics['selfChangeRequests'] = collect();
        $metrics['selfDecisions'] = collect();
        $metrics['selfDocuments'] = collect();
        $metrics['completionScore'] = 0;
        $metrics['selfQualificationsCount'] = 0;
        $metrics['selfDocumentsCount'] = 0;
        $metrics['selfDecisionsCount'] = 0;
        $metrics['selfChangeRequestsCount'] = 0;
        $metrics['selfPendingCRCount'] = 0;
        $metrics['selfApprovedCRCount'] = 0;
        $metrics['matrixCode'] = 'star1';
        $roleCode = session('logged_role_code');
        if ($showSelfPortal) {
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
                    'decisions.documents.currentVersion',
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

            $metrics['matrixData'] = $this->matrixService->getSummaryStar1(
                $collegeId,
                $scopeUnitIds,
                $allowedStaffTypes,
                $dataDomain,
                $filters['employee_id']
            );
        } elseif ($roleCode === 'LEGAL_AFFAIRS' || $user?->hasRole('LEGAL_AFFAIRS')) {
            $metrics['matrixData'] = $this->matrixService->getLegalAffairsStar1($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain);
        } elseif ($roleCode === 'ARCHIVE_OFFICER' || $user?->hasRole('ARCHIVE_OFFICER')) {
            $metrics['matrixData'] = $this->matrixService->getArchiveOfficerStar1($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain);
        } else {
            $metrics['matrixData'] = $this->matrixService->getSummaryStar1($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain);
        }
        // قائمة «بانتظار إجرائي»: الطلبات المفتوحة المرئية للمستخدم (لا تُحمَّل في بوابة الكادر الذاتية)
        $metrics['pendingActionCount'] = 0;
        $metrics['pendingActionItems'] = collect();
        if ($user && ! $showSelfPortal && ($user->isSuperAdmin() || $user->hasPermission('change_requests.approve'))) {
            $approverCandidates = WorkflowService::activeApproverCandidates();
            $waitingForMe = WorkflowService::getScopedQuery($user)
                ->whereIn('status', ['pending', 'in_review'])
                ->with('employee:employee_id,full_name_ar')
                ->orderBy('submitted_at')
                ->get()
                ->filter(fn (ChangeRequest $cr) => WorkflowService::isWaitingForUser($cr, $user, $approverCandidates))
                ->values();
            $metrics['pendingActionCount'] = $waitingForMe->count();
            $metrics['pendingActionItems'] = $waitingForMe->take(5);
        }
        $metrics['dashboardScopeInfo'] = [
            'spatial_label' => $user?->scopeUnit?->unit_name_ar
                ?? (StaffConstants::SCOPE_LEVELS[$user?->scope_level ?? 'university'] ?? 'الجامعة ككل'),
            'category_label' => $user ? $user->staff_types_label : 'الكل',
        ];

        return response()
            ->view('dashboard', $metrics)
            ->header('Cache-Control', 'no-cache, no-store, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }
}
