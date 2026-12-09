<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class SaveUnitAssignmentRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        $perm = $this->isMethod('POST') ? 'employees.create' : 'employees.update';

        return $this->authorizeEmployeeRequest($perm, checkEmployeeScope: true, targetUnitInputKey: 'organizational_unit_id');
    }

    public function rules(): array
    {
        return [
            'organizational_unit_id' => 'required|exists:organizational_units,organizational_unit_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_primary_unit' => 'nullable|boolean',
        ];
    }
}
