<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;

class AppUser extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'app_users';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'username',
        'password_hash',
        'is_active',
        'scope_level', // self, department, faculty, university, system
        'scope_unit_id',
        'data_domain', // all, self, academic, administrative, legal, dispatched
        'last_login_at',
        'failed_login_attempts',
        'locked_until',
        'password_changed_at',
        'force_password_change',
    ];

    public const UNIVERSITY_ADMIN_ROLES = [
        'UNIVERSITY_ADMIN',
        'UNIVERSITY_LEADERSHIP',
        'ADMIN_FINANCE_VP',
        'HR_DIRECTOR',
        'HR_MANAGER',
        'ACADEMIC_AFFAIRS_MANAGER',
        'ARCHIVE_OFFICER',
        'LEGAL_AFFAIRS',
    ];

    /**
     * مفاتيح حالة الجلسة المخزنة للمستخدم المصادق عليه.
     *
     * @var list<string>
     */
    public const SESSION_STATE_KEYS = [
        'logged_user_id',
        'logged_session_token',
        'logged_session_issued_at',
        'logged_username',
        'logged_role_name',
        'logged_role_code',
        'logged_role_codes',
        'logged_is_super_admin',
        'logged_is_self',
        'logged_scope_level',
        'logged_scope_unit_id',
        'logged_employee_id',
        'logged_permissions',
    ];

    public static function clearSessionState(): void
    {
        Session::forget(self::SESSION_STATE_KEYS);
    }

    protected $hidden = [
        'password_hash',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'failed_login_attempts' => 'integer',
        'locked_until' => 'datetime',
        'password_changed_at' => 'datetime',
        'force_password_change' => 'boolean',
    ];

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function getAuthIdentifierName(): string
    {
        return 'user_id';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->user_id;
    }

    public function getAuthIdentifierForBroadcasting(): string
    {
        return (string) $this->user_id;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function scopeUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'scope_unit_id', 'organizational_unit_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AppRole::class, 'user_roles', 'user_id', 'role_id');
    }

    /**
     * الصلاحيات الاستثنائية الممنوحة مباشرة للمستخدم (صلاحية_استثنائية — منح إضافي فقط).
     */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(AppPermission::class, 'user_permissions', 'user_id', 'permission_id')
            ->withPivot(['expires_at', 'effect']);
    }

    public function changeRequestsCreated(): HasMany
    {
        return $this->hasMany(ChangeRequest::class, 'requested_by_user_id', 'user_id');
    }

    public function changeRequestApprovals(): HasMany
    {
        return $this->hasMany(ChangeRequestApproval::class, 'approver_user_id', 'user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id', 'user_id');
    }

    public function handledAlerts(): HasMany
    {
        return $this->hasMany(Alert::class, 'handled_by_user_id', 'user_id');
    }

    protected ?array $cachedAccessibleUnitIds = null;

    protected ?array $cachedAuthPayload = null;

    protected static function booted(): void
    {
        static::saved(function (self $user): void {
            self::forgetAuthCache((string) $user->user_id);
        });

        static::deleted(function (self $user): void {
            self::forgetAuthCache((string) $user->user_id);
        });
    }

    public static function authCacheKey(string $userId): string
    {
        return "app_user_rbac:{$userId}";
    }

    public static function forgetAuthCache(string $userId): void
    {
        if ($userId !== '') {
            Cache::forget(self::authCacheKey($userId));
        }
        Cache::forget('uas_active_approver_candidate_ids_v3');
    }

    /**
     * تخزين وتمرير بيانات الصلاحيات والأدوار والنطاق المجمّعة مؤقتاً لمدة 60 ثانية.
     *
     * @return array{
     *     role_codes: list<string>,
     *     primary_role_name: string,
     *     primary_role_code: string,
     *     role_permission_codes: list<string>,
     *     direct_permission_codes: list<string>,
     *     role_staff_types: list<string>,
     *     scope_level: string,
     *     scope_unit_id: ?string,
     *     data_domain: string,
     *     allowed_staff_types: mixed
     * }
     */
    public function hydratedAuthPayload(): array
    {
        if ($this->cachedAuthPayload !== null) {
            return $this->cachedAuthPayload;
        }

        $cacheKey = self::authCacheKey((string) $this->user_id);

        return $this->cachedAuthPayload = Cache::remember($cacheKey, 60, function (): array {
            $this->loadMissing(['roles.permissions', 'directPermissions']);

            $activeRoles = $this->roles->filter(fn ($role): bool => (bool) ($role->is_active ?? true));
            $primaryRole = $activeRoles->first();
            $roleCodes = $activeRoles->pluck('role_code')->filter()->values()->all();

            $rolePerms = [];
            $roleStaffTypes = [];
            foreach ($activeRoles as $role) {
                foreach ($role->permissions as $perm) {
                    $rolePerms[] = $perm->permission_code;
                }
                foreach ($role->effectiveStaffTypes() as $rType) {
                    $roleStaffTypes[] = $rType;
                }
            }

            $now = now();
            $directAllowPerms = [];
            $directDenyPerms = [];
            $directEntries = [];
            foreach ($this->directPermissions as $perm) {
                $code = (string) $perm->permission_code;
                if ($code === '') {
                    continue;
                }
                $expiresRaw = $perm->pivot?->expires_at;
                $expiresAt = $expiresRaw ? Carbon::parse($expiresRaw) : null;
                $effect = strtolower((string) ($perm->pivot?->effect ?? 'allow'));
                $effect = $effect === 'deny' ? 'deny' : 'allow';

                $directEntries[] = [
                    'code' => $code,
                    'effect' => $effect,
                    'expires_ts' => $expiresAt?->timestamp,
                ];

                if ($expiresAt !== null && $expiresAt->lte($now)) {
                    continue;
                }

                if ($effect === 'deny') {
                    $directDenyPerms[] = $code;
                } else {
                    $directAllowPerms[] = $code;
                }
            }

            $normalizedRoleStaffTypes = [];
            if (in_array('all', $roleStaffTypes, true)) {
                $normalizedRoleStaffTypes = ['all'];
            } elseif (! empty($roleStaffTypes)) {
                $normalizedRoleStaffTypes = StaffConstants::normalizeStaffTypes($roleStaffTypes);
            }

            return [
                'role_codes' => $roleCodes,
                'primary_role_name' => $primaryRole?->role_name ?? 'مستخدم نظام',
                'primary_role_code' => $primaryRole?->role_code ?? 'EMPLOYEE_SELF',
                'role_permission_codes' => array_values(array_unique($rolePerms)),
                'direct_permission_codes' => array_values(array_unique($directAllowPerms)),
                'direct_deny_permission_codes' => array_values(array_unique($directDenyPerms)),
                'direct_permission_entries' => $directEntries,
                'role_staff_types' => $normalizedRoleStaffTypes,
                'scope_level' => $this->scope_level ?? 'self',
                'scope_unit_id' => $this->scope_unit_id,
                'data_domain' => $this->data_domain ?? 'all',
                'allowed_staff_types' => StaffConstants::normalizeStaffTypes(null, $this->data_domain),
            ];
        });
    }

    public static function current(?Request $request = null): ?self
    {
        $request ??= request();
        if ($request && $request->attributes->has('auth_user')) {
            $attr = $request->attributes->get('auth_user');
            if ($attr instanceof self && $attr->canAuthenticate()) {
                return $attr;
            }
        }

        $userId = Session::get('logged_user_id');
        if (! $userId) {
            return null;
        }

        $user = self::with(['employee', 'scopeUnit'])
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->first();

        if ($user?->canAuthenticate()) {
            $user->hydratedAuthPayload();
            if ($request) {
                $request->attributes->set('auth_user', $user);
            }
        } else {
            $user = null;
        }

        return $user;
    }

    public function canAuthenticate(): bool
    {
        return (bool) $this->is_active;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->employee?->full_name_ar ?: (string) $this->username;
    }

    /**
     * تفكيك اسم المستخدم ودوره/وحدته للعرض العربي الواضح في مصفوفة الصلاحيات.
     *
     * @return array{name: string, meta: string}
     */
    public function matrixDisplayParts(): array
    {
        $roleLabel = $this->roles->pluck('role_name')->filter()->implode('، ') ?: 'بدون دور';

        if ($this->employee?->full_name_ar) {
            return [
                'name' => $this->employee->full_name_ar,
                'meta' => "({$roleLabel})",
            ];
        }

        if ($this->scopeUnit?->unit_name_ar) {
            return [
                'name' => $roleLabel,
                'meta' => "({$this->scopeUnit->unit_name_ar})",
            ];
        }

        return [
            'name' => $roleLabel,
            'meta' => str_starts_with((string) $this->username, 'demo_') ? '(تجريبي)' : '',
        ];
    }

    /**
     * تسمية عربية واضحة ومختصرة للمستخدم في قائمة صلاحيات المستخدمين الاستثنائية.
     */
    public function getMatrixDisplayLabelAttribute(): string
    {
        $parts = $this->matrixDisplayParts();

        return trim($parts['name'].' '.$parts['meta']);
    }

    public function hasRole(string $roleCode): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains(
                fn (AppRole $role): bool => $role->role_code === $roleCode && (bool) $role->is_active
            );
        }

        return in_array($roleCode, $this->hydratedAuthPayload()['role_codes'], true);
    }

    public function rolePermissionCodes(): array
    {
        if ($this->relationLoaded('roles') && $this->roles->every(fn ($role): bool => $role->relationLoaded('permissions'))) {
            $perms = [];
            foreach ($this->roles->filter(fn ($role): bool => (bool) ($role->is_active ?? true)) as $role) {
                $rolePerms = $role->permissions->pluck('permission_code')->all();
                $perms = array_merge($perms, $rolePerms);
            }

            return array_values(array_unique($perms));
        }

        return $this->hydratedAuthPayload()['role_permission_codes'];
    }

    public function directPermissionCodes(): array
    {
        return $this->activeDirectCodesByEffect('allow');
    }

    /**
     * @return list<string>
     */
    public function directDenyPermissionCodes(): array
    {
        return $this->activeDirectCodesByEffect('deny');
    }

    /**
     * @return list<string>
     */
    private function activeDirectCodesByEffect(string $targetEffect): array
    {
        $now = now();
        if ($this->relationLoaded('directPermissions')) {
            return $this->directPermissions
                ->filter(function ($perm) use ($targetEffect, $now): bool {
                    $expiresRaw = $perm->pivot?->expires_at;
                    if ($expiresRaw !== null && Carbon::parse($expiresRaw)->lte($now)) {
                        return false;
                    }
                    $effect = strtolower((string) ($perm->pivot?->effect ?? 'allow'));

                    return ($effect === 'deny' ? 'deny' : 'allow') === $targetEffect;
                })
                ->pluck('permission_code')
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $entries = $this->hydratedAuthPayload()['direct_permission_entries'] ?? [];
        $nowTs = $now->timestamp;
        $codes = [];
        foreach ($entries as $entry) {
            if (($entry['effect'] ?? 'allow') !== $targetEffect) {
                continue;
            }
            if (($entry['expires_ts'] ?? null) !== null && (int) $entry['expires_ts'] <= $nowTs) {
                continue;
            }
            $codes[] = (string) $entry['code'];
        }

        return array_values(array_unique($codes));
    }

    public function effectivePermissions(): array
    {
        $base = $this->isSuperAdmin()
            ? StaffConstants::ALL_PERMISSIONS
            : array_merge($this->rolePermissionCodes(), $this->directPermissionCodes());

        $denied = $this->directDenyPermissionCodes();

        return array_values(array_unique(array_diff($base, $denied)));
    }

    private function isExplicitlyDenied(string $permissionCode): bool
    {
        $denied = $this->directDenyPermissionCodes();
        if ($denied === []) {
            return false;
        }

        if (in_array($permissionCode, $denied, true)) {
            return true;
        }

        foreach (StaffConstants::LEGACY_PERMISSION_ALIASES[$permissionCode] ?? [] as $mapped) {
            if (in_array($mapped, $denied, true)) {
                return true;
            }
        }

        foreach (StaffConstants::LEGACY_PERMISSION_ALIASES as $legacyCode => $mappedCodes) {
            if (in_array($permissionCode, $mappedCodes, true) && in_array($legacyCode, $denied, true)) {
                return true;
            }
        }

        if (str_ends_with($permissionCode, '.update') && in_array(substr($permissionCode, 0, -7).'.edit', $denied, true)) {
            return true;
        }

        if (str_ends_with($permissionCode, '.edit') && in_array(substr($permissionCode, 0, -5).'.update', $denied, true)) {
            return true;
        }

        // إذا مُنعت صلاحية العرض لشاشة معينة، تُمنع تلقائياً كافة العمليات التابعة لها
        if (str_contains($permissionCode, '.') && ! str_ends_with($permissionCode, '.view')) {
            [$screen] = explode('.', $permissionCode, 2);
            if ($screen !== '' && in_array($screen.'.view', $denied, true)) {
                return true;
            }
        }

        return false;
    }

    public function hasPermission(string $permissionCode): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if (str_contains($permissionCode, '|')) {
            foreach (explode('|', $permissionCode) as $candidate) {
                $candidate = trim($candidate);
                if ($candidate !== '' && $this->hasPermission($candidate)) {
                    return true;
                }
            }

            return false;
        }

        if ($this->isExplicitlyDenied($permissionCode)) {
            return false;
        }

        if ($this->isSystemOwner()) {
            return true;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        $effective = $this->effectivePermissions();
        if (in_array($permissionCode, $effective, true)) {
            return true;
        }

        // دعم التوافق ثنائي الاتجاه مع الرموز القديمة أثناء الترحيل
        $aliases = StaffConstants::LEGACY_PERMISSION_ALIASES[$permissionCode] ?? null;
        if ($aliases) {
            foreach ($aliases as $mapped) {
                if (in_array($mapped, $effective, true)) {
                    return true;
                }
            }
        }

        foreach (StaffConstants::LEGACY_PERMISSION_ALIASES as $legacyCode => $mappedCodes) {
            if (in_array($permissionCode, $mappedCodes, true) && in_array($legacyCode, $effective, true)) {
                return true;
            }
        }

        if (str_ends_with($permissionCode, '.update')) {
            $editAlias = substr($permissionCode, 0, -7).'.edit';
            if (in_array($editAlias, $effective, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * التحقق الموحد من صلاحية المستخدم الحالي في القوالب والخدمات مع دعم fallback للجلسة.
     */
    public static function canCurrent(string $permissionCode): bool
    {
        $user = self::current();
        if (! $user) {
            return false;
        }

        return $user->hasPermission($permissionCode);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('SUPER_ADMIN');
    }

    public function isSystemOwner(): bool
    {
        return (bool) $this->is_active && $this->isSuperAdmin();
    }

    /**
     * مالك النظام الرئيسي (Break-Glass): حساب admin النشط بدور مدير النظام،
     * وهو الوحيد المحصّن ضد التخفيض والتعطيل والحذف والقفل ومنع الصلاحيات.
     */
    public function isPrimarySystemOwner(): bool
    {
        return (bool) $this->is_active
            && strtolower((string) $this->getOriginal('username', $this->username)) === 'admin'
            && $this->isSuperAdmin();
    }

    public function hasAnyRole(array $roleCodes): bool
    {
        foreach ($roleCodes as $code) {
            if ($this->hasRole((string) $code)) {
                return true;
            }
        }

        return false;
    }

    public function isUniversityScoped(): bool
    {
        if (! empty($this->scope_unit_id)) {
            return $this->resolveAnchoredScopeLevel() === 'university';
        }

        return $this->scope_level === 'university' || $this->scope_level === 'system';
    }

    public function isUniversityAdmin(): bool
    {
        return $this->isUniversityScoped() && $this->hasAnyRole(self::UNIVERSITY_ADMIN_ROLES);
    }

    public function resolveAnchoredScopeLevel(): string
    {
        if ($this->scope_level === 'self') {
            return 'self';
        }

        if (! empty($this->scope_unit_id)) {
            $unit = $this->relationLoaded('scopeUnit')
                ? $this->scopeUnit
                : OrganizationalUnit::find($this->scope_unit_id);
            if ($unit) {
                return $unit->effectiveScopeLevel();
            }
        }

        if (! empty($this->scope_level)) {
            return $this->scope_level === 'system' ? 'university' : $this->scope_level;
        }

        return 'self';
    }

    public function isFacultyAdmin(): bool
    {
        return $this->resolveAnchoredScopeLevel() === 'faculty';
    }

    public function isDeptAdmin(): bool
    {
        return $this->resolveAnchoredScopeLevel() === 'department';
    }

    public function isUnitAdmin(): bool
    {
        return $this->resolveAnchoredScopeLevel() === 'unit';
    }

    public function isUnitScoped(): bool
    {
        if ($this->scope_level === 'self') {
            return false;
        }

        return in_array($this->scope_level, StaffConstants::UNIT_SCOPED_LEVELS, true)
            || ! empty($this->scope_unit_id);
    }

    public function isSelfOnly(): bool
    {
        if ($this->isSuperAdmin()) {
            return false;
        }

        if ($this->scope_level === 'self') {
            return true;
        }

        if ($this->isUniversityAdmin() || $this->isUnitScoped()) {
            return false;
        }

        return $this->hasRole('EMPLOYEE_SELF');
    }

    public static function verifyPasswordHash(string $plain, ?string $hash): bool
    {
        if (! $hash) {
            return false;
        }

        if (str_starts_with($hash, '$2y$') || str_starts_with($hash, '$2a$') || str_starts_with($hash, '$2b$')) {
            return Hash::driver('bcrypt')->check($plain, $hash);
        }

        if (str_starts_with($hash, '$argon2id$')) {
            return Hash::driver('argon2id')->check($plain, $hash);
        }

        if (str_starts_with($hash, '$argon2i$')) {
            return Hash::driver('argon')->check($plain, $hash);
        }

        return password_verify($plain, $hash);
    }

    /**
     * فرض سياسة الجلسة الواحدة النشطة على جميع حسابات النظام (الإدارة والموظفين).
     */
    public function enforcesSingleActiveSession(): bool
    {
        return true;
    }

    /**
     * التحقق من امتلاك المستخدم جلسة نشطة حالياً في النظام.
     */
    public function hasActiveSessionNow(int $idleSeconds = 300): bool
    {
        if (! $this->is_active || $this->isLocked()) {
            return false;
        }

        $activeHash = Cache::get("user_active_session:{$this->user_id}");
        if (! is_string($activeHash) || $activeHash === '') {
            return false;
        }

        $lastSeenAt = (int) Cache::get("user_active_session_seen_at:{$this->user_id}", 0);

        return $lastSeenAt > 0 && (now()->timestamp - $lastSeenAt) <= $idleSeconds;
    }

    /**
     * التحقق من ملكية المستخدم الحالي لسجل الكادر المطلوب.
     */
    public function ownsEmployeeRecord(?string $employeeId): bool
    {
        return ! empty($employeeId)
            && ! empty($this->employee_id)
            && (string) $this->employee_id === (string) $employeeId;
    }

    /**
     * التحقق من صلاحية المستخدم لعرض ملفه الشخصي (الخدمة الذاتية المستقلة عن دليل الكادر والأرشيف).
     */
    public function canViewOwnProfile(): bool
    {
        return (bool) $this->is_active
            && ! empty($this->employee_id)
            && $this->hasPermission('profile.view');
    }

    /**
     * التحقق من صلاحية رفع طلب تعديل على الملف الشخصي (تُطبَّق بعد الاعتماد في شاشة الاعتمادات).
     */
    public function canRequestOwnProfileUpdate(): bool
    {
        return $this->canViewOwnProfile() && $this->hasPermission('profile.update');
    }

    /**
     * التحقق الموحّد من أهلية رفع أو إعادة إرسال طلب تعديل على سجل كادر
     * وفق صلاحية الشاشة المصدرية بدلاً من صلاحية change_requests.create.
     */
    public function canSubmitChangeRequestFor(Employee $employee, ?string $targetTable = null, ?string $category = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if (
            $this->ownsEmployeeRecord((string) $employee->employee_id)
            && $this->canRequestOwnProfileUpdate()
            && $employee->is_active
        ) {
            return true;
        }

        if (! $this->canAccessEmployee($employee)) {
            return false;
        }

        if ($targetTable === 'documents' || $category === 'document_upload') {
            return $this->hasPermission('archive.create|archive.update');
        }

        if ($targetTable === 'employee_decisions') {
            return $this->hasPermission('decisions.create|decisions.update');
        }

        return $this->hasPermission('employees.create|employees.update');
    }

    /**
     * الوصول إلى شاشة دليل الكادر يخضع للصلاحية الصريحة فقط، بينما يحدّد النطاق البيانات الظاهرة داخلها.
     */
    public function canAccessEmployeesDirectory(): bool
    {
        return (bool) $this->is_active && $this->hasPermission('employees.view');
    }

    /**
     * الوصول إلى شاشة الأرشيف يخضع للصلاحية الصريحة فقط، بينما يحدّد النطاق الوثائق الظاهرة داخلها.
     */
    public function canAccessArchiveDirectory(): bool
    {
        return (bool) $this->is_active && $this->hasPermission('archive.view');
    }

    /**
     * المسار الافتراضي لتوجيه المستخدم بناءً على صلاحياته الفعلية فقط.
     */
    public function defaultLandingRoute(): string
    {
        if ($this->hasPermission('dashboard.view')) {
            return route('dashboard');
        }

        if ($this->canAccessEmployeesDirectory()) {
            return route('employees.index');
        }

        if ($this->hasPermission('decisions.view')) {
            return route('decisions.index');
        }

        if ($this->hasPermission('reports.view')) {
            return route('reports.index');
        }

        if ($this->canAccessArchiveDirectory()) {
            return route('archive.index');
        }

        if ($this->canViewOwnProfile()) {
            return route('profile.self');
        }

        if ($this->hasPermission('change_requests.view') || $this->hasPermission('change_requests.approve')) {
            return route('change_requests.index');
        }

        if ($this->hasPermission('master_data.view') && ($this->isSuperAdmin() || $this->isUniversityScoped())) {
            return route('master_data.index');
        }

        if ($this->hasPermission('users.view') || $this->hasPermission('roles.view')) {
            return route('users.index');
        }

        if ($this->hasPermission('audit_logs.view')) {
            return route('audit_logs.index');
        }

        return $this->canViewOwnProfile() ? route('profile.self') : route('account.show');
    }

    /**
     * قائمة معرفات الوحدات التنظيمية المصرح بها للمستخدم (null تعني كامل الجامعة).
     */
    public function accessibleUnitIds(): ?array
    {
        if ($this->isSelfOnly()) {
            return [];
        }

        if ($this->cachedAccessibleUnitIds !== null) {
            return $this->cachedAccessibleUnitIds;
        }

        if (! empty($this->scope_unit_id)) {
            $unit = $this->relationLoaded('scopeUnit')
                ? $this->scopeUnit
                : OrganizationalUnit::find($this->scope_unit_id);

            if ($unit && $unit->isRootUniversity()) {
                return null;
            }

            if (! $unit && $this->isSuperAdmin()) {
                return null;
            }
            if (! $unit) {
                return $this->cachedAccessibleUnitIds = [];
            }

            return $this->cachedAccessibleUnitIds = OrganizationalUnit::selfAndDescendantIds($this->scope_unit_id);
        }

        if ($this->isSuperAdmin() || $this->isUniversityScoped()) {
            return null;
        }

        return $this->cachedAccessibleUnitIds = [];
    }

    /**
     * التحقق مما إذا كان للمستخدم صلاحية الوصول لوحدة تنظيمية محددة.
     */
    public function canAccessUnit(?string $unitId): bool
    {
        $allowed = $this->accessibleUnitIds();
        if ($allowed === null) {
            return true;
        }

        return ! empty($unitId) && in_array($unitId, $allowed, true);
    }

    /**
     * التحقق مما إذا كان للمستخدم صلاحية الوصول لملف موظف محدد حسب علاقة يعمل_في والنطاق الإداري.
     */
    public function canAccessEmployee(Employee $employee): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $employee->is_active) {
            return false;
        }

        if (! empty($this->employee_id) && $this->employee_id === $employee->employee_id) {
            return true;
        }

        if (! $this->matchesDataDomain($employee)) {
            return false;
        }

        if ($this->accessibleUnitIds() === null && ($this->isUniversityScoped() || $this->isUniversityAdmin())) {
            return true;
        }

        if ($this->isSelfOnly() || ($this->data_domain ?? 'all') === 'self') {
            return false;
        }

        $allowedUnits = $this->accessibleUnitIds();
        if (empty($allowedUnits)) {
            return false;
        }

        if ($employee->relationLoaded('unitAssignments')) {
            $primary = $employee->unitAssignments
                ->where('is_primary_unit', true)
                ->sortByDesc('start_date')
                ->first();
            if ($primary) {
                return in_array($primary->organizational_unit_id, $allowedUnits, true);
            }

            return $employee->unitAssignments->contains(
                fn ($assignment): bool => in_array($assignment->organizational_unit_id, $allowedUnits, true)
            );
        }

        $latestPrimaryUnitId = $employee->unitAssignments()
            ->where('is_primary_unit', true)
            ->orderByDesc('start_date')
            ->orderByDesc('organizational_unit_id')
            ->value('organizational_unit_id');
        if ($latestPrimaryUnitId !== null) {
            return in_array($latestPrimaryUnitId, $allowedUnits, true);
        }

        return false;
    }

    public function hasUnrestrictedDomain(): bool
    {
        return $this->hasAllStaffTypes() && in_array($this->data_domain ?? 'all', ['all', 'legal'], true);
    }

    public function hasGlobalUnrestrictedAccess(): bool
    {
        return $this->isSuperAdmin() || ($this->isUniversityAdmin() && $this->hasUnrestrictedDomain());
    }

    /**
     * التحقق من صلاحية الاطلاع العام على الوثائق السرية في الأرشيف الرقمي (حصراً لمدير النظام).
     */
    public function canViewConfidentialDocuments(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * التحقق الموحد من جواز الوصول إلى وثيقة محددة مع احترام السرية (مدير النظام أو صاحب الملف فقط).
     */
    public function canAccessConfidentialDocument(Document $document): bool
    {
        if (! $document->is_confidential) {
            return true;
        }

        return $this->isSuperAdmin()
            || (! empty($this->employee_id) && (string) $this->employee_id === (string) $document->employee_id);
    }

    /**
     * الفئات النوعية الفعلية المسموحة للمستخدم (أكاديمي، إداري، متقاعدين، أو الكل).
     *
     * @return list<string>
     */
    public function effectiveStaffTypes(): array
    {
        if ($this->isSuperAdmin()) {
            return ['all'];
        }

        if ($this->isSelfOnly() || ($this->data_domain ?? 'all') === 'self') {
            return [];
        }

        $roleStaffTypes = null;
        if ($this->relationLoaded('roles')) {
            $activeRoles = $this->roles->filter(fn ($role): bool => (bool) ($role->is_active ?? true));
            if ($activeRoles->isNotEmpty()) {
                $combined = [];
                foreach ($activeRoles as $role) {
                    $rTypes = $role->effectiveStaffTypes();
                    if (in_array('all', $rTypes, true)) {
                        $roleStaffTypes = ['all'];
                        break;
                    }
                    $combined = array_merge($combined, $rTypes);
                }
                if ($roleStaffTypes === null && ! empty($combined)) {
                    $roleStaffTypes = StaffConstants::normalizeStaffTypes($combined);
                }
            }
        } else {
            $cachedRoleStaffTypes = $this->hydratedAuthPayload()['role_staff_types'];
            if (! empty($cachedRoleStaffTypes)) {
                $roleStaffTypes = $cachedRoleStaffTypes;
            }
        }

        if (! empty($this->data_domain) && ! in_array($this->data_domain, ['all', 'legal'], true)) {
            $domainTypes = StaffConstants::normalizeStaffTypes(null, $this->data_domain);
            if ($roleStaffTypes !== null && ! in_array('all', $roleStaffTypes, true) && ! in_array('all', $domainTypes, true)) {
                return array_values(array_intersect($domainTypes, $roleStaffTypes));
            }

            return $domainTypes;
        }

        if ($roleStaffTypes !== null) {
            return $roleStaffTypes;
        }

        return [];
    }

    public function hasAllStaffTypes(): bool
    {
        return in_array('all', $this->effectiveStaffTypes(), true);
    }

    public function getStaffTypesLabelAttribute(): string
    {
        return StaffConstants::staffTypesLabel($this->effectiveStaffTypes());
    }

    public function getDataDomainLabelAttribute(): string
    {
        return StaffConstants::DATA_DOMAINS[$this->data_domain ?? 'all'] ?? ($this->data_domain ?? 'all');
    }

    public function canAccessStaffType(string $staffType, ?string $hourlyClassification = null, bool $isRetired = false): bool
    {
        if ($this->isSuperAdmin() || $this->hasAllStaffTypes()) {
            return true;
        }

        $types = $this->effectiveStaffTypes();

        return match ($staffType) {
            'academic' => in_array('academic', $types, true),
            'administrative' => in_array('administrative', $types, true),
            'hourly' => in_array(StaffConstants::normalizeHourlyClassification($hourlyClassification), $types, true),
            'dual' => in_array('academic', $types, true) || in_array('administrative', $types, true),
            default => false,
        };
    }

    public function matchesDataDomain(Employee $employee): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->isSelfOnly() || ($this->data_domain ?? 'all') === 'self') {
            return ! empty($this->employee_id) && $this->employee_id === $employee->employee_id;
        }

        $domain = (string) ($this->data_domain ?? 'all');
        if ($domain === 'dispatched') {
            $curr = $employee->relationLoaded('currentEmployment')
                ? $employee->currentEmployment
                : $employee->currentEmployment()->with('employmentStatus')->first();

            return str_starts_with((string) ($curr?->employmentStatus?->status_name_ar ?? ''), 'موفد');
        }
        if ($domain === 'contractor') {
            return $employee->isHourly();
        }
        if ($domain === 'academic_and_contractor') {
            return $employee->isAcademic() || $employee->isHourly();
        }

        $types = $this->effectiveStaffTypes();
        if (in_array('all', $types, true)) {
            return true;
        }
        if (empty($types)) {
            return ! empty($this->employee_id) && $this->employee_id === $employee->employee_id;
        }

        if (in_array('academic', $types, true)) {
            if ($employee->isAcademic()) {
                return true;
            }
            if ($employee->isHourly() && StaffConstants::normalizeHourlyClassification($employee->hourlyContractor?->job_classification) === 'academic') {
                return true;
            }
        }

        if (in_array('administrative', $types, true)) {
            if ($employee->isAdministrative()) {
                return true;
            }
            if ($employee->isHourly() && StaffConstants::normalizeHourlyClassification($employee->hourlyContractor?->job_classification) === 'administrative') {
                return true;
            }
        }

        return false;
    }
}
