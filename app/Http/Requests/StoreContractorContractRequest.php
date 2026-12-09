<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class StoreContractorContractRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.create', checkEmployeeScope: true);
    }

    public function rules(): array
    {
        return [
            'contract_number' => 'nullable|string|max:60',
            'wage_system' => 'required|in:hourly,monthly',
            'approved_wage' => 'nullable|numeric|min:0|max:99999999',
            'weekly_hours' => 'nullable|integer|min:1|max:168',
            'contract_start_date' => 'required|date',
            'contract_end_date' => 'nullable|date|after_or_equal:contract_start_date',
            'notes' => 'nullable|string|max:1000',
        ];
    }
}
