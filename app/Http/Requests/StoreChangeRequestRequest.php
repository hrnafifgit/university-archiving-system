<?php

namespace App\Http\Requests;

use App\Support\StaffConstants;
use Illuminate\Foundation\Http\FormRequest;

class StoreChangeRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('requested_values'))) {
            $decoded = json_decode($this->input('requested_values'), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $merge['requested_values'] = $decoded;
            }
        } elseif ($this->filled('proposed_changes_raw')) {
            $raw = trim((string) $this->input('proposed_changes_raw'));
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $merge['requested_values'] = $decoded;
            } else {
                $merge['requested_values'] = $raw;
            }
        }

        if (!$this->filled('change_category') && $this->filled('target_table')) {
            $categoryMap = [
                'employees' => 'personal_data',
                'academic_staff' => 'academic_data',
                'administrative_staff' => 'admin_data',
                'hourly_contractors' => 'hourly_data',
                'contractor_contracts' => 'hourly_data',
                'employee_organizational_units' => 'unit_data',
                'academic_rank_histories' => 'rank_data',
                'employment_records' => 'employment_data',
                'payroll_records' => 'payroll_data',
                'employee_qualifications' => 'qualification',
            ];
            $merge['change_category'] = $categoryMap[$this->input('target_table')] ?? 'personal_data';
        }

        if (!$this->filled('notes') && $this->filled('reason')) {
            $merge['notes'] = $this->input('reason');
        }

        if (!empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $categories = implode(',', array_keys(StaffConstants::CHANGE_REQUEST_CATEGORIES));
        $tables = implode(',', array_keys(StaffConstants::WORKFLOW_ALLOWED_FIELDS));
        $types = implode(',', array_keys(StaffConstants::CHANGE_REQUEST_TYPES));
        $authorities = implode(',', array_keys(StaffConstants::COMPETENT_AUTHORITIES));
        $channels = implode(',', array_keys(StaffConstants::REQUEST_CHANNELS));

        return [
            'employee_id' => 'required|uuid|exists:employees,employee_id',
            'request_type' => 'nullable|string|in:' . $types,
            'change_category' => 'required|string|in:' . $categories,
            'competent_authority' => 'nullable|string|in:' . $authorities,
            'request_channel' => 'nullable|string|in:' . $channels,
            'target_table' => 'nullable|string|in:' . $tables,
            'target_record_id' => 'nullable|uuid',
            'requested_values' => 'required|array|min:1',
            'old_values' => 'nullable|array',
            'notes' => 'nullable|string|max:1000',
        ];
    }
}
