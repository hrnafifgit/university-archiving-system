<?php

namespace App\Models;

use App\Services\EncryptionAtRestService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiChatMessage extends Model
{
    use HasUuids;

    protected $table = 'ai_chat_messages';

    protected $primaryKey = 'message_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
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
}
