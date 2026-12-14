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

    public const TYPE_CONTRACT_EXPIRING = 'contract_expiring';

    public const TYPE_MISSING_MANDATORY_DOC = 'missing_mandatory_doc';

    public const TYPE_PERMISSION_EXPIRING = 'permission_expiring';

    public const TYPE_LABELS = [
        self::TYPE_RETIREMENT_35Y => 'تقاعد (35 سنة خدمة)',
        self::TYPE_CONTRACT_EXPIRING => 'قرب انتهاء عقد',
        self::TYPE_MISSING_MANDATORY_DOC => 'نقص وثيقة إلزامية',
        self::TYPE_PERMISSION_EXPIRING => 'انتهاء صلاحية مباشرة',
    ];

    public const STATUS_LABELS = [
        'open' => 'مفتوح',
        'in_progress' => 'قيد المعالجة',
        'resolved' => 'تمت المعالجة',
        'dismissed' => 'متجاهل',
    ];

    protected $fillable = [
        'employee_id',
        'handled_by_user_id',
        'alert_type',
        'source_key',
        'title',
        'summary',
        'due_date',
        'status',
        'created_at',
        'handled_at',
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

        return $query->whereHas('employee', fn (Builder $eq) => $eq->visibleTo($user));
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
