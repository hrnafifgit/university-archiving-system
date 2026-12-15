<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ReferenceDataUpdated implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $entityType = 'all',
        public readonly string $action = 'updated',
        public readonly string|int|null $recordId = null,
        public readonly ?string $label = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('domain.master-data')];
    }

    public function broadcastAs(): string
    {
        return 'reference_data.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'entity_type' => $this->entityType,
            'action' => $this->action,
            'record_id' => $this->recordId,
            'label' => $this->label,
            'ts' => now()->timestamp,
        ];
    }
}
