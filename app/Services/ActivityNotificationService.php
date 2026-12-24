<?php

namespace App\Services;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\ActivityNotification;
use App\Models\AppUser;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ActivityNotificationService
{
    /**
     * ربط التبويب بالصلاحية الافتراضية المطلوبة لاستلام تحديثاته.
     *
     * @var array<string, string>
     */
    public const TAB_DEFAULT_PERMISSION = [
        'dashboard' => 'dashboard.view',
        'employees' => 'employees.view',
        'decisions' => 'decisions.view',
        'archive' => 'archive.view',
        'master_data' => 'master_data.view',
        'change_requests' => 'change_requests.view',
        'reports' => 'reports.view',
        'users' => 'users.view',
        'audit_logs' => 'audit_logs.view',
        'maintenance' => 'audit_logs.view',
    ];

    /**
     * العناوين العربية الافتراضية لكل تبويب.
     *
     * @var array<string, string>
     */
    public const TAB_LABELS = [
        'dashboard' => 'الرئيسية',
        'employees' => 'دليل الكادر',
        'decisions' => 'القرارات الإدارية',
        'archive' => 'الأرشيف الإلكتروني',
        'master_data' => 'البيانات المرجعية',
        'change_requests' => 'طلبات الاعتماد والتعديل',
        'reports' => 'التقارير',
        'users' => 'إدارة المستخدمين',
        'audit_logs' => 'سجل التدقيق',
        'maintenance' => 'الصيانة والنسخ الاحتياطي',
    ];

    /**
     * تسجيل تحديث جديد في قاعدة البيانات وإرسال إشعار لحظي فقط للمستخدمين المؤهلين
     * وفق الصلاحية، والنطاق الجغرافي/الإداري، ونوع الكادر، مع استثناء الفاعل نفسه.
     */
    public static function recordAndBroadcast(
        string $tab,
        ?string $actorUserId = null,
        ?string $unitId = null,
        ?string $staffType = null,
        ?string $title = null,
        ?string $summary = null,
        string $actionCode = 'UPDATED',
        ?string $targetUrl = null,
        ?string $requiredPermission = null
    ): ?ActivityNotification {
        $tab = trim($tab);
        if ($tab === '' || ! array_key_exists($tab, self::TAB_LABELS)) {
            return null;
        }

        $label = self::TAB_LABELS[$tab];
        $resolvedTitle = $title ?: "تحديث في {$label}";
        $resolvedSummary = $summary ?: "تم تسجيل تحديث جديد في قسم {$label}.";
        $resolvedPermission = $requiredPermission ?? (self::TAB_DEFAULT_PERMISSION[$tab] ?? null);

        try {
            $notification = ActivityNotification::create([
                'tab' => $tab,
                'action_code' => mb_substr($actionCode, 0, 60),
                'title' => mb_substr($resolvedTitle, 0, 180),
                'summary' => mb_substr($resolvedSummary, 0, 320),
                'target_url' => $targetUrl ? mb_substr($targetUrl, 0, 255) : null,
                'actor_user_id' => $actorUserId ?: null,
                'unit_id' => $unitId ?: null,
                'staff_type' => $staffType ?: null,
                'required_permission' => $resolvedPermission,
                'created_at' => now(),
            ]);

            $recipients = self::resolveEligibleUserIds($notification);
            if (! empty($recipients)) {
                RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                    tab: $tab,
                    actorUserId: $actorUserId,
                    unitId: $unitId,
                    staffType: $staffType,
                    summary: $notification->summary,
                    title: $notification->title,
                    actionCode: $notification->action_code,
                    targetUrl: $notification->target_url,
                    notificationId: (string) $notification->notification_id,
                    targetUserIds: $recipients,
                ));
            }

            return $notification;
        } catch (Throwable $e) {
            Log::warning('ActivityNotification record failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * حفظ حدث SidebarTabUpdated مرسل مباشرة من أي متحكم/خدمة داخل جدول activity_notifications
     * واستهداف المستخدمين المؤهلين فقط قبل بثّه لحظياً.
     */
    public static function enrichAndPersistEvent(SidebarTabUpdated $event): ?ActivityNotification
    {
        if ($event->notificationId !== null && $event->notificationId !== '') {
            return null;
        }

        $tab = trim($event->tab);
        if ($tab === '' || ! array_key_exists($tab, self::TAB_LABELS)) {
            return null;
        }

        $label = self::TAB_LABELS[$tab];
        $actorId = $event->actorUserId;
        if ($actorId === null || $actorId === '') {
            $currentActor = AppUser::current()?->user_id;
            $actorId = $currentActor ? (string) $currentActor : null;
            $event->actorUserId = $actorId;
        }

        $resolvedTitle = $event->title ?: "تحديث في {$label}";
        $resolvedSummary = $event->summary ?: "تم تسجيل تحديث جديد في قسم {$label}.";
        $resolvedAction = $event->actionCode ?: strtoupper($tab).'_UPDATED';
        $resolvedPerm = self::TAB_DEFAULT_PERMISSION[$tab] ?? null;

        // إثراء الرسائل العامة تلقائياً بوصف آخر عملية مسجلة في AuditLogService خلال نفس الطلب
        $genericSummaries = [
            "تم تسجيل تحديث جديد في قسم {$label}.",
            'تم تحديث البيانات المرجعية في النظام.',
            'تم تحديث مؤشرات وإحصائيات لوحة التحكم الرئيسية.',
        ];
        if (in_array(trim($resolvedSummary), $genericSummaries, true)) {
            $meta = AuditLogService::lastActionMeta();
            if ($meta && ! empty($meta['summary'])) {
                $resolvedSummary = $meta['summary'];
                $resolvedAction = $meta['action_code'] ?: $resolvedAction;
            }
        }

        try {
            // منع تكرار نفس الإشعار لنفس التبويب والفاعل خلال 5 ثوانٍ
            $duplicate = ActivityNotification::query()
                ->where('tab', $tab)
                ->where('summary', mb_substr($resolvedSummary, 0, 320))
                ->where('created_at', '>=', now()->subSeconds(5))
                ->when(
                    $actorId !== null,
                    fn ($q) => $q->where('actor_user_id', $actorId),
                    fn ($q) => $q->whereNull('actor_user_id')
                )
                ->first();

            if ($duplicate) {
                $event->notificationId = (string) $duplicate->notification_id;
                $event->title = $duplicate->title;
                $event->summary = $duplicate->summary;
                $event->actionCode = $duplicate->action_code;
                $event->targetUserIds = [];

                return $duplicate;
            }

            $notification = ActivityNotification::create([
                'tab' => $tab,
                'action_code' => mb_substr($resolvedAction, 0, 60),
                'title' => mb_substr($resolvedTitle, 0, 180),
                'summary' => mb_substr($resolvedSummary, 0, 320),
                'target_url' => $event->targetUrl ? mb_substr($event->targetUrl, 0, 255) : null,
                'actor_user_id' => $actorId,
                'unit_id' => $event->unitId ?: null,
                'staff_type' => $event->staffType ?: null,
                'required_permission' => $resolvedPerm,
                'created_at' => now(),
            ]);

            $event->notificationId = (string) $notification->notification_id;
            $event->title = $notification->title;
            $event->summary = $notification->summary;
            $event->actionCode = $notification->action_code;
            $event->targetUserIds = self::resolveEligibleUserIds($notification);

            return $notification;
        } catch (Throwable $e) {
            Log::warning('ActivityNotification enrichAndPersistEvent failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * التحقق من استحقاق مستخدم معين لاستلام/رؤية تحديث محدد.
     */
    public static function userCanSee(AppUser $user, ActivityNotification $notification): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // استثناء الفاعل نفسه
        if ($notification->actor_user_id !== null && (string) $notification->actor_user_id === (string) $user->user_id) {
            return false;
        }

        $tab = (string) $notification->tab;
        $isAdmin = $user->isSuperAdmin();

        // المستخدم ذو النطاق الذاتي (الملف الشخصي فقط) لا يستقبل إشعارات أنشطة الآخرين أو الرئيسية العامة
        if (! $isAdmin && $user->isSelfOnly()) {
            return false;
        }

        // تبويبات النظام الحساسة
        if (in_array($tab, ['users', 'audit_logs', 'maintenance'], true)) {
            if (! $user->isSystemOwner()) {
                return false;
            }
            if ($tab === 'users' && ! ($user->hasPermission('users.view') || $user->hasPermission('roles.view'))) {
                return false;
            }
            if (in_array($tab, ['audit_logs', 'maintenance'], true) && ! $user->hasPermission('audit_logs.view')) {
                return false;
            }

            return true;
        }

        $accessibleUnitIds = $isAdmin ? null : $user->accessibleUnitIds();
        $isUnitScoped = ! $isAdmin && $accessibleUnitIds !== null;

        // تبويب البيانات المرجعية محصور بمدير النظام أو النطاق الجامعي
        if ($tab === 'master_data' && $isUnitScoped) {
            return false;
        }

        // التحقق من الصلاحية المطلوبة
        if (! $isAdmin) {
            $perm = $notification->required_permission ?: (self::TAB_DEFAULT_PERMISSION[$tab] ?? null);
            if ($tab === 'employees' && ! $user->canAccessEmployeesDirectory()) {
                return false;
            } elseif ($tab === 'archive' && ! $user->canAccessArchiveDirectory()) {
                return false;
            } elseif ($tab === 'change_requests' && ! (
                $user->hasPermission('change_requests.view')
                || $user->hasPermission('change_requests.approve')
            )) {
                return false;
            } elseif ($tab === 'dashboard' && ! $user->hasPermission('dashboard.view')) {
                return false;
            } elseif ($perm && ! $user->hasPermission($perm)) {
                return false;
            }
        }

        // التحقق الصارم من النطاق الجغرافي للوحدة:
        // إذا كان المستخدم مقيّداً بكلية أو قسم أو وحدة، يُحظر أي إشعار بلا وحدة محددة أو خارج نطاق وحداته.
        if ($isUnitScoped) {
            $notifUnitId = trim((string) ($notification->unit_id ?? ''));
            if ($notifUnitId === '' || ! $user->canAccessUnit($notifUnitId)) {
                return false;
            }
        }

        // التحقق من نوع الكادر (أكاديمي / إداري / متعاقد)
        if (! $isAdmin && $notification->staff_type !== null && trim((string) $notification->staff_type) !== '') {
            if (! $user->canAccessStaffType((string) $notification->staff_type)) {
                return false;
            }
        }

        return true;
    }

    /**
     * استرجاع معرّفات المستخدمين النشطين المؤهلين لاستلام إشعار معين.
     *
     * @return list<string>
     */
    public static function resolveEligibleUserIds(ActivityNotification $notification): array
    {
        $users = AppUser::query()
            ->where('is_active', true)
            ->with(['roles.permissions', 'directPermissions', 'scopeUnit'])
            ->get();

        $ids = [];
        foreach ($users as $candidate) {
            if (self::userCanSee($candidate, $notification)) {
                $ids[] = (string) $candidate->user_id;
            }
        }

        return $ids;
    }

    /**
     * ملخص عدد التحديثات غير المقروءة لكل تبويب للمستخدم الحالي.
     *
     * @return array<string, int>
     */
    public static function unreadCountsByTab(AppUser $user): array
    {
        $unread = self::fetchUnreadQuery($user, null, 200);
        $counts = [];

        foreach ($unread as $item) {
            if (! self::userCanSee($user, $item)) {
                continue;
            }
            $tab = (string) $item->tab;
            $counts[$tab] = ($counts[$tab] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * جلب آخر التحديثات غير المقروءة للمستخدم الحالي داخل تبويب محدد.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function unreadItemsForTab(AppUser $user, string $tab, int $limit = 8): Collection
    {
        $items = self::fetchUnreadQuery($user, $tab, 100);

        return $items
            ->filter(fn (ActivityNotification $n) => self::userCanSee($user, $n))
            ->take(max(1, min($limit, 25)))
            ->values()
            ->map(static fn (ActivityNotification $n): array => [
                'notification_id' => (string) $n->notification_id,
                'tab' => (string) $n->tab,
                'action_code' => (string) $n->action_code,
                'title' => (string) $n->title,
                'summary' => (string) $n->summary,
                'target_url' => $n->target_url,
                'created_at' => $n->created_at?->toIso8601String(),
                'created_at_human' => $n->created_at?->diffForHumans(),
            ]);
    }

    /**
     * تعليم جميع تحديثات التبويب (أو قائمة محددة من المعرّفات) كمقروءة للمستخدم الحالي.
     */
    public static function markTabRead(AppUser $user, string $tab): int
    {
        $unread = self::fetchUnreadQuery($user, $tab, 200)
            ->filter(fn (ActivityNotification $n) => self::userCanSee($user, $n));

        if ($unread->isEmpty()) {
            return 0;
        }

        $now = now();
        $rows = $unread->map(static fn (ActivityNotification $n): array => [
            'notification_id' => (string) $n->notification_id,
            'user_id' => (string) $user->user_id,
            'read_at' => $now,
        ])->values()->all();

        DB::table('activity_notification_reads')->insertOrIgnore($rows);

        return count($rows);
    }

    /**
     * @return Collection<int, ActivityNotification>
     */
    private static function fetchUnreadQuery(AppUser $user, ?string $tab, int $fetchLimit): Collection
    {
        $userId = (string) $user->user_id;

        return ActivityNotification::query()
            ->when($tab !== null && $tab !== '' && $tab !== 'all', function ($q) use ($tab) {
                if ($tab === 'tools') {
                    $q->whereIn('tab', ['users', 'audit_logs', 'maintenance']);
                } else {
                    $q->where('tab', $tab);
                }
            })
            ->where(function ($q) use ($userId) {
                $q->whereNull('actor_user_id')
                    ->orWhere('actor_user_id', '!=', $userId);
            })
            ->whereNotExists(function ($sub) use ($userId) {
                $sub->select(DB::raw(1))
                    ->from('activity_notification_reads as r')
                    ->whereColumn('r.notification_id', 'activity_notifications.notification_id')
                    ->where('r.user_id', $userId);
            })
            ->where('created_at', '>=', now()->subDays(14))
            ->orderByDesc('created_at')
            ->limit($fetchLimit)
            ->get();
    }
}
