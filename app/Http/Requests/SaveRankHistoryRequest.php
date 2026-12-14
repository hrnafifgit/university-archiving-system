<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class SaveRankHistoryRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        $perm = $this->isMethod('POST') ? 'employees.create' : 'employees.update';

        return $this->authorizeEmployeeRequest($perm, checkEmployeeScope: true, requiredStaffType: 'academic');
    }

    public function rules(): array
    {
        return [
            'academic_rank_id' => 'required|exists:academic_ranks,academic_rank_id',
            'decision_id' => 'nullable|uuid|exists:employee_decisions,decision_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_current' => 'nullable|boolean',
        ];
    }
}
