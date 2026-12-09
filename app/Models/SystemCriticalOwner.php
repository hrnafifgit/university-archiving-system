<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemCriticalOwner extends Model
{
    public const PRIMARY_OWNER_KEY = 'primary';

    protected $table = 'system_critical_owners';

    protected $primaryKey = 'owner_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'owner_key',
        'user_id',
        'assigned_by_user_id',
        'reason',
        'assigned_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'assigned_by_user_id', 'user_id');
    }
}
