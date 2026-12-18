<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Services\AiAnalyticsService;
use App\Services\AiDataQualityService;
use App\Services\AiDynamicQueryService;
use App\Services\AiExtendedAnalyticsService;
use App\Services\ArabicSearchService;
use App\Services\ReportMatrixService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * نقاط الجسر الموسعة للذكاء الاصطناعي (المقارنات، المصفوفات الرسمية، التنبؤ، القرارات، الجودة، وسير العمل).
 */
class AiExtendedBridgeController extends Controller
{
    public function __construct(
        protected ReportMatrixService $matrixService,
        protected AiDataQualityService $qualityService,
        protected AiAnalyticsService $analyticsService,
        protected AiExtendedAnalyticsService $extendedAnalytics,
        protected AiDynamicQueryService $dynamicQuery,
    ) {}

    private function aiUser(Request $request): AppUser
    {
        /** @var AppUser $user */
        $user = $request->attributes->get('ai_user');

        return $user;
    }

    public function compareUnits(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $unitA = trim((string) $request->query('unit_a', ''));
        $unitB = trim((string) $request->query('unit_b', ''));

        $summarizeUnit = function (string $name) use ($user): array {
            $unit = AiAnalyticsService::resolveUnitForUser($user, $name);
            if (! $unit) {
                return ['name' => $name, 'found' => false, 'total' => 0, 'academic' => 0, 'admin' => 0, 'phd' => 0];
            }
            $ids = AiAnalyticsService::collectUnitAndDescendantIds((string) $unit->organizational_unit_id);
            $emps = Employee::query()
                ->visibleTo($user)
                ->active()
                ->where(function ($q) use ($ids) {
                    $q->whereHas('currentUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids))
                        ->orWhereHas('latestUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids));
                })
                ->with(['academicStaff', 'administrativeStaff', 'hourlyContractor', 'appointmentQualLevel', 'qualifications.level'])
                ->get();

            $academic = $emps->filter(fn ($e) => $e->primaryCategory() === 'academic')->count();
            $admin = $emps->filter(fn ($e) => $e->primaryCategory() === 'administrative')->count();
            $phd = $emps->filter(function ($e): bool {
                $highest = $e->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first()?->level?->level_name_ar
                    ?? $e->appointmentQualLevel?->level_name_ar
                    ?? '';

                return str_contains((string) $highest, 'دكتوراه');
            })->count();

            return [
                'name' => $unit->unit_name_ar,
                'found' => true,
                'total' => $emps->count(),
                'academic' => $academic,
                'admin' => $admin,
                'phd' => $phd,
            ];
        };

        $a = $summarizeUnit($unitA);
        $b = $summarizeUnit($unitB);

        return response()->json([
            'ok' => true,
            'unit_a' => $a,
            'unit_b' => $b,
            'summary' => "مقارنة {$a['name']} ({$a['total']} موظف) مع {$b['name']} ({$b['total']} موظف).",
            'chart' => [
                'type' => 'grouped_bar',
                'title' => "مقارنة تفصيلية: {$a['name']} مقابل {$b['name']}",
                'labels' => ['الإجمالي', 'أكاديمي', 'إداري', 'دكتوراه'],
                'series' => [
                    ['name' => $a['name'], 'values' => [$a['total'], $a['academic'], $a['admin'], $a['phd']]],
                    ['name' => $b['name'], 'values' => [$b['total'], $b['academic'], $b['admin'], $b['phd']]],
                ],
            ],
            'table' => [
                'title' => 'جدول المقارنة',
                'columns' => ['الوحدة', 'الإجمالي', 'أكاديمي', 'إداري', 'دكتوراه'],
                'rows' => [
                    [$a['name'], $a['total'], $a['academic'], $a['admin'], $a['phd']],
                    [$b['name'], $b['total'], $b['academic'], $b['admin'], $b['phd']],
                ],
            ],
        ]);
    }

    public function countriesAndUniversitiesChart(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $qualFilter = trim((string) $request->query('qualification', ''));

        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with(['qualifications.university.country', 'qualifications.level'])
            ->get();

        $countries = [];
        $universities = [];
        foreach ($employees as $emp) {
            foreach ($emp->qualifications as $q) {
                $levelName = (string) ($q->level?->level_name_ar ?? '');
                if ($qualFilter !== '' && ! str_contains(ArabicSearchService::normalize($levelName), ArabicSearchService::normalize($qualFilter))) {
                    continue;
                }
                $cName = $q->country?->country_name_ar ?? 'غير محدد';
                $uName = $q->university?->university_name_ar ?? 'غير محدد';
                $countries[$cName] = ($countries[$cName] ?? 0) + 1;
                $universities[$uName] = ($universities[$uName] ?? 0) + 1;
            }
        }
        arsort($countries);
        arsort($universities);
        $topCountries = array_slice($countries, 0, 10, true);
        $topUnis = array_slice($universities, 0, 10, true);

        return response()->json([
            'ok' => true,
            'summary' => 'توزيع المؤهلات حسب بلد التخرج ('.count($countries).' دولة) والجامعات ('.count($universities).' جامعة).',
            'charts' => [
                [
                    'type' => 'bar',
                    'title' => 'توزيع المؤهلات حسب بلد التخرج',
                    'labels' => array_keys($topCountries),
                    'values' => array_values($topCountries),
                ],
                [
                    'type' => 'bar',
                    'title' => 'أبرز الجامعات المانحة للمؤهلات',
                    'labels' => array_keys($topUnis),
                    'values' => array_values($topUnis),
                ],
            ],
            'table' => [
                'title' => 'أكثر دول التخرج',
                'columns' => ['الدولة', 'عدد المؤهلات'],
                'rows' => array_map(fn ($k, $v) => [$k, $v], array_keys($topCountries), array_values($topCountries)),
            ],
        ]);
    }

    public function officialMatrix(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $code = strtolower(trim((string) $request->query('matrix_code', 'summary_star1')));

        $requiredPermission = match ($code) {
            'legal_star1' => 'decisions.view|reports.view',
            'archive_star1' => 'archive.view|reports.view',
            default => 'reports.view',
        };
        if (! $user->hasPermission($requiredPermission)) {
            return response()->json([
                'ok' => false,
                'message' => 'ليس لديك صلاحية عرض هذه المصفوفة الإحصائية.',
            ], 403);
        }

        $scopeIds = $user->accessibleUnitIds();
        $staffTypes = $user->effectiveStaffTypes();
        $domain = (string) ($user->data_domain ?? 'all');
        $selfEmployeeId = $user->isSelfOnly() ? ($user->employee_id ?: '00000000-0000-0000-0000-000000000000') : null;
        $canViewConfidential = $user->canViewConfidentialDocuments();
        $viewerEmployeeId = $user->employee_id;

        $data = match ($code) {
            'eh1' => $this->matrixService->getMatrixEh1($scopeIds, $staffTypes, $domain),
            'eh2' => $this->matrixService->getMatrixEh2($scopeIds, $staffTypes, $domain),
            'eh3' => $this->matrixService->getMatrixEh3($scopeIds, $staffTypes, $domain),
            'eh4' => $this->matrixService->getMatrixEh4($scopeIds, $staffTypes, $domain),
            'eh5' => $this->matrixService->getMatrixEh5($scopeIds, $staffTypes, $domain),
            'eh6' => $this->matrixService->getMatrixEh6($scopeIds, $staffTypes, $domain),
            'eh7' => $this->matrixService->getMatrixEh7($scopeIds, $staffTypes, $domain),
            'eh8' => $this->matrixService->getMatrixEh8($scopeIds, $staffTypes, $domain),
            'eh9' => $this->matrixService->getMatrixEh9($scopeIds, $staffTypes, $domain),
            'legal_star1' => $this->matrixService->getLegalAffairsStar1(null, $scopeIds, $staffTypes, $domain, $canViewConfidential, $viewerEmployeeId),
            'archive_star1' => $this->matrixService->getArchiveOfficerStar1(null, $scopeIds, $staffTypes, $domain, $canViewConfidential, $viewerEmployeeId),
            default => $this->matrixService->getSummaryStar1(null, $scopeIds, $staffTypes, $domain, $selfEmployeeId),
        };

        $payload = [
            'ok' => true,
            'matrix_code' => $code,
            'summary' => "تم استخراج المصفوفة الإحصائية الرسمية ({$code}) بنجاح.",
            'data' => $data,
        ];

        if (isset($data['faculties'], $data['columns'], $data['matrix']) && is_array($data['faculties'])) {
            $cols = array_merge([$data['rowHeader'] ?? 'الجهة'], $data['columns'], ['الإجمالي']);
            $rows = [];
            foreach ($data['faculties'] as $fac) {
                $row = [$fac];
                foreach ($data['columns'] as $col) {
                    $row[] = $data['matrix'][$fac][$col] ?? 0;
                }
                $row[] = $data['rowTotals'][$fac] ?? 0;
                $rows[] = $row;
            }
            $payload['table'] = [
                'title' => $data['title'] ?? "المصفوفة الرسمية ({$code})",
                'columns' => $cols,
                'rows' => $rows,
            ];
            if (! empty($data['chartLabels']) && ! empty($data['chartDatasets'])) {
                $payload['chart'] = [
                    'type' => 'bar',
                    'title' => $data['title'] ?? "المصفوفة الرسمية ({$code})",
                    'labels' => $data['chartLabels'],
                    'datasets' => $data['chartDatasets'],
                ];
            }
        }

        return response()->json($payload);
    }

    public function simulateRetirement(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $ageThreshold = min(80, max(45, (int) $request->query('age_threshold', 60)));
        $unitName = trim((string) $request->query('unit_name', ''));

        $query = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit']);

        if ($unitName !== '') {
            if ($unit = AiAnalyticsService::resolveUnitForUser($user, $unitName)) {
                $ids = AiAnalyticsService::collectUnitAndDescendantIds((string) $unit->organizational_unit_id);
                $query->where(function ($q) use ($ids) {
                    $q->whereHas('currentUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids))
                        ->orWhereHas('latestUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids));
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $emps = $query->get();
        $total = $emps->count();
        $impacted = $emps->filter(fn ($e) => $e->date_of_birth && $e->date_of_birth->age >= $ageThreshold);
        $impactedCount = $impacted->count();
        $remaining = max(0, $total - $impactedCount);
        $pct = $total > 0 ? round(($impactedCount / $total) * 100, 1) : 0;

        return response()->json([
            'ok' => true,
            'total' => $total,
            'impacted' => $impactedCount,
            'remaining' => $remaining,
            'gap_percentage' => $pct,
            'summary' => "محاكاة تقاعد من بلغوا {$ageThreshold} سنة فأكثر: سيتقاعد {$impactedCount} من أصل {$total} ({$pct}%).",
            'chart' => [
                'type' => 'doughnut',
                'title' => "أثر تقاعد سن {$ageThreshold}+ ({$pct}%)",
                'labels' => ['المتقاعدون وفق السيناريو', 'المتبقون على رأس العمل'],
                'values' => [$impactedCount, $remaining],
            ],
            'table' => [
                'title' => "المشمولون بسيناريو التقاعد ({$ageThreshold}+)",
                'columns' => ['الاسم', 'الوحدة', 'العمر'],
                'rows' => $impacted->take(20)->map(fn ($e) => [
                    $e->full_name_ar,
                    $e->current_unit?->unit_name_ar ?? 'غير محدد',
                    (string) ($e->date_of_birth?->age ?? '-'),
                ])->values()->all(),
            ],
        ]);
    }

    public function departmentStaffingGaps(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $years = min(10, max(1, (int) $request->query('years', 5)));
        $cutoffAge = 60 - $years;

        $emps = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit'])
            ->get();

        $byUnit = [];
        foreach ($emps as $e) {
            $unit = $e->current_unit?->unit_name_ar ?? 'غير محدد';
            if (! isset($byUnit[$unit])) {
                $byUnit[$unit] = ['total' => 0, 'at_risk' => 0];
            }
            $byUnit[$unit]['total']++;
            if ($e->date_of_birth && $e->date_of_birth->age >= $cutoffAge) {
                $byUnit[$unit]['at_risk']++;
            }
        }

        $rows = [];
        $labels = [];
        $values = [];
        foreach ($byUnit as $uName => $stats) {
            $pct = $stats['total'] > 0 ? round(($stats['at_risk'] / $stats['total']) * 100, 1) : 0;
            $risk = $pct >= 35 ? 'مرتفعة' : ($pct >= 15 ? 'متوسطة' : 'منخفضة');
            $rows[] = [$uName, $stats['total'], $stats['at_risk'], "{$pct}%", $risk];
            if (count($labels) < 10) {
                $labels[] = $uName;
                $values[] = $stats['at_risk'];
            }
        }

        return response()->json([
            'ok' => true,
            'summary' => "تحليل فجوات الكوادر المتوقعة خلال {$years} سنوات عبر ".count($byUnit).' وحدة تنظيمية.',
            'chart' => [
                'type' => 'bar',
                'title' => "الكوادر المعرضة للتقاعد خلال {$years} سنوات",
                'labels' => $labels,
                'values' => $values,
            ],
            'table' => [
                'title' => 'تقييم مخاطر الفجوات حسب الوحدة',
                'columns' => ['الوحدة', 'الإجمالي', 'المتوقع تقاعدهم', 'النسبة', 'درجة الخطورة'],
                'rows' => $rows,
            ],
        ]);
    }

    public function searchDecisions(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $term = trim((string) $request->query('query', ''));
        $year = $request->query('year') !== null ? (int) $request->query('year') : null;

        $accessibleEmpIds = Employee::query()->visibleTo($user)->approvedOnly()->select('employee_id');

        $query = EmployeeDecision::query()
            ->whereHas('employees', fn ($em) => $em->whereIn('employees.employee_id', $accessibleEmpIds))
            ->with(['type', 'employees' => fn ($em) => $em->visibleTo($user)->approvedOnly()]);

        if ($year) {
            $query->whereYear('issue_date', $year);
        }
        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                ArabicSearchService::whereIdentifierMatch($q, 'decision_number', $term, 'where');
                ArabicSearchService::whereNormalizedMatch($q, 'statement', $term, true, 'or');
                $q->orWhereHas('type', fn ($dt) => ArabicSearchService::whereNormalizedMatch($dt, 'type_name_ar', $term, true, 'where'));
            });
        }

        $total = (clone $query)->count();
        $items = $query->orderByDesc('issue_date')->limit(15)->get();

        return response()->json([
            'ok' => true,
            'total_matched' => $total,
            'summary' => "تم العثور على {$total} قراراً إدارياً مطابقاً.",
            'table' => [
                'title' => "القرارات الإدارية ({$total})",
                'columns' => ['رقم القرار', 'النوع', 'تاريخ الإصدار', 'تاريخ الانتهاء', 'الموظف'],
                'rows' => $items->map(fn ($d) => [
                    $d->decision_number ?? '-',
                    $d->type?->type_name_ar ?? '-',
                    $d->issue_date?->format('Y-m-d') ?? '-',
                    $d->effective_end_date?->format('Y-m-d') ?? '-',
                    $d->employees->pluck('full_name_ar')->filter()->implode('، ') ?: '-',
                ])->values()->all(),
            ],
        ]);
    }

    public function expiringContractsAndDecisions(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $days = min(365, max(7, (int) $request->query('days', 60)));
        $threshold = now()->addDays($days)->toDateString();

        $accessibleEmpIds = Employee::query()->visibleTo($user)->approvedOnly()->select('employee_id');

        $contracts = ContractorContract::query()
            ->whereIn('employee_id', $accessibleEmpIds)
            ->whereNotNull('contract_end_date')
            ->whereDate('contract_end_date', '<=', $threshold)
            ->whereNotExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('contractor_contracts as newer')
                    ->whereColumn('newer.employee_id', 'contractor_contracts.employee_id')
                    ->whereColumn('newer.contract_start_date', '>', 'contractor_contracts.contract_start_date');
            })
            ->with('employee')
            ->orderBy('contract_end_date')
            ->limit(15)
            ->get();

        $decisions = EmployeeDecision::query()
            ->where('is_valid', true)
            ->whereHas('employees', fn ($em) => $em->whereIn('employees.employee_id', $accessibleEmpIds))
            ->whereNotNull('effective_end_date')
            ->whereDate('effective_end_date', '<=', $threshold)
            ->with(['employees' => fn ($em) => $em->visibleTo($user)->approvedOnly(), 'type'])
            ->orderBy('effective_end_date')
            ->limit(15)
            ->get();

        $rows = [];
        foreach ($contracts as $c) {
            $rows[] = ['عقد متعاقد', $c->employee?->full_name_ar ?? '-', $c->contract_end_date?->format('Y-m-d') ?? '-'];
        }
        foreach ($decisions as $d) {
            $rows[] = [$d->type?->type_name_ar ?? 'قرار إداري', $d->employees->pluck('full_name_ar')->filter()->implode('، ') ?: '-', $d->effective_end_date?->format('Y-m-d') ?? '-'];
        }

        return response()->json([
            'ok' => true,
            'expiring_contracts' => $contracts->count(),
            'expiring_decisions' => $decisions->count(),
            'summary' => "خلال {$days} يوماً: {$contracts->count()} عقداً و {$decisions->count()} قراراً منتهياً أو قريباً من الانتهاء.",
            'table' => [
                'title' => "العقود والقرارات المنتهية/القريبة ({$days} يوماً)",
                'columns' => ['النوع', 'الموظف', 'تاريخ الانتهاء'],
                'rows' => $rows,
            ],
        ]);
    }

    public function executiveDiagnostic(Request $request): JsonResponse
    {
        return response()->json($this->analyticsService->executiveDiagnostic($this->aiUser($request)));
    }

    public function archiveCompleteness(Request $request): JsonResponse
    {
        return response()->json($this->analyticsService->archiveComplianceReport($this->aiUser($request)));
    }

    public function scanDataQuality(Request $request): JsonResponse
    {
        $severity = trim((string) $request->query('severity', ''));

        return response()->json(
            $this->qualityService->scan($this->aiUser($request), $severity !== '' ? $severity : null)
        );
    }

    public function findInconsistentNaming(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! $user->hasPermission('master_data.view')) {
            return response()->json([
                'ok' => false,
                'message' => 'ليس لديك صلاحية فحص البيانات المرجعية.',
            ], 403);
        }

        return response()->json($this->qualityService->findNamingInconsistencies());
    }

    public function pendingChangeRequests(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! $user->hasPermission('change_requests.view')) {
            return response()->json([
                'ok' => false,
                'message' => 'ليس لديك صلاحية عرض طلبات التعديل.',
            ], 403);
        }

        $requests = ChangeRequest::query()
            ->visibleTo($user)
            ->whereIn('status', ['pending', 'in_review'])
            ->with('employee')
            ->orderByDesc('submitted_at')
            ->limit(20)
            ->get();

        return response()->json([
            'ok' => true,
            'count' => $requests->count(),
            'summary' => 'عدد طلبات التعديل المعلقة أو قيد المراجعة ضمن نطاقك: '.$requests->count().'.',
            'table' => [
                'title' => 'طلبات التعديل المعلقة',
                'columns' => ['الموظف', 'النوع', 'الحالة', 'تاريخ التقديم'],
                'rows' => $requests->map(fn ($r) => [
                    $r->employee?->full_name_ar ?? '-',
                    $r->request_type ?? '-',
                    $r->status ?? '-',
                    $r->submitted_at?->format('Y-m-d') ?? '-',
                ])->values()->all(),
            ],
        ]);
    }

    public function hiringTimeline(Request $request): JsonResponse
    {
        return response()->json($this->extendedAnalytics->hiringTimeline($this->aiUser($request)));
    }

    public function unitCompositionStacked(Request $request): JsonResponse
    {
        return response()->json($this->extendedAnalytics->unitCompositionStacked($this->aiUser($request)));
    }

    public function contractWages(Request $request): JsonResponse
    {
        return response()->json($this->extendedAnalytics->contractWageAnalytics($this->aiUser($request)));
    }

    public function expertMatch(Request $request): JsonResponse
    {
        $topic = trim((string) $request->query('topic', ''));

        return response()->json($this->extendedAnalytics->expertMatcher($this->aiUser($request), $topic));
    }

    public function promotionEligibility(Request $request): JsonResponse
    {
        $minYears = min(20, max(1, (int) $request->query('min_years', 4)));

        return response()->json($this->extendedAnalytics->promotionEligibility($this->aiUser($request), $minYears));
    }

    public function auditSummary(Request $request): JsonResponse
    {
        $days = min(60, max(1, (int) $request->query('days', 14)));

        return response()->json($this->extendedAnalytics->auditActivitySummary($this->aiUser($request), $days));
    }

    public function employeeTimeline(Request $request): JsonResponse
    {
        $identifier = trim((string) $request->query('identifier', ''));

        return response()->json($this->extendedAnalytics->employeeCareerTimeline($this->aiUser($request), $identifier));
    }

    public function successors(Request $request): JsonResponse
    {
        $identifier = trim((string) $request->query('identifier', ''));

        return response()->json($this->extendedAnalytics->successorCandidates($this->aiUser($request), $identifier));
    }

    public function crossTab(Request $request): JsonResponse
    {
        return response()->json($this->dynamicQuery->executeCrossTab($this->aiUser($request), $request->query()));
    }
}
