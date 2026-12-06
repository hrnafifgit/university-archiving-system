<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    protected $table = 'api_tokens';
    protected $primaryKey = 'token_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'token_id',
        'user_id',
        'token_hash',
        'token_name',
        'abilities',
        'expires_at',
        'last_used_at',
    ];

    protected $casts = [
        'expires_at'   => 'datetime',
        'last_used_at' => 'datetime',
        'created_at'   => 'datetime',
        'updated_at'   => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->token_id)) {
                $model->token_id = (string) Str::uuid();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }

    public function hasAbility(string $ability): bool
    {
        $abilities = array_map('trim', explode(',', $this->abilities ?? 'read'));
        return in_array($ability, $abilities, true) || in_array('admin', $abilities, true);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
