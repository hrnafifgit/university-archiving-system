@php
    $actions = \App\Support\StaffConstants::PERMISSION_ACTIONS;
    $activeRole = $roles->firstWhere('role_id', $selectedRoleId) ?? $roles->first();
    $currentUserIsSystemOwner = \App\Models\AppUser::current()?->isSystemOwner() ?? false;
    $adminOnlyScreens = \App\Support\StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS;
    if ($currentUserIsSystemOwner && $matrixMode === 'roles' && $activeRole?->role_code === 'SUPER_ADMIN') {
        $adminOnlyScreens = array_values(array_diff($adminOnlyScreens, ['roles']));
    }
    $screens = array_diff_key(
        \App\Support\StaffConstants::PERMISSION_SCREENS,
        array_flip($adminOnlyScreens)
    );

    // فهرسة الصلاحيات حسب (screen_key => [action_key => AppPermission])
    $permsByMatrix = [];
    foreach ($permissions as $perm) {
        $sk = $perm->screen_key;
        $ak = $perm->action_key;
        if (!$sk || !$ak) {
            $meta = \App\Support\StaffConstants::PERMISSION_METADATA[$perm->permission_code] ?? null;
            $sk = $meta['screen_key'] ?? null;
            $ak = $meta['action_key'] ?? null;
        }
        if ($sk && $ak) {
            $permsByMatrix[$sk][$ak] = $perm;
        }
    }

    $activeRolePermIds = $activeRole ? $activeRole->permissions->pluck('permission_id')->all() : [];
    $inheritedPermIds = $activeMatrixUser
        ? $activeMatrixUser->roles->flatMap(fn ($r) => $r->permissions->pluck('permission_id'))->unique()->values()->all()
        : [];
    $directPermIds = $activeMatrixUser
        ? $activeMatrixUser->directPermissions
            ->filter(fn ($p) => strtolower((string) ($p->pivot?->effect ?? 'allow')) !== 'deny')
            ->pluck('permission_id')
            ->all()
        : [];
    $directDenyIds = $activeMatrixUser
        ? $activeMatrixUser->directPermissions
            ->filter(fn ($p) => strtolower((string) ($p->pivot?->effect ?? 'allow')) === 'deny')
            ->pluck('permission_id')
            ->all()
        : [];
    $directExpiryMap = $activeMatrixUser
        ? $activeMatrixUser->directPermissions->mapWithKeys(fn ($p) => [
            $p->permission_id => $p->pivot?->expires_at ? \Carbon\Carbon::parse($p->pivot->expires_at)->format('Y-m-d H:i') : '',
        ])->all()
        : [];
    $hasAnyOtherView = false;
    foreach ($screens as $checkScreenKey => $_checkMeta) {
        if ($checkScreenKey === 'dashboard') {
            continue;
        }
        $checkViewPerm = $permsByMatrix[$checkScreenKey]['view'] ?? null;
        if (! $checkViewPerm) {
            continue;
        }
        if ($matrixMode === 'roles') {
            if (in_array($checkViewPerm->permission_id, $activeRolePermIds, true)) {
                $hasAnyOtherView = true;
                break;
            }
        } else {
            $isCheckInheritedActive = in_array($checkViewPerm->permission_id, $inheritedPermIds, true)
                && ! in_array($checkViewPerm->permission_id, $directDenyIds, true);
            $isCheckDirectActive = in_array($checkViewPerm->permission_id, $directPermIds, true);
            if ($isCheckInheritedActive || $isCheckDirectActive) {
                $hasAnyOtherView = true;
                break;
            }
        }
    }
@endphp

