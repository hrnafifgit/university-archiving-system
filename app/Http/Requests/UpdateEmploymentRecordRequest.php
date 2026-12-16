<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmploymentRecordRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.update', checkEmployeeScope: true);
    }

    public function rules(): array
    {
        return [
            'employment_status_id' => 'required|exists:employment_statuses,employment_status_id',
            'job_position_id' => 'nullable|exists:job_positions,job_position_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'start_date' => 'required|date_format:Y-m-d|after_or_equal:1950-01-01',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'notes' => 'nullable|string|max:2000',
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $empId = (string) $this->route('id');
                $emp = $empId !== '' ? Employee::find($empId) : null;
                if ($emp && $emp->isHourly()) {
                    $validator->errors()->add('employment_status_id', 'المتعاقد بالساعات لا يملك سجلاً وظيفياً.');
                }
            },
        ];
    }
}
