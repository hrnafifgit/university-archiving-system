<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use Illuminate\Foundation\Http\FormRequest;

class ProcessChangeRequestRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('change_requests.approve', checkEmployeeScope: false);
    }

    public function rules(): array
    {
        return [
            // approval_level محذوف: يُحدَّد تلقائياً من صلاحية المستخدم في الـ Controller
            'action' => 'required|in:approved,rejected,revision_requested',
            'notes' => 'nullable|string|max:1000',
            'digital_signature' => 'nullable|string|max:200',
        ];
    }
}
