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

    /**
     * ملخص مختصر ومباشر يوضح الإجراء أو التعديل المطلوب دون حشو أو تكرار.
     */
    public function getActionSummaryAttribute(): string
    {
        $requested = (array) $this->requested_values;

        if ($this->request_type === 'document_attachment') {
            $docTitle = $requested['document_title'] ?? $requested['title'] ?? null;
            return $docTitle ? 'إرفاق: ' . $docTitle : ($this->notes ?: 'إرفاق وثيقة جديدة');
        }

        if ($this->request_type === 'accreditation') {
            return $this->notes ?: 'إدراج كادر جديد في السجل الرسمي';
        }

        $changes = $this->formatted_changes;
        if (count($changes) === 1) {
            $first = $changes[0];
            $val = mb_strlen($first['new']) > 35 ? mb_substr($first['new'], 0, 35) . '…' : $first['new'];
            return $first['label'] . ': ' . $val;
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
     * قائمة منظمة بالتغييرات المطلوبة مع القيمة السابقة والقيمة الجديدة بصيغة مقروءة.
     *
     * @return array<int, array{field: string, label: string, old: string, new: string}>
     */
    public function getFormattedChangesAttribute(): array
    {
        $requested = (array) $this->requested_values;
        $old = (array) $this->old_values;

        $formatVal = static function ($val): string {
            if (is_bool($val)) {
                return $val ? 'نعم' : 'لا';
            }
            if (is_array($val)) {
                return json_encode($val, JSON_UNESCAPED_UNICODE) ?: '—';
            }
            if ($val === null || $val === '') {
                return '—';
            }

            return (string) $val;
        };

        $rows = [];
        if ($this->request_type === 'accreditation' && $this->employee) {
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

        foreach ($requested as $key => $newVal) {
            $rows[] = [
                'field' => (string) $key,
                'label' => \App\Support\StaffConstants::fieldLabel((string) $key),
                'old' => array_key_exists($key, $old) ? $formatVal($old[$key]) : '—',
                'new' => $formatVal($newVal),
            ];
        }

        return $rows;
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
