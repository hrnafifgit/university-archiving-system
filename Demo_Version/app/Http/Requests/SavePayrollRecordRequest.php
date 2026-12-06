<?php

namespace App\Http\Requests;

use App\Models\AppUser;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayrollRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = AppUser::current($this);
        if (! $user) {
            return false;
        }

        $employeeId = (string) $this->route('id');
        if ($employeeId !== '' && Employee::where('employee_id', $employeeId)->exists()) {
            return Employee::visibleTo($user)->where('employee_id', $employeeId)->exists();
        }

        return true;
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
