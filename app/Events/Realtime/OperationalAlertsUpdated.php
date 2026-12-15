<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class OperationalAlertsUpdated implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $reason = 'scan',
        public readonly ?string $targetUserId = null,
        public readonly ?string $severity = null,
        public readonly ?int $unreadCount = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        if ($this->targetUserId) {
            return [new PrivateChannel("user.{$this->targetUserId}")];
        }

        return [new PrivateChannel('domain.dashboard')];
    }

    public function broadcastAs(): string
    {
        return 'alerts.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'reason' => $this->reason,
            'severity' => $this->severity,
            'unread_count' => $this->unreadCount,
            'ts' => now()->timestamp,
        ];
    }
}
