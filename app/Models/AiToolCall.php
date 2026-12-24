<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiToolCall extends Model
{
    use HasUuids;

    protected $table = 'ai_tool_calls';

    protected $primaryKey = 'tool_call_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'tool_call_id',
        'session_id',
        'message_id',
        'user_id',
        'correlation_id',
        'tool_name',
        'domain',
        'execution_mode',
        'trust_tier',
        'ok',
        'duration_ms',
        'error_summary',
        'created_at',
    ];

    protected $casts = [
        'ok' => 'boolean',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AiChatSession::class, 'session_id', 'session_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AiChatMessage::class, 'message_id', 'message_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }
}
