<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class SystemMaintenanceUpdated implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $section,
        public readonly string $action,
        public readonly ?string $target = null,
        public readonly ?string $actorUserId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('domain.maintenance')];
    }

    public function broadcastAs(): string
    {
        return 'maintenance.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'section' => $this->section,
            'action' => $this->action,
            'target' => $this->target,
            'actor_id' => $this->actorUserId,
            'ts' => now()->timestamp,
        ];
    }
}
