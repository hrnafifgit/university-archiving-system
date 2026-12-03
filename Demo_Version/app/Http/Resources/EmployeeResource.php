<?php

namespace App\Http\Resources;

use App\Services\EncryptionAtRestService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * موارد الكادر — نسخة مختصرة (للقوائم والبحث)
 */
class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $unitAssignment = $this->relationLoaded('currentUnitAssignment') && $this->currentUnitAssignment
            ? $this->currentUnitAssignment
            : ($this->relationLoaded('latestUnitAssignment') ? $this->latestUnitAssignment : null);

        $unit = $unitAssignment?->organizationalUnit;

        $academicStaff = $this->relationLoaded('academicStaff') ? $this->academicStaff : null;
        $rankAssignment = $academicStaff?->relationLoaded('currentRankAssignment') && $academicStaff->currentRankAssignment
            ? $academicStaff->currentRankAssignment
            : ($academicStaff?->relationLoaded('latestRankAssignment') ? $academicStaff->latestRankAssignment : null);

        $types = [];
        if ($this->relationLoaded('academicStaff') && $this->academicStaff) {
            $types[] = 'academic';
        }
        if ($this->relationLoaded('administrativeStaff') && $this->administrativeStaff) {
            $types[] = 'administrative';
        }
        if ($this->relationLoaded('hourlyContractor') && $this->hourlyContractor) {
            $types[] = 'hourly';
        }

        return [
            'employee_id' => $this->employee_id,
            'employee_number' => $this->employee_number,
            'national_id' => EncryptionAtRestService::maskIdentifier($this->national_id),
            'full_name_ar' => $this->full_name_ar,
            'gender' => $this->gender,
            'gender_label' => StaffConstants::genderLabel($this->gender),
            'staff_type' => $this->staff_type_label,
            'staff_types' => $types,
            'is_active_record' => (bool) $this->is_active_record,
            'current_unit' => $unit ? [
                'unit_id' => $unitAssignment->organizational_unit_id,
                'unit_name' => $unit->unit_name_ar,
                'unit_type_id' => $unit->unit_type_id,
                'unit_type' => $unit->unit_type,
                'unit_type_name' => $unit->unit_type_name,
                'since' => $unitAssignment->start_date?->toDateString(),
            ] : null,
            'academic_rank' => $rankAssignment?->academicRank?->rank_name_ar,
            'phone_number' => EncryptionAtRestService::maskIdentifier($this->phone_number),
            'first_appointment_date' => $this->first_appointment_date?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            '_links' => [
                'self' => url("/api/v1/employees/{$this->employee_id}"),
                'documents' => url("/api/v1/employees/{$this->employee_id}/documents"),
            ],
        ];
    }
}
