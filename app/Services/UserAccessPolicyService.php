<?php

namespace App\Services;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use App\Support\StaffConstants;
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
            ->where(function ($q) {
                $q->where('screen_key', 'master_data')
                    ->orWhere('permission_code', 'like', 'master_data.%');
            })
            ->pluck('permission_id')
            ->all();

        return array_values(array_diff($permissionIds, $masterPermissionIds));
    }

    public function filterOutSystemOnlyPermissions(
        array $permissionIds,
        ?AppRole $role = null,
        ?AppUser $targetUser = null,
        bool $stripSelfExcluded = false
    ): array {
        $systemOnlyIds = AppPermission::where(function ($q) {
            $q->whereIn('screen_key', StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS);
            foreach (StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS as $prefix) {
                $q->orWhere('permission_code', 'like', $prefix.'.%');
            }
        })->pluck('permission_id')->all();

        $filtered = array_values(array_diff($permissionIds, $systemOnlyIds));

        $isSelfTarget = ($role && $role->role_code === 'EMPLOYEE_SELF')
            || ($targetUser && $targetUser->isSelfOnly());
        if ($stripSelfExcluded && $isSelfTarget) {
            $selfExcludedIds = AppPermission::where(function ($q) {
                $q->whereIn('screen_key', StaffConstants::EMPLOYEE_SELF_EXCLUDED_SCREENS);
                foreach (StaffConstants::EMPLOYEE_SELF_EXCLUDED_SCREENS as $prefix) {
                    $q->orWhere('permission_code', 'like', $prefix.'.%');
                }
            })->pluck('permission_id')->all();

            $filtered = array_values(array_diff($filtered, $selfExcludedIds));
        }

        if ($role && $role->role_code === 'SUPER_ADMIN') {
            $existingSystemIds = $role->permissions()
                ->whereIn('app_permissions.permission_id', $systemOnlyIds)
                ->pluck('app_permissions.permission_id')
                ->all();

            return $this->enforceViewPrerequisite(
                array_values(array_unique(array_merge($filtered, $existingSystemIds))),
                $targetUser
            );
        }

        return $this->enforceViewPrerequisite($filtered, $targetUser);
    }

    /**
     * منع منح أي صلاحية تابعة لشاشة (إضافة/تعديل/حذف/تصدير/اعتماد) دون وجود صلاحية العرض لها.
     */
    public function enforceViewPrerequisite(array $permissionIds, ?AppUser $targetUser = null): array
    {
        if (empty($permissionIds)) {
            return [];
        }

        $perms = AppPermission::whereIn('permission_id', $permissionIds)
            ->get(['permission_id', 'screen_key', 'action_key', 'permission_code'])
            ->keyBy('permission_id');

        $resolveMeta = static function (AppPermission $perm): array {
            $meta = StaffConstants::PERMISSION_METADATA[$perm->permission_code] ?? [];

            return [
                'screen' => $perm->screen_key ?: ($meta['screen_key'] ?? null),
                'action' => $perm->action_key ?: ($meta['action_key'] ?? null),
            ];
        };

        $viewScreens = [];
        foreach ($permissionIds as $pid) {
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
                    $m = $resolveMeta($rolePerm);
                    if ($m['screen'] && $m['action'] === 'view') {
                        $viewScreens[$m['screen']] = true;
                    }
                }
            }
        }

        return array_values(array_filter($permissionIds, function ($pid) use ($perms, $resolveMeta, $viewScreens) {
            $perm = $perms->get($pid);
            if (! $perm) {
                return false;
            }
            $m = $resolveMeta($perm);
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
        $typeEnabled = (bool) ($unitType?->is_scope_enabled ?? false);
        if (! $typeEnabled && (string) $unitId !== (string) $existingUnitId) {
            $typeName = $unitType?->type_name_ar ?? 'غير محدد';

            return "نوع هذه الوحدة التنظيمية ({$typeName}) غير مفعّل حالياً لتعيين نطاقات إدارية.";
        }

        $unitTier = $unitType?->effectiveScopeLevel() ?? $unit->effectiveScopeLevel();
        if ($scopeLevel !== '' && $unitTier !== $scopeLevel) {
            return 'نوع الوحدة التنظيمية المختارة لا يطابق مستوى النطاق الجغرافي المحدد.';
        }

        if ($isUnitManager && $isActive) {
            $existingManager = AppUser::query()
                ->where('is_unit_manager', true)
                ->where('is_active', true)
                ->where('scope_unit_id', $unitId)
                ->when($ignoreUserId, fn ($q) => $q->where('user_id', '!=', $ignoreUserId))
                ->first(['user_id', 'username']);

            if ($existingManager) {
                return "لا يمكن تعيين أكثر من مدير وحدة نشط واحد لنفس الوحدة التنظيمية (المدير الحالي: {$existingManager->username}).";
            }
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

    public function rotateSecurityTokensForUser(AppUser $user): void
    {
        $this->rotateSecurityTokensForUsers([$user->user_id]);
    }

    /**
     * @param  list<string>  $userIds
     */
    public function rotateSecurityTokensForUsers(array $userIds): void
    {
        $uniqueIds = array_values(array_unique(array_filter($userIds)));
        if (empty($uniqueIds)) {
            return;
        }

        $currentLoggedId = (string) Session::get('logged_user_id');

        foreach ($uniqueIds as $uid) {
            AppUser::forgetAuthCache((string) $uid);
            $userModel = AppUser::with('roles')->where('user_id', $uid)->first();
            if (! $userModel || ! $userModel->enforcesSingleActiveSession()) {
                continue;
            }

            $rotatedToken = bin2hex(random_bytes(32));
            AppUser::where('user_id', $uid)->update([
                'active_session_id' => hash('sha256', $rotatedToken),
            ]);
            if ((string) $uid === $currentLoggedId) {
                Session::put('logged_session_token', $rotatedToken);
            }
        }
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
            if ((bool) ($unitType?->is_scope_enabled ?? false)) {
                return $cursor;
            }
            $cursor = $cursor->parent;
        }

        return null;
    }
}
