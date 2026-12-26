<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\EmployeeUnitAssignment;
use App\Models\JobGrade;
use App\Models\QualificationLevel;
use App\Services\Concerns\BuildsScopedEmployeeQueries;
use App\Support\DashboardContext;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * منسّق إحصائيات لوحة التحكم الديناميكية القابل للتركيب حسب صلاحيات الشاشات والنطاق والفئة.
 */
class DashboardStatisticsService
{
    use BuildsScopedEmployeeQueries;

    public function __construct(
        protected ReportMatrixService $matrixService,
    ) {}

    /**
     * بناء كامل حمولة لوحة التحكم الإدارية انطلاقاً من سياق الأمان الموحد.
     *
     * @return array{
     *     topCards: list<array<string, mixed>>,
     *     modulePanels: list<array<string, mixed>>,
     *     staffCounts: array<string, int>,
     *     matrixData: array<string, mixed>,
     *     star1Variant: string,
     *     densityMode: string,
     *     hasStatsModules: bool
     * }
     */
    public function buildAdminDashboardPayload(DashboardContext $context): array
    {
        $modules = [];
        foreach ($context->activeModules as $moduleKey) {
            $module = $this->resolveModule($moduleKey, $context);
            if ($module !== null) {
                $modules[] = $module;
            }
        }

        $topCards = $this->composeTopCards($modules);
        $moduleCount = count($modules);
        // توحيد هوية الرئيسية (executive) لجميع الأدوار وفصلها تماماً عن مصفوفة تقرير المؤشرات
        $densityMode = 'executive';

        $primaryModule = $modules[0] ?? null;
        $employeesModule = collect($modules)->firstWhere('key', 'employees');
        $staffCounts = $employeesModule['staffCounts'] ?? [
            'total' => 0,
            'academic' => 0,
            'admin' => 0,
            'contract' => 0,
            'inactive' => 0,
        ];

        $star1Variant = match ($primaryModule['key'] ?? null) {
            'decisions' => 'legal',
            'archive' => 'archive',
            'employees', 'reports' => 'standard',
            null => 'none',
            default => 'module',
        };

        return [
            'topCards' => $topCards,
            'modulePanels' => $modules,
            'staffCounts' => $staffCounts,
            'matrixData' => $primaryModule['matrixData'] ?? [],
            'star1Variant' => $star1Variant,
            'densityMode' => $densityMode,
            'hasStatsModules' => ! empty($modules),
        ];
    }

    /**
     * تركيب البطاقات العلوية ديناميكياً حسب عدد الواجهات المصرح بها للمستخدم:
     * - واجهة واحدة: توسعة تفصيلية لبطاقات تلك الواجهة.
     * - واجهتان: بطاقتان متوازنتان من كل واجهة (4 بطاقات إجمالاً).
     * - 3 واجهات فأكثر: بطاقة ملخصة رئيسية واحدة لكل واجهة مسموحة.
     *
     * @param  list<array<string, mixed>>  $modules
     * @return list<array<string, mixed>>
     */
    public function composeTopCards(array $modules): array
    {
        $count = count($modules);
        if ($count === 0) {
            return [];
        }

        if ($count === 1) {
            return $modules[0]['expandedCards'] ?? $modules[0]['summaryCards'] ?? [];
        }

        $cards = [];
        if ($count === 2) {
            foreach ($modules as $mod) {
                $pair = array_slice($mod['summaryCards'] ?? [], 0, 2);
                foreach ($pair as $card) {
                    $cards[] = $card;
                }
            }

            return $cards;
        }

        foreach ($modules as $mod) {
            $primary = $mod['summaryCards'][0] ?? null;
            if ($primary !== null) {
                $cards[] = $primary;
            }
        }

        return $cards;
    }

    protected function resolveModule(string $moduleKey, DashboardContext $context): ?array
    {
        return match ($moduleKey) {
            'employees' => $this->buildEmployeesModule($context),
            'reports' => $this->buildReportsModule($context),
            'archive' => $this->buildArchiveModule($context),
            'decisions' => $this->buildDecisionsModule($context),
            'change_requests' => $this->buildChangeRequestsModule($context),
            'users_roles' => $this->buildUsersRolesModule($context),
            'master_data' => $this->buildMasterDataModule($context),
            'audit_logs' => $this->buildAuditLogsModule($context),
            default => null,
        };
    }

    protected function buildEmployeesModule(DashboardContext $context): array
    {
        $counts = $this->getDashboardStaffCounts(
            $context->effectiveUnitIds,
            $context->allowedStaffTypes,
            $context->dataDomain,
            null,
            $context->selfEmployeeId
        );
        $matrixData = $this->matrixService->getSummaryStar1(
            $context->collegeId,
            $context->scopeUnitIds,
            $context->allowedStaffTypes,
            $context->dataDomain,
            $context->selfEmployeeId
        );

        $types = $context->normalizedStaffTypes;
        $allTypes = in_array('all', $types, true);
        $canAcademic = $allTypes || in_array('academic', $types, true);
        $canAdmin = $allTypes || in_array('administrative', $types, true);
        $canHourly = $allTypes
            || in_array($context->dataDomain, ['contractor', 'academic_and_contractor'], true)
            || (int) ($counts['contract'] ?? 0) > 0;

        $href = route('employees.index');
        $expanded = [
            $this->makeCard(
                label: 'الكادر فقط',
                value: (int) ($counts['total'] ?? 0),
                secondaryLabel: 'غير نشط / متقاعد',
                secondaryValue: (int) ($counts['inactive'] ?? 0),
                icon: 'fa-solid fa-users',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'employees',
            ),
        ];

        if ($canAcademic) {
            $expanded[] = $this->makeCard(
                label: 'اكاديمي',
                value: (int) ($counts['academic'] ?? 0),
                secondaryLabel: 'غير نشط / متقاعد',
                secondaryValue: (int) ($counts['academic_inactive'] ?? 0),
                icon: 'fa-solid fa-graduation-cap',
                iconBg: 'bg-sky-500/10 text-sky-700',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'employees',
            );
        }

        if ($canAdmin) {
            $expanded[] = $this->makeCard(
                label: 'اداري',
                value: (int) ($counts['admin'] ?? 0),
                secondaryLabel: 'غير نشط / متقاعد',
                secondaryValue: (int) ($counts['admin_inactive'] ?? 0),
                icon: 'fa-solid fa-briefcase',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'employees',
            );
        }

        if ($canHourly) {
            $contractLabel = match (true) {
                $canAcademic && ! $canAdmin => 'متعاقد أكاديمي',
                $canAdmin && ! $canAcademic => 'متعاقد إداري',
                default => 'متعاقد',
            };
            $expanded[] = $this->makeCard(
                label: $contractLabel,
                value: (int) ($counts['contract'] ?? 0),
                secondaryLabel: 'غير نشط / متقاعد',
                secondaryValue: (int) ($counts['contract_inactive'] ?? 0),
                icon: 'fa-solid fa-clock',
                iconBg: 'bg-gold/15 text-amber-700',
                valueClass: 'text-amber-700',
                href: $href,
                moduleKey: 'employees',
            );
        }

        $activeCount = max(0, (int) ($counts['total'] ?? 0) - (int) ($counts['inactive'] ?? 0));
        $summary = [
            $expanded[0],
            $this->makeCard(
                label: 'الكادر النشط بالخدمة',
                value: $activeCount,
                subtitle: $context->categoryLabel,
                icon: 'fa-solid fa-user-check',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'employees',
            ),
        ];

        $blocks = $this->arrangeBlocksForMatrices($this->defaultEmployeeBlocks(), $matrixData['matrices'] ?? [], ! $allTypes && ! in_array('academic', $types, true) ? ['ranks'] : []);

        return [
            'key' => 'employees',
            'label' => 'شاشة الكادر',
            'icon' => 'fa-solid fa-users',
            'viewPartial' => 'reports.partials._star1_content',
            'staffCounts' => $counts,
            'matrixData' => $matrixData,
            'blocks' => $blocks,
            'summaryCards' => $summary,
            'expandedCards' => $expanded,
        ];
    }

