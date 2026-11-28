<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeDecision extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'employee_decisions';
    protected $primaryKey = 'decision_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'decision_type_id',
        'decision_number',
        'annual_number',
        'decision_year',
        'issue_date',
        'effective_start_date',
        'effective_end_date',
        'is_valid',
        'notes',
        'statement',
        'created_at',
    ];

    protected $casts = [
        'decision_year' => 'integer',
        'issue_date' => 'date',
        'effective_start_date' => 'date',
        'effective_end_date' => 'date',
        'is_valid' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(
            Employee::class,
            'employee_decision_members',
            'decision_id',
            'employee_id'
        );
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DecisionType::class, 'decision_type_id', 'decision_type_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'decision_id', 'decision_id');
    }

    public function scopeVisibleTo(\Illuminate\Database\Eloquent\Builder $query, ?AppUser $user): \Illuminate\Database\Eloquent\Builder
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasGlobalUnrestrictedAccess()) {
            return $query;
        }

        return $query->where(function ($sub) use ($user) {
            $sub->whereHas('employees', fn ($q) => $q->visibleTo($user))
                ->orWhereHas('employee', fn ($q) => $q->visibleTo($user));
        });
    }

    /**
     * إنشاء قرار إداري مرتبط بحركة تعيين أو تكليف وظيفي بشكل موحد.
     */
    public static function createForAssignment(Employee $employee, string $decisionNumber, array $attributes = []): self
    {
        $decType = !empty($attributes['decision_type_id'])
            ? DecisionType::find($attributes['decision_type_id'])
            : null;
        $decType ??= DecisionType::where('type_code', 'APPOINTMENT')->first()
            ?? DecisionType::first()
            ?? DecisionType::create([
                'type_code' => 'APPOINTMENT',
                'type_name_ar' => 'قرار تعيين / تكليف',
                'is_active' => true,
            ]);

        $issueDate = $attributes['issue_date'] ?? ($attributes['effective_start_date'] ?? now()->toDateString());
        $decision = self::create([
            'employee_id' => $employee->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => trim($decisionNumber),
            'annual_number' => $attributes['annual_number'] ?? null,
            'decision_year' => $attributes['decision_year'] ?? (int) date('Y', strtotime($issueDate)),
            'issue_date' => $issueDate,
            'effective_start_date' => $attributes['effective_start_date'] ?? now()->toDateString(),
            'effective_end_date' => $attributes['effective_end_date'] ?? null,
            'is_valid' => $attributes['is_valid'] ?? true,
            'notes' => $attributes['notes'] ?? 'قرار تعيين / تكليف وظيفي رسمي',
            'statement' => $attributes['statement'] ?? null,
            'created_at' => now(),
        ]);

        $decision->employees()->syncWithoutDetaching([$employee->employee_id]);

        return $decision;
    }
}
