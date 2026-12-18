<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\Employee;
use App\Models\QualificationLevel;
use Carbon\Carbon;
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
            'graduation_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'qualification_grade_id' => 'nullable|integer|exists:qualification_grades,qualification_grade_id',
            'university_name' => 'nullable|string|max:200',
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $level = QualificationLevel::find($this->input('qualification_level_id'));

                if ($this->filled('graduation_date') && $level) {
                    $empId = (string) $this->route('id');
                    $employee = $empId !== '' ? Employee::find($empId) : null;
                    if ($employee && $employee->date_of_birth) {
                        try {
                            $gradDate = Carbon::createFromFormat('Y-m-d', trim((string) $this->input('graduation_date')));
                            if ($gradDate) {
                                $minAge = $level->minimumGraduationAge();
                                if ($gradDate->lte($employee->date_of_birth)) {
                                    $validator->errors()->add('graduation_date', 'تاريخ التخرج لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                                } elseif ($employee->date_of_birth->diffInYears($gradDate, false) < $minAge) {
                                    $validator->errors()->add('graduation_date', "عمر الموظف عند التخرج أقل من الحد الأدنى المسموح لمستوى ({$level->level_name_ar}) وهو {$minAge} سنة.");
                                }
                            }
                        } catch (\Throwable) {
                        }
                    }
                }
            },
        ];
    }
}
