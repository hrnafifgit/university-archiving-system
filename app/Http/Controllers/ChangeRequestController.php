<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProcessChangeRequestRequest;
use App\Http\Requests\StoreChangeRequestRequest;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Services\WorkflowService;
use Illuminate\Http\Request;

class ChangeRequestController extends Controller
{
    /**
     * قائمة طلبات التعديل والموافقات الرقمية المفلترة بحسب النطاق.
     */
    public function index(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $baseQuery = WorkflowService::getScopedQuery($user);
        $approverCandidates = WorkflowService::activeApproverCandidates();

        $openItems = (clone $baseQuery)->whereIn('status', ['pending', 'in_review'])->get();
        $stageByRequestId = [];
        $resolveStage = static function (ChangeRequest $cr) use (&$stageByRequestId, $approverCandidates): ?string {
            if (! array_key_exists($cr->request_id, $stageByRequestId)) {
                $stageByRequestId[$cr->request_id] = WorkflowService::currentStage($cr, $approverCandidates);
            }

            return $stageByRequestId[$cr->request_id];
        };

        $actingLevel = WorkflowService::actingApprovalLevel($user);
        $myTurnIds = [];
        if ($actingLevel !== null) {
            foreach ($openItems as $cr) {
                if ($cr->requested_by_user_id === $user->user_id && ! $user->isSuperAdmin()) {
                    continue;
                }
                if (! $cr->employee || ! $user->canAccessEmployee($cr->employee)) {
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

        // إخفاء الطلبات المفتوحة التي لم تصل إلى مرحلة هذا المسؤول بعد (باستثناء الطلبات التي قدمها بنفسه)
        if (! $user->isSelfOnly()) {
            $hiddenPipelineIds = $openItems
                ->filter(fn (ChangeRequest $cr): bool => ! isset($myTurnSet[$cr->request_id])
                    && $cr->requested_by_user_id !== $user->user_id)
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

        $stats = [
            'total' => (int) ($statsAgg->total ?? 0),
            'pending' => (int) ($statsAgg->pending ?? 0),
            'in_review' => (int) ($statsAgg->in_review ?? 0),
            'my_turn' => count($myTurnIds),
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
        $defaultQueue = ($user->isSelfOnly() || $hasExplicitFilter) ? 'all' : 'my_turn';
        $queueFilter = (string) $request->input('queue', $defaultQueue);
        if ($queueFilter === 'my_turn') {
            $query->whereIn('request_id', $myTurnIds ?: ['00000000-0000-0000-0000-000000000000']);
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
            $query->where('change_category', $request->input('category'));
        }

        if ($request->filled('request_type') && $request->input('request_type') !== 'all') {
            $query->where('request_type', $request->input('request_type'));
        }

        if ($request->filled('competent_authority') && $request->input('competent_authority') !== 'all') {
            $query->where('competent_authority', $request->input('competent_authority'));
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
                })->orWhereHas('requestedBy', function ($uq) use ($term) {
                    $uq->where('username', 'like', "%{$term}%")
                        ->orWhereHas('employee', fn ($ueq) => $ueq->where('full_name_ar', 'like', "%{$term}%"));
                });
            });
        }

        $requests = $query->orderBy('submitted_at', 'desc')->paginate(15)->withQueryString();

        return view('change_requests.index', compact(
            'requests',
            'stats',
            'user',
            'approverCandidates',
            'senders',
            'myTurnIds'
        ));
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

        if (! $user->canAccessEmployee($employee)) {
            return back()->with('error', 'غير مصرح لك بتقديم طلب تعديل على ملف خارج نطاق صلاحيتك الإدارية.');
        }

        $payloadErrors = WorkflowService::validateChangeRequestPayload(
            $employee,
            $validated['target_table'] ?? null,
            $validated['target_record_id'] ?? null,
            $validated['requested_values'],
            $validated['change_category']
        );
        if (! empty($payloadErrors)) {
            return back()->withErrors($payloadErrors)->withInput();
        }

        WorkflowService::submitChangeRequest(
            $user,
            $employee,
            $validated['change_category'],
            $validated['requested_values'],
            $validated['target_table'] ?? null,
            $validated['target_record_id'] ?? null,
            $validated['old_values'] ?? null,
            $validated['notes'] ?? null,
            $validated['request_type'] ?? 'modification',
            $validated['competent_authority'] ?? null,
            $validated['request_channel'] ?? 'web_portal'
        );

        return back()->with('success', 'تم تقديم طلب التعديل بنجاح، وتم إدراجه في مسار التدقيق والمراجعة.');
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

        if (! $changeRequest->employee) {
            abort(404, 'ملف الكادر المرتبط بالطلب غير موجود.');
        }

        // عزل النطاق المكاني
        if ($user->isSelfOnly()) {
            if ($changeRequest->employee_id !== $user->employee_id) {
                abort(403, 'غير مصرح لك بمعالجة طلب تعديل خارج نطاق وحدتك الإدارية.');
            }
        } elseif (! $user->isSuperAdmin() && $user->accessibleUnitIds() !== null) {
            $unitIds = $changeRequest->employee->unitAssignments->pluck('organizational_unit_id')->all();
            if (empty(array_intersect($unitIds, $user->accessibleUnitIds() ?? []))) {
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
            return back()->with('error', $e->getMessage());
        }

        $approvedMsg = $level === 'system'
            ? 'تم الاعتماد النهائي من مدير النظام وتطبيق التعديلات على السجلات المعنية بنجاح.'
            : 'تم تسجيل موافقتك ورفع الطلب للمرحلة التالية في التسلسل.';

        $actionMessages = [
            'approved' => $approvedMsg,
            'rejected' => 'تم رفض طلب التعديل وتوثيق السبب في السجل.',
            'revision_requested' => 'تم إعادة الطلب للمراجعة وتعديل البيانات من مقدم الطلب.',
        ];

        return back()->with('success', $actionMessages[$action] ?? 'تمت معالجة الإجراء بنجاح.');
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
        if ($changeRequest->requested_by_user_id !== $user->user_id && ! $user->isSuperAdmin()) {
            abort(403, 'غير مصرح لك بتعديل هذا الطلب.');
        }

        $validated = $request->validate([
            'requested_values' => 'nullable|array|min:1',
            'proposed_changes_raw' => 'nullable|string',
            'notes' => 'nullable|string|max:1000',
        ]);

        $requestedValues = $validated['requested_values'] ?? null;
        if (empty($requestedValues) && ! empty($validated['proposed_changes_raw'])) {
            $decoded = json_decode($validated['proposed_changes_raw'], true);
            if (is_array($decoded)) {
                $requestedValues = $decoded;
            }
        }

        if (empty($requestedValues) || ! $changeRequest->employee) {
            return back()->with('error', 'يجب إدخال القيم المعدلة بشكل صحيح قبل إعادة الإرسال.');
        }

        $payloadErrors = WorkflowService::validateChangeRequestPayload(
            $changeRequest->employee,
            $changeRequest->target_table,
            $changeRequest->target_record_id,
            $requestedValues,
            $changeRequest->change_category
        );
        if (! empty($payloadErrors)) {
            return back()->withErrors($payloadErrors)->withInput();
        }

        try {
            WorkflowService::resubmitChangeRequest(
                $changeRequest,
                $user,
                $requestedValues,
                $validated['notes'] ?? null
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'تم تعديل الطلب وإعادة إرساله لدورة المراجعة والاعتماد.');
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

        $changeRequest = ChangeRequest::with([
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'requestedBy.employee',
            'approvals.approver.employee',
        ])->findOrFail($id);

        $isOwner = $changeRequest->requested_by_user_id === $user->user_id
            || ($user->employee_id && $changeRequest->employee_id === $user->employee_id);

        if (! $isOwner && (! $changeRequest->employee || ! $user->canAccessEmployee($changeRequest->employee))) {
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
            if (! $cr->employee || ! $user->canAccessEmployee($cr->employee)) {
                abort(403, 'تضمن التحديد طلباً يخص كادراً خارج نطاق صلاحيتك الإدارية.');
            }
        }

        $processedCount = 0;
        $failedCount = 0;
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

        if ($processedCount === 0 && $failedCount > 0) {
            return back()->with('error', 'تعذر تطبيق الطلبات المحددة بسبب تعارض بياناتها مع قيود قاعدة البيانات أو عدم وصولها لمرحلتك بعد.');
        }

        if ($processedCount === 0) {
            return back()->with('error', 'جميع الطلبات المحددة مغلقة مسبقاً أو لم تصل بعد لمرحلتك في التسلسل.');
        }

        $verb = $validated['action'] === 'approved'
            ? ($level === 'system' ? 'الاعتماد النهائي وتطبيق' : 'موافقة ورفع')
            : 'رفض';
        $suffix = $failedCount > 0 ? " (تعذر تطبيق {$failedCount} طلب لتعارض قيود البيانات)" : '';

        return back()->with('success', "تم {$verb} ({$processedCount}) طلب تعديل بنجاح.{$suffix}");
    }
}
