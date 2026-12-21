<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiFeedback extends Model
{
    use HasUuids;

    protected $table = 'ai_feedback';

    protected $primaryKey = 'feedback_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'feedback_id',
        'user_id',
        'session_id',
        'message_id',
        'correlation_id',
        'rating',
        'domain',
        'execution_mode',
        'question',
        'reply_excerpt',
        'tools_used',
        'note',
        'anonymized',
        'review_status',
    ];

    protected $casts = [
        'tools_used' => 'array',
        'anonymized' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AiChatSession::class, 'session_id', 'session_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AiChatMessage::class, 'message_id', 'message_id');
    }

    public function developmentNotes(): HasMany
    {
        return $this->hasMany(AiDevelopmentNote::class, 'feedback_id', 'feedback_id');
    }
}
