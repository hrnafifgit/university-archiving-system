<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChangeRequest extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'change_requests';
    protected $primaryKey = 'request_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'requested_by_user_id',
        'request_type',
        'change_category',
        'competent_authority',
        'request_channel',
        'target_table',
        'target_record_id',
        'old_values',
        'requested_values',
        'status', // pending, in_review, approved, rejected, applied
        'rejection_reason',
        'notes',
        'submitted_at',
        'resolved_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'requested_values' => 'array',
        'submitted_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'requested_by_user_id', 'user_id');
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

    public function getReferenceCodeAttribute(): string
    {
        return strtoupper(substr((string) $this->request_id, -8));
    }

    public function getCategoryLabelAttribute(): string
    {
        return \App\Support\StaffConstants::changeRequestCategoryLabel($this->change_category);
    }

    public function getStatusLabelAttribute(): string
    {
        return \App\Support\StaffConstants::changeRequestStatusLabel($this->status);
    }

    public function getRequestTypeLabelAttribute(): string
    {
        return \App\Support\StaffConstants::changeRequestTypeLabel($this->request_type);
    }

    public function getCompetentAuthorityLabelAttribute(): string
    {
        return \App\Support\StaffConstants::competentAuthorityLabel($this->competent_authority);
    }

    public function getRequestChannelLabelAttribute(): string
    {
        return \App\Support\StaffConstants::requestChannelLabel($this->request_channel);
    }

    public function getCurrentStageAttribute(): ?string
    {
        return \App\Services\WorkflowService::currentStage($this);
    }

    public function getCurrentStageLabelAttribute(): string
    {
        $stage = $this->current_stage;
        if ($stage === null) {
            return $this->status_label;
        }

        return \App\Services\WorkflowService::levelLabel($stage, $this->competent_authority);
    }

    public function scopeVisibleTo(\Illuminate\Database\Eloquent\Builder $query, ?AppUser $user): \Illuminate\Database\Eloquent\Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasGlobalUnrestrictedAccess()) {
            return $query;
        }

        if ($user->isSelfOnly()) {
            return $query->where(function ($q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id);
                if ($user->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        if ($user->hasRole('HR_MANAGER')) {
            return $query->where(function ($q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id)
                    ->orWhere('competent_authority', 'hr')
                    ->orWhere(function ($sub) use ($user) {
                        $sub->whereNull('competent_authority')
                            ->whereHas('employee', fn ($eq) => $eq->visibleTo($user));
                    });
            });
        }

        if ($user->hasRole('ACADEMIC_AFFAIRS_MANAGER')) {
            return $query->where(function ($q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id)
                    ->orWhere('competent_authority', 'academic_affairs')
                    ->orWhere(function ($sub) use ($user) {
                        $sub->whereNull('competent_authority')
                            ->whereHas('employee', fn ($eq) => $eq->visibleTo($user));
                    });
            });
        }

        if ($user->hasRole('LEGAL_AFFAIRS')) {
            return $query->where(function ($q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id)
                    ->orWhere('competent_authority', 'legal_affairs');
            });
        }

        return $query->where(function ($q) use ($user) {
            $q->where('requested_by_user_id', $user->user_id)
                ->orWhereHas('employee', fn ($eq) => $eq->visibleTo($user));
        });
    }
}
