<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\OrganizationalUnit;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\ReferenceCacheService;
use App\Services\XlsxSpreadsheetService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DecisionController extends Controller
{
    /**
     * سجل القرارات الإدارية المقيد بالنطاق الهرمي وبصفة ساري (0/1).
     */
    public function index(Request $request)
    {
        $user = AppUser::current($request);

        $decisionsQuery = EmployeeDecision::with(['employee', 'employees', 'type', 'documents.currentVersion'])
            ->visibleTo($user);

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $decisionsQuery->where(function ($q) use ($s) {
                ArabicSearchService::whereIdentifierMatch($q, 'decision_number', $s, 'where');
                ArabicSearchService::whereIdentifierMatch($q, 'annual_number', $s, 'or');
                ArabicSearchService::whereNormalizedMatch($q, 'statement', $s, true, 'or');
                ArabicSearchService::whereNormalizedMatch($q, 'notes', $s, true, 'or');
                $q->orWhereHas('employee', fn ($eq) => $eq->search($s, false))
                    ->orWhereHas('employees', fn ($eq) => $eq->search($s, false));
            });
        }

        if ($request->filled('type_id')) {
            $decisionsQuery->where('decision_type_id', $request->input('type_id'));
        }

        if ($request->filled('decision_year') && is_numeric($request->input('decision_year'))) {
            $decisionsQuery->where('decision_year', (int) $request->input('decision_year'));
        }

        if ($request->filled('is_valid') && in_array($request->input('is_valid'), ['0', '1'], true)) {
            $decisionsQuery->where('is_valid', $request->input('is_valid') === '1');
        }

        $decisions = $decisionsQuery->orderByDesc('issue_date')->paginate(15)->withQueryString();

        $decisionTypes = ReferenceCacheService::decisionTypes();

        $currentYear = (int) date('Y');
        $availableYears = EmployeeDecision::whereNotNull('decision_year')
            ->distinct()
            ->orderByDesc('decision_year')
            ->pluck('decision_year')
            ->push($currentYear)
            ->unique()
            ->sortDesc()
            ->values();

        $suggestedAnnualNumber = EmployeeDecision::generateNextNumber($currentYear)['decision_number'];

        return view('decisions.index', compact(
            'decisions',
            'decisionTypes',
            'availableYears',
            'suggestedAnnualNumber'
        ));
    }

    /**
     * واجهة مستقلة لإصدار قرار إداري رسمي.
     */
    public function create(Request $request)
    {
        $decisionTypes = ReferenceCacheService::decisionTypes();
        $suggestedAnnualNumber = EmployeeDecision::generateNextNumber((int) date('Y'))['decision_number'];

        return view('decisions.create', compact(
            'decisionTypes',
            'suggestedAnnualNumber'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required_without:employee_ids|nullable|uuid|exists:employees,employee_id',
            'employee_ids' => 'nullable|array|min:1',
            'employee_ids.*' => 'uuid|exists:employees,employee_id',
            'decision_type_id' => 'required|exists:decision_types,decision_type_id',
            'decision_number' => 'nullable|string|max:100',
            'annual_number' => 'nullable|string|max:60',
            'decision_year' => 'nullable|integer|min:1950|max:2100',
            'issue_date' => 'required|date',
            'effective_start_date' => 'required|date',
            'effective_end_date' => 'nullable|date|after_or_equal:effective_start_date',
            'is_valid' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'statement' => 'nullable|string',
            'existing_document_id' => 'nullable|exists:documents,document_id',
            'decision_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ]);

        $memberIds = collect($validated['employee_ids'] ?? [])
            ->when(! empty($validated['employee_id']), fn ($c) => $c->prepend($validated['employee_id']))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $members = Employee::whereIn('employee_id', $memberIds)->get();
        foreach ($members as $member) {
            $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بإصدار قرار إداري لكادر خارج نطاق وحدتك الإدارية.');
        }
        $employee = $members->first();

        $decType = DecisionType::find($validated['decision_type_id']);
        if ($decType && $decType->requires_end_date && empty($validated['effective_end_date'])) {
            return back()->withInput()->withErrors([
                'effective_end_date' => 'هذا النوع من القرارات الإدارية يتطلب تحديد تاريخ انتهاء.',
            ]);
        }

        $generated = EmployeeDecision::resolveNumbering(
            $validated['decision_number'] ?? null,
            $validated['annual_number'] ?? null,
            isset($validated['decision_year']) ? (int) $validated['decision_year'] : null,
            $validated['issue_date'] ?? null
        );

        $decision = EmployeeDecision::create([
            'employee_id' => $employee?->employee_id,
            'decision_type_id' => $validated['decision_type_id'],
            'decision_number' => $generated['decision_number'],
            'annual_number' => $generated['annual_number'],
            'decision_year' => $generated['decision_year'],
            'issue_date' => $validated['issue_date'],
            'effective_start_date' => $validated['effective_start_date'],
            'effective_end_date' => $validated['effective_end_date'] ?? null,
            'is_valid' => $request->has('is_valid') ? $request->boolean('is_valid') : true,
            'notes' => $validated['notes'] ?? null,
            'statement' => $validated['statement'] ?? null,
            'created_at' => now(),
        ]);

        $decision->employees()->sync($memberIds);

        if (! empty($validated['existing_document_id']) && $employee) {
            Document::where('document_id', $validated['existing_document_id'])
                ->whereIn('employee_id', $memberIds)
                ->update([
                    'decision_id' => $decision->decision_id,
                    'auto_link_number' => $decision->decision_number,
                ]);
        }

        if ($request->hasFile('decision_file')) {
            DocumentStorageService::storeDecisionDocument($decision, $request->file('decision_file'));
        }

        AuditLogService::log('DECISION_CREATE', 'employee_decisions', $decision->decision_id, null, [
            'decision_number' => $decision->decision_number,
            'employee_id' => $decision->employee_id,
            'is_valid' => $decision->is_valid,
        ]);

        StaffConstants::clearStatsCache();

        if ($request->input('redirect_to') === 'employee') {
            return redirect()->route('employees.show', ['id' => $decision->employee_id, 'tab' => 'decisions'])
                ->with('success', 'تم توثيق وإصدار القرار الإداري في السجل بنجاح.');
        }

        return redirect()->route('decisions.index')
            ->with('success', 'تم توثيق وإصدار القرار الإداري في السجل بنجاح.');
    }

    public function update(Request $request, $id)
    {
        $decision = EmployeeDecision::with(['employee', 'employees'])->findOrFail($id);
        $existingMembers = $decision->employees->when(
            $decision->employee,
            fn ($c) => $c->push($decision->employee)
        )->unique('employee_id');

        foreach ($existingMembers as $member) {
            $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بتعديل قرار يخص كادراً خارج نطاق وحدتك الإدارية.');
        }

        $validated = $request->validate([
            'decision_type_id' => 'required|exists:decision_types,decision_type_id',
            'decision_number' => 'nullable|string|max:100',
            'annual_number' => 'nullable|string|max:60',
            'decision_year' => 'nullable|integer|min:1950|max:2100',
            'issue_date' => 'required|date',
            'effective_start_date' => 'required|date',
            'effective_end_date' => 'nullable|date|after_or_equal:effective_start_date',
            'is_valid' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'statement' => 'nullable|string',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'uuid|exists:employees,employee_id',
            'existing_document_id' => 'nullable|exists:documents,document_id',
            'decision_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ]);

        $decType = DecisionType::find($validated['decision_type_id']);
        if ($decType && $decType->requires_end_date && empty($validated['effective_end_date'])) {
            return back()->withInput()->withErrors([
                'effective_end_date' => 'هذا النوع من القرارات الإدارية يتطلب تحديد تاريخ انتهاء.',
            ]);
        }

        $decision->update([
            'decision_type_id' => $validated['decision_type_id'],
            'issue_date' => $validated['issue_date'],
            'effective_start_date' => $validated['effective_start_date'],
            'effective_end_date' => $validated['effective_end_date'] ?? null,
            'is_valid' => $request->boolean('is_valid', false),
            'notes' => $validated['notes'] ?? null,
            'statement' => $validated['statement'] ?? null,
        ]);

        $memberIds = $existingMembers->pluck('employee_id')->all();
        if (! empty($validated['employee_ids'])) {
            $members = Employee::whereIn('employee_id', $validated['employee_ids'])->get();
            foreach ($members as $member) {
                $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بربط قرار بكادر خارج نطاق وحدتك الإدارية.');
            }
            $decision->employees()->sync($validated['employee_ids']);
            $memberIds = $validated['employee_ids'];
        }

        if (! empty($validated['existing_document_id']) && ! empty($memberIds)) {
            Document::where('document_id', $validated['existing_document_id'])
                ->whereIn('employee_id', $memberIds)
                ->update([
                    'decision_id' => $decision->decision_id,
                    'auto_link_number' => $decision->decision_number,
                ]);
        }

        if ($request->hasFile('decision_file')) {
            DocumentStorageService::storeDecisionDocument($decision, $request->file('decision_file'));
        }

        AuditLogService::log('DECISION_UPDATE', 'employee_decisions', $decision->decision_id, null, [
            'decision_number' => $decision->decision_number,
            'is_valid' => $decision->is_valid,
        ]);

        StaffConstants::clearStatsCache();

        if ($request->input('redirect_to') === 'employee' && $decision->employee_id) {
            return redirect()->route('employees.show', ['id' => $decision->employee_id, 'tab' => 'decisions'])
                ->with('success', 'تم تعديل وتحديث القرار الإداري بنجاح.');
        }

        return redirect()->route('decisions.index')
            ->with('success', 'تم تعديل وتحديث القرار الإداري بنجاح.');
    }

    public function destroy(Request $request, $id)
    {
        $decision = EmployeeDecision::with(['employee', 'employees'])->findOrFail($id);
        $members = $decision->employees->when(
            $decision->employee,
            fn ($c) => $c->push($decision->employee)
        )->unique('employee_id');

        foreach ($members as $member) {
            $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بحذف قرار يخص كادراً خارج نطاق وحدتك الإدارية.');
        }

        $empId = $decision->employee_id;

        AuditLogService::log('DECISION_DELETE', 'employee_decisions', $decision->decision_id, [
            'decision_number' => $decision->decision_number,
            'employee_id' => $empId,
        ], null);

        $decision->delete();
        StaffConstants::clearStatsCache();

        if ($request->input('redirect_to') === 'employee' && $empId) {
            return redirect()->route('employees.show', ['id' => $empId, 'tab' => 'decisions'])
                ->with('success', 'تم حذف القرار الإداري بنجاح.');
        }

        return redirect()->route('decisions.index')
            ->with('success', 'تم حذف القرار الإداري بنجاح.');
    }

    /**
     * تقرير القرارات الإدارية حسب السنة والنوع مع تصدير Excel/CSV
     */
    public function report(Request $request)
    {
        $user = AppUser::current($request);

        $query = EmployeeDecision::with(['employee', 'employees', 'type'])
            ->visibleTo($user);

        if ($request->filled('decision_year') && is_numeric($request->input('decision_year'))) {
            $query->where('decision_year', (int) $request->input('decision_year'));
        }

        if ($request->filled('type_id')) {
            $query->where('decision_type_id', $request->input('type_id'));
        }

        if ($request->filled('is_valid') && in_array($request->input('is_valid'), ['0', '1'], true)) {
            $query->where('is_valid', $request->input('is_valid') === '1');
        }

        $decisions = $query->orderByDesc('issue_date')->get();

        // ملخص إحصائي: عدد القرارات لكل سنة
        $byYear = EmployeeDecision::visibleTo($user)
            ->selectRaw('decision_year, COUNT(*) as cnt')
            ->whereNotNull('decision_year')
            ->groupBy('decision_year')
            ->orderByDesc('decision_year')
            ->get();

        // ملخص إحصائي: عدد القرارات لكل نوع
        $byType = EmployeeDecision::visibleTo($user)
            ->selectRaw('decision_type_id, COUNT(*) as cnt')
            ->groupBy('decision_type_id')
            ->with('type')
            ->get();

        $decisionTypes = ReferenceCacheService::decisionTypes();
        $availableYears = EmployeeDecision::visibleTo($user)
            ->whereNotNull('decision_year')
            ->distinct()
            ->orderByDesc('decision_year')
            ->pluck('decision_year');

        // تصدير Excel/CSV
        if ($request->filled('format')) {
            $headerRow = ['م', 'رقم القرار', 'الرقم السنوي', 'السنة', 'النوع', 'الكادر المعني', 'تاريخ الإصدار', 'تاريخ البدء', 'تاريخ الانتهاء', 'الحالة', 'البيان'];
            $rows = [];
            foreach ($decisions as $idx => $dec) {
                $memberNames = $dec->employees->pluck('full_name_ar')->implode(' / ');
                if (empty($memberNames)) {
                    $memberNames = $dec->employee?->full_name_ar ?? '—';
                }
                $rows[] = [
                    $idx + 1,
                    $dec->decision_number ?? '—',
                    $dec->annual_number ?? '—',
                    $dec->decision_year ?? '—',
                    $dec->type?->type_name_ar ?? '—',
                    $memberNames,
                    $dec->issue_date?->format('Y-m-d') ?? '—',
                    $dec->effective_start_date?->format('Y-m-d') ?? '—',
                    $dec->effective_end_date?->format('Y-m-d') ?? '—',
                    $dec->is_valid ? 'سارٍ' : 'غير سارٍ',
                    $dec->statement ?? $dec->notes ?? '—',
                ];
            }

            $stamp = now()->format('Ymd_His');
            $spreadsheet = app(XlsxSpreadsheetService::class);
            if (strtolower((string) $request->input('format')) === 'xlsx') {
                return $spreadsheet->downloadXlsx("decisions_report_{$stamp}.xlsx", $headerRow, $rows, 'تقرير القرارات الإدارية');
            }

            return $spreadsheet->streamCsv("decisions_report_{$stamp}.csv", $headerRow, $rows);
        }

        return view('decisions.report', compact(
            'decisions',
            'byYear',
            'byType',
            'decisionTypes',
            'availableYears'
        ));
    }

    /**
     * تقرير المتعاقدين بالساعة: نشط / منتهٍ / قادم مع تصدير Excel/CSV وملخص المستحقات
     */
    public function contractorsReport(Request $request)
    {
        $user = AppUser::current($request);
        $scopeUnitIds = ($user && ! $user->isSuperAdmin() && ! $user->isUniversityAdmin())
            ? $user->accessibleUnitIds()
            : null;

        $faculties = OrganizationalUnit::topBranch()
            ->where('is_active', true)
            ->when($scopeUnitIds !== null, function ($q) use ($scopeUnitIds) {
                if (empty($scopeUnitIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->where(function ($sub) use ($scopeUnitIds) {
                        $sub->whereIn('organizational_unit_id', $scopeUnitIds)
                            ->orWhereHas('children', fn ($c) => $c->whereIn('organizational_unit_id', $scopeUnitIds));
                    });
                }
            })
            ->orderBy('unit_name_ar')
            ->get();

        $baseQuery = ContractorContract::with([
            'employee.hourlyContractor',
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'employee.latestUnitAssignment.organizationalUnit.parent',
        ])->whereHas('employee', fn ($q) => $q->visibleTo($user)->where('is_active_record', true));

        $query = clone $baseQuery;

        if ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all') {
            $facultyIds = OrganizationalUnit::selfAndDescendantIds((string) $request->input('faculty_id'));
            $query->whereHas('employee.unitAssignments', function ($u) use ($facultyIds) {
                $u->where('is_primary_unit', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                    ->whereIn('organizational_unit_id', $facultyIds);
            });
        }

        if ($request->filled('job_classification') && $request->input('job_classification') !== 'all') {
            $cls = $request->input('job_classification');
            $query->whereHas('employee.hourlyContractor', fn ($hc) => $hc->where('job_classification', $cls));
        }

        if ($request->filled('wage_system') && $request->input('wage_system') !== 'all') {
            $ws = $request->input('wage_system');
            if ($ws === 'monthly') {
                $query->whereIn('wage_system', ['monthly', 'شهري', 'أجر شهري']);
            } elseif ($ws === 'hourly') {
                $query->whereIn('wage_system', ['hourly', 'ساعة', 'بالساعة']);
            }
        }

        if ($request->filled('approval_status') && $request->input('approval_status') !== 'all') {
            $query->whereHas('employee', fn ($e) => $e->where('approval_status', $request->input('approval_status')));
        }

        if ($request->filled('contract_year') && is_numeric($request->input('contract_year'))) {
            $yr = (int) $request->input('contract_year');
            $query->whereYear('contract_start_date', $yr);
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($s, $op) {
                $q->where('contract_number', $op, ArabicSearchService::likePattern($s))
                    ->orWhereHas('employee', fn ($eq) => $eq->search($s, false));
            });
        }

        $statusFilter = $request->input('contract_status', 'all');
        $today = now()->toDateString();

        if ($statusFilter === 'active') {
            $query->where('contract_start_date', '<=', $today)
                ->where(fn ($q) => $q->whereNull('contract_end_date')->orWhere('contract_end_date', '>=', $today));
        } elseif ($statusFilter === 'expired') {
            $query->whereNotNull('contract_end_date')->where('contract_end_date', '<', $today);
        } elseif ($statusFilter === 'upcoming') {
            $query->where('contract_start_date', '>', $today);
        } elseif ($statusFilter === 'expiring_soon') {
            $threshold = now()->addDays(30)->toDateString();
            $query->where('contract_start_date', '<=', $today)
                ->whereNotNull('contract_end_date')
                ->where('contract_end_date', '>=', $today)
                ->where('contract_end_date', '<=', $threshold);
        }

        $contracts = $query->orderBy('contract_end_date')->get();

        // ملخص إحصائي ومالي عبر تجميع SQL مباشر بدون تحميل كل العقود في الذاكرة
        $thresholdDate = now()->addDays(30)->toDateString();
        $aggRow = ContractorContract::query()
            ->join('employees as e', 'e.employee_id', '=', 'contractor_contracts.employee_id')
            ->whereHas('employee', fn ($q) => $q->visibleTo($user)->where('is_active_record', true))
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN (contract_start_date IS NULL OR contract_start_date <= ?) AND (contract_end_date IS NULL OR contract_end_date >= ?) THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN contract_end_date IS NOT NULL AND contract_end_date < ? THEN 1 ELSE 0 END) as expired_count,
                SUM(CASE WHEN contract_start_date IS NOT NULL AND contract_start_date > ? AND (contract_end_date IS NULL OR contract_end_date >= ?) THEN 1 ELSE 0 END) as upcoming_count,
                SUM(CASE WHEN (contract_start_date IS NULL OR contract_start_date <= ?) AND contract_end_date IS NOT NULL AND contract_end_date >= ? AND contract_end_date <= ? THEN 1 ELSE 0 END) as expiring_soon_count,
                SUM(CASE WHEN COALESCE(e.approval_status, 'approved') <> 'approved' THEN 1 ELSE 0 END) as pending_approval_count,
                SUM(CASE WHEN (contract_start_date IS NULL OR contract_start_date <= ?) AND (contract_end_date IS NULL OR contract_end_date >= ?) AND LOWER(TRIM(COALESCE(wage_system, ''))) IN ('monthly', 'شهري', 'أجر شهري') AND approved_wage IS NOT NULL THEN approved_wage ELSE 0 END) as active_monthly_due,
                SUM(CASE WHEN (contract_start_date IS NULL OR contract_start_date <= ?) AND (contract_end_date IS NULL OR contract_end_date >= ?) AND LOWER(TRIM(COALESCE(wage_system, ''))) IN ('hourly', 'ساعة', 'بالساعة') AND approved_wage IS NOT NULL AND weekly_hours IS NOT NULL AND weekly_hours > 0 THEN approved_wage * weekly_hours * 4 ELSE 0 END) as active_hourly_due
            ", [
                $today, $today,
                $today,
                $today, $today,
                $today, $today, $thresholdDate,
                $today, $today,
                $today, $today,
            ])
            ->first();

        $summary = [
            'total' => (int) ($aggRow->total_count ?? 0),
            'active' => (int) ($aggRow->active_count ?? 0),
            'expired' => (int) ($aggRow->expired_count ?? 0),
            'upcoming' => (int) ($aggRow->upcoming_count ?? 0),
            'expiring_soon' => (int) ($aggRow->expiring_soon_count ?? 0),
            'pending_approval' => (int) ($aggRow->pending_approval_count ?? 0),
        ];

        $activeMonthlyDue = round((float) ($aggRow->active_monthly_due ?? 0), 2);
        $activeHourlyDue = round((float) ($aggRow->active_hourly_due ?? 0), 2);
        $financialSummary = [
            'displayed_estimated_due' => round((float) $contracts->sum(fn ($c) => $c->estimated_monthly_due ?? 0), 2),
            'active_monthly_due' => $activeMonthlyDue,
            'active_hourly_due' => $activeHourlyDue,
            'active_total_due' => round($activeMonthlyDue + $activeHourlyDue, 2),
        ];

        $yearExpr = match (DB::getDriverName()) {
            'pgsql' => 'EXTRACT(YEAR FROM contract_start_date)::int',
            'sqlite' => "CAST(strftime('%Y', contract_start_date) AS INTEGER)",
            default => 'YEAR(contract_start_date)',
        };
        $availableYears = ContractorContract::query()
            ->whereNotNull('contract_start_date')
            ->whereHas('employee', fn ($q) => $q->visibleTo($user)->where('is_active_record', true))
            ->selectRaw("{$yearExpr} as contract_year")
            ->groupByRaw($yearExpr)
            ->orderByDesc('contract_year')
            ->pluck('contract_year')
            ->filter()
            ->values();

        // تصدير Excel/CSV
        if ($request->filled('format')) {
            $headerRow = [
                'م',
                'رقم العقد',
                'اسم المتعاقد',
                'تصنيف الوظيفة',
                'تاريخ التعاقد الأول',
                'حالة الاعتماد',
                'الكلية / المركز',
                'القسم',
                'نظام الأجر',
                'الأجر المعتمد',
                'ساعات/أسبوع',
                'المستحق الشهري التقديري',
                'تاريخ البداية',
                'تاريخ الانتهاء',
                'حالة العقد',
            ];
            $rows = [];
            foreach ($contracts as $idx => $con) {
                $emp = $con->employee;
                $ou = $emp?->current_unit;
                $faculty = $ou?->parent ?? $ou;
                $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
                $estDue = $con->estimated_monthly_due;
                $rows[] = [
                    $idx + 1,
                    $con->contract_number ?? '—',
                    $emp?->full_name_ar ?? '—',
                    $emp?->hourlyContractor?->job_classification ?? 'غير محدد',
                    $emp?->hourlyContractor?->first_contract_date?->format('Y-m-d') ?? '—',
                    StaffConstants::approvalStatusLabel($emp?->approval_status ?? 'approved'),
                    $faculty?->unit_name_ar ?? '—',
                    $dept?->unit_name_ar ?? '—',
                    $con->wage_system_label,
                    $con->approved_wage !== null ? (float) $con->approved_wage : '—',
                    $con->weekly_hours ?? '—',
                    $estDue !== null ? $estDue : '—',
                    $con->contract_start_date?->format('Y-m-d') ?? '—',
                    $con->contract_end_date?->format('Y-m-d') ?? '—',
                    $con->contract_status_label,
                ];
            }

            $totalsRow = [
                'الإجمالي',
                '',
                'عدد العقود: '.$contracts->count(),
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                $financialSummary['displayed_estimated_due'],
                '',
                '',
                '',
            ];

            $stamp = now()->format('Ymd_His');
            $spreadsheet = app(XlsxSpreadsheetService::class);
            if (strtolower((string) $request->input('format')) === 'xlsx') {
                return $spreadsheet->downloadXlsx("contractors_report_{$stamp}.xlsx", $headerRow, $rows, 'تقرير المتعاقدين', $totalsRow);
            }

            return $spreadsheet->streamCsv("contractors_report_{$stamp}.csv", $headerRow, $rows, $totalsRow);
        }

        return view('decisions.contractors_report', compact(
            'contracts',
            'summary',
            'financialSummary',
            'faculties',
            'availableYears',
            'statusFilter'
        ));
    }

    private function authorizeEmployeeScope(Request $request, Employee $employee, string $message): void
    {
        $user = AppUser::current($request);
        if ($user && ! $user->canAccessEmployee($employee)) {
            abort(403, $message);
        }
    }
}
