<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use App\Models\Scopes\ActiveOnlyScope;
use App\Services\EncryptionAtRestService;
use App\Services\ReferenceCacheService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChangeRequest extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'change_requests';

    protected $primaryKey = 'request_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'requested_by_user_id',
        'request_type',
        'target_table',
        'target_record_id',
        'requested_values',
        'status', // pending, in_review, approved, rejected, applied
        'submitted_at',
    ];

    protected $casts = [
        'requested_values' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'requested_by_user_id', 'user_id')
            ->withoutGlobalScope(ActiveOnlyScope::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ChangeRequestApproval::class, 'request_id', 'request_id')->orderBy('acted_at', 'asc');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return in_array($this->status, ['approved', 'applied']);
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    /**
     * أحدث سجل إعادة للمراجعة والتعديل إن كان الطلب ما زال مفتوحاً ولم يُعَد إرساله بعده.
     */
    public function latestRevisionApproval(): ?ChangeRequestApproval
    {
        if (! in_array($this->status, ['pending', 'in_review'], true)) {
            return null;
        }

        $approvals = $this->relationLoaded('approvals') ? $this->approvals : $this->approvals()->get();
        $latest = $approvals
            ->sortByDesc(fn (ChangeRequestApproval $a): string => sprintf(
                '%010d_%s',
                $a->acted_at?->getTimestamp() ?? 0,
                (string) $a->approval_id
            ))
            ->first();

        if (! $latest || $latest->action !== 'revision_requested') {
            return null;
        }

        if ($this->submitted_at && $latest->acted_at && $this->submitted_at->gt($latest->acted_at)) {
            return null;
        }

        return $latest;
    }

    /**
     * هل الطلب مُعاد حالياً لمقدم الطلب للمراجعة والتعديل وإعادة الإرسال؟
     */
    public function isReturnedForRevision(): bool
    {
        return $this->latestRevisionApproval() !== null;
    }

    public function getRevisionReasonAttribute(): ?string
    {
        return $this->latestRevisionApproval()?->notes;
    }

    public function getReferenceCodeAttribute(): string
    {
        return strtoupper(substr((string) $this->request_id, -8));
    }

    public function getChangeCategoryAttribute(): string
    {
        if ($this->request_type === 'document_attachment' || $this->target_table === 'documents') {
            return 'document_upload';
        }

        return match ((string) $this->target_table) {
            'academic_staff', 'academic_rank_histories' => 'academic_data',
            'administrative_staff', 'administrative_grade_histories' => 'admin_data',
            'hourly_contractors', 'contractor_contracts' => 'hourly_data',
            'employee_qualifications' => 'qualification',
            'employee_decisions' => 'decision',
            'employment_records', 'employee_organizational_units' => 'employment',
            default => 'personal_data',
        };
    }

    public function getCompetentAuthorityAttribute(): string
    {
        return WorkflowService::deriveCompetentAuthority(
            $this->employee,
            $this->change_category,
            $this->target_table,
            $this->request_type,
            (array) $this->requested_values
        );
    }

    public function getResolvedAtAttribute()
    {
        if (! in_array($this->status, ['approved', 'applied', 'rejected'], true)) {
            return null;
        }

        $approvals = $this->relationLoaded('approvals') ? $this->approvals : $this->approvals()->get();

        return $approvals->sortByDesc('acted_at')->first()?->acted_at;
    }

    public function getRejectionReasonAttribute(): ?string
    {
        if ($this->status !== 'rejected') {
            return null;
        }

        $approvals = $this->relationLoaded('approvals') ? $this->approvals : $this->approvals()->get();
        $rejectedNote = $approvals->where('action', 'rejected')->sortByDesc('acted_at')->first()?->notes;

        return $rejectedNote ?: ($this->notes ?: null);
    }

    public function getCategoryLabelAttribute(): string
    {
        return StaffConstants::changeRequestCategoryLabel($this->change_category);
    }

    public function getStatusLabelAttribute(): string
    {
        return StaffConstants::changeRequestStatusLabel($this->status);
    }

    public function getRequestTypeLabelAttribute(): string
    {
        if ($this->request_type === 'accreditation' && $this->target_table === 'app_users') {
            return 'طلب إنشاء حساب جديد';
        }

        return StaffConstants::changeRequestTypeLabel($this->request_type);
    }

    public function getCompetentAuthorityLabelAttribute(): string
    {
        return StaffConstants::competentAuthorityLabel($this->competent_authority);
    }

    public function getRequestChannelLabelAttribute(): string
    {
        $channel = $this->requestedBy?->isFacultyAdmin() ? 'college_office' : 'web_portal';

        return StaffConstants::requestChannelLabel($channel);
    }

    public function getCurrentStageAttribute(): ?string
    {
        return WorkflowService::currentStage($this);
    }

    public function getCurrentStageLabelAttribute(): string
    {
        $stage = $this->current_stage;
        if ($stage === null) {
            return $this->status_label;
        }

        return WorkflowService::levelLabel($stage, $this->competent_authority);
    }

    /**
     * ملخص مختصر ومباشر يوضح الإجراء أو التعديل المطلوب دون حشو أو تكرار.
     */
    public function getActionSummaryAttribute(): string
    {
        $requested = (array) $this->requested_values;

        if ($this->request_type === 'document_attachment') {
            $docTitle = $requested['document_title'] ?? $requested['title'] ?? null;

            return $docTitle ? 'إرفاق: '.$docTitle : ($this->notes ?: 'إرفاق وثيقة جديدة');
        }

        if ($this->request_type === 'accreditation') {
            if ($this->target_table === 'app_users') {
                return $this->notes ?: 'طلب إنشاء وتفعيل حساب مستخدم جديد';
            }

            return $this->notes ?: 'إدراج كادر جديد في السجل الرسمي';
        }

        $changes = $this->formatted_changes;
        if (count($changes) === 1) {
            $first = $changes[0];
            $val = mb_strlen($first['new']) > 35 ? mb_substr($first['new'], 0, 35).'…' : $first['new'];

            return $first['label'].': '.$val;
        }

        if (count($changes) > 1) {
            $labels = array_column(array_slice($changes, 0, 3), 'label');
            $extra = count($changes) - count($labels);
            $summary = implode('، ', $labels);

            return $extra > 0 ? "{$summary} (+{$extra})" : $summary;
        }

        return $this->notes ?: $this->request_type_label;
    }

    /**
     * تحويل أي قيمة حقل مرجعي أو رمزي إلى تسمية عربية واضحة ومقروءة للمستخدم.
     */
    public static function humanizeFieldValue(string $field, mixed $val): string
    {
        if ($val === null || $val === '') {
            return '—';
        }

        if (is_bool($val)) {
            if ($field === 'is_valid') {
                return $val ? 'ساري' : 'غير ساري';
            }

            return $val ? 'نعم' : 'لا';
        }

        if (is_array($val)) {
            if ($field === '_employee_ids') {
                $ids = array_values(array_filter(array_map('strval', $val), fn (string $id) => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)));
                if (empty($ids)) {
                    return count($val) > 0 ? count($val).' كوادر' : '—';
                }
                $names = Employee::whereIn('employee_id', $ids)->pluck('full_name_ar')->all();
                if (! empty($names)) {
                    return count($names) <= 3
                        ? implode('، ', $names)
                        : implode('، ', array_slice($names, 0, 2)).' (+'.(count($names) - 2).')';
                }

                return count($ids).' كوادر';
            }

            $allScalar = collect($val)->every(fn ($v) => is_scalar($v) && ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $v));

            return $allScalar ? implode('، ', array_map('strval', $val)) : count($val).' عناصر';
        }

        $strVal = trim((string) $val);

        switch ($field) {
            case 'national_id':
            case 'phone_number':
                try {
                    return (string) (EncryptionAtRestService::decryptString($strVal, 'pii') ?? $strVal);
                } catch (\Throwable) {
                    return '****';
                }

            case 'gender':
                return match (strtolower($strVal)) {
                    'male', 'm', 'ذكر' => 'ذكر',
                    'female', 'f', 'أنثى' => 'أنثى',
                    default => $strVal,
                };

            case 'staff_type':
                return match ($strVal) {
                    'academic' => 'أكاديمي',
                    'administrative' => 'إداري',
                    'dual' => 'مشترك (أكاديمي/إداري)',
                    'hourly' => 'متعاقد بالساعة',
                    default => $strVal,
                };

            case 'is_active_record':
                return in_array($strVal, ['1', 'true', 'yes'], true) ? 'نشط' : 'مؤرشف';

            case 'is_valid':
                return in_array(strtolower($strVal), ['1', 'true', 'yes'], true) ? 'ساري' : 'غير ساري';

            case 'is_department_head':
            case 'is_primary_unit':
            case 'is_current':
            case 'is_primary':
            case 'is_highest_qualification':
            case 'is_confidential':
                return in_array($strVal, ['1', 'true', 'yes'], true) ? 'نعم' : 'لا';

            case 'study_mode':
                return match (strtolower($strVal)) {
                    'internal' => 'دراسة / ابتعاث داخلي',
                    'external' => 'ابتعاث خارجي',
                    default => $strVal,
                };

            case 'wage_system':
                return match (strtolower($strVal)) {
                    'hourly' => 'بالساعة',
                    'monthly' => 'شهري',
                    default => $strVal,
                };

            case 'verification_status':
                return match (strtolower($strVal)) {
                    'verified' => 'مُصادق / معتمد',
                    'pending' => 'قيد التحقق',
                    'rejected' => 'مرفوض',
                    'unknown' => 'غير محدد',
                    default => $strVal,
                };

            case 'job_classification':
                return StaffConstants::hourlyClassificationLabel($strVal);

            case 'contract_id':
                $cnt = ContractorContract::find($strVal);

                return $cnt ? ($cnt->contract_number ?: ($cnt->contract_start_date?->format('Y-m-d') ?? $strVal)) : $strVal;

            case 'qualification_id':
                $qRow = EmployeeQualification::with('level')->find($strVal);

                return $qRow ? trim(($qRow->level?->level_name_ar ? $qRow->level->level_name_ar.' — ' : '').($qRow->degree_title ?? '')) : $strVal;

            case 'decision_id':
                $decRow = EmployeeDecision::with('type')->find($strVal);

                return $decRow ? trim($decRow->decision_number.($decRow->type?->type_name_ar ? ' — '.$decRow->type->type_name_ar : '')) : $strVal;

            case 'exact_specialization_id':
            case 'specialization_id':
                $spec = ReferenceCacheService::specializations()->firstWhere('specialization_id', $strVal)
                    ?? Specialization::find($strVal);

                return $spec?->specialization_name_ar ?: $strVal;

            case 'appointment_qual_level_id':
            case 'qualification_level_id':
                $qual = ReferenceCacheService::qualificationLevels()->firstWhere('qualification_level_id', (int) $strVal)
                    ?? QualificationLevel::find($strVal);

                return $qual?->level_name_ar ?: $strVal;

            case 'organizational_unit_id':
                $unit = ReferenceCacheService::activeUnits()->firstWhere('organizational_unit_id', $strVal)
                    ?? OrganizationalUnit::find($strVal);

                return $unit?->unit_name_ar ?: $strVal;

            case 'academic_rank_id':
                $rank = ReferenceCacheService::academicRanks()->firstWhere('academic_rank_id', $strVal)
                    ?? AcademicRank::find($strVal);

                return $rank?->rank_name_ar ?: $strVal;

            case 'employment_status_id':
                $status = ReferenceCacheService::employmentStatuses()->firstWhere('employment_status_id', $strVal)
                    ?? EmploymentStatus::find($strVal);

                return $status?->status_name_ar ?: $strVal;

            case 'job_position_id':
                $pos = ReferenceCacheService::jobPositions()->firstWhere('job_position_id', $strVal)
                    ?? JobPosition::find($strVal);

                return $pos?->position_name_ar ?: $strVal;

            case 'job_title_id':
                $title = ReferenceCacheService::jobTitles()->firstWhere('job_title_id', $strVal)
                    ?? JobTitle::find($strVal);

                return $title?->title_name_ar ?: $strVal;

            case 'job_grade_id':
                $grade = ReferenceCacheService::jobGrades()->firstWhere('job_grade_id', $strVal)
                    ?? JobGrade::find($strVal);

                return $grade ? ($grade->grade_name_ar ?: $grade->grade_code) : $strVal;

            case 'university_id':
                $univ = ReferenceCacheService::universities()->firstWhere('university_id', $strVal)
                    ?? University::find($strVal);

                return $univ?->university_name_ar ?: $strVal;

            case 'country_id':
                $country = ReferenceCacheService::countries()->firstWhere('country_id', (int) $strVal)
                    ?? Country::find($strVal);

                return $country?->country_name_ar ?: $strVal;

            case 'qualification_grade_id':
                $qualGrade = QualificationGrade::find($strVal);

                return $qualGrade?->grade_name_ar ?: $strVal;

            case 'appointing_authority_id':
                $authority = ReferenceCacheService::appointingAuthorities()->firstWhere('appointing_authority_id', (int) $strVal)
                    ?? AppointingAuthority::find($strVal);

                return $authority?->name_ar ?: $strVal;

            case 'document_type_id':
                $docType = ReferenceCacheService::documentTypes()->firstWhere('document_type_id', $strVal)
                    ?? DocumentType::find($strVal);

                return $docType?->type_name_ar ?: $strVal;

            case 'decision_type_id':
                $decType = ReferenceCacheService::decisionTypes()->firstWhere('decision_type_id', $strVal)
                    ?? DecisionType::find($strVal);

                return $decType?->type_name_ar ?: $strVal;

            default:
                return $strVal;
        }
    }

    /**
     * قائمة منظمة بالتغييرات المطلوبة مع القيمة السابقة والقيمة الجديدة بصيغة مقروءة.
     *
     * @return array<int, array{field: string, label: string, old: string, new: string}>
     */
    public function getFormattedChangesAttribute(): array
    {
        $requested = (array) $this->requested_values;
        $old = (array) $this->old_values;

        $rows = [];
        if ($this->request_type === 'accreditation') {
            if ($this->employee) {
                $emp = $this->employee;
                $unitName = $emp->current_unit?->unit_name_ar ?? $emp->latestUnitAssignment?->organizationalUnit?->unit_name_ar ?? 'غير محدد';
                $rows[] = ['field' => 'full_name_ar', 'label' => 'الاسم الكامل', 'old' => '—', 'new' => $emp->full_name_ar];
                if ($emp->employee_number) {
                    $rows[] = ['field' => 'employee_number', 'label' => 'الرقم الوظيفي', 'old' => '—', 'new' => $emp->employee_number];
                }
                $rows[] = ['field' => 'staff_type', 'label' => 'التصنيف الوظيفي', 'old' => '—', 'new' => $emp->staff_type_label ?? '—'];
                $rows[] = ['field' => 'unit', 'label' => 'الوحدة / الكلية', 'old' => '—', 'new' => $unitName];
                if ($emp->national_id) {
                    $rows[] = ['field' => 'national_id', 'label' => 'الرقم الوطني', 'old' => '—', 'new' => $emp->national_id];
                }
                if ($emp->phone_number) {
                    $rows[] = ['field' => 'phone_number', 'label' => 'رقم الهاتف', 'old' => '—', 'new' => $emp->phone_number];
                }
                if ($emp->email) {
                    $rows[] = ['field' => 'email', 'label' => 'البريد الإلكتروني', 'old' => '—', 'new' => $emp->email];
                }

                return $rows;
            }

            if (! empty($requested['full_name_ar'])) {
                $rows[] = ['field' => 'full_name_ar', 'label' => 'الاسم الكامل', 'old' => '—', 'new' => (string) $requested['full_name_ar']];
            }
            if (! empty($requested['username'])) {
                $rows[] = ['field' => 'username', 'label' => 'اسم المستخدم', 'old' => '—', 'new' => (string) $requested['username']];
            }
            if (! empty($requested['employee_number'])) {
                $rows[] = ['field' => 'employee_number', 'label' => 'الرقم الوظيفي', 'old' => '—', 'new' => (string) $requested['employee_number']];
            }
            if (! empty($requested['staff_type'])) {
                $rows[] = ['field' => 'staff_type', 'label' => 'التصنيف الوظيفي', 'old' => '—', 'new' => StaffConstants::staffTypeLabel((string) $requested['staff_type'])];
            }
            if (! empty($requested['organizational_unit_id'])) {
                $unitName = ReferenceCacheService::activeUnits()
                    ->firstWhere('organizational_unit_id', $requested['organizational_unit_id'])?->unit_name_ar ?? 'غير محدد';
                $rows[] = ['field' => 'organizational_unit_id', 'label' => 'الوحدة / الكلية', 'old' => '—', 'new' => $unitName];
            }
            foreach (['national_id' => 'الرقم الوطني', 'phone_number' => 'رقم الهاتف', 'email' => 'البريد الإلكتروني'] as $field => $label) {
                if (! empty($requested[$field])) {
                    $rows[] = ['field' => $field, 'label' => $label, 'old' => '—', 'new' => self::humanizeFieldValue($field, $requested[$field])];
                }
            }

            return $rows;
        }

        foreach ($requested as $key => $newVal) {
            if ($key === '_staged_file' && is_array($newVal)) {
                $rows[] = [
                    'field' => 'document_file',
                    'label' => 'الملف الرقمي المرفق',
                    'old' => '—',
                    'new' => (string) ($newVal['original_file_name'] ?? 'وثيقة مرفقة'),
                ];

                continue;
            }
            if (str_starts_with((string) $key, '_') && $key !== '_employee_ids') {
                continue;
            }
            if ($key === '_employee_ids' && is_array($newVal)) {
                $formattedEmps = self::humanizeFieldValue('_employee_ids', $newVal);
                if ($formattedEmps !== '—') {
                    $rows[] = [
                        'field' => '_employee_ids',
                        'label' => 'الكوادر المشمولة',
                        'old' => '—',
                        'new' => $formattedEmps,
                    ];
                }

                continue;
            }
            $rows[] = [
                'field' => (string) $key,
                'label' => StaffConstants::fieldLabel((string) $key),
                'old' => array_key_exists($key, $old) ? self::humanizeFieldValue((string) $key, $old[$key]) : '—',
                'new' => self::humanizeFieldValue((string) $key, $newVal),
            ];
        }

        return $rows;
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user || ! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->isSuperAdmin()) {
            $query->where(function (Builder $employeeQuery): void {
                $employeeQuery->whereNull('employee_id')
                    ->orWhereHas('employee', fn (Builder $employee) => $employee->where('employees.is_active', true));
            });
        }

        if ($user->hasGlobalUnrestrictedAccess()) {
            return $query;
        }

        if ($user->isSelfOnly() || ($user->data_domain ?? 'all') === 'self') {
            return $query->where(function ($q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id);
                if ($user->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        $unitIds = $user->accessibleUnitIds();
        $staffTypes = $user->effectiveStaffTypes();
        $applyUnitScope = function ($sub) use ($unitIds): void {
            if ($unitIds === null) {
                return;
            }
            if ($unitIds === []) {
                $sub->whereRaw('1 = 0');

                return;
            }
            $sub->whereRaw("requested_values->>'organizational_unit_id' = ANY(?)", ['{'.implode(',', $unitIds).'}']);
        };
        $applyDeferredStaffTypeScope = function ($sub) use ($user, $staffTypes): void {
            $domain = (string) ($user->data_domain ?? 'all');
            if ($domain === 'contractor') {
                $sub->whereRaw("requested_values->>'staff_type' = 'hourly'");

                return;
            }
            if ($domain === 'academic_and_contractor') {
                $sub->whereRaw("requested_values->>'staff_type' IN ('academic', 'dual', 'hourly')");

                return;
            }
            if ($domain === 'dispatched') {
                $sub->whereRaw("requested_values->>'staff_type' IN ('academic', 'dual')");

                return;
            }
            if (in_array('all', $staffTypes, true)) {
                return;
            }
            if ($staffTypes === []) {
                $sub->whereRaw('1 = 0');

                return;
            }
            $allowed = [];
            if (in_array('academic', $staffTypes, true)) {
                $allowed[] = 'academic';
                $allowed[] = 'dual';
            }
            if (in_array('administrative', $staffTypes, true)) {
                $allowed[] = 'administrative';
                $allowed[] = 'dual';
            }
            $sub->where(function ($sq) use ($allowed, $staffTypes): void {
                $sq->whereRaw("requested_values->>'staff_type' = ANY(?)", ['{'.implode(',', array_unique($allowed)).'}']);
                if (in_array('academic', $staffTypes, true)) {
                    $sq->orWhereRaw("(requested_values->>'staff_type' = 'hourly' AND LOWER(COALESCE(requested_values->>'job_classification', '')) IN ('academic', 'أكاديمي', 'اكاديمي'))");
                }
                if (in_array('administrative', $staffTypes, true)) {
                    $sq->orWhereRaw("(requested_values->>'staff_type' = 'hourly' AND LOWER(COALESCE(requested_values->>'job_classification', '')) NOT IN ('academic', 'أكاديمي', 'اكاديمي'))");
                }
            });
        };
        $hourlyAcademicSql = "LOWER(COALESCE(requested_values->>'job_classification', 'administrative')) IN ('academic', 'أكاديمي', 'اكاديمي', 'تدريس')";

        if ($user->hasRole('LEGAL_AFFAIRS') && ! $user->isSuperAdmin()) {
            return $query->where(function ($q) use ($user, $unitIds, $applyUnitScope, $applyDeferredStaffTypeScope) {
                $q->where('requested_by_user_id', $user->user_id)
                    ->orWhere(function ($decQ) use ($user, $unitIds, $applyUnitScope, $applyDeferredStaffTypeScope) {
                        $decQ->where('target_table', 'employee_decisions')
                            ->where(function ($inner) use ($user, $unitIds, $applyUnitScope, $applyDeferredStaffTypeScope) {
                                if ($unitIds === null) {
                                    $inner->whereHas('employee', fn ($eq) => $eq->visibleTo($user))
                                        ->orWhereNull('employee_id');
                                } else {
                                    $inner->whereHas('employee', fn ($eq) => $eq->visibleTo($user))
                                        ->orWhere(function ($sub) use ($applyUnitScope, $applyDeferredStaffTypeScope) {
                                            $sub->whereNull('employee_id');
                                            $applyUnitScope($sub);
                                            $applyDeferredStaffTypeScope($sub);
                                        });
                                }
                            });
                    })
                    ->orWhereHas('employee', fn ($eq) => $eq->visibleTo($user));
            });
        }

        if ($user->hasRole('HR_MANAGER')) {
            return $query->where(function ($q) use ($user, $applyUnitScope, $hourlyAcademicSql) {
                $q->where('requested_by_user_id', $user->user_id)
                    ->orWhereHas('employee', fn ($eq) => $eq->visibleTo($user))
                    ->orWhere(function ($sub) use ($applyUnitScope, $hourlyAcademicSql) {
                        $sub->whereNull('employee_id')
                            ->where(function ($typeQuery) use ($hourlyAcademicSql) {
                                $typeQuery
                                    ->whereRaw("requested_values->>'staff_type' = 'administrative'")
                                    ->orWhere(function ($hourlyQuery) use ($hourlyAcademicSql) {
                                        $hourlyQuery
                                            ->whereRaw("requested_values->>'staff_type' = 'hourly'")
                                            ->whereRaw("NOT ({$hourlyAcademicSql})");
                                    });
                            });
                        $applyUnitScope($sub);
                    });
            });
        }

        if ($user->hasRole('ACADEMIC_AFFAIRS_MANAGER')) {
            return $query->where(function ($q) use ($user, $applyUnitScope, $hourlyAcademicSql) {
                $q->where('requested_by_user_id', $user->user_id)
                    ->orWhereHas('employee', fn ($eq) => $eq->visibleTo($user))
                    ->orWhere(function ($sub) use ($applyUnitScope, $hourlyAcademicSql) {
                        $sub->whereNull('employee_id')
                            ->where(function ($typeQuery) use ($hourlyAcademicSql) {
                                $typeQuery
                                    ->whereRaw("requested_values->>'staff_type' IN ('academic', 'dual')")
                                    ->orWhere(function ($hourlyQuery) use ($hourlyAcademicSql) {
                                        $hourlyQuery
                                            ->whereRaw("requested_values->>'staff_type' = 'hourly'")
                                            ->whereRaw($hourlyAcademicSql);
                                    });
                            });
                        $applyUnitScope($sub);
                    });
            });
        }

        return $query->where(function ($q) use ($user, $unitIds, $applyUnitScope, $applyDeferredStaffTypeScope) {
            $q->where('requested_by_user_id', $user->user_id)
                ->orWhereHas('employee', fn ($eq) => $eq->visibleTo($user));
            if ($unitIds !== null && $unitIds !== []) {
                $q->orWhere(function ($sub) use ($applyUnitScope, $applyDeferredStaffTypeScope) {
                    $sub->whereNull('employee_id');
                    $applyUnitScope($sub);
                    $applyDeferredStaffTypeScope($sub);
                });
            }
        });
    }
}
