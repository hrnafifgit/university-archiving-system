<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChangeRequestApproval extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'change_request_approvals';

    protected $primaryKey = 'approval_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'approver_user_id',
        'approval_level', // dept, faculty, university, system
        'action', // approved, rejected, revision_requested, forwarded
        'digital_signature',
        'notes',
        'acted_at',
    ];

    protected $casts = [
        'acted_at' => 'datetime',
    ];

    public function changeRequest(): BelongsTo
    {
        return $this->belongsTo(ChangeRequest::class, 'request_id', 'request_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'approver_user_id', 'user_id');
    }
}
