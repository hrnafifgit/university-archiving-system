<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class OperationalAlertsUpdated implements ShouldBroadcastNow
{
    /**
     * @param  list<string>|null  $targetUserIds
     */
    public function __construct(
        public readonly string $reason = 'scan',
        public readonly ?string $targetUserId = null,
        public readonly ?string $severity = null,
        public readonly ?int $unreadCount = null,
        public readonly ?string $unitId = null,
        public readonly ?array $targetUserIds = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        if ($this->targetUserId) {
            return [new PrivateChannel("user.{$this->targetUserId}")];
        }

        if (is_array($this->targetUserIds)) {
            if (empty($this->targetUserIds)) {
                return [];
            }

            return array_values(array_map(
                static fn (string $userId) => new PrivateChannel("user.{$userId}"),
                array_unique($this->targetUserIds)
            ));
        }

        // عدم البث لأصحاب النطاق الذاتي؛ تُوجَّه إشارات التنبيهات العامة لقناة النطاق الجامعي فقط أو عبر targetUserIds.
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
            'unit_id' => $this->unitId,
            'ts' => now()->timestamp,
        ];
    }
}
