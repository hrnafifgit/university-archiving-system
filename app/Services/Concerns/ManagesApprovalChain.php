<?php

namespace App\Services\Concerns;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApproval;
use App\Models\Employee;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\OperationalAlertService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait ManagesApprovalChain
{
    public static function allowedApprovalLevels(AppUser $user): array
    {
        if ($user->isSuperAdmin()) {
            return ['dept', 'faculty', 'university', 'system'];
        }

        if (! $user->hasPermission('change_requests.approve')) {
            return [];
        }

        $anchored = $user->resolveAnchoredScopeLevel();

        return match (true) {
            $user->isUniversityScoped() || $anchored === 'university' => ['dept', 'faculty', 'university'],
            in_array($anchored, ['department', 'unit'], true) || $user->isDeptAdmin() => ['dept'],
            $user->isUnitScoped() => ['dept', 'faculty'],
            default => [],
        };
    }

    /**
     * المستوى التنفيذي المباشر الذي يمثّله المستخدم في تسلسل الموافقات.
     */
    public static function actingApprovalLevel(AppUser $user): ?string
    {
        if ($user->isSuperAdmin()) {
            return 'system';
        }

        if (! $user->hasPermission('change_requests.approve')) {
            return null;
        }

        $anchored = $user->resolveAnchoredScopeLevel();

        return match (true) {
            $user->isUniversityScoped() || $anchored === 'university' => 'university',
            in_array($anchored, ['department', 'unit'], true) || $user->isDeptAdmin() => 'dept',
            $user->isUnitScoped() => 'faculty',
            default => null,
        };
    }

    public static function levelLabel(string $level, ?string $authority = null): string
    {
        if ($level === 'university' && $authority) {
            return match ($authority) {
                'hr' => 'الموارد البشرية',
                'academic_affairs' => 'الشؤون الأكاديمية',
                'archive' => 'الأرشيف الرقمي والوثائق',
                'legal_affairs' => 'الشؤون القانونية',
                default => self::LEVEL_LABELS_AR['university'],
            };
        }

        return self::LEVEL_LABELS_AR[$level] ?? $level;
    }

    public static function competentAuthorityError(AppUser $user, ChangeRequest $changeRequest): ?string
    {
        if ($user->isSuperAdmin() || empty($changeRequest->competent_authority)) {
            return null;
        }

        $authority = (string) $changeRequest->competent_authority;
        if ($authority === 'system_admin' && ($user->isUniversityScoped() || $user->scope_level === 'university' || $user->isUniversityAdmin())) {
            return 'هذا الطلب موجّه إلى إدارة النظام للاعتماد المباشر.';
        }

        $actingLevel = self::actingApprovalLevel($user);
        if ($actingLevel !== 'university') {
            return null;
        }

        // التحقق بالاعتماد على الصلاحيات الفعلية والنطاق النوعي فقط دون ربط بأسماء أدوار صلبة
        return match ($authority) {
            'archive' => ! $user->hasPermission('archive.create|archive.update')
                ? 'هذا الطلب مخصص للأرشيف الرقمي والوثائق ويتطلب صلاحية إضافة أو تعديل في الأرشيف.'
                : null,
            'legal_affairs' => ! $user->hasPermission('decisions.create|decisions.update')
                ? 'هذا الطلب موجّه إلى الشؤون القانونية ويتطلب صلاحية إدارة القرارات الإدارية.'
                : null,
            'academic_affairs' => ! ($user->canAccessStaffType('academic') && ($user->hasPermission('employees.create|employees.update') || ($user->data_domain ?? '') === 'academic'))
                ? 'هذا الطلب موجّه إلى الشؤون الأكاديمية ويتطلب نطاقاً أو صلاحية إدارة الكادر الأكاديمي.'
                : null,
            'hr' => ! ($user->canAccessStaffType('administrative') && ($user->hasPermission('employees.create|employees.update') || ($user->data_domain ?? '') === 'administrative'))
                ? 'هذا الطلب موجّه إلى الموارد البشرية ويتطلب نطاقاً أو صلاحية إدارة الكادر الإداري.'
                : null,
            default => null,
        };
    }

    /**
     * جلب قائمة المرشحين النشطين للموافقات الوسيطة دفعة واحدة لتفادي استعلامات متكررة.
     *
     * @return Collection<int, AppUser>
     */
    public static function activeApproverCandidates(): Collection
    {
        $req = app()->bound('request') ? request() : null;
        if ($req && $req->attributes->has('_uas_active_approvers')) {
            $cached = $req->attributes->get('_uas_active_approvers');
            if ($cached instanceof Collection) {
                return $cached;
            }
        }

        // Cache scalar IDs only: cache unserialization intentionally disallows PHP objects.
        $candidateIds = Cache::remember('uas_active_approver_candidate_ids_v3', 60, function (): array {
            $scopedLevels = array_values(array_unique(array_merge(StaffConstants::UNIT_SCOPED_LEVELS, ['university', 'system'])));

            return AppUser::with(['roles.permissions', 'directPermissions'])
                ->where('is_active', true)
                ->whereIn('scope_level', $scopedLevels)
                ->orderBy('username')
                ->get()
                ->filter(fn (AppUser $u) => $u->hasPermission('change_requests.approve'))
                ->pluck('user_id')
                ->map(fn ($id): string => (string) $id)
                ->all();
        });

        $candidates = empty($candidateIds)
            ? collect()
            : AppUser::with(['roles.permissions', 'directPermissions', 'scopeUnit'])
                ->where('is_active', true)
                ->whereIn('user_id', $candidateIds)
                ->get()
                ->sortBy(fn (AppUser $user): int => array_search((string) $user->user_id, $candidateIds, true))
                ->values();

        if ($req) {
            $req->attributes->set('_uas_active_approvers', $candidates);
        }

        return $candidates;
    }

    public static function userCanAccessChangeRequestTarget(AppUser $user, ChangeRequest $cr): bool
    {
        if ($cr->employee) {
            return $user->canAccessEmployee($cr->employee);
        }

        if ($user->hasGlobalUnrestrictedAccess()) {
            return true;
        }

        $requested = is_array($cr->requested_values) ? $cr->requested_values : [];
        $targetUnitId = (string) ($requested['organizational_unit_id'] ?? '');
        if ($targetUnitId !== '' && ! $user->canAccessUnit($targetUnitId)) {
            return false;
        }

        $staffType = (string) ($requested['staff_type'] ?? '');
        if ($staffType !== '') {
            if ($staffType === 'dual') {
                return $user->canAccessStaffType('academic') && $user->canAccessStaffType('administrative');
            }

            return $user->canAccessStaffType($staffType, $requested['job_classification'] ?? null);
        }

        return $targetUnitId !== '' || $user->isUniversityScoped();
    }

    /**
     * تحديد ما إذا كان هناك معتمد فعلي متاح عند مرحلة محددة لهذا الطلب (غير مقدم الطلب).
     *
     * @param  Collection<int, AppUser>|null  $candidates
     */
    public static function hasEligibleApproverAtLevel(
        ChangeRequest $cr,
        string $level,
        ?Collection $candidates = null
    ): bool {
        if (! $cr->employee && $cr->request_type !== 'accreditation') {
            return false;
        }

        $localDeptScopes = ['department', 'unit'];
        $branchLevels = array_values(array_diff(StaffConstants::UNIT_SCOPED_LEVELS, ['university', 'department', 'unit']));
        $scopeMap = [
            'dept' => $localDeptScopes,
            'faculty' => $branchLevels,
            'university' => ['university'],
        ];
        if (! isset($scopeMap[$level])) {
            return false;
        }

        $pool = $candidates ?? self::activeApproverCandidates();
        $requester = $cr->requestedBy;
        $reqScope = $requester?->resolveAnchoredScopeLevel() ?? 'self';
        $reqDepth = ($requester && $reqScope !== 'self' && $requester->scope_unit_id && $requester->scopeUnit)
            ? $requester->scopeUnit->hierarchyChain()->count()
            : null;

        foreach ($pool as $candidate) {
            if ($candidate->user_id === $cr->requested_by_user_id) {
                continue;
            }
            if (self::actingApprovalLevel($candidate) !== $level) {
                continue;
            }
            if (! self::userCanAccessChangeRequestTarget($candidate, $cr)) {
                continue;
            }
            if ($reqDepth !== null && $level === 'dept' && $candidate->scopeUnit) {
                $candDepth = $candidate->scopeUnit->hierarchyChain()->count();
                if ($candDepth > $reqDepth) {
                    continue;
                }
            }
            if (self::competentAuthorityError($candidate, $cr) !== null) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * معاينة مسار الاعتماد التلقائي والمعتمدين المرشحين لطلب مقترح قبل حفظه.
     *
     * @return array{competent_authority: string, competent_authority_label: string, stages: array<int, array<string, mixed>>}
     */
    public static function previewApprovalRoute(
        AppUser $requester,
        Employee $employee,
        string $category,
        ?string $targetTable = null,
        ?string $requestType = null
    ): array {
        $authority = self::deriveCompetentAuthority($employee, $category, $targetTable, $requestType);

        $syntheticCr = new ChangeRequest([
            'employee_id' => $employee->employee_id,
            'requested_by_user_id' => $requester->user_id,
            'request_type' => $requestType ?: 'modification',
            'target_table' => $targetTable,
            'status' => 'pending',
        ]);
        $syntheticCr->setRelation('employee', $employee->loadMissing(['unitAssignments', 'academicStaff', 'administrativeStaff', 'hourlyContractor']));
        $syntheticCr->setRelation('requestedBy', $requester->loadMissing(['roles.permissions', 'scopeUnit']));
        $syntheticCr->setRelation('approvals', collect());

        $pool = self::activeApproverCandidates();
        $chain = self::approvalChainFor($syntheticCr, $pool);
        $superAdmins = AppUser::with(['roles', 'employee'])
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('role_code', 'SUPER_ADMIN'))
            ->get();

        $stages = [];
        foreach ($chain as $stage) {
            $matchingApprovers = [];
            if ($stage === 'system') {
                foreach ($superAdmins as $admin) {
                    $matchingApprovers[] = [
                        'name' => $admin->display_name,
                        'role' => $admin->roles->pluck('role_name')->implode('، ') ?: 'مدير النظام',
                        'unit' => 'جامعة إب (النظام ككل)',
                    ];
                }
            } else {
                foreach ($pool as $candidate) {
                    if ($candidate->user_id === $requester->user_id) {
                        continue;
                    }
                    if (self::actingApprovalLevel($candidate) !== $stage) {
                        continue;
                    }
                    if (! $candidate->canAccessEmployee($employee)) {
                        continue;
                    }
                    if (self::competentAuthorityError($candidate, $syntheticCr) !== null) {
                        continue;
                    }
                    $matchingApprovers[] = [
                        'name' => $candidate->display_name,
                        'role' => $candidate->roles->pluck('role_name')->implode('، ') ?: 'معتمد',
                        'unit' => $candidate->scopeUnit?->unit_name_ar ?? 'جامعة إب',
                    ];
                }
            }

            $stages[] = [
                'level' => $stage,
                'label' => self::levelLabel($stage, $authority),
                'approvers' => array_slice($matchingApprovers, 0, 5),
            ];
        }

        return [
            'competent_authority' => $authority,
            'competent_authority_label' => StaffConstants::competentAuthorityLabel($authority),
            'stages' => $stages,
        ];
    }

    /**
     * سلسلة مراحل الاعتماد المتسلسلة المطلوبة لهذا الطلب حتى يصل إلى مدير النظام (system).
     *
     * @param  Collection<int, AppUser>|null  $candidates
     * @return list<string>
     */
    public static function approvalChainFor(ChangeRequest $cr, ?Collection $candidates = null): array
    {
        $cr->loadMissing(['employee.unitAssignments', 'requestedBy.roles.permissions', 'approvals']);
        $requester = $cr->requestedBy;
        $reqScope = $requester?->resolveAnchoredScopeLevel() ?? 'faculty';
        if ($reqScope === 'system') {
            $reqScope = 'university';
        }
        $reqCanApprove = $requester
            ? ($requester->hasPermission('change_requests.approve') && $reqScope !== 'self')
            : false;

        $recordedLevels = $cr->approvals->pluck('approval_level')->unique()->all();
        $pool = $candidates ?? self::activeApproverCandidates();
        $chain = [];

        $localDeptScopes = ['department', 'unit'];
        $includeDept = in_array('dept', $recordedLevels, true)
            || (($reqScope === 'self' || (in_array($reqScope, $localDeptScopes, true) && ! $reqCanApprove))
                && self::hasEligibleApproverAtLevel($cr, 'dept', $pool));
        if ($includeDept) {
            $chain[] = 'dept';
        }

        $branchLevels = array_values(array_diff(StaffConstants::UNIT_SCOPED_LEVELS, ['university', 'department', 'unit']));
        $includeFaculty = in_array('faculty', $recordedLevels, true)
            || ((in_array($reqScope, array_merge(['self'], $localDeptScopes), true) || (in_array($reqScope, $branchLevels, true) && ! $reqCanApprove))
                && self::hasEligibleApproverAtLevel($cr, 'faculty', $pool));
        if ($includeFaculty) {
            $chain[] = 'faculty';
        }

        $includeUniversity = in_array('university', $recordedLevels, true)
            || ((in_array($reqScope, array_merge(['self'], $localDeptScopes, $branchLevels), true) || ($reqScope === 'university' && ! $reqCanApprove))
                && self::hasEligibleApproverAtLevel($cr, 'university', $pool));
        if ($includeUniversity) {
            $chain[] = 'university';
        }

        // مدير النظام (system) هو المحطة النهائية الإلزامية لجميع الطلبات
        $chain[] = 'system';

        return array_values(array_unique($chain));
    }

    /**
     * قائمة المراحل المنجزة ضمن الجولة الحالية (تُعاد عند طلب مراجعة/إعادة).
     *
     * @return list<string>
     */
    public static function completedStagesInCurrentRound(ChangeRequest $cr): array
    {
        $cr->loadMissing('approvals');
        $completed = [];

        foreach ($cr->approvals->sortBy('acted_at') as $app) {
            if ($app->action === 'resubmitted') {
                // عند إعادة الإرسال تبقى المراحل المعتمدة سابقاً مكتملة ليستأنف الطلب من حيث توقف
                continue;
            }
            if ($app->action === 'revision_requested') {
                // إزالة المرحلة التي طلبت المراجعة (وما بعدها) فقط حتى يعود الطلب إليها بعد التعديل
                $revOrder = self::LEVEL_ORDER[$app->approval_level] ?? null;
                if ($revOrder !== null) {
                    $completed = array_values(array_filter(
                        $completed,
                        static fn (string $lvl): bool => (self::LEVEL_ORDER[$lvl] ?? 0) < $revOrder
                    ));
                }

                continue;
            }
            if (in_array($app->action, ['approved', 'forwarded'], true) && ! in_array($app->approval_level, $completed, true)) {
                $completed[] = $app->approval_level;
            }
        }

        return $completed;
    }

    /**
     * المرحلة الحالية التي ينتظر عندها الطلب الإجراء التالي (أو null إذا أُغلق).
     *
     * @param  Collection<int, AppUser>|null  $candidates
     */
    public static function currentStage(ChangeRequest $cr, ?Collection $candidates = null): ?string
    {
        if (in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
            return null;
        }

        $chain = self::approvalChainFor($cr, $candidates);
        $completed = self::completedStagesInCurrentRound($cr);

        foreach ($chain as $stage) {
            if (! in_array($stage, $completed, true)) {
                return $stage;
            }
        }

        return 'system';
    }

    /**
     * التحقق مما إذا كان الطلب حالياً في مرحلة اعتماد تخص هذا المستخدم تحديداً.
     *
     * @param  Collection<int, AppUser>|null  $candidates
     */
    public static function isWaitingForUser(ChangeRequest $cr, AppUser $user, ?Collection $candidates = null): bool
    {
        if (in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
            return false;
        }

        if ($cr->requested_by_user_id === $user->user_id && ! $user->isSuperAdmin()) {
            return false;
        }

        $actingLevel = self::actingApprovalLevel($user);
        if (! $actingLevel) {
            return false;
        }

        if (! self::userCanAccessChangeRequestTarget($user, $cr)) {
            return false;
        }

        if (self::competentAuthorityError($user, $cr) !== null) {
            return false;
        }

        return self::currentStage($cr, $candidates) === $actingLevel;
    }

    /**
     * التحقق الشامل من جواز تنفيذ إجراء اعتماد على الطلب وفق التسلسل والصلاحية والجهة المختصة.
     * المستوى ($level) يُحدَّد تلقائياً من actingApprovalLevel() ولا يُقبَل من المستخدم مباشرةً
     * إلا للتأكيد (يجب أن يتطابق مع المرحلة الحالية).
     *
     * @return array{code: int, message: string}|null
     */
    public static function validateProcessAction(
        AppUser $user,
        ChangeRequest $cr,
        string $action,
        string $level
    ): ?array {
        if (! self::userCanAccessChangeRequestTarget($user, $cr)) {
            return ['code' => 403, 'message' => 'غير مصرح لك بمعالجة طلب تعديل خارج نطاق وحدتك الإدارية.'];
        }

        if (in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
            return ['code' => 422, 'message' => 'تمت معالجة هذا الطلب وإغلاقه مسبقاً ولا يمكن تعديل حالته.'];
        }

        $hasOtherActiveSuperAdmin = AppUser::where('is_active', true)
            ->where('user_id', '!=', $user->user_id)
            ->whereHas('roles', fn ($q) => $q->where('role_code', 'SUPER_ADMIN'))
            ->exists();

        if ($cr->requested_by_user_id === $user->user_id && (! $user->isSuperAdmin() || $hasOtherActiveSuperAdmin)) {
            return ['code' => 403, 'message' => 'لا يحق لمقدم الطلب اعتماده بنفسه منعاً لتضارب المصالح.'];
        }

        if ($cr->employee_id && $user->employee_id && (string) $cr->employee_id === (string) $user->employee_id && (! $user->isSuperAdmin() || $hasOtherActiveSuperAdmin)) {
            return ['code' => 403, 'message' => 'لا يحق لك اعتماد أو معالجة طلب يخص ملفك الوظيفي الشخصي.'];
        }

        if ($authError = self::competentAuthorityError($user, $cr)) {
            return ['code' => 403, 'message' => $authError];
        }

        // المستوى الفعلي للمستخدم في التسلسل (يُحدَّد من صلاحياته، لا من مدخل المستخدم)
        $actingLevel = self::actingApprovalLevel($user);
        $currentStage = self::currentStage($cr);

        if (! $actingLevel || ! $currentStage) {
            return ['code' => 403, 'message' => 'لا تملك صلاحية اعتماد الطلبات في هذه المرحلة.'];
        }

        // السماح لمدير النظام بالرفض من أي مرحلة
        $isSuperAdminOverride = $user->isSuperAdmin() && in_array($action, ['rejected', 'revision_requested'], true);

        if (! $isSuperAdminOverride) {
            // يجب أن يكون المستخدم في المرحلة الصحيحة
            if ($actingLevel !== $currentStage || ($level !== '' && $level !== $actingLevel)) {
                $stageLabel = self::levelLabel($currentStage, $cr->competent_authority);

                return [
                    'code' => 422,
                    'message' => "لا يمكن تنفيذ الإجراء؛ الطلب حالياً بانتظار موافقة: {$stageLabel}.",
                ];
            }
        }

        return null;
    }

    /**
     * استخراج مستوى الاعتماد الصحيح لمستخدم بحسب دوره في التسلسل.
     * يُستخدَم لتحديد الـ level تلقائياً عند معالجة الطلب.
     */
    public static function resolveApprovalLevel(AppUser $user): ?string
    {
        return self::actingApprovalLevel($user);
    }

    public static function resubmitChangeRequest(
        ChangeRequest $changeRequest,
        AppUser $user,
        array $requestedValues,
        ?string $notes = null
    ): ChangeRequest {
        if ((string) $changeRequest->requested_by_user_id !== (string) $user->user_id) {
            throw new \RuntimeException('لا يملك حق تعديل وإعادة إرسال الطلب إلا مقدم الطلب نفسه.');
        }

        if (! in_array($changeRequest->status, ['pending', 'in_review'], true)) {
            throw new \RuntimeException('لا يمكن تعديل طلب مغلق أو معتمد.');
        }

        $latestApproval = $changeRequest->approvals()
            ->orderByDesc('acted_at')
            ->orderByDesc('approval_id')
            ->first();
        $alreadyResubmitted = $latestApproval
            && $changeRequest->submitted_at
            && $latestApproval->acted_at
            && $changeRequest->submitted_at->gt($latestApproval->acted_at);
        if (! $latestApproval || $latestApproval->action !== 'revision_requested' || $alreadyResubmitted) {
            throw new \RuntimeException('يمكن تعديل الطلب وإعادة إرساله فقط عند إعادته للمراجعة.');
        }

        $table = trim((string) ($changeRequest->target_table ?? ''));
        $existingValues = is_array($changeRequest->requested_values) ? $changeRequest->requested_values : [];
        $stagedFile = null;
        $candidateStaged = $requestedValues['_staged_file'] ?? ($existingValues['_staged_file'] ?? null);
        if (is_array($candidateStaged)) {
            $stagedKey = (string) ($candidateStaged['storage_key'] ?? '');
            if ($stagedKey !== '' && DocumentStorageService::isSafeRelativeStorageKey($stagedKey) && str_starts_with($stagedKey, 'pending_workflow_docs/')) {
                $stagedFile = [
                    'storage_key' => $stagedKey,
                    'original_file_name' => (string) ($candidateStaged['original_file_name'] ?? basename($stagedKey)),
                    'mime_type' => (string) ($candidateStaged['mime_type'] ?? 'application/pdf'),
                    'file_size_bytes' => (int) ($candidateStaged['file_size_bytes'] ?? 0),
                    'checksum_sha256' => (string) ($candidateStaged['checksum_sha256'] ?? ''),
                ];
            }
        }

        $filteredValues = self::filterResubmitValues($changeRequest, $requestedValues);

        if (empty($filteredValues) && $stagedFile === null) {
            throw new \RuntimeException('لا توجد حقول صالحة أو مسموحة للتعديل في الطلب.');
        }

        if ($table !== '') {
            $employee = $changeRequest->employee ?? ($changeRequest->employee_id ? Employee::find($changeRequest->employee_id) : null);
            if ($employee) {
                $payloadErrors = self::validateChangeRequestPayload(
                    $employee,
                    $table,
                    $changeRequest->target_record_id,
                    $filteredValues,
                    (string) $changeRequest->change_category
                );
                if (! empty($payloadErrors)) {
                    throw new \RuntimeException((string) reset($payloadErrors));
                }
            }
        }

        $encryptedValues = self::encryptPiiFields($filteredValues) ?? [];
        if ($stagedFile !== null) {
            $encryptedValues['_staged_file'] = $stagedFile;
        }
        // الحفاظ على المرفقات الداخلية المؤقتة لطلبات اعتماد الكوادر الجديدة عند إعادة الإرسال
        foreach (['_staged_photo', '_staged_documents', '_activate_user_id'] as $internalKey) {
            if (array_key_exists($internalKey, $existingValues) && ! array_key_exists($internalKey, $encryptedValues)) {
                $encryptedValues[$internalKey] = $existingValues[$internalKey];
            }
        }

        $now = now();
        $changeRequest->update([
            'status' => 'pending',
            'requested_values' => $encryptedValues,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $changeRequest->notes,
            'submitted_at' => $now,
        ]);

        ChangeRequestApproval::create([
            'request_id' => $changeRequest->request_id,
            'approver_user_id' => $user->user_id,
            'approval_level' => 'requester',
            'action' => 'resubmitted',
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : 'تم تعديل البيانات وإعادة إرسال الطلب للمراجعة.',
            'acted_at' => $now,
        ]);

        AuditLogService::log('RESUBMIT_CHANGE_REQUEST', 'change_requests', $changeRequest->request_id, null, [
            'requested_by' => $user->username,
            'target_table' => $table !== '' ? $table : null,
            'updated_fields' => array_keys($filteredValues),
        ]);

        DB::afterCommit(function () {
            OperationalAlertService::clearSnapshotCache();
            StaffConstants::clearStatsCache();
        });

        return $changeRequest->fresh();
    }

    /**
     * تصفية الحقول المعاد إرسالها وفق الجدول المستهدف أو الفئة المعتمدة مع حظر الحقول غير المصرح بها والقيم المركبة.
     *
     * @param  array<string, mixed>  $requestedValues
     * @return array<string, scalar|null>
     */
    private static function filterResubmitValues(ChangeRequest $changeRequest, array $requestedValues): array
    {
        $table = trim((string) ($changeRequest->target_table ?? ''));

        if ($table !== '') {
            $filtered = StaffConstants::filterWorkflowValues($table, $requestedValues);
        } else {
            $category = (string) $changeRequest->change_category;
            $allowedKeys = match ($category) {
                'personal_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employees'],
                'academic_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['academic_staff'],
                'admin_data' => array_values(array_unique(array_merge(
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['administrative_staff'],
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['administrative_grade_histories']
                ))),
                'hourly_data' => array_values(array_unique(array_merge(
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['hourly_contractors'],
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['contractor_contracts']
                ))),
                'unit_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employee_organizational_units'],
                'rank_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['academic_rank_histories'],
                'employment_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employment_records'],
                'qualification' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employee_qualifications'],
                'document_upload' => [
                    'document_type_id',
                    'document_title',
                    'document_date',
                    'is_confidential',
                    'qualification_id',
                    'decision_id',
                ],
                'other' => array_values(array_unique(array_merge(
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['employees'],
                    ['reason', 'summary', 'details', 'document_title']
                ))),
                default => [],
            };

            $filtered = array_intersect_key($requestedValues, array_flip($allowedKeys));
            if (array_key_exists('gender', $filtered)) {
                $normalizedGender = StaffConstants::normalizeGender(is_scalar($filtered['gender']) ? (string) $filtered['gender'] : null);
                if ($normalizedGender !== null) {
                    $filtered['gender'] = $normalizedGender;
                } else {
                    unset($filtered['gender']);
                }
            }
        }

        return array_filter(
            $filtered,
            static fn (mixed $value): bool => $value === null || is_scalar($value)
        );
    }

    public static function getScopedQuery(AppUser $user): Builder
    {
        $relations = [
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'employee.latestUnitAssignment.organizationalUnit.parent',
            'employee.unitAssignments',
            'employee.academicStaff',
            'employee.administrativeStaff',
            'employee.hourlyContractor',
            'employee.employmentRecords.employmentStatus',
            'employee.qualifications:qualification_id,employee_id',
            'requestedBy.employee',
            'requestedBy.roles.permissions',
            'requestedBy.directPermissions',
            'requestedBy.scopeUnit',
            'approvals.approver.employee',
            'approvals.approver.roles',
        ];

        $query = ChangeRequest::with($relations);

        if ($user->isSelfOnly()) {
            return $query->where(function (Builder $q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id);
                if ($user->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        return $query->visibleTo($user);
    }
}
