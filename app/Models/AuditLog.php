<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;

    protected $table = 'audit_logs';

    protected $primaryKey = 'audit_log_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action_code',
        'entity_name',
        'entity_id',
        'occurred_at',
        'ip_address',
        'old_values',
        'new_values',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }

    /**
     * تنسيق شارة نوع العملية في سجل التدقيق.
     */
    public function actionBadgeClass(): string
    {
        $action = strtoupper((string) $this->action_code);

        return match (true) {
            str_contains($action, 'CREATE'),
            str_contains($action, 'INSERT'),
            str_contains($action, 'STORE'),
            str_contains($action, 'UPLOAD') => 'bg-emerald-50 text-emerald-800 border-emerald-200',

            str_contains($action, 'UPDATE'),
            str_contains($action, 'EDIT'),
            str_contains($action, 'METADATA') => 'bg-sky-50 text-sky-800 border-sky-200',

            str_contains($action, 'DELETE'),
            str_contains($action, 'DESTROY'),
            str_contains($action, 'REVOKE'),
            str_contains($action, 'REJECT') => 'bg-rose-50 text-rose-800 border-rose-200',

            str_contains($action, 'APPROVE') => 'bg-purple-50 text-purple-800 border-purple-200',

            str_contains($action, 'LOGIN'),
            str_contains($action, 'PASSWORD'),
            str_contains($action, 'TOKEN') => 'bg-amber-50 text-amber-800 border-amber-200',

            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }

    /**
     * حمولة البيانات المعدلة لاستعراضها في نافذة المقارنة.
     *
     * @return array<string, mixed>
     */
    public function payloadMeta(): array
    {
        return [
            'id' => $this->audit_log_id,
            'action' => $this->action_code,
            'entity' => $this->entity_name,
            'entityId' => $this->entity_id,
            'ip' => $this->ip_address ?: '127.0.0.1',
            'occurredAt' => $this->occurred_at ? $this->occurred_at->format('Y-m-d H:i:s') : '—',
            'old' => $this->old_values,
            'new' => $this->new_values,
        ];
    }
}
