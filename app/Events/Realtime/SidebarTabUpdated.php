<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * حدث خفيف موحد لإظهار نقطة حمراء على أيقونة التبويب المعني في القائمة الجانبية
 * دون إعادة تحميل أي جدول أو صفحة تلقائياً.
 */
class SidebarTabUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $occurredAt;

    public function __construct(
        public string $tab,
        public ?string $actorUserId = null,
        public ?string $unitId = null,
    ) {
        $this->occurredAt = now()->toIso8601String();
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = match ($this->tab) {
            'dashboard' => ['domain.dashboard'],
            'employees' => ['domain.employees'],
            'decisions' => ['domain.decisions'],
            'archive' => ['domain.archive'],
            'master_data' => ['domain.master-data'],
            'change_requests' => ['domain.change-requests'],
            'users' => ['domain.users'],
            'audit_logs' => ['domain.audit-logs'],
            'maintenance' => ['domain.maintenance'],
            default => [],
        };

        if ($this->unitId) {
            $channels[] = "scope.unit.{$this->unitId}";
        }

        return array_values(array_map(
            static fn (string $name) => new PrivateChannel($name),
            array_unique($channels)
        ));
    }

    public function broadcastAs(): string
    {
        return 'sidebar.tab_updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tab' => $this->tab,
            'actor_user_id' => $this->actorUserId,
            'unit_id' => $this->unitId,
            'occurred_at' => $this->occurredAt,
        ];
    }
}
