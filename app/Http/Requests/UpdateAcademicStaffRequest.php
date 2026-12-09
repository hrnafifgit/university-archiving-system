<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAcademicStaffRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.update', checkEmployeeScope: true, requiredStaffType: 'academic');
    }

    public function rules(): array
    {
        return [
            'academic_appointment_date' => 'nullable|date',
            'is_department_head' => 'nullable|boolean',
            'academic_rank_id' => 'nullable|exists:academic_ranks,academic_rank_id',
            'rank_start_date' => 'nullable|date',
        ];
    }
}
