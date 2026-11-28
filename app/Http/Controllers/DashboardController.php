<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Services\ReportMatrixService;
use App\Services\StatisticsService;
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

        if ($isSelf) {
            $loggedEmployeeId = $user?->employee_id;
            $loggedUserId = $user?->user_id;

            $selfEmployee = null;
            $selfChangeRequests = collect();
            $selfDocuments = collect();
            $selfDecisions = collect();
            $selfQualificationsCount = 0;
            $selfDocumentsCount = 0;
            $selfDecisionsCount = 0;
            $selfChangeRequestsCount = 0;
            $selfPendingCRCount = 0;
            $selfApprovedCRCount = 0;

            if ($loggedEmployeeId) {
                $selfEmployee = Employee::with([
                    'photoDocument.currentVersion',
                    'currentUnitAssignment.organizationalUnit.parent',
                    'currentEmployment.employmentStatus',
                    'currentEmployment.jobPosition',
                    'currentEmployment.jobTitle',
                    'academicStaff.currentRankAssignment.academicRank',
                    'administrativeStaff.currentGradeAssignment.jobGrade',
                    'hourlyContractor',
                    'latestPayroll.payrollStatus',
                    'qualifications.level',
                ])->find($loggedEmployeeId);

                $nonPhotoDocsQuery = Document::with(['currentVersion', 'documentType'])
                    ->where('employee_id', $loggedEmployeeId)
                    ->whereDoesntHave('documentType', fn ($q) => $q->where('type_code', 'PHOTO'));

                $selfDocuments = (clone $nonPhotoDocsQuery)
                    ->latest('created_at')
                    ->take(5)
                    ->get();

                $selfDocumentsCount = (clone $nonPhotoDocsQuery)->count();
                $selfHasAnyDocs = Document::where('employee_id', $loggedEmployeeId)->exists();
                $selfQualificationsCount = EmployeeQualification::where('employee_id', $loggedEmployeeId)->count();

                $selfDecisionsQuery = EmployeeDecision::with(['type', 'documents.currentVersion'])
                    ->where(function ($q) use ($loggedEmployeeId) {
                        $q->where('employee_id', $loggedEmployeeId)
                            ->orWhereHas('employees', fn ($eq) => $eq->where('employees.employee_id', $loggedEmployeeId));
                    });

                $selfDecisions = (clone $selfDecisionsQuery)
                    ->orderByDesc('issue_date')
                    ->take(5)
                    ->get();

                $selfDecisionsCount = (clone $selfDecisionsQuery)->count();
            }

            if ($loggedUserId) {
                $selfChangeRequests = ChangeRequest::where('requested_by_user_id', $loggedUserId)
                    ->latest('submitted_at')
                    ->take(5)
                    ->get();

                $selfChangeRequestsCount = ChangeRequest::where('requested_by_user_id', $loggedUserId)->count();
                $selfPendingCRCount = ChangeRequest::where('requested_by_user_id', $loggedUserId)
                    ->whereIn('status', ['pending', 'in_review'])
                    ->count();
                $selfApprovedCRCount = ChangeRequest::where('requested_by_user_id', $loggedUserId)
                    ->whereIn('status', ['approved', 'applied'])
                    ->count();
            }

            $completionScore = 0;
            if ($selfEmployee) {
                $completionScore += 25;
                if ($selfEmployee->hasAnySubtype()) {
                    $completionScore += 25;
                }
                if ($selfQualificationsCount > 0) {
                    $completionScore += 25;
                }
                if (! empty($selfHasAnyDocs)) {
                    $completionScore += 25;
                }
            }

            return response()
                ->view('dashboard', [
                    'isSelf' => true,
                    'selfEmployee' => $selfEmployee,
                    'selfChangeRequests' => $selfChangeRequests,
                    'selfChangeRequestsCount' => $selfChangeRequestsCount,
                    'selfPendingCRCount' => $selfPendingCRCount,
                    'selfApprovedCRCount' => $selfApprovedCRCount,
                    'selfDocuments' => $selfDocuments,
                    'selfDocumentsCount' => $selfDocumentsCount,
                    'selfDecisions' => $selfDecisions,
                    'selfDecisionsCount' => $selfDecisionsCount,
                    'selfQualificationsCount' => $selfQualificationsCount,
                    'completionScore' => $completionScore,
                ])
                ->header('Cache-Control', 'no-cache, no-store, max-age=0, must-revalidate')
                ->header('Pragma', 'no-cache')
                ->header('Expires', '0');
        }

        $scopeUnitIds = $user?->accessibleUnitIds();
        $collegeId = $request->get('college_id');
        if ($collegeId && $scopeUnitIds !== null && ! in_array($collegeId, $scopeUnitIds, true)) {
            $collegeId = null;
        }

        $filters = [
            'college_id' => $collegeId,
            'rank_id' => $request->get('rank_id'),
            'period' => $request->get('period', 'all'),
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => ($user && ! $user->isSuperAdmin()) ? ($user->data_domain ?? 'all') : 'all',
        ];

        $forceRefresh = $request->boolean('refresh');

        $metrics = $this->statisticsService->getDashboardMetrics($filters, $forceRefresh);
        $metrics['isSelf'] = false;
        $metrics['selfEmployee'] = null;
        $metrics['selfChangeRequests'] = collect();
        $metrics['matrixCode'] = 'star1';
        $metrics['matrixData'] = $this->matrixService->getSummaryStar1($collegeId, $scopeUnitIds);

        return response()
            ->view('dashboard', $metrics)
            ->header('Cache-Control', 'no-cache, no-store, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }
}
