<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JobTitle extends Model
{
    use HasUuids, InvalidatesReferenceCache;

    protected $table = 'job_titles';

    protected $primaryKey = 'job_title_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'title_name_ar',
        'is_unique_per_unit',
        'allowed_unit_type_ids',
    ];

    protected $casts = [
        'is_unique_per_unit' => 'boolean',
        'allowed_unit_type_ids' => 'array',
    ];
}
