<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Rules\ValidFileSignature;
use App\Services\DocumentStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeDocumentRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('archive.create', checkEmployeeScope: true);
    }

    public function rules(): array
    {
        $employeeId = (string) $this->route('id');

        return [
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'document_type_id' => 'nullable|exists:document_types,document_type_id',
            'document_title' => 'required|string|max:250',
            'auto_link_number' => 'nullable|string|max:100',
            'document_number' => 'nullable|string|max:100',
            'document_date' => 'nullable|date',
            'is_confidential' => 'nullable|boolean',
            'qualification_id' => [
                'nullable',
                Rule::exists('employee_qualifications', 'qualification_id')
                    ->where(fn ($q) => $q->where('employee_id', $employeeId)),
            ],
            'decision_id' => [
                'nullable',
                'uuid',
                'exists:employee_decisions,decision_id',
                function ($attribute, $value, $fail) use ($employeeId) {
                    if ($value && ! DocumentStorageService::decisionBelongsToEmployee((string) $value, $employeeId)) {
                        $fail('القرار الإداري المحدد لا يخص هذا الكادر.');
                    }
                },
            ],
            'contract_id' => [
                'nullable',
                Rule::exists('contractor_contracts', 'contract_id')
                    ->where(fn ($q) => $q->where('employee_id', $employeeId)),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $linkedCount = collect([
                    $this->input('qualification_id'),
                    $this->input('decision_id'),
                    $this->input('contract_id'),
                ])->filter(fn ($v) => $v !== null && $v !== '')->count();

                if ($linkedCount > 1) {
                    $validator->errors()->add('qualification_id', 'لا يمكن ربط الوثيقة بأكثر من كيان واحد (مؤهل أو قرار أو عقد فقط).');
                }
            },
        ];
    }
}
