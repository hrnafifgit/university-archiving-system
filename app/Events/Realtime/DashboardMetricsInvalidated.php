<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class DashboardMetricsInvalidated implements ShouldBroadcastNow
{
    /**
     * @param  list<string>  $modules
     */
    public function __construct(
        public readonly array $modules = ['all'],
        public readonly ?string $unitId = null,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('domain.dashboard')];
    }

    public function broadcastAs(): string
    {
        return 'dashboard.invalidated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'modules' => $this->modules,
            'unit_id' => $this->unitId,
            'ts' => now()->timestamp,
        ];
    }
}
