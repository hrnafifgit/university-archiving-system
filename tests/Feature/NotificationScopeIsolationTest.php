<?php

namespace Tests\Feature;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\ActivityNotification;
use App\Services\ActivityNotificationService;
use App\Support\Realtime\BroadcastChannelMap;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class NotificationScopeIsolationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_faculty_admin_never_receives_notifications_from_another_faculty_or_unscoped_events(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $facultyBAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id);
        $actor = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id);
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        // إشعار إدراج وثيقة في الكلية B (الطب مثلاً)
        $notifB = ActivityNotification::create([
            'tab' => 'archive',
            'action_code' => 'DOC_UPLOADED',
            'title' => 'إدراج وثيقة في كلية ب',
            'summary' => 'تم رفع وثيقة جديدة في كلية ب.',
            'actor_user_id' => $actor->user_id,
            'unit_id' => $org['deptB1']->organizational_unit_id,
            'staff_type' => 'academic',
            'required_permission' => 'archive.view',
            'created_at' => now(),
        ]);

        // مسؤول كلية A لا يجب أن يرى إشعار كلية B إطلاقاً
        $this->assertFalse(ActivityNotificationService::userCanSee($facultyAAdmin, $notifB));
        $this->assertTrue(ActivityNotificationService::userCanSee($facultyBAdmin, $notifB));
        $this->assertTrue(ActivityNotificationService::userCanSee($superAdmin, $notifB));
        $this->assertFalse(ActivityNotificationService::userCanSee($actor, $notifB));

        $eligible = ActivityNotificationService::resolveEligibleUserIds($notifB);
        $this->assertNotContains((string) $facultyAAdmin->user_id, $eligible);
        $this->assertContains((string) $facultyBAdmin->user_id, $eligible);
        $this->assertContains((string) $superAdmin->user_id, $eligible);

        // إشعار بدون unit_id (عام على مستوى الجامعة) لا يتسرب لمسؤول كلية A
        $unscopedDashboard = ActivityNotification::create([
            'tab' => 'dashboard',
            'action_code' => 'DASHBOARD_REFRESH',
            'title' => 'تحديث إحصائيات الرئيسية',
            'summary' => 'تم تحديث مؤشرات لوحة التحكم الرئيسية.',
            'actor_user_id' => $actor->user_id,
            'unit_id' => null,
            'staff_type' => null,
            'required_permission' => 'dashboard.view',
            'created_at' => now(),
        ]);

        $this->assertFalse(ActivityNotificationService::userCanSee($facultyAAdmin, $unscopedDashboard));
        $this->assertTrue(ActivityNotificationService::userCanSee($superAdmin, $unscopedDashboard));

        // واجهة unreadCountsByTab لا تعدّ إشعار كلية B لمسؤول كلية A
        $countsA = ActivityNotificationService::unreadCountsByTab($facultyAAdmin);
        $this->assertSame(0, (int) ($countsA['archive'] ?? 0));
        $this->assertSame(0, (int) ($countsA['dashboard'] ?? 0));
    }

    public function test_self_only_user_with_dashboard_permission_receives_no_global_notifications_or_domain_channels(): void
    {
        $org = $this->createOrgHierarchy();
        $selfUser = $this->createScopedUser(
            'self',
            'EMPLOYEE_SELF',
            null,
            null,
            'self',
            ['dashboard.view']
        );
        $actor = $this->createScopedUser('system', 'SUPER_ADMIN');

        // قنوات الاشتراك يجب أن تكون مقصورة على user.{id} فقط
        $channels = BroadcastChannelMap::channelsForUser($selfUser);
        $this->assertSame(["user.{$selfUser->user_id}"], $channels);

        $dashboardNotif = ActivityNotification::create([
            'tab' => 'dashboard',
            'action_code' => 'DASHBOARD_REFRESH',
            'title' => 'تحديث الرئيسية',
            'summary' => 'تم تعديل بيانات كادر آخر.',
            'actor_user_id' => $actor->user_id,
            'unit_id' => $org['deptA1']->organizational_unit_id,
            'staff_type' => 'academic',
            'required_permission' => 'dashboard.view',
            'created_at' => now(),
        ]);

        $this->assertFalse(ActivityNotificationService::userCanSee($selfUser, $dashboardNotif));
    }

    public function test_faculty_scoped_user_subscribes_only_to_private_user_channel_and_event_fails_closed(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        $this->assertSame(["user.{$facultyUser->user_id}"], BroadcastChannelMap::channelsForUser($facultyUser));
        $this->assertContains('domain.dashboard', BroadcastChannelMap::channelsForUser($superAdmin));
        $this->assertContains('domain.archive', BroadcastChannelMap::channelsForUser($superAdmin));

        // SidebarTabUpdated لا يبث أبداً على قنوات عامة إذا لم تُحدد targetUserIds أو كانت فارغة
        $emptyTargetEvent = new SidebarTabUpdated('archive', null, $org['deptA1']->organizational_unit_id, 'academic', targetUserIds: []);
        $nullTargetEvent = new SidebarTabUpdated('dashboard', null, null, null, targetUserIds: null);
        $this->assertSame([], $emptyTargetEvent->broadcastOn());
        $this->assertSame([], $nullTargetEvent->broadcastOn());
    }

    public function test_staff_type_domain_is_enforced_within_same_university_scope(): void
    {
        $org = $this->createOrgHierarchy();
        $acadManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $hrManager = $this->createScopedUser('university', 'HR_MANAGER');
        $actor = $this->createScopedUser('system', 'SUPER_ADMIN');

        $academicNotif = ActivityNotification::create([
            'tab' => 'archive',
            'action_code' => 'DOC_UPLOADED',
            'title' => 'وثيقة أكاديمية',
            'summary' => 'رفع شهادة عضو هيئة تدريس.',
            'actor_user_id' => $actor->user_id,
            'unit_id' => $org['deptA1']->organizational_unit_id,
            'staff_type' => 'academic',
            'required_permission' => 'archive.view',
            'created_at' => now(),
        ]);

        $this->assertTrue(ActivityNotificationService::userCanSee($acadManager, $academicNotif));
        $this->assertFalse(ActivityNotificationService::userCanSee($hrManager, $academicNotif));
    }
}
