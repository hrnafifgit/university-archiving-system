<?php

use App\Models\AppUser;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels — University Archiving System (UAS)
|--------------------------------------------------------------------------
|
| تفويض القنوات الخاصة بالربط المباشر مع جلسة AppUser وصلاحيات RBAC والنطاق.
|
*/

Broadcast::channel('user.{userId}', function (AppUser $user, string $userId): bool {
    return (string) $user->user_id === $userId;
});

Broadcast::channel('scope.unit.{unitId}', function (AppUser $user, string $unitId): bool {
    return $user->canAccessUnit($unitId);
});

Broadcast::channel('domain.dashboard', function (AppUser $user): bool {
    return $user->isSuperAdmin()
        || (! $user->isSelfOnly() && $user->hasPermission('dashboard.view'));
});

Broadcast::channel('domain.employees', function (AppUser $user): bool {
    return $user->isSuperAdmin() || $user->canAccessEmployeesDirectory();
});

Broadcast::channel('domain.change-requests', function (AppUser $user): bool {
    return $user->isSuperAdmin()
        || $user->hasPermission('change_requests.view')
        || $user->hasPermission('change_requests.create')
        || $user->hasPermission('change_requests.approve');
});

Broadcast::channel('domain.decisions', function (AppUser $user): bool {
    return $user->isSuperAdmin() || $user->hasPermission('decisions.view');
});

Broadcast::channel('domain.archive', function (AppUser $user): bool {
    return $user->isSuperAdmin() || $user->canAccessArchiveDirectory();
});

Broadcast::channel('domain.audit-logs', function (AppUser $user): bool {
    return $user->isSystemOwner() && $user->hasPermission('audit_logs.view');
});

Broadcast::channel('domain.master-data', function (AppUser $user): bool {
    return (bool) $user->is_active && $user->hasPermission('master_data.view');
});

Broadcast::channel('domain.reports', function (AppUser $user): bool {
    return (bool) $user->is_active && ($user->isSuperAdmin() || $user->hasPermission('reports.view'));
});

Broadcast::channel('domain.users', function (AppUser $user): bool {
    return (bool) $user->is_active
        && $user->isSystemOwner()
        && ($user->hasPermission('users.view') || $user->hasPermission('roles.view'));
});

Broadcast::channel('domain.maintenance', function (AppUser $user): bool {
    return (bool) $user->is_active
        && $user->isSystemOwner()
        && $user->hasPermission('audit_logs.view');
});
