<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademicRankHistory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'academic_rank_histories';

    protected $primaryKey = 'rank_history_id';

    public $incrementing = false;

    protected $keyType = 'string';

    const CREATED_AT = 'created_at';

    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'employee_id',
        'academic_rank_id',
        'start_date',
        'end_date',
        'is_current',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
    ];

    public function academicStaff(): BelongsTo
    {
        return $this->belongsTo(AcademicStaff::class, 'employee_id', 'employee_id');
    }

    public function academicRank(): BelongsTo
    {
        return $this->belongsTo(AcademicRank::class, 'academic_rank_id', 'academic_rank_id');
    }
}
