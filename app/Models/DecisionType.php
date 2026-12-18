<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Model;

class DecisionType extends Model
{
    use InvalidatesReferenceCache;

    protected $table = 'decision_types';

    protected $primaryKey = 'decision_type_id';

    public $timestamps = false;

    protected $fillable = ['type_name_ar', 'requires_end_date'];

    protected $casts = [
        'requires_end_date' => 'boolean',
    ];
}
