<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Support\StaffConstants;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHourlyContractorRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.update', checkEmployeeScope: true);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('job_classification')) {
            $this->merge([
                'job_classification' => StaffConstants::normalizeHourlyClassification((string) $this->input('job_classification')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'first_contract_date' => 'nullable|date',
            'job_classification' => 'nullable|in:academic,administrative',
            'contract_number' => 'nullable|string|max:60',
            'wage_system' => 'nullable|in:hourly,monthly',
            'approved_wage' => 'nullable|numeric|min:0|max:99999999',
            'contract_start_date' => 'nullable|date',
            'contract_end_date' => 'nullable|date|after_or_equal:contract_start_date',
            'weekly_hours' => 'nullable|integer|min:1|max:168',
            'notes' => 'nullable|string|max:1000',
        ];
    }
}