    protected function buildReportsModule(DashboardContext $context): array
    {
        $matrixData = $this->matrixService->getSummaryStar1(
            $context->collegeId,
            $context->scopeUnitIds,
            $context->allowedStaffTypes,
            $context->dataDomain,
            $context->selfEmployeeId
        );
        $totalStaff = (int) ($matrixData['totalStaff'] ?? 0);
        $qualCount = (int) ($matrixData['matrices']['qualifications']['total'] ?? 0);
        $statusRows = collect($matrixData['matrices']['academicStatus']['rows'] ?? []);
        $topStatus = $statusRows->sortByDesc('count')->first();
        $href = route('reports.index');

        $summary = [
            $this->makeCard(
                label: 'مؤشرات التقارير',
                value: $totalStaff,
                subtitle: $context->spatialLabel,
                icon: 'fa-solid fa-chart-pie',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'reports',
            ),
            $this->makeCard(
                label: $topStatus['name'] ?? 'أعلى حالة وظيفية',
                value: (int) ($topStatus['count'] ?? 0),
                icon: 'fa-solid fa-chart-column',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'reports',
            ),
        ];

        $expanded = [
            $summary[0],
            $this->makeCard(
                label: 'المصفوفات الإحصائية',
                value: count($matrixData['matrices'] ?? []),
                subtitle: $context->categoryLabel,
                icon: 'fa-solid fa-table-cells',
                iconBg: 'bg-sky-500/10 text-sky-700',
                valueClass: 'text-sky-700',
                href: $href,
                moduleKey: 'reports',
            ),
            $this->makeCard(
                label: 'إجمالي المؤهلات المرصودة',
                value: $qualCount,
                icon: 'fa-solid fa-award',
                iconBg: 'bg-gold/15 text-amber-700',
                valueClass: 'text-amber-700',
                href: $href,
                moduleKey: 'reports',
            ),
            $summary[1],
        ];

        return [
            'key' => 'reports',
            'label' => 'شاشة التقارير',
            'icon' => 'fa-solid fa-chart-pie',
            'viewPartial' => 'reports.partials._star1_content',
            'matrixData' => $matrixData,
            'blocks' => $this->defaultEmployeeBlocks(),
            'summaryCards' => $summary,
            'expandedCards' => $expanded,
        ];
    }

