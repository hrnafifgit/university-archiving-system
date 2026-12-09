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
        if ($code === 'SUPER_ADMIN') {
            return ['cls' => 'bg-amber-50 text-amber-900 border-amber-400 ring-1 ring-amber-200/70', 'icon' => 'fa-crown text-amber-600'];
        }
        if (str_contains($code, 'ADMIN') || str_starts_with($code, 'UNIV_')) {
            return ['cls' => 'bg-primary/10 text-primary border-primary/40 ring-1 ring-primary/15', 'icon' => 'fa-user-shield text-primary'];
        }
        if (str_contains($code, 'FACULTY') || str_contains($code, 'DEPT') || str_contains($code, 'UNIT')) {
            return ['cls' => 'bg-sky-50 text-sky-800 border-sky-300', 'icon' => 'fa-building-user text-sky-600'];
        }

        return ['cls' => 'bg-emerald-50 text-emerald-800 border-emerald-300', 'icon' => 'fa-user-tag text-emerald-600'];
    };
    $projectUserPayload = static function (\App\Models\AppUser $userItem): array {
        $userAttrs = $userItem->getAttributes();

        return [
            'user_id' => $userItem->user_id,
            'username' => $userItem->username,
            'full_name' => array_key_exists('full_name', $userAttrs) ? $userAttrs['full_name'] : $userItem->employee?->full_name_ar,
            'email' => array_key_exists('email', $userAttrs) ? $userAttrs['email'] : null,
            'is_active' => (bool) $userItem->is_active,
            'scope_level' => $userItem->scope_level,
            'scope_unit_id' => $userItem->scope_unit_id,
            'is_unit_manager' => (bool) $userItem->is_unit_manager,
            'allowed_staff_types' => $userItem->allowed_staff_types,
            'data_domain' => $userItem->data_domain,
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
    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-1.5 flex-auto min-w-0 max-w-full text-xs select-none">
        <div id="toolbar-matrix-actions" class="flex flex-wrap items-center justify-end gap-1 shrink-0 max-w-full {{ $activeTab === 'matrix' ? '' : 'hidden' }}">
            @if(\App\Models\AppUser::canCurrent('roles.create'))
                <button type="button" onclick="openModal('modal-create-role')"
                        class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] border bg-white text-slate-700 border-slate-200 hover:bg-slate-50">
                    <i class="fa-solid fa-plus text-sm text-primary"></i>
                    <span class="text-[11px] leading-tight">إضافة دور</span>
                </button>
            @endif

            @if($matrixMode === 'roles' && $activeRole)
                @php
                    $canDeleteRoles = \App\Models\AppUser::canCurrent('roles.delete');
                    $isStandardRole = array_key_exists($activeRole->role_code, \App\Support\StaffConstants::ROLE_PROFILES);
                    $roleUsersCount = (int) ($activeRole->users_count ?? 0);
                    $canDeleteActiveRole = $canDeleteRoles && ! $isStandardRole && $roleUsersCount === 0;
                @endphp
                @if(\App\Models\AppUser::canCurrent('roles.update'))
                    <button type="button" onclick="openModal('modal-edit-role')"
                            class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] border bg-white text-slate-700 border-slate-200 hover:bg-slate-50">
                        <i class="fa-solid fa-pen-to-square text-sm text-slate-600"></i>
                        <span class="text-[11px] leading-tight">تعديل الدور</span>
                    </button>
                @endif

                @if($canDeleteActiveRole)
                    <form id="role-delete-form" method="POST"
                          action="{{ route('users.roles.destroy', $activeRole->role_id) }}"
                          data-confirm="تأكيد حذف الدور [{{ $activeRole->role_name }}] نهائياً؟"
                          class="m-0 inline-flex">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] border bg-white text-rose-600 border-rose-200 hover:bg-rose-50">
                            <i class="fa-solid fa-trash-can text-sm"></i>
                            <span class="text-[11px] leading-tight">حذف الدور</span>
                        </button>
                    </form>
                @else
                    <button type="button"
                            disabled
                            class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap min-w-[60px] border bg-slate-50 text-slate-400 border-slate-200 cursor-not-allowed"
                            title="{{ $isStandardRole ? 'لا يمكن حذف الأدوار الأساسية المحمية' : ($roleUsersCount > 0 ? 'انقل المستخدمين المرتبطين بهذا الدور أولاً قبل حذفه' : 'ليست لديك صلاحية حذف الأدوار') }}">
                        <i class="fa-solid fa-lock text-sm"></i>
                        <span class="text-[11px] leading-tight">حذف الدور</span>
                    </button>
                @endif
            @endif

            @if($activeTab === 'matrix')
                @if(\App\Models\AppUser::current()?->hasPermission('users.create'))
                    <button type="button" onclick="openModal('modal-create-user')"
                            class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] border bg-primary text-white border-primary shadow-2xs">
                        <i class="fa-solid fa-plus text-sm"></i>
                        <span class="text-[11px] leading-tight">مستخدم</span>
                    </button>
                @endif
            @endif
        </div>

        <!-- التبويبات الرئيسية -->
        <div class="inline-flex items-center gap-1.5 shrink-0 max-w-full">
            <button type="button" id="tab-btn-users" onclick="switchUsersTab('users')"
                    class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] border {{ $activeTab === 'users' ? 'bg-primary text-white border-primary shadow-2xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                <i class="fa-solid fa-users text-sm"></i>
                <span class="text-[11px] leading-tight">المستخدمون</span>
            </button>
            @if($canViewPermissionsMatrix)
                <button type="button" id="tab-btn-matrix" onclick="switchUsersTab('matrix')"
                        class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] border {{ $activeTab === 'matrix' ? 'bg-primary text-white border-primary shadow-2xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                    <i class="fa-solid fa-table-cells text-sm"></i>
                    <span class="text-[11px] leading-tight">الصلاحيات</span>
                </button>
            @endif
        </div>

        <div id="toolbar-matrix-controls" class="order-first flex items-center gap-1.5 min-w-0 max-w-full {{ $activeTab === 'matrix' && $matrixMode !== 'roles' ? '' : 'hidden' }}">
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
                               class="w-full bg-slate-50 border border-slate-300 rounded-md pr-2.5 pl-12 py-1 text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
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

        <!-- أدوات تبويب المستخدمين -->
        <div id="toolbar-users-controls" class="flex flex-wrap items-center justify-end gap-1.5 max-w-full {{ $activeTab === 'users' ? '' : 'hidden' }}">
            @if($activeTab === 'users')
                <div class="relative min-w-[140px] flex-1 sm:flex-none sm:w-48">
                    <input type="text" name="search" form="users-filter-form" value="{{ request('search') }}" data-auto-filter
                           placeholder="بحث بالاسم أو المستخدم..."
                           class="w-full h-[34px] bg-white border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary font-medium rounded-lg">
                    <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                </div>
                @if($users)
                    <span class="h-[34px] min-w-[72px] px-2.5 inline-flex items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600">
                        {{ number_format((int) $users->total()) }} نتيجة
                    </span>
                @endif
            @endif
            <x-button id="users-filter-float"
                    type="button"
                    :variant="$activeUserFilterCount > 0 ? 'primary-soft' : 'secondary'"
                    size="xs"
                    onclick="toggleUsersFilters(this)"
                    aria-controls="users-adv-filters"
                    aria-expanded="{{ $activeUserFilterCount > 0 ? 'true' : 'false' }}"
                    class="h-[34px] px-2.5 text-xs gap-1.5 rounded-lg {{ $activeUserFilterCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}"
                    title="تصفية المستخدمين حسب الدور والنطاق والحالة">
                <i class="fa-solid fa-sliders text-compact"></i>
                <span>تصفية</span>
                @if($activeUserFilterCount > 0)
                    <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeUserFilterCount }}</span>
                @endif
            </x-button>
        </div>

        <div id="toolbar-users-actions" class="flex items-center gap-1.5 shrink-0">
            @if($activeTab === 'users' && \App\Models\AppUser::canCurrent('users.create'))
                <button type="button" onclick="openModal('modal-create-user')"
                        class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] bg-primary text-white border border-primary shadow-2xs">
                    <i class="fa-solid fa-plus text-sm"></i>
                    <span class="text-[11px] leading-tight">مستخدم</span>
                </button>
            @elseif($activeTab === 'matrix' && (($matrixMode === 'roles' && $activeRole && \App\Models\AppUser::canCurrent('roles.update')) || ($matrixMode === 'users' && $activeMatrixUser && \App\Models\AppUser::canCurrent('users.update|roles.update'))))
                <button type="submit" form="matrix-permissions-form"
                        class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 cursor-pointer whitespace-nowrap min-w-[60px] border bg-primary text-white border-primary shadow-2xs">
                    <i class="fa-solid fa-floppy-disk text-sm"></i>
                    <span class="text-[11px] leading-tight">حفظ الصلاحيات</span>
                </button>
            @endif
        </div>
    </div>
