<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayrollRecordRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        $perm = $this->isMethod('POST') ? 'employees.create' : 'employees.update';

        return $this->authorizeEmployeeRequest($perm, checkEmployeeScope: true);
    }

    public function rules(): array
    {
        $employeeId = (string) $this->route('id');
        $payrollId = $this->route('payrollId');

        $uniqueRule = Rule::unique('payroll_records', 'payroll_month')
            ->where(fn ($q) => $q->where('employee_id', $employeeId));

        if ($payrollId) {
            $uniqueRule->ignore((string) $payrollId, 'payroll_id');
        }

        return [
            'payroll_month' => ['required', 'string', 'max:20', $uniqueRule],
            'payroll_status_id' => 'nullable|exists:payroll_statuses,payroll_status_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'notes' => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'payroll_month.unique' => 'يوجد كشف راتب مسجل بالفعل لهذا الشهر لهذا الكادر.',
        ];
    }
}
