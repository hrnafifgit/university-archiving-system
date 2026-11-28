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
        if (!$user) {
            return redirect()->route('login');
        }

        $baseQuery = WorkflowService::getScopedQuery($user);
        $approverCandidates = WorkflowService::activeApproverCandidates();

        $openItems = (clone $baseQuery)->whereIn('status', ['pending', 'in_review'])->get();
        $myTurnIds = $openItems
            ->filter(fn (ChangeRequest $cr) => WorkflowService::isWaitingForUser($cr, $user, $approverCandidates))
            ->pluck('request_id')
            ->all();

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'in_review' => (clone $baseQuery)->where('status', 'in_review')->count(),
            'my_turn' => count($myTurnIds),
            'in_pipeline' => max(0, $openItems->count() - count($myTurnIds)),
            'applied' => (clone $baseQuery)->whereIn('status', ['applied', 'approved'])->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
            'overdue' => (clone $baseQuery)
                ->whereIn('status', ['pending', 'in_review'])
                ->where('submitted_at', '<', now()->subHours(48))
                ->count(),
        ];

        $senderIds = (clone $baseQuery)
            ->whereNotNull('requested_by_user_id')
            ->distinct()
            ->pluck('requested_by_user_id')
            ->all();
        $senders = AppUser::with(['employee', 'roles', 'scopeUnit'])
            ->whereIn('user_id', $senderIds)
            ->orderBy('username')
            ->get();

        $query = clone $baseQuery;

        $queueFilter = (string) $request->input('queue', 'all');
        if ($queueFilter === 'my_turn') {
            $query->whereIn('request_id', $myTurnIds ?: ['00000000-0000-0000-0000-000000000000']);
        } elseif ($queueFilter === 'in_pipeline') {
            $query->whereIn('status', ['pending', 'in_review']);
            if (! empty($myTurnIds)) {
                $query->whereNotIn('request_id', $myTurnIds);
            }
        }

        if ($request->filled('stage') && $request->input('stage') !== 'all') {
            $targetStage = (string) $request->input('stage');
            $stageIds = $openItems
                ->filter(fn (ChangeRequest $cr) => WorkflowService::currentStage($cr, $approverCandidates) === $targetStage)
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
        if (!$user) {
            return redirect()->route('login');
        }

        $validated = $request->validated();
        $employee = Employee::findOrFail($validated['employee_id']);

        if (!$user->canAccessEmployee($employee)) {
            return back()->with('error', 'غير مصرح لك بتقديم طلب تعديل على ملف خارج نطاق صلاحيتك الإدارية.');
        }

        $payloadErrors = WorkflowService::validateChangeRequestPayload(
            $employee,
            $validated['target_table'] ?? null,
            $validated['target_record_id'] ?? null,
            $validated['requested_values'],
            $validated['change_category']
        );
        if (!empty($payloadErrors)) {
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
     */
    public function process(ProcessChangeRequestRequest $request, $id)
    {
        $user = AppUser::current($request);
        if (!$user) {
            return redirect()->route('login');
        }

        $validated = $request->validated();
        $changeRequest = ChangeRequest::with(['employee.unitAssignments', 'requestedBy.roles.permissions', 'approvals'])->findOrFail($id);

        if (!$changeRequest->employee || !$user->canAccessEmployee($changeRequest->employee)) {
            abort(403, 'غير مصرح لك بمعالجة طلب تعديل خارج نطاق وحدتك الإدارية.');
        }

        $level = $validated['approval_level'];
        if ($err = WorkflowService::validateProcessAction($user, $changeRequest, $validated['action'], $level)) {
            return back()->with('error', $err['message']);
        }

        try {
            WorkflowService::processApproval(
                $changeRequest,
                $user,
                $validated['action'],
                $level,
                $validated['notes'] ?? null,
                $validated['digital_signature'] ?? null
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $approvedMsg = $level === 'system'
            ? 'تم الاعتماد النهائي من مدير النظام وتطبيق التعديلات على السجلات المعنية بنجاح.'
            : 'تم تسجيل موافقتك ورفع الطلب للمرحلة التالية في التسلسل (بانتظار الاعتماد النهائي من مدير النظام).';

        $actionMessages = [
            'approved' => $approvedMsg,
            'rejected' => 'تم رفض طلب التعديل وتوثيق السبب.',
            'revision_requested' => 'تم طلب مراجعة وتعديل البيانات من مقدم الطلب.',
            'forwarded' => 'تم تمرير الطلب إلى المستوى الإداري الأعلى بنجاح.',
        ];

        return back()->with('success', $actionMessages[$validated['action']] ?? 'تمت معالجة الإجراء بنجاح.');
    }

    /**
     * عرض وطباعة خلاصة طلب التعديل الرسمية ومسار الموافقات (Stage 7).
     */
    public function print(Request $request, string $id)
    {
        $user = AppUser::current($request);
        if (!$user) {
            return redirect()->route('login');
        }

        $changeRequest = ChangeRequest::with([
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'requestedBy.employee',
            'approvals.approver.employee',
        ])->findOrFail($id);

        $isOwner = $changeRequest->requested_by_user_id === $user->user_id
            || ($user->employee_id && $changeRequest->employee_id === $user->employee_id);

        if (!$isOwner && (!$changeRequest->employee || !$user->canAccessEmployee($changeRequest->employee))) {
            abort(403, 'غير مصرح لك بعرض أو طباعة طلب تعديل خارج نطاق وحدتك.');
        }

        return view('change_requests.print', [
            'req' => $changeRequest,
        ]);
    }

    /**
     * اعتماد أو رفض دفعة من طلبات التعديل المفتوحة دفعة واحدة (Stage 7).
     */
    public function bulkProcess(Request $request)
    {
        $user = AppUser::current($request);
        if (!$user) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'request_ids' => 'required|array|min:1|max:100',
            'request_ids.*' => 'uuid',
            'action' => 'required|in:approved,rejected',
            'approval_level' => 'required|in:dept,faculty,university,system',
            'notes' => 'nullable|string|max:1000',
            'digital_signature' => 'nullable|string|max:200',
        ]);

        $level = $validated['approval_level'];
        if ($levelError = $this->authorizeLevelForUser($user, $level)) {
            return back()->with('error', $levelError);
        }

        $items = ChangeRequest::with(['employee.unitAssignments', 'requestedBy.roles.permissions', 'approvals'])
            ->whereIn('request_id', $validated['request_ids'])
            ->get();
        if ($items->isEmpty()) {
            return back()->with('error', 'لم يتم العثور على طلبات مطابقة.');
        }

        foreach ($items as $cr) {
            if (!$cr->employee || !$user->canAccessEmployee($cr->employee)) {
                abort(403, 'تضمن التحديد طلباً يخص كادراً خارج نطاق صلاحيتك الإدارية.');
            }
            if (!in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
                if ($err = WorkflowService::validateProcessAction($user, $cr, $validated['action'], $level)) {
                    return back()->with('error', $err['message']);
                }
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
            return back()->with('error', 'تعذر تطبيق الطلبات المحددة بسبب تعارض بياناتها مع قيود قاعدة البيانات.');
        }

        if ($processedCount === 0) {
            return back()->with('error', 'جميع الطلبات المحددة مغلقة مسبقاً.');
        }

        $verb = $validated['action'] === 'approved'
            ? ($level === 'system' ? 'الاعتماد النهائي وتطبيق' : 'موافقة ورفع')
            : 'رفض';
        $suffix = $failedCount > 0 ? " (تعذر تطبيق {$failedCount} طلب لتعارض قيود البيانات)" : '';

        return back()->with('success', "تم {$verb} ({$processedCount}) طلب تعديل بنجاح.{$suffix}");
    }

    private function authorizeLevelForUser(AppUser $user, string $level): ?string
    {
        if (!in_array($level, WorkflowService::allowedApprovalLevels($user), true)) {
            return 'مستوى الاعتماد المحدد يتجاوز نطاق صلاحيتك الإدارية.';
        }

        return null;
    }
}
