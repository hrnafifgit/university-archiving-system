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
            'employee_id' => $isSelf ? ($user?->employee_id ?? '00000000-0000-0000-0000-000000000000') : null,
        ];
        $forceRefresh = $request->boolean('refresh');

        $metrics = $this->statisticsService->getDashboardMetrics($filters, $forceRefresh);
        $metrics['isSelf'] = false;
        $metrics['selfEmployee'] = null;
        $metrics['selfChangeRequests'] = collect();
        $metrics['matrixCode'] = 'star1';
        $roleCode = session('logged_role_code');
        if ($isSelf) {
            $metrics['matrixData'] = $this->matrixService->getSummaryStar1(
                $collegeId,
                $scopeUnitIds,
                $allowedStaffTypes,
                $dataDomain,
                $filters['employee_id']
            );
        } elseif ($roleCode === 'LEGAL_AFFAIRS' || $user?->hasRole('LEGAL_AFFAIRS')) {
            $metrics['matrixData'] = $this->matrixService->getLegalAffairsStar1($collegeId, $scopeUnitIds);
        } elseif ($roleCode === 'ARCHIVE_OFFICER' || $user?->hasRole('ARCHIVE_OFFICER')) {
            $metrics['matrixData'] = $this->matrixService->getArchiveOfficerStar1($collegeId, $scopeUnitIds);
        } else {
            $metrics['matrixData'] = $this->matrixService->getSummaryStar1($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain);
        }
        $metrics['dashboardScopeInfo'] = [
            'spatial_label' => $user?->scopeUnit?->unit_name_ar
                ?? (\App\Support\StaffConstants::SCOPE_LEVELS[$user?->scope_level ?? 'university'] ?? 'الجامعة ككل'),
            'category_label' => $user ? $user->staff_types_label : 'الكل',
        ];

        return response()
            ->view('dashboard', $metrics)
            ->header('Cache-Control', 'no-cache, no-store, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }
}
