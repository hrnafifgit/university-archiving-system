<?php

namespace App\Models;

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
        'contract_start_date',
        'contract_end_date',
        'weekly_hours',
    ];

    protected $casts = [
        'first_contract_date' => 'date',
        'contract_start_date' => 'date',
        'contract_end_date' => 'date',
        'weekly_hours' => 'integer',
    ];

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
        $startDate = $attributes['contract_start_date'] ?? $this->contract_start_date ?? $this->first_contract_date ?? now()->toDateString();

        if (!$this->first_contract_date && $startDate) {
            $this->forceFill(['first_contract_date' => $startDate])->save();
        }

        return ContractorContract::updateOrCreate(
            [
                'employee_id' => $this->employee_id,
                'contract_start_date' => $startDate,
            ],
            [
                'contract_end_date' => $attributes['contract_end_date'] ?? $this->contract_end_date,
                'weekly_hours' => $attributes['weekly_hours'] ?? $this->weekly_hours,
                'wage_system' => $attributes['wage_system'] ?? 'hourly',
                'approved_wage' => $attributes['approved_wage'] ?? null,
                'contract_number' => $attributes['contract_number'] ?? null,
                'notes' => $attributes['notes'] ?? null,
            ]
        );
    }
}
