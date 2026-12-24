<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class UserSecurityStateChanged implements ShouldBroadcastNow
{
    public readonly string $userId;

    /** @var list<string> */
    public readonly array $userIds;

    /**
     * @param  string|list<string>  $userIdOrIds
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        string|array $userIdOrIds,
        public readonly string $action,
        public readonly ?string $message = null,
        public readonly array $meta = [],
    ) {
        $ids = is_array($userIdOrIds) ? $userIdOrIds : [$userIdOrIds];
        $this->userIds = array_values(array_unique(array_filter(array_map('strval', $ids))));
        $this->userId = $this->userIds[0] ?? '';
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(
            static fn (string $id): PrivateChannel => new PrivateChannel("user.{$id}"),
            $this->userIds
        );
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
            'meta' => $this->meta,
            'ts' => now()->timestamp,
        ];
    }
}
