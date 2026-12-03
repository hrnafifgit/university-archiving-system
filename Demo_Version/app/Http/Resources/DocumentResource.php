<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $currentVersion = $this->versions->firstWhere('is_current', true) ?? $this->versions->first();

        return [
            'document_id'      => $this->document_id,
            'document_title'   => $this->document_title,
            'document_type_id' => $this->document_type_id,
            'document_type'    => $this->documentType?->type_name_ar,
            'document_date'    => $this->document_date?->toDateString(),
            'is_confidential'  => (bool) $this->is_confidential,
            'qualification_id' => $this->qualification_id,
            'decision_id'      => $this->decision_id,
            'contract_id'      => $this->contract_id,
            'employee_id'      => $this->employee_id,
            'employee_name'    => $this->employee?->full_name_ar,
            'employee_number'  => $this->employee?->employee_number,
            'current_version'  => $currentVersion ? [
                'version_id'     => $currentVersion->document_version_id,
                'version_number' => $currentVersion->version_number,
                'file_name'      => $currentVersion->original_file_name,
                'mime_type'      => $currentVersion->mime_type,
                'file_size'      => $currentVersion->file_size_bytes,
                'sha256'         => $currentVersion->checksum_sha256,
                'uploaded_at'    => $currentVersion->uploaded_at?->toIso8601String(),
                'download_url'   => url("/api/v1/documents/versions/{$currentVersion->document_version_id}/download"),
            ] : null,
            'versions_count'   => $this->versions->count(),
            'created_at'       => $this->created_at?->toIso8601String(),
            '_links'           => [
                'versions' => url("/api/v1/documents/{$this->document_id}/versions"),
                'employee' => url("/api/v1/employees/{$this->employee_id}"),
            ],
        ];
    }
}
