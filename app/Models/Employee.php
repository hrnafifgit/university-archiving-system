<?php

namespace App\Models;

use App\Services\ArabicSearchService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'employees';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    const CREATED_AT = 'created_at';

    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'employee_number',
        'national_id',
        'full_name_ar',
        'gender',
        'date_of_birth',
        'place_of_birth',
        'phone_number',
        'address',
        'email',
        'first_appointment_date',
        'initial_appointing_entity',
        'exact_specialization_id',
        'appointment_qual_level_id',
        'notes',
        'approval_status',
        'is_active_record',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'first_appointment_date' => 'date',
        'is_active_record' => 'boolean',
    ];

    public function exactSpecialization(): BelongsTo
    {
        return $this->belongsTo(Specialization::class, 'exact_specialization_id', 'specialization_id');
    }

    public function appointmentQualLevel(): BelongsTo
    {
        return $this->belongsTo(QualificationLevel::class, 'appointment_qual_level_id', 'qualification_level_id');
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
            ->whereNull('end_date')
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
     * كشوف الراتب الخاصة بالكادر (كيان ضعيف مستقل)
     */
    public function payrollRecords(): HasMany
    {
        return $this->hasMany(PayrollRecord::class, 'employee_id', 'employee_id')
            ->orderByDesc('payroll_month')
            ->orderByDesc('created_at');
    }

    public function latestPayroll(): HasOne
    {
        return $this->hasOne(PayrollRecord::class, 'employee_id', 'employee_id')
            ->orderByDesc('payroll_month')
            ->orderByDesc('created_at');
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
        );
    }

    /**
     * ملفات الأرشيف والوثائق الرسمية
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'employee_id', 'employee_id');
    }

    /**
     * وثيقة الصورة الشخصية الرسمية من الأرشيف (نوع PHOTO)
     */
    public function photoDocument(): HasOne
    {
        return $this->hasOne(Document::class, 'employee_id', 'employee_id')
            ->whereHas('documentType', fn (Builder $q) => $q->where('type_code', 'PHOTO'))
            ->whereHas('currentVersion')
            ->latest('created_at');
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
     * حساب نوع الكادر ديناميكياً مع دعم الجمع بين التصنيفات
     */
    public function getStaffTypeLabelAttribute(): string
    {
        $hasAcademic = $this->relationLoaded('academicStaff') ? (bool) $this->academicStaff : $this->academicStaff()->exists();
        $hasAdmin = $this->relationLoaded('administrativeStaff') ? (bool) $this->administrativeStaff : $this->administrativeStaff()->exists();
        $hasHourly = $this->relationLoaded('hourlyContractor') ? (bool) $this->hourlyContractor : $this->hourlyContractor()->exists();

        if ($hasAcademic && $hasAdmin) {
            return 'أكاديمي وإداري';
        } elseif ($hasAcademic) {
            return 'أكاديمي';
        } elseif ($hasAdmin) {
            return 'إداري';
        } elseif ($hasHourly) {
            return 'متعاقد بالساعة';
        }

        return 'غير محدد';
    }

    public function getGenderLabelAttribute(): string
    {
        return StaffConstants::genderLabel($this->gender);
    }

    public function getApprovalStatusLabelAttribute(): string
    {
        return StaffConstants::approvalStatusLabel($this->approval_status ?? 'approved');
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSelfOnly() || ($user->data_domain ?? 'all') === 'self') {
            return $user->employee_id
                ? $query->where('employees.employee_id', $user->employee_id)
                : $query->whereRaw('1 = 0');
        }

        if (! $user->isSuperAdmin() && ! empty($user->data_domain) && $user->data_domain !== 'all') {
            $applyDomainFilter = function (Builder $domQ) use ($user): void {
                match ($user->data_domain) {
                    'academic' => $domQ->whereHas('academicStaff'),
                    'administrative' => $domQ->where(function (Builder $dq) {
                        $dq->whereHas('administrativeStaff')
                            ->orWhereHas('hourlyContractor', fn (Builder $hc) => $hc->whereIn('job_classification', ['إداري', 'فني', 'administrative', 'technical']));
                    }),
                    'contractor' => $domQ->whereHas('hourlyContractor'),
                    'academic_and_contractor' => $domQ->where(fn (Builder $dq) => $dq->whereHas('academicStaff')->orWhereHas('hourlyContractor')),
                    'dispatched' => $domQ->whereHas('qualifications', fn (Builder $q) => $q->whereNotNull('dispatch_decision_id')),
                    default => null,
                };
            };

            if ($user->employee_id) {
                $query->where(function (Builder $sub) use ($user, $applyDomainFilter) {
                    $sub->where('employees.employee_id', $user->employee_id)
                        ->orWhere($applyDomainFilter);
                });
            } else {
                $applyDomainFilter($query);
            }
        }

        if ($user->isSuperAdmin() || $user->isUniversityAdmin() || $user->scope_level === 'university') {
            return $query;
        }

        $unitIds = $user->accessibleUnitIds();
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
                    ->where(function (Builder $activeOrFinal) {
                        $activeOrFinal->whereNull('end_date')
                            ->orWhere(function (Builder $finalPrimary) {
                                $finalPrimary->where('is_primary_unit', true)
                                    ->whereDoesntHave('employee.unitAssignments', fn (Builder $open) => $open->whereNull('end_date'));
                            });
                    });
            });
        });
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
        if (! $this->isAdministrative()) {
            return false;
        }

        if ($this->isAcademic()) {
            return true;
        }

        $quals = $this->relationLoaded('qualifications')
            ? $this->qualifications
            : $this->qualifications()->with('level')->get();

        return $quals->contains(fn ($q) => in_array($q->level?->level_code, ['DOCTORATE', 'PROF_DOCTORATE', 'PHD'], true)
            || str_contains((string) $q->level?->level_name_ar, 'دكتوراه'));
    }

    public function getDualRoleConflictNoteAttribute(): ?string
    {
        if (! $this->hasDualRoleConflict()) {
            return null;
        }

        if ($this->isAcademic()) {
            return 'تنبيه تضارب مسار: مسجل كإداري وأكاديمي معاً (مزدوج الصفة) — يرجى مراجعة الوضع المالي والإداري.';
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

        return $query->where(function (Builder $sub) use ($raw, $includePhone) {
            ArabicSearchService::whereNormalizedMatch($sub, 'employees.full_name_ar', $raw, true, 'where');
            ArabicSearchService::whereIdentifierMatch($sub, 'employees.employee_number', $raw, 'or');
            ArabicSearchService::whereIdentifierMatch($sub, 'employees.national_id', $raw, 'or');

            if ($includePhone) {
                ArabicSearchService::whereIdentifierMatch($sub, 'employees.phone_number', $raw, 'or');
            }
        });
    }

    /**
     * اشتقاق وتحديث حالة النشاط (~نشط) استناداً للحالة الوظيفية الحالية.
     */
    public function syncDerivedActiveFlag(): void
    {
        $curr = $this->currentEmployment()->with('employmentStatus')->first()
            ?? $this->latestEmployment()->with('employmentStatus')->first();

        if ($curr && $curr->employmentStatus) {
            $active = (bool) $curr->employmentStatus->is_active_status && $curr->end_date === null;
            if ($this->is_active_record !== $active) {
                $this->update(['is_active_record' => $active]);
            }
        }
    }
}
