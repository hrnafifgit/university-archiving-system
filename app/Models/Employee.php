<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use App\Services\ArabicSearchService;
use App\Services\EncryptionAtRestService;
use App\Services\RetirementCalculatorService;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;

class Employee extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'employees';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_number',
        'national_id',
        'full_name_ar',
        'gender',
        'date_of_birth',
        'birth_governorate_id',
        'place_of_birth',
        'phone_number',
        'address',
        'email',
        'first_appointment_date',
        'appointing_authority_id',
        'exact_specialization_id',
        'appointment_qual_level_id',
        'is_active',
    ];

    protected $hidden = [
        'national_id',
        'national_id_hash',
        'phone_number',
    ];

    protected static ?bool $cachedHasNationalIdHashColumn = null;

    public static function hasNationalIdHashColumn(): bool
    {
        if (self::$cachedHasNationalIdHashColumn === null) {
            try {
                self::$cachedHasNationalIdHashColumn = Schema::hasColumn('employees', 'national_id_hash');
            } catch (\Throwable) {
                self::$cachedHasNationalIdHashColumn = false;
            }
        }

        return self::$cachedHasNationalIdHashColumn;
    }

    public function getNationalIdAttribute($value): ?string
    {
        return EncryptionAtRestService::decryptString($value, 'pii');
    }

    public function setNationalIdAttribute($value): void
    {
        $trimmed = $value !== null ? trim((string) $value) : null;
        $clean = ($trimmed !== null && $trimmed !== '') ? $trimmed : null;
        if ($clean === null) {
            $this->attributes['national_id'] = null;
            if (self::hasNationalIdHashColumn()) {
                $this->attributes['national_id_hash'] = null;
            }

            return;
        }

        try {
            $plain = EncryptionAtRestService::decryptString($clean, 'pii');
        } catch (\Throwable) {
            $plain = $clean;
        }

        if ($plain !== null && str_starts_with($plain, EncryptionAtRestService::STRING_PREFIX)) {
            $this->attributes['national_id'] = EncryptionAtRestService::encryptBytes($plain, 'pii');
            $this->attributes['national_id'] = EncryptionAtRestService::STRING_PREFIX.base64_encode($this->attributes['national_id']);
        } else {
            $this->attributes['national_id'] = EncryptionAtRestService::encryptString($plain, 'pii');
        }

        if (self::hasNationalIdHashColumn()) {
            $this->attributes['national_id_hash'] = EncryptionAtRestService::blindIndex($plain, 'pii');
        }
    }

    public function getPhoneNumberAttribute($value): ?string
    {
        return EncryptionAtRestService::decryptString($value, 'pii');
    }

    public function setPhoneNumberAttribute($value): void
    {
        $trimmed = $value !== null ? trim((string) $value) : null;
        $clean = ($trimmed !== null && $trimmed !== '') ? $trimmed : null;
        if ($clean === null) {
            $this->attributes['phone_number'] = null;

            return;
        }

        try {
            $plain = EncryptionAtRestService::decryptString($clean, 'pii');
        } catch (\Throwable) {
            $plain = $clean;
        }

        if ($plain !== null && str_starts_with($plain, EncryptionAtRestService::STRING_PREFIX)) {
            $this->attributes['phone_number'] = EncryptionAtRestService::STRING_PREFIX.base64_encode(EncryptionAtRestService::encryptBytes($plain, 'pii'));
        } else {
            $this->attributes['phone_number'] = EncryptionAtRestService::encryptString($plain, 'pii');
        }
    }

    protected $casts = [
        'date_of_birth' => 'date',
        'first_appointment_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function getIsActiveRecordAttribute(): bool
    {
        if (array_key_exists('is_active', $this->attributes) && $this->attributes['is_active'] !== null && ! (bool) $this->attributes['is_active']) {
            return false;
        }

        if (array_key_exists('is_active_record', $this->attributes) && $this->attributes['is_active_record'] !== null) {
            return (bool) $this->attributes['is_active_record'];
        }

        if ($this->isHourly()) {
            return $this->hourlyContractor()
                ->whereHas('contracts', function (Builder $c): void {
                    $c->where(fn ($s) => $s->whereNull('contract_start_date')->orWhereDate('contract_start_date', '<=', now()->toDateString()))
                        ->where(fn ($e) => $e->whereNull('contract_end_date')->orWhereDate('contract_end_date', '>=', now()->toDateString()));
                })
                ->exists();
        }

        $curr = $this->relationLoaded('currentEmployment')
            ? $this->currentEmployment
            : $this->currentEmployment()->with('employmentStatus')->first();

        $statusName = (string) ($curr?->employmentStatus?->status_name_ar ?? '');

        return $statusName !== ''
            && ! in_array($statusName, ['بلغ أجل التقاعد', 'منقول من الجامعة', 'منقطع'], true)
            && $curr?->end_date === null;
    }

    /**
     * @return array{
     *     reference_date: ?string,
     *     gender_normalized: ?string,
     *     retirement_age: ?int,
     *     date_of_birth: ?string,
     *     service_start_date: ?string,
     *     age_retirement_date: ?Carbon,
     *     service_retirement_date: ?Carbon,
     *     earliest_retirement_date: ?Carbon,
     *     trigger: ?string,
     *     trigger_label: ?string,
     *     age_years: ?int,
     *     service_years: ?int,
     *     has_missing_inputs: bool,
     *     is_due: ?bool,
     *     check_status: string
     * }
     */
    public function retirementAssessment(?Carbon $referenceDate = null): array
    {
        return app(RetirementCalculatorService::class)->calculateForEmployee($this, $referenceDate);
    }

    public function getRetirementDateAttribute(): ?Carbon
    {
        return $this->retirementAssessment()['earliest_retirement_date'];
    }

    public function getServiceYearsAttribute(): ?int
    {
        return $this->retirementAssessment()['service_years'];
    }

    public function exactSpecialization(): BelongsTo
    {
        return $this->belongsTo(Specialization::class, 'exact_specialization_id', 'specialization_id');
    }

    public function appointmentQualLevel(): BelongsTo
    {
        return $this->belongsTo(QualificationLevel::class, 'appointment_qual_level_id', 'qualification_level_id');
    }

    public function appointingAuthority(): BelongsTo
    {
        return $this->belongsTo(AppointingAuthority::class, 'appointing_authority_id', 'appointing_authority_id');
    }

    public function birthGovernorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'birth_governorate_id', 'governorate_id');
    }

    /**
     * سجل التنقلات والعمل في الوحدات التنظيمية (يعمل_في N:M)
     */
    public function unitAssignments(): HasMany
    {
        return $this->hasMany(EmployeeUnitAssignment::class, 'employee_id', 'employee_id')
            ->orderByDesc('is_primary_unit')
            ->orderByDesc('start_date');
    }

    /**
     * الوحدة التنظيمية الأساسية الحالية النشطة
     */
    public function currentUnitAssignment(): HasOne
    {
        return $this->hasOne(EmployeeUnitAssignment::class, 'employee_id', 'employee_id')
            ->where('is_primary_unit', true)
            ->latest('start_date');
    }

    /**
     * أحدث وحدة أساسية (تشمل المؤرشفين/المتقاعدين)
     */
    public function latestUnitAssignment(): HasOne
    {
        return $this->hasOne(EmployeeUnitAssignment::class, 'employee_id', 'employee_id')
            ->where('is_primary_unit', true)
            ->latest('start_date');
    }

    public function getActiveUnitAssignmentAttribute(): ?EmployeeUnitAssignment
    {
        return $this->currentUnitAssignment ?? $this->latestUnitAssignment;
    }

    public function getCurrentUnitAttribute(): ?OrganizationalUnit
    {
        return $this->active_unit_assignment?->organizationalUnit;
    }

    /**
     * سجلات التوظيف والحالات الوظيفية المؤرخة (سجل وظيفي)
     */
    public function employmentRecords(): HasMany
    {
        return $this->hasMany(EmploymentRecord::class, 'employee_id', 'employee_id')
            ->orderByDesc('is_primary')
            ->orderByDesc('start_date');
    }

    /**
     * السجل الوظيفي الأساسي الحالي النشط
     */
    public function currentEmployment(): HasOne
    {
        return $this->hasOne(EmploymentRecord::class, 'employee_id', 'employee_id')
            ->where('is_primary', true)
            ->whereNull('end_date')
            ->latest('start_date');
    }

    /**
     * أحدث سجل وظيفي مسجل (سواء كان نشطاً أو منتهياً)
     */
    public function latestEmployment(): HasOne
    {
        return $this->hasOne(EmploymentRecord::class, 'employee_id', 'employee_id')
            ->where('is_primary', true)
            ->latest('start_date');
    }

    public function getActiveEmploymentAttribute(): ?EmploymentRecord
    {
        return $this->currentEmployment ?? $this->latestEmployment;
    }

    /**
     * المؤهلات الأكاديمية التراكمية
     */
    public function qualifications(): HasMany
    {
        return $this->hasMany(EmployeeQualification::class, 'employee_id', 'employee_id');
    }

    /**
     * سجل القرارات الإدارية التي يشملها الكادر (علاقة يشمل M:N)
     */
    public function decisions(): BelongsToMany
    {
        return $this->belongsToMany(
            EmployeeDecision::class,
            'employee_decision_members',
            'employee_id',
            'decision_id'
        )->withPivot('is_primary');
    }

    /**
     * ملفات الأرشيف والوثائق الرسمية
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'employee_id', 'employee_id');
    }

    /**
     * التقييمات الفصلية للكادر (مستوى الأداء الوظيفي ومستوى الانضباط)
     */
    public function evaluations(): HasMany
    {
        return $this->hasMany(EmployeeEvaluation::class, 'employee_id', 'employee_id')
            ->orderByDesc('academic_year')
            ->orderByDesc('semester');
    }

    public function latestEvaluation(): HasOne
    {
        return $this->hasOne(EmployeeEvaluation::class, 'employee_id', 'employee_id')
            ->orderByDesc('academic_year')
            ->orderByDesc('semester');
    }

    /**
     * وثيقة الصورة الشخصية الرسمية من الأرشيف (نوع PHOTO)
     */
    public function photoDocument(): HasOne
    {
        return $this->hasOne(Document::class, 'employee_id', 'employee_id')
            ->whereHas('documentType', fn (Builder $q) => $q->where('type_name_ar', 'الصورة الشخصية الرسمية'))
            ->whereHas('currentVersion')
            ->latest('document_date');
    }

    public function userAccount(): HasOne
    {
        return $this->hasOne(AppUser::class, 'employee_id', 'employee_id');
    }

    /**
     * تخصص الكادر الأكاديمي (Total Overlapping ISA 1)
     */
    public function academicStaff(): HasOne
    {
        return $this->hasOne(AcademicStaff::class, 'employee_id', 'employee_id');
    }

    /**
     * تخصص الكادر الإداري (Total Overlapping ISA 2)
     */
    public function administrativeStaff(): HasOne
    {
        return $this->hasOne(AdministrativeStaff::class, 'employee_id', 'employee_id');
    }

    /**
     * تخصص المتعاقدين بالساعات (Total Overlapping ISA 3)
     */
    public function hourlyContractor(): HasOne
    {
        return $this->hasOne(HourlyContractor::class, 'employee_id', 'employee_id');
    }

    /**
     * طلبات التعديل الرقمية وسير العمل
     */
    public function changeRequests(): HasMany
    {
        return $this->hasMany(ChangeRequest::class, 'employee_id', 'employee_id')->orderBy('submitted_at', 'desc');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class, 'employee_id', 'employee_id')->orderByDesc('created_at');
    }

    public function getCurrentAcademicRankAttribute(): ?AcademicRank
    {
        return $this->academicStaff?->currentRankAssignment?->academicRank
            ?? $this->academicStaff?->latestRankAssignment?->academicRank;
    }

    public function getCurrentJobGradeAttribute(): ?JobGrade
    {
        return $this->administrativeStaff?->currentGradeAssignment?->jobGrade
            ?? $this->administrativeStaff?->latestGradeAssignment?->jobGrade;
    }

    /**
     * حساب نوع الكادر الحصري (أكاديمي / إداري / متعاقد أكاديمي / متعاقد إداري).
     */
    public function getStaffTypeLabelAttribute(): string
    {
        $hasAcademic = $this->relationLoaded('academicStaff') ? (bool) $this->academicStaff : $this->academicStaff()->exists();
        $hasAdmin = $this->relationLoaded('administrativeStaff') ? (bool) $this->administrativeStaff : $this->administrativeStaff()->exists();
        $hourly = $this->relationLoaded('hourlyContractor') ? $this->hourlyContractor : $this->hourlyContractor()->first();

        if ($hasAcademic) {
            return 'أكاديمي';
        }
        if ($hasAdmin) {
            return 'إداري';
        }
        if ($hourly) {
            return $hourly->classification_label;
        }

        return 'غير محدد';
    }

    /**
     * التصنيف النوعي الموحد للكادر (academic | administrative).
     */
    public function primaryCategory(): ?string
    {
        if ($this->isAcademic()) {
            return 'academic';
        }
        if ($this->isAdministrative()) {
            return 'administrative';
        }
        if ($this->isHourly()) {
            $hourly = $this->relationLoaded('hourlyContractor') ? $this->hourlyContractor : $this->hourlyContractor()->first();

            return StaffConstants::normalizeHourlyClassification($hourly?->job_classification);
        }

        return null;
    }

    public function hasDualNote(): bool
    {
        return str_contains((string) ($this->attributes['notes'] ?? ''), 'مزدوج');
    }

    public static function appendDualNoteText(?string $notes): string
    {
        $trimmed = trim((string) $notes);
        $tag = '[مزدوج: يمارس مهاماً أكاديمية وإدارية]';
        if (str_contains($trimmed, 'مزدوج')) {
            return $trimmed;
        }

        return $trimmed !== '' ? $trimmed."\n".$tag : $tag;
    }

    public function getGenderLabelAttribute(): string
    {
        return StaffConstants::genderLabel($this->gender);
    }

    public function getApprovalStatusLabelAttribute(): string
    {
        return StaffConstants::approvalStatusLabel('approved');
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('employees.is_active', true);
    }

    /**
     * قصر الاستعلام على الكوادر ذوي الحالة الوظيفية النشطة.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('employees.is_active', true)
            ->where(function (Builder $activeQ): void {
                $activeQ->where(function (Builder $nonHourly): void {
                    $nonHourly->whereDoesntHave('hourlyContractor')
                        ->whereHas('currentEmployment.employmentStatus', fn (Builder $q) => $q->whereIn('status_name_ar', EmploymentStatus::ACTIVE_STATUS_NAMES));
                })->orWhere(function (Builder $hourly): void {
                    $hourly->whereHas('hourlyContractor.contracts', function (Builder $c): void {
                        $c->where(fn ($s) => $s->whereNull('contract_start_date')->orWhereDate('contract_start_date', '<=', now()->toDateString()))
                            ->where(fn ($e) => $e->whereNull('contract_end_date')->orWhereDate('contract_end_date', '>=', now()->toDateString()));
                    });
                });
            });
    }

    /**
     * قصر الاستعلام على الكوادر المعتمدة (توافقاً مرحلياً بعد إلغاء approval_status واعتماد الإنشاء المؤجل).
     */
    public function scopeApprovedOnly(Builder $query): Builder
    {
        return $query;
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user || ! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $query->where('employees.is_active', true);

        if ($user->isSelfOnly() || ($user->data_domain ?? 'all') === 'self') {
            return $user->employee_id
                ? $query->where('employees.employee_id', $user->employee_id)
                : $query->whereRaw('1 = 0');
        }

        $domain = (string) ($user->data_domain ?? 'all');
        $staffTypes = $user->effectiveStaffTypes();

        if ($domain === 'dispatched') {
            $applyDomainFilter = fn (Builder $domQ) => $domQ->whereHas('currentEmployment.employmentStatus', fn (Builder $sq) => $sq->where('status_name_ar', 'like', 'موفد%'));
        } elseif ($domain === 'contractor') {
            $applyDomainFilter = fn (Builder $domQ) => $domQ->whereHas('hourlyContractor');
        } elseif ($domain === 'academic_and_contractor') {
            $applyDomainFilter = fn (Builder $sub): Builder => $sub->where(function (Builder $nested): void {
                $nested->whereHas('academicStaff')->orWhereHas('hourlyContractor');
            });
        } elseif (! in_array('all', $staffTypes, true)) {
            $applyDomainFilter = fn (Builder $domQ) => $this->applyCategoryFilterToEloquent($domQ, $staffTypes);
        } else {
            $applyDomainFilter = null;
        }

        if ($applyDomainFilter !== null) {
            if ($user->employee_id) {
                $query->where(function (Builder $sub) use ($user, $applyDomainFilter) {
                    $sub->where('employees.employee_id', $user->employee_id)
                        ->orWhere($applyDomainFilter);
                });
            } else {
                $applyDomainFilter($query);
            }
        }

        $unitIds = $user->accessibleUnitIds();
        if ($unitIds === null && ($user->isSuperAdmin() || $user->isUniversityScoped() || $user->isUniversityAdmin())) {
            return $query;
        }

        if (empty($unitIds)) {
            return $user->employee_id
                ? $query->where('employees.employee_id', $user->employee_id)
                : $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $sub) use ($unitIds, $user) {
            if ($user->employee_id) {
                $sub->where('employees.employee_id', $user->employee_id);
            }

            $sub->orWhereHas('unitAssignments', function (Builder $rec) use ($unitIds) {
                $rec->whereIn('organizational_unit_id', $unitIds)
                    ->where('is_primary_unit', true)
                    ->whereRaw(
                        'NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_o '
                        .'WHERE eou_o.employee_id = employee_organizational_units.employee_id '
                        .'AND eou_o.is_primary_unit = true '
                        .'AND (eou_o.start_date > employee_organizational_units.start_date '
                        .'OR (eou_o.start_date = employee_organizational_units.start_date '
                        .'AND eou_o.organizational_unit_id > employee_organizational_units.organizational_unit_id)))'
                    );
            });
        });
    }

    public function scopeOfStaffCategories(Builder $query, array $staffTypes): Builder
    {
        return $this->applyCategoryFilterToEloquent($query, $staffTypes);
    }

    /**
     * تصفية موحدة لتصنيف الكادر (أكاديمي، إداري، دائم، متعاقد، مزدوج) عبر كامل النظام.
     */
    public function scopeOfStaffTypeFilter(Builder $query, ?string $type): Builder
    {
        $type = trim((string) $type);
        if ($type === '' || $type === 'all') {
            return $query;
        }

        return match ($type) {
            'academic' => $query->where(function (Builder $q): void {
                $q->whereHas('academicStaff')
                    ->orWhereHas('hourlyContractor', fn (Builder $hq) => $hq->whereRaw(StaffConstants::hourlyAcademicSqlCondition('hourly_contractors')));
            }),
            'administrative' => $query->where(function (Builder $q): void {
                $q->whereHas('administrativeStaff')
                    ->orWhereHas('hourlyContractor', fn (Builder $hq) => $hq->whereRaw('NOT ('.StaffConstants::hourlyAcademicSqlCondition('hourly_contractors').')'));
            }),
            'academic_permanent' => $query->whereHas('academicStaff'),
            'administrative_permanent' => $query->whereHas('administrativeStaff'),
            'hourly_academic' => $query->whereHas('hourlyContractor', fn (Builder $hq) => $hq->whereRaw(StaffConstants::hourlyAcademicSqlCondition('hourly_contractors'))),
            'hourly_administrative' => $query->whereHas('hourlyContractor', fn (Builder $hq) => $hq->whereRaw('NOT ('.StaffConstants::hourlyAcademicSqlCondition('hourly_contractors').')')),
            'dual' => $query->where(fn (Builder $s) => $s->whereHas('academicStaff')->whereHas('administrativeStaff')),
            'hourly', 'contractor' => $query->whereHas('hourlyContractor'),
            default => $query,
        };
    }

    private function applyCategoryFilterToEloquent(Builder $query, array $staffTypes): Builder
    {
        $normalized = StaffConstants::normalizeStaffTypes($staffTypes);
        if (in_array('all', $normalized, true)) {
            return $query;
        }
        if (empty($normalized)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $catQ) use ($normalized) {
            if (in_array('academic', $normalized, true)) {
                $catQ->orWhereHas('academicStaff')
                    ->orWhereHas('hourlyContractor', fn (Builder $hq) => $hq->whereRaw(StaffConstants::hourlyAcademicSqlCondition('hourly_contractors')));
            }

            if (in_array('administrative', $normalized, true)) {
                $catQ->orWhereHas('administrativeStaff')
                    ->orWhereHas('hourlyContractor', fn (Builder $hq) => $hq->whereRaw('NOT ('.StaffConstants::hourlyAcademicSqlCondition('hourly_contractors').')'));
            }
        });
    }

    public function isRetired(): bool
    {
        $retiredNames = ['بلغ أجل التقاعد', 'متقاعد'];

        return $this->relationLoaded('employmentRecords')
            ? $this->employmentRecords->contains(fn ($r) => in_array($r->employmentStatus?->status_name_ar, $retiredNames, true))
            : $this->employmentRecords()
                ->whereHas('employmentStatus', fn (Builder $q) => $q->whereIn('status_name_ar', $retiredNames))
                ->exists();
    }

    public function isAcademic(): bool
    {
        return $this->relationLoaded('academicStaff') ? $this->academicStaff !== null : $this->academicStaff()->exists();
    }

    public function isAdministrative(): bool
    {
        return $this->relationLoaded('administrativeStaff') ? $this->administrativeStaff !== null : $this->administrativeStaff()->exists();
    }

    public function isHourly(): bool
    {
        return $this->relationLoaded('hourlyContractor') ? $this->hourlyContractor !== null : $this->hourlyContractor()->exists();
    }

    public function hasAnySubtype(): bool
    {
        return $this->isAcademic() || $this->isAdministrative() || $this->isHourly();
    }

    /**
     * رصد تضارب المسار: كادر إداري يحمل دكتوراه أو مسجل بصفة مزدوجة (أكاديمي + إداري) ولم يُحسم انتقاله المالي.
     */
    public function hasDualRoleConflict(): bool
    {
        if ($this->hasDualNote()) {
            return true;
        }

        if (! $this->isAdministrative()) {
            return false;
        }

        if ($this->isAcademic()) {
            return true;
        }

        $quals = $this->relationLoaded('qualifications')
            ? $this->qualifications
            : $this->qualifications()->with('level')->get();

        return $quals->contains(fn ($q) => str_contains((string) $q->level?->level_name_ar, 'دكتوراه'));
    }

    public function getDualRoleConflictNoteAttribute(): ?string
    {
        if (! $this->hasDualRoleConflict()) {
            return null;
        }

        if ($this->hasDualNote() || $this->isAcademic()) {
            return 'تنبيه تضارب مسار: مسجل بصفة مزدوجة (أكاديمي وإداري) — يرجى مراجعة الوضع المالي والإداري.';
        }

        return 'تنبيه تضارب مسار: مسجل في الكادر الإداري ويحمل مؤهل دكتوراه — يُرجى التحقق من تعيينه/انتقاله إلى الكادر الأكاديمي.';
    }

    /**
     * نطاق بحث عربي مطبع ومُفهرَس (يدعم توحيد الهمزات والتاء المربوطة وتعدد الكلمات).
     */
    public function scopeSearch(Builder $query, ?string $term, bool $includePhone = true): Builder
    {
        $raw = trim((string) $term);
        if ($raw === '') {
            return $query;
        }

        $cleanRaw = ArabicSearchService::stripPersonTitle($raw);
        $cleanRaw = $cleanRaw !== '' ? $cleanRaw : $raw;

        return $query->where(function (Builder $sub) use ($raw, $cleanRaw) {
            $sub->where(function (Builder $nameMatch) use ($cleanRaw) {
                ArabicSearchService::whereNormalizedMatch(
                    $nameMatch,
                    'employees.full_name_ar',
                    $cleanRaw,
                    true,
                    'where'
                );
            });
            ArabicSearchService::whereIdentifierMatch($sub, 'employees.employee_number', $raw, 'or');
        });
    }
}
