<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AcademicRank extends Model
{
    use HasUuids, InvalidatesReferenceCache;

    protected $table = 'academic_ranks';

    protected $primaryKey = 'academic_rank_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'rank_name_ar',
        'rank_order',
        'min_qualification_level_id',
    ];

    protected $casts = [];
}
