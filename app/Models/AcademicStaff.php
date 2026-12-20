<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AcademicStaff extends Model
{
    use HasFactory, UsesActiveOnlyScope;

    protected $table = 'academic_staff';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'academic_appointment_date',
    ];

    protected $casts = [
        'academic_appointment_date' => 'date',
    ];

    public function getIsDepartmentHeadAttribute(): bool
    {
        $emp = $this->employee;
        if (! $emp) {
            return false;
        }

        $curr = $emp->currentEmployment()->with('jobTitle')->first();
        if (! $curr) {
            return false;
        }

        $titleName = (string) ($curr->jobTitle?->title_name_ar ?? '');
        if ($titleName !== '' && (str_contains($titleName, 'رئيس قسم') || str_contains($titleName, 'رئيس القسم'))) {
            return true;
        }

        $unitScope = $emp->current_unit?->effectiveScopeLevel();

        return (bool) ($curr->jobTitle?->is_unique_per_unit) && $unitScope === 'department';
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    /**
     * سجل التدرج بالرتب العلمية (يتدرج_برتبة N:M)
     */
    public function rankHistories(): HasMany
    {
        return $this->hasMany(AcademicRankHistory::class, 'employee_id', 'employee_id')
            ->orderByDesc('start_date');
    }

    public function currentRankAssignment(): HasOne
    {
        return $this->hasOne(AcademicRankHistory::class, 'employee_id', 'employee_id')
            ->latest('start_date');
    }

    public function latestRankAssignment(): HasOne
    {
        return $this->hasOne(AcademicRankHistory::class, 'employee_id', 'employee_id')
            ->latest('start_date');
    }

    public function initialRankAssignment(): HasOne
    {
        return $this->hasOne(AcademicRankHistory::class, 'employee_id', 'employee_id')
            ->orderBy('start_date');
    }
}
