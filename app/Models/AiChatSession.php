<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AiChatSession extends Model
{
    use HasUuids;

    protected $table = 'ai_chat_sessions';

    protected $primaryKey = 'session_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'session_id',
        'user_id',
        'title',
        'model',
        'last_message_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiChatMessage::class, 'session_id', 'session_id')
            ->orderBy('created_at', 'asc');
    }

    public function memory(): HasOne
    {
        return $this->hasOne(AiSessionMemory::class, 'session_id', 'session_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(AiFeedback::class, 'session_id', 'session_id');
    }

    public function developmentNotes(): HasMany
    {
        return $this->hasMany(AiDevelopmentNote::class, 'session_id', 'session_id');
    }

    public function toolCalls(): HasMany
    {
        return $this->hasMany(AiToolCall::class, 'session_id', 'session_id');
    }
}
