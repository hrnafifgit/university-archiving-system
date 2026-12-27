<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'alerts';

    protected $primaryKey = 'alert_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    public const TYPE_RETIREMENT_35Y = 'retirement_35y';

    public const TYPE_RETIREMENT_COMPLETED = 'retirement_completed';

    public const TYPE_PROMOTION_DUE = 'promotion_due';

    public const TYPE_SCHOLARSHIP_ENDING = 'scholarship_ending';

    public const TYPE_SABBATICAL_ENDING = 'sabbatical_ending';

    public const TYPE_CONTRACT_EXPIRING = 'contract_expiring';

    public const TYPE_MISSING_MANDATORY_DOC = 'missing_mandatory_doc';

    public const TYPE_MISSING_NATIONAL_ID = 'missing_national_id';

    public const TYPE_MISSING_PHOTO = 'missing_photo';

    public const TYPE_QUALIFICATION_WITHOUT_DOC = 'qualification_without_doc';

    public const TYPE_PERMISSION_EXPIRING = 'permission_expiring';

    public const TYPE_DATA_CONFLICT = 'data_conflict';

    public const TYPE_DATA_GAP = 'data_gap';

    public const TYPE_LABELS = [
        self::TYPE_RETIREMENT_35Y => 'استحقاق التقاعد (السن / سنوات الخدمة)',
        self::TYPE_RETIREMENT_COMPLETED => 'تقاعد مكتمل',
        self::TYPE_PROMOTION_DUE => 'استحقاق ترقية',
        self::TYPE_SCHOLARSHIP_ENDING => 'قرب انتهاء ابتعاث',
        self::TYPE_SABBATICAL_ENDING => 'قرب انتهاء تفرغ علمي',
        self::TYPE_CONTRACT_EXPIRING => 'قرب انتهاء عقد',
        self::TYPE_MISSING_MANDATORY_DOC => 'نقص وثيقة إلزامية',
        self::TYPE_MISSING_NATIONAL_ID => 'نقص البطاقة الشخصية / الهوية',
        self::TYPE_MISSING_PHOTO => 'نقص الصورة الشخصية',
        self::TYPE_QUALIFICATION_WITHOUT_DOC => 'مؤهل علمي بدون وثيقة مرفقة',
        self::TYPE_PERMISSION_EXPIRING => 'انتهاء صلاحية مباشرة',
        self::TYPE_DATA_CONFLICT => 'تعارض بيانات الكادر',
        self::TYPE_DATA_GAP => 'نقص بيانات أساسية',
    ];

    public const VIEW_PERMISSIONS_BY_TYPE = [
        self::TYPE_RETIREMENT_35Y => ['employees.view', 'decisions.view'],
        self::TYPE_RETIREMENT_COMPLETED => ['employees.view', 'decisions.view'],
        self::TYPE_PROMOTION_DUE => ['employees.view', 'decisions.view'],
        self::TYPE_SCHOLARSHIP_ENDING => ['employees.view', 'decisions.view'],
        self::TYPE_SABBATICAL_ENDING => ['employees.view', 'decisions.view'],
        self::TYPE_CONTRACT_EXPIRING => ['employees.view', 'decisions.view'],
        self::TYPE_MISSING_MANDATORY_DOC => ['archive.view', 'employees.view'],
        self::TYPE_MISSING_NATIONAL_ID => ['employees.view'],
        self::TYPE_MISSING_PHOTO => ['archive.view', 'employees.view'],
        self::TYPE_QUALIFICATION_WITHOUT_DOC => ['archive.view', 'employees.view'],
        self::TYPE_PERMISSION_EXPIRING => ['users.view', 'employees.view'],
        self::TYPE_DATA_CONFLICT => ['employees.view', 'decisions.view'],
        self::TYPE_DATA_GAP => ['employees.view'],
    ];

    public const MANAGE_PERMISSIONS_BY_TYPE = [
        self::TYPE_RETIREMENT_35Y => ['employees.update', 'decisions.update'],
        self::TYPE_RETIREMENT_COMPLETED => ['employees.update', 'decisions.update'],
        self::TYPE_PROMOTION_DUE => ['employees.update', 'decisions.update'],
        self::TYPE_SCHOLARSHIP_ENDING => ['employees.update', 'decisions.update'],
        self::TYPE_SABBATICAL_ENDING => ['employees.update', 'decisions.update'],
        self::TYPE_CONTRACT_EXPIRING => ['employees.update', 'decisions.update'],
        self::TYPE_MISSING_MANDATORY_DOC => ['archive.update', 'employees.update'],
        self::TYPE_MISSING_NATIONAL_ID => ['employees.update'],
        self::TYPE_MISSING_PHOTO => ['archive.update', 'employees.update'],
        self::TYPE_QUALIFICATION_WITHOUT_DOC => ['archive.update', 'employees.update'],
        self::TYPE_PERMISSION_EXPIRING => ['users.update'],
        self::TYPE_DATA_CONFLICT => ['employees.update'],
        self::TYPE_DATA_GAP => ['employees.update'],
    ];

    public const STATUS_LABELS = [
        'open' => 'مفتوح',
        'in_progress' => 'قيد المعالجة',
        'resolved' => 'تمت المعالجة',
        'dismissed' => 'متجاهل',
    ];

    protected $fillable = [
        'employee_id',
        'alert_type',
        'source_key',
        'title',
        'due_date',
        'status',
        'created_at',
        'handled_at',
        'handled_by_user_id',
    ];

    protected $casts = [
        'due_date' => 'date',
        'created_at' => 'datetime',
        'handled_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'handled_by_user_id', 'user_id');
    }

    public static function canUserViewType(?AppUser $user, string $alertType, bool $isOwnEmployee = false): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isUniversityAdmin()) {
            return true;
        }

        if ($isOwnEmployee) {
            return true;
        }

        if ($user->isSelfOnly()) {
            return false;
        }

        $perms = self::VIEW_PERMISSIONS_BY_TYPE[$alertType] ?? ['employees.view'];
        foreach ($perms as $perm) {
            if ($user->hasPermission($perm)) {
                return true;
            }
        }

        return false;
    }

    public static function canUserManageType(?AppUser $user, string $alertType): bool
    {
        if (! $user || $user->isSelfOnly()) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isUniversityAdmin()) {
            return true;
        }

        $perms = self::MANAGE_PERMISSIONS_BY_TYPE[$alertType] ?? ['employees.update'];
        foreach ($perms as $perm) {
            if ($user->hasPermission($perm)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function viewableTypesFor(?AppUser $user): array
    {
        if (! $user) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::TYPE_LABELS),
            fn (string $type): bool => self::canUserViewType($user, $type, false)
        ));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['open', 'in_progress']);
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasGlobalUnrestrictedAccess()) {
            return $query;
        }

        if ($user->isSelfOnly()) {
            return $user->employee_id
                ? $query->where('employee_id', $user->employee_id)
                : $query->whereRaw('1 = 0');
        }

        $viewableTypes = self::viewableTypesFor($user);
        $query->where(function (Builder $q) use ($user, $viewableTypes): void {
            if (! empty($viewableTypes)) {
                $q->whereIn('alert_type', $viewableTypes);
            } else {
                $q->whereRaw('1 = 0');
            }
            if ($user->employee_id) {
                $q->orWhere('employee_id', $user->employee_id);
            }
        });

        return $query->where(function (Builder $q) use ($user): void {
            $q->whereHas('employee', fn (Builder $eq) => $eq->visibleTo($user));
            if ($user->hasPermission('users.view|users.update')) {
                $q->orWhereNull('employee_id');
            }
        });
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->alert_type] ?? $this->alert_type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