    protected function buildArchiveModule(DashboardContext $context): array
    {
        $matrixData = $this->matrixService->getArchiveOfficerStar1(
            $context->collegeId,
            $context->scopeUnitIds,
            $context->allowedStaffTypes,
            $context->dataDomain,
            $context->canViewConfidentialDocuments,
            $context->user?->employee_id
        );

        $m = $matrixData['matrices'] ?? [];
        $linkRows = collect($m['gender']['rows'] ?? [])->keyBy('name');
        $fileRows = collect($m['position']['rows'] ?? [])->keyBy('name');
        $totalDocs = (int) ($matrixData['totalStaff'] ?? 0);
        $linkedDecision = (int) ($linkRows->get('مرتبطة بقرار')['count'] ?? 0);
        $personalDocs = (int) ($linkRows->get('وثيقة ملف شخصي')['count'] ?? 0);
        $withFiles = (int) ($fileRows->get('تحتوي ملفات')['count'] ?? 0);
        $withoutFiles = (int) ($fileRows->get('بدون ملف مرفق')['count'] ?? 0);
        $href = route('archive.index');

        $expanded = [
            $this->makeCard(
                label: 'إجمالي الوثائق',
                value: $totalDocs,
                secondaryLabel: 'بدون مرفق',
                secondaryValue: $withoutFiles,
                icon: 'fa-solid fa-folder-open',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'archive',
            ),
            $this->makeCard(
                label: 'مرتبطة بقرار',
                value: $linkedDecision,
                icon: 'fa-solid fa-file-signature',
                iconBg: 'bg-sky-500/10 text-sky-700',
                valueClass: 'text-sky-700',
                href: $href,
                moduleKey: 'archive',
            ),
            $this->makeCard(
                label: 'وثائق ملف شخصي',
                value: $personalDocs,
                icon: 'fa-solid fa-id-card',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'archive',
            ),
            $this->makeCard(
                label: 'تحتوي ملفات مرفقة',
                value: $withFiles,
                icon: 'fa-solid fa-file-circle-check',
                iconBg: 'bg-gold/15 text-amber-700',
                valueClass: 'text-amber-700',
                href: $href,
                moduleKey: 'archive',
            ),
        ];

        $summary = [
            $expanded[0],
            $expanded[1],
        ];

        return [
            'key' => 'archive',
            'label' => 'شاشة الأرشيف',
            'icon' => 'fa-solid fa-box-archive',
            'viewPartial' => 'dashboard.modules._archive',
            'matrixData' => $matrixData,
            'blocks' => $this->defaultEmployeeBlocks(),
            'chartSpecs' => [
                ['canvas' => 'chart-gender', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#0284c7', '#0d9488', '#94a3b8']],
                ['canvas' => 'chart-rank', 'key' => 'ranks', 'type' => 'bar', 'color' => ['#0284c7', '#0d9488', '#15803d', '#4f46e5', '#d97706', '#7c3aed', '#475569'], 'options' => ['indexAxis' => 'y']],
                ['canvas' => 'chart-payroll', 'key' => 'payroll', 'type' => 'line', 'color' => '#0284c7', 'options' => ['fill' => true, 'tension' => 0.35]],
                ['canvas' => 'chart-academic', 'key' => 'academicStatus', 'type' => 'doughnut', 'color' => ['#15803d', '#0284c7', '#0d9488', '#d97706', '#64748b']],
            ],
            'summaryCards' => $summary,
            'expandedCards' => $expanded,
        ];
    }

    protected function buildDecisionsModule(DashboardContext $context): array
    {
        $matrixData = $this->matrixService->getLegalAffairsStar1(
            $context->collegeId,
            $context->scopeUnitIds,
            $context->allowedStaffTypes,
            $context->dataDomain,
            $context->canViewConfidentialDocuments,
            $context->user?->employee_id
        );

        $m = $matrixData['matrices'] ?? [];
        $validityRows = collect($m['gender']['rows'] ?? [])->keyBy('name');
        $docRows = collect($m['payroll']['rows'] ?? [])->keyBy('name');
        $totalDecisions = (int) ($matrixData['totalStaff'] ?? 0);
        $validCount = (int) ($validityRows->get('سارٍ ونافذ')['count'] ?? 0);
        $expiredCount = (int) ($validityRows->get('غير سارٍ / منتهٍ')['count'] ?? 0);
        $documentedCount = (int) ($docRows->get('موثق بوثيقة')['count'] ?? 0);
        $href = route('decisions.index');

        $expanded = [
            $this->makeCard(
                label: 'إجمالي القرارات',
                value: $totalDecisions,
                secondaryLabel: 'سارية',
                secondaryValue: $validCount,
                icon: 'fa-solid fa-scale-balanced',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'decisions',
            ),
            $this->makeCard(
                label: 'قرارات سارية',
                value: $validCount,
                icon: 'fa-solid fa-circle-check',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'decisions',
            ),
            $this->makeCard(
                label: 'قرارات منتهية',
                value: $expiredCount,
                icon: 'fa-solid fa-circle-xmark',
                iconBg: 'bg-rose-500/10 text-rose-700',
                valueClass: 'text-rose-700',
                href: $href,
                moduleKey: 'decisions',
            ),
            $this->makeCard(
                label: 'موثقة بوثائق',
                value: $documentedCount,
                icon: 'fa-solid fa-file-shield',
                iconBg: 'bg-sky-500/10 text-sky-700',
                valueClass: 'text-sky-700',
                href: $href,
                moduleKey: 'decisions',
            ),
        ];

        $summary = [
            $expanded[0],
            $expanded[3],
        ];

        return [
            'key' => 'decisions',
            'label' => 'الشؤون القانونية',
            'icon' => 'fa-solid fa-scale-balanced',
            'viewPartial' => 'dashboard.modules._decisions',
            'matrixData' => $matrixData,
            'blocks' => $this->defaultEmployeeBlocks(),
            'chartSpecs' => [
                ['canvas' => 'chart-gender', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#15803d', '#e11d48', '#94a3b8'], 'options' => ['circumference' => 180, 'rotation' => 270, 'cutout' => '64%']],
                ['canvas' => 'chart-payroll', 'key' => 'payroll', 'type' => 'doughnut', 'color' => ['#4f46e5', '#cbd5e1'], 'options' => ['circumference' => 180, 'rotation' => 270, 'cutout' => '64%']],
                ['canvas' => 'chart-rank', 'key' => 'ranks', 'type' => 'bar', 'color' => ['#4f46e5', '#0284c7', '#15803d', '#0d9488', '#d97706', '#7c3aed', '#475569']],
                ['canvas' => 'chart-appointment', 'key' => 'position', 'type' => 'line', 'color' => '#d97706', 'options' => ['fill' => true, 'tension' => 0.3]],
            ],
            'summaryCards' => $summary,
            'expandedCards' => $expanded,
        ];
    }

    protected function buildChangeRequestsModule(DashboardContext $context): array
    {
        $user = $context->user;
        $data = $this->rememberModule($context, 'change_requests', true, function () use ($context, $user): array {
            $base = ChangeRequest::query()->visibleTo($user);

            if ($context->collegeId !== null && $context->effectiveUnitIds !== null) {
                $unitIds = $context->effectiveUnitIds;
                if (empty($unitIds)) {
                    $base->whereRaw('1 = 0');
                } else {
                    $base->whereHas('employee.unitAssignments', function ($rec) use ($unitIds) {
                        $rec->whereIn('organizational_unit_id', $unitIds)
                            ->where('is_primary_unit', true);
                    });
                }
            }

            $scopedIdsSub = (clone $base)->select('change_requests.request_id');
            $agg = DB::table('change_requests as cr')
                ->whereIn('cr.request_id', clone $scopedIdsSub)
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN cr.status IN ('pending', 'in_review') THEN 1 ELSE 0 END) as open_count,
                    SUM(CASE WHEN cr.status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                    SUM(CASE WHEN cr.status = 'in_review' THEN 1 ELSE 0 END) as in_review_count,
                    SUM(CASE WHEN cr.status IN ('approved', 'applied') THEN 1 ELSE 0 END) as approved_count,
                    SUM(CASE WHEN cr.status = 'rejected' THEN 1 ELSE 0 END) as rejected_count
                ")
                ->first();

            $statusRows = collect([
                (object) ['name' => 'قيد الانتظار', 'total' => (int) ($agg->pending_count ?? 0)],
                (object) ['name' => 'قيد المراجعة', 'total' => (int) ($agg->in_review_count ?? 0)],
                (object) ['name' => 'معتمد / منفذ', 'total' => (int) ($agg->approved_count ?? 0)],
                (object) ['name' => 'مرفوض', 'total' => (int) ($agg->rejected_count ?? 0)],
            ])->filter(fn ($r) => $r->total > 0 || (int) ($agg->total ?? 0) === 0)->values();

            $scopedRequests = DB::table('change_requests as cr')
                ->whereIn('cr.request_id', clone $scopedIdsSub)
                ->get(['cr.request_id', 'cr.employee_id', 'cr.target_table', 'cr.request_type', 'cr.requested_values']);

            $categoryCounts = [];
            $authorityCounts = [];
            $channelCounts = [];
            foreach ($scopedRequests as $sr) {
                $reqValues = is_string($sr->requested_values) ? (json_decode($sr->requested_values, true) ?? []) : [];
                $cat = match ($sr->target_table) {
                    'employees' => 'personal_data',
                    'academic_staff' => 'academic_data',
                    'administrative_staff', 'administrative_grade_histories' => 'admin_data',
                    'hourly_contractors', 'contractor_contracts' => 'hourly_data',
                    'academic_rank_histories' => 'rank_data',
                    'employee_organizational_units' => 'unit_data',
                    'employment_records' => 'employment_data',
                    'employee_qualifications' => 'qualification',
                    'documents', 'document_versions' => 'document_upload',
                    default => 'personal_data',
                };
                $auth = match ($sr->target_table) {
                    'documents', 'document_versions' => 'archive',
                    'employee_decisions' => 'legal_affairs',
                    'academic_staff', 'academic_rank_histories' => 'academic_affairs',
                    'administrative_staff', 'administrative_grade_histories' => 'hr',
                    default => (($reqValues['staff_type'] ?? null) === 'academic' ? 'academic_affairs' : 'hr'),
                };
                $channelKey = is_string($reqValues['_request_channel'] ?? null) && $reqValues['_request_channel'] !== ''
                    ? $reqValues['_request_channel']
                    : 'web_portal';
                $categoryCounts[$cat] = ($categoryCounts[$cat] ?? 0) + 1;
                $authorityCounts[$auth] = ($authorityCounts[$auth] ?? 0) + 1;
                $channelCounts[$channelKey] = ($channelCounts[$channelKey] ?? 0) + 1;
            }

            arsort($categoryCounts);
            arsort($authorityCounts);
            arsort($channelCounts);

            $categoryItems = collect($categoryCounts)->map(fn ($total, $cat) => (object) [
                'name' => StaffConstants::changeRequestCategoryLabel((string) $cat),
                'total' => (int) $total,
            ])->values();

            $authorityItems = collect($authorityCounts)->map(fn ($total, $auth) => (object) [
                'name' => StaffConstants::competentAuthorityLabel((string) $auth),
                'total' => (int) $total,
            ])->values();

            $channelItems = $channelCounts !== []
                ? collect($channelCounts)->map(fn ($total, $ch) => (object) [
                    'name' => StaffConstants::requestChannelLabel((string) $ch),
                    'total' => (int) $total,
                ])->values()
                : collect([(object) [
                    'name' => StaffConstants::requestChannelLabel('web_portal'),
                    'total' => 0,
                ]]);

            $unitItems = DB::table('change_requests as cr')
                ->join('employee_organizational_units as eou', function ($j) {
                    $j->on('cr.employee_id', '=', 'eou.employee_id')
                        ->where('eou.is_primary_unit', true)
                        ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('eou', 'eou.employee_id'));
                })
                ->join('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
                ->whereIn('cr.request_id', clone $scopedIdsSub)
                ->select('ou.unit_name_ar as name', DB::raw('COUNT(DISTINCT cr.request_id) as total'))
                ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
                ->orderByDesc('total')
                ->limit(8)
                ->get();

            $staffCatItems = DB::table('change_requests as cr')
                ->leftJoin('academic_staff as acs', 'cr.employee_id', '=', 'acs.employee_id')
                ->leftJoin('administrative_staff as adm', 'cr.employee_id', '=', 'adm.employee_id')
                ->leftJoin('hourly_contractors as hrc', 'cr.employee_id', '=', 'hrc.employee_id')
                ->whereIn('cr.request_id', clone $scopedIdsSub)
                ->selectRaw("
                    CASE
                        WHEN acs.employee_id IS NOT NULL THEN 'طلبات أكاديميين'
                        WHEN adm.employee_id IS NOT NULL THEN 'طلبات إداريين'
                        WHEN hrc.employee_id IS NOT NULL THEN 'طلبات متعاقدين'
                        ELSE 'أخرى'
                    END as name,
                    COUNT(DISTINCT cr.request_id) as total
                ")
                ->groupBy('name')
                ->orderByDesc('total')
                ->get();

            return [
                'counts' => [
                    'total' => (int) ($agg->total ?? 0),
                    'open' => (int) ($agg->open_count ?? 0),
                    'approved' => (int) ($agg->approved_count ?? 0),
                    'rejected' => (int) ($agg->rejected_count ?? 0),
                ],
                'matrixData' => [
                    'id' => 'change_requests',
                    'code' => 'change_requests',
                    'title' => 'إحصائيات طلبات الاعتماد والتعديل',
                    'totalLabel' => 'إجمالي الطلبات:',
                    'totalStaff' => (int) ($agg->total ?? 0),
                    'matrices' => [
                        'gender' => $this->buildMatrixBlock('حالة الطلب', 'توزيع الطلبات حسب الحالة', $statusRows),
                        'ranks' => $this->buildMatrixBlock('فئة التعديل', 'إحصائية بحسب نوع الطلب', $categoryItems),
                        'position' => $this->buildMatrixBlock('الجهة المختصة', 'توزيع الطلبات حسب المسار', $authorityItems),
                        'payroll' => $this->buildMatrixBlock('قناة الرفع', 'توزيع الطلبات حسب القناة', $channelItems),
                        'qualifications' => $this->buildMatrixBlock('الجهة / الكلية', 'الطلبات حسب الوحدات التنظيمية', $unitItems),
                        'academicStatus' => $this->buildMatrixBlock('فئة الكادر', 'الطلبات حسب فئة الكادر', $staffCatItems),
                    ],
                ],
            ];
        });

        $counts = $data['counts'];
        $href = route('change_requests.index');

        $expanded = [
            $this->makeCard(
                label: 'الاعتمادات المعلقة',
                value: $counts['open'],
                secondaryLabel: 'الإجمالي',
                secondaryValue: $counts['total'],
                icon: 'fa-solid fa-clipboard-check',
                iconBg: 'bg-amber-500/15 text-amber-700',
                valueClass: 'text-amber-700',
                href: $href,
                moduleKey: 'change_requests',
            ),
            $this->makeCard(
                label: 'إجمالي الطلبات',
                value: $counts['total'],
                icon: 'fa-solid fa-file-circle-question',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'change_requests',
            ),
            $this->makeCard(
                label: 'طلبات معتمدة ومنفذة',
                value: $counts['approved'],
                icon: 'fa-solid fa-circle-check',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'change_requests',
            ),
            $this->makeCard(
                label: 'طلبات مرفوضة',
                value: $counts['rejected'],
                icon: 'fa-solid fa-ban',
                iconBg: 'bg-rose-500/10 text-rose-700',
                valueClass: 'text-rose-700',
                href: $href,
                moduleKey: 'change_requests',
            ),
        ];

        $summary = [
            $expanded[0],
            $expanded[2],
        ];

        return [
            'key' => 'change_requests',
            'label' => 'شاشة الاعتمادات',
            'icon' => 'fa-solid fa-clipboard-check',
            'viewPartial' => 'dashboard.modules._change_requests',
            'matrixData' => $data['matrixData'],
            'blocks' => $this->defaultEmployeeBlocks(),
            'chartSpecs' => [
                ['canvas' => 'chart-gender', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#d97706', '#0284c7', '#15803d', '#e11d48']],
                ['canvas' => 'chart-rank', 'key' => 'ranks', 'type' => 'bar', 'color' => ['#4f46e5', '#0284c7', '#0d9488', '#d97706', '#15803d'], 'options' => ['indexAxis' => 'y']],
            ],
            'summaryCards' => $summary,
            'expandedCards' => $expanded,
        ];
    }

    protected function buildUsersRolesModule(DashboardContext $context): array
    {
        $canUsers = $context->can('users');
        $canRoles = $context->can('roles');
        $data = $this->rememberModule($context, 'users_roles', true, function () use ($context, $canUsers, $canRoles): array {
            $allScopedUsersQuery = DB::table('app_users as u');
            if ($context->effectiveUnitIds !== null) {
                $unitIds = $context->effectiveUnitIds;
                if (empty($unitIds)) {
                    $allScopedUsersQuery->whereRaw('1 = 0');
                } else {
                    $allScopedUsersQuery->where(function ($q) use ($unitIds) {
                        $q->whereIn('u.scope_unit_id', $unitIds)
                            ->orWhereExists(function ($employeeAssignmentQuery) use ($unitIds): void {
                                $employeeAssignmentQuery->selectRaw('1')
                                    ->from('employee_organizational_units as user_employee_units')
                                    ->whereColumn('user_employee_units.employee_id', 'u.employee_id')
                                    ->whereIn('user_employee_units.organizational_unit_id', $unitIds);
                            });
                    });
                }
            }

            $totalUsers = (int) (clone $allScopedUsersQuery)->count();
            $scopedUserQuery = (clone $allScopedUsersQuery)->where('u.is_active', true);
            $activeUsers = (int) (clone $scopedUserQuery)->count();

            $statusItems = collect([
                (object) ['name' => 'حسابات نشطة', 'total' => $activeUsers],
            ]);
            if ($totalUsers > $activeUsers) {
                $statusItems->push((object) ['name' => 'حسابات معطلة / بانتظار التفعيل', 'total' => $totalUsers - $activeUsers]);
            }

            $scopeItems = (clone $scopedUserQuery)
                ->select('u.scope_level', DB::raw('COUNT(*) as total'))
                ->groupBy('u.scope_level')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($r) => (object) [
                    'name' => StaffConstants::SCOPE_LEVELS[$r->scope_level] ?? ($r->scope_level ?: 'غير محدد'),
                    'total' => (int) $r->total,
                ]);

            $scopedUserIdsSub = (clone $scopedUserQuery)->select('u.user_id');

            $roleDistItems = DB::table('app_roles as r')
                ->where('r.is_active', true)
                ->leftJoin('user_roles as ur', function ($j) use ($scopedUserIdsSub) {
                    $j->on('r.role_id', '=', 'ur.role_id')
                        ->whereIn('ur.user_id', clone $scopedUserIdsSub);
                })
                ->select('r.role_name as name', DB::raw('COUNT(DISTINCT ur.user_id) as total'))
                ->groupBy('r.role_id', 'r.role_name')
                ->orderByDesc('total')
                ->limit(8)
                ->get();

            $rolePermCountItems = DB::table('app_roles as r')
                ->where('r.is_active', true)
                ->leftJoin('role_permissions as rp', 'r.role_id', '=', 'rp.role_id')
                ->select('r.role_name as name', DB::raw('COUNT(rp.permission_id) as total'))
                ->groupBy('r.role_id', 'r.role_name')
                ->orderByDesc('total')
                ->limit(8)
                ->get();

            $totalRoles = AppRole::count();
            $directPermUsers = DB::table('user_permissions as up')
                ->whereIn('up.user_id', clone $scopedUserIdsSub)
                ->distinct()
                ->count('up.user_id');

            $staffDomainItems = (clone $scopedUserQuery)
                ->selectRaw("COALESCE(NULLIF(u.data_domain, ''), 'all') as domain_key, COUNT(*) as total")
                ->groupBy('domain_key')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($r) => (object) [
                    'name' => StaffConstants::DATA_DOMAINS[$r->domain_key] ?? $r->domain_key,
                    'total' => (int) $r->total,
                ]);

            $unitUserItems = DB::table('app_users as u')
                ->join('organizational_units as ou', 'u.scope_unit_id', '=', 'ou.organizational_unit_id')
                ->whereIn('u.user_id', clone $scopedUserIdsSub)
                ->select('ou.unit_name_ar as name', DB::raw('COUNT(*) as total'))
                ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
                ->orderByDesc('total')
                ->limit(6)
                ->get();

            $roleScopeItems = DB::table('app_roles as r')
                ->where('r.is_active', true)
                ->selectRaw("COALESCE(NULLIF(r.default_scope_level, ''), 'university') as scope_key, COUNT(*) as total")
                ->groupBy('scope_key')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($r) => (object) [
                    'name' => StaffConstants::SCOPE_LEVELS[$r->scope_key] ?? $r->scope_key,
                    'total' => (int) $r->total,
                ]);

            $matrices = [];
            if ($canUsers) {
                $matrices['gender'] = $this->buildMatrixBlock('حالة الحساب', 'توزيع الحسابات حسب الحالة', $statusItems);
                $matrices['position'] = $this->buildMatrixBlock('النطاق المكاني', 'توزيع المستخدمين حسب النطاق', $scopeItems);
                $matrices['qualifications'] = $this->buildMatrixBlock('نطاق البيانات', 'توزيع الحسابات حسب فئة الكادر', $staffDomainItems);
                $matrices['academicStatus'] = $this->buildMatrixBlock('الوحدة التنظيمية', 'أكثر الوحدات حسابات مستخدمين', $unitUserItems);
            }
            if ($canRoles) {
                $matrices['ranks'] = $this->buildMatrixBlock('الدور الوظيفي', 'توزيع المستخدمين حسب الأدوار', $roleDistItems);
                $matrices['payroll'] = $this->buildMatrixBlock('الصلاحيات بالدور', 'عدد الصلاحيات الممنوحة لكل دور', $rolePermCountItems);
                if (! $canUsers) {
                    $matrices['position'] = $this->buildMatrixBlock('النطاق الافتراضي', 'توزيع الأدوار حسب النطاق الافتراضي', $roleScopeItems);
                }
            }
            if ($canUsers && ! $canRoles) {
                $matrices['ranks'] = $this->buildMatrixBlock('الدور الوظيفي', 'توزيع المستخدمين حسب الأدوار', $roleDistItems);
            }

            return [
                'counts' => [
                    'totalUsers' => $totalUsers,
                    'activeUsers' => $activeUsers,
                    'totalRoles' => $totalRoles,
                    'directPermUsers' => $directPermUsers,
                ],
                'matrixData' => [
                    'id' => 'users_roles',
                    'code' => 'users_roles',
                    'title' => $canRoles && ! $canUsers ? 'إحصائيات الأدوار والصلاحيات' : 'إحصائيات المستخدمين والصلاحيات',
                    'totalLabel' => $canRoles && ! $canUsers ? 'إجمالي الأدوار:' : 'إجمالي الحسابات:',
                    'totalStaff' => $canRoles && ! $canUsers ? $totalRoles : $totalUsers,
                    'matrices' => $matrices,
                ],
            ];
        });

        $counts = $data['counts'];
        $href = $this->canOpenSystemOwnerRoute($context->user) ? route('users.index') : null;

        $expanded = [];
        if ($canUsers) {
            $expanded[] = $this->makeCard(
                label: 'حسابات المستخدمين',
                value: $counts['totalUsers'],
                secondaryLabel: 'نشط',
                secondaryValue: $counts['activeUsers'],
                icon: 'fa-solid fa-user-gear',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'users_roles',
            );
        }
        if ($canRoles) {
            $expanded[] = $this->makeCard(
                label: 'الأدوار الوظيفية',
                value: $counts['totalRoles'],
                icon: 'fa-solid fa-user-shield',
                iconBg: 'bg-sky-500/10 text-sky-700',
                valueClass: 'text-sky-700',
                href: $href,
                moduleKey: 'users_roles',
            );
        }
        $expanded[] = $this->makeCard(
            label: 'صلاحيات استثنائية مباشرة',
            value: $counts['directPermUsers'],
            icon: 'fa-solid fa-key',
            iconBg: 'bg-gold/15 text-amber-700',
            valueClass: 'text-amber-700',
            href: $href,
            moduleKey: 'users_roles',
        );

        $summary = $canUsers
            ? [
                $expanded[0],
                $canRoles
                    ? $this->makeCard(
                        label: 'الأدوار الوظيفية',
                        value: $counts['totalRoles'],
                        icon: 'fa-solid fa-user-shield',
                        iconBg: 'bg-sky-500/10 text-sky-700',
                        valueClass: 'text-sky-700',
                        href: $href,
                        moduleKey: 'users_roles',
                    )
                    : $expanded[1],
            ]
            : [
                $expanded[0],
                $expanded[1],
            ];

        $blocks = $this->arrangeBlocksForMatrices($this->defaultEmployeeBlocks(), $data['matrixData']['matrices']);
        $chartSpecs = [];
        if ($canUsers) {
            $chartSpecs[] = ['canvas' => 'chart-gender', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#15803d', '#e11d48']];
            $chartSpecs[] = ['canvas' => 'chart-appointment', 'key' => 'position', 'type' => 'polarArea', 'color' => ['#15803d', '#0284c7', '#4f46e5', '#d97706', '#7c3aed']];
        } elseif ($canRoles) {
            $chartSpecs[] = ['canvas' => 'chart-appointment', 'key' => 'position', 'type' => 'polarArea', 'color' => ['#4f46e5', '#0284c7', '#15803d', '#d97706', '#64748b']];
        }
        if ($canRoles || $canUsers) {
            $chartSpecs[] = ['canvas' => 'chart-rank', 'key' => 'ranks', 'type' => 'bar', 'color' => ['#4f46e5', '#0284c7', '#15803d', '#0d9488', '#d97706', '#7c3aed'], 'options' => ['indexAxis' => 'y']];
        }

        return [
            'key' => 'users_roles',
            'label' => $canRoles && ! $canUsers ? 'شاشة الصلاحيات' : 'المستخدمون والصلاحيات',
            'icon' => 'fa-solid fa-user-shield',
            'viewPartial' => 'dashboard.modules._users_roles',
            'matrixData' => $data['matrixData'],
            'blocks' => $blocks,
            'chartSpecs' => $chartSpecs,
            'summaryCards' => $summary,
            'expandedCards' => $expanded,
        ];
    }

    protected function buildMasterDataModule(DashboardContext $context): array
    {
        $data = $this->rememberModule($context, 'master_data', false, function () use ($context): array {
            $unitBase = DB::table('organizational_units as ou')
                ->where('ou.is_active', true)
                ->leftJoin('unit_types as ut', 'ou.unit_type_id', '=', 'ut.unit_type_id');
            if ($context->effectiveUnitIds !== null) {
                if (empty($context->effectiveUnitIds)) {
                    $unitBase->whereRaw('1 = 0');
                } else {
                    $unitBase->whereIn('ou.organizational_unit_id', $context->effectiveUnitIds);
                }
            }

            $agg = (clone $unitBase)->selectRaw("
                COUNT(*) as total_units,
                COUNT(*) as active_units,
                SUM(CASE WHEN COALESCE(ut.is_top_branch, false) = true OR LOWER(COALESCE(ut.scope_level, '')) = 'faculty' THEN 1 ELSE 0 END) as branch_units,
                SUM(CASE WHEN LOWER(COALESCE(ut.scope_level, '')) = 'department' THEN 1 ELSE 0 END) as dept_units
            ")->first();

            $byType = (clone $unitBase)
                ->select(DB::raw("COALESCE(ut.type_name_ar, 'غير محدد') as name"), DB::raw('COUNT(*) as total'))
                ->groupBy('ut.type_name_ar')
                ->orderByDesc('total')
                ->get();

            $byActive = (clone $unitBase)
                ->select(DB::raw("'وحدات نشطة' as name"), DB::raw('COUNT(*) as total'))
                ->orderByDesc('total')
                ->get();

            $catalogCounts = collect([
                (object) ['name' => 'الرتب العلمية', 'total' => AcademicRank::count()],
                (object) ['name' => 'المستويات العلمية', 'total' => QualificationLevel::count()],
                (object) ['name' => 'المناصب الوظيفية', 'total' => DB::table('job_positions')->count()],
                (object) ['name' => 'المسميات الوظيفية', 'total' => DB::table('job_titles')->count()],
                (object) ['name' => 'أنواع القرارات', 'total' => DB::table('decision_types')->count()],
                (object) ['name' => 'أنواع الوثائق', 'total' => DB::table('document_types')->count()],
                (object) ['name' => 'التخصصات', 'total' => DB::table('specializations')->count()],
                (object) ['name' => 'الدرجات الوظيفية', 'total' => JobGrade::count()],
            ]);

            $topBranchChildren = DB::table('organizational_units as child')
                ->where('child.is_active', true)
                ->join('organizational_units as parent', 'child.parent_unit_id', '=', 'parent.organizational_unit_id')
                ->where('parent.is_active', true)
                ->when($context->effectiveUnitIds !== null && ! empty($context->effectiveUnitIds), fn ($q) => $q->whereIn('child.organizational_unit_id', $context->effectiveUnitIds))
                ->select('parent.unit_name_ar as name', DB::raw('COUNT(*) as total'))
                ->groupBy('parent.organizational_unit_id', 'parent.unit_name_ar')
                ->orderByDesc('total')
                ->limit(6)
                ->get();

            $scopeEnabledCounts = DB::table('unit_types')
                ->selectRaw("CASE WHEN is_top_branch THEN 'وحدة رئيسية عليا' ELSE 'وحدة فرعية' END as name, COUNT(*) as total")
                ->groupBy('is_top_branch')
                ->orderByDesc('total')
                ->get();

            $matrices = [
                'gender' => $this->buildMatrixBlock('حالة الوحدة', 'الوحدات التنظيمية حسب التفعيل', $byActive),
                'ranks' => $this->buildMatrixBlock('نوع الوحدة', 'توزيع الوحدات حسب النوع', $byType),
                'payroll' => $this->buildMatrixBlock('الجداول المرجعية', 'رصيد البيانات المرجعية بالنظام', $catalogCounts),
                'qualifications' => $this->buildMatrixBlock('الوحدات التابعة', 'أكبر الكليات والجهات من حيث التفرع', $topBranchChildren),
                'position' => $this->buildMatrixBlock('صلاحية النطاق', 'تصنيف أنواع الوحدات للنطاق', $scopeEnabledCounts),
            ];

            return [
                'counts' => [
                    'total' => (int) ($agg->total_units ?? 0),
                    'active' => (int) ($agg->active_units ?? 0),
                    'branches' => (int) ($agg->branch_units ?? 0),
                    'departments' => (int) ($agg->dept_units ?? 0),
                ],
                'matrixData' => [
                    'id' => 'master_data',
                    'code' => 'master_data',
                    'title' => 'إحصائيات الهيكل التنظيمي والبيانات المرجعية',
                    'totalLabel' => 'إجمالي الوحدات:',
                    'totalStaff' => (int) ($agg->total_units ?? 0),
                    'matrices' => $matrices,
                ],
            ];
        });

        $counts = $data['counts'];
        $href = route('master_data.index');

        $expanded = [
            $this->makeCard(
                label: 'الوحدات التنظيمية',
                value: $counts['total'],
                secondaryLabel: 'نشطة',
                secondaryValue: $counts['active'],
                icon: 'fa-solid fa-sitemap',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'master_data',
            ),
            $this->makeCard(
                label: 'الكليات والمراكز',
                value: $counts['branches'],
                icon: 'fa-solid fa-building-columns',
                iconBg: 'bg-sky-500/10 text-sky-700',
                valueClass: 'text-sky-700',
                href: $href,
                moduleKey: 'master_data',
            ),
            $this->makeCard(
                label: 'الأقسام العلمية والإدارية',
                value: $counts['departments'],
                icon: 'fa-solid fa-diagram-project',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'master_data',
            ),
            $this->makeCard(
                label: 'الوحدات النشطة',
                value: $counts['active'],
                icon: 'fa-solid fa-circle-check',
                iconBg: 'bg-gold/15 text-amber-700',
                valueClass: 'text-amber-700',
                href: $href,
                moduleKey: 'master_data',
            ),
        ];

        return [
            'key' => 'master_data',
            'label' => 'شاشة الهيكل',
            'icon' => 'fa-solid fa-sitemap',
            'viewPartial' => 'dashboard.modules._master_data',
            'matrixData' => $data['matrixData'],
            'blocks' => $this->arrangeBlocksForMatrices($this->defaultEmployeeBlocks(), $data['matrixData']['matrices']),
            'chartSpecs' => [
                ['canvas' => 'chart-gender', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#15803d', '#cbd5e1']],
                ['canvas' => 'chart-rank', 'key' => 'ranks', 'type' => 'bar', 'color' => ['#0d9488', '#0284c7', '#15803d', '#4f46e5', '#d97706', '#64748b']],
            ],
            'summaryCards' => [$expanded[0], $expanded[1]],
            'expandedCards' => $expanded,
        ];
    }

    public function buildAuditLogsLivePayload(DashboardContext $context): array
    {
        if (! $context->hasModule('audit_logs')) {
            return ['enabled' => false];
        }

        $module = $this->buildAuditLogsModule($context);
        $topActionRows = collect($module['matrixData']['matrices']['ranks']['rows'] ?? [])
            ->take(4)
            ->values()
            ->all();

        $cards = [];
        foreach ($module['expandedCards'] ?? [] as $card) {
            if (! empty($card['statKey'])) {
                $cards[$card['statKey']] = $card['value'];
            }
        }

        $totalStaff = (int) ($module['matrixData']['totalStaff'] ?? 0);

        return [
            'enabled' => true,
            'total' => $totalStaff,
            'total_formatted' => number_format($totalStaff),
            'cards' => $cards,
            'top_actions' => $topActionRows,
        ];
    }

    protected function buildAuditLogsModule(DashboardContext $context): array
    {
        $data = $this->rememberModule($context, 'audit_logs', true, function () use ($context): array {
            $useGlobalRollup = (bool) ($context->user?->isSystemOwner())
                && $context->isUniversityUnrestricted
                && $context->effectiveUnitIds === null
                && AuditLogService::hasRollupTables();

            if ($useGlobalRollup) {
                $summary = AuditLogService::getGlobalSummaryStats();
                $totalLogs = $summary['total'];
                $todayLogs = $summary['today'];
                $loginOk = $summary['login_ok'];
                $loginFailed = $summary['login_failed'];

                $topActions = AuditLogService::getGlobalDimensionCounts('action', 8)
                    ->map(fn ($r) => (object) [
                        'name' => AuditLog::ACTION_LABELS[$r->name] ?? $r->name,
                        'total' => (int) $r->total,
                    ]);
                $topEntities = AuditLogService::getGlobalDimensionCounts('entity', 8);
                $dailyActivity = AuditLogService::getGlobalDailyActivity(7);
                $topActors = AuditLogService::getGlobalTopActors(6);
            } else {
                $auditBase = DB::table('audit_logs as al')
                    ->leftJoin('app_users as u', 'al.user_id', '=', 'u.user_id');

                if (! $context->isUniversityUnrestricted || $context->effectiveUnitIds !== null) {
                    $unitIds = $context->effectiveUnitIds;
                    if ($unitIds !== null) {
                        if (empty($unitIds)) {
                            $auditBase->where('al.user_id', $context->user?->user_id);
                        } else {
                            $scopedEmpIds = $this->buildScopedEmployeeQuery($unitIds, $context->allowedStaffTypes, $context->dataDomain)
                                ->select('e.employee_id');
                            $auditBase->where(function ($q) use ($unitIds, $scopedEmpIds, $context) {
                                $q->whereIn('u.scope_unit_id', $unitIds)
                                    ->orWhereIn('u.employee_id', clone $scopedEmpIds);
                                if ($context->user?->user_id) {
                                    $q->orWhere('al.user_id', $context->user->user_id);
                                }
                            });
                        }
                    }
                }

                $todayStart = now()->startOfDay();
                $agg = (clone $auditBase)->selectRaw("
                    COUNT(*) as total_logs,
                    SUM(CASE WHEN al.occurred_at >= ? THEN 1 ELSE 0 END) as today_logs,
                    SUM(CASE WHEN al.action_code IN ('LOGIN', 'LOGIN_SUCCESS', 'QUICK_ROLE_LOGIN') THEN 1 ELSE 0 END) as login_ok,
                    SUM(CASE WHEN al.action_code = 'LOGIN_FAILED' THEN 1 ELSE 0 END) as login_failed
                ", [$todayStart])->first();

                $totalLogs = (int) ($agg->total_logs ?? 0);
                $todayLogs = (int) ($agg->today_logs ?? 0);
                $loginOk = (int) ($agg->login_ok ?? 0);
                $loginFailed = (int) ($agg->login_failed ?? 0);

                $topActions = (clone $auditBase)
                    ->select('al.action_code as name', DB::raw('COUNT(*) as total'))
                    ->groupBy('al.action_code')
                    ->orderByDesc('total')
                    ->limit(8)
                    ->get()
                    ->map(fn ($r) => (object) [
                        'name' => AuditLog::ACTION_LABELS[$r->name] ?? $r->name,
                        'total' => (int) $r->total,
                    ]);

                $topEntities = (clone $auditBase)
                    ->select('al.entity_name as name', DB::raw('COUNT(*) as total'))
                    ->groupBy('al.entity_name')
                    ->orderByDesc('total')
                    ->limit(8)
                    ->get();

                $dateExpr = DB::getDriverName() === 'pgsql'
                    ? "TO_CHAR(al.occurred_at, 'YYYY-MM-DD')"
                    : 'DATE(al.occurred_at)';
                $dailyActivity = (clone $auditBase)
                    ->where('al.occurred_at', '>=', now()->subDays(6)->startOfDay())
                    ->selectRaw("{$dateExpr} as name, COUNT(*) as total")
                    ->groupBy(DB::raw($dateExpr))
                    ->orderBy('name')
                    ->get();

                $topActors = (clone $auditBase)
                    ->whereNotNull('u.username')
                    ->select('u.username as name', DB::raw('COUNT(*) as total'))
                    ->groupBy('u.username')
                    ->orderByDesc('total')
                    ->limit(6)
                    ->get();
            }

            $authItems = collect([
                (object) ['name' => 'دخول ناجح', 'total' => $loginOk],
                (object) ['name' => 'محاولة فاشلة', 'total' => $loginFailed],
            ]);

            $matrices = [
                'gender' => $this->buildMatrixBlock('المصادقة', 'حركات تسجيل الدخول', $authItems),
                'ranks' => $this->buildMatrixBlock('نوع الحدث', 'أكثر العمليات المسجلة', $topActions),
                'payroll' => $this->buildMatrixBlock('الكيان المستهدف', 'توزيع الأحداث حسب الجداول', $topEntities),
                'position' => $this->buildMatrixBlock('اليوم', 'النشاط اليومي (آخر 7 أيام)', $dailyActivity),
                'qualifications' => $this->buildMatrixBlock('المستخدم', 'الحسابات الأكثر نشاطاً', $topActors),
            ];

            return [
                'counts' => [
                    'total' => $totalLogs,
                    'today' => $todayLogs,
                    'loginOk' => $loginOk,
                    'loginFailed' => $loginFailed,
                ],
                'matrixData' => [
                    'id' => 'audit_logs',
                    'code' => 'audit_logs',
                    'title' => 'إحصائيات الرقابة وسجل التدقيق',
                    'totalLabel' => 'إجمالي السجلات:',
                    'totalStaff' => $totalLogs,
                    'matrices' => $matrices,
                ],
            ];
        });

        $counts = $data['counts'];
        $href = $this->canOpenSystemOwnerRoute($context->user) ? route('audit_logs.index') : null;

        $expanded = [
            $this->makeCard(
                label: 'سجل التدقيق',
                value: $counts['total'],
                secondaryLabel: 'اليوم',
                secondaryValue: $counts['today'],
                icon: 'fa-solid fa-shield-halved',
                iconBg: 'bg-primary/10 text-primary',
                valueClass: 'text-slate-900',
                href: $href,
                moduleKey: 'audit_logs',
                statKey: 'total',
            ),
            $this->makeCard(
                label: 'أحداث اليوم',
                value: $counts['today'],
                icon: 'fa-solid fa-clock-rotate-left',
                iconBg: 'bg-sky-500/10 text-sky-700',
                valueClass: 'text-sky-700',
                href: $href,
                moduleKey: 'audit_logs',
                statKey: 'today',
            ),
            $this->makeCard(
                label: 'عمليات دخول ناجحة',
                value: $counts['loginOk'],
                icon: 'fa-solid fa-right-to-bracket',
                iconBg: 'bg-emerald-500/10 text-emerald-700',
                valueClass: 'text-emerald-700',
                href: $href,
                moduleKey: 'audit_logs',
                statKey: 'loginOk',
            ),
            $this->makeCard(
                label: 'محاولات دخول فاشلة',
                value: $counts['loginFailed'],
                icon: 'fa-solid fa-triangle-exclamation',
                iconBg: 'bg-rose-500/10 text-rose-700',
                valueClass: 'text-rose-700',
                href: $href,
                moduleKey: 'audit_logs',
                statKey: 'loginFailed',
            ),
        ];

        return [
            'key' => 'audit_logs',
            'label' => 'التدقيق والصيانة',
            'icon' => 'fa-solid fa-shield-halved',
            'viewPartial' => 'dashboard.modules._audit_logs',
            'matrixData' => $data['matrixData'],
            'blocks' => $this->arrangeBlocksForMatrices($this->defaultEmployeeBlocks(), $data['matrixData']['matrices']),
            'chartSpecs' => [
                ['canvas' => 'chart-gender', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#15803d', '#e11d48']],
                ['canvas' => 'chart-rank', 'key' => 'ranks', 'type' => 'bar', 'color' => ['#0284c7', '#4f46e5', '#15803d', '#0d9488', '#d97706', '#e11d48', '#64748b'], 'options' => ['indexAxis' => 'y']],
                ['canvas' => 'chart-appointment', 'key' => 'position', 'type' => 'line', 'color' => '#4f46e5', 'options' => ['fill' => true, 'tension' => 0.35]],
            ],
            'summaryCards' => [$expanded[0], $expanded[1]],
            'expandedCards' => $expanded,
        ];
    }

    /**
     * تخزين إحصائيات كل وحدة مؤقتاً في كاش معزول ببصمة النطاق والصلاحيات.
     */
    protected function rememberModule(DashboardContext $context, string $module, bool $userSpecific, callable $resolver): array
    {
        $versionKey = $module === 'audit_logs'
            ? AuditLogService::AUDIT_STATS_VERSION_CACHE_KEY
            : 'uas_stats_version';
        $version = (int) Cache::get($versionKey, 1);
        $cacheKey = 'uas_v'.$version.'_dashmod_'.$module.'_'.$context->scopeSignature($module, $userSpecific);

        try {
            return Cache::remember($cacheKey, 180, $resolver);
        } catch (\Throwable) {
            return $resolver();
        }
    }

    protected function canOpenSystemOwnerRoute(?AppUser $user): bool
    {
        return (bool) $user?->isSystemOwner();
    }

    protected function makeCard(
        string $label,
        int|string $value,
        string $icon,
        string $iconBg,
        string $valueClass,
        ?string $secondaryLabel = null,
        int|string|null $secondaryValue = null,
        ?string $subtitle = null,
        ?string $href = null,
        ?string $moduleKey = null,
        ?string $statKey = null,
    ): array {
        return [
            'label' => $label,
            'value' => is_int($value) ? number_format($value) : $value,
            'secondaryLabel' => $secondaryLabel,
            'secondaryValue' => $secondaryValue !== null
                ? (is_int($secondaryValue) ? number_format($secondaryValue) : $secondaryValue)
                : null,
            'subtitle' => $subtitle,
            'icon' => $icon,
            'iconBg' => $iconBg,
            'valueClass' => $valueClass,
            'href' => $href,
            'moduleKey' => $moduleKey,
            'statKey' => $statKey,
        ];
    }

    protected function buildMatrixBlock(string $colLabel, string $chartTitle, iterable $items): array
    {
        $rows = [];
        $labels = [];
        $data = [];
        $total = 0;

        foreach ($items as $item) {
            $name = (string) ($item->name ?? 'غير محدد');
            $count = (int) ($item->total ?? 0);
            $rows[] = ['name' => $name, 'count' => $count];
            $labels[] = $name;
            $data[] = $count;
            $total += $count;
        }

        return [
            'col_label' => $colLabel,
            'chart_title' => $chartTitle,
            'rows' => $rows,
            'labels' => $labels,
            'data' => $data,
            'total' => $total,
        ];
    }

    /**
     * إعادة توزيع المصفوفات ديناميكياً على أعمدة الشبكة الـ12 دون ترك أعمدة فارغة أو فراغات غير متوازنة.
     *
     * @param  list<list<array<string, mixed>>>  $columns
     * @param  array<string, mixed>  $matrices
     * @param  list<string>  $excludedKeys
     * @return list<list<array<string, mixed>>>
     */
    protected function arrangeBlocksForMatrices(array $columns, array $matrices, array $excludedKeys = []): array
    {
        $flat = [];
        foreach ($columns as $col) {
            foreach ($col as $blk) {
                $key = $blk['key'] ?? '';
                if ($key !== '' && array_key_exists($key, $matrices) && ! in_array($key, $excludedKeys, true)) {
                    $flat[] = $blk;
                }
            }
        }

        $count = count($flat);
        if ($count === 0) {
            return [];
        }

        if ($count === 6 && empty($excludedKeys)) {
            $filtered = [];
            foreach ($columns as $col) {
                $colBlocks = array_values(array_filter(
                    $col,
                    fn (array $b) => array_key_exists($b['key'], $matrices) && ! in_array($b['key'], $excludedKeys, true)
                ));
                if (! empty($colBlocks)) {
                    $filtered[] = $colBlocks;
                }
            }

            return $filtered;
        }

        if ($count === 5) {
            $flat[0]['chartBox'] = 'w-full h-40 lg:h-auto lg:flex-1 lg:min-h-0 print:h-28';
            $flat[1]['chartBox'] = 'w-full h-40 lg:h-auto lg:flex-1 lg:min-h-0 print:h-28';
            $flat[2]['chartBox'] = 'w-full h-40 lg:h-auto lg:flex-1 lg:min-h-0 print:h-28';
            $flat[3]['chartBox'] = 'w-full h-40 lg:h-auto lg:flex-1 lg:min-h-0 print:h-28';
            $flat[4]['chartBox'] = 'w-full h-56 lg:h-auto lg:flex-1 lg:min-h-0 print:min-h-[260px]';

            return [
                [$flat[0], $flat[1]],
                [$flat[2], $flat[3]],
                [$flat[4]],
            ];
        }

        if ($count === 4) {
            foreach ($flat as $i => $blk) {
                if (($blk['chartType'] ?? 'bar') !== 'doughnut') {
                    $flat[$i]['chartBox'] = 'w-full h-44 lg:h-auto lg:flex-1 lg:min-h-0 print:h-32';
                }
            }

            return [
                [$flat[0], $flat[1]],
                [$flat[2], $flat[3]],
            ];
        }

        if ($count === 3) {
            foreach ($flat as $i => $blk) {
                if (($blk['chartType'] ?? 'bar') !== 'doughnut') {
                    $flat[$i]['chartBox'] = 'w-full h-44 lg:h-auto lg:flex-1 lg:min-h-0 print:h-36';
                } else {
                    $flat[$i]['chartBox'] = 'w-36 h-36 sm:w-36 sm:h-36 lg:w-40 lg:h-40 print:w-24 print:h-24';
                }
            }

            return [
                [$flat[0]],
                [$flat[1]],
                [$flat[2]],
            ];
        }

        if ($count === 2) {
            foreach ($flat as $i => $blk) {
                if (($blk['chartType'] ?? 'bar') !== 'doughnut') {
                    $flat[$i]['chartBox'] = 'w-full h-44 lg:h-auto lg:flex-1 lg:min-h-0 print:h-36';
                }
            }

            return [
                [$flat[0]],
                [$flat[1]],
            ];
        }

        return [[$flat[0]]];
    }

    /**
     * @return list<list<array<string, mixed>>>
     */
    protected function defaultEmployeeBlocks(): array
    {
        return [
            [
                [
                    'key' => 'gender',
                    'canvas' => 'chart-gender',
                    'chartType' => 'pie',
                    'chartColor' => ['#4f81bd', '#c0504d', '#94a3b8'],
                    'chartOptions' => [
                        'plugins' => [
                            'legend' => ['display' => true, 'position' => 'right', 'labels' => ['boxWidth' => 10, 'padding' => 6, 'font' => ['size' => 10, 'weight' => 'bold']]],
                        ],
                    ],
                    'defaultLabel' => 'الجنس',
                    'defaultTitle' => 'احصائية عدد الذكور والاناث',
                    'headBg' => 'bg-[#244c6b]',
                    'rowBg' => 'bg-[#d9e6f2]',
                    'cellPad' => 'py-1 px-1.5',
                    'colW' => 'w-12',
                    'textSize' => 'text-xs lg:text-xs print:text-[8pt]',
                    'align' => 'items-center',
                    'chartBox' => 'w-40 h-32 sm:w-36 sm:h-28 lg:w-44 lg:h-32 print:w-28 print:h-20',
                    'chartWrap' => 'justify-center',
                    'chartCardCls' => 'bg-white p-1.5 border border-[#7f7f7f]',
                    'titleCls' => 'text-slate-700 mb-1',
                    'cardCls' => 'justify-center',
                    'tableWrapCls' => '',
                    'cellTextCls' => '',
                ],
                [
                    'key' => 'ranks',
                    'canvas' => 'chart-rank',
                    'chartType' => 'bar',
                    'chartColor' => '#c0504d',
                    'defaultLabel' => 'الدرجة الحالية',
                    'defaultTitle' => 'احصائية بحسب الدرجة الحالية',
                    'headBg' => 'bg-[#1c6b82]',
                    'rowBg' => 'bg-[#d2ebf2]',
                    'cellPad' => 'py-0.5 px-1',
                    'colW' => 'w-11',
                    'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                    'align' => 'items-stretch',
                    'chartBox' => 'w-full h-40 lg:h-auto lg:flex-1 lg:min-h-0 print:h-24',
                    'chartWrap' => '',
                    'chartCardCls' => 'bg-[#dce6f1] p-1.5 border border-[#7f7f7f]',
                    'titleCls' => 'text-slate-700 mb-0.5',
                    'cardCls' => 'justify-center',
                    'tableWrapCls' => '',
                    'cellTextCls' => '',
                ],
                [
                    'key' => 'position',
                    'canvas' => 'chart-appointment',
                    'chartType' => 'bar',
                    'chartColor' => '#c0504d',
                    'defaultLabel' => 'الموقف الوظيفي',
                    'defaultTitle' => 'احصائية بحسب الموقف الوظيفي',
                    'headBg' => 'bg-[#5c467d]',
                    'rowBg' => 'bg-[#e4ddf0]',
                    'cellPad' => 'py-0.5 px-1',
                    'colW' => 'w-11',
                    'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                    'align' => 'items-stretch',
                    'chartBox' => 'w-full h-40 lg:h-auto lg:flex-1 lg:min-h-0 print:h-24',
                    'chartWrap' => '',
                    'chartCardCls' => 'bg-[#e7e6e6] p-1.5 border border-[#7f7f7f]',
                    'titleCls' => 'text-slate-700 mb-0.5',
                    'cardCls' => 'justify-center',
                    'tableWrapCls' => '',
                    'cellTextCls' => '',
                ],
            ],
            [
                [
                    'key' => 'payroll',
                    'canvas' => 'chart-payroll',
                    'chartType' => 'bar',
                    'chartColor' => '#c0504d',
                    'defaultLabel' => 'الحالة بكشف الراتب',
                    'defaultTitle' => 'احصائية بحسب الحالة ك راتب',
                    'headBg' => 'bg-[#4d6637]',
                    'rowBg' => 'bg-[#c8deb3]',
                    'cellPad' => 'py-0.5 px-1',
                    'colW' => 'w-11',
                    'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                    'align' => 'items-stretch',
                    'chartBox' => 'w-full h-44 lg:h-auto lg:flex-1 lg:min-h-0 print:h-36',
                    'chartWrap' => '',
                    'chartCardCls' => 'bg-[#c5e0b4] p-1.5 border border-[#7f7f7f]',
                    'titleCls' => 'text-slate-800 mb-0.5',
                    'cardCls' => 'justify-center',
                    'tableWrapCls' => '',
                    'cellTextCls' => '',
                ],
                [
                    'key' => 'qualifications',
                    'canvas' => 'chart-qualification',
                    'chartType' => 'bar',
                    'chartColor' => '#c0504d',
                    'defaultLabel' => 'المؤهل العلمي',
                    'defaultTitle' => 'احصائية بحسب المؤهل العلمي',
                    'headBg' => 'bg-[#6b582b]',
                    'rowBg' => 'bg-[#ded0ae]',
                    'cellPad' => 'py-0.5 px-1',
                    'colW' => 'w-11',
                    'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                    'align' => 'items-stretch',
                    'chartBox' => 'w-full h-44 lg:h-auto lg:flex-1 lg:min-h-0 print:h-36',
                    'chartWrap' => '',
                    'chartCardCls' => 'bg-[#ded0ae] p-1.5 border border-[#7f7f7f]',
                    'titleCls' => 'text-slate-800 mb-0.5',
                    'cardCls' => 'justify-center',
                    'tableWrapCls' => '',
                    'cellTextCls' => '',
                ],
            ],
            [
                [
                    'key' => 'academicStatus',
                    'canvas' => 'chart-academic',
                    'chartType' => 'bar',
                    'chartColor' => '#c0504d',
                    'defaultLabel' => 'الحالة شئون اكاديمية',
                    'defaultTitle' => 'احصائية بحسب الحالة ش اكاديمية',
                    'headBg' => 'bg-[#783636]',
                    'rowBg' => 'bg-[#f0d8d8]',
                    'cellPad' => 'py-0.5 px-1',
                    'colW' => 'w-10',
                    'textSize' => 'text-[11px] lg:text-[11px] print:text-[7pt]',
                    'align' => 'items-stretch',
                    'chartBox' => 'w-full h-56 lg:h-auto lg:flex-1 lg:min-h-0 print:min-h-[260px]',
                    'chartWrap' => '',
                    'chartCardCls' => 'bg-[#f2f2f2] p-1.5 border border-[#7f7f7f] sm:justify-between',
                    'titleCls' => 'text-slate-800 mb-0.5',
                    'cardCls' => 'lg:justify-between',
                    'tableWrapCls' => 'flex flex-col sm:justify-between sm:h-full print:h-full',
                    'cellTextCls' => 'text-[11px] lg:text-[11px] print:text-[6.5pt]',
                ],
            ],
        ];
    }
}