<!-- مصفوفة الصلاحيات الاحترافية (الشاشة × الإجراء) -->
<h2 class="sr-only">مصفوفة الصلاحيات</h2>
<div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden">
    @if(($matrixMode === 'roles' && $activeRole) || ($matrixMode === 'users' && $activeMatrixUser))
        @php
            $currentScopeLevel = $matrixMode === 'roles'
                ? $activeRole->effectiveScopeLevel()
                : ($activeMatrixUser->scope_level ?? 'university');
            $currentStaffTypes = $matrixMode === 'roles'
                ? $activeRole->effectiveStaffTypes()
                : $activeMatrixUser->effectiveStaffTypes();
            $isAllTypes = in_array('all', $currentStaffTypes, true);
            $canManageMasterDataScope = in_array($currentScopeLevel, ['university', 'system'], true);
            $matrixTargetIsPrimaryOwner = $matrixMode === 'users' && $activeMatrixUser && $activeMatrixUser->isPrimarySystemOwner();
            $matrixTargetIsDelegatedSuper = $matrixMode === 'users' && $activeMatrixUser && $activeMatrixUser->isSuperAdmin() && !$matrixTargetIsPrimaryOwner;
            $matrixTargetIsSuperAdmin = ($matrixMode === 'roles' && $activeRole?->role_code === 'SUPER_ADMIN')
                || ($matrixMode === 'users' && $activeMatrixUser?->isSuperAdmin());
        @endphp

        <form id="matrix-permissions-form"
      data-live-form="users"
              method="POST"
              action="{{ $matrixMode === 'roles' ? route('users.role_permissions.update') : route('users.direct_permissions.update', $activeMatrixUser->user_id) }}"
              class="flex-1 flex flex-col min-h-0">
            @csrf
            @if($matrixMode === 'roles')
                <input type="hidden" name="role_id" value="{{ $activeRole->role_id }}">
            @else
                <input type="hidden" name="redirect_tab" value="matrix">
            @endif
            <input type="hidden" name="scope_configured" value="1">

            {{-- شريط تحكم موحد ومدمج في سطر واحد لاستغلال المساحة القصوى --}}
            <div class="bg-slate-50/90 border-b border-slate-200 px-3 py-1.5 text-xs shrink-0 select-none">
                @php
                    $isMatrixUnitScoped = $currentScopeLevel !== 'self';
                    $matrixScopeMode = $isMatrixUnitScoped ? 'unit' : 'self';
                    $selectedMatrixUnitId = $matrixMode === 'users'
                        ? ($activeMatrixUser->scope_unit_id ?? '')
                        : ($currentScopeLevel === 'university' ? (\App\Models\OrganizationalUnit::rootUnitId() ?? '') : '');
                    $rawMatrixDomain = $matrixMode === 'roles'
                        ? ($activeRole->data_domain ?? 'all')
                        : ($activeMatrixUser->data_domain ?? 'all');
                    $selectedMatrixDomain = \App\Support\StaffConstants::normalizeUiDataDomain($rawMatrixDomain);
                    $selectedMatrixUnitObj = $selectedMatrixUnitId !== ''
                        ? $units->firstWhere('organizational_unit_id', $selectedMatrixUnitId)
                        : null;
                @endphp
                <input type="hidden"
                       name="{{ $matrixMode === 'roles' ? 'default_scope_level' : 'scope_level' }}"
                       id="matrix-scope-level"
                       value="{{ $currentScopeLevel }}">

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0 flex-1">
                        <div class="inline-flex items-center bg-slate-100 p-0.5 rounded-md border border-slate-200 shrink-0"
                             aria-label="نوع مصفوفة الصلاحيات">
                            <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $activeRole?->role_id]) }}"
                               onclick="event.preventDefault(); loadMatrixSection(this.href)"
                               class="px-2 py-0.5 rounded text-2xs sm:text-soft font-bold transition whitespace-nowrap {{ $matrixMode === 'roles' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                                الأدوار
                            </a>
                            <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $activeMatrixUser?->user_id]) }}"
                               onclick="event.preventDefault(); loadMatrixSection(this.href)"
                               class="px-2 py-0.5 rounded text-2xs sm:text-soft font-bold transition whitespace-nowrap {{ $matrixMode === 'users' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                                المستخدمون
                            </a>
                        </div>

                        @if($matrixMode === 'roles')
                            <select onchange="if(this.value) loadMatrixSection(this.value)"
                                    aria-label="اختر الدور الوظيفي"
                                    title="تغيير الدور المعروض"
                                    class="w-40 sm:w-44 min-w-0 bg-white border border-slate-300 rounded-md px-2 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
                                @foreach($roles as $roleOption)
                                    <option value="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $roleOption->role_id]) }}"
                                            {{ $activeRole->role_id === $roleOption->role_id ? 'selected' : '' }}>
                                        {{ $roleOption->role_name }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            @php $activeUserParts = $activeMatrixUser->matrixDisplayParts(); @endphp
                            <span class="font-extrabold text-primary truncate max-w-[200px]">{{ $activeUserParts['name'] }}</span>
                        @endif

                        @if($matrixMode === 'users')
                            <select id="matrix-scope-mode"
                                    aria-label="النطاق الجغرافي"
                                    onchange="toggleMatrixScopeMode(this.value, true)"
                                    title="النطاق الجغرافي"
                                    class="w-auto min-w-0 bg-white border border-slate-300 rounded-md px-2 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
                                @foreach(\App\Support\StaffConstants::UI_SCOPE_MODES as $modeKey => $modeLabel)
                                    <option value="{{ $modeKey }}" {{ $matrixScopeMode === $modeKey ? 'selected' : '' }}>{{ $modeLabel }}</option>
                                @endforeach
                            </select>

                            <button type="button"
                                    id="matrix-unit-picker-btn"
                                    onclick="toggleMatrixUnitPickerPanel()"
                                    class="{{ $isMatrixUnitScoped ? 'inline-flex' : 'hidden' }} items-center gap-1.5 max-w-[220px] bg-white border border-primary/40 rounded-md px-2 py-1 text-xs font-bold text-primary hover:bg-primary/5 transition cursor-pointer truncate">
                                <i class="fa-solid fa-sitemap text-compact shrink-0"></i>
                                <span id="matrix_unit_btn_label" class="truncate">
                                    {{ $selectedMatrixUnitObj ? $selectedMatrixUnitObj->unit_name_ar : 'اختر الوحدة' }}
                                </span>
                                <i class="fa-solid fa-chevron-down text-2xs shrink-0"></i>
                            </button>

                            <select name="data_domain"
                                    id="matrix-data-domain"
                                    aria-label="النطاق حسب النوع"
                                    title="النطاق حسب النوع (أكاديمي / إداري)"
                                    @disabled(! $isMatrixUnitScoped)
                                    class="{{ $isMatrixUnitScoped ? '' : 'hidden' }} w-auto min-w-0 bg-white border border-slate-300 rounded-md px-2 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
                                @foreach(\App\Support\StaffConstants::UI_DATA_DOMAINS as $domKey => $domLabel)
                                    <option value="{{ $domKey }}" {{ $selectedMatrixDomain === $domKey ? 'selected' : '' }}>{{ $domLabel }}</option>
                                @endforeach
                            </select>
                        @else
                            <span class="hidden sm:inline-flex items-center gap-1.5 bg-white border border-slate-200 rounded-md px-2 py-1 text-2xs font-semibold text-slate-500">
                                <i class="fa-solid fa-user-check text-primary/70"></i>
                                <span>النطاق (الوحدة أو الملف الشخصي) يُحدَّد لكل مستخدم على حدة</span>
                            </span>
                        @endif
                    </div>

                    <x-button type="button" variant="secondary" size="xs" onclick="toggleMatrixAll()" id="btn-matrix-select-all"
                            class="px-2.5 py-1 rounded-md text-primary border-slate-200 hover:border-primary shrink-0"
                            title="تحديد / إلغاء تحديد كافة الصلاحيات"
                            icon="fa-solid fa-check-double text-compact">
                        تحديد الكل
                    </x-button>
                </div>
            </div>

            <div class="px-3 py-1.5 bg-sky-50/70 border-b border-sky-200/80 text-2xs text-sky-900 flex items-center gap-2 shrink-0">
                <i class="fa-solid fa-circle-info text-sky-600 shrink-0"></i>
                <span class="font-semibold">الصلاحية تحدّد الشاشات والعمليات المتاحة للمستخدم، بينما يحدّد النطاق الجغرافي والنوعي البيانات الظاهرة داخلها (في نطاق «الملف الشخصي» تظهر بيانات الموظف نفسه فقط).</span>
            </div>

            @if($matrixTargetIsPrimaryOwner)
                <div class="px-3 py-2 bg-slate-100 border-b border-slate-200 text-xs text-slate-700 flex items-center gap-2 shrink-0">
                    <i class="fa-solid fa-shield-halved text-slate-600 shrink-0"></i>
                    <span class="font-semibold">هذا هو حساب مالك النظام الرئيسي (admin)؛ لا يمكن تطبيق استثناءات منع عليه لضمان عدم إقفال النظام.</span>
                </div>
            @elseif($matrixTargetIsDelegatedSuper)
                <div class="px-3 py-2 bg-amber-50 border-b border-amber-200 text-xs text-amber-900 flex items-center gap-2 shrink-0">
                    <i class="fa-solid fa-circle-info text-amber-600 shrink-0"></i>
                    <span class="font-semibold">هذا الحساب مرفوع إلى دور مدير نظام إضافي؛ أي استثناء «منع» يُطبَّق فوراً ويتجاوز صلاحيات الدور ويُنهي جلسته الحالية. لإلغاء صلاحيات الإدارة بالكامل يُرجى تغيير دوره من قائمة المستخدمين.</span>
                </div>
            @endif

            {{-- نافذة اختيار الوحدة التنظيمية --}}
            <div id="matrix_unit_wrapper"
                 data-modal-backdrop="matrix_unit_wrapper"
                 class="hidden fixed inset-0 z-[9970] items-center justify-center bg-slate-900/55 p-2.5 sm:p-4">
                <div class="w-full max-w-2xl max-h-[86dvh] rounded-xl bg-white shadow-2xl border border-slate-200 overflow-hidden flex flex-col">
                    <div class="flex items-center justify-between gap-2 px-4 py-3 bg-primary text-white shrink-0">
                        <div class="flex items-center gap-2 text-xs sm:text-sm font-bold min-w-0">
                            <i class="fa-solid fa-sitemap shrink-0"></i>
                            <span class="truncate">إسناد الوحدة التنظيمية للنطاق</span>
                        </div>
                        <button type="button"
                                data-modal-close="matrix_unit_wrapper"
                                onclick="closeMatrixUnitPickerPanel()"
                                aria-label="إغلاق"
                                class="w-7 h-7 rounded-md flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition cursor-pointer shrink-0">
                            <i class="fa-solid fa-xmark text-sm"></i>
                        </button>
                    </div>
                    <div class="p-3 sm:p-4 overflow-hidden flex flex-col flex-1 min-h-0">
                        @include('users.partials._unit_tree_picker', [
                            'prefix' => 'matrix',
                            'units' => $units,
                            'selectedUnitId' => $selectedMatrixUnitId,
                            'compact' => false,
                            'fillHeight' => true,
                        ])
                    </div>
                    <div class="flex items-center justify-end gap-2 px-4 py-2.5 bg-slate-50 border-t border-slate-200 shrink-0">
                        <button type="button"
                                data-modal-close="matrix_unit_wrapper"
                                onclick="closeMatrixUnitPickerPanel()"
                                class="px-4 py-1.5 rounded-lg bg-primary text-white text-xs font-bold hover:bg-primary-dark transition cursor-pointer">
                            تأكيد الاختيار
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex-1 overflow-x-hidden md:overflow-x-auto overflow-y-auto overscroll-x-contain no-scrollbar min-h-0 p-2 md:p-0 bg-slate-50/50 md:bg-white">
            <table class="w-full md:min-w-[740px] text-right text-xs border-separate border-spacing-0 block md:table">
                <thead class="hidden md:table-header-group bg-slate-50 text-slate-700 font-bold sticky top-0 z-10 border-b border-slate-200 select-none">
                    <tr>
                        <th class="sticky right-0 z-20 bg-slate-50 border-b border-l border-slate-200 py-1.5 px-3 w-44 text-slate-800">الشاشة</th>
                        @foreach($actions as $actionKey => $actionMeta)
                            <th class="border-b border-slate-200 py-1.5 px-1.5 text-center">
                                <div class="flex flex-col items-center justify-center gap-0.5">
                                    <span class="inline-flex items-center gap-1 text-soft text-slate-700">
                                        <i class="fa-solid {{ $actionMeta['icon'] }} text-2xs text-slate-500"></i>
                                        <span>{{ $actionMeta['label'] }}</span>
                                    </span>
                                    <input type="checkbox"
                                           class="matrix-col-toggle w-3.5 h-3.5 rounded text-primary border-slate-300 focus:ring-primary cursor-pointer"
                                           data-col="{{ $actionKey }}"
                                           onchange="toggleMatrixCol('{{ $actionKey }}', this.checked)"
                                           title="تحديد / إلغاء تحديد عمود {{ $actionMeta['label'] }}">
                                </div>
                            </th>
                        @endforeach
                        <th class="border-b border-slate-200 py-1.5 px-2 w-14 text-center text-slate-700">الكل</th>
                    </tr>
                </thead>
                <tbody class="block md:table-row-group space-y-2 md:space-y-0 md:divide-y md:divide-slate-100">
                    @foreach($screens as $screenKey => $screenMeta)
                        @php
                            $rowIndex = $loop->index;
                            $isSuperAdminRoleRow = $matrixMode === 'roles'
                                && $activeRole->role_code === 'SUPER_ADMIN'
                                && $screenKey === 'roles';
                            $rowToggleTitle = $isSuperAdminRoleRow
                                ? 'صلاحيات شاشة الصلاحيات ثابتة لمدير النظام'
                                : ($screenKey === 'master_data' && !$canManageMasterDataScope
                                    ? 'صلاحيات الهيكل متاحة فقط لنطاق الجامعة ككل أو النظام الشامل'
                                    : 'تحديد / إلغاء تحديد كافة صلاحيات '.$screenMeta['name']);
                            $rowViewPerm = $permsByMatrix[$screenKey]['view'] ?? null;
                            $rowViewIsDenied = $matrixMode === 'users'
                                && $rowViewPerm
                                && in_array($rowViewPerm->permission_id, $directDenyIds, true);
                        @endphp
                        <tr class="grid grid-cols-2 gap-1.5 md:table-row p-2.5 md:p-0 rounded-xl md:rounded-none border border-slate-200 md:border-0 {{ $rowViewIsDenied ? 'bg-rose-50/40' : 'bg-white' }} md:group hover:bg-slate-50/70 transition-colors {{ $loop->even && !$rowViewIsDenied ? 'md:bg-slate-50/30' : '' }} {{ $screenKey === 'master_data' && !$canManageMasterDataScope ? 'opacity-55 bg-slate-100 pointer-events-none' : '' }}"
                            data-matrix-row="{{ $rowIndex }}"
                            data-matrix-screen="{{ $screenKey }}"
                            {{ $isSuperAdminRoleRow ? 'data-row-locked="1"' : '' }}
                            {{ $screenKey === 'master_data' && !$canManageMasterDataScope ? 'data-master-data-disabled="1"' : '' }}>
                            <td class="col-span-2 md:table-cell md:sticky md:right-0 md:z-[1] md:bg-white md:border-l md:border-slate-200 pb-1.5 mb-0.5 border-b border-slate-100 md:border-b-0 md:mb-0 md:py-1.5 md:px-3 font-bold text-slate-800 md:whitespace-nowrap">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="w-6 h-6 rounded-md bg-slate-100 text-primary flex items-center justify-center shrink-0 text-compact">
                                            <i class="fa-solid {{ $screenMeta['icon'] }}"></i>
                                        </span>
                                        <span class="truncate text-xs"
                                              title="{{ match($screenKey) {
                                                  'profile' => 'عرض الملف الشخصي ووثائقه (عرض)، ورفع ومتابعة طلبات تعديل بياناته الشخصية التي تُطبَّق بعد الاعتماد (تعديل) — مستقل عن صف الاعتمادات',
                                                  'employees' => 'إدارة واستعراض دليل الكادر وملفات الموظفين ضمن النطاق المؤسسي',
                                                  'archive' => 'إدارة واستعراض مستودع الأرشيف المؤسسي ضمن النطاق',
                                                  default => $screenMeta['name'],
                                              } }}">{{ $screenMeta['name'] }}</span>
                                    </div>
                                    <label class="md:hidden inline-flex items-center gap-1.5 bg-primary/5 border border-primary/20 rounded-md px-2 py-1 cursor-pointer shrink-0">
                                        <input type="checkbox"
                                               class="matrix-row-toggle w-3.5 h-3.5 rounded text-primary border-slate-300 focus:ring-primary {{ $isSuperAdminRoleRow || ($screenKey === 'master_data' && !$canManageMasterDataScope) ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer' }}"
                                               data-row="{{ $rowIndex }}"
                                               {{ $isSuperAdminRoleRow ? 'data-matrix-locked="1"' : '' }}
                                               onchange="toggleMatrixRow({{ $rowIndex }}, this.checked)"
                                               {{ $isSuperAdminRoleRow || ($screenKey === 'master_data' && !$canManageMasterDataScope) ? 'disabled' : '' }}
                                               title="{{ $rowToggleTitle }}">
                                        <span class="text-2xs font-bold text-primary select-none">الكل</span>
                                    </label>
                                </div>
                            </td>

                            @foreach($actions as $actionKey => $actionMeta)
                                @php
                                    $perm = $permsByMatrix[$screenKey][$actionKey] ?? null;
                                    $viewPerm = $permsByMatrix[$screenKey]['view'] ?? null;
                                    $rowHasView = !$viewPerm
                                        || ($matrixMode === 'users' && in_array($viewPerm->permission_id, $inheritedPermIds, true))
                                        || ($matrixMode === 'roles'
                                            ? in_array($viewPerm->permission_id, $activeRolePermIds, true)
                                            : in_array($viewPerm->permission_id, $directPermIds, true));
                                @endphp
                                <td class="{{ $perm ? 'flex md:table-cell items-center justify-between gap-1.5 bg-slate-50/80 md:bg-transparent border border-slate-200/80 md:border-0 rounded-lg px-2 py-1.5 md:py-1.5 md:px-1.5' : 'hidden md:table-cell py-1.5 px-1.5' }} text-center align-middle">
                                    @if(!$perm)
                                        <span class="text-slate-300 font-bold select-none">—</span>
                                    @else
                                        @php
                                            $isInherited = $matrixMode === 'users' && in_array($perm->permission_id, $inheritedPermIds, true);
                                            $isDashboardWithoutOtherView = $screenKey === 'dashboard' && $actionKey === 'view' && ! $hasAnyOtherView;
                                            $isDependentDisabled = !$isInherited && (($actionKey !== 'view' && !$rowHasView) || $isDashboardWithoutOtherView);
                                            $isLockedForSuperAdmin = $isSuperAdminRoleRow;
                                            $isLockedByMasterScope = $screenKey === 'master_data' && !$canManageMasterDataScope;
                                            $isLockedApproveOnSelf = $screenKey === 'change_requests' && $actionKey === 'approve' && $currentScopeLevel === 'self';
                                            $isLockedOwnerOnly = !$matrixTargetIsSuperAdmin && (
                                                $actionKey === 'delete'
                                                || ($screenKey === 'master_data' && $actionKey !== 'view')
                                            );
                                            $isChecked = $isLockedForSuperAdmin || (!$isDependentDisabled && !$isLockedOwnerOnly && !$isLockedApproveOnSelf && ($matrixMode === 'roles'
                                                ? in_array($perm->permission_id, $activeRolePermIds, true)
                                                : in_array($perm->permission_id, $directPermIds, true)));
                                            $defaultTitle = "{$screenMeta['name']} — {$actionMeta['label']} ({$perm->permission_code})";
                                            $lockedTitle = $isLockedByMasterScope
                                                ? 'صلاحية الهيكل متاحة فقط لنطاق الجامعة ككل أو النظام الشامل'
                                                : ($isLockedApproveOnSelf
                                                    ? 'اعتماد الطلبات يتطلب نطاق قسم أو كلية أو جامعة (لا يمكن اعتماد الطلبات من نطاق الملف الشخصي لمنع تضارب المصالح)'
                                                    : ($isLockedOwnerOnly
                                                        ? 'هذه العملية محصورة بمدير النظام الأعلى فقط'
                                                        : ($isLockedForSuperAdmin
                                                            ? 'صلاحيات شاشة الصلاحيات لمدير النظام ثابتة ولا يمكن تعديلها'
                                                            : ($isDashboardWithoutOtherView
                                                                ? 'يتطلب تفعيل عرض واجهة أخرى على الأقل'
                                                                : ($isDependentDisabled ? 'يتطلب تفعيل صلاحية العرض أولاً' : $defaultTitle)))));
                                        @endphp

                                        @if($isInherited)
                                            @php
                                                $isDenied = in_array($perm->permission_id, $directDenyIds, true);
                                                $denyDisabled = $matrixTargetIsPrimaryOwner;
                                            @endphp
                                            <div class="inline-flex items-center gap-1.5">
                                                <span data-matrix-inherited="1"
                                                      data-row="{{ $rowIndex }}"
                                                      data-col="{{ $actionKey }}"
                                                      class="inline-flex items-center justify-center w-4 h-4 rounded {{ $isDenied ? 'bg-rose-50 border border-rose-300 text-rose-600' : 'bg-primary/10 border border-primary/30 text-primary' }} text-2xs"
                                                      title="{{ $isDenied ? 'ممنوحة من الدور ولكن محجوبة باستثناء منع' : 'ممنوحة تلقائياً من الدور ('.$perm->permission_code.')' }}">
                                                    <i class="fa-solid {{ $isDenied ? 'fa-ban' : 'fa-check' }}"></i>
                                                </span>
                                                <label class="inline-flex items-center gap-0.5 text-2xs font-bold {{ $denyDisabled ? 'text-slate-300 cursor-not-allowed opacity-60' : ($isDenied ? 'text-rose-700 cursor-pointer' : 'text-slate-400 hover:text-rose-600 cursor-pointer') }}"
                                                       title="{{ $denyDisabled ? 'لا يمكن تطبيق صلاحية منع على حساب مالك النظام الرئيسي (admin)' : 'منع استثنائي يتجاوز صلاحية الدور ('.$perm->permission_code.')' }}">
                                                    <input type="checkbox"
                                                           name="deny_permissions[]"
                                                           value="{{ $perm->permission_id }}"
                                                           data-row="{{ $rowIndex }}"
                                                           data-col="{{ $actionKey }}"
                                                           onchange="onMatrixPermChange(this)"
                                                           {{ $isDenied ? 'checked' : '' }}
                                                           {{ $denyDisabled ? 'disabled' : '' }}
                                                           class="w-3.5 h-3.5 rounded text-rose-600 border-slate-300 focus:ring-rose-500 {{ $denyDisabled ? 'cursor-not-allowed opacity-50' : 'cursor-pointer' }}">
                                                    <span>منع</span>
                                                </label>
                                            </div>
                                        @else
                                            <input type="checkbox"
                                                   name="permissions[]"
                                                   value="{{ $perm->permission_id }}"
                                                   data-perm-code="{{ $perm->permission_code }}"
                                                   data-row="{{ $rowIndex }}"
                                                   data-col="{{ $actionKey }}"
                                                   data-default-title="{{ $defaultTitle }}"
                                                   {{ $isLockedForSuperAdmin ? 'data-matrix-locked="1"' : '' }}
                                                   onchange="onMatrixPermChange(this)"
                                                   {{ $isChecked ? 'checked' : '' }}
                                                   {{ $isLockedForSuperAdmin || $isDependentDisabled || $isLockedByMasterScope || $isLockedOwnerOnly || $isLockedApproveOnSelf ? 'disabled' : '' }}
                                                   title="{{ $lockedTitle }}"
                                                   class="matrix-perm-chk w-4 h-4 rounded text-primary border-slate-300 focus:ring-primary {{ $isLockedForSuperAdmin || $isDependentDisabled || $isLockedByMasterScope || $isLockedOwnerOnly || $isLockedApproveOnSelf ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer' }}">
                                        @endif
                                        <span class="md:hidden text-2xs font-bold text-slate-700 select-none">{{ $actionMeta['label'] }}</span>
                                    @endif
                                </td>
                            @endforeach

                            <td class="hidden md:table-cell py-2.5 px-3 text-center align-middle">
                                <input type="checkbox"
                                       class="matrix-row-toggle w-4 h-4 rounded text-primary border-slate-300 focus:ring-primary {{ $isSuperAdminRoleRow || ($screenKey === 'master_data' && !$canManageMasterDataScope) ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer' }}"
                                       data-row="{{ $rowIndex }}"
                                       {{ $isSuperAdminRoleRow ? 'data-matrix-locked="1"' : '' }}
                                       onchange="toggleMatrixRow({{ $rowIndex }}, this.checked)"
                                       {{ $isSuperAdminRoleRow || ($screenKey === 'master_data' && !$canManageMasterDataScope) ? 'disabled' : '' }}
                                       title="{{ $rowToggleTitle }}">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            @if($matrixMode === 'users' && $activeMatrixUser)
                <div class="border-t border-slate-200 bg-slate-50/70 px-3 py-2.5 text-xs space-y-2 shrink-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-extrabold text-slate-700 flex items-center gap-1.5">
                            <i class="fa-regular fa-clock text-primary"></i>
                            <span>صلاحيات مباشرة نشطة / مؤقتة واستثناءات المنع (تتجاوز الدور)</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <label for="matrix_default_expires_hours" class="text-2xs font-bold text-slate-600">مدة افتراضية للمضاف حديثاً (بالساعات):</label>
                            <input type="number" id="matrix_default_expires_hours" name="default_expires_hours"
                                   min="1" max="8760" step="1" placeholder="دائمة"
                                   title="أدخل عدد الساعات من الآن لتحديد وقت سحب الصلاحية تلقائياً (اتركه فارغاً للصلاحية الدائمة)"
                                   class="w-20 bg-white border border-slate-300 rounded px-2 py-0.5 text-2xs font-mono text-center focus:border-primary focus:outline-none">
                            <span class="text-2xs text-slate-500">ساعة من لحظة الحفظ (تُترك فارغة للدائمة)</span>
                        </div>
                    </div>

                    @if($activeMatrixUser->directPermissions->isNotEmpty())
                        <div class="flex flex-wrap gap-2">
                            @foreach($activeMatrixUser->directPermissions as $dp)
                                @php
                                    $dpEffect = strtolower((string) ($dp->pivot?->effect ?? 'allow'));
                                    $dpExpAt = $dp->pivot?->expires_at ? \Carbon\Carbon::parse($dp->pivot->expires_at) : null;
                                    $dpExpired = $dpExpAt && $dpExpAt->isPast();
                                    $dpRemainingText = '';
                                    if ($dpExpAt && ! $dpExpired) {
                                        $totalMins = (int) now()->diffInMinutes($dpExpAt);
                                        $remHours = intdiv($totalMins, 60);
                                        $remMins = $totalMins % 60;
                                        if ($remHours >= 24) {
                                            $remDays = intdiv($remHours, 24);
                                            $leftHrs = $remHours % 24;
                                            $dpRemainingText = $leftHrs > 0
                                                ? "متبقٍ {$remDays} يوم و{$leftHrs} س"
                                                : "متبقٍ {$remDays} يوم";
                                        } elseif ($remHours > 0) {
                                            $dpRemainingText = $remMins > 0
                                                ? "متبقٍ {$remHours} س و{$remMins} د"
                                                : "متبقٍ {$remHours} ساعة";
                                        } else {
                                            $dpRemainingText = "متبقٍ {$remMins} دقيقة";
                                        }
                                    }
                                    $dpLabelAr = trim(($dp->screen_name ? $dp->screen_name.' — ' : '').($dp->operation_name ?: $dp->permission_code));
                                @endphp
                                <div class="inline-flex flex-wrap items-center gap-1.5 bg-white border {{ $dpEffect === 'deny' ? 'border-rose-200' : 'border-slate-200' }} rounded-md px-2 py-1">
                                    <span class="px-1.5 py-0.5 rounded text-2xs font-bold {{ $dpEffect === 'deny' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $dpEffect === 'deny' ? 'منع' : 'منح' }}
                                    </span>
                                    <span class="text-2xs font-bold text-slate-800" title="{{ $dp->permission_code }}">{{ $dpLabelAr }}</span>
                                    @if($dpExpAt)
                                        <span class="font-mono text-2xs {{ $dpExpired ? 'text-rose-700 font-bold' : 'text-slate-500' }}" dir="ltr" title="تاريخ ووقت انتهاء الصلاحية">
                                            {{ $dpExpAt->format('Y-m-d H:i') }}
                                        </span>
                                        @if($dpExpired)
                                            <span class="text-2xs font-bold text-rose-700">(منتهية — مسحوبة)</span>
                                        @else
                                            <span class="text-2xs font-semibold text-primary">({{ $dpRemainingText }})</span>
                                        @endif
                                    @else
                                        <span class="text-2xs text-slate-400">(دائمة)</span>
                                    @endif
                                    <input type="number" name="permission_expires_hours[{{ $dp->permission_id }}]"
                                           min="0" max="8760" step="1" placeholder="ساعات"
                                           title="أدخل عدداً جديداً من الساعات بدءاً من الآن، أو 0 لإلغاء التوقيت (دائمة)، أو اتركه فارغاً للإبقاء على الوقت الحالي"
                                           class="w-16 border border-slate-200 rounded px-1.5 py-0.5 text-2xs font-mono text-center text-slate-700 focus:border-primary focus:outline-none">
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </form>
    @else
        <div class="py-12 text-center text-slate-400 text-xs">
            <i class="fa-solid fa-shield-halved text-3xl text-slate-300 mb-2 block"></i>
            لا توجد بيانات لعرضها في المصفوفة.
        </div>
    @endif
