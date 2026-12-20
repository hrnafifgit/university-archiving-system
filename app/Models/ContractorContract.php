<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ContractorContract extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'contractor_contracts';

    protected $primaryKey = 'contract_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'contract_number',
        'weekly_hours',
        'contract_start_date',
        'contract_end_date',
    ];

    protected $casts = [
        'weekly_hours' => 'integer',
        'contract_start_date' => 'date',
        'contract_end_date' => 'date',
    ];

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(HourlyContractor::class, 'employee_id', 'employee_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'contract_id', 'contract_id');
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user || ! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query->whereHas('contractor');
        }

        return $query
            ->whereHas('employee', fn (Builder $employeeQuery) => $employeeQuery->visibleTo($user))
            ->whereHas('contractor');
    }

    /**
     * الصفة المشتقة (~حالة_العقد): ساري الآن أم قادم أم منتهٍ وفق تاريخ البداية والانتهاء.
     */
    public function isUpcoming(): bool
    {
        return $this->contract_start_date !== null
            && $this->contract_start_date->isFuture()
            && ($this->contract_end_date === null || $this->contract_end_date->isToday() || $this->contract_end_date->isFuture());
    }

    public function isActive(): bool
    {
        if ($this->isUpcoming()) {
            return false;
        }

        return $this->contract_end_date === null || $this->contract_end_date->isToday() || $this->contract_end_date->isFuture();
    }

    public function getContractStatusAttribute(): string
    {
        if ($this->isUpcoming()) {
            return 'upcoming';
        }

        return $this->isActive() ? 'active' : 'expired';
    }

    public function getContractStatusLabelAttribute(): string
    {
        return match ($this->contract_status) {
            'active' => 'نشط',
            'upcoming' => 'قادم',
            'expired' => 'منتهٍ',
            default => 'غير محدد',
        };
    }

    public function getNormalizedWageSystemAttribute(): string
    {
        $raw = mb_strtolower(trim((string) $this->wage_system));

        if (in_array($raw, ['monthly', 'شهري', 'أجر شهري'], true)) {
            return 'monthly';
        }

        if (in_array($raw, ['hourly', 'ساعة', 'بالساعة'], true)) {
            return 'hourly';
        }

        return $raw ?: 'hourly';
    }

    public function getWageSystemLabelAttribute(): string
    {
        return match ($this->normalized_wage_system) {
            'monthly' => 'شهري',
            'hourly' => 'بالساعة',
            default => $this->wage_system ?: 'غير محدد',
        };
    }

    /**
     * تقدير المستحق المالي الشهري للعقد (مقطوع للشهري، أو الأجر × الساعات الأسبوعية × 4 أسابيع للساعي).
     */
    public function getEstimatedMonthlyDueAttribute(): ?float
    {
        if ($this->approved_wage === null) {
            return null;
        }

        $wage = (float) $this->approved_wage;
        if ($this->normalized_wage_system === 'monthly') {
            return round($wage, 2);
        }

        if ($this->weekly_hours !== null && (int) $this->weekly_hours > 0) {
            return round($wage * (int) $this->weekly_hours * 4, 2);
        }

        return null;
    }

    /**
     * توليد رقم عقد سنوي تسلسلي موحد عند عدم إدخاله يدوياً (CNT-YYYY-NNN).
     */
    public static function nextContractNumberForDate(?string $date = null): string
    {
        $year = $date ? date('Y', strtotime($date)) : date('Y');
        $prefix = "CNT-{$year}-";

        return DB::transaction(function () use ($year, $prefix): string {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["contractor_contract_number_{$year}"]);
            }

            $existing = self::where('contract_number', 'like', "{$prefix}%")
                ->lockForUpdate()
                ->pluck('contract_number');

            $max = 0;
            foreach ($existing as $num) {
                if (preg_match('/^CNT-\d{4}-(\d+)$/i', trim((string) $num), $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }

            return $prefix.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
        });
    }
}
