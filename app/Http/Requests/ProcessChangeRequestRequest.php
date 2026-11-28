<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProcessChangeRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => 'required|in:approved,rejected,revision_requested,forwarded',
            'approval_level' => 'required|in:dept,faculty,university,system',
            'notes' => 'nullable|string|max:1000',
            'digital_signature' => 'nullable|string|max:200',
        ];
    }
}
