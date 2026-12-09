<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Model;

class QualificationLevel extends Model
{
    use InvalidatesReferenceCache;

    protected $table = 'qualification_levels';

    protected $primaryKey = 'qualification_level_id';

    public $timestamps = false;

    protected $fillable = [
        'level_code',
        'level_name_ar',
        'level_name_en',
        'level_order',
        'prerequisite_level_id',
        'min_graduation_age',
    ];
}
