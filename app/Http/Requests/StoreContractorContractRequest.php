<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class StoreContractorContractRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        $permission = $this->isMethod('PUT') || $this->isMethod('PATCH')
            ? 'employees.update'
            : 'employees.create';

        return $this->authorizeEmployeeRequest($permission, checkEmployeeScope: true);
    }

    public function rules(): array
    {
        return [
            'contract_number' => 'nullable|string|max:60',
            'weekly_hours' => 'nullable|integer|min:1|max:168',
            'contract_start_date' => 'required|date',
            'contract_end_date' => 'required|date|after_or_equal:contract_start_date',
        ];
    }
}
