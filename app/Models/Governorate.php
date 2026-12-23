<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Governorate extends Model
{
    use HasFactory, InvalidatesReferenceCache, UsesActiveOnlyScope;

    protected $table = 'governorates';

    protected $primaryKey = 'governorate_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'name_ar',
        'country_id',
        'is_active',
    ];

    protected $casts = [
        'country_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_id', 'country_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'birth_governorate_id', 'governorate_id');
    }
}
