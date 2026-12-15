<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ChangeRequestChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $requestId,
        public readonly string $action,
        public readonly string $status,
        public readonly ?string $requesterUserId = null,
        public readonly ?string $targetEmployeeId = null,
        public readonly ?string $unitId = null,
        public readonly ?string $actorUserId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('domain.change-requests')];

        if ($this->requesterUserId) {
            $channels[] = new PrivateChannel("user.{$this->requesterUserId}");
        }

        if ($this->unitId) {
            $channels[] = new PrivateChannel("scope.unit.{$this->unitId}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'change_request.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'request_id' => $this->requestId,
            'action' => $this->action,
            'status' => $this->status,
            'employee_id' => $this->targetEmployeeId,
            'unit_id' => $this->unitId,
            'actor_id' => $this->actorUserId,
            'ts' => now()->timestamp,
        ];
    }
}
