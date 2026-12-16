<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\Employee;
use App\Rules\ValidFileSignature;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmploymentRecordRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.create', checkEmployeeScope: true, targetUnitInputKey: 'organizational_unit_id');
    }

    public function rules(): array
    {
        return [
            'organizational_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'employment_status_id' => 'required|exists:employment_statuses,employment_status_id',
            'job_position_id' => 'nullable|exists:job_positions,job_position_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'start_date' => 'required|date_format:Y-m-d|after_or_equal:1950-01-01',
            'decision_number' => 'nullable|string|max:100',
            'decision_type_id' => 'nullable|exists:decision_types,decision_type_id',
            'issue_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'decision_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'existing_document_id' => 'nullable|uuid|exists:documents,document_id',
            'notes' => 'nullable|string|max:2000',
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $empId = (string) $this->route('id');
                $emp = $empId !== '' ? Employee::find($empId) : null;
                if ($emp && $emp->isHourly()) {
                    $validator->errors()->add('employment_status_id', 'المتعاقد بالساعات لا يملك سجلاً وظيفياً؛ تُدار عقوده من قسم العقود.');
                }

                if ($this->filled('decision_number') && ! $this->hasFile('decision_file') && ! $this->filled('existing_document_id')) {
                    $validator->errors()->add('decision_file', 'لا يمكن إنشاء قرار إداري دون إرفاق وثيقة القرار الموقعة (ملف جديد أو وثيقة أرشيفية قائمة).');
                }
            },
        ];
    }
}
