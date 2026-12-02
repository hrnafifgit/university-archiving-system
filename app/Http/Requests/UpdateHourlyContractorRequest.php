<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateHourlyContractorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'remove_subtype' => 'nullable|boolean',
            'first_contract_date' => 'nullable|date',
            'job_classification' => 'nullable|in:أكاديمي,إداري,فني,academic,administrative,technical',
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
