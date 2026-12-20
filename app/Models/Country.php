<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    use InvalidatesReferenceCache, UsesActiveOnlyScope;

    protected $table = 'countries';

    protected $primaryKey = 'country_id';

    public $timestamps = false;

    protected $fillable = ['country_name_ar', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
