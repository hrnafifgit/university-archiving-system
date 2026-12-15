<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class UserSecurityStateChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $userId,
        public readonly string $action,
        public readonly ?string $message = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("user.{$this->userId}")];
    }

    public function broadcastAs(): string
    {
        return 'user.security';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'message' => $this->message,
            'ts' => now()->timestamp,
        ];
    }
}
