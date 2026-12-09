<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Services\BrowseLimitService;
use App\Services\EncryptionAtRestService;
use App\Services\ReferenceCacheService;
use App\Services\ReportMatrixService;
use App\Services\XlsxSpreadsheetService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportMatrixService $matrixService,
        private readonly XlsxSpreadsheetService $spreadsheet
    ) {}

    /**
     * شاشة التقارير والمصفوفات الإحصائية الرسمية (4 تبويبات رئيسية)
     */
    public function index(Request $request)
    {
        $reportType = $request->input('type', 'individual');
        if ($reportType === 'decisions') {
            return app(DecisionController::class)->report($request);
        }
        if ($reportType === 'contractors') {
            return app(DecisionController::class)->contractorsReport($request);
        }

        $user = $this->currentUser();

        if ($reportType === 'individual' && $request->input('partial') === 'preview') {
            $targetEmpId = $request->input('employee_id');
            $employee = $targetEmpId
                ? Employee::visibleTo($user)->where('employee_id', $targetEmpId)->with($this->reportRelations($user))->first()
                : null;
            $qualificationsByLevel = $employee
                ? $this->extractQualificationsByLevel($employee)
                : ['bachelor' => null, 'master' => null, 'phd' => null];
            $latestDecision = $employee
                ? $employee->decisions->sortByDesc('issue_date')->first()
                : null;

            return view('reports.partials._individual_preview', compact(
                'employee',
                'qualificationsByLevel',
                'latestDecision'
            ));
        }

        if ($reportType === 'individual' && $request->input('partial') === 'sidebar') {
            $empListQuery = Employee::visibleTo($user)
                ->select(['employee_id', 'full_name_ar', 'employee_number'])
                ->orderBy('full_name_ar');

            if ($request->filled('search_emp')) {
                $s = trim((string) $request->input('search_emp'));
                $empListQuery->search($s, false);
            }

            $pagedSidebar = BrowseLimitService::paginate($empListQuery, $request, 30, 'sidebar_page');
            $employeeList = $pagedSidebar['paginator']->getCollection();
            $activeEmpId = $request->input('employee_id');
            $employee = $activeEmpId ? (object) ['employee_id' => $activeEmpId] : null;

            $isEmptySidebarAppend = $employeeList->isEmpty() && $pagedSidebar['paginator']->currentPage() > 1;

            return response()->json([
                'count' => $pagedSidebar['actualTotal'],
                'has_more' => $pagedSidebar['hasMore'],
                'next_page' => $pagedSidebar['paginator']->currentPage() + 1,
                'browse_cap_reached' => $pagedSidebar['capReached'],
                'browse_cap_message' => $pagedSidebar['capReached']
                    ? BrowseLimitService::capNoticeMessage($pagedSidebar['actualTotal'], $pagedSidebar['cap'])
                    : null,
                'html' => $isEmptySidebarAppend ? '' : view('reports.partials._individual_sidebar_list', compact('employeeList', 'employee'))->render(),
            ]);
        }
        $scopeUnitIds = $user?->accessibleUnitIds();

        $matrixCode = $request->input('matrix', 'eh2');
        $needsFilterLookups = in_array($reportType, ['roster_19', 'custom_builder'], true);

        $faculties = collect();
        $departments = collect();
        $ranks = collect();
        $statuses = collect();
        $positions = collect();
        $payrollStatuses = collect();
        $distinctAppointmentBases = collect();
        $distinctPayrollStatuses = collect();

        if ($needsFilterLookups) {
            $faculties = OrganizationalUnit::accessibleTopBranches($scopeUnitIds);

            if ($reportType === 'roster_19') {
                $departmentsQuery = OrganizationalUnit::whereHas('unitType', fn (Builder $q) => $q->where('type_code', '!=', 'university')->where('is_top_branch', false))
                    ->where('is_active', true)
                    ->when($scopeUnitIds !== null, function (Builder $q) use ($scopeUnitIds) {
                        if (empty($scopeUnitIds)) {
                            $q->whereRaw('1 = 0');
                        } else {
                            $q->whereIn('organizational_unit_id', $scopeUnitIds);
                        }
                    });

                if ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all') {
                    $branchDescendantIds = array_values(array_diff(
                        OrganizationalUnit::selfAndDescendantIds((string) $request->input('faculty_id')),
                        [(string) $request->input('faculty_id')]
                    ));
                    if (empty($branchDescendantIds)) {
                        $departmentsQuery->whereRaw('1 = 0');
                    } else {
                        $departmentsQuery->whereIn('organizational_unit_id', $branchDescendantIds);
                    }
                }
                $departments = $departmentsQuery->orderBy('unit_name_ar')->get();

                $ranks = ReferenceCacheService::academicRanks();
                $statuses = ReferenceCacheService::employmentStatuses();
                $positions = ReferenceCacheService::jobPositions();
                $payrollStatuses = ReferenceCacheService::payrollStatuses();

                $distinctAppointmentBases = $positions->pluck('position_name_ar')->filter()->unique()->values();
                $distinctPayrollStatuses = $payrollStatuses->pluck('status_name_ar')->filter()->unique()->values();
            }
        }

        // متغيرات افتراضية لجميع التبويبات
        $employeeList = collect();
        $sidebarHasMore = false;
        $sidebarTotal = 0;
        $sidebarCapReached = false;
        $employee = null;
        $qualificationsByLevel = ['bachelor' => null, 'master' => null, 'phd' => null];
        $latestDecision = null;
        $rosterEmployees = collect();
        $rosterHasMore = false;
        $rosterCapReached = false;
        $rosterActualTotal = 0;
        $appliedFilters = [];
        $availableColumns = $reportType === 'custom_builder' ? $this->availableCustomColumns() : [];
        $selectedColumns = $reportType === 'custom_builder' ? $this->resolveSelectedColumns($request, $availableColumns) : [];
        $customReportData = [];
        $customPaginator = null;
        $customHasMore = false;
        $customCapReached = false;
        $customTotalCount = 0;
        $selectedFacultyName = 'كافة الكليات والمراكز';
        $matrixData = [];
        $matrixChartLabels = [];
        $matrixChartDatasets = [];
        $activeEmployeeId = null;
        $deferIndividualPreview = false;
        $sidebarEmployee = null;

        if ($reportType === 'individual') {
            $empListQuery = Employee::visibleTo($user)
                ->select(['employee_id', 'full_name_ar', 'employee_number'])
                ->orderBy('full_name_ar');

            if ($request->filled('search_emp')) {
                $s = trim((string) $request->input('search_emp'));
                $empListQuery->search($s, false);
            }

            $pagedSidebar = BrowseLimitService::paginate($empListQuery, $request, 30, 'sidebar_page');
            $employeeList = $pagedSidebar['paginator']->getCollection();
            $sidebarHasMore = $pagedSidebar['hasMore'];
            $sidebarTotal = $pagedSidebar['actualTotal'];
            $sidebarCapReached = $pagedSidebar['capReached'];

            $targetEmpId = $request->input('employee_id') ?? $employeeList->first()?->employee_id;
            $activeEmployeeId = $targetEmpId;
            $sidebarEmployee = $targetEmpId ? (object) ['employee_id' => $targetEmpId] : null;
            $deferIndividualPreview = (bool) $targetEmpId && ! $request->boolean('print');

            if ($targetEmpId && ! $deferIndividualPreview) {
                $employee = Employee::visibleTo($user)
                    ->where('employee_id', $targetEmpId)
                    ->with($this->reportRelations($user))
                    ->first();
            }

            if ($employee) {
                $qualificationsByLevel = $this->extractQualificationsByLevel($employee);
                $latestDecision = $employee->decisions->sortByDesc('issue_date')->first();
            }
        } elseif ($reportType === 'roster_19') {
            $rosterQuery = $this->buildFilteredRosterQuery($request, $user)
                ->with($this->reportRelations($user))
                ->orderBy('full_name_ar');
            if ($request->boolean('print')) {
                $rosterEmployees = $rosterQuery->get();
                $rosterActualTotal = $rosterEmployees->count();
                $rosterHasMore = false;
                $rosterCapReached = false;
                $pagedRoster = null;
            } else {
                $pagedRoster = BrowseLimitService::paginate($rosterQuery, $request, 10);
                $rosterEmployees = $pagedRoster['paginator'];
                $rosterActualTotal = $pagedRoster['actualTotal'];
                $rosterHasMore = $pagedRoster['hasMore'];
                $rosterCapReached = $pagedRoster['capReached'];
            }

            $isInfiniteAjax = $request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->boolean('ajax'));
            if ($isInfiniteAjax && $pagedRoster !== null) {
                $page = $rosterEmployees->currentPage();
                $startIndex = $pagedRoster['startIndex'];
                $isEmptyAppendPage = $rosterEmployees->isEmpty() && $page > 1;

                return response()->json(array_merge([
                    'html' => $isEmptyAppendPage ? '' : view('reports.partials._roster_19_rows', ['rosterEmployees' => $rosterEmployees, 'startIndex' => $startIndex, 'isAppend' => $page > 1])->render(),
                    'mobile_html' => $isEmptyAppendPage ? '' : view('reports.partials._roster_19_mobile_cards', ['rosterEmployees' => $rosterEmployees, 'startIndex' => $startIndex, 'isAppend' => $page > 1])->render(),
                ], BrowseLimitService::jsonPaginationMeta($pagedRoster)));
            }

            $appliedFilters = [
                'الجهة / الكلية' => ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all')
                    ? ($faculties->firstWhere('organizational_unit_id', $request->input('faculty_id'))?->unit_name_ar ?? 'الكل')
                    : 'كافة الكليات',
                'القسم' => $request->filled('department_id')
                    ? ($departments->firstWhere('organizational_unit_id', $request->input('department_id'))?->unit_name_ar ?? 'الكل')
                    : 'كافة الأقسام',
                'الدرجة الحالية' => $request->filled('rank_id')
                    ? ($ranks->firstWhere('academic_rank_id', $request->input('rank_id'))?->rank_name_ar ?? 'الكل')
                    : 'الكل',
                'الموقف الوظيفي' => $request->input('appointment_basis') ?: ($request->filled('position_id')
                    ? ($positions->firstWhere('job_position_id', $request->input('position_id'))?->position_name_ar ?? 'الكل')
                    : 'الكل'),
                'الحالة بكشف الراتب' => $request->input('payroll_status') ?: ($request->filled('payroll_status_id')
                    ? ($payrollStatuses->firstWhere('payroll_status_id', $request->input('payroll_status_id'))?->status_name_ar ?? 'الكل')
                    : 'الكل'),
                'الوضع الحالي' => $request->filled('status_id')
                    ? ($statuses->firstWhere('employment_status_id', $request->input('status_id'))?->status_name_ar ?? 'الكل')
                    : 'الكل',
                'فئة الكادر' => match ($request->input('staff_type')) {
                    'academic' => 'أكاديمي (شامل المتعاقدين)',
                    'administrative' => 'إداري (شامل المتعاقدين)',
                    'dual' => 'ذوو المهام المزدوجة (ملاحظة)',
                    'hourly' => 'متعاقد',
                    default => 'الكل',
                },
                'حالة الاعتماد' => $request->filled('approval_status') && $request->input('approval_status') !== 'all'
                    ? StaffConstants::approvalStatusLabel($request->input('approval_status'))
                    : 'الكل',
                'الجنس' => $request->filled('gender') ? StaffConstants::genderLabel($request->input('gender')) : 'الكل',
            ];
        } elseif ($reportType === 'custom_builder') {
            $customQuery = $this->buildFilteredRosterQuery($request, $user)
                ->with($this->reportRelations($user))
                ->orderBy('full_name_ar');
            if ($request->boolean('print')) {
                $emps = $customQuery->get();
                $pagedCustom = null;
                $customPaginator = null;
                $customTotalCount = $emps->count();
                $customHasMore = false;
                $customCapReached = false;
                $startOffset = 0;
            } else {
                $pagedCustom = BrowseLimitService::paginate($customQuery, $request, 10);
                $emps = $pagedCustom['paginator'];
                $customPaginator = $emps;
                $customTotalCount = $pagedCustom['actualTotal'];
                $customHasMore = $pagedCustom['hasMore'];
                $customCapReached = $pagedCustom['capReached'];
                $startOffset = $pagedCustom['startIndex'];
            }

            if ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all') {
                $selectedFacultyName = $faculties->firstWhere('organizational_unit_id', $request->input('faculty_id'))?->unit_name_ar ?? 'كافة الكليات والمراكز';
            }

            foreach ($emps as $idx => $emp) {
                $customReportData[] = $this->formatCustomReportRow($startOffset + $idx, $emp, $user);
            }

            $isInfiniteAjax = $request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->boolean('ajax'));
            if ($isInfiniteAjax && $pagedCustom !== null) {
                $page = $customPaginator->currentPage();
                $isEmptyAppendPage = empty($customReportData) && $page > 1;

                return response()->json(array_merge([
                    'html' => $isEmptyAppendPage ? '' : view('reports.partials._custom_builder_rows', ['customReportData' => $customReportData, 'selectedColumns' => $selectedColumns, 'isAppend' => $page > 1])->render(),
                    'mobile_html' => $isEmptyAppendPage ? '' : view('reports.partials._custom_builder_mobile_cards', ['customReportData' => $customReportData, 'selectedColumns' => $selectedColumns, 'availableColumns' => $availableColumns, 'isAppend' => $page > 1])->render(),
                ], BrowseLimitService::jsonPaginationMeta($pagedCustom)));
            }
        } elseif ($reportType === 'matrices') {
            $collegeId = ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all')
                ? $request->input('faculty_id')
                : null;
            $allowedStaffTypes = $user ? $user->effectiveStaffTypes() : ['all'];
            $dataDomain = ($user && ! $user->isSuperAdmin()) ? ($user->data_domain ?? 'all') : 'all';

            $matrixData = match ($matrixCode) {
                'eh1' => $this->matrixService->getMatrixEh1($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh2' => $this->matrixService->getMatrixEh2($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh3' => $this->matrixService->getMatrixEh3($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh4' => $this->matrixService->getMatrixEh4($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh5' => $this->matrixService->getMatrixEh5($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh6' => $this->matrixService->getMatrixEh6($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh7' => $this->matrixService->getMatrixEh7($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh8' => $this->matrixService->getMatrixEh8($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                'eh9' => $this->matrixService->getMatrixEh9($scopeUnitIds, $allowedStaffTypes, $dataDomain),
                default => $this->matrixService->getSummaryStar1($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain),
            };

            if ($matrixCode !== 'star1' && ! empty($matrixData)) {
                $matrixChartLabels = $matrixData['faculties'] ?? [];
                $matrixChartDatasets = $matrixData['chartDatasets'] ?? [];
            }
        }

        return view('reports.index', compact(
            'reportType',
            'matrixCode',
            'faculties',
            'departments',
            'ranks',
            'statuses',
            'positions',
            'payrollStatuses',
            'distinctAppointmentBases',
            'distinctPayrollStatuses',
            'employeeList',
            'sidebarHasMore',
            'sidebarTotal',
            'sidebarCapReached',
            'employee',
            'qualificationsByLevel',
            'latestDecision',
            'rosterEmployees',
            'rosterHasMore',
            'rosterCapReached',
            'rosterActualTotal',
            'appliedFilters',
            'availableColumns',
            'selectedColumns',
            'customReportData',
            'customPaginator',
            'customHasMore',
            'customCapReached',
            'customTotalCount',
            'selectedFacultyName',
            'matrixData',
            'matrixChartLabels',
            'matrixChartDatasets',
            'activeEmployeeId',
            'deferIndividualPreview',
            'sidebarEmployee'
        ));
    }

    /**
     * تصدير كشف الكادر إلى CSV UTF-8.
     */
    public function export(Request $request)
    {
        abort_unless($request->input('type') === 'roster_19', 404);
        abort_unless(strtolower((string) $request->input('format')) === 'csv', 404);

        $user = $this->currentUser();
        $availableColumns = $this->availableCustomColumns();
        $selectedColumns = $request->has('columns')
            ? $this->resolveSelectedColumns($request, $availableColumns)
            : array_keys($availableColumns);

        $headerRow = [];
        foreach ($selectedColumns as $colKey) {
            $headerRow[] = $availableColumns[$colKey] ?? $colKey;
        }

        $idx = 0;
        $rows = $this->buildFilteredRosterQuery($request, $user)
            ->with($this->reportRelations($user))
            ->orderBy('full_name_ar')
            ->orderBy('employee_id')
            ->lazy(250)
            ->map(function ($emp) use (&$idx, $selectedColumns, $user) {
                $row = $this->formatCustomReportRow($idx, $emp, $user);
                $outRow = [];
                foreach ($selectedColumns as $colKey) {
                    $outRow[] = $row[$colKey] ?? '';
                }

                $idx++;

                return $outRow;
            });

        $stamp = now()->format('Ymd_His');

        return $this->spreadsheet->streamCsv("uas_report_{$stamp}.csv", $headerRow, $rows);
    }

    /**
     * بناء استعلام كوادر التقرير مع كافة فلاتر الكشف والتقرير المخصص وفق الجداول المعيارية
     */
    private function buildFilteredRosterQuery(Request $request, ?AppUser $user): Builder
    {
        $query = Employee::visibleTo($user);

        if ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all') {
            $facultyIds = OrganizationalUnit::selfAndDescendantIds((string) $request->input('faculty_id'));
            $query->whereHas('unitAssignments', function (Builder $u) use ($facultyIds) {
                $u->where('is_primary_unit', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                    ->whereIn('organizational_unit_id', $facultyIds);
            });
        }

        if ($request->filled('department_id')) {
            $deptId = $request->input('department_id');
            $query->whereHas('unitAssignments', function (Builder $u) use ($deptId) {
                $u->where('is_primary_unit', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                    ->where('organizational_unit_id', $deptId);
            });
        }

        if ($request->filled('rank_id')) {
            $rankId = $request->input('rank_id');
            $query->whereHas('academicStaff.rankHistories', function (Builder $r) use ($rankId) {
                $r->where('is_current', true)->where('academic_rank_id', $rankId);
            });
        }

        if ($request->filled('position_id')) {
            $posId = $request->input('position_id');
            $query->whereHas('employmentRecords', function (Builder $e) use ($posId) {
                $e->where('is_primary', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentEmployment'))
                    ->where('job_position_id', $posId);
            });
        } elseif ($request->filled('appointment_basis')) {
            $basis = trim((string) $request->input('appointment_basis'));
            $query->whereHas('employmentRecords', function (Builder $e) use ($basis) {
                $e->where('is_primary', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentEmployment'))
                    ->whereHas('jobPosition', fn (Builder $p) => $p->where('position_name_ar', $basis));
            });
        }

        if ($request->filled('payroll_status_id')) {
            $psId = $request->input('payroll_status_id');
            $query->whereHas('latestPayroll', fn (Builder $p) => $p->where('payroll_status_id', $psId));
        } elseif ($request->filled('payroll_status')) {
            $psName = trim((string) $request->input('payroll_status'));
            $query->whereHas('latestPayroll.payrollStatus', fn (Builder $p) => $p->where('status_name_ar', $psName));
        }

        if ($request->filled('status_id')) {
            $statusId = $request->input('status_id');
            $query->whereHas('employmentRecords', function (Builder $e) use ($statusId) {
                $e->where('is_primary', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentEmployment'))
                    ->where('employment_status_id', $statusId);
            });
        }

        if ($request->filled('gender')) {
            $norm = StaffConstants::normalizeGender($request->input('gender'));
            if ($norm === StaffConstants::GENDER_MALE) {
                $query->whereIn('gender', ['male', 'M', 'ذكر']);
            } elseif ($norm === StaffConstants::GENDER_FEMALE) {
                $query->whereIn('gender', ['female', 'F', 'أنثى', 'انثى']);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->search($term, false);
        }

        if ($request->filled('staff_type') && $request->input('staff_type') !== 'all') {
            $query->ofStaffTypeFilter((string) $request->input('staff_type'));
        }

        $canViewUnapproved = $user && ($user->isSuperAdmin() || $user->hasPermission('employees.update|change_requests.approve'));
        if ($canViewUnapproved && $request->filled('approval_status')) {
            if ($request->input('approval_status') !== 'all') {
                $query->where('approval_status', $request->input('approval_status'));
            }
        } else {
            $query->approvedOnly();
        }

        if ($request->filled('contract_status') && $request->input('contract_status') !== 'all') {
            $today = now()->toDateString();
            $cs = $request->input('contract_status');
            $query->whereHas('hourlyContractor.contracts', function (Builder $c) use ($cs, $today) {
                if ($cs === 'active') {
                    $c->where('contract_start_date', '<=', $today)
                        ->where(fn ($q) => $q->whereNull('contract_end_date')->orWhere('contract_end_date', '>=', $today));
                } elseif ($cs === 'expired') {
                    $c->whereNotNull('contract_end_date')->where('contract_end_date', '<', $today);
                } elseif ($cs === 'upcoming') {
                    $c->where('contract_start_date', '>', $today);
                }
            });
        }

        return $query;
    }

    private function reportRelations(?AppUser $user = null): array
    {
        $canViewConfidential = $user?->canViewConfidentialDocuments() ?? false;
        $visibleDocsScope = function ($q) use ($canViewConfidential, $user): void {
            if (! $canViewConfidential) {
                $q->where(function ($sub) use ($user): void {
                    $sub->where('is_confidential', false);
                    if ($user?->employee_id) {
                        $sub->orWhere('employee_id', $user->employee_id);
                    }
                });
            }
        };

        return [
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'academicStaff.rankHistories.academicRank',
            'academicStaff.currentRankAssignment.academicRank',
            'academicStaff.latestRankAssignment.academicRank',
            'administrativeStaff.currentGradeAssignment.jobGrade',
            'administrativeStaff.latestGradeAssignment.jobGrade',
            'hourlyContractor.latestContract',
            'currentEmployment.employmentStatus',
            'currentEmployment.jobPosition',
            'currentEmployment.jobTitle',
            'latestEmployment.employmentStatus',
            'latestEmployment.jobPosition',
            'latestEmployment.jobTitle',
            'latestPayroll.payrollStatus',
            'latestPayroll.jobTitle',
            'latestPayroll.jobGrade',
            'exactSpecialization',
            'appointmentQualLevel',
            'qualifications.level',
            'qualifications.specialization',
            'qualifications.university',
            'qualifications.country',
            'decisions.type',
            'documents' => fn ($q) => tap($q, $visibleDocsScope)->with(['versions', 'documentType']),
            'photoDocument' => fn ($q) => tap($q, $visibleDocsScope)->with('currentVersion'),
        ];
    }

    private function extractQualificationsByLevel(Employee $emp): array
    {
        $bachelor = null;
        $master = null;
        $phd = null;

        foreach ($emp->qualifications as $q) {
            $lvlCode = strtolower((string) ($q->level?->level_code ?? ''));
            $lvlName = (string) ($q->level?->level_name_ar ?? '');

            if ($lvlCode === 'phd' || str_contains($lvlName, 'دكتوراه')) {
                $phd = $q;
            } elseif ($lvlCode === 'master' || str_contains($lvlName, 'ماجستير')) {
                $master = $q;
            } elseif ($lvlCode === 'bachelor' || str_contains($lvlName, 'بكالوريوس') || str_contains($lvlName, 'ليسانس')) {
                $bachelor = $q;
            }
        }

        return [
            'bachelor' => $bachelor,
            'master' => $master,
            'phd' => $phd,
        ];
    }

    private function availableCustomColumns(): array
    {
        return [
            'serial' => 'م',
            'employee_number' => 'الرقم الوظيفي',
            'national_id' => 'الرقم الوطني',
            'full_name_ar' => 'الاسم الرباعي',
            'gender' => 'الجنس',
            'date_of_birth' => 'تاريخ الميلاد',
            'place_of_birth' => 'مكان الميلاد',
            'phone_number' => 'رقم الجوال',
            'appointment_basis' => 'الموقف الوظيفي',
            'payroll_status' => 'الحالة بكشف الراتب',
            'payroll_job_title' => 'الوظيفة بكشف الراتب',
            'payroll_job_grade' => 'الدرجة بكشف الراتب',
            'first_appointment_date' => 'تاريخ التعيين أول مرة',
            'initial_appointing_entity' => 'الجهة المعين بها',
            'academic_appointment_date' => 'تاريخ التعيين الأكاديمي',
            'qualification_at_appointment' => 'المؤهل عند التعيين',
            'initial_rank' => 'الرتبة عند التعيين',
            'faculty' => 'الكلية / المركز',
            'dept' => 'القسم / الإدارة',
            'academic_rank' => 'الرتبة العلمية الحالية',
            'academic_status' => 'الحالة الوظيفية الحالية',
            'specialization' => 'التخصص الدقيق',
            'bachelor_date' => 'سنة البكالوريوس',
            'master_date' => 'سنة الماجستير',
            'phd_date' => 'سنة الدكتوراه',
            'decision_number' => 'رقم آخر قرار',
            'decision_date' => 'تاريخ القرار',
            'decision_status' => 'حالة القرار (سارٍ)',
            'doc_link' => 'الوثيقة المرفقة',
            'staff_type' => 'فئة الكادر',
            'contractor_classification' => 'تصنيف وظيفة المتعاقد',
            'first_contract_date' => 'تاريخ التعاقد الأول',
            'contract_number' => 'رقم آخر عقد',
            'wage_system' => 'نظام الأجر',
            'approved_wage' => 'الأجر المعتمد',
            'weekly_hours' => 'ساعات التعاقد/أسبوع',
            'contract_start_date' => 'بداية العقد',
            'contract_end_date' => 'نهاية العقد',
            'contract_status' => 'حالة العقد',
            'estimated_monthly_due' => 'المستحق الشهري التقديري',
            'approval_status' => 'حالة الاعتماد',
            'dual_role_conflict' => 'تعارض الأدوار',
        ];
    }

    private function resolveSelectedColumns(Request $request, array $available): array
    {
        $requested = $request->input('columns');
        if (is_array($requested) && ! empty($requested)) {
            $filtered = array_values(array_intersect(array_keys($available), $requested));
            if (! empty($filtered)) {
                return $filtered;
            }
        }

        return [
            'serial',
            'employee_number',
            'full_name_ar',
            'gender',
            'appointment_basis',
            'payroll_status',
            'faculty',
            'dept',
            'academic_rank',
            'academic_status',
        ];
    }

    private function formatCustomReportRow(int $idx, Employee $emp, ?AppUser $user = null): array
    {
        $empRec = $emp->active_employment;
        $ou = $emp->current_unit;
        $faculty = $ou?->parent ?? $ou;
        $dept = ($ou && $ou->parent_unit_id) ? $ou : null;

        $quals = $this->extractQualificationsByLevel($emp);
        $bachelor = $quals['bachelor'];
        $master = $quals['master'];
        $phd = $quals['phd'];

        $earliestRankHistory = $emp->academicStaff?->rankHistories->sortBy('start_date')->first();
        $lastDecision = $emp->decisions->sortByDesc('issue_date')->first();
        $firstDoc = $emp->documents->first();
        $payroll = $emp->latestPayroll;
        $hourly = $emp->hourlyContractor;
        $latestContract = $hourly?->latestContract;

        $spec = $emp->exactSpecialization?->specialization_name_ar
            ?? $phd?->specialization?->specialization_name_ar
            ?? $master?->specialization?->specialization_name_ar
            ?? $bachelor?->specialization?->specialization_name_ar
            ?? 'غير محدد';

        $canViewSensitivePii = $user && $user->hasPermission('employees.view');

        return [
            'serial' => $idx + 1,
            'employee_number' => $emp->employee_number ?? '—',
            'national_id' => $canViewSensitivePii
                ? ($emp->national_id ?? '—')
                : (EncryptionAtRestService::maskIdentifier($emp->national_id) ?? '—'),
            'full_name_ar' => $emp->full_name_ar,
            'gender' => $emp->gender_label,
            'date_of_birth' => $emp->date_of_birth ? $emp->date_of_birth->format('Y-m-d') : '—',
            'place_of_birth' => $emp->place_of_birth ?? '—',
            'phone_number' => $canViewSensitivePii
                ? ($emp->phone_number ?? '—')
                : (EncryptionAtRestService::maskIdentifier($emp->phone_number) ?? '—'),
            'appointment_basis' => $empRec?->jobPosition?->position_name_ar ?? 'غير محدد',
            'payroll_status' => $payroll?->payrollStatus?->status_name_ar ?? 'غير محدد',
            'payroll_job_title' => $payroll?->jobTitle?->title_name_ar ?? $empRec?->jobTitle?->title_name_ar ?? 'غير محدد',
            'payroll_job_grade' => $payroll?->jobGrade?->grade_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'غير محدد',
            'first_appointment_date' => $emp->first_appointment_date
                ? $emp->first_appointment_date->format('Y-m-d')
                : ($empRec?->start_date ? $empRec->start_date->format('Y-m-d') : '—'),
            'initial_appointing_entity' => $emp->initial_appointing_entity ?? ($faculty?->unit_name_ar ?? '—'),
            'academic_appointment_date' => $emp->academicStaff?->academic_appointment_date
                ? $emp->academicStaff->academic_appointment_date->format('Y-m-d')
                : '—',
            'qualification_at_appointment' => $emp->appointmentQualLevel?->level_name_ar ?? '—',
            'initial_rank' => $earliestRankHistory?->academicRank?->rank_name_ar ?? '—',
            'faculty' => $faculty?->unit_name_ar ?? 'غير محدد',
            'dept' => $dept?->unit_name_ar ?? 'عام',
            'academic_rank' => $emp->current_academic_rank?->rank_name_ar ?? ($empRec?->jobTitle?->title_name_ar ?? '—'),
            'academic_status' => $empRec?->employmentStatus?->status_name_ar ?? 'غير محدد',
            'specialization' => $spec,
            'bachelor_date' => $bachelor?->graduation_date?->format('Y') ?? '—',
            'master_date' => $master?->graduation_date?->format('Y') ?? '—',
            'phd_date' => $phd?->graduation_date?->format('Y') ?? '—',
            'decision_number' => $lastDecision?->decision_number ?? '—',
            'decision_date' => $lastDecision?->issue_date ? $lastDecision->issue_date->format('Y-m-d') : '—',
            'decision_status' => $lastDecision ? ($lastDecision->is_valid ? 'سارٍ' : 'غير سارٍ') : '—',
            'doc_name' => $firstDoc?->auto_link_number ?? $firstDoc?->document_title ?? '',
            'doc_link' => $firstDoc?->auto_link_number ?? $firstDoc?->document_title ?? '—',
            'staff_type' => $emp->staff_type_label,
            'contractor_classification' => $hourly ? $hourly->classification_label : '—',
            'first_contract_date' => $hourly?->first_contract_date?->format('Y-m-d') ?? '—',
            'contract_number' => $latestContract?->contract_number ?? '—',
            'wage_system' => $latestContract?->wage_system_label ?? '—',
            'approved_wage' => $latestContract?->approved_wage !== null ? number_format((float) $latestContract->approved_wage, 2) : '—',
            'weekly_hours' => $latestContract?->weekly_hours ?? $hourly?->weekly_hours ?? '—',
            'contract_start_date' => ($latestContract?->contract_start_date ?? $hourly?->contract_start_date)?->format('Y-m-d') ?? '—',
            'contract_end_date' => ($latestContract?->contract_end_date ?? $hourly?->contract_end_date)?->format('Y-m-d') ?? '—',
            'contract_status' => $latestContract?->contract_status_label ?? '—',
            'estimated_monthly_due' => $latestContract?->estimated_monthly_due !== null ? number_format((float) $latestContract->estimated_monthly_due, 2) : '—',
            'approval_status' => StaffConstants::approvalStatusLabel($emp->approval_status ?? 'approved'),
            'dual_role_conflict' => $emp->hasDualRoleConflict() ? 'نعم — تعارض أدوار' : 'لا',
        ];
    }
}
