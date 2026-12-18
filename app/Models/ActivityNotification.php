<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityNotification extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'activity_notifications';

    protected $primaryKey = 'notification_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tab',
        'action_code',
        'title',
        'summary',
        'target_url',
        'actor_user_id',
        'unit_id',
        'staff_type',
        'required_permission',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'actor_user_id', 'user_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'unit_id', 'organizational_unit_id');
    }
}
