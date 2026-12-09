<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmploymentRecordRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.create', checkEmployeeScope: true, targetUnitInputKey: 'organizational_unit_id');
    }

    public function rules(): array
    {
        return [
            'organizational_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'employment_status_id' => 'required|exists:employment_statuses,employment_status_id',
            'job_position_id' => 'nullable|exists:job_positions,job_position_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'start_date' => 'required|date',
            'decision_number' => 'nullable|string|max:100',
            'decision_type_id' => 'nullable|exists:decision_types,decision_type_id',
            'issue_date' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
