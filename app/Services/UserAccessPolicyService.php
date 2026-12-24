<?php

namespace App\Services;

use App\Events\Realtime\UserSecurityStateChanged;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * خدمة سياسات النطاق والصلاحيات وتدوير جلسات الأمان لحسابات المستخدمين والأدوار.
 */
class UserAccessPolicyService
{
    /**
     * إزالة صلاحيات شاشة الهيكل إلا لحسابات النطاق الجامعي الشامل.
     */
    public function filterMasterDataPermissionsForScope(array $permissionIds, ?string $scopeLevel, bool $isSuperAdmin = false): array
    {
        if ($isSuperAdmin || $scopeLevel === 'system') {
            return array_values(array_unique($permissionIds));
        }

        if ($scopeLevel === 'university') {
            $masterWriteIds = AppPermission::query()
                ->whereIn('permission_code', ['master_data.create', 'master_data.update', 'master_data.delete'])
                ->pluck('permission_id')
                ->all();

            return array_values(array_diff($permissionIds, $masterWriteIds));
        }

        $masterPermissionIds = AppPermission::query()
            ->where('permission_code', 'like', 'master_data.%')
            ->pluck('permission_id')
            ->all();

        return array_values(array_diff($permissionIds, $masterPermissionIds));
    }

    public function filterOutSystemOnlyPermissions(
        array $permissionIds,
        ?AppRole $role = null,
        ?AppUser $targetUser = null,
        bool $stripSelfExcluded = false,
        array $denyPermissionIds = []
    ): array {
        $systemOnlyIds = AppPermission::where(function ($q) {
            foreach (StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS as $idx => $prefix) {
                if ($idx === 0) {
                    $q->where('permission_code', 'like', $prefix.'.%');
                } else {
                    $q->orWhere('permission_code', 'like', $prefix.'.%');
                }
            }
        })->pluck('permission_id')->all();

        $filtered = array_values(array_diff($permissionIds, $systemOnlyIds));

        if ($role && $role->role_code === 'SUPER_ADMIN') {
            $existingSystemIds = $role->permissions()
                ->whereIn('app_permissions.permission_id', $systemOnlyIds)
                ->pluck('app_permissions.permission_id')
                ->all();

            return $this->enforceViewPrerequisite(
                array_values(array_unique(array_merge($filtered, $existingSystemIds))),
                $targetUser,
                $denyPermissionIds
            );
        }

        return $this->enforceViewPrerequisite($filtered, $targetUser, $denyPermissionIds);
    }

    /**
     * منع منح أي صلاحية تابعة لشاشة (إضافة/تعديل/حذف/تصدير/اعتماد) دون وجود صلاحية العرض لها،
     * ومنع تفعيل صلاحية الرئيسية (dashboard.view) ما لم توجد صلاحية عرض نشطة لواجهة أخرى على الأقل.
     *
     * @param  array<int, string>  $permissionIds
     * @param  array<int, string>  $denyPermissionIds
     * @return list<string>
     */
    public function enforceViewPrerequisite(array $permissionIds, ?AppUser $targetUser = null, array $denyPermissionIds = []): array
    {
        if (empty($permissionIds)) {
            return [];
        }

        $deniedLookup = array_flip(array_map('strval', $denyPermissionIds));

        $perms = AppPermission::whereIn('permission_id', $permissionIds)
            ->get(['permission_id', 'permission_code'])
            ->keyBy('permission_id');

        $resolveMeta = static function (AppPermission $perm): array {
            $meta = StaffConstants::PERMISSION_METADATA[$perm->permission_code] ?? [];
            $parts = explode('.', (string) $perm->permission_code, 2);

            return [
                'screen' => $meta['screen_key'] ?? ($parts[0] !== '' ? $parts[0] : null),
                'action' => $meta['action_key'] ?? ($parts[1] ?? null),
            ];
        };

        $viewScreens = [];
        foreach ($permissionIds as $pid) {
            if (isset($deniedLookup[(string) $pid])) {
                continue;
            }
            $perm = $perms->get($pid);
            if (! $perm) {
                continue;
            }
            $m = $resolveMeta($perm);
            if ($m['screen'] && $m['action'] === 'view') {
                $viewScreens[$m['screen']] = true;
            }
        }

        if ($targetUser) {
            foreach ($targetUser->roles()->with('permissions')->get() as $role) {
                foreach ($role->permissions as $rolePerm) {
                    if (isset($deniedLookup[(string) $rolePerm->permission_id])) {
                        continue;
                    }
                    $m = $resolveMeta($rolePerm);
                    if ($m['screen'] && $m['action'] === 'view') {
                        $viewScreens[$m['screen']] = true;
                    }
                }
            }
        }

        $hasOtherScreenView = count(array_diff(array_keys($viewScreens), ['dashboard'])) > 0;

        return array_values(array_filter($permissionIds, function ($pid) use ($perms, $resolveMeta, $viewScreens, $hasOtherScreenView) {
            $perm = $perms->get($pid);
            if (! $perm) {
                return false;
            }
            $m = $resolveMeta($perm);
            if ($m['screen'] === 'dashboard' && $m['action'] === 'view') {
                return $hasOtherScreenView;
            }
            if (! $m['screen'] || $m['action'] === 'view') {
                return true;
            }

            return isset($viewScreens[$m['screen']]);
        }));
    }

