<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdministrativeGradeHistory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'administrative_grade_histories';

    protected $primaryKey = 'admin_grade_history_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'employee_id',
        'job_grade_id',
        'start_date',
        'end_date',
        'is_current',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
    ];

    public function administrativeStaff(): BelongsTo
    {
        return $this->belongsTo(AdministrativeStaff::class, 'employee_id', 'employee_id');
    }

    public function jobGrade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class, 'job_grade_id', 'job_grade_id');
    }
}
