<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class UserDirectoryChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $action,
        public readonly ?string $targetUserId = null,
        public readonly ?string $roleId = null,
        public readonly ?string $actorUserId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('domain.users')];
    }

    public function broadcastAs(): string
    {
        return 'user_directory.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'target_user_id' => $this->targetUserId,
            'role_id' => $this->roleId,
            'actor_id' => $this->actorUserId,
            'ts' => now()->timestamp,
        ];
    }
}
