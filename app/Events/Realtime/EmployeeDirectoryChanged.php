<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class EmployeeDirectoryChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly string $action,
        public readonly ?string $employeeId = null,
        public readonly ?string $unitId = null,
        public readonly ?string $staffType = null,
        public readonly ?string $employeeUserId = null,
        public readonly ?string $actorUserId = null,
        public readonly ?int $batchCount = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('domain.employees')];

        if ($this->employeeUserId) {
            $channels[] = new PrivateChannel("user.{$this->employeeUserId}");
        }

        if ($this->unitId) {
            $channels[] = new PrivateChannel("scope.unit.{$this->unitId}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'employee.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'employee_id' => $this->employeeId,
            'unit_id' => $this->unitId,
            'staff_type' => $this->staffType,
            'actor_id' => $this->actorUserId,
            'batch_count' => $this->batchCount,
            'ts' => now()->timestamp,
        ];
    }
}
