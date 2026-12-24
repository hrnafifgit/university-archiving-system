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

    /**
     * @param  list<string>|null  $targetUserIds
     */
    public function __construct(
        public string $tab,
        public ?string $actorUserId = null,
        public ?string $unitId = null,
        public ?string $staffType = null,
        public ?string $summary = null,
        public ?string $title = null,
        public ?string $actionCode = null,
        public ?string $targetUrl = null,
        public ?string $notificationId = null,
        public ?array $targetUserIds = null,
    ) {
        $this->occurredAt = now()->toIso8601String();
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        // إذا حُددت قائمة المستخدمين المؤهلين (حتى لو كانت فارغة)، لا نبث أبداً إلى قنوات عامة منعاً لأي تسريب.
        if (is_array($this->targetUserIds)) {
            if (empty($this->targetUserIds)) {
                return [];
            }

            return array_values(array_map(
                static fn (string $userId) => new PrivateChannel("user.{$userId}"),
                array_unique($this->targetUserIds)
            ));
        }

        // احتياط أمني: لا تبث الأحداث غير المفلتَرة على القنوات العامة أبداً؛
        // يتم دائماً تمريرها عبر ActivityNotificationService::enrichAndPersistEvent لفلترتها إلى user.{id}.
        return [];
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
            'staff_type' => $this->staffType,
            'notification_id' => $this->notificationId,
            'action_code' => $this->actionCode,
            'title' => $this->title,
            'summary' => $this->summary,
            'target_url' => $this->targetUrl,
            'occurred_at' => $this->occurredAt,
        ];
    }
}
