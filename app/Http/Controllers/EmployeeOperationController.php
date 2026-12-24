<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\Employee;
use App\Services\AuditLogService;
use App\Services\WorkflowService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class EmployeeOperationController extends Controller
{
    protected function findVisibleEmployeeOrFail(
        string $id,
        string $forbiddenMessage = 'لا تملك صلاحية تعديل ملف كادر خارج نطاق وحدتك التنظيمية.'
    ): Employee {
        return parent::findVisibleEmployeeOrFail($id, $forbiddenMessage);
    }

    protected function authorizeStaffTypeAccess(string $staffType, ?string $hourlyClassification = null): void
    {
        $user = $this->currentUser();
        if ($user && ! $user->canAccessStaffType($staffType, $hourlyClassification)) {
            abort(403, 'لا تملك صلاحية إدارة هذا التصنيف الوظيفي ضمن نطاقك النوعي.');
        }
    }

    /**
     * التحقق مما إذا كان المستخدم الحالي غير مدير النظام، وبالتالي يجب توجيه تعديلاته لمسار الاعتماد.
     */
    protected function shouldQueueWorkflow(): bool
    {
        $user = $this->currentUser();

        return $user !== null && ! $user->isSuperAdmin();
    }

    /**
     * منع الحذف المباشر للسجلات الفرعية والوثائق على غير مدير النظام.
     */
    protected function requireSystemOwnerForDelete(): void
    {
        $this->authorizeSystemOwner();
    }

    /**
     * تقديم طلب اعتماد عبر مسار سير العمل بدلاً من التعديل المباشر عند عدم امتلاك صلاحية مدير النظام.
     *
     * @param  array<string, mixed>  $requestedValues
     * @param  array<string, mixed>|null  $oldValues
     */
    protected function queueWorkflowMutation(
        Employee $employee,
        string $category,
        string $targetTable,
        ?string $targetRecordId,
        array $requestedValues,
        ?array $oldValues,
        string $notes,
        ?string $competentAuthority = null
    ): void {
        $user = $this->currentUser();
        if (! $user) {
            abort(403);
        }

        $createdRequest = WorkflowService::submitChangeRequest(
            $user,
            $employee,
            $category,
            $requestedValues,
            $targetTable,
            $targetRecordId,
            $oldValues,
            $notes,
            'modification',
            $competentAuthority,
            $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
        );

        $unitId = $employee->current_unit?->organizational_unit_id
            ?? ($requestedValues['organizational_unit_id'] ?? null);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'change_requests',
            (string) $user->user_id,
            $unitId ? (string) $unitId : null
        ));
    }

    protected function broadcastEmployeeMutation(Employee $employee, string $action = 'updated', ?string $unitId = null): void
    {
        $actorId = $this->currentUser()?->user_id;
        $resolvedUnitId = $unitId ?? $employee->current_unit?->organizational_unit_id;
        $empUserId = $employee->userAccount?->user_id;

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'employees',
            $actorId ? (string) $actorId : null,
            $resolvedUnitId ? (string) $resolvedUnitId : null,
            $employee->primaryCategory()
        ));
    }

    protected function respondEmployeeMutation(
        Request $request,
        Employee $employee,
        string $message,
        bool $broadcastEmployee = true,
        string $action = 'updated',
        ?string $unitId = null
    ): JsonResponse|RedirectResponse {
        if ($broadcastEmployee) {
            $this->broadcastEmployeeMutation($employee, $action, $unitId);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'employee_id' => $employee->employee_id,
            ]);
        }

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', $message);
    }

    /**
     * @param  array<string, string>  $errors
     */
    protected function respondEmployeeValidationError(Request $request, array $errors): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            $first = (string) (reset($errors) ?: 'تعذر تنفيذ الطلب بسبب أخطاء في البيانات.');

            return response()->json([
                'ok' => false,
                'message' => $first,
                'errors' => collect($errors)->map(fn ($msg) => [$msg])->all(),
            ], 422);
        }

        return back()->withErrors($errors)->withInput();
    }

    protected function deleteChildRecordWithFallback(
        Employee $employee,
        Model $record,
        string $auditAction,
        string $table,
        string $recordId,
        string $successMessage,
        ?string $flagColumn = null,
        ?callable $fallbackQuery = null,
        array $fallbackUpdate = [],
        ?callable $afterTransaction = null
    ): JsonResponse|RedirectResponse {
        $old = $record->toArray();
        $wasActiveFlag = $flagColumn ? (bool) $record->{$flagColumn} : false;

        DB::transaction(function () use ($record, $wasActiveFlag, $fallbackQuery, $fallbackUpdate, $afterTransaction) {
            $record->delete();

            if ($wasActiveFlag && $fallbackQuery && $fallbackUpdate) {
                $fallback = $fallbackQuery()->first();
                if ($fallback) {
                    $fallback->update($fallbackUpdate);
                }
            }

            if ($afterTransaction) {
                $afterTransaction();
            }
        });

        AuditLogService::log($auditAction, $table, $recordId, $old, null);
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation(request(), $employee, $successMessage, true, 'updated');
    }

    /**
     * لم يعد هناك عمود end_date في جدول يتدرج_برتبة؛ الأحدث زمنياً يُحدد تلقائياً عبر start_date.
     */
    protected function closeCurrentAcademicRanks(string $employeeId, string $endDate): void {}
}
