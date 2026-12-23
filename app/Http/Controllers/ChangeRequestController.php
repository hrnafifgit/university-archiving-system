<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Http\Requests\ProcessChangeRequestRequest;
use App\Http\Requests\StoreChangeRequestRequest;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Document;
use App\Models\Employee;
use App\Rules\ValidFileSignature;
use App\Services\BrowseLimitService;
use App\Services\ChangeRequestSchemaService;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use App\Services\WorkflowService;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ChangeRequestController extends Controller
{
    public function __construct(private readonly ChangeRequestSchemaService $schemaService) {}

    /**
     * قائمة طلبات التعديل والموافقات الرقمية المفلترة بحسب النطاق.
     */
    public function index(Request $request)
    {
        $startedAt = hrtime(true);
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $baseQuery = WorkflowService::getScopedQuery($user);
        $approverCandidates = WorkflowService::activeApproverCandidates();

        $openItems = (clone $baseQuery)
            ->whereIn('status', ['pending', 'in_review'])
            ->get();
        $stageByRequestId = [];
        $resolveStage = static function (ChangeRequest $cr) use (&$stageByRequestId, $approverCandidates): ?string {
            if (! array_key_exists($cr->request_id, $stageByRequestId)) {
                $stageByRequestId[$cr->request_id] = WorkflowService::currentStage($cr, $approverCandidates);
            }

            return $stageByRequestId[$cr->request_id];
        };

        $actingLevel = WorkflowService::actingApprovalLevel($user);
        $myTurnIds = [];
        $returnedForMeIds = [];
        $allReturnedIds = [];
        foreach ($openItems as $cr) {
            $isReturned = $cr->isReturnedForRevision();
            if ($isReturned) {
                $allReturnedIds[] = $cr->request_id;
                if ((string) $cr->requested_by_user_id === (string) $user->user_id) {
                    $returnedForMeIds[] = $cr->request_id;
                }

                // الطلبات المُعادة للتعديل بانتظار مقدم الطلب وليست بانتظار المعتمد
                continue;
            }
            if ($actingLevel !== null) {
                if ((string) $cr->requested_by_user_id === (string) $user->user_id && ! $user->isSuperAdmin()) {
                    continue;
                }
                if (! WorkflowService::userCanAccessChangeRequestTarget($user, $cr)) {
                    continue;
                }
                if (WorkflowService::competentAuthorityError($user, $cr) !== null) {
                    continue;
                }
                if ($resolveStage($cr) === $actingLevel) {
                    $myTurnIds[] = $cr->request_id;
                }
            }
        }
        $myTurnSet = array_flip($myTurnIds);
        $returnedForMeSet = array_flip($returnedForMeIds);

        // إخفاء الطلبات المفتوحة التي لم تصل إلى مرحلة هذا المعتمد بعد (باستثناء الطلبات التي قدمها بنفسه)
        if ($actingLevel !== null) {
            $hiddenPipelineIds = $openItems
                ->filter(fn (ChangeRequest $cr): bool => ! isset($myTurnSet[$cr->request_id])
                    && ! isset($returnedForMeSet[$cr->request_id])
                    && (string) $cr->requested_by_user_id !== (string) $user->user_id)
                ->pluck('request_id')
                ->all();

            if (! empty($hiddenPipelineIds)) {
                $baseQuery->whereNotIn('request_id', $hiddenPipelineIds);
            }
        }

        $statsAgg = (clone $baseQuery)->toBase()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'in_review' THEN 1 ELSE 0 END) as in_review,
            SUM(CASE WHEN status IN ('applied', 'approved') THEN 1 ELSE 0 END) as applied,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
        ")->first();

        $overdueThreshold = now()->subHours(48);
        $overdueCount = $openItems
            ->filter(fn (ChangeRequest $cr): bool => isset($myTurnSet[$cr->request_id])
                && $cr->submitted_at
                && $cr->submitted_at->lt($overdueThreshold))
            ->count();

        $mineCount = (clone $baseQuery)->where('requested_by_user_id', $user->user_id)->count();
        $returnedMineCount = count($returnedForMeIds);

        $stats = [
            'total' => (int) ($statsAgg->total ?? 0),
            'pending' => (int) ($statsAgg->pending ?? 0),
            'in_review' => (int) ($statsAgg->in_review ?? 0),
            'my_turn' => count($myTurnIds),
            'returned_mine' => $returnedMineCount,
            'mine' => $mineCount,
            'applied' => (int) ($statsAgg->applied ?? 0),
            'rejected' => (int) ($statsAgg->rejected ?? 0),
            'overdue' => $overdueCount,
        ];

        $senderIds = (clone $baseQuery)
            ->whereNotNull('requested_by_user_id')
            ->distinct()
            ->pluck('requested_by_user_id')
            ->all();
        $senders = empty($senderIds)
            ? collect()
            : AppUser::with(['employee', 'roles', 'scopeUnit'])
                ->whereIn('user_id', $senderIds)
                ->orderBy('username')
                ->get();

        $query = clone $baseQuery;

        $hasExplicitFilter = $request->filled('status') || $request->filled('request_type') || $request->filled('competent_authority') || $request->filled('search');
        $defaultQueue = $hasExplicitFilter
            ? 'all'
            : ($returnedMineCount > 0 && empty($myTurnIds)
                ? 'returned'
                : ($actingLevel === null ? 'all' : 'my_turn'));
        $queueFilter = (string) $request->input('queue', $defaultQueue);
        if ($queueFilter === 'my_turn') {
            $query->whereIn('request_id', $myTurnIds ?: ['00000000-0000-0000-0000-000000000000']);
        } elseif ($queueFilter === 'returned') {
            $targetReturned = ! empty($returnedForMeIds)
                ? $returnedForMeIds
                : ($user->isSuperAdmin() ? $allReturnedIds : []);
            $query->whereIn('request_id', $targetReturned ?: ['00000000-0000-0000-0000-000000000000']);
        } elseif ($queueFilter === 'mine') {
            $query->where('requested_by_user_id', $user->user_id);
        }

        if ($request->filled('stage') && $request->input('stage') !== 'all') {
            $targetStage = (string) $request->input('stage');
            $stageIds = $openItems
                ->filter(fn (ChangeRequest $cr): bool => $resolveStage($cr) === $targetStage)
                ->pluck('request_id')
                ->all();
            $query->whereIn('request_id', $stageIds ?: ['00000000-0000-0000-0000-000000000000']);
        }

        if ($request->filled('sender_id') && $request->input('sender_id') !== 'all') {
            $query->where('requested_by_user_id', $request->input('sender_id'));
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('category') && $request->input('category') !== 'all') {
            $cat = (string) $request->input('category');
            match ($cat) {
                'document_upload' => $query->where(fn ($q) => $q->where('target_table', 'documents')->orWhere('request_type', 'document_attachment')),
                'academic_data' => $query->whereIn('target_table', ['academic_staff']),
                'rank_data' => $query->where('target_table', 'academic_rank_histories'),
                'admin_data' => $query->whereIn('target_table', ['administrative_staff', 'administrative_grade_histories']),
                'hourly_data' => $query->whereIn('target_table', ['hourly_contractors', 'contractor_contracts']),
                'qualification' => $query->where('target_table', 'employee_qualifications'),
                'decision' => $query->where('target_table', 'employee_decisions'),
                default => $query->where(fn ($q) => $q->whereNull('target_table')->orWhere('target_table', 'employees')),
            };
        }

        if ($request->filled('request_type') && $request->input('request_type') !== 'all') {
            $query->where('request_type', $request->input('request_type'));
        }

        if ($request->filled('competent_authority') && $request->input('competent_authority') !== 'all') {
            $auth = (string) $request->input('competent_authority');
            match ($auth) {
                'archive' => $query->where(fn ($q) => $q->where('target_table', 'documents')->orWhere('request_type', 'document_attachment')),
                'legal_affairs' => $query->where('target_table', 'employee_decisions'),
                'academic_affairs' => $query->where(function ($q): void {
                    $q->whereIn('target_table', ['academic_staff', 'academic_rank_histories'])
                        ->orWhereHas('employee', fn ($eq) => $eq->whereHas('academicStaff'))
                        ->orWhereRaw("requested_values->>'staff_type' IN ('academic', 'dual')");
                }),
                'hr' => $query->where(function ($q): void {
                    $q->whereIn('target_table', ['administrative_staff', 'administrative_grade_histories'])
                        ->orWhereHas('employee', fn ($eq) => $eq->whereHas('administrativeStaff'))
                        ->orWhereRaw("requested_values->>'staff_type' = 'administrative'");
                }),
                default => null,
            };
        }

        if ($request->input('sla') === 'overdue') {
            $query->whereIn('status', ['pending', 'in_review'])
                ->where('submitted_at', '<', now()->subHours(48));
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->whereHas('employee', function ($eq) use ($term) {
                    $eq->where('full_name_ar', 'like', "%{$term}%")
                        ->orWhere('employee_number', 'like', "%{$term}%");
                })->orWhereRaw("requested_values->>'full_name_ar' ILIKE ?", ["%{$term}%"])
                    ->orWhereRaw("requested_values->>'employee_number' ILIKE ?", ["%{$term}%"])
                    ->orWhereHas('requestedBy', function ($uq) use ($term) {
                        $uq->where('username', 'like', "%{$term}%")
                            ->orWhereHas('employee', fn ($ueq) => $ueq->where('full_name_ar', 'like', "%{$term}%"));
                    });
            });
        }

        $pagedRequests = BrowseLimitService::paginate($query->orderBy('submitted_at', 'desc'), $request, 15);
        $requests = $pagedRequests['paginator'];
        $requestsActualTotal = $pagedRequests['actualTotal'];
        $requestsCapReached = $pagedRequests['capReached'];
        foreach ($requests as $requestRow) {
            if (! array_key_exists($requestRow->request_id, $stageByRequestId)) {
                $stageByRequestId[$requestRow->request_id] = WorkflowService::currentStage($requestRow, $approverCandidates);
            }
        }

        $durationMs = round((hrtime(true) - $startedAt) / 1_000_000, 2);

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->boolean('ajax'))) {
            $canApproveCr = AppUser::canCurrent('change_requests.approve');
            $statusClasses = [
                'pending' => 'bg-white text-slate-700 border-slate-200',
                'in_review' => 'bg-white text-slate-700 border-slate-200',
                'approved' => 'bg-primary/5 text-primary border-primary/20',
                'applied' => 'bg-primary/5 text-primary border-primary/20',
                'rejected' => 'bg-white text-rose-700 border-rose-200',
            ];
            $statusDots = [
                'pending' => 'bg-amber-500',
                'in_review' => 'bg-primary',
                'approved' => 'bg-primary',
                'applied' => 'bg-primary',
                'rejected' => 'bg-rose-500',
            ];
            $statusLabels = [
                'pending' => 'بانتظار المراجعة',
                'in_review' => 'قيد المراجعة',
                'approved' => 'معتمد',
                'applied' => 'معتمد ومطبّق',
                'rejected' => 'مرفوض',
            ];
            $partialData = compact(
                'requests',
                'user',
                'myTurnIds',
                'stageByRequestId',
                'canApproveCr',
                'statusClasses',
                'statusDots',
                'statusLabels'
            );

            return response()->json([
                'ok' => true,
                'html' => view('change_requests.partials._rows', $partialData)->render(),
                'mobile_html' => view('change_requests.partials._mobile_cards', $partialData)->render(),
                'stats' => $stats,
                'total' => $requests->total(),
            ]);
        }

        return response()->view('change_requests.index', compact(
            'requests',
            'requestsActualTotal',
            'requestsCapReached',
            'stats',
            'user',
            'approverCandidates',
            'senders',
            'myTurnIds',
            'returnedForMeIds',
            'returnedMineCount',
            'queueFilter',
            'stageByRequestId',
        ))->header('Server-Timing', 'change_requests;dur='.$durationMs);
    }

    public function details(Request $request, string $id)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $changeRequest = WorkflowService::getScopedQuery($user)
            ->with([
                'employee.currentUnitAssignment.organizationalUnit.parent',
                'employee.latestUnitAssignment.organizationalUnit.parent',
                'employee.currentEmployment.jobTitle',
                'employee.latestEmployment.jobTitle',
                'requestedBy.roles',
                'requestedBy.scopeUnit',
                'requestedBy.employee.currentUnitAssignment.organizationalUnit',
                'requestedBy.employee.latestUnitAssignment.organizationalUnit',
                'requestedBy.employee.currentEmployment.jobTitle',
                'requestedBy.employee.latestEmployment.jobTitle',
                'approvals.approver',
            ])
            ->where('request_id', $id)
            ->first();

        if (! $changeRequest || ($changeRequest->employee && ! $user->canAccessEmployee($changeRequest->employee))) {
            return response()->json(['ok' => false, 'error' => 'الطلب غير موجود أو خارج نطاق صلاحيتك.'], 404);
        }
        $this->authorizePolicy($user, 'view', $changeRequest);

        $employee = $changeRequest->employee;
        $currentUnit = $employee?->current_unit;
        $targetBranch = $currentUnit?->rootBranchUnit();
        $targetUnitLabel = ($targetBranch && $currentUnit && $targetBranch->organizational_unit_id !== $currentUnit->organizational_unit_id
            ? $targetBranch->unit_name_ar.' — '
            : '').($currentUnit?->unit_name_ar ?? 'غير محدد');

        $reqUser = $changeRequest->requestedBy;
        $reqEmp = $reqUser?->employee;
        $reqUnit = $reqUser?->scopeUnit ?? $reqEmp?->current_unit;
        $reqBranch = $reqUnit?->rootBranchUnit();
        $reqUnitLabel = $reqUnit
            ? (($reqBranch && $reqBranch->organizational_unit_id !== $reqUnit->organizational_unit_id
                ? $reqBranch->unit_name_ar.' — '
                : '').$reqUnit->unit_name_ar)
            : 'إدارة النظام';
        $reqRoleLabel = $reqUser?->roles?->pluck('role_name')->filter()->implode('، ')
            ?: ($reqEmp?->active_employment?->jobTitle?->title_name_ar ?: 'مستخدم نظام');
        if ($reqEmp?->active_employment?->jobTitle?->title_name_ar && ! str_contains($reqRoleLabel, $reqEmp->active_employment->jobTitle->title_name_ar)) {
            $reqRoleLabel .= ' ('.$reqEmp->active_employment->jobTitle->title_name_ar.')';
        }
        $isOnBehalf = ! $reqUser?->employee_id || (string) $reqUser->employee_id !== (string) $changeRequest->employee_id;

        $reqValues = (array) ($changeRequest->requested_values ?? []);
        $attachment = null;
        if (! empty($reqValues['_staged_file']) && is_array($reqValues['_staged_file'])) {
            $attachment = [
                'available' => true,
                'file_name' => (string) ($reqValues['_staged_file']['original_file_name'] ?? 'وثيقة مرفقة'),
                'mime_type' => (string) ($reqValues['_staged_file']['mime_type'] ?? 'application/pdf'),
                'is_staged' => true,
                'url' => route('change_requests.attachment', $changeRequest->request_id),
            ];
        } elseif ($changeRequest->target_table === 'documents' && ! empty($changeRequest->target_record_id)) {
            $linkedDoc = Document::with('currentVersion')
                ->where('document_id', $changeRequest->target_record_id)
                ->first();
            if ($linkedDoc && $linkedDoc->currentVersion && $user->canAccessConfidentialDocument($linkedDoc)) {
                $attachment = [
                    'available' => true,
                    'file_name' => (string) ($linkedDoc->currentVersion->original_file_name ?: $linkedDoc->document_title),
                    'mime_type' => (string) ($linkedDoc->currentVersion->mime_type ?? 'application/pdf'),
                    'is_staged' => false,
                    'url' => route('change_requests.attachment', $changeRequest->request_id),
                ];
            }
        }

        $changes = $changeRequest->formatted_changes;
        $approvals = $changeRequest->approvals->map(fn ($approval) => [
            'level' => WorkflowService::levelLabel($approval->approval_level, $changeRequest->competent_authority),
            'approver' => $approval->approver?->display_name ?? $approval->approver?->username ?? '—',
            'action_code' => $approval->action,
            'action' => $approval->action === 'approved'
                ? 'موافقة'
                : ($approval->action === 'rejected'
                    ? 'رفض'
                    : ($approval->action === 'revision_requested'
                        ? 'إعادة للتعديل'
                        : ($approval->action === 'resubmitted' ? 'إعادة إرسال' : $approval->action))),
            'notes' => $approval->notes ?? '',
            'acted_at' => $approval->acted_at ? $approval->acted_at->format('Y-m-d H:i') : '',
        ])->values()->all();

        $editableValues = [];
        foreach ($reqValues as $k => $v) {
            if ($k === '_staged_file') {
                if (is_array($v) && ! empty($v['original_file_name'])) {
                    $editableValues['_staged_file_name'] = (string) $v['original_file_name'];
                }

                continue;
            }
            if (in_array($k, ['national_id', 'phone_number'], true) && is_string($v) && $v !== '') {
                try {
                    $v = EncryptionAtRestService::decryptString($v, 'pii') ?? $v;
                } catch (\Throwable) {
                    // keep encrypted placeholder if unreadable
                }
            }
            $editableValues[$k] = $v;
        }

        $isAccountRegistration = $changeRequest->request_type === 'accreditation' && $changeRequest->target_table === 'app_users';
        $requesterDisplayName = $isAccountRegistration
            ? trim((string) ($reqValues['full_name_ar'] ?? $reqUser?->username ?? '—'))
            : trim((string) ($reqUser?->display_name ?? ''));
        if ($requesterDisplayName === '' || $requesterDisplayName === '—') {
            $requesterDisplayName = (string) ($reqValues['full_name_ar'] ?? $reqUser?->username ?? '—');
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'reference' => $changeRequest->reference_code,
                'employee_name' => $isAccountRegistration
                    ? ((string) ($reqValues['full_name_ar'] ?? $requesterDisplayName))
                    : ($employee?->full_name_ar ?? 'غير محدد'),
                'employee_number' => $employee?->employee_number ?? 'بدون رقم',
                'staff_type' => $employee?->staff_type_label ?? '—',
                'unit_name' => $targetUnitLabel,
                'request_type' => $changeRequest->request_type_label,
                'raw_request_type' => $changeRequest->request_type,
                'target_table' => $changeRequest->target_table ?? '',
                'target_record_id' => $changeRequest->target_record_id ?? '',
                'change_category' => $changeRequest->change_category,
                'category' => $isAccountRegistration ? 'حسابات المستخدمين' : $changeRequest->category_label,
                'competent_authority' => $changeRequest->competent_authority_label,
                'requester' => $requesterDisplayName,
                'is_on_behalf' => $isAccountRegistration ? false : $isOnBehalf,
                'is_account_registration' => $isAccountRegistration,
                'requester_info' => [
                    'name' => $requesterDisplayName,
                    'role' => $isAccountRegistration ? 'مسجل ذاتياً (طلب حساب جديد)' : $reqRoleLabel,
                    'unit' => $isAccountRegistration ? 'بوابة إنشاء الحساب' : $reqUnitLabel,
                    'address' => trim((string) ($reqEmp?->address ?? '')),
                ],
                'target_info' => [
                    'name' => $isAccountRegistration
                        ? ((string) ($reqValues['full_name_ar'] ?? $requesterDisplayName))
                        : ($employee?->full_name_ar ?? 'غير محدد'),
                    'username' => (string) ($reqValues['username'] ?? $reqUser?->username ?? ''),
                    'employee_number' => $employee?->employee_number ?? 'بدون رقم',
                    'staff_type' => $isAccountRegistration ? 'حساب مستخدم' : ($employee?->staff_type_label ?? '—'),
                    'unit' => $isAccountRegistration ? 'غير مربوط بسجل وظيفي بعد' : $targetUnitLabel,
                ],
                'submitted_at' => $changeRequest->submitted_at?->format('Y-m-d H:i') ?? '—',
                'summary' => $changeRequest->action_summary,
                'notes' => $changeRequest->notes ?? '',
                'status' => $changeRequest->status,
                'is_returned_for_revision' => $changeRequest->isReturnedForRevision(),
                'revision_reason' => (string) ($changeRequest->revision_reason ?? ''),
                'rejection_reason' => (string) ($changeRequest->rejection_reason ?? ''),
                'changes' => $changes,
                'approvals' => $approvals,
                'attachment' => $attachment,
                'editable_values' => $editableValues,
                'fields_schema' => $this->schemaService->buildResubmitFieldSchema($changeRequest, $user),
            ],
        ]);
    }

    /**
     * معاينة الملف أو الوثيقة المرتبطة بطلب التعديل/الأرشفة للمراجع المعتمد.
     */
    public function previewAttachment(Request $request, string $id)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $changeRequest = WorkflowService::getScopedQuery($user)
            ->where('request_id', $id)
            ->first();

        if (! $changeRequest || ($changeRequest->employee && ! $user->canAccessEmployee($changeRequest->employee))) {
            abort(403, 'غير مصرح لك بمعاينة مرفق هذا الطلب.');
        }
        $this->authorizePolicy($user, 'view', $changeRequest);

        $reqValues = (array) ($changeRequest->requested_values ?? []);
        if (! empty($reqValues['_staged_file']) && is_array($reqValues['_staged_file'])) {
            $decoded = DocumentStorageService::decryptStagedWorkflowDocument($reqValues['_staged_file']);
            if (! $decoded) {
                abort(404, 'تعذر العثور على الملف المؤقت المرفق.');
            }
            $mime = in_array($decoded['mime'], ['application/pdf', 'image/jpeg', 'image/png'], true)
                ? $decoded['mime']
                : 'application/octet-stream';
            $disposition = str_starts_with($mime, 'application/pdf') || str_starts_with($mime, 'image/') ? 'inline' : 'attachment';
            $safeName = rawurlencode(preg_replace('/[\r\n\x00"]/', '_', basename($decoded['file_name'])) ?: 'attachment');

            return response($decoded['bytes'], 200, [
                'Content-Type' => $mime,
                'Content-Length' => (string) strlen($decoded['bytes']),
                'Content-Disposition' => "{$disposition}; filename*=UTF-8''{$safeName}",
                'Content-Security-Policy' => "default-src 'none'; script-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: blob:; object-src 'self'; frame-ancestors 'self'",
                'X-Frame-Options' => 'SAMEORIGIN',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Pragma' => 'no-cache',
            ]);
        }

        if ($changeRequest->target_table === 'documents' && ! empty($changeRequest->target_record_id)) {
            $doc = Document::with('currentVersion')
                ->where('document_id', $changeRequest->target_record_id)
                ->firstOrFail();
            if (! $user->canAccessConfidentialDocument($doc)) {
                abort(403, 'هذه الوثيقة سرية ولا تملك صلاحية الاطلاع عليها.');
            }
            if ($doc->currentVersion) {
                return app(ArchiveController::class)->preview($request, $doc->currentVersion->document_version_id);
            }
        }

        abort(404, 'لا توجد وثيقة مرفقة بهذا الطلب.');
    }

    /**
     * معاينة مسار الاعتماد التلقائي والمرشحين الفعليين قبل إرسال الطلب.
     */
    public function previewRoute(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,employee_id',
            'target_table' => 'nullable|string|max:100',
            'change_category' => 'nullable|string|max:50',
            'request_type' => 'nullable|string|max:50',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        $targetTable = $validated['target_table'] ?? 'employees';
        $category = $validated['change_category'] ?? match ($targetTable) {
            'academic_staff' => 'academic_data',
            'administrative_staff', 'administrative_grade_histories' => 'admin_data',
            'hourly_contractors', 'contractor_contracts' => 'hourly_data',
            'employee_organizational_units' => 'unit_data',
            'academic_rank_histories' => 'rank_data',
            'employment_records' => 'employment_data',
            'employee_qualifications' => 'qualification',
            'documents' => 'document_upload',
            default => 'personal_data',
        };
        if (! $user->canSubmitChangeRequestFor($employee, $targetTable, $category)) {
            return response()->json(['ok' => false, 'error' => 'خارج نطاق الصلاحية.'], 403);
        }
        $requestType = $validated['request_type'] ?? ($targetTable === 'documents' ? 'document_attachment' : 'modification');

        $routeInfo = WorkflowService::previewApprovalRoute($user, $employee, $category, $targetTable, $requestType);

        return response()->json([
            'ok' => true,
            'data' => $routeInfo,
        ]);
    }

    /**
     * تقديم طلب تعديل جديد مع التحقق من نطاق الوصول للموظف المستهدف.
     */
    public function store(StoreChangeRequestRequest $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $request->validated();
        $employee = Employee::findOrFail($validated['employee_id']);

        $targetTable = $validated['target_table'] ?? null;
        $targetRecordId = $validated['target_record_id'] ?? null;
        $this->authorizePolicy($user, 'createChangeRequest', [$employee, $targetTable, $validated['change_category']]);
        $requestedValues = $validated['requested_values'];
        foreach (array_keys($requestedValues) as $reqKey) {
            if (is_string($reqKey) && str_starts_with($reqKey, '_') && $reqKey !== '_employee_ids') {
                unset($requestedValues[$reqKey]);
            }
        }

        if ($rejection = $this->authorizeChangeRequestMutation(
            $user,
            $targetTable,
            $requestedValues,
            $validated['change_category'],
            $employee
        )) {
            return $rejection;
        }

        if ($targetTable === 'documents' && empty($targetRecordId) && ! $request->hasFile('document_file')) {
            return back()->withErrors([
                'document_file' => 'يجب إرفاق ملف الوثيقة الرقمي (PDF أو صورة) عند طلب أرشفة وثيقة جديدة.',
            ])->withInput();
        }

        $payloadErrors = WorkflowService::validateChangeRequestPayload(
            $employee,
            $targetTable,
            $targetRecordId,
            $requestedValues,
            $validated['change_category']
        );
        if (! empty($payloadErrors)) {
            return back()->withErrors($payloadErrors)->withInput();
        }

        if ($request->hasFile('document_file')) {
            $requestedValues['_staged_file'] = DocumentStorageService::stagePendingWorkflowDocument(
                $employee,
                $request->file('document_file')
            );
        }

        $resolvedRequestType = $validated['request_type']
            ?? ($targetTable === 'documents' && empty($targetRecordId) ? 'document_attachment' : 'modification');
        $resolvedChannel = $validated['request_channel']
            ?? (($user->isFacultyAdmin() || $user->isDeptAdmin() || $user->isUnitAdmin()) ? 'college_office' : 'web_portal');

        $createdRequest = WorkflowService::submitChangeRequest(
            $user,
            $employee,
            $validated['change_category'],
            $requestedValues,
            $targetTable,
            $targetRecordId,
            null,
            $validated['notes'] ?? null,
            $resolvedRequestType,
            $validated['competent_authority'] ?? null,
            $resolvedChannel
        );

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'change_requests',
            (string) $user->user_id,
            $employee?->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null
        ));

        $successMsg = 'تم تقديم الطلب وتوجيهه تلقائياً حسب السلم الإداري والاختصاص بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $successMsg, 'request_id' => $createdRequest->request_id]);
        }

        return back()->with('success', $successMsg);
    }

    /**
     * معالجة واعتماد أو رفض طلب التعديل والتوقيع الرقمي.
     * المستوى يُحدَّد تلقائياً من صلاحية المستخدم — لا يقبل من المدخل.
     */
    public function process(ProcessChangeRequestRequest $request, $id)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $request->validated();
        $changeRequest = ChangeRequest::with(['employee.unitAssignments', 'requestedBy.roles.permissions', 'approvals'])->findOrFail($id);

        if (! $changeRequest->employee && ! ($changeRequest->request_type === 'accreditation' && in_array($changeRequest->target_table, ['employees', 'app_users'], true))) {
            abort(404, 'ملف الكادر المرتبط بالطلب غير موجود.');
        }
        $this->authorizePolicy($user, 'approve', $changeRequest);

        // عزل النطاق المكاني وفق الوحدة الفعلية الحالية؛ بينما يُحال عدم تطابق الجهة المختصة أو الفئة الوظيفية إلى محرك الاعتماد لإرجاع رسالة خطأ واضحة
        if ($user->isSelfOnly()) {
            if ($changeRequest->employee_id !== $user->employee_id) {
                abort(403, 'غير مصرح لك بمعالجة طلب تعديل خارج نطاق وحدتك الإدارية.');
            }
        } elseif (! $user->isSuperAdmin() && $user->accessibleUnitIds() !== null) {
            $activeUnitId = $changeRequest->employee?->active_unit_assignment?->organizational_unit_id
                ?? ($changeRequest->requested_values['organizational_unit_id'] ?? null);
            if (! $activeUnitId || ! in_array($activeUnitId, $user->accessibleUnitIds() ?? [], true)) {
                abort(403, 'غير مصرح لك بمعالجة طلب تعديل خارج نطاق وحدتك الإدارية.');
            }
        }

        // تحديد مستوى الاعتماد تلقائياً من صلاحية المستخدم
        $level = WorkflowService::resolveApprovalLevel($user);
        if (! $level) {
            return back()->with('error', 'لا تملك صلاحية اعتماد الطلبات في أي مرحلة من التسلسل.');
        }

        $action = $validated['action'];

        try {
            WorkflowService::processApproval(
                $changeRequest,
                $user,
                $action,
                $level,
                $validated['notes'] ?? null,
                $validated['digital_signature'] ?? null
            );
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        $freshRequest = $changeRequest->fresh();
        $unitId = $changeRequest->employee?->active_unit_assignment?->organizational_unit_id
            ?? ($changeRequest->requested_values['organizational_unit_id'] ?? null);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'change_requests',
            (string) $user->user_id,
            $unitId ? (string) $unitId : null
        ));

        if ($level === 'system' && $action === 'approved' && $changeRequest->employee_id) {
            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'employees',
                (string) $user->user_id,
                $unitId ? (string) $unitId : null
            ));
        }

        $approvedMsg = $level === 'system'
            ? 'تم الاعتماد النهائي من مدير النظام وتطبيق التعديلات على السجلات المعنية بنجاح.'
            : 'تم تسجيل موافقتك ورفع الطلب للمرحلة التالية في التسلسل.';

        $actionMessages = [
            'approved' => $approvedMsg,
            'rejected' => 'تم رفض طلب التعديل وتوثيق السبب في السجل.',
            'revision_requested' => 'تم إعادة الطلب للمراجعة وتعديل البيانات من مقدم الطلب.',
        ];
        $msg = $actionMessages[$action] ?? 'تمت معالجة الإجراء بنجاح.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }

    /**
     * تعديل وإعادة تقديم طلب مُعاد للمراجعة (revision_requested).
     */
    public function resubmit(Request $request, string $id)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $changeRequest = ChangeRequest::with(['employee', 'approvals'])->findOrFail($id);
        if ((string) $changeRequest->requested_by_user_id !== (string) $user->user_id) {
            abort(403, 'تعديل الطلب وإعادة إرساله متاح لمقدم الطلب فقط.');
        }
        $this->authorizePolicy($user, 'update', $changeRequest);

        $validated = $request->validate([
            'requested_values' => 'nullable|array|min:1',
            'proposed_changes_raw' => 'nullable|string',
            'notes' => 'nullable|string|max:1000',
            'document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ]);

        $requestedValues = $validated['requested_values'] ?? null;
        if (empty($requestedValues) && ! empty($validated['proposed_changes_raw'])) {
            $decoded = json_decode($validated['proposed_changes_raw'], true);
            if (is_array($decoded)) {
                $requestedValues = $decoded;
            }
        }

        $isAccreditationWithoutEmployee = $changeRequest->request_type === 'accreditation'
            && $changeRequest->employee === null
            && in_array($changeRequest->target_table, ['employees', 'app_users'], true);

        if (empty($requestedValues) || (! $changeRequest->employee && ! $isAccreditationWithoutEmployee)) {
            $msg = 'يجب إدخال القيم المعدلة بشكل صحيح قبل إعادة الإرسال.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        foreach (array_keys($requestedValues) as $reqKey) {
            if (is_string($reqKey) && str_starts_with($reqKey, '_') && $reqKey !== '_employee_ids') {
                unset($requestedValues[$reqKey]);
            }
        }
        if ($changeRequest->employee) {
            if ($rejection = $this->authorizeChangeRequestMutation(
                $user,
                $changeRequest->target_table,
                $requestedValues,
                $changeRequest->change_category,
                $changeRequest->employee
            )) {
                return $rejection;
            }

            $payloadErrors = WorkflowService::validateChangeRequestPayload(
                $changeRequest->employee,
                $changeRequest->target_table,
                $changeRequest->target_record_id,
                $requestedValues,
                $changeRequest->change_category
            );
            if (! empty($payloadErrors)) {
                $firstErr = collect($payloadErrors)->flatten()->first() ?: 'توجد قيم غير صالحة في الطلب.';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $firstErr, 'errors' => $payloadErrors], 422);
                }

                return back()->withErrors($payloadErrors)->withInput();
            }
        }

        $existingStaged = is_array($changeRequest->requested_values) ? ($changeRequest->requested_values['_staged_file'] ?? null) : null;
        if ($request->hasFile('document_file') && $changeRequest->employee) {
            $requestedValues['_staged_file'] = DocumentStorageService::stagePendingWorkflowDocument(
                $changeRequest->employee,
                $request->file('document_file')
            );
        } elseif ($existingStaged) {
            $requestedValues['_staged_file'] = $existingStaged;
        }

        try {
            WorkflowService::resubmitChangeRequest(
                $changeRequest,
                $user,
                $requestedValues,
                $validated['notes'] ?? null
            );
            if ($request->hasFile('document_file') && is_array($existingStaged)) {
                DocumentStorageService::deleteStagedWorkflowDocument($existingStaged);
            }
        } catch (\RuntimeException $e) {
            if ($request->hasFile('document_file') && ! empty($requestedValues['_staged_file'])) {
                DocumentStorageService::deleteStagedWorkflowDocument($requestedValues['_staged_file']);
            }

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'change_requests',
            (string) $user->user_id,
            $changeRequest->employee?->current_unit?->organizational_unit_id ? (string) $changeRequest->employee->current_unit->organizational_unit_id : null
        ));

        $resubmitMsg = 'تم تعديل الطلب وإعادة إرساله لدورة المراجعة والاعتماد.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $resubmitMsg]);
        }

        return back()->with('success', $resubmitMsg);
    }

    /**
     * عرض وطباعة خلاصة طلب التعديل الرسمية ومسار الموافقات (Stage 7).
     */
    public function print(Request $request, string $id)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $changeRequest = WorkflowService::getScopedQuery($user)
            ->with([
                'employee.currentUnitAssignment.organizationalUnit.parent',
                'requestedBy.employee',
                'approvals.approver.employee',
            ])->findOrFail($id);
        $this->authorizePolicy($user, 'view', $changeRequest);

        if ($changeRequest->employee && ! $user->canAccessEmployee($changeRequest->employee)) {
            abort(403, 'غير مصرح لك بعرض أو طباعة طلب تعديل خارج نطاق وحدتك.');
        }

        return view('change_requests.print', [
            'req' => $changeRequest,
        ]);
    }

    /**
     * اعتماد أو رفض دفعة من طلبات التعديل المفتوحة دفعة واحدة.
     * المستوى يُحدَّد تلقائياً من صلاحية المستخدم.
     */
    public function bulkProcess(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'request_ids' => 'required|array|min:1|max:100',
            'request_ids.*' => 'uuid',
            'action' => 'required|in:approved,rejected',
            'notes' => 'nullable|string|max:1000',
            'digital_signature' => 'nullable|string|max:200',
        ]);

        // تحديد المستوى تلقائياً
        $level = WorkflowService::resolveApprovalLevel($user);
        if (! $level) {
            return back()->with('error', 'لا تملك صلاحية اعتماد الطلبات في أي مرحلة من التسلسل.');
        }

        $items = ChangeRequest::with(['employee.unitAssignments', 'requestedBy.roles.permissions', 'approvals'])
            ->whereIn('request_id', $validated['request_ids'])
            ->get();
        if ($items->isEmpty()) {
            return back()->with('error', 'لم يتم العثور على طلبات مطابقة.');
        }

        foreach ($items as $cr) {
            $this->authorizePolicy($user, 'approve', $cr);
            if (! WorkflowService::userCanAccessChangeRequestTarget($user, $cr)) {
                abort(403, 'تضمن التحديد طلباً يخص كادراً خارج نطاق صلاحيتك الإدارية.');
            }
        }

        $processedCount = 0;
        $failedCount = 0;
        RealtimeDispatcher::withoutBurst(function () use ($items, $user, $validated, $level, &$processedCount, &$failedCount): void {
            foreach ($items as $cr) {
                if (in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
                    continue;
                }
                try {
                    WorkflowService::processApproval(
                        $cr,
                        $user,
                        $validated['action'],
                        $level,
                        $validated['notes'] ?? 'معالجة جماعية عبر مسار الموافقات',
                        $validated['digital_signature'] ?? $user->username
                    );
                    $processedCount++;
                } catch (\RuntimeException) {
                    $failedCount++;
                }
            }
        });

        if ($processedCount === 0 && $failedCount > 0) {
            $errMsg = 'تعذر تطبيق الطلبات المحددة بسبب تعارض بياناتها مع قيود قاعدة البيانات أو عدم وصولها لمرحلتك بعد.';

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $errMsg], 422)
                : back()->with('error', $errMsg);
        }

        if ($processedCount === 0) {
            $errMsg = 'جميع الطلبات المحددة مغلقة مسبقاً أو لم تصل بعد لمرحلتك في التسلسل.';

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $errMsg], 422)
                : back()->with('error', $errMsg);
        }

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'change_requests',
            (string) $user->user_id
        ));

        if ($level === 'system' && $validated['action'] === 'approved') {
            RealtimeDispatcher::dispatch(new SidebarTabUpdated('employees', (string) $user->user_id));
        }

        $verb = $validated['action'] === 'approved'
            ? ($level === 'system' ? 'الاعتماد النهائي وتطبيق' : 'موافقة ورفع')
            : 'رفض';
        $suffix = $failedCount > 0 ? " (تعذر تطبيق {$failedCount} طلب لتعارض قيود البيانات)" : '';
        $successMsg = "تم {$verb} ({$processedCount}) طلب تعديل بنجاح.{$suffix}";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $successMsg]);
        }

        return back()->with('success', $successMsg);
    }

    /**
     * التحقق من نطاق الوحدة والفئة الوظيفية والحقول الحساسة عند تقديم أو إعادة تقديم طلب التعديل.
     *
     * @param  array<string, mixed>  $requestedValues
     */
    private function authorizeChangeRequestMutation(
        AppUser $user,
        ?string $targetTable,
        array $requestedValues,
        ?string $category,
        ?Employee $employee = null
    ): ?RedirectResponse {
        if ($targetTable === 'employee_organizational_units' && ! empty($requestedValues['organizational_unit_id'])) {
            if (! $user->canAccessUnit((string) $requestedValues['organizational_unit_id'])) {
                abort(403, 'لا تملك صلاحية طلب نقل أو تكليف كادر لوحدة تنظيمية خارج نطاقك الإداري.');
            }
        }

        $requiredStaffType = match (true) {
            in_array($targetTable, ['academic_staff', 'academic_rank_histories'], true) || in_array($category, ['academic_data', 'rank_data'], true) => 'academic',
            in_array($targetTable, ['administrative_staff', 'administrative_grade_histories'], true) || $category === 'admin_data' => 'administrative',
            in_array($targetTable, ['hourly_contractors', 'contractor_contracts'], true) || $category === 'hourly_data' => 'hourly',
            default => null,
        };

        $hourlyClassification = null;
        if ($requiredStaffType === 'hourly') {
            $rawClass = $requestedValues['job_classification']
                ?? $employee?->hourlyContractor?->job_classification
                ?? null;
            $hourlyClassification = is_scalar($rawClass) ? (string) $rawClass : null;
        }

        if ($requiredStaffType !== null && ! $user->isSuperAdmin() && ! $user->isSelfOnly()) {
            if (! $user->canAccessStaffType($requiredStaffType, $hourlyClassification)) {
                abort(403, 'لا تملك صلاحية تقديم طلب تعديل لهذه الفئة الوظيفية خارج نطاقك النوعي.');
            }
        }

        if (($targetTable === 'employees' || $targetTable === null || $targetTable === '')
            && array_key_exists('approval_status', $requestedValues)) {
            return back()->withErrors([
                'requested_values' => 'لم يعد حقل حالة الاعتماد (approval_status) مدعوماً؛ يتم اعتماد الطلبات عبر مسار الإنشاء أو التعديل المؤجل مباشرة.',
            ])->withInput();
        }

        if ($targetTable === 'documents' && ! $user->canViewConfidentialDocuments()) {
            if (array_key_exists('is_confidential', $requestedValues)) {
                abort(403, 'لا تملك صلاحية تعديل درجة سرية الوثائق.');
            }
            $targetDocId = (string) (request()->input('target_record_id') ?? '');
            if ($targetDocId !== '' && Str::isUuid($targetDocId)) {
                $existingDoc = Document::find($targetDocId);
                if ($existingDoc && ! $user->canAccessConfidentialDocument($existingDoc)) {
                    abort(403, 'لا تملك صلاحية طلب تعديل وثيقة سرية.');
                }
            }
        }

        return null;
    }
}
