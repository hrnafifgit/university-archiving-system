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
        'last_login_at',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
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

        $user = self::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->first();

        if ($user && $request) {
            $request->attributes->set('auth_user', $user);
        }

        return $user;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->employee?->full_name_ar ?: (string) $this->username;
    }

    public function hasRole(string $roleCode): bool
    {
        return $this->roles->contains('role_code', $roleCode);
    }

    public function rolePermissionCodes(): array
    {
        $perms = [];
        foreach ($this->roles as $role) {
            $rolePerms = $role->permissions->pluck('permission_code')->all();
            if (empty($rolePerms)) {
                $rolePerms = StaffConstants::defaultPermissionsForRole($role->role_code);
            }
            $perms = array_merge($perms, $rolePerms);
        }

        return array_values(array_unique($perms));
    }

    public function directPermissionCodes(): array
    {
        $direct = $this->relationLoaded('directPermissions')
            ? $this->directPermissions
            : $this->directPermissions()->get();

        return $direct->pluck('permission_code')->unique()->values()->all();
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

        // دعم التوافق مع الرموز القديمة أثناء الترحيل
        $aliases = StaffConstants::LEGACY_PERMISSION_ALIASES[$permissionCode] ?? null;
        if ($aliases) {
            foreach ($aliases as $mapped) {
                if (in_array($mapped, $effective, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isSuperAdmin(): bool
    {
        if ($this->hasRole('SUPER_ADMIN')) {
            return true;
        }

        // منع تحوّل أي دور محدود إلى مدير نظام لمجرد ضبط scope_level بالخطأ
        $nonSystemRoles = [
            'UNIVERSITY_LEADERSHIP',
            'FACULTY_ADMIN',
            'COLLEGE_DATA_ENTRY',
            'HR_MANAGER',
            'ACADEMIC_AFFAIRS_MANAGER',
            'ARCHIVE_OFFICER',
            'LEGAL_AFFAIRS',
            'EMPLOYEE_SELF',
        ];
        foreach ($nonSystemRoles as $code) {
            if ($this->hasRole($code)) {
                return false;
            }
        }

        return $this->scope_level === 'system';
    }

    public function isUniversityAdmin(): bool
    {
        // الأدوار التخصصية أو الرقابية على مستوى الجامعة لا تُعامل كأدمن جامعة مطلق الصلاحية
        $restrictedUniversityRoles = [
            'UNIVERSITY_LEADERSHIP',
            'ARCHIVE_OFFICER',
            'HR_MANAGER',
            'ACADEMIC_AFFAIRS_MANAGER',
            'LEGAL_AFFAIRS',
            'EMPLOYEE_SELF',
        ];
        foreach ($restrictedUniversityRoles as $code) {
            if ($this->hasRole($code)) {
                return false;
            }
        }

        return $this->scope_level === 'university';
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
        return $this->scope_level === 'self' || $this->hasRole('EMPLOYEE_SELF');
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

        $hasActiveUnits = $employee->unitAssignments()->whereNull('end_date')->exists();
        if ($hasActiveUnits) {
            if ($employee->unitAssignments()->whereNull('end_date')->whereIn('organizational_unit_id', $allowedUnits)->exists()) {
                return true;
            }
        } else {
            $latest = $employee->latestUnitAssignment()->first();
            if ($latest && in_array($latest->organizational_unit_id, $allowedUnits, true)) {
                return true;
            }
        }

        return false;
    }

    public function hasUnrestrictedDomain(): bool
    {
        return in_array($this->data_domain ?? 'all', ['all', 'legal'], true);
    }

    public function hasGlobalUnrestrictedAccess(): bool
    {
        return $this->isSuperAdmin() || ($this->isUniversityAdmin() && $this->hasUnrestrictedDomain());
    }

    /**
     * التحقق من صلاحية الاطلاع على الوثائق السرية في الأرشيف الرقمي.
     */
    public function canViewConfidentialDocuments(): bool
    {
        return $this->hasGlobalUnrestrictedAccess()
            || ($this->scope_level === 'university' && $this->hasUnrestrictedDomain() && $this->hasPermission('manage_archive'));
    }

    public function getDataDomainLabelAttribute(): string
    {
        return StaffConstants::DATA_DOMAINS[$this->data_domain ?? 'all'] ?? ($this->data_domain ?? 'all');
    }

    public function matchesDataDomain(Employee $employee): bool
    {
        $domain = $this->data_domain ?? 'all';
        if ($domain === 'all' || $domain === 'legal') {
            return true;
        }

        return match ($domain) {
            'self' => ! empty($this->employee_id) && $this->employee_id === $employee->employee_id,
            'academic' => $employee->isAcademic(),
            'administrative' => $employee->isAdministrative()
                || ($employee->isHourly() && in_array($employee->hourlyContractor?->job_classification, ['إداري', 'فني', 'administrative', 'technical'], true)),
            'contractor' => $employee->isHourly(),
            'academic_and_contractor' => $employee->isAcademic() || $employee->isHourly(),
            'dispatched' => $employee->qualifications()->whereNotNull('dispatch_decision_id')->exists(),
            default => true,
        };
    }
}
