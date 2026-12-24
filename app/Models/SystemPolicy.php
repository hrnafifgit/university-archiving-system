<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Model;

class SystemPolicy extends Model
{
    use InvalidatesReferenceCache;

    protected $table = 'system_policies';

    protected $primaryKey = 'policy_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'policy_key',
        'policy_group',
        'label_ar',
        'description_ar',
        'value_type',
        'policy_value',
        'updated_at',
    ];

    protected $casts = [
        'updated_at' => 'datetime',
    ];
}
