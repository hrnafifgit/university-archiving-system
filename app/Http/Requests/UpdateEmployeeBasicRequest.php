<?php

namespace App\Http\Requests;

use App\Rules\ValidFileSignature;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployeeBasicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $employeeId = $this->route('id');

        return [
            'full_name_ar' => 'required|string|max:250',
            'employee_number' => 'nullable|string|max:50|unique:employees,employee_number,' . $employeeId . ',employee_id',
            'national_id' => 'nullable|string|max:50|unique:employees,national_id,' . $employeeId . ',employee_id',
            'gender' => 'required|in:male,female,M,F,ذكر,أنثى',
            'phone_number' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:180',
            'date_of_birth' => 'nullable|date',
            'place_of_birth' => 'nullable|string|max:180',
            'first_appointment_date' => 'nullable|date',
            'initial_appointing_entity' => 'nullable|string|max:220',
            'exact_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'appointment_qual_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'notes' => 'nullable|string|max:2000',
            'photo_file' => ['nullable', 'image', 'max:10240', new ValidFileSignature(['jpg', 'jpeg', 'png'])],
        ];
    }
}
