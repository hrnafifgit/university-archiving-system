<?php

namespace App\Http\Requests;

class UpdateEmployeeRequest extends StoreEmployeeRequest
{
    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.update', checkEmployeeScope: true);
    }

    protected function isUpdateRequest(): bool
    {
        return true;
    }

    protected function currentRouteEmployeeId(): ?string
    {
        $id = $this->route('id');

        return $id !== null ? (string) $id : null;
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'contract_id' => 'nullable|uuid',
            'qualifications.*.qualification_id' => 'nullable|uuid',
        ]);
    }
}
