<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiDevelopmentNote extends Model
{
    use HasUuids;

    protected $table = 'ai_development_notes';

    protected $primaryKey = 'note_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'note_id',
        'feedback_id',
        'session_id',
        'message_id',
        'created_by_user_id',
        'category',
        'priority',
        'status',
        'title',
        'details',
        'resolution',
    ];

    public function feedback(): BelongsTo
    {
        return $this->belongsTo(AiFeedback::class, 'feedback_id', 'feedback_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AiChatSession::class, 'session_id', 'session_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AiChatMessage::class, 'message_id', 'message_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'created_by_user_id', 'user_id');
    }
}
