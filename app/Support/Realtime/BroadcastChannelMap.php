<?php

namespace App\Support\Realtime;

use App\Models\AppUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * خريطة القنوات الخاصة وإعدادات الاتصال اللحظي الآمنة للواجهة الأمامية.
 * يُقيَّد الاشتراك بالقنوات العامة (domain.*) بالمستخدمين ذوي النطاق الجامعي الكامل فقط،
 * بينما يتلقى المستخدمون المقيّدون جغرافياً (كلية/قسم/وحدة) أو الذاتيون إشعاراتهم عبر
 * قنواتهم الخاصة فقط (user.{id}) بعد فلترة الصلاحية والنطاق الجغرافي ونوع الكادر.
 */
final class BroadcastChannelMap
{
    /**
     * قائمة القنوات الخاصة التي يُسمح للمستخدم الحالي بالاشتراك فيها عبر Echo.
     *
     * @return list<string>
     */
    public static function channelsForUser(?AppUser $user): array
    {
        if (! $user || ! $user->is_active) {
            return [];
        }

        $channels = [
            "user.{$user->user_id}",
        ];

        $isAdmin = $user->isSuperAdmin();
        $isSelf = $user->isSelfOnly();
        $isGlobalScope = $isAdmin || (! $isSelf && $user->accessibleUnitIds() === null);

        // المستخدم ذو النطاق الذاتي لا يشترك في أي قناة عامة على مستوى الجامعة
        if ($isSelf) {
            return $channels;
        }

        // المستخدم المقيد جغرافياً (كلية/قسم/وحدة) يستقبل تحديثاته المصرح بها فقط عبر user.{id}
        if (! $isGlobalScope) {
            return array_values(array_unique($channels));
        }

        if ($isAdmin || $user->hasPermission('master_data.view')) {
            $channels[] = 'domain.master-data';
        }

        if ($isAdmin || $user->hasPermission('reports.view')) {
            $channels[] = 'domain.reports';
        }

        if ($isAdmin || $user->hasPermission('dashboard.view')) {
            $channels[] = 'domain.dashboard';
        }

        if ($isAdmin || $user->canAccessEmployeesDirectory()) {
            $channels[] = 'domain.employees';
        }

        if (
            $isAdmin
            || $user->hasPermission('change_requests.view')
            || $user->hasPermission('change_requests.approve')
        ) {
            $channels[] = 'domain.change-requests';
        }

        if ($isAdmin || $user->hasPermission('decisions.view')) {
            $channels[] = 'domain.decisions';
        }

        if ($isAdmin || $user->canAccessArchiveDirectory()) {
            $channels[] = 'domain.archive';
        }

        if ($user->isSystemOwner() && $user->hasPermission('audit_logs.view')) {
            $channels[] = 'domain.audit-logs';
            $channels[] = 'domain.maintenance';
        }

        if ($user->isSystemOwner() && ($user->hasPermission('users.view') || $user->hasPermission('roles.view'))) {
            $channels[] = 'domain.users';
        }

        return array_values(array_unique($channels));
    }

    /**
     * إعدادات Echo/Reverb الآمنة لتضمينها في تخطيط app.blade.php بدون أي أسرار خاصة.
     *
     * @return array<string, mixed>
     */
    public static function frontendConfig(Request $request, ?AppUser $user): array
    {
        $driver = (string) config('broadcasting.default', 'null');
        $reverb = (array) config('broadcasting.connections.reverb', []);
        $key = (string) ($reverb['key'] ?? '');
        $enabled = $driver === 'reverb' && $key !== '' && $user !== null;

        $isSecure = $request->isSecure();
        $host = $request->getHost() ?: '127.0.0.1';
        $requestPort = $request->getPort();
        $reverbServerPort = (int) config('reverb.servers.reverb.port', 8080);

        $isDevPhpServer = ! $isSecure && $requestPort === 8000;
        $wsPort = $isDevPhpServer ? $reverbServerPort : ($requestPort ?: 80);
        $wssPort = $isSecure ? ($requestPort ?: 443) : $wsPort;

        return [
            'enabled' => $enabled,
            'broadcaster' => 'reverb',
            'key' => $key,
            'wsHost' => $host,
            'wsPort' => $wsPort,
            'wssPort' => $wssPort,
            'forceTLS' => $isSecure,
            'authEndpoint' => Route::has('broadcasting.auth')
                ? route('broadcasting.auth', [], false)
                : '/broadcasting/auth',
            'userId' => $user ? (string) $user->user_id : null,
            'isSelfOnly' => $user ? $user->isSelfOnly() : false,
            'scopeLevel' => $user ? $user->resolveAnchoredScopeLevel() : null,
            'channels' => self::channelsForUser($user),
            'activitySummaryUrl' => Route::has('activity_notifications.summary')
                ? route('activity_notifications.summary', [], false)
                : null,
            'activityItemsUrl' => Route::has('activity_notifications.index')
                ? route('activity_notifications.index', [], false)
                : null,
            'activityMarkReadUrl' => Route::has('activity_notifications.mark_read')
                ? route('activity_notifications.mark_read', [], false)
                : null,
        ];
    }
}
