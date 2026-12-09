<?php

namespace App\Models;

use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HourlyContractor extends Model
{
    use HasFactory;

    protected $table = 'hourly_contractors';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'employee_id',
        'first_contract_date',
        'job_classification',
    ];

    protected $casts = [
        'first_contract_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $contractor): void {
            $contractor->job_classification = StaffConstants::normalizeHourlyClassification($contractor->job_classification);
        });
    }

    public function normalizedClassification(): string
    {
        return StaffConstants::normalizeHourlyClassification($this->job_classification);
    }

    public function getClassificationLabelAttribute(): string
    {
        return StaffConstants::HOURLY_CLASSIFICATIONS[$this->normalizedClassification()] ?? 'متعاقد إداري';
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(ContractorContract::class, 'employee_id', 'employee_id')
            ->orderByDesc('contract_start_date');
    }

    public function latestContract(): HasOne
    {
        return $this->hasOne(ContractorContract::class, 'employee_id', 'employee_id')
            ->orderByDesc('contract_start_date')
            ->orderByDesc('created_at');
    }

    /**
     * مزامنة العقد الأساسي في جدول contractor_contracts (مصدر الحقيقة الموحد للعقود).
     */
    public function syncPrimaryContract(array $attributes): ContractorContract
    {
        $startDate = $attributes['contract_start_date'] ?? $this->first_contract_date ?? now()->toDateString();

        if (! $this->first_contract_date && $startDate) {
            $this->forceFill(['first_contract_date' => $startDate])->save();
        }

        return ContractorContract::updateOrCreate(
            [
                'employee_id' => $this->employee_id,
                'contract_start_date' => $startDate,
            ],
            [
                'contract_end_date' => $attributes['contract_end_date'] ?? null,
                'weekly_hours' => $attributes['weekly_hours'] ?? null,
                'wage_system' => $attributes['wage_system'] ?? 'hourly',
                'approved_wage' => $attributes['approved_wage'] ?? null,
                'contract_number' => $attributes['contract_number'] ?? null,
                'notes' => $attributes['notes'] ?? null,
            ]
        );
    }
}
