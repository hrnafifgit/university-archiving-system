<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class AuditLogRecorded implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $actionCode,
        public readonly string $entityName,
        public readonly string $actionResult = 'success',
        public readonly ?string $logId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('domain.audit-logs')];
    }

    public function broadcastAs(): string
    {
        return 'audit_log.recorded';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'log_id' => $this->logId,
            'action_code' => $this->actionCode,
            'entity_name' => $this->entityName,
            'action_result' => $this->actionResult,
            'ts' => now()->timestamp,
        ];
    }
}
