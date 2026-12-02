<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChangeRequestResource;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * API v1 — طلبات التعديل وسير العمل
 *
 * GET  /api/v1/change-requests — قائمة الطلبات المصرح بها حسب النطاق
 * POST /api/v1/change-requests — تقديم طلب تعديل جديد
 */
class ApiChangeRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $perPage = max(1, min((int) $request->input('per_page', 25), 100));

        $query = WorkflowService::getScopedQuery($user);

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

        $requestedStatus = $request->filled('status') ? (string) $request->input('status') : 'all';
        $mayContainOpen = $requestedStatus === 'all' || in_array($requestedStatus, ['pending', 'in_review'], true);
        $wantsMyTurn = $request->input('queue') === 'my_turn';

        if ((! $user->isSelfOnly() && $mayContainOpen) || $wantsMyTurn) {
            $candidates = WorkflowService::activeApproverCandidates();
            $openItems = $mayContainOpen
                ? (clone $query)->whereIn('status', ['pending', 'in_review'])->get()
                : collect();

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
                    if (WorkflowService::currentStage($cr, $candidates) === $actingLevel) {
                        $myTurnIds[] = $cr->request_id;
                    }
                }
            }
            $myTurnSet = array_flip($myTurnIds);

            // إخفاء الطلبات المفتوحة التي لم تصل إلى مرحلة هذا المسؤول بعد (باستثناء ما قدمه بنفسه)
            if (! $user->isSelfOnly() && $openItems->isNotEmpty()) {
                $hiddenIds = $openItems
                    ->filter(fn (ChangeRequest $cr): bool => ! isset($myTurnSet[$cr->request_id])
                        && $cr->requested_by_user_id !== $user->user_id)
                    ->pluck('request_id')
                    ->all();

                if (! empty($hiddenIds)) {
                    $query->whereNotIn('request_id', $hiddenIds);
                }
            }

            if ($wantsMyTurn) {
                $query->whereIn('request_id', $myTurnIds ?: ['00000000-0000-0000-0000-000000000000']);
            }
        }

        $paginator = $query->orderByDesc('submitted_at')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => ChangeRequestResource::collection($paginator->items()),
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $categories = implode(',', array_keys(StaffConstants::CHANGE_REQUEST_CATEGORIES));
        $tables = implode(',', array_keys(StaffConstants::WORKFLOW_ALLOWED_FIELDS));
        $types = implode(',', array_keys(StaffConstants::CHANGE_REQUEST_TYPES));
        $channels = implode(',', array_keys(StaffConstants::REQUEST_CHANNELS));

        $authorityKeys = array_keys(StaffConstants::COMPETENT_AUTHORITIES);
        if (! $user->isSuperAdmin()) {
            $authorityKeys = array_values(array_filter(
                $authorityKeys,
                static fn (string $key): bool => $key !== 'system_admin'
            ));
        }

        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,employee_id',
            'request_type' => 'nullable|string|in:'.$types,
            'change_category' => 'required|string|in:'.$categories,
            'competent_authority' => ['nullable', 'string', Rule::in($authorityKeys)],
            'request_channel' => 'nullable|string|in:'.$channels,
            'target_table' => 'nullable|string|in:'.$tables,
            'target_record_id' => 'nullable|uuid',
            'requested_values' => 'required|array|min:1',
            'old_values' => 'nullable|array',
            'notes' => 'nullable|string|max:1000',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);

        if (! $user->canAccessEmployee($employee)) {
            return response()->json([
                'success' => false,
                'message' => 'غير مصرح لك بتقديم طلب تعديل على ملف خارج نطاق صلاحيتك الإدارية.',
            ], 403);
        }

        $payloadErrors = WorkflowService::validateChangeRequestPayload(
            $employee,
            $validated['target_table'] ?? null,
            $validated['target_record_id'] ?? null,
            $validated['requested_values'],
            $validated['change_category']
        );
        if (! empty($payloadErrors)) {
            return response()->json([
                'success' => false,
                'message' => reset($payloadErrors),
                'errors' => $payloadErrors,
            ], 422);
        }

        $changeRequest = WorkflowService::submitChangeRequest(
            $user,
            $employee,
            $validated['change_category'],
            $validated['requested_values'],
            $validated['target_table'] ?? null,
            $validated['target_record_id'] ?? null,
            $validated['old_values'] ?? null,
            $validated['notes'] ?? null,
            $validated['request_type'] ?? 'modification',
            $user->isSuperAdmin() ? ($validated['competent_authority'] ?? null) : null,
            $validated['request_channel'] ?? 'api'
        );

        $changeRequest->load([
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'requestedBy.employee',
            'requestedBy.roles',
            'requestedBy.scopeUnit',
            'approvals',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم تقديم طلب التعديل بنجاح.',
            'data' => new ChangeRequestResource($changeRequest),
        ], 201);
    }

    public function process(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return response()->json(['success' => false, 'message' => 'معرف الطلب غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        $validated = $request->validate([
            'action' => 'required|in:approved,rejected,revision_requested',
            'approval_level' => 'nullable|in:dept,faculty,university,system',
            'notes' => 'nullable|string|max:1000',
            'digital_signature' => 'nullable|string|max:200',
        ]);

        $changeRequest = ChangeRequest::with(['employee.unitAssignments', 'requestedBy.roles.permissions', 'approvals'])->find($id);
        if (! $changeRequest) {
            return response()->json(['success' => false, 'message' => 'طلب التعديل غير موجود.'], 404);
        }

        $level = WorkflowService::resolveApprovalLevel($user);
        if (! $level) {
            return response()->json([
                'success' => false,
                'message' => 'لا تملك صلاحية اعتماد الطلبات في أي مرحلة من التسلسل.',
            ], 403);
        }

        if ($err = WorkflowService::validateProcessAction($user, $changeRequest, $validated['action'], $level)) {
            return response()->json([
                'success' => false,
                'message' => $err['message'],
            ], $err['code']);
        }

        try {
            WorkflowService::processApproval(
                $changeRequest,
                $user,
                $validated['action'],
                $level,
                $validated['notes'] ?? null,
                $validated['digital_signature'] ?? $user->username
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $changeRequest->refresh()->load([
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'requestedBy.employee',
            'requestedBy.roles',
            'requestedBy.scopeUnit',
            'approvals',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تمت معالجة طلب التعديل عبر API بنجاح.',
            'data' => new ChangeRequestResource($changeRequest),
        ]);
    }
}
