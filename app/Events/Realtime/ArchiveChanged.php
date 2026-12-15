<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ArchiveChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $documentId,
        public readonly string $action,
        public readonly ?string $employeeId = null,
        public readonly ?string $unitId = null,
        public readonly ?string $actorUserId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('domain.archive'),
            new PrivateChannel('domain.employees'),
        ];

        if ($this->unitId) {
            $channels[] = new PrivateChannel("scope.unit.{$this->unitId}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'archive.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'document_id' => $this->documentId,
            'action' => $this->action,
            'employee_id' => $this->employeeId,
            'unit_id' => $this->unitId,
            'actor_id' => $this->actorUserId,
            'ts' => now()->timestamp,
        ];
    }
}
