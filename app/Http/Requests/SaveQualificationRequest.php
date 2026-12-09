<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class SaveQualificationRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        $perm = $this->isMethod('POST') ? 'employees.create' : 'employees.update';

        return $this->authorizeEmployeeRequest($perm, checkEmployeeScope: true);
    }

    public function rules(): array
    {
        return [
            'qualification_level_id' => 'required|exists:qualification_levels,qualification_level_id',
            'degree_title' => 'required|string|max:200',
            'specialization_id' => 'nullable|exists:specializations,specialization_id',
            'university_id' => 'nullable|exists:universities,university_id',
            'country_id' => 'nullable|exists:countries,country_id',
            'graduation_date' => 'nullable|date',
            'award_date' => 'nullable|date|after_or_equal:graduation_date',
            'grade_or_gpa' => 'nullable|string|max:100',
            'study_mode' => 'nullable|in:internal,external',
            'dispatch_decision_id' => 'nullable|uuid|exists:employee_decisions,decision_id',
            'university_name' => 'nullable|string|max:200',
            'is_highest' => 'nullable|boolean',
            'is_highest_qualification' => 'nullable|boolean',
            'verification_status' => 'nullable|in:unknown,verified,pending,rejected',
        ];
    }
}
