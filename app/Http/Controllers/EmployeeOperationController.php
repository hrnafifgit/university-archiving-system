<?php

namespace App\Http\Controllers;

use App\Models\AcademicRankHistory;
use App\Models\Employee;
use App\Services\AuditLogService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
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

        WorkflowService::submitChangeRequest(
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
    ): RedirectResponse {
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

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', $successMessage);
    }

    /**
     * إغلاق سجل الرتبة العلمية الحالية بأسلوب آمن خالٍ من دمج النصوص في الاستعلامات.
     */
    protected function closeCurrentAcademicRanks(string $employeeId, string $endDate): void
    {
        AcademicRankHistory::where('employee_id', $employeeId)
            ->where('is_current', true)
            ->whereNull('end_date')
            ->update([
                'is_current' => false,
                'end_date' => $endDate,
            ]);

        AcademicRankHistory::where('employee_id', $employeeId)
            ->where('is_current', true)
            ->whereNotNull('end_date')
            ->update(['is_current' => false]);
    }
}