@endsection

@section('content')
<div id="users-workspace" class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-12 lg:pb-0">

    @if($activeTab === 'users')
    <!-- لوحة جدول المستخدمين -->
    <div id="panel-users" class="flex-1 flex flex-col lg:min-h-0 {{ $activeTab === 'users' ? '' : 'hidden' }}">

    <form id="users-filter-form" method="GET" action="{{ route('users.index') }}" class="hidden">
        @if(request()->has('tab'))
            <input type="hidden" name="tab" value="users">
        @endif
    </form>

    <!-- جدول المستخدمين -->
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">
        <!-- لوحة التصفية المتقدمة القابلة للطي -->
        <div id="users-adv-filters" class="{{ $activeUserFilterCount > 0 ? '' : 'hidden ' }}px-3 py-2 border-b border-slate-200 bg-slate-50/70 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs shrink-0">
            <div class="min-w-0">
                <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الدور الوظيفي</label>
                <select name="role_code" form="users-filter-form" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كافة الأدوار</option>
                    @foreach($roles as $r)
                        <option value="{{ $r->role_code }}" {{ request('role_code') == $r->role_code ? 'selected' : '' }}>{{ $r->role_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-0">
                <label class="block text-2xs-plus font-bold text-slate-500 mb-1">النطاق الإداري</label>
                <select name="scope_level" form="users-filter-form" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كافة النطاقات</option>
                    @foreach(($allScopeLevels ?? \App\Support\StaffConstants::assignableScopeLevels(true)) as $sKey => $sLabel)
                        <option value="{{ $sKey }}" {{ request('scope_level') == $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-0">
                <label class="block text-2xs-plus font-bold text-slate-500 mb-1">حالة الحساب</label>
                <select name="status" form="users-filter-form" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كل الحالات</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>الحسابات النشطة</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>الحسابات المعطلة</option>
                </select>
            </div>
            @if($hasAnyUserFilter)
                <div class="sm:col-span-3 flex justify-end">
                    <x-button :href="route('users.index', ['tab' => 'users'])" variant="secondary" size="xs"
                              class="rounded-md text-slate-600 hover:bg-slate-100"
                              title="إلغاء التصفية" icon="fa-solid fa-rotate-left text-2xs-plus">
                        إلغاء التصفية
                    </x-button>
                </div>
            @endif
        </div>
        <!-- بطاقات الهاتف -->
        <div class="md:hidden divide-y divide-slate-100">
            @forelse($users as $u)
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-mono font-bold text-slate-900 flex items-center gap-1.5">
                                <span class="truncate">{{ $u->username }}</span>
                                @if($u->username === 'admin')
                                    <span class="text-2xs font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200">رئيسي</span>
                                @endif
                            </div>
                            <div class="text-compact text-slate-500 truncate mt-0.5">
                                @if($u->employee)
                                    <a href="{{ route('employees.show', $u->employee->employee_id) }}" class="text-primary hover:underline font-semibold" target="_blank">{{ $u->employee->full_name_ar }}</a>
                                @else
                                    <span class="text-slate-400">غير مرتبط بكادر</span>
                                @endif
                            </div>
                        </div>
                        <span class="shrink-0" title="{{ $u->is_active ? 'نشط' : 'معطل' }}">
                            <i class="fa-solid {{ $u->is_active ? 'fa-circle-check text-primary' : 'fa-circle-xmark text-rose-500' }} text-sm"></i>
                        </span>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        @foreach($u->roles as $role)
                            @php $rb = $roleBadgeMeta($role); @endphp
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-2xs-plus font-bold border {{ $rb['cls'] }}">
                                <i class="fa-solid {{ $rb['icon'] }} text-2xs"></i>
                                <span>{{ $role->role_name }}</span>
                            </span>
                        @endforeach
                        @if($u->directPermissions->count() > 0)
                            <span class="px-2 py-0.5 rounded-md text-2xs-plus font-semibold bg-slate-50 text-slate-600 border border-slate-200">+{{ $u->directPermissions->count() }} استثنائية</span>
                        @endif
                    </div>

                    <div class="flex items-center justify-between text-compact text-slate-500 pt-1 border-t border-slate-100">
                        <span>{{ match($u->scope_level) { 'system' => 'نظام شامل', 'university' => 'الجامعة', 'faculty' => 'الكلية', 'department' => 'القسم', 'unit' => 'وحدة', default => 'ذاتي' } }} · {{ $u->scopeUnit?->unit_name_ar ?? '—' }} · {{ $u->staff_types_label }}</span>
                        <div class="flex items-center gap-1">
                            <x-button data-update-url="{{ route('users.update', $u->user_id) }}" :data-user="json_encode($projectUserPayload($u), JSON_UNESCAPED_UNICODE)" onclick="openModal('modal-edit-user'); window.openEditUserModal?.(this)" variant="ghost" size="icon-xs" class="border border-slate-200 hover:text-slate-900" icon="fa-solid fa-pen-to-square" title="تعديل" />
                            <x-button :href="route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id])" variant="ghost" size="icon-xs" class="border border-slate-200 hover:text-slate-900" icon="fa-solid fa-key" title="إدارة الصلاحيات الاستثنائية في مصفوفة الصلاحيات" />
                            @if($u->username !== 'admin')
                                <form method="POST" action="{{ route('users.toggle', $u->user_id) }}" class="inline">
                                    @csrf
                                    <x-button type="submit" variant="ghost" size="icon-xs" class="border border-slate-200 hover:text-slate-900" icon="fa-solid {{ $u->is_active ? 'fa-ban' : 'fa-check' }}" title="{{ $u->is_active ? 'تعطيل' : 'تفعيل' }}" />
                                </form>
                                <x-delete-button :action="route('users.destroy', $u->user_id)" confirm="تأكيد حذف حساب المستخدم [{{ $u->username }}] نهائياً؟" title="حذف" />
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-10 text-center text-slate-400 font-medium px-4">
                    <i class="fa-solid fa-users text-3xl text-slate-300 mb-2 block"></i>
                    لا توجد حسابات مطابقة لمعايير البحث.
                </div>
            @endforelse
        </div>

        <!-- جدول الديسكتوب الرسمي -->
        <div class="hidden md:block flex-1 overflow-x-auto overflow-y-auto no-scrollbar min-h-0">
            <table class="w-full table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                    <tr>
                        <th class="py-2.5 px-3 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-3 w-36 text-slate-900">اسم المستخدم</th>
                        <th class="py-2.5 px-3 w-44 text-slate-700">الكادر المرتبط</th>
                        <th class="py-2.5 px-3 w-44 text-slate-700">الأدوار</th>
                        <th class="py-2.5 px-3 w-28 text-slate-700">نطاق الوصول</th>
                        <th class="py-2.5 px-3 text-slate-700">الوحدة التنظيمية</th>
                        <th class="py-2.5 px-3 w-20 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-3 w-32 text-center text-slate-700">آخر دخول</th>
                        <th class="py-2.5 px-3 w-40 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800">
                    @forelse($users as $index => $u)
                        <tr class="hover:bg-slate-50/80 transition {{ $loop->iteration % 2 == 0 ? 'bg-slate-50/30' : 'bg-white' }}">
                            <td class="py-2.5 px-3 text-center text-slate-400 font-mono">{{ ($users->firstItem() ?? 1) + $loop->index }}</td>
                            <td class="py-2.5 px-3 font-mono font-bold text-slate-900 truncate">
                                {{ $u->username }}
                                @if($u->username === 'admin')
                                    <span class="text-2xs font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200 mr-1">رئيسي</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 max-w-0 truncate">
                                @if($u->employee)
                                    <a href="{{ route('employees.show', $u->employee->employee_id) }}" class="text-primary hover:underline font-bold truncate block" target="_blank" title="{{ $u->employee->full_name_ar }}">
                                        {{ $u->employee->full_name_ar }}
                                    </a>
                                @else
                                    <span class="text-slate-400 font-normal">غير مرتبط</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($u->roles as $role)
                                        @php $rb = $roleBadgeMeta($role); @endphp
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-compact font-bold border {{ $rb['cls'] }}"
                                              title="{{ $role->description ?: $role->role_code }}">
                                            <i class="fa-solid {{ $rb['icon'] }} text-2xs"></i>
                                            <span>{{ $role->role_name }}</span>
                                        </span>
                                    @endforeach
                                    @if($u->directPermissions->count() > 0)
                                        <span class="px-1.5 py-0.5 rounded-md text-2xs-plus font-medium bg-slate-50 text-slate-600 border border-slate-200" title="صلاحيات استثنائية إضافية (منح مباشر)">
                                            +{{ $u->directPermissions->count() }} استثنائية
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 whitespace-nowrap">
                                {{ match($u->scope_level) {
                                    'system'     => 'نظام شامل',
                                    'university' => 'الجامعة',
                                    'faculty'    => 'الكلية',
                                    'department' => 'القسم',
                                    'unit'       => 'وحدة',
                                    default      => 'ذاتي'
                                } }}
                                <span class="block text-2xs text-slate-500 font-normal truncate" title="{{ $u->staff_types_label }}">{{ $u->staff_types_label }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="{{ $u->scopeUnit?->unit_name_ar ?? '' }}">
                                <span>{{ $u->scopeUnit?->unit_name_ar ?? '—' }}</span>
                                @if($u->is_unit_manager && $u->scopeUnit)
                                    <span class="mr-1 px-1.5 py-0.5 rounded text-2xs font-bold bg-amber-50 text-amber-800 border border-amber-200">مدير الوحدة</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <i class="fa-solid {{ $u->is_active ? 'fa-circle-check text-primary' : 'fa-circle-xmark text-rose-500' }} text-sm" title="{{ $u->is_active ? 'نشط' : 'معطل' }}"></i>
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-compact text-slate-500 whitespace-nowrap">
                                {{ $u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1">
                                    @if(\App\Models\AppUser::canCurrent('users.update'))
                                        <x-button data-update-url="{{ route('users.update', $u->user_id) }}" :data-user="json_encode($projectUserPayload($u), JSON_UNESCAPED_UNICODE)" onclick="openModal('modal-edit-user'); window.openEditUserModal?.(this)" variant="ghost" size="icon-xs" class="border border-slate-200 hover:text-slate-900" icon="fa-solid fa-pen-to-square" title="تعديل المستخدم والأدوار" />
                                    @endif
                                    @if(\App\Models\AppUser::canCurrent('users.update|roles.update'))
                                        <x-button :href="route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id])" variant="ghost" size="icon-xs" class="border border-slate-200 hover:text-slate-900" icon="fa-solid fa-key" title="إدارة الصلاحيات الاستثنائية في مصفوفة الصلاحيات" />
                                    @endif

                                    @if($u->username !== 'admin')
                                        @if(\App\Models\AppUser::canCurrent('users.update'))
                                            <form method="POST" action="{{ route('users.toggle', $u->user_id) }}" class="inline">
                                                @csrf
                                                <x-button type="submit" variant="ghost" size="icon-xs" class="border border-slate-200 hover:text-slate-900" icon="fa-solid {{ $u->is_active ? 'fa-ban' : 'fa-check' }}" title="{{ $u->is_active ? 'تعطيل الحساب' : 'تفعيل الحساب' }}" />
                                            </form>
                                        @endif

                                        @if(\App\Models\AppUser::canCurrent('users.delete'))
                                            <x-delete-button :action="route('users.destroy', $u->user_id)" confirm="تأكيد حذف حساب المستخدم [{{ $u->username }}] نهائياً؟" title="حذف" />
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400 font-medium">
                                <i class="fa-solid fa-users text-3xl text-slate-300 mb-2 block"></i>
                                لا توجد حسابات مطابقة لمعايير البحث.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users && $users->hasPages())
            <div class="px-3 py-2 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2 text-compact shrink-0 select-none">
                <span class="text-slate-500 font-mono">
                    صفحة <strong class="text-slate-800">{{ $users->currentPage() }}</strong> من <strong class="text-slate-800">{{ $users->lastPage() }}</strong>
                    <span class="text-slate-400">({{ number_format($users->total()) }} مستخدم)</span>
                </span>
                <div class="flex items-center gap-1.5">
                    @if($users->onFirstPage())
                        <span class="px-2.5 py-1 rounded border border-slate-200 bg-white/60 text-slate-400 cursor-not-allowed">السابق</span>
                    @else
                        <a href="{{ $users->previousPageUrl() }}" class="px-2.5 py-1 rounded border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition">السابق</a>
                    @endif
                    @if($users->hasMorePages())
                        <a href="{{ $users->nextPageUrl() }}" class="px-2.5 py-1 rounded border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition">التالي</a>
                    @else
                        <span class="px-2.5 py-1 rounded border border-slate-200 bg-white/60 text-slate-400 cursor-not-allowed">التالي</span>
                    @endif
                </div>
            </div>
        @endif
        <x-browse-cap-banner
            :capReached="$usersCapReached ?? false"
            :actualTotal="$usersActualTotal ?? 0"
            searchTarget="input[name='search'][form='users-filter-form']" />
    </div>
    </div>
    @else
    <!-- لوحة مصفوفة الصلاحيات -->
    <div id="panel-matrix" class="flex-1 flex flex-col lg:min-h-0">
        @include('users.partials._permissions_matrix')
    </div>
    @endif

</div>

<!-- ============================================================== -->
<!-- 4. النوافذ المنبثقة: إنشاء مستخدم / تعديل مستخدم / مصفوفة الأدوار -->
<!-- ============================================================== -->

<x-modal id="modal-create-user" title="حساب جديد" icon="fa-solid fa-user-plus" maxWidth="max-w-2xl">
        <form method="POST" action="{{ route('users.store') }}" class="p-3.5 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="role_driven" value="0">
            @include('users.partials._user_form_fields', ['prefix' => 'create', 'roles' => $roles, 'units' => $units])
            <x-modal-footer closeId="modal-create-user" submitLabel="حفظ" submitIcon="" />
        </form>
</x-modal>

<x-modal id="modal-edit-user" title="تعديل الحساب" icon="fa-solid fa-user-pen" headerClass="bg-slate-900 text-white" maxWidth="max-w-2xl">
        <form id="form-edit-user" method="POST" action="" class="p-3.5 space-y-3 text-xs">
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
