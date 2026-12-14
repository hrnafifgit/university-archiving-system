<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\AppointingAuthority;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Models\University;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * خدمة موحدة لإنشاء والتحقق من البيانات المرجعية (MasterData & QuickAdd) ومنع التكرار والحلقات الهرمية.
 */
class ReferenceLookupService
{
    private const FORBIDDEN_RANK_WORDS = [
        'بكالريوس',
        'بكالوريوس',
        'ماجستير',
        'دكتوراه',
        'دبلوم',
        'ثانوية',
        'بورد',
    ];

    public function normalizeCode(Request $request, string $field): void
    {
        if ($request->filled($field)) {
            $request->merge([$field => strtoupper(trim((string) $request->input($field)))]);
        }
    }

    /**
     * التحقق من عدم احتواء اسم الرتبة العلمية على مسميات المؤهلات العلمية.
     */
    public function validateRankNameNotQualification(string $rankNameAr): ?string
    {
        foreach (self::FORBIDDEN_RANK_WORDS as $word) {
            if (stripos($rankNameAr, $word) !== false) {
                return "اسم الرتبة لا يمكن أن يحتوي على كلمة \"$word\" لأنها تخص مستويات المؤهل.";
            }
        }

        return null;
    }

    /**
     * كشف الحلقات الدائرية في الجداول الهرمية (مثل الوحدات التنظيمية والتخصصات).
     *
     * @param  class-string<Model>  $modelClass
     */
    public function wouldCreateCycle(
        string $modelClass,
        string $pkColumn,
        string $parentColumn,
        string $recordId,
        string $candidateParentId
    ): bool {
        $visited = [$recordId];
        $current = $candidateParentId;

        while ($current !== null && $current !== '') {
            if (in_array($current, $visited, true)) {
                return true;
            }
            $visited[] = $current;
            $current = $modelClass::where($pkColumn, $current)->value($parentColumn);
        }

        return false;
    }

