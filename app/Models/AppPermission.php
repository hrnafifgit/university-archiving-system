<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AppPermission extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'app_permissions';

    protected $primaryKey = 'permission_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'permission_code',
        'screen_name',
        'operation_name',
    ];

    protected $casts = [];

    public function getScreenKeyAttribute(): string
    {
        return explode('.', (string) $this->permission_code, 2)[0] ?: 'other';
    }

    public function getActionKeyAttribute(): string
    {
        return explode('.', (string) $this->permission_code, 2)[1] ?? 'view';
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AppRole::class, 'role_permissions', 'permission_id', 'role_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(AppUser::class, 'user_permissions', 'permission_id', 'user_id');
    }
}
