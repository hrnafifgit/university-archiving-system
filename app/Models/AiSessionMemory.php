<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiSessionMemory extends Model
{
    use HasUuids;

    protected $table = 'ai_session_memory';

    protected $primaryKey = 'memory_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'memory_id',
        'session_id',
        'user_id',
        'turns',
        'entities',
        'updated_at',
    ];

    protected $casts = [
        'turns' => 'array',
        'entities' => 'array',
        'updated_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AiChatSession::class, 'session_id', 'session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }
}
