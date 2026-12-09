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
            return back()->withErrors([
                'contract_start_date' => 'لا يمكن إضافة عقد متعاقد إلا لكادر من نوع متعاقد.',
            ])->withInput();
        }
        $validated = $request->validated();

        $explicitContractNumber = ! empty($validated['contract_number'])
            ? trim((string) $validated['contract_number'])
            : null;

        if ($explicitContractNumber !== null && ContractorContract::where('employee_id', $employee->employee_id)->where('contract_number', $explicitContractNumber)->exists()) {
            return back()->withErrors([
                'contract_number' => 'رقم العقد مسجل مسبقاً لهذا المتعاقد ولا يمكن تكراره.',
            ])->withInput();
        }

        if ($this->shouldQueueWorkflow()) {
            $contractNumber = $explicitContractNumber
                ?? ContractorContract::nextContractNumberForDate($validated['contract_start_date']);
            $contractPayload = [
                'contract_number' => $contractNumber,
                'wage_system' => $validated['wage_system'],
                'approved_wage' => $validated['approved_wage'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب إضافة العقد للاعتماد التسلسلي، ولن يُدرج في قاعدة البيانات إلا بعد موافقة مدير النظام.');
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
                'wage_system' => $validated['wage_system'],
                'approved_wage' => $validated['approved_wage'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ];

            $hourly = HourlyContractor::firstOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'first_contract_date' => $validated['contract_start_date'],
                    'contract_start_date' => $validated['contract_start_date'],
                    'contract_end_date' => $validated['contract_end_date'] ?? null,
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
            return back()->withErrors([
                'contract_number' => 'رقم العقد مسجل مسبقاً لهذا المتعاقد ولا يمكن تكراره.',
            ])->withInput();
        }

        AuditLogService::log('CONTRACT_CREATE', 'contractor_contracts', $contract->contract_id, null, $contract->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إضافة عقد المتعاقد بنجاح.');
    }

    /**
     * تحديث عقد متعاقد قائم (contractor_contracts)
     */
    public function updateContract(StoreContractorContractRequest $request, string $id, string $contractId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $this->authorizeStaffTypeAccess('hourly', $employee->hourlyContractor?->job_classification);
        $contract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        $old = $contract->toArray();
        $validated = $request->validated();
        $contractPayload = [
            'contract_number' => $validated['contract_number'] ?? null,
            'wage_system' => $validated['wage_system'],
            'approved_wage' => $validated['approved_wage'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'contract_start_date' => $validated['contract_start_date'],
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل بيانات العقد للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        $contract->update($contractPayload);

        AuditLogService::log('CONTRACT_UPDATE', 'contractor_contracts', $contract->contract_id, $old, $contract->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث بيانات العقد بنجاح.');
    }

    /**
     * حذف عقد متعاقد من سجل العقود
     */
    public function deleteContract(string $id, string $contractId)
    {
        $this->requireSystemOwnerForDelete();
        $employee = $this->findVisibleEmployeeOrFail($id);
        $this->authorizeStaffTypeAccess('hourly', $employee->hourlyContractor?->job_classification);
        $contract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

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
        $employee = $this->findVisibleEmployeeOrFail($id);
        $employee->load([
            'hourlyContractor',
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'exactSpecialization',
        ]);

        $contract = ContractorContract::with('documents')
            ->where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        return view('employees.contract_print', [
            'employee' => $employee,
            'contract' => $contract,
        ]);
    }
}
