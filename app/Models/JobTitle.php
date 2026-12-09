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
        'title_name_en',
        'is_active',
        'is_unique_per_unit',
        'allowed_unit_type_codes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_unique_per_unit' => 'boolean',
        'allowed_unit_type_codes' => 'array',
    ];
}