    /**
     * اشتقاق النطاق المكاني والنوعي (متعدد الفئات) مع التوافق مع الأدوار المحددة في قاعدة البيانات وStaffConstants.
     *
     * @return array{0: string, 1: string, 2: ?string, 3: list<string>}
     */
    public function resolveRoleScopeAndDomain(
        array $roleIds,
        ?string $requestedScope,
        ?string $requestedDomain,
        ?string $requestedUnitId,
        ?array $requestedStaffTypes,
        bool $roleDriven
    ): array {
        $primaryRole = ! empty($roleIds) ? AppRole::find($roleIds[0]) : null;
        $profile = $primaryRole ? (StaffConstants::ROLE_PROFILES[$primaryRole->role_code] ?? null) : null;

        $defaultScope = $primaryRole ? $primaryRole->effectiveScopeLevel() : ($profile['scope_level'] ?? 'self');
        $defaultUnitId = $primaryRole?->effectiveScopeUnitId();
        $defaultTypes = $primaryRole ? $primaryRole->effectiveStaffTypes() : StaffConstants::normalizeStaffTypes(null, $profile['data_domain'] ?? 'all');

        $scopeLevel = ! empty($requestedScope) ? $requestedScope : $defaultScope;
        $isExplicitSystem = ($scopeLevel === 'system');
        if ($isExplicitSystem && $primaryRole && $primaryRole->role_code === 'SUPER_ADMIN') {
            $scopeLevel = 'university';
            $isExplicitSystem = false;
        }

        if ($scopeLevel === 'self') {
            return ['self', 'self', $requestedUnitId ?: null, []];
        }

        if ($requestedStaffTypes !== null && ! empty($requestedStaffTypes)) {
            $staffTypes = StaffConstants::normalizeStaffTypes($requestedStaffTypes);
        } elseif (! empty($requestedDomain) && ! $roleDriven) {
            $staffTypes = StaffConstants::normalizeStaffTypes(null, $requestedDomain);
        } else {
            $staffTypes = $defaultTypes;
        }

        $dataDomain = ($requestedDomain === 'legal' && ! $roleDriven)
            ? 'legal'
            : $this->deriveLegacyDomain($scopeLevel, $staffTypes);

        $scopeUnitId = $requestedUnitId ?: null;
        if (! $scopeUnitId && ! $isExplicitSystem && $scopeLevel === 'university') {
            $scopeUnitId = $defaultUnitId ?: OrganizationalUnit::rootUnitId();
        }

        if ($scopeUnitId && ! $isExplicitSystem) {
            $unitModel = OrganizationalUnit::find($scopeUnitId);
            if ($unitModel) {
                $scopeLevel = $unitModel->effectiveScopeLevel();
            }
        }

        return [$scopeLevel, $dataDomain, $scopeUnitId, $staffTypes];
    }

    public function hasSuperAdminRoleId(array $roleIds): bool
    {
        return $this->hasRoleCodeInIds($roleIds, 'SUPER_ADMIN');
    }