    public function createUnit(array $validated, bool $isQuickAdd = false, bool $isActive = true): OrganizationalUnit
    {
        $unitTypeId = ! empty($validated['unit_type_id'])
            ? (int) $validated['unit_type_id']
            : UnitType::ensureByCode((string) ($validated['unit_type'] ?? (! empty($validated['parent_unit_id']) ? 'department' : 'faculty')))->unit_type_id;

        $unit = OrganizationalUnit::create([
            'unit_name_ar' => trim((string) $validated['unit_name_ar']),
            'unit_name_en' => $validated['unit_name_en'] ?? null,
            'unit_type_id' => $unitTypeId,
            'parent_unit_id' => $validated['parent_unit_id'] ?? null,
            'is_active' => $isActive,
            'created_at' => now(),
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_UNIT', 'organizational_units', $unit->organizational_unit_id, null, $unit->toArray());
        } else {
            AuditLogService::log('UNIT_CREATE', 'organizational_units', $unit->organizational_unit_id, null, $validated);
            StaffConstants::clearStatsCache();
        }

        return $unit;
    }

    public function createUnitType(array $validated, bool $isActive = true): UnitType
    {
        $scopeLevel = strtolower(trim((string) ($validated['scope_level'] ?? '')));
        if (! in_array($scopeLevel, ['university', 'faculty', 'department', 'unit'], true)) {
            $scopeLevel = ! empty($validated['is_top_branch']) ? 'faculty' : 'unit';
        }

        $unitType = UnitType::create([
            'type_name_ar' => trim((string) $validated['type_name_ar']),
            'type_name_en' => $validated['type_name_en'] ?? null,
            'is_top_branch' => (bool) ($validated['is_top_branch'] ?? false),
            'is_scope_enabled' => array_key_exists('is_scope_enabled', $validated)
                ? (bool) $validated['is_scope_enabled']
                : in_array($scopeLevel, ['university', 'faculty'], true),
            'scope_level' => $scopeLevel,
            'sort_order' => (int) ($validated['sort_order'] ?? ((int) UnitType::max('sort_order') + 1)),
            'is_active' => $isActive,
        ]);

        AuditLogService::log('UNIT_TYPE_CREATE', 'unit_types', null, null, array_merge($validated, ['id' => $unitType->unit_type_id]));
        ReferenceCacheService::clearCache();

        return $unitType;
    }

    public function createRank(array $validated, bool $isQuickAdd = false): AcademicRank
    {
        $rank = AcademicRank::create([
            'rank_name_ar' => trim((string) $validated['rank_name_ar']),
            'rank_name_en' => $validated['rank_name_en'] ?? null,
            'rank_code' => $this->resolveCode($validated['rank_code'] ?? null, 'RNK'),
            'rank_order' => $validated['rank_order'] ?? ((int) AcademicRank::max('rank_order') + 1),
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_RANK', 'academic_ranks', $rank->academic_rank_id, null, $rank->toArray());
        } else {
            AuditLogService::log('RANK_CREATE', 'academic_ranks', $rank->academic_rank_id, null, $validated);
            StaffConstants::clearStatsCache();
        }

        return $rank;
    }

    public function createGrade(array $validated, bool $isQuickAdd = false): JobGrade
    {
        $grade = JobGrade::create([
            'grade_name_ar' => trim((string) $validated['grade_name_ar']),
            'grade_name_en' => $validated['grade_name_en'] ?? null,
            'grade_code' => $this->resolveCode($validated['grade_code'] ?? null, 'GRD'),
            'description' => $validated['description'] ?? null,
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_GRADE', 'job_grades', $grade->job_grade_id, null, $grade->toArray());
        } else {
            AuditLogService::log('GRADE_CREATE', 'job_grades', $grade->job_grade_id, null, $validated);
            StaffConstants::clearStatsCache();
        }

        return $grade;
    }

    public function createStatus(array $validated, bool $isQuickAdd = false, bool $isActiveStatus = true): EmploymentStatus
    {
        $status = EmploymentStatus::create([
            'status_name_ar' => trim((string) $validated['status_name_ar']),
            'status_name_en' => $validated['status_name_en'] ?? null,
            'status_code' => $this->resolveCode($validated['status_code'] ?? null, 'STS'),
            'is_active_status' => $isActiveStatus,
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_STATUS', 'employment_statuses', null, null, $status->toArray());
        } else {
            AuditLogService::log('STATUS_CREATE', 'employment_statuses', null, null, array_merge($validated, ['id' => $status->employment_status_id]));
            StaffConstants::clearStatsCache();
        }

        return $status;
    }

    public function createJobPosition(array $validated, bool $isQuickAdd = false, bool $isActive = true): JobPosition
    {
        $pos = JobPosition::create([
            'position_name_ar' => trim((string) $validated['position_name_ar']),
            'position_name_en' => $validated['position_name_en'] ?? null,
            'position_code' => $this->resolveCode($validated['position_code'] ?? null, 'POS'),
            'is_active' => $isActive,
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_POSITION', 'job_positions', null, null, $pos->toArray());
        } else {
            AuditLogService::log('POSITION_CREATE', 'job_positions', null, null, array_merge($validated, ['id' => $pos->job_position_id]));
            StaffConstants::clearStatsCache();
        }

        return $pos;
    }

    public function createPayrollStatus(array $validated, bool $isQuickAdd = false, bool $isActive = true): PayrollStatus
    {
        $ps = PayrollStatus::create([
            'status_name_ar' => trim((string) $validated['status_name_ar']),
            'status_code' => $this->resolveCode($validated['status_code'] ?? null, 'PAY'),
            'scope' => $validated['scope'] ?? 'all',
            'is_active' => $isActive,
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_PAYROLL_STATUS', 'payroll_statuses', null, null, $ps->toArray());
        } else {
            AuditLogService::log('PAYROLL_STATUS_CREATE', 'payroll_statuses', null, null, array_merge($validated, ['id' => $ps->payroll_status_id]));
            StaffConstants::clearStatsCache();
        }

        return $ps;
    }

    public function createDocType(
        array $validated,
        bool $isQuickAdd = false,
        bool $isRequiredByDefault = false,
        bool $isActive = true
    ): DocumentType {
        $dt = DocumentType::create([
            'type_name_ar' => trim((string) $validated['type_name_ar']),
            'type_name_en' => $validated['type_name_en'] ?? null,
            'type_code' => $this->resolveCode($validated['type_code'] ?? null, 'DOC'),
            'applies_to' => $validated['applies_to'] ?? 'employee',
            'is_required_by_default' => $isRequiredByDefault,
            'is_active' => $isActive,
        ]);

        AuditLogService::log(
            $isQuickAdd ? 'QUICK_ADD_DOCTYPE' : 'DOCTYPE_CREATE',
            'document_types',
            $dt->document_type_id,
            null,
            $isQuickAdd ? $dt->toArray() : $validated
        );

        return $dt;
    }

    public function createQualificationLevel(array $validated, bool $isQuickAdd = false): QualificationLevel
    {
        $ql = QualificationLevel::create([
            'level_name_ar' => trim((string) $validated['level_name_ar']),
            'level_name_en' => $validated['level_name_en'] ?? null,
            'level_code' => $this->resolveCode($validated['level_code'] ?? null, 'QL'),
            'level_order' => $validated['level_order'] ?? ((int) QualificationLevel::max('level_order') + 1),
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_QUALLEVEL', 'qualification_levels', null, null, $ql->toArray());
        } else {
            AuditLogService::log('QUALLEVEL_CREATE', 'qualification_levels', null, null, array_merge($validated, ['id' => $ql->qualification_level_id]));
        }

        return $ql;
    }

    public function createSpecialization(array $validated, bool $isQuickAdd = false, bool $isActive = true): Specialization
    {
        if ($isQuickAdd) {
            $spec = Specialization::firstOrCreate(
                [
                    'specialization_name_ar' => trim((string) $validated['specialization_name_ar']),
                    'specialization_type' => $validated['specialization_type'] ?? 'sub',
                ],
                [
                    'parent_specialization_id' => $validated['parent_specialization_id'] ?? null,
                    'is_active' => true,
                ]
            );
            AuditLogService::log('QUICK_ADD_SPEC', 'specializations', $spec->specialization_id, null, $spec->toArray());

            return $spec;
        }

        $spec = Specialization::create([
            'specialization_name_ar' => trim((string) $validated['specialization_name_ar']),
            'specialization_name_en' => $validated['specialization_name_en'] ?? null,
            'specialization_type' => $validated['specialization_type'],
            'parent_specialization_id' => $validated['parent_specialization_id'] ?? null,
            'is_active' => $isActive,
        ]);
        AuditLogService::log('SPEC_CREATE', 'specializations', $spec->specialization_id, null, $validated);

        return $spec;
    }

    public function createJobTitle(array $validated, bool $isQuickAdd = false, bool $isActive = true): JobTitle
    {
        $jt = JobTitle::create([
            'title_name_ar' => trim((string) $validated['title_name_ar']),
            'title_name_en' => $validated['title_name_en'] ?? null,
            'is_active' => $isActive,
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_JOBTITLE', 'job_titles', $jt->job_title_id, null, $jt->toArray());
        } else {
            AuditLogService::log('JOBTITLE_CREATE', 'job_titles', $jt->job_title_id, null, $validated);
            StaffConstants::clearStatsCache();
        }

        return $jt;
    }

    public function createUniversity(array $validated, bool $isQuickAdd = false): University
    {
        if ($isQuickAdd) {
            $u = University::firstOrCreate(
                [
                    'university_name_ar' => trim((string) $validated['university_name_ar']),
                    'country_id' => $validated['country_id'] ?? null,
                ],
                ['is_active' => true]
            );
            AuditLogService::log('QUICK_ADD_UNIV', 'universities', $u->university_id, null, $u->toArray());

            return $u;
        }

        $u = University::create([
            'university_name_ar' => trim((string) $validated['university_name_ar']),
            'country_id' => $validated['country_id'] ?? null,
            'is_active' => true,
        ]);
        AuditLogService::log('UNIVERSITY_CREATE', 'universities', $u->university_id, null, $validated);

        return $u;
    }

    public function createDecisionType(
        array $validated,
        bool $isQuickAdd = false,
        bool $requiresEndDate = false,
        bool $isActive = true
    ): DecisionType {
        $dt = DecisionType::create([
            'type_name_ar' => trim((string) $validated['type_name_ar']),
            'type_name_en' => $validated['type_name_en'] ?? null,
            'type_code' => $this->resolveCode($validated['type_code'] ?? null, 'DEC'),
            'requires_end_date' => $requiresEndDate,
            'is_active' => $isActive,
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_DECISION_TYPE', 'decision_types', null, null, $dt->toArray());
        } else {
            AuditLogService::log('DECISIONTYPE_CREATE', 'decision_types', null, null, array_merge($validated, ['id' => $dt->decision_type_id]));
        }

        return $dt;
    }

    public function createCountry(array $validated): Country
    {
        $country = Country::create([
            'country_name_ar' => trim((string) $validated['country_name_ar']),
            'country_name_en' => $validated['country_name_en'] ?? null,
            'iso_code' => ! empty($validated['iso_code']) ? strtoupper((string) $validated['iso_code']) : null,
        ]);

        AuditLogService::log('COUNTRY_CREATE', 'countries', null, null, array_merge($validated, ['id' => $country->country_id]));

        return $country;
    }

    public function createAppointingAuthority(array $validated, bool $isQuickAdd = false, bool $isActive = true): AppointingAuthority
    {
        $authority = AppointingAuthority::create([
            'name_ar' => trim((string) $validated['name_ar']),
            'is_active' => $isActive,
        ]);

        if ($isQuickAdd) {
            AuditLogService::log('QUICK_ADD_APPOINTING_AUTHORITY', 'appointing_authorities', null, null, $authority->toArray());
        } else {
            AuditLogService::log('APPOINTING_AUTHORITY_CREATE', 'appointing_authorities', null, null, array_merge($validated, ['id' => $authority->appointing_authority_id]));
        }

        return $authority;
    }

    /**
     * إيجاد أو إنشاء الجامعة بالاسم وربط الدولة تلقائياً إن لم تُمرّر.
     *
     * @return array{0: ?string, 1: int|string|null}
     */
    public function resolveUniversity(?string $universityId, ?string $universityName, int|string|null $countryId): array
    {
        $resolvedUnivId = $universityId ?: null;
        if (! $resolvedUnivId && $universityName !== null && trim($universityName) !== '') {
            $univ = University::where('university_name_ar', trim($universityName))
                ->when(! empty($countryId), fn ($q) => $q->where('country_id', $countryId))
                ->first()
                ?? University::create([
                    'university_name_ar' => trim($universityName),
                    'country_id' => $countryId ?: null,
                    'is_active' => true,
                ]);
            $resolvedUnivId = (string) $univ->university_id;
        }

        $resolvedCountryId = $countryId ?: null;
        if ($resolvedUnivId && ! $resolvedCountryId) {
            $resolvedCountryId = University::where('university_id', $resolvedUnivId)->value('country_id');
        }

        return [$resolvedUnivId, $resolvedCountryId];
    }

    private function resolveCode(?string $raw, string $prefix, int $randomLen = 4): string
    {
        if (! empty($raw)) {
            return strtoupper(trim($raw));
        }

        return $prefix.'-'.strtoupper(Str::random($randomLen));
    }
}
