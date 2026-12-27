<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeEvaluation extends Model
{
    use HasUuids, UsesActiveOnlyScope;

    protected $table = 'employee_evaluations';

    protected $primaryKey = 'evaluation_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'employee_id',
        'academic_year',
        'semester',
        'performance_score',
        'discipline_score',
        'notes',
        'evaluated_by',
        'is_active',
    ];

    protected $casts = [
        'semester' => 'integer',
        'performance_score' => 'float',
        'discipline_score' => 'float',
        'is_active' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'evaluated_by', 'user_id');
    }

    public function getOverallScoreAttribute(): float
    {
        return round(($this->performance_score + $this->discipline_score) / 2, 1);
    }

    public function getSemesterLabelAttribute(): string
    {
        return $this->semester === 2 ? 'الفصل الثاني' : 'الفصل الأول';
    }

    public function getGradeLabelAttribute(): string
    {
        $avg = $this->overall_score;

        return match (true) {
            $avg >= 90 => 'ممتاز',
            $avg >= 80 => 'جيد جداً',
            $avg >= 70 => 'جيد',
            $avg >= 60 => 'مقبول',
            default => 'ضعيف',
        };
    }

    public function getGradeToneAttribute(): string
    {
        $avg = $this->overall_score;

        return match (true) {
            $avg >= 90 => 'emerald',
            $avg >= 80 => 'teal',
            $avg >= 70 => 'sky',
            $avg >= 60 => 'amber',
            default => 'rose',
        };
    }
}
