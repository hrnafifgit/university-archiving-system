<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademicRank extends Model
{
    use HasUuids, InvalidatesReferenceCache, UsesActiveOnlyScope;

    protected $table = 'academic_ranks';

    protected $primaryKey = 'academic_rank_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'rank_name_ar',
        'rank_order',
        'min_qualification_level_id',
        'max_qualification_level_id',
        'is_active',
    ];

    protected $casts = [
        'min_qualification_level_id' => 'integer',
        'max_qualification_level_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function minQualificationLevel(): BelongsTo
    {
        return $this->belongsTo(QualificationLevel::class, 'min_qualification_level_id', 'qualification_level_id');
    }

    public function maxQualificationLevel(): BelongsTo
    {
        return $this->belongsTo(QualificationLevel::class, 'max_qualification_level_id', 'qualification_level_id');
    }
}
