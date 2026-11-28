<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdministrativeStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
