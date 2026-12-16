<?php

namespace App\Http\Controllers;

use App\Events\Realtime\DecisionChanged;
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
use App\Services\BrowseLimitService;
use App\Services\DocumentStorageService;
use App\Services\ReferenceCacheService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Http\RedirectResponse;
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

        $decisionsQuery = EmployeeDecision::with([
            'employees' => fn ($q) => $q->visibleTo($user),
            'type',
            'documents' => fn ($q) => $q->respectingConfidentiality($user)->with('currentVersion'),
        ])
            ->visibleTo($user);

        if ($request->filled('search')) {
            $this->applyDecisionSearchFilter($decisionsQuery, (string) $request->input('search'), $user);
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

        $paged = BrowseLimitService::paginate($decisionsQuery->orderByDesc('issue_date'), $request, 25);
        $decisions = $paged['paginator'];
        $decisionsHasMore = $paged['hasMore'];
        $decisionsCapReached = $paged['capReached'];
        $decisionsActualTotal = $paged['actualTotal'];
        $canUpdateDecisions = $user?->hasPermission('decisions.update') ?? false;
        $canManageDecisions = $canUpdateDecisions || ($user?->hasPermission('decisions.create') ?? false);
        $canDeleteDecisions = ($user?->isSystemOwner() ?? false) && ($user?->hasPermission('decisions.delete') ?? false);

        if ($request->ajax() || $request->boolean('ajax')) {
            $startIndex = $paged['startIndex'];
            $isEmptyAppendPage = $decisions->isEmpty() && $decisions->currentPage() > 1;

            $html = $isEmptyAppendPage ? '' : view('decisions._rows', [
                'decisions' => $decisions,
                'startIndex' => $startIndex,
                'canUpdateDecisions' => $canUpdateDecisions,
                'canManageDecisions' => $canManageDecisions,
                'canDeleteDecisions' => $canDeleteDecisions,
            ])->render();

            $mobileHtml = $isEmptyAppendPage ? '' : view('decisions._mobile_cards', [
                'decisions' => $decisions,
                'startIndex' => $startIndex,
                'canUpdateDecisions' => $canUpdateDecisions,
                'canManageDecisions' => $canManageDecisions,
                'canDeleteDecisions' => $canDeleteDecisions,
            ])->render();

            return response()->json(array_merge([
                'html' => $html,
                'mobile_html' => $mobileHtml,
            ], BrowseLimitService::jsonPaginationMeta($paged)));
        }

        $decisionTypes = ReferenceCacheService::decisionTypes();

        return view('decisions.index', compact(
            'decisions',
            'decisionsHasMore',
            'decisionsCapReached',
            'decisionsActualTotal',
            'decisionTypes',
            'canUpdateDecisions',
            'canManageDecisions',
            'canDeleteDecisions'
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
            'notes' => 'nullable|string|max:2000',
            'statement' => 'nullable|string|max:5000',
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

        if (! $request->hasFile('decision_file') && empty($validated['existing_document_id'])) {
            $err = 'لا يمكن إصدار قرار إداري دون إرفاق الوثيقة الموقعة للقرار (ملف جديد أو وثيقة أرشيفية غير مرتبطة بكيان آخر).';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err, 'errors' => ['decision_file' => [$err]]], 422);
            }

            return back()->withInput()->withErrors(['decision_file' => $err]);
        }

        if ($redirectResp = $this->authorizeDecisionDocumentAttachment($request, $validated, $memberIds)) {
            return $redirectResp;
        }

        $decType = DecisionType::find($validated['decision_type_id']);
        if ($decType && $decType->requires_end_date && empty($validated['effective_end_date'])) {
            $err = 'هذا النوع من القرارات الإدارية يتطلب تحديد تاريخ انتهاء.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err, 'errors' => ['effective_end_date' => [$err]]], 422);
            }

            return back()->withInput()->withErrors(['effective_end_date' => $err]);
        }

        $generated = EmployeeDecision::resolveNumbering(
            $validated['decision_number'] ?? null,
            $validated['annual_number'] ?? null,
            isset($validated['decision_year']) ? (int) $validated['decision_year'] : null,
            $validated['issue_date'] ?? null
        );

        if (! empty($generated['annual_number']) && ! empty($generated['decision_year'])) {
            $duplicateAnnual = EmployeeDecision::where('decision_year', (int) $generated['decision_year'])
                ->where('annual_number', (string) $generated['annual_number'])
                ->exists();
            if ($duplicateAnnual) {
                $err = 'الرقم السنوي للقرار مستخدم مسبقاً في نفس السنة ('.$generated['decision_year'].').';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $err, 'errors' => ['annual_number' => [$err]]], 422);
                }

                return back()->withInput()->withErrors(['annual_number' => $err]);
            }
        }

        $decision = DB::transaction(function () use ($employee, $validated, $request, $memberIds, $generated) {
            $decision = EmployeeDecision::create([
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

            $syncData = [];
            foreach ($memberIds as $idx => $mid) {
                $syncData[$mid] = ['is_primary' => $idx === 0];
            }
            $decision->employees()->sync($syncData);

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

            return $decision;
        });

        AuditLogService::log('DECISION_CREATE', 'employee_decisions', $decision->decision_id, null, [
            'decision_number' => $decision->decision_number,
            'employee_ids' => $memberIds,
            'is_valid' => $decision->is_valid,
        ]);

        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new DecisionChanged(
            (string) $decision->decision_id,
            'created',
            $memberIds[0] ?? null,
            $this->currentUser()?->user_id ? (string) $this->currentUser()->user_id : null
        ));

        $msg = 'تم توثيق وإصدار القرار الإداري في السجل بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'decision_id' => $decision->decision_id]);
        }

        if ($request->input('redirect_to') === 'employee' && ! empty($memberIds)) {
            return redirect()->route('employees.show', ['id' => $memberIds[0], 'tab' => 'decisions'])
                ->with('success', $msg);
        }

        return redirect()->route('decisions.index')
            ->with('success', $msg);
    }

    public function update(Request $request, $id)
    {
        $decision = EmployeeDecision::with('employees')->findOrFail($id);
        $existingMembers = $decision->employees;

        if ($existingMembers->isEmpty()) {
            $user = $this->currentUser();
            if (! $user || ! $user->hasGlobalUnrestrictedAccess()) {
                abort(403, 'غير مصرح لك بتعديل قرار غير مرتبط بكادر ضمن نطاقك.');
            }
        } else {
            foreach ($existingMembers as $member) {
                $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بتعديل قرار يخص كادراً خارج نطاق وحدتك الإدارية.');
            }
        }

        $validated = $request->validate([
            'decision_type_id' => 'required|exists:decision_types,decision_type_id',
            'issue_date' => 'required|date',
            'effective_start_date' => 'required|date',
            'effective_end_date' => 'nullable|date|after_or_equal:effective_start_date',
            'is_valid' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
            'statement' => 'nullable|string|max:5000',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'uuid|exists:employees,employee_id',
            'existing_document_id' => 'nullable|exists:documents,document_id',
            'decision_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ]);

        $decType = DecisionType::find($validated['decision_type_id']);
        if ($decType && $decType->requires_end_date && empty($validated['effective_end_date'])) {
            $err = 'هذا النوع من القرارات الإدارية يتطلب تحديد تاريخ انتهاء.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err, 'errors' => ['effective_end_date' => [$err]]], 422);
            }

            return back()->withInput()->withErrors([
                'effective_end_date' => $err,
            ]);
        }

        $memberIds = $existingMembers->pluck('employee_id')->all();
        if (! empty($validated['employee_ids'])) {
            $members = Employee::whereIn('employee_id', $validated['employee_ids'])->get();
            foreach ($members as $member) {
                $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بربط قرار بكادر خارج نطاق وحدتك الإدارية.');
            }
            $memberIds = $validated['employee_ids'];
        }

        if ($redirectResp = $this->authorizeDecisionDocumentAttachment($request, $validated, $memberIds)) {
            return $redirectResp;
        }

        DB::transaction(function () use ($decision, $validated, $request, $memberIds) {
            $updatePayload = [
                'decision_type_id' => $validated['decision_type_id'],
                'issue_date' => $validated['issue_date'],
                'effective_start_date' => $validated['effective_start_date'],
                'effective_end_date' => $validated['effective_end_date'] ?? null,
                'is_valid' => $request->boolean('is_valid', false),
                'notes' => $validated['notes'] ?? null,
                'statement' => $validated['statement'] ?? null,
            ];

            $decision->update($updatePayload);

            if (! empty($validated['employee_ids'])) {
                $syncData = [];
                foreach ($validated['employee_ids'] as $idx => $mid) {
                    $syncData[$mid] = ['is_primary' => $idx === 0];
                }
                $decision->employees()->sync($syncData);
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
        });

        AuditLogService::log('DECISION_UPDATE', 'employee_decisions', $decision->decision_id, null, [
            'decision_number' => $decision->decision_number,
            'is_valid' => $decision->is_valid,
        ]);

        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new DecisionChanged(
            (string) $decision->decision_id,
            'updated',
            $memberIds[0] ?? null,
            $this->currentUser()?->user_id ? (string) $this->currentUser()->user_id : null
        ));

        $msg = 'تم تعديل وتحديث القرار الإداري بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'decision_id' => $decision->decision_id]);
        }

        if ($request->input('redirect_to') === 'employee' && ! empty($memberIds)) {
            return redirect()->route('employees.show', ['id' => $memberIds[0], 'tab' => 'decisions'])
                ->with('success', $msg);
        }

        return redirect()->route('decisions.index')
            ->with('success', $msg);
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizeSystemOwner();
        $decision = EmployeeDecision::with('employees')->findOrFail($id);
        $members = $decision->employees;

        if ($members->isEmpty()) {
            $user = $this->currentUser();
            if (! $user || ! $user->hasGlobalUnrestrictedAccess()) {
                abort(403, 'غير مصرح لك بحذف قرار غير مرتبط بكادر ضمن نطاقك.');
            }
        } else {
            foreach ($members as $member) {
                $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بحذف قرار يخص كادراً خارج نطاق وحدتك الإدارية.');
            }
        }

        $empId = $members->first()?->employee_id;

        AuditLogService::log('DECISION_DELETE', 'employee_decisions', $decision->decision_id, [
            'decision_number' => $decision->decision_number,
            'employee_id' => $empId,
        ], null);

        $decision->delete();
        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new DecisionChanged(
            (string) $id,
            'deleted',
            $empId ? (string) $empId : null,
            $this->currentUser()?->user_id ? (string) $this->currentUser()->user_id : null
        ));

        $msg = 'تم حذف القرار الإداري بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg]);
        }

        if ($request->input('redirect_to') === 'employee' && $empId) {
            return redirect()->route('employees.show', ['id' => $empId, 'tab' => 'decisions'])
                ->with('success', $msg);
        }

        return redirect()->route('decisions.index')
            ->with('success', $msg);
    }

    /**
     * تقرير القرارات الإدارية حسب السنة والنوع مع تصدير Excel/CSV
     */
    public function report(Request $request)
    {
        $user = AppUser::current($request);

        $query = EmployeeDecision::with([
            'employees' => fn ($q) => $q->visibleTo($user),
            'type',
        ])
            ->visibleTo($user);

        if ($request->filled('search')) {
            $this->applyDecisionSearchFilter($query, (string) $request->input('search'), $user);
        }

        if ($request->filled('decision_year') && is_numeric($request->input('decision_year'))) {
            $query->where('decision_year', (int) $request->input('decision_year'));
        }

        if ($request->filled('type_id')) {
            $query->where('decision_type_id', $request->input('type_id'));
        }

        if ($request->filled('is_valid') && in_array($request->input('is_valid'), ['0', '1'], true)) {
            $query->where('is_valid', $request->input('is_valid') === '1');
        }

        if ($request->boolean('print')) {
            $decisions = $query->orderByDesc('issue_date')->get();
            $decisionsActualTotal = $decisions->count();
            $decisionsCapReached = false;
        } else {
            $paged = BrowseLimitService::paginate($query->orderByDesc('issue_date'), $request, 25);
            $decisions = $paged['paginator'];
            $decisionsActualTotal = $paged['actualTotal'];
            $decisionsCapReached = $paged['capReached'];
        }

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

        return view('decisions.report', compact(
            'decisions',
            'decisionsActualTotal',
            'decisionsCapReached',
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
        $scopeUnitIds = $user?->accessibleUnitIds();
        $faculties = OrganizationalUnit::accessibleTopBranches($scopeUnitIds);

        $baseQuery = ContractorContract::with([
            'employee.hourlyContractor',
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'employee.latestUnitAssignment.organizationalUnit.parent',
        ])->whereHas('employee', fn ($q) => $q->visibleTo($user)->active());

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
            $cls = StaffConstants::normalizeHourlyClassification((string) $request->input('job_classification'));
            $query->whereHas('employee', fn ($e) => $e->ofStaffTypeFilter($cls === 'academic' ? 'hourly_academic' : 'hourly_administrative'));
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

        if ($request->boolean('print')) {
            $contracts = $query->orderBy('contract_end_date')->get();
            $contractsActualTotal = $contracts->count();
            $contractsCapReached = false;
            $contractsHasMore = false;
            $startIndex = 0;
        } else {
            $paged = BrowseLimitService::paginate($query->orderBy('contract_end_date'), $request, 25);
            $contracts = $paged['paginator'];
            $contractsActualTotal = $paged['actualTotal'];
            $contractsCapReached = $paged['capReached'];
            $contractsHasMore = $paged['hasMore'];
            $startIndex = $contracts->firstItem() ? ($contracts->firstItem() - 1) : 0;
        }

        if ($request->ajax() || $request->boolean('ajax')) {
            return response()->json([
                'html' => view('decisions.partials._contractors_report_rows', [
                    'contracts' => $contracts,
                    'startIndex' => $startIndex,
                    'isAppend' => true,
                ])->render(),
                'mobile_html' => view('decisions.partials._contractors_report_mobile_cards', [
                    'contracts' => $contracts,
                    'isAppend' => true,
                ])->render(),
                'hasMore' => $contractsHasMore,
                'nextPage' => $contractsHasMore ? $contracts->currentPage() + 1 : null,
                'browseCapReached' => $contractsCapReached,
                'actualTotal' => $contractsActualTotal,
            ]);
        }

        // ملخص إحصائي ومالي عبر تجميع SQL مباشر بدون تحميل كل العقود في الذاكرة
        $thresholdDate = now()->addDays(30)->toDateString();
        $aggRow = ContractorContract::query()
            ->join('employees as e', 'e.employee_id', '=', 'contractor_contracts.employee_id')
            ->whereIn('e.employee_id', Employee::visibleTo($user)->active()->select('employee_id'))
            ->selectRaw('
                COUNT(*) as total_count,
                SUM(CASE WHEN (contract_start_date IS NULL OR contract_start_date <= ?) AND (contract_end_date IS NULL OR contract_end_date >= ?) THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN contract_end_date IS NOT NULL AND contract_end_date < ? THEN 1 ELSE 0 END) as expired_count,
                SUM(CASE WHEN contract_start_date IS NOT NULL AND contract_start_date > ? AND (contract_end_date IS NULL OR contract_end_date >= ?) THEN 1 ELSE 0 END) as upcoming_count,
                SUM(CASE WHEN (contract_start_date IS NULL OR contract_start_date <= ?) AND contract_end_date IS NOT NULL AND contract_end_date >= ? AND contract_end_date <= ? THEN 1 ELSE 0 END) as expiring_soon_count,
                0 as pending_approval_count,
                0 as active_monthly_due,
                0 as active_hourly_due
            ', [
                $today, $today,
                $today,
                $today, $today,
                $today, $today, $thresholdDate,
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
            ->whereHas('employee', fn ($q) => $q->visibleTo($user)->active())
            ->selectRaw("{$yearExpr} as contract_year")
            ->groupByRaw($yearExpr)
            ->orderByDesc('contract_year')
            ->pluck('contract_year')
            ->filter()
            ->values();

        return view('decisions.contractors_report', compact(
            'contracts',
            'contractsActualTotal',
            'contractsCapReached',
            'contractsHasMore',
            'startIndex',
            'summary',
            'financialSummary',
            'faculties',
            'availableYears',
            'statusFilter'
        ));
    }

    private function applyDecisionSearchFilter($query, string $search, ?AppUser $user): void
    {
        $s = trim($search);
        if ($s === '') {
            return;
        }

        $query->where(function ($q) use ($s, $user) {
            ArabicSearchService::whereIdentifierMatch($q, 'decision_number', $s, 'where');
            ArabicSearchService::whereIdentifierMatch($q, 'annual_number', $s, 'or');
            ArabicSearchService::whereNormalizedMatch($q, 'statement', $s, true, 'or');
            ArabicSearchService::whereNormalizedMatch($q, 'notes', $s, true, 'or');
            $q->orWhereHas('employees', fn ($eq) => $eq->visibleTo($user)->search($s, false));
        });
    }

    private function authorizeDecisionDocumentAttachment(Request $request, array $validated, array $memberIds): ?RedirectResponse
    {
        $currentUser = $this->currentUser();
        if ($request->hasFile('decision_file') && (! $currentUser || (! $currentUser->isSuperAdmin() && ! $currentUser->hasPermission('archive.create')))) {
            abort(403, 'لا تملك صلاحية أرشفة ملف القرار في المستودع الرقمي (يتطلب صلاحية: archive.create).');
        }

        if (! empty($validated['existing_document_id'])) {
            $existingDoc = Document::find($validated['existing_document_id']);
            if (! $existingDoc || ! in_array($existingDoc->employee_id, $memberIds, true)) {
                return back()->withInput()->withErrors([
                    'existing_document_id' => 'الوثيقة المحددة غير موجودة أو لا تخص أعضاء هذا القرار.',
                ]);
            }
            if ($existingDoc->qualification_id !== null || $existingDoc->contract_id !== null || $existingDoc->decision_id !== null) {
                return back()->withInput()->withErrors([
                    'existing_document_id' => 'الوثيقة المحددة مرتبطة مسبقاً بكيان آخر ولا يمكن ربطها بأكثر من كيان واحد.',
                ]);
            }
            if (! $currentUser || (! $currentUser->isSuperAdmin() && ! $currentUser->hasPermission('archive.update'))) {
                abort(403, 'لا تملك صلاحية تعديل وربط وثائق الأرشيف (يتطلب صلاحية: archive.update).');
            }
            if ($existingDoc->is_confidential && ! $currentUser->canAccessConfidentialDocument($existingDoc)) {
                abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية ولا تملك صلاحية تعديلها.');
            }
        }

        return null;
    }

    private function authorizeEmployeeScope(Request $request, Employee $employee, string $message): void
    {
        $user = AppUser::current($request);
        if ($user && ! $user->canAccessEmployee($employee)) {
            abort(403, $message);
        }
    }
}
