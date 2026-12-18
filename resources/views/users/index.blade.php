@extends('layouts.app')

@section('title', 'جامعة إب - إدارة المستخدمين والصلاحيات الهرمية')

@php
    $activeRole = $roles->firstWhere('role_id', $selectedRoleId) ?? $roles->first();
    $canViewPermissionsMatrix = \App\Models\AppUser::current()?->isSystemOwner() ?? false;
    $activeUserFilterCount = collect(['role_code', 'scope_level', 'status'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
    $hasAnyUserFilter = $activeUserFilterCount > 0 || request()->filled('search');
    $roleBadgeMeta = static function (\App\Models\AppRole $role): array {
        $code = strtoupper((string) $role->role_code);
        if ($code === 'SUPER_ADMIN' || str_contains($code, 'ADMIN') || str_starts_with($code, 'UNIV_')) {
            return ['cls' => 'bg-primary/5 text-primary border-primary/20', 'icon' => 'fa-user-shield text-primary'];
        }

        return ['cls' => 'bg-slate-50 text-slate-700 border-slate-200', 'icon' => 'fa-user-tag text-slate-500'];
    };
    $projectUserPayload = static function (\App\Models\AppUser $userItem): array {
        $userAttrs = $userItem->getAttributes();

        return [
            'user_id' => $userItem->user_id,
            'username' => $userItem->username,
            'full_name' => array_key_exists('full_name', $userAttrs) ? $userAttrs['full_name'] : $userItem->employee?->full_name_ar,
            'email' => array_key_exists('email', $userAttrs) ? $userAttrs['email'] : null,
            'is_active' => (bool) $userItem->is_active,
            'force_password_change' => (bool) $userItem->force_password_change,
            'two_factor_enabled' => (bool) $userItem->two_factor_enabled,
            'is_locked' => $userItem->isLocked(),
            'scope_level' => $userItem->scope_level,
            'scope_unit_id' => $userItem->scope_unit_id,
            'data_domain' => $userItem->data_domain ?? 'all',
            'employee_id' => $userItem->employee_id,
            'employee' => $userItem->employee ? [
                'employee_id' => $userItem->employee->employee_id,
                'full_name_ar' => $userItem->employee->full_name_ar,
                'employee_number' => $userItem->employee->employee_number,
            ] : null,
            'roles' => $userItem->roles->map(static fn ($r) => [
                'role_id' => $r->role_id,
                'role_code' => $r->role_code,
                'role_name' => $r->role_name,
            ])->values()->all(),
            'direct_permissions' => $userItem->directPermissions->map(static fn ($p) => [
                'permission_id' => $p->permission_id,
                'permission_code' => $p->permission_code,
            ])->values()->all(),
        ];
    };
@endphp

@section('subnav_actions')
    @php
        $isUsersMatrixUserMode = $activeTab === 'matrix' && $matrixMode !== 'roles';
    @endphp
    <x-subnav-toolbar :crud="!$isUsersMatrixUserMode">
        <x-slot:extra>
            @if($activeTab === 'users' && $users)
                @if(\App\Models\AppUser::canCurrent('users.update'))
                    <x-subnav-action id="user-header-toggle-btn" :disabled="true" variant="secondary" icon="fa-solid fa-ban" label="تعطيل" title="تعطيل أو تفعيل الحساب المحدد" />
                    <x-subnav-action id="user-header-lock-btn" :disabled="true" variant="secondary" icon="fa-solid fa-lock" label="قفل" title="قفل أو فك قفل الحساب المحدد" />
                @endif
                <span data-users-result-count class="hidden sm:inline-flex h-8 min-w-[68px] px-2.5 items-center justify-center whitespace-nowrap rounded-md border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600">
                    {{ number_format((int) $users->total()) }} نتيجة
                </span>
            @endif
            @if($activeTab === 'matrix' && $matrixMode === 'roles' && $activeRole && \App\Models\AppUser::canCurrent('roles.update'))
                <x-subnav-action type="submit" form="matrix-permissions-form" variant="primary" icon="fa-solid fa-floppy-disk" label="حفظ" title="حفظ الصلاحيات" />
            @endif
        </x-slot:extra>

        <x-slot:search>
            <div id="toolbar-users-controls" class="inline-flex items-center gap-1 {{ $activeTab === 'users' ? '' : 'hidden' }}">
                @if($activeTab === 'users')
                    <div class="relative w-full md:w-52">
                        <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                        <input type="text" name="search" form="users-filter-form" value="{{ request('search') }}" data-auto-filter
                               placeholder="بحث بالاسم أو المستخدم..."
                               class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                    </div>
                @endif
            </div>
            <div id="toolbar-matrix-controls" class="order-first inline-flex items-center gap-1 {{ $activeTab === 'matrix' && $matrixMode !== 'roles' ? '' : 'hidden' }}">
                @if($activeTab === 'matrix' && $matrixMode !== 'roles')
                    <div id="matrix-user-search-box" class="relative w-40 sm:w-48 max-w-full">
                        <div class="relative flex items-center">
                            <input type="text"
                                   id="matrix-user-search-input"
                                   aria-label="ابحث عن مستخدم"
                                   value=""
                                   data-search-url="{{ route('users.matrix_search') }}"
                                   autocomplete="off"
                                   placeholder="ابحث بالاسم أو الدور..."
                                   onfocus="openMatrixUserSearch(this)"
                                   oninput="debouncedMatrixUserSearch(this)"
                                   onkeydown="handleMatrixUserSearchKey(event)"
                                   class="w-full h-8 bg-slate-50 border border-slate-200 rounded-md pr-2.5 pl-12 text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                            <x-button type="button"
                                    variant="plain"
                                    size="none"
                                    onclick="clearMatrixUserSearch()"
                                    title="مسح البحث"
                                    class="absolute left-7 text-slate-400 hover:text-slate-600 px-1 py-0.5">
                                <i class="fa-solid fa-xmark text-2xs-plus"></i>
                            </x-button>
                            <i class="fa-solid fa-magnifying-glass absolute left-2.5 text-slate-400 text-compact pointer-events-none"></i>
                        </div>
                        <div id="matrix-user-search-results"
                             class="hidden absolute right-0 top-full mt-1 w-max min-w-full max-w-[90vw] bg-white border border-slate-200 rounded-lg shadow-lg max-h-64 overflow-y-auto no-scrollbar z-40 divide-y divide-slate-100">
                        </div>
                    </div>
                @endif
            </div>
            @if($activeTab === 'matrix' && $matrixMode === 'roles')
                <div class="relative w-40 sm:w-52 opacity-40 pointer-events-none select-none">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="search" disabled tabindex="-1" placeholder="بحث..."
                           class="w-full h-[34px] bg-slate-50 border border-slate-200 rounded-lg pr-8 pl-2 text-xs text-slate-400 placeholder-slate-400">
                </div>
            @endif
        </x-slot:search>

        @if($activeTab === 'users')
            <x-slot:filter>
                <x-subnav-action id="users-filter-float"
                                 onclick="toggleUsersFilters(this)"
                                 aria-controls="users-adv-filters"
                                 aria-expanded="{{ $activeUserFilterCount > 0 ? 'true' : 'false' }}"
                                 :variant="$activeUserFilterCount > 0 ? 'primary-soft' : 'secondary'"
                                 :badge="$activeUserFilterCount > 0 ? $activeUserFilterCount : null"
                                 icon="fa-solid fa-sliders" label="تصفية"
                                 title="تصفية المستخدمين حسب الدور والنطاق والحالة" />
            </x-slot:filter>
        @endif

        @if($activeTab === 'matrix' && $matrixMode === 'roles' && $activeRole)
            @php
                $canDeleteRoles = \App\Models\AppUser::canCurrent('roles.delete');
                $isStandardRole = array_key_exists($activeRole->role_code, \App\Support\StaffConstants::ROLE_PROFILES);
                $roleUsersCount = (int) ($activeRole->users_count ?? 0);
                $canDeleteActiveRole = $canDeleteRoles && ! $isStandardRole && $roleUsersCount === 0;
            @endphp
            @if($canDeleteActiveRole)
                <x-slot:delete>
                    @php $roleIsActive = (bool) ($activeRole->is_active ?? true); @endphp
                    <form id="role-delete-form" method="POST"
                          action="{{ route('users.roles.destroy', $activeRole->role_id) }}"
                          data-confirm="تأكيد {{ $roleIsActive ? 'تعطيل' : 'إعادة تفعيل' }} الدور [{{ $activeRole->role_name }}]؟"
                          data-live-form="users"
                          class="m-0 inline-flex">
                        @csrf
                        @method('DELETE')
                        <x-subnav-action type="submit" :variant="$roleIsActive ? 'danger' : 'secondary'" :icon="$roleIsActive ? 'fa-solid fa-ban' : 'fa-solid fa-circle-check text-emerald-600'" :label="$roleIsActive ? 'تعطيل' : 'تفعيل'" :title="$roleIsActive ? 'تعطيل الدور (نشط = 0)' : 'إعادة تفعيل الدور (نشط = 1)'" />
                    </form>
                </x-slot:delete>
            @endif
            @if(\App\Models\AppUser::canCurrent('roles.update'))
                <x-slot:edit>
                    <x-subnav-action onclick="openModal('modal-edit-role')" icon="fa-solid fa-pen-to-square" label="تعديل" title="تعديل الدور" />
                </x-slot:edit>
            @endif
        @endif

        @if($activeTab === 'users')
            @if(\App\Models\AppUser::canCurrent('users.update|roles.update'))
                <x-slot:preview>
                    <x-subnav-action id="user-header-perms-btn" :disabled="true" icon="fa-solid fa-key" label="الصلاحيات" title="إدارة الصلاحيات الاستثنائية للمستخدم المحدد" />
                </x-slot:preview>
            @endif
            @if(\App\Models\AppUser::canCurrent('users.delete'))
                <x-slot:delete>
                    <x-subnav-action id="user-header-delete-btn" :disabled="true" variant="danger" icon="fa-solid fa-ban" label="تعطيل" title="تعطيل المستخدم المحدد (نشط = 0)" />
                </x-slot:delete>
            @endif
            @if(\App\Models\AppUser::canCurrent('users.update'))
                <x-slot:edit>
                    <x-subnav-action id="user-header-edit-btn" :disabled="true" icon="fa-solid fa-pen-to-square" label="تعديل" title="تعديل المستخدم المحدد" />
                </x-slot:edit>
            @endif
            @if(\App\Models\AppUser::canCurrent('users.create'))
                <x-slot:add>
                    <x-subnav-action onclick="openModal('modal-create-user')" variant="primary" icon="fa-solid fa-plus" label="إضافة" title="إضافة مستخدم جديد" />
                </x-slot:add>
            @endif
        @elseif($activeTab === 'matrix' && \App\Models\AppUser::canCurrent('roles.create'))
            <x-slot:add>
                <x-subnav-action onclick="openModal('modal-create-role')" variant="primary" icon="fa-solid fa-plus" label="إضافة" title="إضافة دور جديد" />
            </x-slot:add>
        @endif

        @if($isUsersMatrixUserMode)
            <x-slot:actions>
                @if($activeMatrixUser && \App\Models\AppUser::canCurrent('users.update|roles.update'))
                    <x-subnav-action type="submit" form="matrix-permissions-form" variant="primary" icon="fa-solid fa-floppy-disk" label="حفظ" title="حفظ الصلاحيات" />
                @else
                    <x-subnav-action variant="primary" :disabled="true" icon="fa-solid fa-floppy-disk" label="حفظ" title="اختر مستخدماً لحفظ الصلاحيات" />
                @endif
            </x-slot:actions>
        @endif
    </x-subnav-toolbar>
@endsection

@section('content')
<div id="users-workspace" data-live-url="{{ request()->fullUrl() }}" class="flex-1 flex flex-col gap-1.5 lg:min-h-0 lg:overflow-hidden pb-2 lg:pb-0">
    @include('users.partials._workspace')
</div>

<!-- ============================================================== -->
<!-- 4. النوافذ المنبثقة: إنشاء مستخدم / تعديل مستخدم / مصفوفة الأدوار -->
<!-- ============================================================== -->

<x-modal id="modal-create-user" title="حساب جديد" icon="fa-solid fa-user-plus" maxWidth="max-w-2xl">
        <form method="POST" action="{{ route('users.store') }}" data-live-form="users" data-live-modal="modal-create-user" class="p-3.5 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="role_driven" value="0">
            @include('users.partials._user_form_fields', ['prefix' => 'create', 'roles' => $roles, 'units' => $units])
            <x-modal-footer closeId="modal-create-user" submitLabel="حفظ" submitIcon="" />
        </form>
</x-modal>

<x-modal id="modal-edit-user" title="تعديل الحساب" icon="fa-solid fa-user-pen" headerClass="bg-slate-900 text-white" maxWidth="max-w-2xl">
        <form id="form-edit-user" method="POST" action="" data-live-form="users" data-live-modal="modal-edit-user" class="p-3.5 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <input type="hidden" name="role_driven" value="0">
            @include('users.partials._user_form_fields', ['prefix' => 'edit', 'roles' => $roles, 'units' => $units])
            <x-modal-footer closeId="modal-edit-user" submitLabel="حفظ" submitIcon="" />
        </form>
</x-modal>


@php
    $usersPageConfig = [
        'empSearchUrl' => route('users.employees_search'),
        'coreRoleCodes' => array_keys(\App\Support\StaffConstants::ROLE_PROFILES),
        'selfPermissions' => \App\Support\StaffConstants::ROLE_DEFAULT_PERMISSIONS['EMPLOYEE_SELF'],
        'unitScopedLevels' => \App\Support\StaffConstants::UNIT_SCOPED_LEVELS,
        'rootUnitId' => $rootUnitId ?? \App\Models\OrganizationalUnit::rootUnitId(),
    ];
@endphp
<script type="application/json" id="users-page-config">
@json($usersPageConfig)
</script>
@endsection
