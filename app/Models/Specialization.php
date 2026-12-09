<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Specialization extends Model
{
    use HasUuids, InvalidatesReferenceCache;

    protected $table = 'specializations';

    protected $primaryKey = 'specialization_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['parent_specialization_id', 'specialization_name_ar', 'specialization_name_en', 'specialization_type', 'is_active'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Specialization::class, 'parent_specialization_id', 'specialization_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Specialization::class, 'parent_specialization_id', 'specialization_id');
    }
}
