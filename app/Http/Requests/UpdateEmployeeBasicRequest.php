<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\Employee;
use App\Rules\ValidFileSignature;
use App\Services\CareerProgressionService;
use App\Services\EncryptionAtRestService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployeeBasicRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.update', checkEmployeeScope: true);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('employee_number')) {
            $this->merge(['employee_number' => trim((string) $this->input('employee_number'))]);
        }
    }

    public function rules(): array
    {
        $employeeId = $this->route('id');
        $employee = $employeeId ? Employee::find($employeeId) : null;
        $isHourly = $employee?->isHourly() ?? false;

        return [
            'full_name_ar' => 'required|string|max:250',
            'employee_number' => [
                $isHourly ? 'nullable' : 'required',
                'nullable',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                function (string $attribute, mixed $value, \Closure $fail) use ($employeeId, $isHourly) {
                    $normalized = mb_strtolower(trim((string) $value));
                    if ($isHourly && $normalized !== '') {
                        $fail('المتعاقد بالساعات لا يمتلك رقماً وظيفياً.');

                        return;
                    }
                    if ($normalized !== '' && Employee::where('employee_id', '!=', $employeeId)
                        ->whereRaw('LOWER(TRIM(employee_number)) = ?', [$normalized])
                        ->exists()) {
                        $fail('الرقم الوظيفي مسجل مسبقاً لكادر آخر.');
                    }
                },
            ],
            'national_id' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) use ($employeeId) {
                    $hash = EncryptionAtRestService::blindIndex((string) $value, 'pii');
                    if ($hash && Employee::where('national_id_hash', $hash)->where('employee_id', '!=', $employeeId)->exists()) {
                        $fail('الرقم الوطني مسجل مسبقاً لكادر آخر.');
                    }
                },
            ],
            'gender' => 'required|in:male,female,M,F,ذكر,أنثى',
            'phone_number' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:180',
            'date_of_birth' => 'nullable|date_format:Y-m-d|after_or_equal:1925-01-01|before:today',
            'place_of_birth' => 'nullable|string|max:180',
            'first_appointment_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'appointing_authority_id' => 'nullable|integer|exists:appointing_authorities,appointing_authority_id',
            'exact_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'appointment_qual_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'notes' => 'nullable|string|max:2000',
            'photo_file' => ['nullable', 'image', 'max:10240', new ValidFileSignature(['jpg', 'jpeg', 'png'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $employeeId = $this->route('id');
            $employee = $employeeId ? Employee::find($employeeId) : null;
            $dob = $this->input('date_of_birth');
            $appDate = $this->input('first_appointment_date');

            $staffType = $employee?->isAcademic()
                ? 'academic'
                : ($employee?->isHourly() ? 'hourly' : 'administrative');
            $hourlyClass = $employee?->hourlyContractor?->job_classification;
            $minAge = app(CareerProgressionService::class)->minLegalAgeForStaff($staffType, $hourlyClass);

            if ($dob) {
                $err = app(CareerProgressionService::class)->validateAppointmentAge((string) $dob, $appDate ? (string) $appDate : null, $minAge);
                if ($err !== null) {
                    $targetField = $appDate && str_contains($err, 'التعيين') ? 'first_appointment_date' : 'date_of_birth';
                    $validator->errors()->add($targetField, $err);
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'employee_number.required' => 'الرقم الوظيفي إلزامي للكوادر الأكاديمية والإدارية.',
            'employee_number.regex' => 'الرقم الوظيفي يجب أن يحتوي على أحرف إنجليزية وأرقام والرموز (- أو _) فقط دون مسافات أو مسارات.',
            'date_of_birth.before' => 'تاريخ الميلاد يجب أن يكون تاريخاً سابقاً لتاريخ اليوم.',
            'date_of_birth.date_format' => 'صيغة تاريخ الميلاد غير مكتملة أو غير صحيحة.',
            'date_of_birth.after_or_equal' => 'تاريخ الميلاد يجب أن يكون من عام 1925 فما بعد.',
            'first_appointment_date.date_format' => 'صيغة تاريخ التعيين الأول غير مكتملة أو غير صحيحة.',
            'first_appointment_date.after_or_equal' => 'تاريخ التعيين الأول غير منطقي.',
        ];
    }
}
