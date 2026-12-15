<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class DecisionChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $decisionId,
        public readonly string $action,
        public readonly ?string $employeeId = null,
        public readonly ?string $actorUserId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('domain.decisions')];
    }

    public function broadcastAs(): string
    {
        return 'decision.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'decision_id' => $this->decisionId,
            'action' => $this->action,
            'employee_id' => $this->employeeId,
            'actor_id' => $this->actorUserId,
            'ts' => now()->timestamp,
        ];
    }
}
