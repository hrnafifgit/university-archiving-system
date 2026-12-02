<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class DecisionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $createdAt = $this->created_at
            ? ($this->created_at instanceof \DateTimeInterface
                ? $this->created_at->format(\DateTimeInterface::ATOM)
                : Carbon::parse((string) $this->created_at)->toIso8601String())
            : null;

        return [
            'decision_id'          => $this->decision_id,
            'decision_number'      => $this->decision_number,
            'annual_number'        => $this->annual_number,
            'decision_year'        => $this->decision_year,
            'decision_type_id'     => $this->decision_type_id,
            'decision_type'        => $this->type?->type_name_ar,
            'employee_id'          => $this->employee_id,
            'employee_name'        => $this->employee?->full_name_ar,
            'employee_number'      => $this->employee?->employee_number,
            'members'              => $this->whenLoaded('employees', fn () => $this->employees->map(fn ($m) => [
                'employee_id'     => $m->employee_id,
                'full_name_ar'    => $m->full_name_ar,
                'employee_number' => $m->employee_number,
            ])->values()),
            'issue_date'           => $this->issue_date?->toDateString(),
            'effective_start_date' => $this->effective_start_date?->toDateString(),
            'effective_end_date'   => $this->effective_end_date?->toDateString(),
            'is_valid'             => (bool) $this->is_valid,
            'statement'            => $this->statement,
            'notes'                => $this->notes,
            'created_at'           => $createdAt,
            '_links'               => [
                'self'     => url("/api/v1/decisions/{$this->decision_id}"),
                'employee' => $this->employee_id ? url("/api/v1/employees/{$this->employee_id}") : null,
            ],
        ];
    }
}
