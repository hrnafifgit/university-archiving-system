<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\OrganizationalUnit;
use App\Models\Scopes\ActiveOnlyScope;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\BrowseLimitService;
use App\Services\DocumentOcrClient;
use App\Services\DocumentStorageService;
use App\Services\ReferenceCacheService;
use App\Services\WorkflowService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DecisionController extends Controller
{
    /**
     * سجل القرارات الإدارية المقيد بالنطاق الهرمي وبصفة ساري (0/1).
     */
    public function index(Request $request)
    {
        $user = AppUser::current($request);
        $isInactiveView = $request->input('is_active') === '0';
        if ($isInactiveView && ! $user?->isSuperAdmin()) {
            abort(403, 'عرض القرارات المعطلة محصور بمدير النظام.');
        }

        $decisionsQuery = ($isInactiveView
            ? EmployeeDecision::withoutGlobalScope(ActiveOnlyScope::class)->where('employee_decisions.is_active', false)
            : EmployeeDecision::query())
            ->with([
                'employees' => fn ($q) => $q->visibleTo($user),
                'type',
                'documents' => fn ($q) => $q->respectingConfidentiality($user)->with('currentVersion'),
            ]);
        if (! $isInactiveView) {
            $decisionsQuery->visibleTo($user);
        }

        if ($request->filled('search')) {
            $this->applyDecisionSearchFilter($decisionsQuery, (string) $request->input('search'), $user);
        }

        if ($request->filled('type_id')) {
            $decisionsQuery->where('decision_type_id', $request->input('type_id'));
        }

        if ($request->filled('decision_year') && is_numeric($request->input('decision_year'))) {
            $decisionsQuery->whereYear('issue_date', (int) $request->input('decision_year'));
        }

        if ($request->filled('is_valid')) {
            match ($request->input('is_valid')) {
                '1' => $decisionsQuery->effectivelyActive(),
                '0' => $decisionsQuery->revoked(),
                'expired' => $decisionsQuery->expired(),
                default => null,
            };
        }

        $paged = BrowseLimitService::paginate($decisionsQuery->orderByDesc('issue_date'), $request, BrowseLimitService::DEFAULT_PER_PAGE);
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
        $user = AppUser::current($request);
        $decisionTypes = ReferenceCacheService::decisionTypes();
        $suggestedAnnualNumber = EmployeeDecision::generateNextNumber((int) date('Y'))['decision_number'];
        $redirectTo = $request->query('redirect_to');

        $initialIds = collect((array) old('employee_ids', []))
            ->when($request->filled('employee_id'), fn ($c) => $c->push((string) $request->query('employee_id')))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $preselectedEmployees = [];
        if ($initialIds !== []) {
            $preselectedEmployees = Employee::visibleTo($user)
                ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit'])
                ->whereIn('employee_id', $initialIds)
                ->get()
                ->map(static fn (Employee $emp): array => [
                    'employee_id' => (string) $emp->employee_id,
                    'full_name_ar' => (string) $emp->full_name_ar,
                    'employee_number' => (string) ($emp->employee_number ?? ''),
                    'unit_name' => (string) ($emp->current_unit?->unit_name_ar ?? ''),
                ])
                ->values()
                ->all();
        }

        return view('decisions.create', [
            'isEdit' => false,
            'editDecision' => null,
            'editDefaults' => [],
            'preselectedEmployees' => $preselectedEmployees,
            'existingDocuments' => collect(),
            'decisionTypes' => $decisionTypes,
            'suggestedAnnualNumber' => $suggestedAnnualNumber,
            'redirectTo' => $redirectTo,
        ]);
    }

    /**
     * فتح واجهة القرار الموحدة في وضع التعديل بنفس آلية واجهة الإضافة مع حفظ كافة الصلاحيات والنطاق.
     */
    public function edit(Request $request, string $id)
    {
        $user = AppUser::current($request);
        $decision = EmployeeDecision::with([
            'employees.currentUnitAssignment.organizationalUnit',
            'employees.latestUnitAssignment.organizationalUnit',
            'type',
            'documents' => fn ($q) => $q->respectingConfidentiality($user)->with(['documentType', 'currentVersion']),
        ])->findOrFail($id);
        $this->authorizePolicy($user, 'update', $decision);

        $existingMembers = $decision->employees;
        if ($existingMembers->isEmpty()) {
            if (! $user || ! $user->hasGlobalUnrestrictedAccess()) {
                abort(403, 'غير مصرح لك بتعديل قرار غير مرتبط بكادر ضمن نطاقك.');
            }
        } else {
            foreach ($existingMembers as $member) {
                $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بتعديل قرار يخص كادراً خارج نطاق وحدتك الإدارية.');
            }
        }

        $decisionTypes = ReferenceCacheService::decisionTypes();
        if ($decision->type && ! $decisionTypes->contains('decision_type_id', $decision->type->decision_type_id)) {
            $decisionTypes = $decisionTypes->push($decision->type)->values();
        }

        $editDefaults = [
            'decision_type_id' => $decision->decision_type_id,
            'decision_number' => $decision->decision_number,
            'issue_date' => $decision->issue_date?->format('Y-m-d') ?? '',
            'effective_start_date' => $decision->effective_start_date?->format('Y-m-d') ?? '',
            'effective_end_date' => $decision->effective_end_date?->format('Y-m-d') ?? '',
            'is_valid' => $decision->is_valid ? '1' : '0',
            'statement' => $decision->statement ?? '',
        ];

        $oldEmpIds = array_values(array_filter((array) old('employee_ids', [])));
        $membersForView = $oldEmpIds !== []
            ? Employee::visibleTo($user)
                ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit'])
                ->whereIn('employee_id', $oldEmpIds)
                ->get()
            : $existingMembers;

        $preselectedEmployees = $membersForView->map(static fn (Employee $emp): array => [
            'employee_id' => (string) $emp->employee_id,
            'full_name_ar' => (string) $emp->full_name_ar,
            'employee_number' => (string) ($emp->employee_number ?? ''),
            'unit_name' => (string) ($emp->current_unit?->unit_name_ar ?? ''),
        ])->values()->all();

        return view('decisions.create', [
            'isEdit' => true,
            'editDecision' => $decision,
            'editDefaults' => $editDefaults,
            'preselectedEmployees' => $preselectedEmployees,
            'existingDocuments' => $decision->documents,
            'decisionTypes' => $decisionTypes,
            'suggestedAnnualNumber' => $decision->decision_number ?: '',
            'redirectTo' => $request->query('redirect_to'),
        ]);
    }

    /**
     * تحليل وثيقة قرار إداري عبر خدمة الذكاء الاصطناعي (OCR API) ومطابقة الكوادر المعنية.
     */
    public function extractFromDocument(Request $request, DocumentOcrClient $ocrClient): JsonResponse
    {
        if (! app()->runningUnitTests()) {
            @set_time_limit(300);
        }

        $user = $this->currentUser();
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }
        $this->authorizePolicy($user, 'create', EmployeeDecision::class);

        $request->validate([
            'document' => ['required', 'file', 'max:20480'],
        ]);

        $file = $request->file('document');
        $ocrFile = $this->extractOcrDocumentBytes($file);
        if (! $ocrFile['ok']) {
            return $ocrFile['response'];
        }

        $result = $ocrClient->extractDecisionDocument($user, base64_encode($ocrFile['bytes']));
        if (! ($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 502);

            return response()->json([
                'ok' => false,
                'ai_unavailable' => ($result['available'] ?? null) === false || in_array($status, [502, 503, 504], true),
                'error' => $result['error'] ?? 'تعذر تحليل وثيقة القرار عبر خدمة الذكاء الاصطناعي.',
            ], $status);
        }

        $rawFields = is_array($result['fields'] ?? null) ? $result['fields'] : [];
        $fields = [];

        foreach (['issue_date', 'effective_start_date', 'effective_end_date'] as $dateKey) {
            $val = trim((string) ($rawFields[$dateKey] ?? ''));
            if ($val !== '') {
                $normalized = str_replace('/', '-', $val);
                try {
                    $fields[$dateKey] = preg_match('/^\d{2}-\d{2}-\d{4}$/', $normalized)
                        ? Carbon::createFromFormat('d-m-Y', $normalized)->format('Y-m-d')
                        : Carbon::parse($normalized)->format('Y-m-d');
                } catch (\Throwable) {
                    // ignore unparseable OCR date
                }
            }
        }
        if (trim((string) ($rawFields['statement'] ?? '')) !== '') {
            $fields['statement'] = trim((string) $rawFields['statement']);
        }
        if (! empty($rawFields['decision_number'])) {
            $fields['decision_number'] = (string) $rawFields['decision_number'];
        }

        $typeName = trim((string) ($rawFields['decision_type_name'] ?? ''));
        if ($typeName !== '') {
            $normType = ArabicSearchService::normalize($typeName);
            $matchedType = ReferenceCacheService::decisionTypes()->first(function ($dt) use ($normType) {
                $cand = ArabicSearchService::normalize((string) $dt->type_name_ar);

                return $cand !== '' && ($cand === $normType || str_contains($normType, $cand) || str_contains($cand, $normType));
            });
            if ($matchedType) {
                $fields['decision_type_id'] = (string) $matchedType->decision_type_id;
            }
        }

        $matchedEmployees = [];
        $seenEmpIds = [];
        $empNumbers = array_values(array_filter(array_map('strval', (array) ($result['employee_numbers'] ?? []))));
        $empNames = array_values(array_filter(array_map('strval', (array) ($result['employee_names'] ?? []))));

        if ($empNumbers !== []) {
            $byNumber = Employee::visibleTo($user)
                ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit'])
                ->whereIn('employee_number', $empNumbers)
                ->limit(10)
                ->get();
            foreach ($byNumber as $emp) {
                $eid = (string) $emp->employee_id;
                if (! isset($seenEmpIds[$eid])) {
                    $seenEmpIds[$eid] = true;
                    $matchedEmployees[] = [
                        'employee_id' => $eid,
                        'full_name_ar' => (string) $emp->full_name_ar,
                        'employee_number' => (string) ($emp->employee_number ?? ''),
                        'unit_name' => (string) ($emp->current_unit?->unit_name_ar ?? ''),
                    ];
                }
            }
        }

        foreach (array_slice($empNames, 0, 5) as $name) {
            if (ArabicSearchService::tokens($name) === []) {
                continue;
            }
            $query = Employee::visibleTo($user)->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit']);
            ArabicSearchService::applyArabicTokenFilter($query, 'full_name_ar', $name);
            $found = $query->limit(3)->get();
            if ($found->count() === 1) {
                $emp = $found->first();
                $eid = (string) $emp->employee_id;
                if (! isset($seenEmpIds[$eid])) {
                    $seenEmpIds[$eid] = true;
                    $matchedEmployees[] = [
                        'employee_id' => $eid,
                        'full_name_ar' => (string) $emp->full_name_ar,
                        'employee_number' => (string) ($emp->employee_number ?? ''),
                        'unit_name' => (string) ($emp->current_unit?->unit_name_ar ?? ''),
                    ];
                }
            }
        }

        AuditLogService::log('DECISION_OCR_EXTRACT', 'employee_decisions', null, null, [
            'file_name' => mb_substr((string) $file->getClientOriginalName(), 0, 180),
            'matched_employees' => count($matchedEmployees),
            'matched_fields' => array_keys($fields),
        ]);

        return response()->json([
            'ok' => true,
            'detected_mime' => $ocrFile['mime'],
            'fields' => $fields,
            'employees' => $matchedEmployees,
            'ocr_text' => (string) ($result['ocr_text'] ?? ''),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizePolicy($this->currentUser(), 'create', EmployeeDecision::class);

        if ($request->has('decision_number')) {
            $trimmedNumber = trim((string) $request->input('decision_number'));
            $request->merge(['decision_number' => $trimmedNumber !== '' ? $trimmedNumber : null]);
        }

        $validated = $request->validate([
            'employee_id' => 'required_without:employee_ids|nullable|uuid|exists:employees,employee_id',
            'employee_ids' => 'nullable|array|min:1',
            'employee_ids.*' => 'uuid|exists:employees,employee_id',
            'decision_type_id' => 'required|exists:decision_types,decision_type_id',
            'decision_number' => 'nullable|string|max:100|unique:employee_decisions,decision_number',
            'issue_date' => 'required|date|after_or_equal:1950-01-01',
            'effective_start_date' => 'required|date|after_or_equal:issue_date',
            'effective_end_date' => 'nullable|date|after_or_equal:effective_start_date',
            'is_valid' => 'nullable|boolean',
            'statement' => 'nullable|string|max:5000',
            'existing_document_id' => 'nullable|exists:documents,document_id',
            'decision_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ], [
            'decision_number.unique' => 'رقم القرار مستخدم مسبقاً؛ لا يمكن تكرار رقم القرار.',
            'issue_date.required' => 'تاريخ إصدار القرار مطلوب.',
            'issue_date.date' => 'صيغة تاريخ الإصدار غير صحيحة.',
            'issue_date.after_or_equal' => 'تاريخ الإصدار يجب أن يكون 1950-01-01 أو أحدث.',
            'effective_start_date.required' => 'تاريخ النفاذ مطلوب.',
            'effective_start_date.date' => 'صيغة تاريخ النفاذ غير صحيحة.',
            'effective_start_date.after_or_equal' => 'تاريخ النفاذ لا يمكن أن يسبق تاريخ الإصدار.',
            'effective_end_date.date' => 'صيغة تاريخ الانتهاء غير صحيحة.',
            'effective_end_date.after_or_equal' => 'تاريخ الانتهاء لا يمكن أن يسبق تاريخ النفاذ.',
        ]);

        $decisionType = ReferenceCacheService::decisionTypes()->firstWhere('decision_type_id', (int) $validated['decision_type_id']);
        if ($decisionType?->requires_end_date && empty($validated['effective_end_date'])) {
            $err = 'هذا النوع من القرارات يتطلب تحديد تاريخ انتهاء.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err, 'errors' => ['effective_end_date' => [$err]]], 422);
            }

            return back()->withInput()->withErrors(['effective_end_date' => $err]);
        }

        $memberIds = collect($validated['employee_ids'] ?? [])
            ->when(! empty($validated['employee_id']), fn ($c) => $c->prepend($validated['employee_id']))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $members = Employee::whereIn('employee_id', $memberIds)->get();
        foreach ($members as $member) {
            $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بإصدار قرار إداري لكادر خارج نطاق وحدتك الإدارية.');
            $this->authorizePolicy($this->currentUser(), 'createDecision', $member);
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

        $generated = EmployeeDecision::resolveNumbering(
            $validated['decision_number'] ?? null,
            null,
            null,
            $validated['issue_date'] ?? null
        );

        $actingUser = $this->currentUser();
        if ($actingUser && ! $actingUser->isSuperAdmin()) {
            $payload = [
                'decision_type_id' => (int) $validated['decision_type_id'],
                'decision_number' => $generated['decision_number'],
                'issue_date' => $validated['issue_date'],
                'effective_start_date' => $validated['effective_start_date'],
                'effective_end_date' => $validated['effective_end_date'] ?? null,
                'is_valid' => $request->has('is_valid') ? $request->boolean('is_valid') : true,
                'statement' => $validated['statement'] ?? null,
                '_employee_ids' => $memberIds,
            ];
            if (! empty($validated['existing_document_id'])) {
                $payload['_existing_document_id'] = $validated['existing_document_id'];
            }
            if ($request->hasFile('decision_file')) {
                $payload['_staged_file'] = DocumentStorageService::stagePendingWorkflowDocument(
                    $employee,
                    $request->file('decision_file'),
                    ['pdf', 'jpg', 'jpeg', 'png'],
                    'decision_file'
                );
            }

            $createdRequest = WorkflowService::submitChangeRequest(
                $actingUser,
                $employee,
                'decision_data',
                $payload,
                'employee_decisions',
                null,
                null,
                'طلب إصدار قرار إداري جديد رقم '.$generated['decision_number'],
                'creation'
            );

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'change_requests',
                (string) $actingUser->user_id,
                $employee?->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null
            ));

            $msg = 'تم إرسال طلب إصدار القرار الإداري إلى سلسلة الاعتمادات، ولن يُسجّل فعلياً إلا بعد موافقة مدير النظام.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'pending_approval' => true, 'request_id' => $createdRequest->request_id, 'message' => $msg]);
            }

            if ($request->input('redirect_to') === 'employee' && ! empty($memberIds)) {
                return redirect()->route('employees.show', ['id' => $memberIds[0], 'tab' => 'decisions'])
                    ->with('success', $msg);
            }

            return redirect()->route('decisions.index')->with('success', $msg);
        }

        try {
            $decision = DB::transaction(function () use ($employee, $validated, $request, $memberIds, $generated) {
                $decision = EmployeeDecision::create([
                    'decision_type_id' => $validated['decision_type_id'],
                    'decision_number' => $generated['decision_number'],
                    'issue_date' => $validated['issue_date'],
                    'effective_start_date' => $validated['effective_start_date'],
                    'effective_end_date' => $validated['effective_end_date'] ?? null,
                    'is_valid' => $request->has('is_valid') ? $request->boolean('is_valid') : true,
                    'statement' => $validated['statement'] ?? null,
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
                        ]);
                }

                if ($request->hasFile('decision_file')) {
                    DocumentStorageService::storeDecisionDocument($decision, $request->file('decision_file'));
                }

                return $decision;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505' || str_contains(strtolower($e->getMessage()), 'uq_employee_decisions_number')) {
                $err = 'رقم القرار مستخدم مسبقاً؛ لا يمكن تكرار رقم القرار.';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $err, 'errors' => ['decision_number' => [$err]]], 422);
                }

                return back()->withInput()->withErrors(['decision_number' => $err]);
            }

            throw $e;
        }

        AuditLogService::log('DECISION_CREATE', 'employee_decisions', $decision->decision_id, null, [
            'decision_number' => $decision->decision_number,
            'employee_ids' => $memberIds,
            'is_valid' => $decision->is_valid,
        ]);

        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'decisions',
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
        $user = $this->currentUser();
        $decision = EmployeeDecision::withoutGlobalScope(ActiveOnlyScope::class)
            ->with('employees')
            ->findOrFail($id);
        $this->authorizePolicy($user, 'update', $decision);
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
            'issue_date' => 'required|date|after_or_equal:1950-01-01',
            'effective_start_date' => 'required|date|after_or_equal:issue_date',
            'effective_end_date' => 'nullable|date|after_or_equal:effective_start_date',
            'is_valid' => 'nullable|boolean',
            'statement' => 'nullable|string|max:5000',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'uuid|exists:employees,employee_id',
            'existing_document_id' => 'nullable|exists:documents,document_id',
            'decision_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ], [
            'issue_date.required' => 'تاريخ إصدار القرار مطلوب.',
            'issue_date.date' => 'صيغة تاريخ الإصدار غير صحيحة.',
            'issue_date.after_or_equal' => 'تاريخ الإصدار يجب أن يكون 1950-01-01 أو أحدث.',
            'effective_start_date.required' => 'تاريخ النفاذ مطلوب.',
            'effective_start_date.date' => 'صيغة تاريخ النفاذ غير صحيحة.',
            'effective_start_date.after_or_equal' => 'تاريخ النفاذ لا يمكن أن يسبق تاريخ الإصدار.',
            'effective_end_date.date' => 'صيغة تاريخ الانتهاء غير صحيحة.',
            'effective_end_date.after_or_equal' => 'تاريخ الانتهاء لا يمكن أن يسبق تاريخ النفاذ.',
        ]);

        $decisionType = ReferenceCacheService::decisionTypes()->firstWhere('decision_type_id', (int) $validated['decision_type_id']);
        if ($decisionType?->requires_end_date && empty($validated['effective_end_date'])) {
            $err = 'هذا النوع من القرارات يتطلب تحديد تاريخ انتهاء.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err, 'errors' => ['effective_end_date' => [$err]]], 422);
            }

            return back()->withInput()->withErrors(['effective_end_date' => $err]);
        }

        $memberIds = $existingMembers->pluck('employee_id')->all();
        if (! empty($validated['employee_ids'])) {
            $members = Employee::whereIn('employee_id', $validated['employee_ids'])->get();
            foreach ($members as $member) {
                $this->authorizeEmployeeScope($request, $member, 'غير مصرح لك بربط قرار بكادر خارج نطاق وحدتك الإدارية.');
                $this->authorizePolicy($user, 'createDecision', $member);
            }
            $memberIds = $validated['employee_ids'];
        }

        if ($redirectResp = $this->authorizeDecisionDocumentAttachment($request, $validated, $memberIds)) {
            return $redirectResp;
        }

        $actingUser = $this->currentUser();
        if ($actingUser && ! $actingUser->isSuperAdmin()) {
            $primaryEmployee = ! empty($memberIds) ? Employee::find($memberIds[0]) : $existingMembers->first();
            $payload = [
                'decision_type_id' => (int) $validated['decision_type_id'],
                'decision_number' => $decision->decision_number,
                'issue_date' => $validated['issue_date'],
                'effective_start_date' => $validated['effective_start_date'],
                'effective_end_date' => $validated['effective_end_date'] ?? null,
                'is_valid' => $request->boolean('is_valid', false),
                'statement' => $validated['statement'] ?? null,
                '_employee_ids' => $memberIds,
            ];
            if (! empty($validated['existing_document_id'])) {
                $payload['_existing_document_id'] = $validated['existing_document_id'];
            }
            if ($request->hasFile('decision_file')) {
                $payload['_staged_file'] = DocumentStorageService::stagePendingWorkflowDocument(
                    $primaryEmployee,
                    $request->file('decision_file'),
                    ['pdf', 'jpg', 'jpeg', 'png'],
                    'decision_file'
                );
            }

            $oldSnapshot = [
                'decision_type_id' => $decision->decision_type_id,
                'issue_date' => $decision->issue_date?->format('Y-m-d'),
                'effective_start_date' => $decision->effective_start_date?->format('Y-m-d'),
                'effective_end_date' => $decision->effective_end_date?->format('Y-m-d'),
                'is_valid' => (bool) $decision->is_valid,
                'statement' => $decision->statement,
            ];

            $createdRequest = WorkflowService::submitChangeRequest(
                $actingUser,
                $primaryEmployee,
                'decision_data',
                $payload,
                'employee_decisions',
                (string) $decision->decision_id,
                $oldSnapshot,
                'طلب تعديل قرار إداري رقم '.$decision->decision_number,
                'modification'
            );

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'change_requests',
                (string) $actingUser->user_id,
                $primaryEmployee?->current_unit?->organizational_unit_id ? (string) $primaryEmployee->current_unit->organizational_unit_id : null
            ));

            $msg = 'تم إرسال طلب تعديل القرار الإداري إلى سلسلة الاعتمادات، ولن يُطبّق في قاعدة البيانات إلا بعد موافقة مدير النظام.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'pending_approval' => true, 'request_id' => $createdRequest->request_id, 'message' => $msg]);
            }

            if ($request->input('redirect_to') === 'employee' && ! empty($memberIds)) {
                return redirect()->route('employees.show', ['id' => $memberIds[0], 'tab' => 'decisions'])
                    ->with('success', $msg);
            }

            return redirect()->route('decisions.index')->with('success', $msg);
        }

        DB::transaction(function () use ($decision, $validated, $request, $memberIds) {
            $updatePayload = [
                'decision_type_id' => $validated['decision_type_id'],
                'issue_date' => $validated['issue_date'],
                'effective_start_date' => $validated['effective_start_date'],
                'effective_end_date' => $validated['effective_end_date'] ?? null,
                'is_valid' => $request->boolean('is_valid', false),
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

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'decisions',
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
        $this->authorizePolicy($this->currentUser(), 'delete', $decision);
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
        $oldActive = (bool) $decision->is_active;
        $targetActive = ! $oldActive;

        $decision->forceFill(['is_active' => $targetActive])->save();

        AuditLogService::log('DECISION_STATUS_TOGGLE', 'employee_decisions', $decision->decision_id, [
            'decision_number' => $decision->decision_number,
            'employee_id' => $empId,
            'is_active' => $oldActive,
        ], ['is_active' => $targetActive]);
        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'decisions',
            $this->currentUser()?->user_id ? (string) $this->currentUser()->user_id : null
        ));

        $msg = $targetActive ? 'تم تفعيل سريان القرار الإداري بنجاح.' : 'تم إيقاف سريان القرار الإداري مع الاحتفاظ بسجله.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'is_active' => $targetActive, 'message' => $msg]);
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
            $query->whereYear('issue_date', (int) $request->input('decision_year'));
        }

        if ($request->filled('type_id')) {
            $query->where('decision_type_id', $request->input('type_id'));
        }

        if ($request->filled('is_valid') && in_array($request->input('is_valid'), ['0', '1'], true)) {
            $query->where('is_valid', $request->input('is_valid') === '1');
        }

        if ($request->boolean('print')) {
            if (! $user->hasPermission('decisions.export|reports.export')) {
                abort(403, 'طباعة كامل القرارات تتطلب صلاحية التصدير (decisions.export).');
            }
            $decisions = $query->orderByDesc('issue_date')->get();
            $decisionsActualTotal = $decisions->count();
            $decisionsCapReached = false;
        } else {
            $paged = BrowseLimitService::paginate($query->orderByDesc('issue_date'), $request, BrowseLimitService::DEFAULT_PER_PAGE);
            $decisions = $paged['paginator'];
            $decisionsActualTotal = $paged['actualTotal'];
            $decisionsCapReached = $paged['capReached'];
        }

        // ملخص إحصائي: عدد القرارات لكل سنة
        $byYear = EmployeeDecision::visibleTo($user)
            ->selectRaw('EXTRACT(YEAR FROM issue_date)::int as decision_year, COUNT(*) as cnt')
            ->whereNotNull('issue_date')
            ->groupByRaw('EXTRACT(YEAR FROM issue_date)::int')
            ->orderByDesc('decision_year')
            ->get();

        // ملخص إحصائي: عدد القرارات لكل نوع
        $byType = EmployeeDecision::visibleTo($user)
            ->selectRaw('decision_type_id, COUNT(*) as cnt')
            ->groupBy('decision_type_id')
            ->with('type')
            ->get();

        $decisionTypes = ReferenceCacheService::decisionTypes();
        $availableYears = $byYear->pluck('decision_year')->values();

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
     * بناء استعلام عقود المتعاقدين مع نفس الفلاتر المستخدمة في العرض وتصدير Excel.
     */
    public function buildContractorsReportQuery(Request $request, ?AppUser $user): Builder
    {
        $query = ContractorContract::with([
            'employee.hourlyContractor',
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'employee.latestUnitAssignment.organizationalUnit.parent',
        ])->whereHas('employee', fn ($q) => $q->visibleTo($user)->active());

        if ($request->filled('faculty_id') && $request->input('faculty_id') !== 'all') {
            $facultyIds = OrganizationalUnit::selfAndDescendantIds((string) $request->input('faculty_id'));
            $query->whereHas('employee.unitAssignments', function ($u) use ($facultyIds) {
                $u->where('is_primary_unit', true)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_o WHERE eou_o.employee_id = employee_organizational_units.employee_id AND eou_o.is_primary_unit = true AND eou_o.start_date > employee_organizational_units.start_date)')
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

        return $query;
    }

    /**
     * تقرير المتعاقدين بالساعة: نشط / منتهٍ / قادم مع تصدير Excel وملخص المستحقات
     */
    public function contractorsReport(Request $request)
    {
        $user = AppUser::current($request);
        $scopeUnitIds = $user?->accessibleUnitIds();
        $faculties = OrganizationalUnit::accessibleTopBranches($scopeUnitIds);
        $statusFilter = $request->input('contract_status', 'all');
        $today = now()->toDateString();

        $query = $this->buildContractorsReportQuery($request, $user);

        if ($request->boolean('print')) {
            if (! $user->hasPermission('decisions.export|reports.export')) {
                abort(403, 'طباعة كامل العقود تتطلب صلاحية التصدير (decisions.export).');
            }
            $contracts = $query->orderBy('contract_end_date')->get();
            $contractsActualTotal = $contracts->count();
            $contractsCapReached = false;
            $contractsHasMore = false;
            $startIndex = 0;
        } else {
            $paged = BrowseLimitService::paginate($query->orderBy('contract_end_date'), $request, BrowseLimitService::DEFAULT_PER_PAGE);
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
            ArabicSearchService::whereNormalizedMatch($q, 'statement', $s, true, 'or');
            $q->orWhereHas('employees', fn ($eq) => $eq->visibleTo($user)->search($s, false));
        });
    }

    private function authorizeDecisionDocumentAttachment(Request $request, array $validated, array $memberIds): ?RedirectResponse
    {
        $currentUser = $this->currentUser();
        if ($request->hasFile('decision_file') && (! $currentUser || ! $currentUser->hasPermission('archive.create'))) {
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
            if (! $currentUser || ! $currentUser->hasPermission('archive.update')) {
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
