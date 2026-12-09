<?php

namespace App\Models;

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
    use HasFactory, HasUuids;

    protected $table = 'employee_decisions';

    protected $primaryKey = 'decision_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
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

    public function dispatchedQualifications(): HasMany
    {
        return $this->hasMany(EmployeeQualification::class, 'dispatch_decision_id', 'decision_id');
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasGlobalUnrestrictedAccess()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->whereHas('employees', fn (Builder $eq) => $eq->visibleTo($user))
                ->orWhereHas('dispatchedQualifications.employee', fn (Builder $eq) => $eq->visibleTo($user));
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

            $numbers = self::where('decision_year', $targetYear)
                ->whereNotNull('annual_number')
                ->lockForUpdate()
                ->pluck('annual_number');

            $max = 0;
            foreach ($numbers as $num) {
                if (preg_match('/^\d+$/', trim((string) $num))) {
                    $max = max($max, (int) $num);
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
        $decType ??= DecisionType::where('type_code', 'APPOINTMENT')->first()
            ?? DecisionType::first()
            ?? DecisionType::create([
                'type_code' => 'APPOINTMENT',
                'type_name_ar' => 'قرار تعيين / تكليف',
                'is_active' => true,
            ]);

        $issueDate = $attributes['issue_date'] ?? ($attributes['effective_start_date'] ?? now()->toDateString());
        $generated = self::resolveNumbering(
            $decisionNumber,
            $attributes['annual_number'] ?? null,
            isset($attributes['decision_year']) ? (int) $attributes['decision_year'] : null,
            $issueDate
        );
        $decision = self::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $generated['decision_number'],
            'annual_number' => $generated['annual_number'],
            'decision_year' => $generated['decision_year'],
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
