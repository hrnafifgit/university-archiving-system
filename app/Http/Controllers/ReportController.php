<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\OrganizationalUnit;
use App\Services\AuditLogService;
use App\Services\BrowseLimitService;
use App\Services\EncryptionAtRestService;
use App\Services\ReferenceCacheService;
use App\Services\ReportMatrixService;
use App\Services\XlsxSpreadsheetService;
use App\Support\Code128Svg;
use App\Support\QrCodeSvg;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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
            $previewMode = $request->input('view') === 'id_card' ? 'id_card' : 'statement';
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
            $isAcademicStatement = $employee !== null && $employee->primaryCategory() === 'academic';
            $academicStatement = ($previewMode === 'statement' && $isAcademicStatement)
                ? $this->buildAcademicStatementData($employee, $qualificationsByLevel)
                : null;
            $idCardData = ($employee && $previewMode === 'id_card')
                ? self::buildIdCardData($employee)
                : null;

            return view('reports.partials._individual_preview', compact(
                'employee',
                'qualificationsByLevel',
                'latestDecision',
                'isAcademicStatement',
                'academicStatement',
                'previewMode',
                'idCardData'
            ));
        }

        if ($reportType === 'individual' && $request->input('partial') === 'sidebar') {
            $previewMode = $request->input('view') === 'id_card' ? 'id_card' : 'statement';
            $empListQuery = Employee::visibleTo($user)
                ->select(['employee_id', 'full_name_ar', 'employee_number'])
                ->with([
                    'academicStaff:employee_id',
                    'administrativeStaff:employee_id',
                    'hourlyContractor:employee_id,job_classification',
                ])
                ->orderBy('full_name_ar');

            if ($request->filled('search_emp')) {
                $s = trim((string) $request->input('search_emp'));
                $empListQuery->search($s, false);
            }

            $pagedSidebar = BrowseLimitService::paginate($empListQuery, $request, BrowseLimitService::DEFAULT_PER_PAGE, 'sidebar_page');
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
                'html' => $isEmptySidebarAppend ? '' : view('reports.partials._individual_sidebar_list', compact('employeeList', 'employee', 'previewMode'))->render(),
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
        $distinctAppointmentBases = collect();

        if ($needsFilterLookups) {
            $faculties = OrganizationalUnit::accessibleTopBranches($scopeUnitIds);

            if ($reportType === 'roster_19') {
                $departmentsQuery = OrganizationalUnit::whereHas('unitType', fn (Builder $q) => $q->where('scope_level', '!=', 'university')->where('is_top_branch', false))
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

                $distinctAppointmentBases = $positions->pluck('position_name_ar')->filter()->unique()->values();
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
        $isAcademicStatement = false;
        $academicStatement = null;
        $previewMode = $request->input('view') === 'id_card' ? 'id_card' : 'statement';
        $idCardData = null;
        $rosterEmployees = collect();
        $rosterHasMore = false;
        $rosterCapReached = false;
        $rosterActualTotal = 0;
        $appliedFilters = [];
        $availableColumns = $reportType === 'custom_builder' ? $this->availableCustomColumns() : [];
        $allCustomColumnKeys = array_keys($availableColumns);
        $defaultCustomColumns = $reportType === 'custom_builder' ? $this->defaultCustomColumns() : [];
        $selectedColumns = $reportType === 'custom_builder'
            ? $this->resolveSelectedColumns($request, $availableColumns)
            : [];
        $hasGeneratedCustom = $reportType === 'custom_builder';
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
                ->with([
                    'academicStaff:employee_id',
                    'administrativeStaff:employee_id',
                    'hourlyContractor:employee_id,job_classification',
                ])
                ->orderBy('full_name_ar');

            if ($request->filled('search_emp')) {
                $s = trim((string) $request->input('search_emp'));
                $empListQuery->search($s, false);
            }

            $pagedSidebar = BrowseLimitService::paginate($empListQuery, $request, BrowseLimitService::DEFAULT_PER_PAGE, 'sidebar_page');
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
                $isAcademicStatement = $employee->primaryCategory() === 'academic';
                $academicStatement = ($previewMode === 'statement' && $isAcademicStatement)
                    ? $this->buildAcademicStatementData($employee, $qualificationsByLevel)
                    : null;
                $idCardData = $previewMode === 'id_card'
                    ? self::buildIdCardData($employee)
                    : null;
            }
        } elseif ($reportType === 'roster_19') {
            $rosterQuery = $this->buildFilteredRosterQuery($request, $user)
                ->with($this->reportRelations($user))
                ->orderBy('full_name_ar')
                ->orderBy('employee_id');
            if ($request->boolean('print')) {
                if (! $user->hasPermission('reports.export')) {
                    abort(403, 'تصدير أو طباعة كامل السجلات يتطلب صلاحية تصدير التقارير (reports.export).');
                }
                $rosterEmployees = $rosterQuery->get();
                $rosterActualTotal = $rosterEmployees->count();
                $rosterHasMore = false;
                $rosterCapReached = false;
                $pagedRoster = null;
            } else {
                $pagedRoster = BrowseLimitService::paginateBatch($rosterQuery, $request, 30, 20);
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
                'الجنس' => $request->filled('gender') ? StaffConstants::genderLabel($request->input('gender')) : 'الكل',
            ];
        } elseif ($reportType === 'custom_builder') {
            if ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all') {
                $selectedFacultyName = $faculties->firstWhere('organizational_unit_id', $request->input('faculty_id'))?->unit_name_ar ?? 'كافة الكليات والمراكز';
            }

            if ($hasGeneratedCustom) {
                $customQuery = $this->buildFilteredRosterQuery($request, $user)
                    ->with($this->reportRelations($user))
                    ->orderBy('full_name_ar')
                    ->orderBy('employee_id');
                if ($request->boolean('print')) {
                    if (! $user->hasPermission('reports.export')) {
                        abort(403, 'تصدير أو طباعة كامل السجلات يتطلب صلاحية تصدير التقارير (reports.export).');
                    }
                    $emps = $customQuery->get();
                    $pagedCustom = null;
                    $customPaginator = null;
                    $customTotalCount = $emps->count();
                    $customHasMore = false;
                    $customCapReached = false;
                    $startOffset = 0;
                } else {
                    $pagedCustom = BrowseLimitService::paginateBatch($customQuery, $request, 30, 20);
                    $emps = $pagedCustom['paginator'];
                    $customPaginator = $emps;
                    $customTotalCount = $pagedCustom['actualTotal'];
                    $customHasMore = $pagedCustom['hasMore'];
                    $customCapReached = $pagedCustom['capReached'];
                    $startOffset = $pagedCustom['startIndex'];
                }

                foreach ($emps as $idx => $emp) {
                    $customReportData[] = $this->formatCustomReportRow($startOffset + $idx, $emp, $user);
                }

                $isInfiniteAjax = $request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->boolean('ajax'));
                if ($isInfiniteAjax && $pagedCustom !== null) {
                    $page = $customPaginator->currentPage();
                    $isEmptyAppendPage = empty($customReportData) && $page > 1;

                    return response()->json(array_merge([
                        'html' => $isEmptyAppendPage ? '' : view('reports.partials._custom_builder_rows', ['customReportData' => $customReportData, 'availableColumns' => $availableColumns, 'selectedColumns' => $selectedColumns, 'isAppend' => $page > 1])->render(),
                        'mobile_html' => '',
                    ], BrowseLimitService::jsonPaginationMeta($pagedCustom)));
                }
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
                'star2' => $this->matrixService->getSummaryStar2($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain),
                default => $this->matrixService->getSummaryStar1($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain),
            };

            if (! in_array($matrixCode, ['star1', 'star2'], true) && ! empty($matrixData)) {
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
            'distinctAppointmentBases',
            'employeeList',
            'sidebarHasMore',
            'sidebarTotal',
            'sidebarCapReached',
            'employee',
            'qualificationsByLevel',
            'latestDecision',
            'isAcademicStatement',
            'academicStatement',
            'previewMode',
            'idCardData',
            'rosterEmployees',
            'rosterHasMore',
            'rosterCapReached',
            'rosterActualTotal',
            'appliedFilters',
            'availableColumns',
            'defaultCustomColumns',
            'selectedColumns',
            'hasGeneratedCustom',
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
     * تصدير التقارير المعتمدة إلى Excel (.xlsx) فقط: الكشف، التقرير المخصص، وعقود المتعاقدين.
     */
    public function export(Request $request)
    {
        $reportType = (string) $request->input('type');
        abort_unless(in_array($reportType, ['roster_19', 'custom_builder', 'contractors'], true), 404);

        $rawFormat = $request->input('format');
        $format = ($rawFormat === null || $rawFormat === '') ? 'xlsx' : strtolower((string) $rawFormat);
        abort_unless($format === 'xlsx', 404);

        $user = $this->currentUser();

        return match ($reportType) {
            'roster_19' => $this->exportRosterExcel($request, $user),
            'custom_builder' => $this->exportCustomBuilderExcel($request, $user),
            'contractors' => $this->exportContractorsExcel($request, $user),
        };
    }

    /**
     * تصدير كشف الكادر (roster_19) كملف Excel (.xlsx) منسّق.
     */
    private function exportRosterExcel(Request $request, ?AppUser $user)
    {
        if (! $user || ! $user->hasPermission('reports.export')) {
            abort(403, 'تصدير كشف الكادر يتطلب صلاحية تصدير التقارير (reports.export).');
        }

        $hasExplicitColumns = $request->has('columns') && is_array($request->input('columns')) && ! empty($request->input('columns'));

        if ($hasExplicitColumns) {
            $availableColumns = $this->availableCustomColumns();
            $selectedColumns = $this->resolveSelectedColumns($request, $availableColumns);
            $headerRow = array_map(static fn (string $colKey): string => $availableColumns[$colKey] ?? $colKey, $selectedColumns);
        } else {
            $rosterColumns = $this->rosterExportColumns();
            $selectedColumns = array_keys($rosterColumns);
            $headerRow = array_values($rosterColumns);
        }

        $idx = 0;
        $rows = $this->buildFilteredRosterQuery($request, $user)
            ->with($this->reportRelations($user))
            ->orderBy('full_name_ar')
            ->orderBy('employee_id')
            ->lazy(250)
            ->map(function (Employee $emp) use (&$idx, $selectedColumns, $hasExplicitColumns, $user): array {
                $row = $hasExplicitColumns
                    ? $this->formatCustomReportRow($idx, $emp, $user)
                    : $this->formatRosterExportRow($idx, $emp, $user);
                $outRow = [];
                foreach ($selectedColumns as $colKey) {
                    $outRow[] = $row[$colKey] ?? '';
                }

                $idx++;

                return $outRow;
            })
            ->all();

        $rowCount = count($rows);
        $stamp = now()->format('Ymd_His');
        AuditLogService::log('REPORT_EXPORT', 'reports', null, null, [
            'report_type' => 'roster_19',
            'format' => 'xlsx',
            'row_count' => $rowCount,
            'columns' => $selectedColumns,
            'includes_pii' => (bool) ($user->hasPermission('employees.view') && (in_array('national_id', $selectedColumns, true) || in_array('phone_number', $selectedColumns, true))),
            'filters' => $this->activeExportAuditFilters($request),
        ]);

        $extraHeaders = ['X-Export-Row-Count' => (string) $rowCount];
        if (! $hasExplicitColumns) {
            $groupRows = $this->rosterExportGroupRows($request, $rowCount);

            return $this->spreadsheet->downloadGroupedXlsx(
                "uas_roster_{$stamp}.xlsx",
                $groupRows,
                $headerRow,
                $rows,
                'كشف الكادر',
                $extraHeaders
            );
        }

        return $this->spreadsheet->downloadXlsx(
            "uas_roster_{$stamp}.xlsx",
            $headerRow,
            $rows,
            'كشف الكادر',
            null,
            $extraHeaders
        );
    }

    /**
     * تصدير التقرير المخصص (custom_builder) حسب الأعمدة المختارة والفلاتر والأعمدة المحجوبة.
     */
    private function exportCustomBuilderExcel(Request $request, ?AppUser $user)
    {
        if (! $user || ! $user->hasPermission('reports.export')) {
            abort(403, 'تصدير التقرير المخصص يتطلب صلاحية تصدير التقارير (reports.export).');
        }

        $availableColumns = $this->availableCustomColumns();
        $selectedColumns = $this->resolveSelectedColumns($request, $availableColumns);
        $maskedColumns = $this->resolveMaskedColumns($request, $selectedColumns);
        $maskedLookup = array_flip($maskedColumns);
        $headerRow = array_map(static fn (string $colKey): string => $availableColumns[$colKey] ?? $colKey, $selectedColumns);

        $idx = 0;
        $rows = $this->buildFilteredRosterQuery($request, $user)
            ->with($this->reportRelations($user))
            ->orderBy('full_name_ar')
            ->orderBy('employee_id')
            ->lazy(250)
            ->map(function (Employee $emp) use (&$idx, $selectedColumns, $maskedLookup, $user): array {
                $row = $this->formatCustomReportRow($idx, $emp, $user);
                $outRow = [];
                foreach ($selectedColumns as $colKey) {
                    $outRow[] = isset($maskedLookup[$colKey]) ? '••••' : ($row[$colKey] ?? '');
                }

                $idx++;

                return $outRow;
            })
            ->all();

        $rowCount = count($rows);
        $stamp = now()->format('Ymd_His');
        $titleScope = match ((string) $request->input('staff_type')) {
            'hourly' => 'تقرير بيانات المتعاقدين',
            'administrative' => 'تقرير بيانات الكادر الإداري',
            'dual' => 'تقرير بيانات الكادر المزدوج',
            'academic' => 'تقرير بيانات الكادر الأكاديمي',
            default => 'تقرير بيانات كادر الجامعة',
        };

        $lastColIdx = max(0, count($selectedColumns) - 1);
        $groupRows = [
            [
                ['label' => "الجمهورية اليمنية — جامعة إب | {$titleScope}", 'start' => 0, 'end' => $lastColIdx, 'style' => 4],
            ],
            [
                ['label' => $this->buildExportMetaLine($request, $rowCount, count($selectedColumns)), 'start' => 0, 'end' => $lastColIdx, 'style' => 5],
            ],
        ];

        $unmaskedColumns = array_values(array_diff($selectedColumns, $maskedColumns));
        AuditLogService::log('REPORT_EXPORT', 'reports', null, null, [
            'report_type' => 'custom_builder',
            'format' => 'xlsx',
            'row_count' => $rowCount,
            'columns' => $selectedColumns,
            'masked_columns' => $maskedColumns,
            'includes_pii' => (bool) ($user->hasPermission('employees.view') && (in_array('national_id', $unmaskedColumns, true) || in_array('phone_number', $unmaskedColumns, true))),
            'filters' => $this->activeExportAuditFilters($request),
        ]);

        return $this->spreadsheet->downloadGroupedXlsx(
            "uas_custom_report_{$stamp}.xlsx",
            $groupRows,
            $headerRow,
            $rows,
            'تقرير مخصص',
            ['X-Export-Row-Count' => (string) $rowCount]
        );
    }

    /**
     * تصدير تقرير عقود المتعاقدين (contractors) كملف Excel (.xlsx) مطابق للعرض والفلاتر النشطة.
     */
    private function exportContractorsExcel(Request $request, ?AppUser $user)
    {
        if (! $user || ! $user->hasPermission('reports.export|decisions.export')) {
            abort(403, 'تصدير تقرير المتعاقدين يتطلب صلاحية تصدير التقارير أو القرارات (reports.export أو decisions.export).');
        }

        $headerRow = [
            'م',
            'رقم العقد',
            'اسم المتعاقد',
            'التصنيف',
            'الكلية / القسم',
            'ساعات التعاقد/أسبوع',
            'تاريخ البداية',
            'تاريخ الانتهاء',
            'الحالة',
        ];

        $idx = 0;
        $rows = app(DecisionController::class)
            ->buildContractorsReportQuery($request, $user)
            ->orderBy('contract_end_date')
            ->orderBy('contract_id')
            ->lazy(250)
            ->map(function ($con) use (&$idx): array {
                $emp = $con->employee;
                $ou = $emp?->current_unit;
                $faculty = $ou?->parent ?? $ou;
                $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
                $unitLabel = collect([$faculty?->unit_name_ar, $dept?->unit_name_ar])
                    ->filter()
                    ->implode(' — ');
                $statusLabel = match ($con->contract_status) {
                    'active' => 'نشط',
                    'expired' => 'منتهٍ',
                    'upcoming' => 'قادم',
                    default => 'غير محدد',
                };

                $idx++;

                return [
                    $idx,
                    $con->contract_number ?? '—',
                    $emp?->full_name_ar ?? '—',
                    $emp?->hourlyContractor ? StaffConstants::hourlyClassificationLabel($emp->hourlyContractor->job_classification) : 'غير محدد',
                    $unitLabel !== '' ? $unitLabel : '—',
                    $con->weekly_hours ?? '—',
                    $con->contract_start_date?->format('Y-m-d') ?? '—',
                    $con->contract_end_date?->format('Y-m-d') ?? '—',
                    $statusLabel,
                ];
            })
            ->all();

        $rowCount = count($rows);
        $stamp = now()->format('Ymd_His');
        $groupRows = [
            [
                ['label' => 'الجمهورية اليمنية — جامعة إب | تقرير عقود المتعاقدين وحالاتها', 'start' => 0, 'end' => 8, 'style' => 4],
            ],
            [
                ['label' => $this->buildExportMetaLine($request, $rowCount, null, true), 'start' => 0, 'end' => 8, 'style' => 5],
            ],
        ];

        AuditLogService::log('REPORT_EXPORT', 'reports', null, null, [
            'report_type' => 'contractors',
            'format' => 'xlsx',
            'row_count' => $rowCount,
            'includes_pii' => false,
            'filters' => array_filter([
                'faculty_id' => $request->input('faculty_id'),
                'job_classification' => $request->input('job_classification'),
                'contract_year' => $request->input('contract_year'),
                'contract_status' => $request->input('contract_status'),
                'search' => $request->input('search'),
            ], static fn ($v) => $v !== null && $v !== '' && $v !== 'all'),
        ]);

        return $this->spreadsheet->downloadGroupedXlsx(
            "uas_contractors_{$stamp}.xlsx",
            $groupRows,
            $headerRow,
            $rows,
            'عقود المتعاقدين',
            ['X-Export-Row-Count' => (string) $rowCount]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function activeExportAuditFilters(Request $request): array
    {
        return array_filter([
            'faculty_id' => $request->input('faculty_id'),
            'department_id' => $request->input('department_id'),
            'staff_type' => $request->input('staff_type'),
            'rank_id' => $request->input('rank_id'),
            'status_id' => $request->input('status_id'),
            'position_id' => $request->input('position_id'),
            'appointment_basis' => $request->input('appointment_basis'),
            'gender' => $request->input('gender'),
            'contract_status' => $request->input('contract_status'),
            'search' => $request->input('search'),
        ], static fn ($v) => $v !== null && $v !== '' && $v !== 'all');
    }

    /**
     * بناء سطر البيانات الوصفية وتلخيص التصفية في الترويسة العلوية لملفات Excel.
     */
    private function buildExportMetaLine(Request $request, int $recordCount, ?int $columnCount = null, bool $isContractors = false): string
    {
        $filterParts = [];

        if (! $isContractors && $request->filled('staff_type') && $request->input('staff_type') !== 'all') {
            $filterParts[] = 'الفئة: '.match ((string) $request->input('staff_type')) {
                'academic' => 'أكاديمي',
                'administrative' => 'إداري',
                'dual' => 'مزدوج المهام',
                'hourly' => 'متعاقد',
                default => (string) $request->input('staff_type'),
            };
        }

        if ($isContractors && $request->filled('job_classification') && $request->input('job_classification') !== 'all') {
            $filterParts[] = 'التصنيف: '.StaffConstants::hourlyClassificationLabel((string) $request->input('job_classification'));
        }

        if ($isContractors && $request->filled('contract_year') && is_numeric($request->input('contract_year'))) {
            $filterParts[] = 'السنة: '.(int) $request->input('contract_year');
        }

        if ($request->filled('contract_status') && $request->input('contract_status') !== 'all') {
            $filterParts[] = 'حالة العقد: '.match ((string) $request->input('contract_status')) {
                'active' => 'نشط',
                'expired' => 'منتهٍ',
                'upcoming' => 'قادم',
                'expiring_soon' => 'ينتهي قريباً',
                default => (string) $request->input('contract_status'),
            };
        }

        if ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all') {
            $facName = OrganizationalUnit::where('organizational_unit_id', $request->input('faculty_id'))->value('unit_name_ar');
            if ($facName) {
                $filterParts[] = 'الجهة: '.$facName;
            }
        }

        if (! $isContractors && $request->filled('department_id')) {
            $deptName = OrganizationalUnit::where('organizational_unit_id', $request->input('department_id'))->value('unit_name_ar');
            if ($deptName) {
                $filterParts[] = 'القسم: '.$deptName;
            }
        }

        if (! $isContractors && $request->filled('rank_id')) {
            $rankName = ReferenceCacheService::academicRanks()->firstWhere('academic_rank_id', $request->input('rank_id'))?->rank_name_ar;
            if ($rankName) {
                $filterParts[] = 'الدرجة الحالية: '.$rankName;
            }
        }

        if (! $isContractors && $request->filled('status_id')) {
            $statusName = ReferenceCacheService::employmentStatuses()->firstWhere('employment_status_id', $request->input('status_id'))?->status_name_ar;
            if ($statusName) {
                $filterParts[] = 'الوضع الحالي: '.$statusName;
            }
        }

        if (! $isContractors && $request->filled('appointment_basis')) {
            $filterParts[] = 'الموقف الوظيفي: '.trim((string) $request->input('appointment_basis'));
        }

        if (! $isContractors && $request->filled('gender')) {
            $filterParts[] = 'الجنس: '.StaffConstants::genderLabel($request->input('gender'));
        }

        if ($request->filled('search')) {
            $filterParts[] = 'بحث: '.trim((string) $request->input('search'));
        }

        $metaParts = [
            'تاريخ التصدير: '.now()->format('Y-m-d H:i'),
            'إجمالي السجلات: '.number_format($recordCount),
        ];
        if ($columnCount !== null) {
            $metaParts[] = 'عدد الأعمدة: '.number_format($columnCount);
        }
        $metaParts[] = ! empty($filterParts)
            ? implode(' | ', $filterParts)
            : 'التصفية: جميع السجلات المتاحة';

        return implode(' — ', $metaParts);
    }

    /**
     * الأعمدة الـ 18 المعتمدة في كشف الكادر المطابقة للعرض في الواجهة.
     *
     * @return array<string, string>
     */
    private function rosterExportColumns(): array
    {
        return [
            'serial' => 'م',
            'full_name_ar' => 'الاسم الرباعي',
            'gender' => 'الجنس',
            'birth_year' => 'تاريخ الميلاد',
            'appointment_basis' => 'الموقف الوظيفي',
            'national_id' => 'الرقم الوطني',
            'employee_number' => 'الرقم الوظيفي',
            'job_title' => 'المسمى الوظيفي',
            'job_grade' => 'الدرجة الوظيفية',
            'first_appointment_date' => 'تعيين أول مرة',
            'appointing_authority' => 'الجهة المعين بها',
            'academic_appointment_date' => 'تعيين أكاديمي',
            'qualification_at_appointment' => 'المؤهل عند التعيين',
            'initial_rank' => 'الدرجة المعين فيها',
            'faculty' => 'الجهة (الكلية)',
            'dept' => 'الإدارة / القسم',
            'academic_rank' => 'الدرجة الحالية',
            'academic_status' => 'الوضع الحالي',
        ];
    }

    /**
     * صفوف الترويسة المجمّعة العلوية لملف Excel الخاص بكشف الكادر.
     *
     * @return list<array<int, array{label: string, start: int, end: int, style?: int}>>
     */
    private function rosterExportGroupRows(Request $request, int $recordCount): array
    {
        return [
            [
                ['label' => 'الجمهورية اليمنية — جامعة إب | كشف بيانات الكادر في الجامعة', 'start' => 0, 'end' => 17, 'style' => 4],
            ],
            [
                ['label' => $this->buildExportMetaLine($request, $recordCount), 'start' => 0, 'end' => 17, 'style' => 5],
            ],
            [
                ['label' => 'البيانات الأساسية والشخصية', 'start' => 0, 'end' => 6, 'style' => 4],
                ['label' => 'بيانات الوظيفة والتعيين', 'start' => 7, 'end' => 13, 'style' => 4],
                ['label' => 'الوضع التنظيمي والحالي', 'start' => 14, 'end' => 17, 'style' => 4],
            ],
        ];
    }

    /**
     * تنسيق صف واحد لتصدير كشف الكادر المطابق تماماً لأعمدة الشاشة الـ 18.
     *
     * @return array<string, mixed>
     */
    private function formatRosterExportRow(int $idx, Employee $emp, ?AppUser $user = null): array
    {
        $empRec = $emp->active_employment;
        $ou = $emp->current_unit;
        $faculty = $ou?->rootBranchUnit() ?? $ou;
        $dept = $ou?->subUnitOrDepartment();
        $earliestRankHistory = $emp->academicStaff?->rankHistories->sortBy('start_date')->first();
        $firstAppDate = $emp->first_appointment_date
            ?? $emp->academicStaff?->academic_appointment_date
            ?? $emp->administrativeStaff?->admin_appointment_date
            ?? $empRec?->start_date;
        $canViewSensitivePii = $user && $user->hasPermission('employees.view');

        return [
            'serial' => $idx + 1,
            'full_name_ar' => $emp->full_name_ar,
            'gender' => StaffConstants::genderLabel($emp->gender),
            'birth_year' => $emp->date_of_birth ? $emp->date_of_birth->format('Y') : '—',
            'appointment_basis' => $empRec?->jobPosition?->position_name_ar ?? 'غير محدد',
            'national_id' => $canViewSensitivePii
                ? ($emp->national_id ?? '—')
                : (EncryptionAtRestService::maskIdentifier($emp->national_id) ?? '—'),
            'employee_number' => $emp->employee_number ?? '—',
            'job_title' => $empRec?->jobTitle?->title_name_ar ?? 'غير محدد',
            'job_grade' => $emp->current_job_grade?->grade_name_ar ?? 'غير محدد',
            'first_appointment_date' => $firstAppDate ? $firstAppDate->format('Y-m-d') : '—',
            'appointing_authority' => $emp->appointingAuthority?->name_ar ?? ($faculty?->unit_name_ar ?? '—'),
            'academic_appointment_date' => $emp->academicStaff?->academic_appointment_date
                ? $emp->academicStaff->academic_appointment_date->format('Y-m-d')
                : '—',
            'qualification_at_appointment' => $emp->appointmentQualLevel?->level_name_ar ?? 'غير محدد',
            'initial_rank' => $earliestRankHistory?->academicRank?->rank_name_ar ?? '—',
            'faculty' => $faculty?->unit_name_ar ?? 'غير محدد',
            'dept' => $dept?->unit_name_ar ?? '—',
            'academic_rank' => $emp->current_academic_rank?->rank_name_ar ?? ($empRec?->jobTitle?->title_name_ar ?? '—'),
            'academic_status' => $empRec?->employmentStatus?->status_name_ar ?? 'غير محدد',
        ];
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
                    ->whereIn('organizational_unit_id', $facultyIds)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('employee_organizational_units', 'employee_organizational_units.employee_id'));
            });
        }

        if ($request->filled('department_id')) {
            $deptId = $request->input('department_id');
            $query->whereHas('unitAssignments', function (Builder $u) use ($deptId) {
                $u->where('is_primary_unit', true)
                    ->where('organizational_unit_id', $deptId)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('employee_organizational_units', 'employee_organizational_units.employee_id'));
            });
        }

        if ($request->filled('rank_id')) {
            $rankId = $request->input('rank_id');
            $query->whereHas('academicStaff.rankHistories', function (Builder $r) use ($rankId) {
                $r->where('academic_rank_id', $rankId)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_o WHERE arh_o.employee_id = academic_rank_histories.employee_id AND arh_o.start_date > academic_rank_histories.start_date)');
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
            'academicStaff.rankHistories.decision',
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
            'exactSpecialization',
            'appointmentQualLevel',
            'appointingAuthority',
            'birthGovernorate',
            'qualifications.level',
            'qualifications.specialization',
            'qualifications.university.country',
            'qualifications.grade',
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
            $lvlName = (string) ($q->level?->level_name_ar ?? '');

            if (str_contains($lvlName, 'دكتوراه') || str_contains($lvlName, 'دكتوراة')) {
                $phd = $q;
            } elseif (str_contains($lvlName, 'ماجستير')) {
                $master = $q;
            } elseif (str_contains($lvlName, 'بكالوريوس') || str_contains($lvlName, 'ليسانس')) {
                $bachelor = $q;
            }
        }

        return [
            'bachelor' => $bachelor,
            'master' => $master,
            'phd' => $phd,
        ];
    }

    /**
     * تجهيز بيانات البطاقة الوظيفية الرسمية لجامعة إب (وجه + ظهر مع باركود Code 128 وشعار الجمهورية اليمنية).
     *
     * @return array<string, mixed>
     */
    public static function buildIdCardData(Employee $emp): array
    {
        $primaryRec = $emp->active_employment;
        $ou = $emp->current_unit;
        $faculty = $ou?->rootBranchUnit() ?? $ou;
        $dept = $ou?->subUnitOrDepartment();

        $category = $emp->primaryCategory();
        $isAcademic = $category === 'academic';

        $workplace = collect([$faculty?->unit_name_ar, $dept?->unit_name_ar])
            ->filter()
            ->unique()
            ->implode(' - ');
        if ($workplace === '') {
            $workplace = 'رئاسة الجامعة';
        }

        $jobTitle = $primaryRec?->jobTitle?->title_name_ar;
        $rankName = $emp->current_academic_rank?->rank_name_ar;
        $gradeName = $emp->current_job_grade?->grade_name_ar;
        $positionText = $isAcademic
            ? ($jobTitle ?: ($rankName ?: ($emp->hourlyContractor?->classification_label ?: 'عضو هيئة تدريس')))
            : ($jobTitle ?: ($gradeName ?: ($emp->hourlyContractor?->classification_label ?: 'موظف إداري')));

        $rawCode = trim((string) ($emp->employee_number ?: ''));
        $barcodeValue = Code128Svg::sanitize(
            $rawCode !== '' ? $rawCode : ('IBB-'.strtoupper(substr(str_replace('-', '', (string) $emp->employee_id), 0, 10)))
        );

        $qrPayload = implode("\n", array_filter([
            'جامعة إب',
            'الاسم: '.$emp->full_name_ar,
            'الرقم الوظيفي: '.$barcodeValue,
            'الوظيفة: '.$positionText,
            'جهة العمل: '.$workplace,
        ]));
        $qrSvg = QrCodeSvg::renderSvg($qrPayload, 'M');

        $basePath = rtrim((string) request()->getBasePath(), '/');
        $hasYemenEmblem = file_exists(public_path('images/yemen-emblem.png'));
        $hasUnivLogo = file_exists(public_path('images/logo.png'));
        $hasUnivWordmark = file_exists(public_path('images/ibb-wordmark.png'));

        $photoUrl = $emp->photoDocument?->currentVersion
            ? route('archive.preview', $emp->photoDocument->currentVersion->document_version_id)
            : null;

        return [
            'full_name_ar' => $emp->full_name_ar,
            'workplace' => $workplace,
            'position_text' => $positionText,
            'employee_number' => $emp->employee_number ?: null,
            'national_id' => $emp->national_id ?: null,
            'gender' => StaffConstants::normalizeGender($emp->gender),
            'is_female' => StaffConstants::isFemale($emp->gender),
            'is_academic' => $isAcademic,
            'right_sign_title' => 'أمين عام الجامعة',
            'left_sign_title' => 'رئيس الجامعة',
            'return_department' => $isAcademic ? 'الإدارة العامة للشؤون الأكاديمية' : 'الإدارة العامة للموارد البشرية',
            'barcode_value' => $barcodeValue,
            'qr_svg' => $qrSvg,
            'has_yemen_emblem' => $hasYemenEmblem,
            'yemen_emblem_url' => $hasYemenEmblem ? ($basePath.'/images/yemen-emblem.png') : null,
            'has_univ_logo' => $hasUnivLogo,
            'univ_logo_url' => $hasUnivLogo ? ($basePath.'/images/logo.png?v='.((int) @filemtime(public_path('images/logo.png')))) : null,
            'has_univ_wordmark' => $hasUnivWordmark,
            'univ_wordmark_url' => $hasUnivWordmark ? ($basePath.'/images/ibb-wordmark.png?v='.((int) @filemtime(public_path('images/ibb-wordmark.png')))) : null,
            'photo_url' => $photoUrl,
        ];
    }

    /**
     * تجهيز بيانات نموذج بيان الحالة الوظيفية والأكاديمية (صفحتان وفق النموذج المعتمد).
     *
     * @param  array{bachelor: ?EmployeeQualification, master: ?EmployeeQualification, phd: ?EmployeeQualification}  $qualificationsByLevel
     * @return array<string, mixed>
     */
    private function buildAcademicStatementData(Employee $emp, array $qualificationsByLevel): array
    {
        $primaryRec = $emp->active_employment;
        $ou = $emp->current_unit;
        $faculty = $ou?->rootBranchUnit() ?? $ou;
        $dept = $ou?->subUnitOrDepartment();

        $bachelor = $qualificationsByLevel['bachelor'];
        $master = $qualificationsByLevel['master'];
        $phd = $qualificationsByLevel['phd'];
        $docs = $emp->documents;
        $decisions = $emp->decisions;

        $matchDocs = static function (callable $predicate) use ($docs) {
            return $docs->filter($predicate)->values();
        };

        $personalDocMatches = $matchDocs(function ($doc): bool {
            $type = (string) ($doc->documentType?->type_name_ar ?? '');
            $title = (string) ($doc->document_title ?? '');
            $haystack = $type.' '.$title;

            return str_contains($haystack, 'بطاقة')
                || str_contains($haystack, 'هوية')
                || str_contains($haystack, 'جواز');
        });
        $personalDoc = $personalDocMatches->sortByDesc('document_date')->first();

        $genderNorm = StaffConstants::normalizeGender($emp->gender);

        $generalSpec = $emp->qualifications
            ->first(fn ($q) => $q->specialization?->specialization_type === 'general')
            ?->specialization?->specialization_name_ar
            ?? $bachelor?->specialization?->specialization_name_ar;

        $exactSpec = $emp->exactSpecialization?->specialization_name_ar
            ?? $phd?->specialization?->specialization_name_ar
            ?? $master?->specialization?->specialization_name_ar
            ?? $bachelor?->specialization?->specialization_name_ar;

        $appointmentDecision = $decisions
            ->filter(function ($dec): bool {
                $typeName = (string) ($dec->type?->type_name_ar ?? '');

                return str_contains($typeName, 'تعيين') || str_contains($typeName, 'تثبيت');
            })
            ->sortBy(fn ($dec) => $dec->issue_date?->timestamp ?? PHP_INT_MAX)
            ->first();

        $rawStatus = trim((string) ($primaryRec?->employmentStatus?->status_name_ar ?? ''));
        $statusKey = null;
        $statusNote = null;
        if ($rawStatus === '' && $emp->isHourly()) {
            $latestContract = $emp->hourlyContractor?->latestContract;
            if ($latestContract && $latestContract->contract_status === 'active') {
                $statusKey = 'active';
            } elseif ($latestContract) {
                $statusKey = 'other';
                $statusNote = $latestContract->contract_status_label;
            }
        } elseif ($rawStatus !== '') {
            if (in_array($rawStatus, ['موجود', 'على رأس العمل'], true)) {
                $statusKey = 'active';
            } elseif (str_contains($rawStatus, 'منتدب') || str_contains($rawStatus, 'ندب')) {
                $statusKey = 'seconded';
            } elseif (str_contains($rawStatus, 'معار') || str_contains($rawStatus, 'إعارة') || str_contains($rawStatus, 'اعارة')) {
                $statusKey = 'loaned';
            } elseif (str_contains($rawStatus, 'إجازة') || str_contains($rawStatus, 'اجازة') || str_contains($rawStatus, 'تفرغ') || str_contains($rawStatus, 'مفرغ')) {
                $statusKey = 'leave';
            } elseif (str_contains($rawStatus, 'موفد') || str_contains($rawStatus, 'مبتعث') || str_contains($rawStatus, 'بعثة')) {
                $statusKey = 'dispatched';
            } else {
                $statusKey = 'other';
                $statusNote = $rawStatus;
            }
        }

        $firstAppointDate = $emp->first_appointment_date
            ?? $emp->academicStaff?->academic_appointment_date
            ?? $primaryRec?->start_date;
        $commencementDate = $emp->academicStaff?->academic_appointment_date
            ?? $primaryRec?->start_date;

        $findEquivalency = static function ($qual) use ($docs): ?string {
            if (! $qual) {
                return null;
            }
            $eqDoc = $docs
                ->where('qualification_id', $qual->qualification_id)
                ->first(function ($doc): bool {
                    $text = (string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? '');

                    return str_contains($text, 'معادلة') || str_contains($text, 'اعتراف');
                });

            return $eqDoc?->document_title;
        };

        $standardIds = array_filter([
            $bachelor?->qualification_id,
            $master?->qualification_id,
            $phd?->qualification_id,
        ]);
        $otherQuals = $emp->qualifications
            ->reject(fn ($q) => in_array($q->qualification_id, $standardIds, true))
            ->values();

        $qualificationRows = [
            ['label' => 'بكالوريوس', 'qual' => $bachelor, 'equivalency' => $findEquivalency($bachelor)],
            ['label' => 'ماجستير', 'qual' => $master, 'equivalency' => $findEquivalency($master)],
            ['label' => 'دكتوراه', 'qual' => $phd, 'equivalency' => $findEquivalency($phd)],
        ];

        if ($otherQuals->isEmpty()) {
            $qualificationRows[] = ['label' => 'مؤهل آخر', 'qual' => null, 'equivalency' => null];
        } else {
            foreach ($otherQuals as $otherQual) {
                $qualificationRows[] = [
                    'label' => $otherQual->level?->level_name_ar ?: 'مؤهل آخر',
                    'qual' => $otherQual,
                    'equivalency' => $findEquivalency($otherQual),
                ];
            }
        }

        $rankHistories = ($emp->academicStaff?->rankHistories ?? collect())
            ->sortBy(fn ($rh) => $rh->start_date?->timestamp ?? 0)
            ->values()
            ->map(fn ($rh): array => [
                'rank_name' => $rh->academicRank?->rank_name_ar,
                'decision_number' => $rh->decision?->decision_number,
                'decision_date' => $rh->decision?->issue_date?->format('Y/m/d'),
                'entitlement_date' => $rh->start_date?->format('Y/m/d'),
                'notes' => $rh->decision?->statement ? Str::limit(trim((string) $rh->decision->statement), 60) : null,
            ])
            ->all();

        $movementDecisions = $decisions
            ->filter(function ($dec): bool {
                $typeName = (string) ($dec->type?->type_name_ar ?? '');

                return str_contains($typeName, 'إيفاد')
                    || str_contains($typeName, 'ايفاد')
                    || str_contains($typeName, 'تفرغ')
                    || str_contains($typeName, 'إجازة')
                    || str_contains($typeName, 'اجازة')
                    || str_contains($typeName, 'ندب')
                    || str_contains($typeName, 'انتداب')
                    || str_contains($typeName, 'إعارة')
                    || str_contains($typeName, 'اعارة');
            })
            ->sortByDesc(fn ($dec) => $dec->issue_date?->timestamp ?? $dec->effective_start_date?->timestamp ?? 0)
            ->values()
            ->map(function ($dec): array {
                $decisionInfo = collect([
                    $dec->decision_number,
                    $dec->issue_date?->format('Y/m/d'),
                ])->filter()->implode(' - ');

                $period = null;
                if ($dec->effective_start_date || $dec->effective_end_date) {
                    $period = ($dec->effective_start_date?->format('Y/m/d') ?? '—')
                        .' – '
                        .($dec->effective_end_date?->format('Y/m/d') ?? 'مفتوح');
                }

                $statusNotes = collect([
                    $dec->effective_status_label,
                    $dec->statement ? Str::limit(trim((string) $dec->statement), 38) : null,
                ])->filter()->implode(' / ');

                return [
                    'action_type' => $dec->type?->type_name_ar,
                    'country_entity' => null,
                    'decision_info' => $decisionInfo !== '' ? $decisionInfo : null,
                    'period' => $period,
                    'status_notes' => $statusNotes !== '' ? $statusNotes : null,
                ];
            })
            ->all();

        $committeeDecisions = $decisions
            ->filter(fn ($dec): bool => str_contains((string) ($dec->type?->type_name_ar ?? ''), 'لجان')
                || str_contains((string) ($dec->type?->type_name_ar ?? ''), 'لجنة'));
        $committeesText = $committeeDecisions->isNotEmpty()
            ? $committeeDecisions->map(fn ($dec) => $dec->decision_number ? ('لجنة بقرار '.$dec->decision_number) : 'عضوية لجنة')->implode('، ')
            : null;

        $jobTitleName = (string) ($primaryRec?->jobTitle?->title_name_ar ?? '');
        $adminPosition = null;
        if ($jobTitleName !== '' && (
            str_contains($jobTitleName, 'عميد')
            || str_contains($jobTitleName, 'نائب')
            || str_contains($jobTitleName, 'رئيس')
            || str_contains($jobTitleName, 'مدير')
            || str_contains($jobTitleName, 'أمين')
            || str_contains($jobTitleName, 'مشرف')
        )) {
            $adminPosition = $jobTitleName;
        }

        $docChecklistDefinitions = [
            [
                'label' => 'صورة البطاقة الشخصية',
                'present_label' => 'موجودة',
                'absent_label' => 'غير موجودة',
                'matcher' => fn ($doc): bool => str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'بطاقة')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'هوية')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'جواز'),
            ],
            [
                'label' => 'المؤهلات العلمية وشهادات التخرج',
                'present_label' => 'موجودة',
                'absent_label' => 'غير موجودة',
                'matcher' => fn ($doc): bool => ! empty($doc->qualification_id)
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? ''), 'شهادة')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? ''), 'مؤهل')
                    || str_contains((string) ($doc->document_title ?? ''), 'بكالوريوس')
                    || str_contains((string) ($doc->document_title ?? ''), 'ماجستير')
                    || str_contains((string) ($doc->document_title ?? ''), 'دكتوراه'),
            ],
            [
                'label' => 'شهادات المعادلة / الاعتراف',
                'present_label' => 'موجودة',
                'absent_label' => 'غير موجودة',
                'matcher' => fn ($doc): bool => str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'معادلة')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'اعتراف'),
            ],
            [
                'label' => 'قرار التعيين والمباشرة',
                'present_label' => 'موجود',
                'absent_label' => 'غير موجود',
                'matcher' => fn ($doc): bool => str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'تعيين')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'مباشرة'),
            ],
            [
                'label' => 'قرارات الترقيات الأكاديمية',
                'present_label' => 'موجودة',
                'absent_label' => 'غير موجودة',
                'matcher' => fn ($doc): bool => str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'ترقية')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'ترقيات'),
            ],
            [
                'label' => 'قرارات الايفاد والتمديد وانهاء الايفاد',
                'present_label' => 'موجودة',
                'absent_label' => 'غير موجودة',
                'matcher' => fn ($doc): bool => str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'إيفاد')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'ايفاد')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'تفرغ')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'تمديد'),
            ],
            [
                'label' => 'قرارات الاجازات والانتداب والاعارة',
                'present_label' => 'موجودة',
                'absent_label' => 'غير موجودة',
                'matcher' => fn ($doc): bool => str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'إجازة')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'اجازة')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'انتداب')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'ندب')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'إعارة')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'اعارة')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'تكليف'),
            ],
            [
                'label' => 'السيرة الذاتية المحدثة',
                'present_label' => 'موجودة',
                'absent_label' => 'غير موجودة',
                'matcher' => fn ($doc): bool => str_contains(mb_strtolower((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? '')), 'سيرة')
                    || str_contains(mb_strtolower((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? '')), 'c.v')
                    || str_contains(mb_strtolower((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? '')), 'cv'),
            ],
            [
                'label' => 'الانتاج العلمي / قائمة الأبحاث',
                'present_label' => 'موجود',
                'absent_label' => 'غير موجود',
                'matcher' => fn ($doc): bool => str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'إنتاج')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'انتاج')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'أبحاث')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'ابحاث')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'بحث')
                    || str_contains((string) ($doc->documentType?->type_name_ar ?? '').' '.(string) ($doc->document_title ?? ''), 'منشور'),
            ],
        ];

        $checklist = [];
        $presentCount = 0;
        $missingNumbers = [];
        foreach ($docChecklistDefinitions as $idx => $def) {
            $matched = $matchDocs($def['matcher']);
            $hasScan = $matched->contains(fn ($doc) => $doc->versions->isNotEmpty());
            $isPresent = $matched->isNotEmpty();
            $latestVersion = null;
            if ($isPresent) {
                $presentCount++;
                $latestVersion = $matched
                    ->flatMap(fn ($doc) => $doc->versions)
                    ->sortByDesc('version_number')
                    ->first();
            } else {
                $missingNumbers[] = $idx + 1;
            }

            $note = null;
            if ($isPresent) {
                $note = $hasScan
                    ? ('مؤرشف إلكترونياً ('.$matched->count().')')
                    : ('مسجل ورقياً ('.$matched->count().')');
            }

            $checklist[] = [
                'index' => $idx + 1,
                'label' => $def['label'],
                'present_label' => $def['present_label'],
                'absent_label' => $def['absent_label'],
                'is_present' => $isPresent,
                'has_scan' => $hasScan,
                'note' => $note,
                'preview_url' => $latestVersion ? route('archive.preview', $latestVersion->document_version_id) : null,
            ];
        }

        $totalChecklist = count($checklist);
        $missingCount = $totalChecklist - $presentCount;
        $fileStatus = match (true) {
            $presentCount === $totalChecklist => 'complete',
            $presentCount === 0 => 'incomplete',
            default => 'in_progress',
        };

        $birthPlace = collect([$emp->birthGovernorate?->name_ar, $emp->place_of_birth])->filter()->implode(' - ');
        $workplace = collect([$faculty?->unit_name_ar, $dept?->unit_name_ar])->filter()->unique()->implode(' - ');

        return [
            'statement_number' => $emp->employee_number ?: null,
            'prepared_date' => now()->format('Y / m / d'),
            'has_yemen_emblem' => file_exists(public_path('images/yemen-emblem.png')),
            'yemen_emblem_url' => file_exists(public_path('images/yemen-emblem.png'))
                ? (rtrim((string) request()->getBasePath(), '/').'/images/yemen-emblem.png')
                : null,
            'personal' => [
                'full_name_ar' => $emp->full_name_ar,
                'employee_number' => $emp->employee_number,
                'national_id' => $emp->national_id,
                'date_of_birth' => $emp->date_of_birth?->format('Y/m/d'),
                'gender' => $genderNorm,
                'phone_number' => $emp->phone_number,
                'email' => $emp->email,
                'birth_place' => $birthPlace !== '' ? $birthPlace : null,
                'address' => $emp->address,
                'personal_doc_type' => $personalDoc?->documentType?->type_name_ar,
                'personal_doc_date' => $personalDoc?->document_date?->format('Y/m/d'),
            ],
            'employment' => [
                'faculty' => $faculty?->unit_name_ar,
                'department' => $dept?->unit_name_ar,
                'general_specialization' => $generalSpec,
                'exact_specialization' => $exactSpec,
                'job_title' => $primaryRec?->jobTitle?->title_name_ar ?? ($emp->isHourly() ? $emp->hourlyContractor?->classification_label : null),
                'job_grade' => $emp->current_job_grade?->grade_name_ar,
                'academic_rank' => $emp->current_academic_rank?->rank_name_ar,
                'appointment_date' => $firstAppointDate?->format('Y/m/d'),
                'appointment_decision_number' => $appointmentDecision?->decision_number,
                'appointment_decision_date' => $appointmentDecision?->issue_date?->format('Y/m/d'),
                'appointing_authority' => $emp->appointingAuthority?->name_ar,
                'commencement_date' => $commencementDate?->format('Y/m/d'),
                'status_key' => $statusKey,
                'status_note' => $statusNote,
                'actual_workplace' => $workplace !== '' ? $workplace : null,
                'retirement_date' => $emp->retirement_date?->format('Y/m/d'),
                'service_years' => $emp->service_years !== null ? ($emp->service_years.' سنة') : null,
            ],
            'qualifications' => $qualificationRows,
            'rank_histories' => $rankHistories,
            'movements' => $movementDecisions,
            'activity' => [
                'committees' => $committeesText,
                'admin_positions' => $adminPosition,
            ],
            'checklist' => $checklist,
            'review' => [
                'file_status' => $fileStatus,
                'missing_items' => $missingCount === 0 ? 'لا توجد' : ('البنود رقم: '.implode('، ', $missingNumbers)),
                'missing_count' => $missingCount,
                'specialist_notes' => $emp->notes ?: ($emp->isHourly() && $emp->hourlyContractor?->latestContract
                    ? ('متعاقد أكاديمي - عقد رقم '.($emp->hourlyContractor->latestContract->contract_number ?: '—'))
                    : null),
                'archive_number' => $emp->employee_number,
            ],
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
            'birth_governorate' => 'محافظة الميلاد',
            'place_of_birth' => 'مكان الميلاد (تفصيل)',
            'phone_number' => 'رقم الجوال',
            'appointment_basis' => 'الموقف الوظيفي',
            'first_appointment_date' => 'تاريخ التعيين أول مرة',
            'appointing_authority' => 'الجهة المعين بها',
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
            'weekly_hours' => 'ساعات التعاقد/أسبوع',
            'contract_start_date' => 'بداية العقد',
            'contract_end_date' => 'نهاية العقد',
            'contract_status' => 'حالة العقد',
            'dual_role_conflict' => 'تعارض الأدوار',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function defaultCustomColumns(): array
    {
        return [
            'serial',
            'employee_number',
            'full_name_ar',
            'gender',
            'appointment_basis',
            'faculty',
            'dept',
            'academic_rank',
            'academic_status',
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

        return $this->defaultCustomColumns();
    }

    /**
     * @param  array<int, string>  $selectedColumns
     * @return array<int, string>
     */
    private function resolveMaskedColumns(Request $request, array $selectedColumns): array
    {
        $raw = $request->input('masked');
        if (is_array($raw)) {
            $requested = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $requested = explode(',', $raw);
        } else {
            return [];
        }

        $cleaned = array_values(array_unique(array_filter(array_map(
            static fn ($key): string => trim((string) $key),
            $requested
        ))));

        $allowedSet = array_flip($selectedColumns);

        return array_values(array_filter(
            $cleaned,
            static fn (string $key): bool => isset($allowedSet[$key])
        ));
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
            'birth_governorate' => $emp->birthGovernorate?->name_ar ?? '—',
            'place_of_birth' => $emp->place_of_birth ?? '—',
            'phone_number' => $canViewSensitivePii
                ? ($emp->phone_number ?? '—')
                : (EncryptionAtRestService::maskIdentifier($emp->phone_number) ?? '—'),
            'appointment_basis' => $empRec?->jobPosition?->position_name_ar ?? 'غير محدد',
            'first_appointment_date' => $emp->first_appointment_date
                ? $emp->first_appointment_date->format('Y-m-d')
                : ($empRec?->start_date ? $empRec->start_date->format('Y-m-d') : '—'),
            'appointing_authority' => $emp->appointingAuthority?->name_ar ?? ($faculty?->unit_name_ar ?? '—'),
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
            'decision_status' => $lastDecision ? $lastDecision->effective_status_label : '—',
            'doc_name' => $firstDoc?->document_title ?? '',
            'doc_link' => $firstDoc?->document_title ?? '—',
            'staff_type' => $emp->staff_type_label,
            'contractor_classification' => $hourly ? $hourly->classification_label : '—',
            'first_contract_date' => $hourly?->first_contract_date?->format('Y-m-d') ?? '—',
            'contract_number' => $latestContract?->contract_number ?? '—',
            'weekly_hours' => $latestContract?->weekly_hours ?? '—',
            'contract_start_date' => $latestContract?->contract_start_date?->format('Y-m-d') ?? '—',
            'contract_end_date' => $latestContract?->contract_end_date?->format('Y-m-d') ?? '—',
            'contract_status' => $latestContract?->contract_status_label ?? '—',
            'dual_role_conflict' => $emp->hasDualRoleConflict() ? 'نعم — تعارض أدوار' : 'لا',
        ];
    }
}