</div>

<x-modal id="modal-create-role" title="إضافة دور وظيفي جديد" icon="fa-solid fa-plus-circle" maxWidth="max-w-lg">
        <form method="POST" action="{{ route('users.roles.store') }}" data-live-form="users" data-live-modal="modal-create-role" class="p-4 space-y-3 text-xs">
            @csrf
            <div>
                <label class="block text-compact font-bold text-slate-600 mb-1">اسم الدور <span class="text-rose-600">*</span></label>
                <input type="text" name="role_name" required maxlength="100" placeholder="مثال: مدقق الأرشيف"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-compact font-bold text-slate-600 mb-1">نسخ الصلاحيات الأولية من دور حالي (اختياري)</label>
                <select name="copy_from_role_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                    <option value="">-- بدء بدون صلاحيات --</option>
                    @foreach($roles as $r)
                        <option value="{{ $r->role_id }}">{{ $r->role_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rounded-lg border border-sky-200 bg-sky-50/70 px-3 py-2 text-2xs text-sky-900 flex items-center gap-2">
                <i class="fa-solid fa-circle-info text-sky-600 shrink-0"></i>
                <span>بعد إنشاء الدور تُسند له الصلاحيات في الجدول، ويُحدَّد النطاق (حسب الوحدة أو الملف الشخصي) لكل مستخدم على حدة.</span>
            </div>
            <x-modal-footer closeId="modal-create-role" submitLabel="إنشاء الدور" submitIcon="" />
        </form>
</x-modal>

<x-modal id="modal-edit-role" title="تعديل بيانات الدور" icon="fa-solid fa-pen-to-square" headerClass="bg-slate-900 text-white" maxWidth="max-w-lg">
        <form id="form-edit-role" method="POST" action="{{ $activeRole ? route('users.roles.update', $activeRole->role_id) : '#' }}" data-live-form="users" data-live-modal="modal-edit-role" class="p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-compact font-bold text-slate-600 mb-1">اسم الدور <span class="text-rose-600">*</span></label>
                <input type="text" name="role_name" id="edit_role_name" value="{{ $activeRole?->role_name ?? '' }}" required maxlength="100"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none">
            </div>
            <div class="rounded-lg border border-sky-200 bg-sky-50/70 px-3 py-2 text-2xs text-sky-900 flex items-center gap-2">
                <i class="fa-solid fa-circle-info text-sky-600 shrink-0"></i>
                <span>النطاق الجغرافي (الوحدة التنظيمية أو الملف الشخصي) يُحدَّد لكل مستخدم منفرداً من شاشة المستخدمين، وليس على مستوى الدور.</span>
            </div>
            <x-modal-footer closeId="modal-edit-role" submitLabel="حفظ التعديلات" submitIcon="" />
        </form>
</x-modal>
