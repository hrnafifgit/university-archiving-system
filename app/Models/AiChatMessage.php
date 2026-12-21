<?php

namespace App\Models;

use App\Services\EncryptionAtRestService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiChatMessage extends Model
{
    use HasUuids;

    protected $table = 'ai_chat_messages';

    protected $primaryKey = 'message_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'message_id',
        'session_id',
        'role',
        'content',
        'metadata',
        'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    public function getContentAttribute(?string $value): ?string
    {
        return EncryptionAtRestService::decryptString($value, 'ai_chat');
    }

    public function setContentAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['content'] = $value;

            return;
        }

        $plain = EncryptionAtRestService::decryptString($value, 'ai_chat');
        $this->attributes['content'] = EncryptionAtRestService::encryptString($plain, 'ai_chat');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AiChatSession::class, 'session_id', 'session_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(AiFeedback::class, 'message_id', 'message_id');
    }

    public function developmentNotes(): HasMany
    {
        return $this->hasMany(AiDevelopmentNote::class, 'message_id', 'message_id');
    }

    public function toolCalls(): HasMany
    {
        return $this->hasMany(AiToolCall::class, 'message_id', 'message_id');
    }
}
