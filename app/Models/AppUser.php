<?php

namespace App\Models;

use App\Services\ReferenceCacheService;
use App\Support\StaffConstants;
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
    use HasFactory, HasUuids;

    protected $table = 'app_users';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    const CREATED_AT = 'created_at';

    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'employee_id',
        'username',
        'password_hash',
        'is_active',
        'scope_level', // self, department, faculty, university, system
        'scope_unit_id',
        'data_domain', // all, self, academic, administrative, dispatched, legal
        'allowed_staff_types', // ['academic', 'administrative', 'retired'] or ['all']
        'last_login_at',
        'active_session_id',
        'last_login_ip',
        'last_user_agent',
    ];

    public const UNIVERSITY_ADMIN_ROLES = [
        'UNIVERSITY_ADMIN',
        'ADMIN_FINANCE_VP',
        'HR_DIRECTOR',
    ];

    protected $hidden = [
        'password_hash',
        'active_session_id',
        'last_login_ip',
        'last_user_agent',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'allowed_staff_types' => 'array',
    ];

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
        return $this->belongsToMany(AppPermission::class, 'user_permissions', 'user_id', 'permission_id');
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

            $primaryRole = $this->roles->first();
            $roleCodes = $this->roles->pluck('role_code')->filter()->values()->all();

            $rolePerms = [];
            $roleStaffTypes = [];
            foreach ($this->roles as $role) {
                foreach ($role->permissions as $perm) {
                    $rolePerms[] = $perm->permission_code;
                }
                foreach ($role->effectiveStaffTypes() as $rType) {
                    $roleStaffTypes[] = $rType;
                }
            }

            $directPerms = $this->directPermissions
                ->pluck('permission_code')
                ->filter()
                ->unique()
                ->values()
                ->all();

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
                'direct_permission_codes' => $directPerms,
                'role_staff_types' => $normalizedRoleStaffTypes,
                'scope_level' => $this->scope_level ?? 'self',
                'scope_unit_id' => $this->scope_unit_id,
                'data_domain' => $this->data_domain ?? 'all',
                'allowed_staff_types' => $this->allowed_staff_types,
            ];
        });
    }

    public static function current(?Request $request = null): ?self
    {
        $request ??= request();
        if ($request && $request->attributes->has('auth_user')) {
            $attr = $request->attributes->get('auth_user');
            if ($attr instanceof self) {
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

        if ($user) {
            $user->hydratedAuthPayload();
            if ($request) {
                $request->attributes->set('auth_user', $user);
            }
        }

        return $user;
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
            return $this->roles->contains('role_code', $roleCode);
        }

        return in_array($roleCode, $this->hydratedAuthPayload()['role_codes'], true);
    }

    public function rolePermissionCodes(): array
    {
        if ($this->relationLoaded('roles') && $this->roles->every(fn ($role): bool => $role->relationLoaded('permissions'))) {
            $perms = [];
            foreach ($this->roles as $role) {
                $rolePerms = $role->permissions->pluck('permission_code')->all();
                $perms = array_merge($perms, $rolePerms);
            }

            return array_values(array_unique($perms));
        }

        return $this->hydratedAuthPayload()['role_permission_codes'];
    }

    public function directPermissionCodes(): array
    {
        if ($this->relationLoaded('directPermissions')) {
            return $this->directPermissions->pluck('permission_code')->unique()->values()->all();
        }

        return $this->hydratedAuthPayload()['direct_permission_codes'];
    }

    public function effectivePermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return StaffConstants::ALL_PERMISSIONS;
        }

        return array_values(array_unique(array_merge(
            $this->rolePermissionCodes(),
            $this->directPermissionCodes()
        )));
    }

    public function hasPermission(string $permissionCode): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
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

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('SUPER_ADMIN');
    }

    public function isUniversityAdmin(): bool
    {
        if ($this->scope_level !== 'university') {
            return false;
        }

        foreach (self::UNIVERSITY_ADMIN_ROLES as $code) {
            if ($this->hasRole($code)) {
                return true;
            }
        }

        return false;
    }

    public function isFacultyAdmin(): bool
    {
        return $this->scope_level === 'faculty' || $this->hasRole('FACULTY_ADMIN') || $this->hasRole('COLLEGE_DATA_ENTRY');
    }

    public function isDeptAdmin(): bool
    {
        return $this->scope_level === 'department';
    }

    public function isSelfOnly(): bool
    {
        if ($this->isSuperAdmin() || $this->isUniversityAdmin() || $this->isFacultyAdmin() || $this->isDeptAdmin()) {
            return false;
        }

        if ($this->scope_level === 'university') {
            return false;
        }

        // الأدوار القيادية والرقابية الجامعية أو أي دور قياسي غير EMPLOYEE_SELF لا يُعد حساب خدمة ذاتية
        $roleCodes = $this->relationLoaded('roles')
            ? $this->roles->pluck('role_code')->all()
            : $this->hydratedAuthPayload()['role_codes'];
        if (! empty($roleCodes) && ! $this->hasRole('EMPLOYEE_SELF')) {
            return false;
        }

        return $this->scope_level === 'self' || $this->hasRole('EMPLOYEE_SELF');
    }

    public static function verifyPasswordHash(string $plain, ?string $hash): bool
    {
        if (! $hash) {
            return false;
        }

        if (str_starts_with($hash, '$2y$') || str_starts_with($hash, '$2a$') || str_starts_with($hash, '$2b$')) {
            return Hash::driver('bcrypt')->check($plain, $hash);
        }

        return Hash::check($plain, $hash);
    }

    /**
     * فرض سياسة الجلسة الواحدة النشطة على حسابات الإدارة والمسؤولين (خارج الخدمة الذاتية فقط).
     */
    public function enforcesSingleActiveSession(): bool
    {
        return ! $this->isSelfOnly();
    }

    /**
     * التحقق مما إذا كان المستخدم يملك صلاحيات إضافية تتجاوز نطاق بوابة الخدمة الذاتية الافتراضية.
     */
    public function hasElevatedPermissions(): bool
    {
        if (! $this->isSelfOnly()) {
            return true;
        }

        $selfDefaultCodes = StaffConstants::ROLE_DEFAULT_PERMISSIONS['EMPLOYEE_SELF'] ?? [];
        foreach ($this->effectivePermissions() as $code) {
            if (! in_array($code, $selfDefaultCodes, true)) {
                return true;
            }
        }

        $directCodes = $this->directPermissionCodes();

        return in_array('employees.view', $directCodes, true)
            || in_array('archive.view', $directCodes, true);
    }

    public function canAccessEmployeesDirectory(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->hasPermission('employees.view')) {
            return false;
        }

        return ! $this->isSelfOnly() || $this->hasElevatedPermissions();
    }

    public function canAccessArchiveDirectory(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->hasPermission('archive.view')) {
            return false;
        }

        return ! $this->isSelfOnly() || $this->hasElevatedPermissions();
    }

    /**
     * المسار الافتراضي لتوجيه المستخدم بناءً على صلاحياته ونمطه (الخدمة الذاتية أو لوحة المؤشرات أو الشاشات المتاحة).
     */
    public function defaultLandingRoute(): string
    {
        if ($this->isSelfOnly() && ! $this->hasPermission('dashboard.view')) {
            return route('dashboard');
        }

        if ($this->isSuperAdmin() || $this->hasPermission('dashboard.view')) {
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

        if ($this->hasPermission('change_requests.view') || $this->hasPermission('change_requests.create') || $this->hasPermission('change_requests.approve')) {
            return route('change_requests.index');
        }

        if ($this->hasPermission('master_data.view')) {
            return route('master_data.index');
        }

        if ($this->hasPermission('users.view') || $this->hasPermission('roles.view')) {
            return route('users.index');
        }

        if ($this->hasPermission('audit_logs.view')) {
            return route('audit_logs.index');
        }

        return $this->employee_id ? route('profile.self') : route('account.show');
    }

    /**
     * قائمة معرفات الوحدات التنظيمية المصرح بها للمستخدم (null تعني كامل الجامعة).
     */
    public function accessibleUnitIds(): ?array
    {
        if ($this->isSuperAdmin() || $this->isUniversityAdmin() || $this->scope_level === 'university') {
            return null;
        }

        if ($this->cachedAccessibleUnitIds !== null) {
            return $this->cachedAccessibleUnitIds;
        }

        if ($this->isSelfOnly() || empty($this->scope_unit_id)) {
            return $this->cachedAccessibleUnitIds = [];
        }

        if ($this->isFacultyAdmin() || $this->isDeptAdmin()) {
            $childrenByParent = ReferenceCacheService::orgChildrenMap();

            $ids = [];
            $queue = [$this->scope_unit_id];
            while (! empty($queue)) {
                $currentId = array_shift($queue);
                if (in_array($currentId, $ids, true)) {
                    continue;
                }
                $ids[] = $currentId;
                foreach ($childrenByParent[$currentId] ?? [] as $childId) {
                    $queue[] = $childId;
                }
            }

            return $this->cachedAccessibleUnitIds = $ids;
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
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! empty($this->employee_id) && $this->employee_id === $employee->employee_id) {
            return true;
        }

        if (! $this->matchesDataDomain($employee)) {
            return false;
        }

        if ($this->isUniversityAdmin() || $this->scope_level === 'university') {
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
            $assignments = $employee->unitAssignments;
            $activeAssignments = $assignments->whereNull('end_date');
            if ($activeAssignments->isNotEmpty()) {
                return $activeAssignments->contains(
                    fn ($assignment): bool => in_array($assignment->organizational_unit_id, $allowedUnits, true)
                );
            }

            $latest = $employee->relationLoaded('latestUnitAssignment')
                ? $employee->latestUnitAssignment
                : $assignments->sortByDesc('start_date')->first();

            return $latest !== null && in_array($latest->organizational_unit_id, $allowedUnits, true);
        }

        $activeUnitIds = $employee->unitAssignments()->whereNull('end_date')->pluck('organizational_unit_id')->all();
        if (! empty($activeUnitIds)) {
            return ! empty(array_intersect($activeUnitIds, $allowedUnits));
        }

        $latest = $employee->relationLoaded('latestUnitAssignment')
            ? $employee->latestUnitAssignment
            : $employee->latestUnitAssignment()->first();

        return $latest !== null && in_array($latest->organizational_unit_id, $allowedUnits, true);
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
     * التحقق من أهلية المستخدم لإصدار رمز API بصلاحية الكتابة (ممنوع على الحسابات الذاتية self).
     */
    public function canIssueWriteToken(): bool
    {
        if ($this->isSelfOnly()) {
            return false;
        }

        return $this->isSuperAdmin()
            || $this->hasPermission('employees.create|employees.update')
            || $this->hasPermission('change_requests.create')
            || $this->hasPermission('decisions.create|decisions.update')
            || $this->hasPermission('archive.create|archive.update');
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

        if (is_array($this->allowed_staff_types) && ! empty($this->allowed_staff_types)) {
            return StaffConstants::normalizeStaffTypes($this->allowed_staff_types);
        }

        if (! empty($this->data_domain) && ! in_array($this->data_domain, ['all', 'legal'], true)) {
            return StaffConstants::normalizeStaffTypes(null, $this->data_domain);
        }

        if ($this->relationLoaded('roles')) {
            if ($this->roles->isNotEmpty()) {
                $combined = [];
                foreach ($this->roles as $role) {
                    $rTypes = $role->effectiveStaffTypes();
                    if (in_array('all', $rTypes, true)) {
                        return ['all'];
                    }
                    $combined = array_merge($combined, $rTypes);
                }
                if (! empty($combined)) {
                    return StaffConstants::normalizeStaffTypes($combined);
                }
            }

            return ['all'];
        }

        $cachedRoleStaffTypes = $this->hydratedAuthPayload()['role_staff_types'];
        if (! empty($cachedRoleStaffTypes)) {
            return $cachedRoleStaffTypes;
        }

        return ['all'];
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
        if (is_array($this->allowed_staff_types) && ! empty($this->allowed_staff_types)) {
            return $this->staff_types_label;
        }

        return StaffConstants::DATA_DOMAINS[$this->data_domain ?? 'all'] ?? ($this->data_domain ?? 'all');
    }

    public function canAccessStaffType(string $staffType, ?string $hourlyClassification = null, bool $isRetired = false): bool
    {
        if ($this->isSuperAdmin() || $this->hasAllStaffTypes()) {
            return true;
        }

        $types = $this->effectiveStaffTypes();
        if ($isRetired) {
            return in_array('retired', $types, true);
        }

        return match ($staffType) {
            'academic' => in_array('academic', $types, true),
            'administrative', 'hourly' => in_array('administrative', $types, true),
            'dual' => in_array('academic', $types, true) && in_array('administrative', $types, true),
            default => false,
        };
    }

    public function matchesDataDomain(Employee $employee): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $domain = $this->data_domain ?? 'all';
        if ($domain === 'self') {
            return ! empty($this->employee_id) && $this->employee_id === $employee->employee_id;
        }
        if ($domain === 'dispatched') {
            if ($employee->relationLoaded('qualifications')) {
                return $employee->qualifications->contains(
                    fn ($qualification): bool => $qualification->dispatch_decision_id !== null
                );
            }

            return $employee->qualifications()->whereNotNull('dispatch_decision_id')->exists();
        }
        if ($domain === 'contractor' && empty($this->allowed_staff_types)) {
            return $employee->isHourly();
        }

        $types = $this->effectiveStaffTypes();
        if (in_array('all', $types, true)) {
            return true;
        }
        if (empty($types)) {
            return ! empty($this->employee_id) && $this->employee_id === $employee->employee_id;
        }

        $isRetired = $employee->isRetired();

        if (in_array('retired', $types, true) && $isRetired) {
            return true;
        }

        if ($isRetired) {
            return false;
        }

        if (in_array('academic', $types, true) && $employee->isAcademic()) {
            return true;
        }

        if (in_array('administrative', $types, true) && ($employee->isAdministrative() || $employee->isHourly())) {
            return true;
        }

        return false;
    }
}
