<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeQualification extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'employee_qualifications';

    protected $primaryKey = 'qualification_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'qualification_level_id',
        'specialization_id',
        'university_id',
        'qualification_grade_id',
        'graduation_date',
    ];

    protected $casts = [
        'graduation_date' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(QualificationLevel::class, 'qualification_level_id', 'qualification_level_id');
    }

    public function specialization(): BelongsTo
    {
        return $this->belongsTo(Specialization::class, 'specialization_id', 'specialization_id');
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class, 'university_id', 'university_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(QualificationGrade::class, 'qualification_grade_id', 'qualification_grade_id');
    }

    public function getCountryAttribute(): ?Country
    {
        return $this->university?->country;
    }

    public function getCountryIdAttribute(): ?int
    {
        return $this->university?->country_id;
    }

    public function getIsHighestQualificationAttribute(): bool
    {
        $myOrder = $this->level?->level_order;
        if ($myOrder === null || ! $this->employee) {
            return false;
        }

        $maxOrder = $this->employee->qualifications()
            ->join('qualification_levels', 'qualification_levels.qualification_level_id', '=', 'employee_qualifications.qualification_level_id')
            ->whereNotNull('qualification_levels.level_order')
            ->max('qualification_levels.level_order');

        return $maxOrder !== null && (int) $myOrder >= (int) $maxOrder;
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'qualification_id', 'qualification_id');
    }
}
