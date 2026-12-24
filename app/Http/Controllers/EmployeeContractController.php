<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContractorContractRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\HourlyContractor;
use App\Services\AuditLogService;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\DB;

class EmployeeContractController extends EmployeeOperationController
{
    /**
     * إضافة عقد جديد لمتعاقد (contractor_contracts 1:N)
     */
    public function storeContract(StoreContractorContractRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $this->authorizeStaffTypeAccess('hourly', $employee->hourlyContractor?->job_classification);
        if (! $employee->isHourly()) {
            return $this->respondEmployeeValidationError($request, [
                'contract_start_date' => 'لا يمكن إضافة عقد متعاقد إلا لكادر من نوع متعاقد.',
            ]);
        }
        $this->authorizePolicy($this->currentUser(), 'createContract', $employee);
        $validated = $request->validated();

        $explicitContractNumber = ! empty($validated['contract_number'])
            ? trim((string) $validated['contract_number'])
            : null;

        if ($explicitContractNumber !== null && ContractorContract::where('employee_id', $employee->employee_id)->where('contract_number', $explicitContractNumber)->exists()) {
            return $this->respondEmployeeValidationError($request, [
                'contract_number' => 'رقم العقد مسجل مسبقاً لهذا المتعاقد ولا يمكن تكراره.',
            ]);
        }

        if ($this->shouldQueueWorkflow()) {
            $contractNumber = $explicitContractNumber
                ?? ContractorContract::nextContractNumberForDate($validated['contract_start_date']);
            $contractPayload = [
                'contract_number' => $contractNumber,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'],
            ];

            $this->queueWorkflowMutation(
                $employee,
                'hourly_data',
                'contractor_contracts',
                null,
                $contractPayload,
                null,
                'طلب إضافة عقد متعاقد جديد رقم: '.$contractNumber
            );

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب إضافة العقد للاعتماد التسلسلي، ولن يُدرج في قاعدة البيانات إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $duplicateContract = false;
        $contract = DB::transaction(function () use ($employee, $explicitContractNumber, $validated, &$duplicateContract) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            $contractNumber = $explicitContractNumber
                ?? ContractorContract::nextContractNumberForDate($validated['contract_start_date']);

            if (ContractorContract::where('employee_id', $employee->employee_id)->where('contract_number', $contractNumber)->exists()) {
                $duplicateContract = true;

                return null;
            }

            $contractPayload = [
                'contract_number' => $contractNumber,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'],
            ];

            $hourly = HourlyContractor::firstOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'first_contract_date' => $validated['contract_start_date'],
                    'contract_start_date' => $validated['contract_start_date'],
                    'contract_end_date' => $validated['contract_end_date'],
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                ]
            );

            if ($hourly->wasRecentlyCreated) {
                return $hourly->syncPrimaryContract($contractPayload);
            }

            $createdContract = ContractorContract::create(array_merge([
                'employee_id' => $employee->employee_id,
            ], $contractPayload));

            if (! $hourly->first_contract_date) {
                $hourly->update(['first_contract_date' => $validated['contract_start_date']]);
            }

            return $createdContract;
        });

        if ($duplicateContract || ! $contract) {
            return $this->respondEmployeeValidationError($request, [
                'contract_number' => 'رقم العقد مسجل مسبقاً لهذا المتعاقد ولا يمكن تكراره.',
            ]);
        }

        AuditLogService::log('CONTRACT_CREATE', 'contractor_contracts', $contract->contract_id, null, $contract->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation($request, $employee, 'تم إضافة عقد المتعاقد بنجاح.');
    }

    /**
     * تحديث عقد متعاقد قائم (contractor_contracts)
     */
    public function updateContract(StoreContractorContractRequest $request, string $id, string $contractId)
    {
        $user = $this->currentUser();
        $employee = $this->findVisibleEmployeeOrFail($id);
        $this->authorizeStaffTypeAccess('hourly', $employee->hourlyContractor?->job_classification);
        $contract = ContractorContract::visibleTo($user)
            ->where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();
        $this->authorizePolicy($user, 'update', $contract);

        $old = $contract->toArray();
        $validated = $request->validated();
        $contractPayload = [
            'contract_number' => $validated['contract_number'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'contract_start_date' => $validated['contract_start_date'],
            'contract_end_date' => $validated['contract_end_date'],
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'hourly_data',
                'contractor_contracts',
                $contract->contract_id,
                $contractPayload,
                array_intersect_key($old, $contractPayload),
                'طلب تعديل بيانات عقد المتعاقد'
            );

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب تعديل بيانات العقد للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $contract->update($contractPayload);

        AuditLogService::log('CONTRACT_UPDATE', 'contractor_contracts', $contract->contract_id, $old, $contract->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation($request, $employee, 'تم تحديث بيانات العقد بنجاح.');
    }

    /**
     * حذف عقد متعاقد من سجل العقود
     */
    public function deleteContract(string $id, string $contractId)
    {
        $this->requireSystemOwnerForDelete();
        $user = $this->currentUser();
        $employee = $this->findVisibleEmployeeOrFail($id);
        $this->authorizeStaffTypeAccess('hourly', $employee->hourlyContractor?->job_classification);
        $contract = ContractorContract::visibleTo($user)
            ->where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();
        $this->authorizePolicy($user, 'delete', $contract);

        return $this->deleteChildRecordWithFallback(
            $employee,
            $contract,
            'CONTRACT_DELETE',
            'contractor_contracts',
            $contractId,
            'تم حذف سجل العقد بنجاح.'
        );
    }

    /**
     * عرض وطباعة نموذج عقد متعاقد الرسمي (PDF / Print)
     */
    public function printContract(string $id, string $contractId)
    {
        $user = $this->currentUser();
        $isOwnProfile = $user !== null && $user->ownsEmployeeRecord((string) $id);

        if ($isOwnProfile) {
            abort_unless($user->canViewOwnProfile(), 403, 'غير مصرح لك بعرض أو طباعة هذا العقد.');
            $employee = Employee::findOrFail($id);
        } else {
            $employee = $this->findVisibleEmployeeOrFail($id);
        }
        $this->authorizePolicy($user, 'printContract', $employee);
        $employee->load([
            'hourlyContractor',
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'exactSpecialization',
        ]);

        $contractQuery = $isOwnProfile
            ? ContractorContract::query()
            : ContractorContract::visibleTo($user);
        $contract = $contractQuery
            ->with(['documents' => fn ($q) => $q->respectingConfidentiality($user)])
            ->where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();
        $this->authorizePolicy($user, 'print', $contract);

        return view('employees.contract_print', [
            'employee' => $employee,
            'contract' => $contract,
        ]);
    }
}
