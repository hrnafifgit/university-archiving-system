<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\Employee;
use App\Rules\ValidFileSignature;
use App\Services\EncryptionAtRestService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployeeBasicRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.update', checkEmployeeScope: true);
    }

    public function rules(): array
    {
        $employeeId = $this->route('id');

        return [
            'full_name_ar' => 'required|string|max:250',
            'employee_number' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:employees,employee_number,'.$employeeId.',employee_id'],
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
            'date_of_birth' => 'nullable|date|before:today',
            'place_of_birth' => 'nullable|string|max:180',
            'first_appointment_date' => 'nullable|date',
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
            $dob = $this->input('date_of_birth');
            $appDate = $this->input('first_appointment_date');

            if ($dob && $appDate) {
                try {
                    $cDob = Carbon::parse($dob);
                    $cApp = Carbon::parse($appDate);

                    if ($cApp->lte($cDob)) {
                        $validator->errors()->add('first_appointment_date', "تاريخ التعيين الأول ({$appDate}) لا يمكن أن يكون مساوياً أو سابقاً لتاريخ الميلاد ({$dob}).");
                    } elseif ($cDob->diffInYears($cApp) < 18) {
                        $validator->errors()->add('first_appointment_date', 'العمر عند التعيين الأول غير منطقي (أقل من 18 عاماً)؛ يرجى مراجعة تاريخ الميلاد وتاريخ التعيين.');
                    }
                } catch (\Throwable) {
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'employee_number.regex' => 'الرقم الوظيفي يجب أن يحتوي على أحرف إنجليزية وأرقام والرموز (- أو _) فقط دون مسافات أو مسارات.',
            'date_of_birth.before' => 'تاريخ الميلاد يجب أن يكون تاريخاً سابقاً لتاريخ اليوم.',
        ];
    }
}
