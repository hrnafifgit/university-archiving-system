<?php

namespace App\Support;

use App\Models\AppUser;
use App\Services\StatisticsService;

/**
 * سياق الأمان والنطاق الموحّد للوحة المؤشرات الرئيسية.
 * يحدد الشاشات المصرح بعرض إحصائياتها والقيود المكانية والفئوية مرة واحدة لكل طلب.
 */
final class DashboardContext
{
    /**
     * @param  ?list<string>  $scopeUnitIds
     * @param  ?list<string>  $effectiveUnitIds
     * @param  list<string>  $allowedStaffTypes
     * @param  list<string>  $normalizedStaffTypes
     * @param  array<string, bool>  $permissions
     * @param  list<string>  $activeModules
     */
    public function __construct(
        public readonly ?AppUser $user,
        public readonly bool $showSelfPortal,
        public readonly bool $canViewDashboard,
        public readonly ?array $scopeUnitIds,
        public readonly ?string $collegeId,
        public readonly ?array $effectiveUnitIds,
        public readonly array $allowedStaffTypes,
        public readonly string $dataDomain,
        public readonly array $normalizedStaffTypes,
        public readonly bool $canViewConfidentialDocuments,
        public readonly bool $isUniversityUnrestricted,
        public readonly array $permissions,
        public readonly array $activeModules,
        public readonly string $spatialLabel,
        public readonly string $categoryLabel,
        public readonly ?string $selfEmployeeId = null,
    ) {}

    public static function fromUser(?AppUser $user, ?string $requestedCollegeId = null): self
    {
        $isSelf = $user ? $user->isSelfOnly() : false;
        $hasDashboardView = $user && ($user->isSuperAdmin() || $user->hasPermission('dashboard.view'));
        $showSelfPortal = false;
        $selfEmployeeId = $isSelf && ! empty($user?->employee_id) ? (string) $user->employee_id : null;

        $scopeUnitIds = $user?->accessibleUnitIds();
        $collegeId = $requestedCollegeId !== null && $requestedCollegeId !== '' && $requestedCollegeId !== 'all'
            ? $requestedCollegeId
            : null;
        if ($collegeId !== null && $scopeUnitIds !== null && ! in_array($collegeId, $scopeUnitIds, true)) {
            $collegeId = null;
        }

        $allowedStaffTypes = $isSelf ? ['all'] : ($user ? $user->effectiveStaffTypes() : ['all']);
        $dataDomain = $isSelf ? 'all' : (($user && ! $user->isSuperAdmin()) ? ($user->data_domain ?? 'all') : 'all');
        $normalizedStaffTypes = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);

        $effectiveUnitIds = $scopeUnitIds;
        if ($user && ! $isSelf) {
            $effectiveUnitIds = app(StatisticsService::class)->resolveUnitFilter($collegeId, $scopeUnitIds);
        }

        $isSuper = $user ? $user->isSuperAdmin() : false;
        $canEmployees = (bool) ($user && ($isSuper || $user->hasPermission('employees.view')));
        $canArchive = (bool) ($user && ($isSuper || $user->hasPermission('archive.view')));
        $canDecisions = (bool) ($user && ($isSuper || $user->hasPermission('decisions.view')));
        $canChangeRequests = (bool) ($user && ($isSuper || $user->hasPermission('change_requests.view')));
        $canUsers = (bool) ($user && ($isSuper || $user->hasPermission('users.view')));
        $canRoles = (bool) ($user && ($isSuper || $user->hasPermission('roles.view')));
        $canMasterData = (bool) ($user && ($isSuper || ($user->isUniversityScoped() && $user->hasPermission('master_data.view'))));
        $canAuditLogs = (bool) ($user && ($isSuper || $user->hasPermission('audit_logs.view')));
        $canReports = (bool) ($user && ($isSuper || $user->hasPermission('reports.view')));

        $permissions = [
            'employees' => $canEmployees,
            'archive' => $canArchive,
            'decisions' => $canDecisions,
            'change_requests' => $canChangeRequests,
            'users' => $canUsers,
            'roles' => $canRoles,
            'users_roles' => $canUsers || $canRoles,
            'master_data' => $canMasterData,
            'audit_logs' => $canAuditLogs,
            'reports' => $canReports,
        ];

        $activeModules = [];
        if (! $showSelfPortal && $hasDashboardView) {
            if ($canEmployees) {
                $activeModules[] = 'employees';
            } elseif ($canReports) {
                // التقارير تمنح نظرة إجمالية للمؤشرات فقط عند عدم وجود صلاحية الكادر المستقلة لتجنب التكرار
                $activeModules[] = 'reports';
            }
            if ($canArchive) {
                $activeModules[] = 'archive';
            }
            if ($canDecisions) {
                $activeModules[] = 'decisions';
            }
            if ($canChangeRequests) {
                $activeModules[] = 'change_requests';
            }
            if ($canUsers || $canRoles) {
                $activeModules[] = 'users_roles';
            }
            if ($canMasterData) {
                $activeModules[] = 'master_data';
            }
            if ($canAuditLogs) {
                $activeModules[] = 'audit_logs';
            }
        }

        $spatialLabel = $user?->scopeUnit?->unit_name_ar
            ?? (StaffConstants::SCOPE_LEVELS[$user?->resolveAnchoredScopeLevel() ?? 'university'] ?? 'الجامعة ككل');
        $categoryLabel = $user ? $user->staff_types_label : 'الكل';

        return new self(
            user: $user,
            showSelfPortal: $showSelfPortal,
            canViewDashboard: (bool) $hasDashboardView,
            scopeUnitIds: $scopeUnitIds,
            collegeId: $collegeId,
            effectiveUnitIds: $effectiveUnitIds,
            allowedStaffTypes: $allowedStaffTypes,
            dataDomain: $dataDomain,
            normalizedStaffTypes: $normalizedStaffTypes,
            canViewConfidentialDocuments: (bool) ($user?->canViewConfidentialDocuments() ?? false),
            isUniversityUnrestricted: (bool) ($user?->hasGlobalUnrestrictedAccess() ?? false),
            permissions: $permissions,
            activeModules: $activeModules,
            spatialLabel: $spatialLabel,
            categoryLabel: $categoryLabel,
            selfEmployeeId: $selfEmployeeId,
        );
    }

    public function can(string $key): bool
    {
        return (bool) ($this->permissions[$key] ?? false);
    }

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->activeModules, true);
    }

    public function moduleCount(): int
    {
        return count($this->activeModules);
    }

    public function scopeSignature(string $module = 'global', bool $userSpecific = false): string
    {
        return md5(json_encode([
            'module' => $module,
            'college_id' => $this->collegeId,
            'unit_ids' => $this->effectiveUnitIds,
            'staff_types' => $this->normalizedStaffTypes,
            'data_domain' => $this->dataDomain,
            'confidential' => $this->canViewConfidentialDocuments,
            'unrestricted' => $this->isUniversityUnrestricted,
            'employee_id' => $this->user?->employee_id,
            'is_self' => (bool) ($this->user?->isSelfOnly() ?? false),
            'self_employee_id' => $this->selfEmployeeId,
            'user_id' => $userSpecific ? $this->user?->user_id : null,
            'perms' => $userSpecific ? $this->permissions : null,
        ]));
    }
}
