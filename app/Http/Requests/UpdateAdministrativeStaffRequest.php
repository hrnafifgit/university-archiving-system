<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAdministrativeStaffRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.update', checkEmployeeScope: true, requiredStaffType: 'administrative');
    }

    public function rules(): array
    {
        return [
            'admin_appointment_date' => 'nullable|date',
            'contract_type' => 'nullable|string|max:50',
            'job_grade_id' => 'nullable|uuid|exists:job_grades,job_grade_id',
            'grade_start_date' => 'nullable|date',
        ];
    }
}
