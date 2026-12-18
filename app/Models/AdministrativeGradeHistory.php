<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdministrativeGradeHistory extends Model
{
    protected $table = 'administrative_grade_histories';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'job_grade_id',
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
            ->where('job_grade_id', $this->getAttribute('job_grade_id'))
            ->where('start_date', $this->getOriginal('start_date') ?? $this->getAttribute('start_date'));
    }

    public function administrativeStaff(): BelongsTo
    {
        return $this->belongsTo(AdministrativeStaff::class, 'employee_id', 'employee_id');
    }

    public function jobGrade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class, 'job_grade_id', 'job_grade_id');
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(EmployeeDecision::class, 'decision_id', 'decision_id');
    }
}
