<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class EmployeeDecision extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'employee_decisions';

    protected $primaryKey = 'decision_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'decision_type_id',
        'decision_number',
        'issue_date',
        'effective_start_date',
        'effective_end_date',
        'is_valid',
        'statement',
        'is_active',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'effective_start_date' => 'date',
        'effective_end_date' => 'date',
        'is_valid' => 'boolean',
        'is_active' => 'boolean',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REVOKED = 'revoked';

    /**
     * الحالة الفعلية الموحدة للقرار (فصل الإلغاء الإداري is_valid عن انتهاء المدة زمنياً).
     */
    public function getEffectiveStatusAttribute(): string
    {
        if (! $this->is_valid) {
            return self::STATUS_REVOKED;
        }

        if ($this->effective_end_date && $this->effective_end_date->copy()->startOfDay()->lt(today())) {
            return self::STATUS_EXPIRED;
        }

        return self::STATUS_ACTIVE;
    }

    public function getEffectiveStatusLabelAttribute(): string
    {
        return match ($this->effective_status) {
            self::STATUS_EXPIRED => 'منتهي المدة',
            self::STATUS_REVOKED => 'غير سارٍ',
            default => 'سارٍ',
        };
    }

    public function getEffectiveStatusToneAttribute(): string
    {
        return match ($this->effective_status) {
            self::STATUS_EXPIRED => 'warning',
            self::STATUS_REVOKED => 'neutral',
            default => 'success',
        };
    }

    public function scopeEffectivelyActive(Builder $query): Builder
    {
        return $query->where('is_valid', true)
            ->where(function (Builder $q): void {
                $q->whereNull('effective_end_date')
                    ->orWhereDate('effective_end_date', '>=', today()->toDateString());
            });
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('is_valid', true)
            ->whereNotNull('effective_end_date')
            ->whereDate('effective_end_date', '<', today()->toDateString());
    }

    public function scopeRevoked(Builder $query): Builder
    {
        return $query->where('is_valid', false);
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(
            Employee::class,
            'employee_decision_members',
            'decision_id',
            'employee_id'
        )->withPivot('is_primary');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DecisionType::class, 'decision_type_id', 'decision_type_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'decision_id', 'decision_id');
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user || ! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $query->where('employee_decisions.is_active', true);

        return $query->whereHas('employees', function (Builder $employeeQuery) use ($user): void {
            $employeeQuery->where('employees.is_active', true);
            if (! $user->hasGlobalUnrestrictedAccess()) {
                $employeeQuery->visibleTo($user);
            }
        });
    }

    /**
     * توليد رقم القرار التسلسلي السنوي تلقائياً من السيرفر (مثال: 2026-1).
     *
     * @return array{decision_year: int, annual_number: string, decision_number: string}
     */
    public static function generateNextNumber(?int $year = null): array
    {
        $targetYear = $year ?? (int) now()->year;

        return DB::transaction(function () use ($targetYear): array {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["employee_decision_number_{$targetYear}"]);
            }

            $numbers = self::where('decision_number', 'like', "{$targetYear}-%")
                ->lockForUpdate()
                ->pluck('decision_number');

            $max = 0;
            foreach ($numbers as $num) {
                if (preg_match('/^'.$targetYear.'-(\d+)$/', trim((string) $num), $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }

            $next = $max + 1;

            return [
                'decision_year' => $targetYear,
                'annual_number' => (string) $next,
                'decision_number' => "{$targetYear}-{$next}",
            ];
        });
    }

    /**
     * حل رقم القرار والرقم السنوي وسنة الإصدار مع احترام القيم المرسلة صراحةً أو التوليد التسلسلي التلقائي.
     *
     * @return array{decision_year: int, annual_number: string, decision_number: string}
     */
    public static function resolveNumbering(
        ?string $decisionNumber = null,
        ?string $annualNumber = null,
        ?int $decisionYear = null,
        ?string $issueDate = null
    ): array {
        $targetYear = $decisionYear
            ?? ($issueDate ? (int) date('Y', strtotime($issueDate)) : (int) now()->year);
        $generated = self::generateNextNumber($targetYear);

        $cleanDecisionNumber = trim((string) ($decisionNumber ?? ''));
        $cleanAnnualNumber = trim((string) ($annualNumber ?? ''));

        $resolvedAnnual = $cleanAnnualNumber !== '' ? $cleanAnnualNumber : $generated['annual_number'];
        $resolvedDecisionNumber = $cleanDecisionNumber !== ''
            ? $cleanDecisionNumber
            : ($cleanAnnualNumber !== '' ? "{$targetYear}-{$cleanAnnualNumber}" : $generated['decision_number']);

        return [
            'decision_year' => $targetYear,
            'annual_number' => $resolvedAnnual,
            'decision_number' => $resolvedDecisionNumber,
        ];
    }

    /**
     * إنشاء قرار إداري مرتبط بحركة تعيين أو تكليف وظيفي بشكل موحد.
     */
    public static function createForAssignment(Employee $employee, string $decisionNumber = '', array $attributes = []): self
    {
        $decType = ! empty($attributes['decision_type_id'])
            ? DecisionType::find($attributes['decision_type_id'])
            : null;
        $decType ??= DecisionType::where('type_name_ar', 'قرار تعيين رسمي')->first()
            ?? DecisionType::first()
            ?? DecisionType::create([
                'type_name_ar' => 'قرار تعيين / تكليف',
            ]);

        $issueDate = $attributes['issue_date'] ?? ($attributes['effective_start_date'] ?? now()->toDateString());
        $generated = self::resolveNumbering(
            $decisionNumber,
            null,
            null,
            $issueDate
        );
        $decision = self::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $generated['decision_number'],
            'issue_date' => $issueDate,
            'effective_start_date' => $attributes['effective_start_date'] ?? now()->toDateString(),
            'effective_end_date' => $attributes['effective_end_date'] ?? null,
            'is_valid' => $attributes['is_valid'] ?? true,
            'statement' => $attributes['statement'] ?? null,
        ]);

        $decision->employees()->syncWithoutDetaching([$employee->employee_id]);

        return $decision;
    }
}
