<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademicRankHistory extends Model
{
    protected $table = 'academic_rank_histories';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'academic_rank_id',
        'decision_id',
        'start_date',
    ];

    protected $casts = [
        'start_date' => 'date',
    ];

    protected function setKeysForSaveQuery($query): Builder
    {
        return $query
            ->where('employee_id', $this->getAttribute('employee_id'))
            ->where('academic_rank_id', $this->getAttribute('academic_rank_id'))
            ->where('start_date', $this->getOriginal('start_date') ?? $this->getAttribute('start_date'));
    }

    public function academicStaff(): BelongsTo
    {
        return $this->belongsTo(AcademicStaff::class, 'employee_id', 'employee_id');
    }

    public function academicRank(): BelongsTo
    {
        return $this->belongsTo(AcademicRank::class, 'academic_rank_id', 'academic_rank_id');
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(EmployeeDecision::class, 'decision_id', 'decision_id');
    }
}
