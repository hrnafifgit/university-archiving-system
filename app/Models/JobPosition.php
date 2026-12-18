<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobPosition extends Model
{
    use InvalidatesReferenceCache;

    protected $table = 'job_positions';

    protected $primaryKey = 'job_position_id';

    public $timestamps = false;

    protected $fillable = [
        'position_name_ar',
    ];

    protected $casts = [];

    public function employmentRecords(): HasMany
    {
        return $this->hasMany(EmploymentRecord::class, 'job_position_id', 'job_position_id');
    }
}
