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
            $p->permission_id => $p->pivot?->expires_at ? \Carbon\Carbon::parse($p->pivot->expires_at)->format('Y-m-d') : '',
        ])->all()
        : [];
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

            {{-- شريط التحكم المنظم: السطر الأول (الهوية + مبدل الأدوار/المستخدمين + تحديد الكل) --}}
            <div class="bg-slate-50/80 border-b border-slate-200 px-3 py-2 space-y-2 text-xs shrink-0 select-none">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0 flex-1">
                        <i class="fa-solid fa-table-cells text-primary text-xs shrink-0"></i>
                        @if($matrixMode === 'roles')
                            <span class="font-extrabold text-primary truncate">{{ $activeRole->role_name }}</span>
                        @else
                            @php $activeUserParts = $activeMatrixUser->matrixDisplayParts(); @endphp
                            <span class="font-extrabold text-primary truncate">{{ $activeUserParts['name'] }}</span>
                            @if($activeUserParts['meta'] !== '')
                                <span class="hidden sm:inline text-compact font-normal text-slate-500 truncate">{{ $activeUserParts['meta'] }}</span>
                            @endif
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <x-button type="button" variant="secondary" size="xs" onclick="toggleMatrixAll()" id="btn-matrix-select-all"
                                class="hidden sm:inline-flex px-2.5 py-1 rounded-md text-primary border-slate-200 hover:border-primary"
                                title="تحديد / إلغاء تحديد كافة الصلاحيات"
                                icon="fa-solid fa-check-double text-compact">
                            تحديد الكل
                        </x-button>

                        <div class="inline-flex items-center bg-slate-100 p-0.5 rounded-md border border-slate-200 shrink-0"
                             aria-label="نوع مصفوفة الصلاحيات">
                            <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $activeRole?->role_id]) }}"
                               onclick="event.preventDefault(); loadMatrixSection(this.href)"
                               class="px-2.5 py-1 rounded text-2xs sm:text-soft font-bold transition whitespace-nowrap {{ $matrixMode === 'roles' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                                الأدوار
                            </a>
                            <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $activeMatrixUser?->user_id]) }}"
                               onclick="event.preventDefault(); loadMatrixSection(this.href)"
                               class="px-2.5 py-1 rounded text-2xs sm:text-soft font-bold transition whitespace-nowrap {{ $matrixMode === 'users' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                                المستخدمون
                            </a>
                        </div>
                    </div>
                </div>

                {{-- السطر الثاني: اختيار الدور + النطاق والوحدة + فئات الكادر (مع زر طي للهاتف) --}}
                <div class="flex flex-wrap items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70">
                    <div class="flex items-center gap-1.5 w-full sm:w-auto">
                        @if($matrixMode === 'roles')
                            <select onchange="if(this.value) loadMatrixSection(this.value)"
                                    aria-label="اختر الدور الوظيفي"
                                    title="تغيير الدور المعروض"
                                    class="flex-1 sm:flex-none sm:w-48 min-w-0 bg-white border border-slate-300 rounded-md px-2 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
                                @foreach($roles as $roleOption)
                                    <option value="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $roleOption->role_id]) }}"
                                            {{ $activeRole->role_id === $roleOption->role_id ? 'selected' : '' }}>
                                        {{ $roleOption->role_name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif

                        <button type="button"
                                onclick="document.getElementById('matrix-scope-controls').classList.toggle('hidden')"
                                class="sm:hidden inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-white border border-slate-300 text-slate-700 text-xs font-bold shrink-0 cursor-pointer">
                            <i class="fa-solid fa-sliders text-primary text-compact"></i>
                            <span>النطاق والفئات</span>
                        </button>

                        <button type="button"
                                onclick="toggleMatrixAll()"
                                class="sm:hidden inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-white border border-slate-300 text-primary text-xs font-bold shrink-0 cursor-pointer">
                            <i class="fa-solid fa-check-double text-compact"></i>
                            <span>الكل</span>
                        </button>
                    </div>

                    <div id="matrix-scope-controls" class="hidden sm:flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-2 w-full sm:flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                            @php
                                $scopeOptions = \App\Support\StaffConstants::assignableScopeLevels(false);
                                if ($currentScopeLevel && ! array_key_exists($currentScopeLevel, $scopeOptions)) {
                                    $scopeOptions[$currentScopeLevel] = \App\Support\StaffConstants::SCOPE_LEVELS[$currentScopeLevel] ?? $currentScopeLevel;
                                }
                                $isMatrixUnitScoped = $currentScopeLevel !== 'self';
                                $selectedMatrixUnitId = $matrixMode === 'roles'
                                    ? ($activeRole->effectiveScopeUnitId() ?? '')
                                    : ($activeMatrixUser->scope_unit_id ?? '');
                            @endphp
                            <select name="{{ $matrixMode === 'roles' ? 'default_scope_level' : 'scope_level' }}"
                                    id="matrix-scope-level"
                                    aria-label="النطاق المكاني"
                                    onchange="toggleMatrixScopeUnit(this.value)"
                                    title="النطاق المكاني"
                                    class="w-full sm:w-auto min-w-0 bg-white border border-slate-300 rounded-md px-2 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
                                @foreach($scopeOptions as $sKey => $sLabel)
                                    <option value="{{ $sKey }}" {{ $currentScopeLevel === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                                @endforeach
                            </select>

                            <select name="{{ $matrixMode === 'roles' ? 'default_scope_unit_id' : 'scope_unit_id' }}"
                                    id="matrix-scope-unit-id"
                                    aria-label="الوحدة التنظيمية المرتبطة بالنطاق"
                                    onchange="syncMatrixUnitToScope(this)"
                                    title="الوحدة التنظيمية المرتبطة بالنطاق"
                                    class="{{ $isMatrixUnitScoped ? '' : 'hidden' }} w-full sm:w-auto sm:max-w-[240px] min-w-0 bg-white border border-slate-300 rounded-md px-2 py-1 text-xs font-semibold text-slate-800 focus:border-primary focus:outline-none truncate">
                                <option value="">-- حدد الوحدة التنظيمية --</option>
                                @foreach($units as $u)
                                    <option value="{{ $u->organizational_unit_id }}"
                                            data-scope-level="{{ $u->effectiveScopeLevel() }}"
                                            data-is-root="{{ $u->isRootUniversity() ? '1' : '0' }}"
                                            {{ $selectedMatrixUnitId === $u->organizational_unit_id ? 'selected' : '' }}>
                                        {{ $u->unit_name_ar }} ({{ $u->unit_type_name }}){{ $matrixMode === 'users' && $u->activeManager && $u->activeManager->user_id !== $activeMatrixUser?->user_id ? ' — مديرها: ' . $u->activeManager->username : '' }}
                                    </option>
                                @endforeach
                            </select>

                            @if($matrixMode === 'roles' && $activeRole->role_code !== 'SUPER_ADMIN')
                                <label class="inline-flex items-center gap-1 bg-white border border-slate-200 rounded-md px-2 py-1 cursor-pointer hover:border-primary transition text-compact shrink-0"
                                       title="عند التفعيل يتم تعميم النطاق والوحدة المحددة على المستخدمين أصحاب هذا الدور">
                                    <input type="checkbox" name="apply_scope_to_users" value="1" class="rounded text-primary border-slate-300 focus:ring-primary cursor-pointer">
                                    <span class="font-semibold text-slate-700">تعميم النطاق</span>
                                </label>
                            @endif

                            @if($matrixMode === 'users')
                                @php $isMatrixSuperAdmin = $activeMatrixUser->hasRole('SUPER_ADMIN'); @endphp
                                <label id="matrix-unit-manager-wrap"
                                       data-is-super-admin="{{ $isMatrixSuperAdmin ? '1' : '0' }}"
                                       class="{{ ($isMatrixUnitScoped && ! $isMatrixSuperAdmin) ? 'inline-flex' : 'hidden' }} items-center gap-1 bg-white border border-slate-200 rounded-md px-2 py-1 cursor-pointer hover:border-primary transition text-compact shrink-0">
                                    <input type="hidden" name="is_unit_manager" value="0">
                                    <input type="checkbox" name="is_unit_manager" value="1" id="matrix-is-unit-manager"
                                           {{ ($activeMatrixUser->is_unit_manager && ! $isMatrixSuperAdmin) ? 'checked' : '' }}
                                           class="rounded text-primary border-slate-300 focus:ring-primary cursor-pointer">
                                    <span class="font-bold text-slate-700">مدير الوحدة</span>
                                </label>
                            @endif
                        </div>

                        <div class="flex items-center gap-1.5 sm:mr-auto">
                            @foreach(\App\Support\StaffConstants::STAFF_CATEGORY_OPTIONS as $catKey => $catLabel)
                                @php $catChecked = $isAllTypes || in_array($catKey, $currentStaffTypes, true); @endphp
                                <label class="flex-1 sm:flex-initial min-w-0 inline-flex items-center justify-center gap-1 bg-white border border-slate-200 rounded-md px-2 py-1 cursor-pointer hover:border-primary transition whitespace-nowrap text-compact">
                                    <input type="checkbox"
                                           name="allowed_staff_types[]"
                                           value="{{ $catKey }}"
                                           {{ $catChecked ? 'checked' : '' }}
                                           class="matrix-staff-type-chk rounded text-primary border-slate-300 focus:ring-primary cursor-pointer">
                                    <span class="font-bold text-slate-700">{{ $catLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex-1 overflow-x-hidden md:overflow-x-auto overflow-y-auto overscroll-x-contain no-scrollbar min-h-0 p-2 md:p-0 bg-slate-50/50 md:bg-white">
            <table class="w-full md:min-w-[740px] text-right text-xs border-separate border-spacing-0 block md:table">
                <thead class="hidden md:table-header-group bg-slate-50 text-slate-700 font-bold sticky top-0 z-10 border-b border-slate-200 select-none">
                    <tr>
                        <th class="sticky right-0 z-20 bg-slate-50 border-b border-l border-slate-200 py-2.5 px-4 w-52 text-slate-800">الشاشة</th>
                        @foreach($actions as $actionKey => $actionMeta)
                            <th class="border-b border-slate-200 py-2 px-2 text-center w-20">
                                <div class="flex flex-col items-center justify-center gap-1">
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
                        <th class="border-b border-slate-200 py-2.5 px-3 w-16 text-center text-slate-700">الكل</th>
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
                        @endphp
                        <tr class="grid grid-cols-2 gap-1.5 md:table-row p-2.5 md:p-0 rounded-xl md:rounded-none border border-slate-200 md:border-0 bg-white md:group hover:bg-slate-50/70 transition-colors {{ $loop->even ? 'md:bg-slate-50/30' : '' }}"
                            data-matrix-row="{{ $rowIndex }}"
                            data-matrix-screen="{{ $screenKey }}"
                            {{ $screenKey === 'master_data' && !$canManageMasterDataScope ? 'data-master-data-disabled="1"' : '' }}>
                            <td class="col-span-2 md:table-cell md:sticky md:right-0 md:z-[1] md:bg-white md:border-l md:border-slate-200 pb-2 mb-0.5 border-b border-slate-100 md:border-b-0 md:mb-0 md:py-2.5 md:px-4 font-bold text-slate-800 md:whitespace-nowrap">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="w-7 h-7 rounded-md bg-slate-100 text-primary flex items-center justify-center shrink-0 text-xs">
                                            <i class="fa-solid {{ $screenMeta['icon'] }}"></i>
                                        </span>
                                        <span class="truncate">{{ $screenMeta['name'] }}</span>
                                    </div>
                                    <label class="md:hidden inline-flex items-center gap-1.5 bg-primary/5 border border-primary/20 rounded-md px-2 py-1 cursor-pointer shrink-0">
                                        <input type="checkbox"
                                               class="matrix-row-toggle w-3.5 h-3.5 rounded text-primary border-slate-300 focus:ring-primary cursor-pointer"
                                               data-row="{{ $rowIndex }}"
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
                                <td class="{{ $perm ? 'flex md:table-cell items-center justify-between gap-1.5 bg-slate-50/80 md:bg-transparent border border-slate-200/80 md:border-0 rounded-lg px-2.5 py-2 md:py-2.5 md:px-2' : 'hidden md:table-cell py-2.5 px-2' }} text-center align-middle">
                                    @if(!$perm)
                                        <span class="text-slate-300 font-bold select-none">—</span>
                                    @else
                                        @php
                                            $isInherited = $matrixMode === 'users' && in_array($perm->permission_id, $inheritedPermIds, true);
                                            $isDependentDisabled = !$isInherited && $actionKey !== 'view' && !$rowHasView;
                                            $isLockedForSuperAdmin = $isSuperAdminRoleRow;
                                            $isLockedByMasterScope = $screenKey === 'master_data' && !$canManageMasterDataScope;
                                            $isChecked = $isLockedForSuperAdmin || (!$isDependentDisabled && ($matrixMode === 'roles'
                                                ? in_array($perm->permission_id, $activeRolePermIds, true)
                                                : in_array($perm->permission_id, $directPermIds, true)));
                                            $defaultTitle = "{$screenMeta['name']} — {$actionMeta['label']} ({$perm->permission_code})";
                                        @endphp

                                        @if($isInherited)
                                            @php $isDenied = in_array($perm->permission_id, $directDenyIds, true); @endphp
                                            <div class="inline-flex items-center gap-1.5">
                                                <span data-matrix-inherited="1"
                                                      data-row="{{ $rowIndex }}"
                                                      data-col="{{ $actionKey }}"
                                                      class="inline-flex items-center justify-center w-4 h-4 rounded {{ $isDenied ? 'bg-rose-50 border border-rose-300 text-rose-600' : 'bg-primary/10 border border-primary/30 text-primary' }} text-2xs"
                                                      title="{{ $isDenied ? 'ممنوحة من الدور ولكن محجوبة باستثناء منع' : 'ممنوحة تلقائياً من الدور ('.$perm->permission_code.')' }}">
                                                    <i class="fa-solid {{ $isDenied ? 'fa-ban' : 'fa-check' }}"></i>
                                                </span>
                                                <label class="inline-flex items-center gap-0.5 cursor-pointer text-2xs font-bold {{ $isDenied ? 'text-rose-700' : 'text-slate-400 hover:text-rose-600' }}"
                                                       title="منع استثنائي يتجاوز صلاحية الدور ({{ $perm->permission_code }})">
                                                    <input type="checkbox"
                                                           name="deny_permissions[]"
                                                           value="{{ $perm->permission_id }}"
                                                           {{ $isDenied ? 'checked' : '' }}
                                                           class="w-3.5 h-3.5 rounded text-rose-600 border-slate-300 focus:ring-rose-500">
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
                                                   onchange="onMatrixPermChange(this)"
                                                   {{ $isChecked ? 'checked' : '' }}
                                                   {{ $isLockedForSuperAdmin || $isDependentDisabled || $isLockedByMasterScope ? 'disabled' : '' }}
                                                   title="{{ $isLockedByMasterScope ? 'صلاحية الهيكل متاحة فقط لنطاق الجامعة ككل أو النظام الشامل' : ($isLockedForSuperAdmin ? 'صلاحيات شاشة الصلاحيات لمدير النظام ثابتة ولا يمكن تعديلها' : ($isDependentDisabled ? 'يتطلب تفعيل صلاحية العرض أولاً' : $defaultTitle)) }}"
                                                   class="matrix-perm-chk w-4 h-4 rounded text-primary border-slate-300 focus:ring-primary {{ $isLockedForSuperAdmin || $isDependentDisabled || $isLockedByMasterScope ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer' }}">
                                        @endif
                                        <span class="md:hidden text-2xs font-bold text-slate-700 select-none">{{ $actionMeta['label'] }}</span>
                                    @endif
                                </td>
                            @endforeach

                            <td class="hidden md:table-cell py-2.5 px-3 text-center align-middle">
                                <input type="checkbox"
                                       class="matrix-row-toggle w-4 h-4 rounded text-primary border-slate-300 focus:ring-primary cursor-pointer"
                                       data-row="{{ $rowIndex }}"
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
                        <div class="flex items-center gap-2">
                            <label for="matrix_default_expires_at" class="text-2xs font-bold text-slate-600">تاريخ انتهاء افتراضي للمضاف حديثاً:</label>
                            <input type="date" id="matrix_default_expires_at" name="default_expires_at"
                                   class="bg-white border border-slate-300 rounded px-2 py-0.5 text-2xs font-mono">
                        </div>
                    </div>

                    @if($activeMatrixUser->directPermissions->isNotEmpty())
                        <div class="flex flex-wrap gap-2">
                            @foreach($activeMatrixUser->directPermissions as $dp)
                                @php
                                    $dpEffect = strtolower((string) ($dp->pivot?->effect ?? 'allow'));
                                    $dpExp = $dp->pivot?->expires_at ? \Carbon\Carbon::parse($dp->pivot->expires_at)->format('Y-m-d') : '';
                                    $dpExpired = $dp->pivot?->expires_at && \Carbon\Carbon::parse($dp->pivot->expires_at)->isPast();
                                @endphp
                                <div class="inline-flex items-center gap-1.5 bg-white border {{ $dpEffect === 'deny' ? 'border-rose-200' : 'border-slate-200' }} rounded-md px-2 py-1">
                                    <span class="px-1.5 py-0.2 rounded text-2xs font-bold {{ $dpEffect === 'deny' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                                        {{ $dpEffect === 'deny' ? 'منع' : 'سماح' }}
                                    </span>
                                    <span class="font-mono text-2xs font-bold text-slate-700">{{ $dp->permission_code }}</span>
                                    <input type="date" name="permission_expires[{{ $dp->permission_id }}]" value="{{ $dpExp }}"
                                           title="تاريخ انتهاء الصلاحية"
                                           class="border border-slate-200 rounded px-1 py-0.2 text-2xs font-mono text-slate-600">
                                    @if($dpExpired)
                                        <span class="text-2xs font-bold text-amber-700">(منتهية)</span>
                                    @endif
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
                <label class="block text-compact font-bold text-slate-600 mb-1">رمز الدور البرمجي (بالإنجليزية) <span class="text-rose-600">*</span></label>
                <input type="text" name="role_code" required maxlength="50" dir="ltr" placeholder="ARCHIVE_AUDITOR"
                       oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9_]/g, '')"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold uppercase focus:border-primary focus:outline-none">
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
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-compact font-bold text-slate-600 mb-1">النطاق المكاني الافتراضي للدور</label>
                    <select name="default_scope_level" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none">
                        @foreach(\App\Support\StaffConstants::assignableScopeLevels(false) as $sKey => $sLabel)
                            <option value="{{ $sKey }}" @selected($sKey === 'university')>{{ $sLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-compact font-bold text-slate-600 mb-1">الوحدة المرجعية الافتراضية</label>
                    <select name="default_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-semibold focus:border-primary focus:outline-none">
                        <option value="">-- حسب وحدة المستخدم / تلقائي --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->organizational_unit_id }}" @selected($u->isRootUniversity())>{{ $u->unit_name_ar }} ({{ $u->unit_type_name }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-compact font-bold text-slate-600 mb-1">الفئات النوعية الافتراضية</label>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @foreach(\App\Support\StaffConstants::STAFF_CATEGORY_OPTIONS as $catKey => $catLabel)
                            <label class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded px-2 py-1 cursor-pointer">
                                <input type="checkbox" name="allowed_staff_types[]" value="{{ $catKey }}" checked class="rounded text-primary focus:ring-primary">
                                <span class="font-bold text-slate-700">{{ $catLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
            <div>
                <label class="block text-compact font-bold text-slate-600 mb-1">الوصف</label>
                <textarea name="description" rows="2" maxlength="500" placeholder="وصف مختصر لمهام ونطاق هذا الدور..."
                          class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none"></textarea>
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
            <div>
                <label class="block text-compact font-bold text-slate-600 mb-1">رمز الدور البرمجي <span class="text-rose-600">*</span></label>
                <input type="text" name="role_code" id="edit_role_code" value="{{ $activeRole?->role_code ?? '' }}" required maxlength="50" dir="ltr"
                       @if($activeRole && array_key_exists($activeRole->role_code, \App\Support\StaffConstants::ROLE_PROFILES)) readonly @endif
                       oninput="if(!this.readOnly) this.value = this.value.toUpperCase().replace(/[^A-Z0-9_]/g, '')"
                       class="w-full {{ $activeRole && array_key_exists($activeRole->role_code, \App\Support\StaffConstants::ROLE_PROFILES) ? 'bg-slate-100 cursor-not-allowed' : 'bg-white' }} border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold uppercase focus:border-primary focus:outline-none">
            </div>
            @php
                $editRoleScope = $activeRole ? $activeRole->effectiveScopeLevel() : 'university';
                $editRoleUnitId = $activeRole ? ($activeRole->effectiveScopeUnitId() ?? '') : '';
                $editRoleTypes = $activeRole ? $activeRole->effectiveStaffTypes() : ['all'];
                $editRoleIsAll = in_array('all', $editRoleTypes, true);
                $editRoleScopes = \App\Support\StaffConstants::assignableScopeLevels(false);
                if ($editRoleScope && ! array_key_exists($editRoleScope, $editRoleScopes)) {
                    $editRoleScopes[$editRoleScope] = \App\Support\StaffConstants::SCOPE_LEVELS[$editRoleScope] ?? $editRoleScope;
                }
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-compact font-bold text-slate-600 mb-1">النطاق المكاني الافتراضي للدور</label>
                    <select name="default_scope_level" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none"
                            @if($activeRole && $activeRole->role_code === 'SUPER_ADMIN') disabled @endif>
                        @foreach($editRoleScopes as $sKey => $sLabel)
                            <option value="{{ $sKey }}" @selected($editRoleScope === $sKey)>{{ $sLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-compact font-bold text-slate-600 mb-1">الوحدة المرجعية الافتراضية</label>
                    <select name="default_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-semibold focus:border-primary focus:outline-none"
                            @if($activeRole && $activeRole->role_code === 'SUPER_ADMIN') disabled @endif>
                        <option value="">-- حسب وحدة المستخدم / تلقائي --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->organizational_unit_id }}" @selected($editRoleUnitId === $u->organizational_unit_id)>{{ $u->unit_name_ar }} ({{ $u->unit_type_name }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-compact font-bold text-slate-600 mb-1">الفئات النوعية الافتراضية</label>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @foreach(\App\Support\StaffConstants::STAFF_CATEGORY_OPTIONS as $catKey => $catLabel)
                            <label class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded px-2 py-1 cursor-pointer">
                                <input type="checkbox" name="allowed_staff_types[]" value="{{ $catKey }}"
                                       @checked($editRoleIsAll || in_array($catKey, $editRoleTypes, true))
                                       class="rounded text-primary focus:ring-primary">
                                <span class="font-bold text-slate-700">{{ $catLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
            <div>
                <label class="block text-compact font-bold text-slate-600 mb-1">الوصف</label>
                <textarea name="description" id="edit_role_description" rows="2" maxlength="500"
                          class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">{{ $activeRole?->description ?? '' }}</textarea>
            </div>
            <x-modal-footer closeId="modal-edit-role" submitLabel="حفظ التعديلات" submitIcon="" />
        </form>
</x-modal>
