<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AcademicStaff extends Model
{
    use HasFactory;

    protected $table = 'academic_staff';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'employee_id',
        'academic_appointment_date',
        'is_department_head',
    ];

    protected $casts = [
        'academic_appointment_date' => 'date',
        'is_department_head' => 'boolean',
    ];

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
            ->orderByDesc('is_current')
            ->orderByDesc('start_date');
    }

    public function currentRankAssignment(): HasOne
    {
        return $this->hasOne(AcademicRankHistory::class, 'employee_id', 'employee_id')
            ->where('is_current', true)
            ->whereNull('end_date')
            ->latest('start_date');
    }

    public function latestRankAssignment(): HasOne
    {
        return $this->hasOne(AcademicRankHistory::class, 'employee_id', 'employee_id')
            ->latest('start_date');
    }
}
