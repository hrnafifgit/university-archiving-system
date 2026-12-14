<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\QualificationLevel;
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
            'specialization_id' => 'nullable|exists:specializations,specialization_id',
            'university_id' => 'nullable|exists:universities,university_id',
            'country_id' => 'nullable|exists:countries,country_id',
            'graduation_date' => 'nullable|date',
            'grade_or_gpa' => 'nullable|string|max:100',
            'dispatch_decision_id' => 'nullable|uuid|exists:employee_decisions,decision_id',
            'university_name' => 'nullable|string|max:200',
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                if (! $this->filled('grade_or_gpa')) {
                    return;
                }
                $level = QualificationLevel::find($this->input('qualification_level_id'));
                if ($level) {
                    $code = strtoupper((string) ($level->level_code ?? ''));
                    $nameAr = mb_strtolower((string) ($level->level_name_ar ?? ''));
                    if ($code !== 'BACHELOR' && ! str_contains($nameAr, 'بكالوريوس')) {
                        $validator->errors()->add('grade_or_gpa', 'حقل التقدير / المعدل مخصص لمؤهل البكالوريوس فقط.');
                    }
                }
            },
        ];
    }
}
