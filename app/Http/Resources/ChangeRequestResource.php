<?php

namespace App\Http\Resources;

use App\Services\EncryptionAtRestService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChangeRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>|null
     */
    private static function maskSensitiveFields(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        $out = [];
        foreach ($values as $k => $v) {
            $key = strtolower((string) $k);
            if (in_array($key, ['national_id', 'phone_number'], true)) {
                if (! is_scalar($v)) {
                    $out[$k] = null;

                    continue;
                }

                $raw = trim((string) $v);
                if ($raw === '') {
                    $out[$k] = null;

                    continue;
                }

                try {
                    $decrypted = EncryptionAtRestService::decryptString($raw, 'pii');
                    $out[$k] = EncryptionAtRestService::maskIdentifier($decrypted);
                } catch (\Throwable) {
                    $out[$k] = '****';
                }
            } elseif (in_array($key, ['password', 'password_hash', 'national_id_hash', 'phone_number_hash'], true)) {
                $out[$k] = '[REDACTED]';
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    public function toArray(Request $request): array
    {
        return [
            'request_id' => $this->request_id,
            'reference_code' => $this->reference_code,
            'employee_id' => $this->employee_id,
            'employee_name' => $this->employee?->full_name_ar,
            'employee_number' => $this->employee?->employee_number,
            'requested_by' => $this->requestedBy?->username,
            'requested_by_name' => $this->requestedBy?->display_name,
            'requested_by_role' => $this->requestedBy?->roles->first()?->role_name_ar,
            'requested_by_unit' => $this->requestedBy?->scopeUnit?->unit_name_ar ?? $this->employee?->current_unit?->unit_name_ar,
            'request_type' => $this->request_type ?? 'modification',
            'request_type_label' => $this->request_type_label,
            'competent_authority' => $this->competent_authority,
            'competent_authority_label' => $this->competent_authority_label,
            'request_channel' => $this->request_channel ?? 'web_portal',
            'request_channel_label' => $this->request_channel_label,
            'change_category' => $this->change_category,
            'category_label' => $this->category_label,
            'target_table' => $this->target_table,
            'target_record_id' => $this->target_record_id,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'current_stage' => $this->current_stage,
            'current_stage_label' => $this->current_stage_label,
            'requested_values' => self::maskSensitiveFields($this->requested_values),
            'old_values' => self::maskSensitiveFields($this->old_values),
            'rejection_reason' => $this->rejection_reason,
            'notes' => $this->notes,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'approvals_count' => $this->whenLoaded('approvals', fn () => $this->approvals->count()),
        ];
    }
}