    /**
     * قفل معاملة متزامن لحماية تغييرات عضوية وحالة مدراء النظام من التضارب (Race Condition).
     */
    public function lockSuperAdminMutations(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['uas_super_admin_governance']);
        }
    }

    /**
     * عدد حسابات مدير النظام (SUPER_ADMIN) النشطة في النظام (مع إمكانية استثناء حساب محدد).
     */
    public function countActiveSuperAdmins(?string $excludeUserId = null): int
    {
        return AppUser::query()
            ->where('app_users.is_active', true)
            ->when($excludeUserId !== null && $excludeUserId !== '', fn ($q) => $q->where('app_users.user_id', '!=', $excludeUserId))
            ->whereHas('roles', fn ($rq) => $rq->where('role_code', 'SUPER_ADMIN'))
            ->count();
    }

    /**
     * التحقق من صلاحية تنفيذ إجراء حساس على حساب مدير نظام (ترقية/تخفيض/تعطيل/حذف/قفل/منع).
     * يعيد رسالة الخطأ العربية عند المنع، أو null عند السماح.
     */
    public function superAdminActionError(AppUser $actor, AppUser $target, string $action): ?string
    {
        $isPrimaryTarget = $target->isPrimarySystemOwner();
        $isSelfTarget = (string) $actor->user_id === (string) $target->user_id;

        if ($isPrimaryTarget) {
            return match ($action) {
                'demote', 'deactivate' => 'لا يمكن إزالة دور مدير النظام (SUPER_ADMIN) أو تعطيل حساب مالك النظام الرئيسي (admin).',
                'delete' => 'لا يمكن حذف أو تعطيل حساب مالك النظام الرئيسي (admin).',
                'lock' => 'لا يمكن قفل حساب مالك النظام الرئيسي (admin).',
                'unlock' => $isSelfTarget
                    ? null
                    : 'لا يمكن تنفيذ هذا الإجراء الأمني على حساب مالك النظام الرئيسي (admin) من حساب آخر.',
                'deny' => 'لا يمكن تطبيق صلاحيات منع على حساب مالك النظام الرئيسي (admin) لضمان عدم إقفال النظام.',
                'force_password_change' => $isSelfTarget
                    ? null
                    : 'لا يمكن تنفيذ هذا الإجراء الأمني على حساب مالك النظام الرئيسي (admin) من حساب آخر.',
                default => null,
            };
        }

        if (! $actor->isPrimarySystemOwner()) {
            return match ($action) {
                'promote' => 'ترقية الحسابات إلى دور مدير النظام (SUPER_ADMIN) محصورة بحساب مالك النظام الرئيسي (admin) فقط.',
                default => 'إدارة حسابات مدير النظام (SUPER_ADMIN) الإضافية محصورة بحساب مالك النظام الرئيسي (admin) فقط.',
            };
        }

        if ($isSelfTarget && in_array($action, ['demote', 'deactivate', 'delete', 'lock'], true)) {
            return match ($action) {
                'demote' => 'لا يمكنك إزالة دور مدير النظام من حسابك الحالي أثناء تسجيل الدخول به.',
                'deactivate', 'delete' => 'لا يمكنك تعطيل حسابك الحالي أثناء تسجيل الدخول به.',
                'lock' => 'لا يمكنك قفل حسابك الحالي أثناء تسجيل الدخول به.',
            };
        }

        if (
            in_array($action, ['demote', 'deactivate', 'delete', 'lock'], true)
            && $target->is_active
            && $target->isSuperAdmin()
            && $this->countActiveSuperAdmins((string) $target->user_id) < 1
        ) {
            return 'لا يمكن تنفيذ هذا الإجراء لأنه سيُبقي النظام بدون أي حساب مدير نظام (SUPER_ADMIN) نشط.';
        }

        return null;
    }

    public function hasReservedAdminRoleId(array $roleIds): bool
    {
        if (empty($roleIds)) {
            return false;
        }

        $reservedCodes = array_merge(['SUPER_ADMIN'], AppUser::UNIVERSITY_ADMIN_ROLES);

        return AppRole::whereIn('role_id', $roleIds)
            ->whereIn('role_code', $reservedCodes)
            ->exists();
    }

    public function isPrivilegedSystemOrUniversityAdminRoleCode(?string $roleCode): bool
    {
        if ($roleCode === null || $roleCode === '') {
            return false;
        }

        $normalized = strtoupper(trim($roleCode));

        return $normalized === 'SUPER_ADMIN'
            || in_array($normalized, AppUser::UNIVERSITY_ADMIN_ROLES, true);
    }

    public function hasRoleCodeInIds(array $roleIds, string $roleCode): bool
    {
        if (empty($roleIds)) {
            return false;
        }

        return AppRole::whereIn('role_id', $roleIds)
            ->where('role_code', $roleCode)
            ->exists();
    }

    public function deriveLegacyDomain(string $scopeLevel, array $staffTypes): string
    {
        if ($scopeLevel === 'self' || empty($staffTypes)) {
            return 'self';
        }
        if (in_array('all', $staffTypes, true)) {
            return 'all';
        }
        if ($staffTypes === ['academic']) {
            return 'academic';
        }
        if ($staffTypes === ['administrative']) {
            return 'administrative';
        }

        return $staffTypes[0];
    }

    public function scopeLevelRank(?string $scopeLevel): int
    {
        return match ($scopeLevel) {
            'self' => 1,
            'department', 'unit' => 2,
            'faculty' => 3,
            'university' => 4,
            'system' => 5,
            default => 0,
        };
    }

    public function assertActorCanManageTargetScope(
        AppUser $actor,
        string $targetScope,
        ?string $targetUnitId,
        array $targetStaffTypes,
        ?string $targetDomain = null,
        ?string $targetEmployeeId = null
    ): void {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($this->scopeLevelRank($targetScope) > $this->scopeLevelRank($actor->scope_level)) {
            abort(403, 'لا يمكنك منح مستوى نطاق إداري أوسع من نطاقك المصرح به.');
        }

        if (! empty($targetEmployeeId)) {
            $this->assertActorCanLinkEmployee($actor, $targetEmployeeId);
        }

        if ($actor->accessibleUnitIds() !== null) {
            if (in_array($targetScope, StaffConstants::UNIT_SCOPED_LEVELS, true)) {
                if (empty($targetUnitId) || ! $actor->canAccessUnit($targetUnitId)) {
                    abort(403, 'لا يمكنك تعيين وحدة تنظيمية خارج نطاق وحدتك الإدارية.');
                }
            } elseif ($targetScope === 'self') {
                if (! empty($targetUnitId) && ! $actor->canAccessUnit($targetUnitId)) {
                    abort(403, 'لا يمكنك إدارة أو ربط حساب خدمة ذاتية خارج نطاق وحدتك الإدارية.');
                }
                if (empty($targetUnitId) && empty($targetEmployeeId)) {
                    abort(403, 'يجب ربط حساب الخدمة الذاتية بكادر أو وحدة تنظيمية ضمن نطاقك الإداري.');
                }
            }
        }

        if ($targetScope !== 'self') {
            $actorTypes = $actor->effectiveStaffTypes();
            if (! in_array('all', $actorTypes, true)) {
                if (in_array('all', $targetStaffTypes, true)) {
                    abort(403, 'لا يمكنك منح صلاحية على كافة فئات الكادر خارج نطاقك النوعي.');
                }
                foreach ($targetStaffTypes as $staffType) {
                    if (! in_array($staffType, $actorTypes, true)) {
                        abort(403, 'لا يمكنك منح فئات كادر خارج نطاقك النوعي المصرح به.');
                    }
                }
            }
        }

        if ($targetDomain !== null && $targetDomain !== 'self') {
            $actorDomain = $actor->data_domain ?? 'all';
            if ($actorDomain !== 'all') {
                $allowedDomains = match ($actorDomain) {
                    'academic', 'dispatched' => ['academic'],
                    'administrative', 'contractor' => ['administrative'],
                    'academic_and_contractor' => ['academic', 'administrative'],
                    'legal' => ['legal'],
                    default => [],
                };
                if (! in_array($targetDomain, $allowedDomains, true)) {
                    abort(403, 'لا يمكنك منح مجال بيانات أوسع من مجال بياناتك المصرح به.');
                }
            }
        }
    }

    /**
     * التحقق من صلاحية الوحدة التنظيمية للنطاق المكاني ومن قاعدة "مدير واحد فقط لكل وحدة تنظيمية".
     */
    public function validateUnitScopeAndSingleManager(
        ?string $scopeLevel,
        ?string $unitId,
        bool $isUnitManager,
        bool $isActive = true,
        ?string $ignoreUserId = null,
        ?string $existingUnitId = null
    ): ?string {
        if ($scopeLevel === 'self' || $scopeLevel === 'system' || ! in_array($scopeLevel, StaffConstants::UNIT_SCOPED_LEVELS, true)) {
            return null;
        }

        if (empty($unitId)) {
            return 'يجب تحديد الوحدة التنظيمية المرتبطة بهذا النطاق المكاني.';
        }

        $unit = OrganizationalUnit::find($unitId);
        if (! $unit) {
            return 'الوحدة التنظيمية المحددة غير موجودة.';
        }

        $unitType = $unit->unit_type_id ? UnitType::find((int) $unit->unit_type_id) : null;
        $unitTier = $unitType?->effectiveScopeLevel() ?? $unit->effectiveScopeLevel();
        if ($scopeLevel !== '' && $unitTier !== $scopeLevel) {
            return 'نوع الوحدة التنظيمية المختارة لا يطابق مستوى النطاق الجغرافي المحدد.';
        }

        return null;
    }

    public function assertActorCanLinkEmployee(AppUser $actor, string $employeeId): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $employee = Employee::find($employeeId);
        if (! $employee || ! $actor->canAccessEmployee($employee)) {
            abort(403, 'لا تملك صلاحية ربط الحساب بملف كادر خارج نطاق وحدتك الإدارية أو النوعي.');
        }
    }

    public function assertActorCanManageExistingUser(AppUser $actor, AppUser $target): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $target->loadMissing(['roles', 'employee', 'directPermissions']);
        $hasReservedRole = $target->roles->contains(
            fn (AppRole $r): bool => $this->isPrivilegedSystemOrUniversityAdminRoleCode($r->role_code)
        );

        if ($target->isSuperAdmin() || $target->isUniversityAdmin() || $hasReservedRole || $target->scope_level === 'system') {
            abort(403, 'إدارة حسابات الأدوار السيادية أو الجامعية العليا محصورة بمدير النظام فقط.');
        }

        if ($target->employee && ! $actor->canAccessEmployee($target->employee)) {
            abort(403, 'لا تملك صلاحية إدارة حساب موظف خارج نطاق وحدتك الإدارية أو النوعي.');
        }

        $targetDirectPermIds = $target->directPermissions->pluck('permission_id')->all();
        if (! empty($targetDirectPermIds)) {
            $this->assertActorCanGrantPermissions($actor, $targetDirectPermIds);
        }

        $targetStaffTypes = $target->effectiveStaffTypes();
        $this->assertActorCanManageTargetScope(
            $actor,
            (string) ($target->scope_level ?? 'self'),
            $target->scope_unit_id,
            $targetStaffTypes,
            $target->data_domain,
            $target->employee_id
        );
    }

    public function assertActorCanManageRole(AppUser $actor, AppRole $role): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($this->isPrivilegedSystemOrUniversityAdminRoleCode($role->role_code)) {
            abort(403, 'إدارة الأدوار الإدارية السيادية أو الجامعية العليا محصورة بمدير النظام فقط.');
        }

        $roleScope = $role->effectiveScopeLevel();
        $roleTypes = $role->effectiveStaffTypes();
        $this->assertActorCanManageTargetScope(
            $actor,
            $roleScope,
            $role->effectiveScopeUnitId(),
            $roleTypes,
            $this->deriveLegacyDomain($roleScope, $roleTypes)
        );

        $rolePermIds = $role->relationLoaded('permissions')
            ? $role->permissions->pluck('permission_id')->all()
            : $role->permissions()->pluck('app_permissions.permission_id')->all();
        $this->assertActorCanGrantPermissions($actor, $rolePermIds);
    }

    public function assertActorCanAssignRoles(AppUser $actor, array $roleIds): void
    {
        if ($actor->isSuperAdmin() || empty($roleIds)) {
            return;
        }

        $roles = AppRole::with('permissions')->whereIn('role_id', $roleIds)->get();
        foreach ($roles as $role) {
            $this->assertActorCanManageRole($actor, $role);
        }
    }

    public function assertActorCanGrantPermissions(AppUser $actor, array $permissionIds): void
    {
        if ($actor->isSuperAdmin() || empty($permissionIds)) {
            return;
        }

        $codes = AppPermission::whereIn('permission_id', $permissionIds)
            ->pluck('permission_code')
            ->all();

        foreach ($codes as $code) {
            if (! $actor->hasPermission($code)) {
                abort(403, 'لا يمكنك منح صلاحيات وظيفية تتجاوز الصلاحيات الممنوحة لحسابك.');
            }
        }
    }

    /**
     * إنهاء جلسات المستخدمين بشكل موحّد (بما في ذلك حسابات الخدمة الذاتية) عبر user_session_invalid_before
     * مع فصل غرض user_active_session لحصره في كشف الدخول من جهاز آخر فقط.
     *
     * @param  list<string>  $userIds
     */
    public function invalidateUserSessions(array $userIds, string $reason = 'permissions', bool $broadcast = true): void
    {
        $uniqueIds = array_values(array_unique(array_filter($userIds)));
        if (empty($uniqueIds)) {
            return;
        }

        $currentLoggedId = (string) Session::get('logged_user_id');
        $nowMs = (int) round(microtime(true) * 1000);
        $isPermissions = $reason === 'permissions';
        $eventAction = $isPermissions ? 'permissions_updated' : 'security_updated';
        $eventMessage = $isPermissions
            ? 'تم تحديث صلاحيات حسابك، جارٍ تطبيق التغييرات تلقائياً دون الحاجة لتسجيل الخروج.'
            : 'تم تحديث بيانات الأمان أو كلمة المرور، يرجى إعادة تسجيل الدخول.';

        $broadcastTargets = [];
        foreach ($uniqueIds as $uid) {
            $uidStr = (string) $uid;
            AppUser::forgetAuthCache($uidStr);

            if ($isPermissions) {
                Cache::put("user_permissions_updated_at:{$uidStr}", $nowMs, now()->addHours(2));
            } else {
                Cache::put("user_session_invalid_before:{$uidStr}", $nowMs + 1, now()->addDays(30));
                Cache::put("user_session_invalid_reason:{$uidStr}", $reason, now()->addDays(30));
            }

            if ($uidStr === $currentLoggedId) {
                if (! $isPermissions) {
                    Session::put('logged_session_issued_at', $nowMs + 1);
                }

                continue;
            }

            if ($broadcast) {
                $broadcastTargets[] = $uidStr;
            }
        }

        if ($broadcast && ! empty($broadcastTargets)) {
            foreach (array_chunk($broadcastTargets, 90) as $chunk) {
                RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
                    $chunk,
                    $eventAction,
                    $eventMessage
                ));
            }
        }
    }

    public function rotateSecurityTokensForUser(AppUser $user): void
    {
        $this->invalidateUserSessions([$user->user_id], 'permissions');
    }

    /**
     * @param  list<string>  $userIds
     */
    public function rotateSecurityTokensForUsers(array $userIds): void
    {
        $this->invalidateUserSessions($userIds, 'permissions');
    }

    /**
     * @return list<string>
     */
    public function allowedScopeKeys(?string $preserveScope = null): array
    {
        return array_values(array_unique(array_filter(array_merge(
            array_keys(StaffConstants::assignableScopeLevels(false)),
            [$preserveScope]
        ))));
    }

    public function resolveNearestScopeEligibleUnit(?OrganizationalUnit $unit): ?OrganizationalUnit
    {
        $cursor = $unit;
        $visited = [];
        while ($cursor !== null) {
            if (in_array((string) $cursor->organizational_unit_id, $visited, true)) {
                break;
            }
            $visited[] = (string) $cursor->organizational_unit_id;
            $unitType = $cursor->unit_type_id ? UnitType::find((int) $cursor->unit_type_id) : null;
            if ($unitType?->isScopeEligible()) {
                return $cursor;
            }
            $cursor = $cursor->parent;
        }

        return null;
    }
}
