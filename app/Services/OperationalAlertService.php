<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use Illuminate\Support\Facades\Cache;

/**
 * خدمة التنبيهات التشغيلية الذكية المرتبطة بصلاحيات ونطاق المستخدم.
 */
class OperationalAlertService
{
    public const CACHE_KEY = 'uas_operational_alerts_snapshot_v3';

    /**
     * فحص مصادر النظام وحفظ لقطة التنبيهات التشغيلية في الذاكرة المؤقتة.
     *
     * @return array{scanned_at: string, items: array<int, array<string, mixed>>}
     */
    public function scanAndCache(bool $force = false): array
    {
        if ($force) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function (): array {
            $items = [];
            $today = now()->startOfDay();
            $threshold = now()->addDays(30)->endOfDay();

            // 1. طلبات التعديل والاعتماد المفتوحة أولاً لأنها مهام تنفيذية مباشرة بانتظار صاحب الدور الحالي
            $approverCandidates = WorkflowService::activeApproverCandidates();
            $pendingRequests = ChangeRequest::with([
                'employee.currentUnitAssignment.organizationalUnit',
                'employee.latestUnitAssignment.organizationalUnit',
                'employee.unitAssignments',
                'employee.academicStaff',
                'employee.administrativeStaff',
                'employee.hourlyContractor',
                'employee.employmentRecords.employmentStatus',
                'employee.payrollRecords.payrollStatus',
                'employee.qualifications:qualification_id,employee_id,dispatch_decision_id',
                'requestedBy.employee',
                'requestedBy.roles.permissions',
                'requestedBy.directPermissions',
                'requestedBy.scopeUnit',
                'approvals',
            ])
                ->whereIn('status', ['pending', 'in_review'])
                ->orderByDesc('submitted_at')
                ->limit(60)
                ->get();

            $overdueCutoff = now()->subHours(48);
            foreach ($pendingRequests as $cr) {
                $emp = $cr->employee;
                if (! $emp) {
                    continue;
                }

                $unit = $emp->current_unit;
                $unitIds = array_values(array_filter([
                    $unit?->organizational_unit_id,
                    $unit?->parent_unit_id,
                ]));
                $isOverdue = $cr->submitted_at && $cr->submitted_at->lt($overdueCutoff);
                $currentStage = WorkflowService::currentStage($cr, $approverCandidates);
                $stageLabel = $currentStage ? WorkflowService::levelLabel($currentStage, $cr->competent_authority) : 'مكتمل';
                $senderName = $cr->requestedBy?->display_name ?? $cr->requestedBy?->username ?? 'غير محدد';
                $senderUnit = $cr->requestedBy?->scopeUnit?->unit_name_ar ?? $unit?->unit_name_ar;
                $senderSummary = $senderUnit ? "{$senderName} ({$senderUnit})" : $senderName;

                $items[] = [
                    'alert_key' => 'change_req_'.$cr->request_id.'_'.($currentStage ?? 'done'),
                    'category' => 'change_request',
                    'severity' => $isOverdue ? 'warning' : 'info',
                    'title' => $isOverdue
                        ? "طلب متأخر بانتظار {$stageLabel} (#{$cr->reference_code})"
                        : "طلب بانتظار {$stageLabel} (#{$cr->reference_code})",
                    'summary' => "{$emp->full_name_ar} — {$cr->category_label} • المرسل: {$senderSummary}",
                    'url' => route('change_requests.index', ['queue' => 'my_turn'], false),
                    'employee_id' => $emp->employee_id,
                    'unit_ids' => $unitIds,
                    'current_stage' => $currentStage,
                    'competent_authority' => $cr->competent_authority,
                    'requested_by_user_id' => $cr->requested_by_user_id,
                    'required_any_permission' => ['change_requests.approve'],
                    'allow_employee_self' => false,
                ];
            }

            // 2. عقود المتعاقدين المنتهية أو القريبة من الانتهاء خلال 30 يوماً (من مصدر الحقيقة contractor_contracts)
            $expiringContracts = ContractorContract::with([
                'employee.currentUnitAssignment.organizationalUnit',
                'employee.latestUnitAssignment.organizationalUnit',
                'employee.academicStaff',
                'employee.administrativeStaff',
                'employee.hourlyContractor',
                'employee.employmentRecords.employmentStatus',
                'employee.payrollRecords.payrollStatus',
            ])
                ->whereNotNull('contract_end_date')
                ->whereDate('contract_end_date', '<=', $threshold->toDateString())
                ->whereHas('employee', fn ($q) => $q->where('is_active_record', true))
                ->whereNotExists(function ($sub) use ($today) {
                    $sub->selectRaw('1')
                        ->from('contractor_contracts as newer')
                        ->whereColumn('newer.employee_id', 'contractor_contracts.employee_id')
                        ->whereColumn('newer.contract_id', '!=', 'contractor_contracts.contract_id')
                        ->where(function ($dateCond) use ($today) {
                            $dateCond->whereNull('newer.contract_end_date')
                                ->orWhereDate('newer.contract_end_date', '>=', $today->toDateString());
                        })
                        ->where(function ($orderCond) {
                            $orderCond->whereColumn('newer.contract_start_date', '>', 'contractor_contracts.contract_start_date')
                                ->orWhere(function ($tie) {
                                    $tie->whereColumn('newer.contract_start_date', '=', 'contractor_contracts.contract_start_date')
                                        ->where(function ($endTie) {
                                            $endTie->whereNull('newer.contract_end_date')
                                                ->orWhereColumn('newer.contract_end_date', '>', 'contractor_contracts.contract_end_date');
                                        });
                                });
                        });
                })
                ->orderByRaw('CASE WHEN contract_end_date >= ? THEN 0 ELSE 1 END ASC', [$today->toDateString()])
                ->orderByRaw('CASE WHEN contract_end_date >= ? THEN contract_end_date END ASC', [$today->toDateString()])
                ->orderByDesc('contract_end_date')
                ->limit(40)
                ->get();

            foreach ($expiringContracts as $contract) {
                $emp = $contract->employee;
                if (! $emp || ! $contract->contract_end_date) {
                    continue;
                }

                $unit = $emp->current_unit;
                $unitIds = array_values(array_filter([
                    $unit?->organizational_unit_id,
                    $unit?->parent_unit_id,
                ]));

                $isExpired = $contract->contract_end_date->lt($today);
                $daysDiff = (int) $today->diffInDays($contract->contract_end_date->copy()->startOfDay(), false);

                $items[] = [
                    'alert_key' => 'hourly_contract_'.$emp->employee_id.'_'.$contract->contract_end_date->format('Ymd'),
                    'category' => 'hourly_contract',
                    'severity' => $isExpired ? 'danger' : 'warning',
                    'title' => $isExpired
                        ? "عقد ساعات منتهٍ: {$emp->full_name_ar}"
                        : "عقد ساعات ينتهي قريباً: {$emp->full_name_ar}",
                    'summary' => $isExpired
                        ? 'انتهى بتاريخ '.$contract->contract_end_date->format('Y-m-d')
                        : "متبقٍ {$daysDiff} يوماً (ينتهي {$contract->contract_end_date->format('Y-m-d')})",
                    'url' => route('employees.show', $emp->employee_id, false),
                    'employee_id' => $emp->employee_id,
                    'unit_ids' => $unitIds,
                    'eligible_domains' => $this->eligibleDomainsForEmployee($emp),
                    'required_any_permission' => ['employees.view', 'employees.update'],
                    'allow_employee_self' => true,
                ];
            }

            // 1ب. القرارات الإدارية السارية المنتهية أو القريبة من الانتهاء (إيفاد / تفرغ / إجازة)
            $expiringDecisions = EmployeeDecision::with([
                'type',
                'employees.currentUnitAssignment.organizationalUnit',
                'employees.latestUnitAssignment.organizationalUnit',
                'employees.academicStaff',
                'employees.administrativeStaff',
                'employees.hourlyContractor',
                'employees.employmentRecords.employmentStatus',
                'employees.payrollRecords.payrollStatus',
            ])
                ->where('is_valid', true)
                ->whereNotNull('effective_end_date')
                ->whereDate('effective_end_date', '<=', $threshold->toDateString())
                ->whereHas('employees', fn ($eq) => $eq->where('is_active_record', true))
                ->orderByRaw('CASE WHEN effective_end_date >= ? THEN 0 ELSE 1 END ASC', [$today->toDateString()])
                ->orderByRaw('CASE WHEN effective_end_date >= ? THEN effective_end_date END ASC', [$today->toDateString()])
                ->orderByDesc('effective_end_date')
                ->limit(40)
                ->get();

            foreach ($expiringDecisions as $dec) {
                $emp = $dec->employees->firstWhere('pivot.is_primary', true) ?? $dec->employees->first();
                if (! $emp || ! $dec->effective_end_date) {
                    continue;
                }

                $unit = $emp->current_unit;
                $unitIds = array_values(array_filter([
                    $unit?->organizational_unit_id,
                    $unit?->parent_unit_id,
                ]));

                $isExpired = $dec->effective_end_date->lt($today);
                $daysDiff = (int) $today->diffInDays($dec->effective_end_date->copy()->startOfDay(), false);
                $typeLabel = $dec->type?->type_name_ar ?? 'قرار إداري';
                $decNum = $dec->decision_number ?: 'بدون رقم';

                $items[] = [
                    'alert_key' => 'decision_end_'.$dec->decision_id.'_'.$dec->effective_end_date->format('Ymd'),
                    'category' => 'decision_expiry',
                    'severity' => $isExpired ? 'danger' : 'warning',
                    'title' => $isExpired
                        ? "{$typeLabel} منتهي المدة ({$decNum}): {$emp->full_name_ar}"
                        : "{$typeLabel} يقترب من الانتهاء ({$decNum}): {$emp->full_name_ar}",
                    'summary' => $isExpired
                        ? 'انتهت مدته بتاريخ '.$dec->effective_end_date->format('Y-m-d').' ويستوجب التجديد أو الإغلاق'
                        : "متبقٍ {$daysDiff} يوماً (ينتهي {$dec->effective_end_date->format('Y-m-d')})",
                    'url' => route('decisions.index', ['search' => $dec->decision_number ?: $emp->employee_number], false),
                    'employee_id' => $emp->employee_id,
                    'unit_ids' => $unitIds,
                    'eligible_domains' => $this->eligibleDomainsForEmployee($emp),
                    'required_any_permission' => ['decisions.view', 'decisions.update', 'employees.update'],
                    'allow_employee_self' => true,
                ];
            }

            // 3. ملخص الكوادر النشطين دون كشف راتب للشهر الحالي
            $currentMonth = now()->format('Y-m');
            $missingPayrollCount = Employee::where('is_active_record', true)
                ->whereDoesntHave('hourlyContractor')
                ->whereDoesntHave('payrollRecords', fn ($q) => $q->where('payroll_month', $currentMonth))
                ->count();

            if ($missingPayrollCount > 0) {
                $items[] = [
                    'alert_key' => 'missing_payroll_'.$currentMonth,
                    'category' => 'payroll',
                    'severity' => 'info',
                    'title' => "كشوف راتب غير مكتملة لشهر {$currentMonth}",
                    'summary' => "يوجد {$missingPayrollCount} كادر نشط لم يُسجّل لهم كشف راتب للشهر الحالي.",
                    'url' => route('employees.index', [], false),
                    'employee_id' => null,
                    'unit_ids' => null,
                    'required_any_permission' => ['employees.view', 'employees.update'],
                    'allow_employee_self' => false,
                ];
            }

            // 4. حالة النسخ الاحتياطي وسلامة الأرشيف (للإدارة العليا)
            $backupHealth = app(BackupIntegrityService::class)->latestHealthSnapshot();
            if ($backupHealth['needs_backup']) {
                $items[] = [
                    'alert_key' => 'backup_due_'.now()->format('Ymd'),
                    'category' => 'backup',
                    'severity' => 'warning',
                    'title' => 'تذكير النسخ الاحتياطي الدوري',
                    'summary' => $backupHealth['backup_message'],
                    'url' => route('maintenance.backups.index', [], false),
                    'employee_id' => null,
                    'unit_ids' => null,
                    'required_any_permission' => ['audit_logs.view'],
                    'allow_employee_self' => false,
                ];
            }

            if ($backupHealth['integrity_issues_count'] > 0) {
                $items[] = [
                    'alert_key' => 'archive_integrity_'.($backupHealth['integrity_checked_at'] ?? now()->format('Ymd')),
                    'category' => 'integrity',
                    'severity' => 'danger',
                    'title' => 'رصد ملاحظات في فحص سلامة الأرشيف',
                    'summary' => "يوجد {$backupHealth['integrity_issues_count']} ملف مفقود أو ببصمة غير متطابقة في آخر فحص.",
                    'url' => route('maintenance.backups.index', [], false),
                    'employee_id' => null,
                    'unit_ids' => null,
                    'required_any_permission' => ['audit_logs.view'],
                    'allow_employee_self' => false,
                ];
            }

            return [
                'scanned_at' => now()->toDateTimeString(),
                'items' => $items,
            ];
        });
    }

    /**
     * ترشيح التنبيهات التي يحق للمستخدم الحالي الاطلاع عليها مع استبعاد المُتجاهَلة.
     *
     * @return array{alerts: array<int, array<string, mixed>>, unread_count: int, dismissed_count: int, scanned_at: string}
     */
    public function alertsForUser(?AppUser $user, int $limit = 20): array
    {
        if (! $user) {
            return [
                'alerts' => [],
                'unread_count' => 0,
                'dismissed_count' => 0,
                'scanned_at' => now()->toDateTimeString(),
            ];
        }

        $snapshot = $this->scanAndCache();
        $unitIds = $user->accessibleUnitIds();
        $isGlobalPrivileged = $user->isSuperAdmin() || $user->isUniversityAdmin() || $unitIds === null;
        $accessibleUnitIds = $isGlobalPrivileged ? [] : $unitIds;
        $dismissed = $this->getDismissedKeys($user->user_id);

        $visible = [];
        $hiddenDismissedCount = 0;

        foreach ($snapshot['items'] as $item) {
            if (! $this->userCanSeeAlert($user, $item, $isGlobalPrivileged, $accessibleUnitIds)) {
                continue;
            }

            if (isset($dismissed[$item['alert_key']])) {
                $hiddenDismissedCount++;

                continue;
            }

            $visible[] = $item;
        }

        return [
            'alerts' => array_slice($visible, 0, max(1, $limit)),
            'unread_count' => count($visible),
            'dismissed_count' => $hiddenDismissedCount,
            'scanned_at' => $snapshot['scanned_at'],
        ];
    }

    public function dismissForUser(AppUser $user, string $alertKey): void
    {
        $dismissed = $this->getDismissedKeys($user->user_id);
        $current = $this->alertsForUser($user);

        if ($alertKey === '__all__') {
            foreach ($current['alerts'] as $item) {
                $dismissed[$item['alert_key']] = now()->toIso8601String();
            }
        } else {
            $validKeys = array_column($current['alerts'], 'alert_key');
            if (! in_array($alertKey, $validKeys, true)) {
                return;
            }
            $dismissed[$alertKey] = now()->toIso8601String();
        }

        if (count($dismissed) > 500) {
            $dismissed = array_slice($dismissed, -500, 500, true);
        }

        $this->saveDismissedKeys($user->user_id, $dismissed);
    }

    public function resetDismissedForUser(AppUser $user): void
    {
        $path = $this->dismissedFilePath($user->user_id);
        if (file_exists($path)) {
            @unlink($path);
        }
    }

    public static function clearSnapshotCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function userCanSeeAlert(
        AppUser $user,
        array $item,
        bool $isGlobalPrivileged,
        array $accessibleUnitIds
    ): bool {
        if (($item['category'] ?? null) === 'change_request') {
            return $this->userCanSeeChangeRequestAlert($user, $item, $accessibleUnitIds);
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isSelfOnly()) {
            return ! empty($item['allow_employee_self'])
                && $user->employee_id
                && ($item['employee_id'] ?? null) === $user->employee_id;
        }

        // التحقق من الصلاحية المطلوبة
        $allowedByPerm = false;
        foreach ($item['required_any_permission'] ?? [] as $perm) {
            if ($user->hasPermission($perm)) {
                $allowedByPerm = true;
                break;
            }
        }

        if (! $allowedByPerm) {
            return ! empty($item['allow_employee_self'])
                && $user->employee_id
                && ($item['employee_id'] ?? null) === $user->employee_id;
        }

        // إذا كان للمستخدم مجال بيانات مقيد (أكاديمي / إداري / متقاعدين)، نتحقق من تطابق تنبيه الكادر مع الفئات الفعلية
        if (! $user->hasUnrestrictedDomain() && ! empty($item['eligible_domains'])) {
            $allowedDomains = $user->effectiveStaffTypes();
            if (! empty($user->data_domain) && in_array($user->data_domain, ['contractor', 'academic_and_contractor', 'dispatched'], true) && empty($user->allowed_staff_types)) {
                $allowedDomains = [$user->data_domain];
            }
            if (count(array_intersect($allowedDomains, $item['eligible_domains'])) === 0) {
                return false;
            }
        }

        // التنبيهات الشاملة على مستوى النظام أو كشوف الرواتب لا تظهر إلا للإدارات الجامعية أو مدراء المستخدمين
        if ($item['unit_ids'] === null) {
            return $isGlobalPrivileged || $user->hasPermission('users.view|audit_logs.view');
        }

        if ($isGlobalPrivileged) {
            return true;
        }

        if ($user->employee_id && ($item['employee_id'] ?? null) === $user->employee_id) {
            return true;
        }

        return count(array_intersect($item['unit_ids'], $accessibleUnitIds)) > 0;
    }

    /**
     * توجيه تنبيهات طلبات الاعتماد والتعديل حصراً للمسؤول عن المرحلة الحالية فقط.
     */
    private function userCanSeeChangeRequestAlert(
        AppUser $user,
        array $item,
        array $accessibleUnitIds
    ): bool {
        if ($user->isSelfOnly()) {
            return false;
        }

        $actingLevel = WorkflowService::actingApprovalLevel($user);
        if (! $actingLevel || $actingLevel !== ($item['current_stage'] ?? null)) {
            return false;
        }

        if (! $user->isSuperAdmin() && ($item['requested_by_user_id'] ?? null) === $user->user_id) {
            return false;
        }

        $authority = $item['competent_authority'] ?? null;
        if (! $user->isSuperAdmin() && $authority) {
            if ($authority === 'system_admin') {
                return false;
            }
            if ($user->hasRole('HR_MANAGER') && $authority !== 'hr') {
                return false;
            }
            if ($user->hasRole('ACADEMIC_AFFAIRS_MANAGER') && $authority !== 'academic_affairs') {
                return false;
            }
            if ($user->hasRole('LEGAL_AFFAIRS') && $authority !== 'legal_affairs') {
                return false;
            }
        }

        if (! $user->hasUnrestrictedDomain() && ! empty($item['eligible_domains'])) {
            $allowedDomains = $user->effectiveStaffTypes();
            if (! empty($user->data_domain) && in_array($user->data_domain, ['contractor', 'academic_and_contractor', 'dispatched'], true) && empty($user->allowed_staff_types)) {
                $allowedDomains = [$user->data_domain];
            }
            if (count(array_intersect($allowedDomains, $item['eligible_domains'])) === 0) {
                return false;
            }
        }

        if (in_array($actingLevel, ['dept', 'faculty'], true)) {
            $itemUnits = is_array($item['unit_ids'] ?? null) ? $item['unit_ids'] : [];

            return count(array_intersect($itemUnits, $accessibleUnitIds)) > 0;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function eligibleDomainsForEmployee(Employee $emp): array
    {
        $domains = ['all', 'legal'];
        $primary = $emp->primaryCategory();

        if ($primary === 'academic') {
            $domains[] = 'academic';
            if ($emp->isHourly()) {
                $domains[] = 'contractor';
                $domains[] = 'academic_and_contractor';
            }
        } else {
            $domains[] = 'administrative';
            if ($emp->isHourly()) {
                $domains[] = 'contractor';
            }
        }

        return array_values(array_unique($domains));
    }

    /**
     * @return array<string, string>
     */
    private function getDismissedKeys(string $userId): array
    {
        $path = $this->dismissedFilePath($userId);
        if (! file_exists($path)) {
            return [];
        }

        $data = json_decode(file_get_contents($path) ?: '[]', true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, string>  $keys
     */
    private function saveDismissedKeys(string $userId, array $keys): void
    {
        $dir = storage_path('app/private/alerts');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents($this->dismissedFilePath($userId), json_encode($keys, JSON_UNESCAPED_UNICODE));
    }

    private function dismissedFilePath(string $userId): string
    {
        $safeId = preg_replace('/[^A-Za-z0-9\-_]/', '', $userId) ?: 'unknown';

        return storage_path('app/private/alerts/dismissed_'.$safeId.'.json');
    }
}
