@extends('layouts.app')

@section('title', 'جامعة إب - إدارة المستخدمين والصلاحيات الهرمية')

@php
    $activeRole = $roles->firstWhere('role_id', $selectedRoleId) ?? $roles->first();
    $activeUserFilterCount = collect(['role_code', 'scope_level', 'status'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
    $hasAnyUserFilter = $activeUserFilterCount > 0 || request()->filled('search');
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
        <!-- التبويبات الرئيسية -->
        <div class="w-full sm:w-auto grid grid-cols-2 sm:inline-flex items-center bg-slate-100 p-0.5 rounded-md border border-slate-200 shrink-0 max-w-full">
            <button type="button" id="tab-btn-users" onclick="switchUsersTab('users')"
                    class="justify-center px-2 py-1 rounded text-[11.5px] font-bold transition flex items-center gap-1 cursor-pointer whitespace-nowrap {{ $activeTab === 'users' ? 'bg-primary text-white shadow-xs' : 'text-slate-700 hover:text-slate-900' }}">
                <i class="fa-solid fa-users text-[10px]"></i>
                <span>المستخدمون</span>
            </button>
            <button type="button" id="tab-btn-matrix" onclick="switchUsersTab('matrix')"
                    class="justify-center px-2 py-1 rounded text-[11.5px] font-bold transition flex items-center gap-1 cursor-pointer whitespace-nowrap {{ $activeTab === 'matrix' ? 'bg-primary text-white shadow-xs' : 'text-slate-700 hover:text-slate-900' }}">
                <i class="fa-solid fa-table-cells text-[10px]"></i>
                <span>مصفوفة الصلاحيات</span>
            </button>
        </div>

        <!-- أدوات تبويب المستخدمين -->
        <div id="toolbar-users-controls" class="flex flex-wrap items-center gap-1 flex-1 min-w-[180px] sm:flex-initial sm:min-w-0 max-w-full {{ $activeTab === 'users' ? '' : 'hidden' }}">
            <form id="users-filter-form" method="GET" action="{{ route('users.index') }}" class="m-0 flex items-center gap-1 flex-1 min-w-0 sm:flex-initial">
                <div class="relative flex-1 min-w-[110px] sm:flex-none sm:w-40 xl:w-44">
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                           placeholder="بحث بالاسم أو الكادر..."
                           class="w-full bg-slate-50 border border-slate-300 pr-2.5 pl-8 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                    <i class="fa-solid fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>

                <button type="button"
                        onclick="document.getElementById('users-adv-filters')?.classList.toggle('hidden')"
                        class="inline-flex items-center gap-1 px-2 py-1 rounded-md border text-xs font-bold cursor-pointer transition whitespace-nowrap shrink-0 {{ $activeUserFilterCount > 0 ? 'bg-primary/10 border-primary/40 text-primary' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' }}"
                        title="تصفية حسب الدور أو النطاق أو الحالة">
                    <i class="fa-solid fa-sliders text-[10.5px]"></i>
                    <span>تصفية</span>
                    @if($activeUserFilterCount > 0)
                        <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-[10px]">{{ $activeUserFilterCount }}</span>
                    @endif
                </button>

                @if($hasAnyUserFilter)
                    <a href="{{ route('users.index') }}" class="bg-white hover:bg-slate-100 text-slate-600 font-bold py-1 px-1.5 rounded-md text-xs transition border border-slate-300 shrink-0" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left text-[10.5px]"></i>
                    </a>
                @endif
            </form>
        </div>

        <div id="toolbar-users-actions" class="flex items-center gap-1.5 shrink-0 {{ $activeTab === 'users' ? '' : 'hidden' }}">
            <span class="hidden sm:inline-flex items-center gap-1 bg-primary/5 border border-primary/20 text-slate-800 font-bold px-2 py-1 rounded-md font-mono text-[11px] whitespace-nowrap" title="المستخدمون النشطون من الإجمالي">
                <i class="fa-solid fa-users text-gold text-[10px]"></i>
                <span class="text-primary">{{ $stats['active_users'] }}</span>/<span class="text-slate-600">{{ $stats['total_users'] }}</span>
            </span>
            <button type="button" onclick="openModal('modal-create-user')" class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1 rounded-md text-xs transition flex items-center gap-1 shadow-xs cursor-pointer whitespace-nowrap">
                <i class="fa-solid fa-plus text-[11px]"></i> مستخدم جديد
            </button>
        </div>

        <!-- أدوات تبويب مصفوفة الصلاحيات -->
        <div id="toolbar-matrix-controls" class="basis-full sm:basis-auto flex flex-wrap items-center gap-1.5 min-w-0 max-w-full {{ $activeTab === 'matrix' ? '' : 'hidden' }}">
            <div class="inline-flex items-center bg-slate-100 p-0.5 rounded-md border border-slate-200 shrink-0">
                <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $activeRole?->role_id]) }}"
                   onclick="event.preventDefault(); loadMatrixSection(this.href)"
                   class="px-2 py-0.5 rounded text-[11.5px] font-bold transition whitespace-nowrap {{ $matrixMode === 'roles' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                    الأدوار
                </a>
                <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $activeMatrixUser?->user_id]) }}"
                   onclick="event.preventDefault(); loadMatrixSection(this.href)"
                   class="px-2 py-0.5 rounded text-[11.5px] font-bold transition whitespace-nowrap {{ $matrixMode === 'users' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                    صلاحيات المستخدمين
                </a>
            </div>

            @if($matrixMode === 'roles')
                <select onchange="if(this.value) loadMatrixSection(this.value)"
                        aria-label="اختر الدور الوظيفي"
                        class="flex-1 min-w-[130px] sm:flex-none sm:w-44 bg-slate-50 border border-slate-300 rounded-md px-2 py-1 text-xs font-bold text-slate-800 focus:outline-none focus:border-primary max-w-full">
                    @foreach($roles as $r)
                        <option value="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $r->role_id]) }}"
                                {{ $activeRole && $activeRole->role_id === $r->role_id ? 'selected' : '' }}>
                            {{ $r->role_name }}
                        </option>
                    @endforeach
                </select>
            @else
                <div id="matrix-user-search-box" class="relative flex-1 min-w-[140px] sm:flex-none sm:w-48">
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
                        <button type="button"
                                onclick="clearMatrixUserSearch()"
                                title="مسح البحث"
                                class="absolute left-7 text-slate-400 hover:text-slate-600 px-1 py-0.5 cursor-pointer">
                            <i class="fa-solid fa-xmark text-[10.5px]"></i>
                        </button>
                        <i class="fa-solid fa-magnifying-glass absolute left-2.5 text-slate-400 text-[11px] pointer-events-none"></i>
                    </div>
                    <div id="matrix-user-search-results"
                         class="hidden absolute right-0 top-full mt-1 w-max min-w-full max-w-[90vw] bg-white border border-slate-200 rounded-lg shadow-lg max-h-64 overflow-y-auto z-40 divide-y divide-slate-100">
                    </div>
                </div>
            @endif
        </div>

        <div id="toolbar-matrix-actions" class="basis-full sm:basis-auto flex flex-wrap items-center justify-end gap-1 shrink-0 max-w-full {{ $activeTab === 'matrix' ? '' : 'hidden' }}">
            <button type="button" onclick="openModal('modal-create-role')"
                    class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold px-2 py-1 rounded-md transition flex items-center gap-1 cursor-pointer whitespace-nowrap">
                <i class="fa-solid fa-plus text-[10.5px] text-primary"></i>
                <span>إضافة دور</span>
            </button>

            @if($matrixMode === 'roles' && $activeRole)
                <button type="button"
                        data-update-url="{{ route('users.roles.update', $activeRole->role_id) }}"
                        data-role='@json($activeRole)'
                        onclick="openEditRoleModal(this)"
                        class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold px-2 py-1 rounded-md transition flex items-center gap-1 cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-pen-to-square text-[10.5px]"></i>
                    <span>تعديل الدور</span>
                </button>

                @if(!array_key_exists($activeRole->role_code, \App\Support\StaffConstants::ROLE_PROFILES))
                    <form method="POST" action="{{ route('users.roles.destroy', $activeRole->role_id) }}"
                          data-confirm="تأكيد حذف الدور [{{ $activeRole->role_name }}] نهائياً؟"
                          class="inline m-0">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-bold px-2 py-1 rounded-md transition flex items-center gap-1 cursor-pointer whitespace-nowrap">
                            <i class="fa-solid fa-trash-can text-[10.5px]"></i>
                            <span>حذف</span>
                        </button>
                    </form>
                @endif
            @endif

            @if(($matrixMode === 'roles' && $activeRole) || ($matrixMode === 'users' && $activeMatrixUser))
                <button type="submit" form="matrix-permissions-form"
                        class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1 rounded-md transition flex items-center gap-1 shadow-xs cursor-pointer whitespace-nowrap">
                    <i class="fa-solid fa-floppy-disk text-[10.5px]"></i>
                    <span>حفظ الصلاحيات</span>
                </button>
            @endif
        </div>
    </div>
@endsection

@section('content')
<div id="users-workspace" class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    <!-- لوحة جدول المستخدمين -->
    <div id="panel-users" class="flex-1 flex flex-col lg:min-h-0 {{ $activeTab === 'users' ? '' : 'hidden' }}">

    <!-- جدول المستخدمين -->
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">
        <!-- لوحة التصفية المتقدمة القابلة للطي -->
        <div id="users-adv-filters" class="{{ $activeUserFilterCount > 0 ? '' : 'hidden ' }}px-3 py-2 border-b border-slate-200 bg-slate-50/70 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs shrink-0">
            <div class="min-w-0">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">الدور الوظيفي</label>
                <select name="role_code" form="users-filter-form" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كافة الأدوار</option>
                    @foreach($roles as $r)
                        <option value="{{ $r->role_code }}" {{ request('role_code') == $r->role_code ? 'selected' : '' }}>{{ $r->role_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-0">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">النطاق الإداري</label>
                <select name="scope_level" form="users-filter-form" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كافة النطاقات</option>
                    <option value="system" {{ request('scope_level') == 'system' ? 'selected' : '' }}>نظام شامل</option>
                    <option value="university" {{ request('scope_level') == 'university' ? 'selected' : '' }}>الجامعة</option>
                    <option value="faculty" {{ request('scope_level') == 'faculty' ? 'selected' : '' }}>الكلية</option>
                    <option value="department" {{ request('scope_level') == 'department' ? 'selected' : '' }}>القسم</option>
                    <option value="self" {{ request('scope_level') == 'self' ? 'selected' : '' }}>ذاتي</option>
                </select>
            </div>

            <div class="min-w-0">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">حالة الحساب</label>
                <select name="status" form="users-filter-form" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كل الحالات</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>الحسابات النشطة</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>الحسابات المعطلة</option>
                </select>
            </div>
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
                                    <span class="text-[10px] font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200">رئيسي</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500 truncate mt-0.5">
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

                    <div class="flex flex-wrap gap-1">
                        @foreach($u->roles as $role)
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">{{ $role->role_name }}</span>
                        @endforeach
                        @if($u->directPermissions->count() > 0)
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-slate-50 text-slate-600 border border-slate-200">+{{ $u->directPermissions->count() }} استثنائية</span>
                        @endif
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
                        <span>{{ match($u->scope_level) { 'system' => 'نظام شامل', 'university' => 'الجامعة', 'faculty' => 'الكلية', 'department' => 'القسم', default => 'ذاتي' } }} · {{ $u->scopeUnit?->unit_name_ar ?? '—' }} · {{ $u->staff_types_label }}</span>
                        <div class="flex items-center gap-1">
                            <button type="button" data-update-url="{{ route('users.update', $u->user_id) }}" data-user='@json($projectUserPayload($u))' onclick="openEditUserModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                            <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id]) }}" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer inline-flex items-center" title="إدارة الصلاحيات الاستثنائية في مصفوفة الصلاحيات">
                                <i class="fa-solid fa-key"></i>
                            </a>
                            @if($u->username !== 'admin')
                                <form method="POST" action="{{ route('users.toggle', $u->user_id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="{{ $u->is_active ? 'تعطيل' : 'تفعيل' }}">
                                        <i class="fa-solid {{ $u->is_active ? 'fa-ban' : 'fa-check' }}"></i>
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('users.destroy', $u->user_id) }}" class="inline" data-confirm="تأكيد حذف حساب المستخدم [{{ $u->username }}] نهائياً؟">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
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
        <div class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0">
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
                            <td class="py-2.5 px-3 text-center text-slate-400 font-mono">{{ $loop->iteration }}</td>
                            <td class="py-2.5 px-3 font-mono font-bold text-slate-900 truncate">
                                {{ $u->username }}
                                @if($u->username === 'admin')
                                    <span class="text-[10px] font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200 mr-1">رئيسي</span>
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
                                        <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200"
                                              title="{{ $role->description ?: $role->role_code }}">
                                            {{ $role->role_name }}
                                        </span>
                                    @endforeach
                                    @if($u->directPermissions->count() > 0)
                                        <span class="px-1.5 py-0.5 rounded text-[10.5px] font-medium bg-slate-50 text-slate-600 border border-slate-200" title="صلاحيات استثنائية إضافية (منح مباشر)">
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
                                    default      => 'ذاتي'
                                } }}
                                <span class="block text-[10px] text-slate-500 font-normal truncate" title="{{ $u->staff_types_label }}">{{ $u->staff_types_label }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="{{ $u->scopeUnit?->unit_name_ar ?? '' }}">
                                {{ $u->scopeUnit?->unit_name_ar ?? '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <i class="fa-solid {{ $u->is_active ? 'fa-circle-check text-primary' : 'fa-circle-xmark text-rose-500' }} text-sm" title="{{ $u->is_active ? 'نشط' : 'معطل' }}"></i>
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                {{ $u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1">
                                    <button type="button" data-update-url="{{ route('users.update', $u->user_id) }}" data-user='@json($projectUserPayload($u))' onclick="openEditUserModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل المستخدم والأدوار">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <a href="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id]) }}" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer inline-flex items-center" title="إدارة الصلاحيات الاستثنائية في مصفوفة الصلاحيات">
                                        <i class="fa-solid fa-key"></i>
                                    </a>

                                    @if($u->username !== 'admin')
                                        <form method="POST" action="{{ route('users.toggle', $u->user_id) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="{{ $u->is_active ? 'تعطيل الحساب' : 'تفعيل الحساب' }}">
                                                <i class="fa-solid {{ $u->is_active ? 'fa-ban' : 'fa-check' }}"></i>
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('users.destroy', $u->user_id) }}" class="inline" data-confirm="تأكيد حذف حساب المستخدم [{{ $u->username }}] نهائياً؟">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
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
    </div>
    </div>

    <!-- لوحة مصفوفة الصلاحيات -->
    <div id="panel-matrix" class="flex-1 flex flex-col lg:min-h-0 {{ $activeTab === 'matrix' ? '' : 'hidden' }}">
        @include('users.partials._permissions_matrix')
    </div>

</div>

<!-- ============================================================== -->
<!-- 4. النوافذ المنبثقة: إنشاء مستخدم / تعديل مستخدم / مصفوفة الأدوار -->
<!-- ============================================================== -->

<!-- نافذة إنشاء مستخدم جديد -->
<div id="modal-create-user" class="fixed inset-0 bg-slate-900/65 z-50 hidden flex items-center justify-center p-2.5 sm:p-4">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-primary text-white px-4 py-2.5 flex justify-between items-center shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i> حساب جديد
            </span>
            <button type="button" onclick="closeModal('modal-create-user')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('users.store') }}" class="p-3.5 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            <input type="hidden" name="role_driven" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدخول <span class="text-rose-600">*</span></label>
                    <input type="text" name="username" required maxlength="100" dir="ltr" autocomplete="off" placeholder="ahmed.ali"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">كلمة المرور <span class="text-rose-600">*</span></label>
                    <input type="password" name="password" required minlength="8" dir="ltr" autocomplete="new-password" placeholder="8+ أحرف وأرقام"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الدور الوظيفي (يضبط الصلاحيات والنطاق الافتراضي) <span class="text-rose-600">*</span></label>
                    <select name="role_id" id="create_role_id" required onchange="syncRoleFormFields('create')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-2 font-bold text-slate-800 focus:border-primary focus:outline-none">
                        <option value="">-- اختر الدور الوظيفي --</option>
                        @foreach($roles as $r)
                            @php $rProf = \App\Support\StaffConstants::ROLE_PROFILES[$r->role_code] ?? null; @endphp
                            <option value="{{ $r->role_id }}"
                                    data-role-code="{{ $r->role_code }}"
                                    data-summary="{{ $rProf['summary'] ?? $r->description }}"
                                    data-scope-level="{{ $r->effectiveScopeLevel() }}"
                                    data-staff-types='@json($r->effectiveStaffTypes())'
                                    data-requires-unit="{{ in_array($r->effectiveScopeLevel(), ['faculty', 'department'], true) ? '1' : '0' }}"
                                    data-requires-emp="{{ ($r->effectiveScopeLevel() === 'self' || !empty($rProf['requires_employee'])) ? '1' : '0' }}">
                                {{ $r->role_name }}
                            </option>
                        @endforeach
                    </select>
                    <div id="create_role_summary" class="hidden mt-1.5 px-2.5 py-1.5 rounded bg-primary-surface border border-primary/20 text-primary text-[11px] font-semibold"></div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">النطاق المكاني</label>
                    <select name="scope_level" id="create_scope_level" onchange="syncScopeUnitField('create')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none">
                        @foreach(\App\Support\StaffConstants::SCOPE_LEVELS as $sKey => $sLabel)
                            <option value="{{ $sKey }}">{{ $sLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الفئات النوعية المسموحة (اختيار متعدد)</label>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @foreach(\App\Support\StaffConstants::STAFF_CATEGORY_OPTIONS as $catKey => $catLabel)
                            <label class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded px-2 py-1 cursor-pointer">
                                <input type="checkbox" name="allowed_staff_types[]" value="{{ $catKey }}" checked class="create-staff-type-chk rounded text-primary focus:ring-primary">
                                <span class="font-bold text-slate-700">{{ $catLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div id="create_unit_wrapper" class="sm:col-span-2 hidden">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الكلية / القسم / الوحدة التنظيمية <span class="text-rose-600">*</span></label>
                    <select name="scope_unit_id" id="create_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- حدد الوحدة التنظيمية --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->organizational_unit_id }}">{{ $u->unit_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="create_emp_wrapper" class="sm:col-span-2 relative" data-exclude-user-id="">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                        ربط بملف الكادر
                        <span id="create_emp_hint" class="text-[10px] font-normal text-slate-400">(اختياري — مطلوب لحساب الموظف العادي لعرض ملفه الشخصي)</span>
                    </label>
                    <input type="hidden" name="employee_id" id="create_employee_id" value="">
                    <div id="create_emp_selected" class="hidden mb-1.5 flex items-center justify-between gap-2 bg-primary/5 border border-primary/25 rounded px-2.5 py-1.5 text-xs">
                        <span id="create_emp_selected_label" class="font-bold text-primary truncate"></span>
                        <button type="button" onclick="clearEmployeeSelection('create')" class="text-rose-600 hover:text-rose-800 text-[11px] font-bold shrink-0 cursor-pointer">
                            <i class="fa-solid fa-xmark ml-0.5"></i> إلغاء الربط
                        </button>
                    </div>
                    <div class="relative">
                        <input type="text" id="create_emp_search" autocomplete="off"
                               placeholder="ابحث بالاسم أو الرقم الوظيفي (حرفان على الأقل)..."
                               oninput="handleEmployeeSearchInput('create', this.value)"
                               class="w-full bg-white border border-slate-300 rounded pr-7 pl-2.5 py-1.5 text-xs focus:border-primary focus:outline-none">
                        <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                    </div>
                    <div id="create_emp_results" class="hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-slate-300 rounded-md shadow-lg max-h-48 overflow-y-auto divide-y divide-slate-100 text-xs"></div>
                </div>

                <div class="sm:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" checked id="create_is_active" class="rounded text-primary focus:ring-primary">
                    <label for="create_is_active" class="font-bold text-slate-700 cursor-pointer">حساب نشط</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2.5 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-create-user')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded text-xs font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded text-xs cursor-pointer">حفظ</button>
            </div>
        </form>
    </div>
</div>

<!-- نافذة تعديل مستخدم -->
<div id="modal-edit-user" class="fixed inset-0 bg-slate-900/65 z-50 hidden flex items-center justify-center p-2.5 sm:p-4">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex justify-between items-center shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-user-pen"></i> تعديل الحساب
            </span>
            <button type="button" onclick="closeModal('modal-edit-user')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-edit-user" method="POST" action="" class="p-3.5 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <input type="hidden" name="role_driven" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدخول <span class="text-rose-600">*</span></label>
                    <input type="text" name="username" id="edit_username" required maxlength="100" dir="ltr"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">كلمة مرور جديدة (اختياري)</label>
                    <input type="password" name="password" minlength="8" dir="ltr" autocomplete="new-password" placeholder="اتركه فارغاً للإبقاء"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الدور الوظيفي (يضبط الصلاحيات والنطاق الافتراضي) <span class="text-rose-600">*</span></label>
                    <select name="role_id" id="edit_role_id" required onchange="syncRoleFormFields('edit')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-2 font-bold text-slate-800 focus:border-primary focus:outline-none">
                        <option value="">-- اختر الدور الوظيفي --</option>
                        @foreach($roles as $r)
                            @php $rProf = \App\Support\StaffConstants::ROLE_PROFILES[$r->role_code] ?? null; @endphp
                            <option value="{{ $r->role_id }}"
                                    data-role-code="{{ $r->role_code }}"
                                    data-summary="{{ $rProf['summary'] ?? $r->description }}"
                                    data-scope-level="{{ $r->effectiveScopeLevel() }}"
                                    data-staff-types='@json($r->effectiveStaffTypes())'
                                    data-requires-unit="{{ in_array($r->effectiveScopeLevel(), ['faculty', 'department'], true) ? '1' : '0' }}"
                                    data-requires-emp="{{ ($r->effectiveScopeLevel() === 'self' || !empty($rProf['requires_employee'])) ? '1' : '0' }}">
                                {{ $r->role_name }}
                            </option>
                        @endforeach
                    </select>
                    <div id="edit_role_summary" class="hidden mt-1.5 px-2.5 py-1.5 rounded bg-primary-surface border border-primary/20 text-primary text-[11px] font-semibold"></div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">النطاق المكاني</label>
                    <select name="scope_level" id="edit_scope_level" onchange="syncScopeUnitField('edit')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none">
                        @foreach(\App\Support\StaffConstants::SCOPE_LEVELS as $sKey => $sLabel)
                            <option value="{{ $sKey }}">{{ $sLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الفئات النوعية المسموحة (اختيار متعدد)</label>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @foreach(\App\Support\StaffConstants::STAFF_CATEGORY_OPTIONS as $catKey => $catLabel)
                            <label class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded px-2 py-1 cursor-pointer">
                                <input type="checkbox" name="allowed_staff_types[]" value="{{ $catKey }}" class="edit-staff-type-chk rounded text-primary focus:ring-primary">
                                <span class="font-bold text-slate-700">{{ $catLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div id="edit_unit_wrapper" class="sm:col-span-2 hidden">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الكلية / القسم / الوحدة التنظيمية <span class="text-rose-600">*</span></label>
                    <select name="scope_unit_id" id="edit_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- حدد الوحدة التنظيمية --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->organizational_unit_id }}">{{ $u->unit_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="edit_emp_wrapper" class="sm:col-span-2 relative" data-exclude-user-id="">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                        ربط بملف الكادر
                        <span id="edit_emp_hint" class="text-[10px] font-normal text-slate-400">(اختياري — مطلوب لحساب الموظف العادي لعرض ملفه الشخصي)</span>
                    </label>
                    <input type="hidden" name="employee_id" id="edit_employee_id" value="">
                    <div id="edit_emp_selected" class="hidden mb-1.5 flex items-center justify-between gap-2 bg-primary/5 border border-primary/25 rounded px-2.5 py-1.5 text-xs">
                        <span id="edit_emp_selected_label" class="font-bold text-primary truncate"></span>
                        <button type="button" onclick="clearEmployeeSelection('edit')" class="text-rose-600 hover:text-rose-800 text-[11px] font-bold shrink-0 cursor-pointer">
                            <i class="fa-solid fa-xmark ml-0.5"></i> إلغاء الربط
                        </button>
                    </div>
                    <div class="relative">
                        <input type="text" id="edit_emp_search" autocomplete="off"
                               placeholder="ابحث بالاسم أو الرقم الوظيفي (حرفان على الأقل)..."
                               oninput="handleEmployeeSearchInput('edit', this.value)"
                               class="w-full bg-white border border-slate-300 rounded pr-7 pl-2.5 py-1.5 text-xs focus:border-primary focus:outline-none">
                        <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                    </div>
                    <div id="edit_emp_results" class="hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-slate-300 rounded-md shadow-lg max-h-48 overflow-y-auto divide-y divide-slate-100 text-xs"></div>
                </div>

                <div class="sm:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" id="edit_is_active" class="rounded text-primary focus:ring-primary">
                    <label for="edit_is_active" class="font-bold text-slate-700 cursor-pointer">حساب نشط</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2.5 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-user')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded text-xs font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded text-xs cursor-pointer">حفظ</button>
            </div>
        </form>
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    const __empSearchTimers = {};
    const __empSearchUrl = @json(route('users.employees_search'));

    window.setEmployeeSelection = function (prefix, empId, label) {
        const hidden = document.getElementById(prefix + '_employee_id');
        const box = document.getElementById(prefix + '_emp_selected');
        const lbl = document.getElementById(prefix + '_emp_selected_label');
        const search = document.getElementById(prefix + '_emp_search');
        const results = document.getElementById(prefix + '_emp_results');
        if (hidden) hidden.value = empId || '';
        if (box && lbl) {
            if (empId) {
                lbl.textContent = label || empId;
                box.classList.remove('hidden');
            } else {
                lbl.textContent = '';
                box.classList.add('hidden');
            }
        }
        if (search) search.value = '';
        if (results) {
            results.innerHTML = '';
            results.classList.add('hidden');
        }
    };

    window.clearEmployeeSelection = function (prefix) {
        window.setEmployeeSelection(prefix, '', '');
    };

    window.handleEmployeeSearchInput = function (prefix, rawTerm) {
        clearTimeout(__empSearchTimers[prefix]);
        const results = document.getElementById(prefix + '_emp_results');
        const term = (rawTerm || '').trim();
        if (!results) return;

        if (term.length < 2) {
            results.innerHTML = '';
            results.classList.add('hidden');
            return;
        }

        __empSearchTimers[prefix] = setTimeout(async () => {
            const wrapper = document.getElementById(prefix + '_emp_wrapper');
            const excludeUserId = wrapper ? (wrapper.getAttribute('data-exclude-user-id') || '') : '';
            const params = new URLSearchParams({ q: term });
            if (excludeUserId) params.set('exclude_user_id', excludeUserId);

            results.innerHTML = '<div class="p-2.5 text-center text-slate-400">جاري البحث...</div>';
            results.classList.remove('hidden');

            try {
                const res = await fetch(__empSearchUrl + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const items = res.ok ? await res.json() : [];
                results.innerHTML = '';
                if (!Array.isArray(items) || items.length === 0) {
                    results.innerHTML = '<div class="p-2.5 text-center text-slate-400">لا توجد نتائج مطابقة متاحة للربط</div>';
                    return;
                }
                items.forEach((emp) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full text-right px-3 py-2 hover:bg-primary/5 flex items-center justify-between gap-2 cursor-pointer transition';

                    const info = document.createElement('div');
                    info.className = 'min-w-0';
                    const nameEl = document.createElement('div');
                    nameEl.className = 'font-bold text-slate-800 truncate';
                    nameEl.textContent = emp.full_name_ar || '';
                    info.appendChild(nameEl);

                    if (emp.unit_name) {
                        const unitEl = document.createElement('div');
                        unitEl.className = 'text-[10.5px] text-slate-500 truncate';
                        unitEl.textContent = emp.unit_name;
                        info.appendChild(unitEl);
                    }

                    const numEl = document.createElement('span');
                    numEl.className = 'font-mono text-[11px] text-primary bg-primary/5 border border-primary/20 px-1.5 py-0.5 rounded shrink-0';
                    numEl.textContent = emp.employee_number || '—';

                    btn.appendChild(info);
                    btn.appendChild(numEl);
                    btn.onclick = () => window.setEmployeeSelection(prefix, emp.employee_id, `${emp.full_name_ar} (${emp.employee_number || '—'})`);
                    results.appendChild(btn);
                });
            } catch (e) {
                results.innerHTML = '<div class="p-2.5 text-center text-rose-600">تعذر جلب النتائج</div>';
            }
        }, 280);
    };

    window.syncScopeUnitField = function (prefix) {
        const scopeSel = document.getElementById(prefix + '_scope_level');
        const unitWrap = document.getElementById(prefix + '_unit_wrapper');
        const unitSel = document.getElementById(prefix + '_scope_unit_id');
        if (!scopeSel || !unitWrap || !unitSel) return;

        const requiresUnit = scopeSel.value === 'faculty' || scopeSel.value === 'department';
        unitWrap.classList.toggle('hidden', !requiresUnit);
        unitSel.required = requiresUnit;
        if (!requiresUnit) {
            unitSel.value = '';
        }
    };

    window.toggleMatrixScopeUnit = function (scopeVal) {
        const unitSel = document.getElementById('matrix-scope-unit-id');
        if (unitSel) {
            unitSel.classList.toggle('hidden', !(scopeVal === 'faculty' || scopeVal === 'department'));
        }

        const staffChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-staff-type-chk'));
        if (staffChks.length === 0) return;

        if (scopeVal === 'self') {
            staffChks.forEach(chk => {
                chk.checked = false;
                chk.closest('label')?.classList.add('opacity-50');
            });
            return;
        }

        const anyChecked = staffChks.some(chk => chk.checked);
        staffChks.forEach(chk => {
            chk.closest('label')?.classList.remove('opacity-50');
            if (!anyChecked) {
                chk.checked = true;
            }
        });
    };

    window.applyStaffTypeCheckboxes = function (prefix, types) {
        const list = Array.isArray(types) ? types : [];
        const isAll = list.includes('all');
        document.querySelectorAll('.' + prefix + '-staff-type-chk').forEach(chk => {
            chk.checked = isAll || list.includes(chk.value);
        });
    };

    window.syncRoleFormFields = function (prefix, preserveExplicit) {
        const selectEl = document.getElementById(prefix + '_role_id');
        const scopeSel = document.getElementById(prefix + '_scope_level');
        const summaryEl = document.getElementById(prefix + '_role_summary');
        const empHint = document.getElementById(prefix + '_emp_hint');
        const empSel = document.getElementById(prefix + '_employee_id');
        if (!selectEl) return;

        const opt = selectEl.options[selectEl.selectedIndex];
        const roleCode = opt ? (opt.getAttribute('data-role-code') || '') : '';
        const summary = opt ? (opt.getAttribute('data-summary') || '') : '';
        const defaultScope = opt ? (opt.getAttribute('data-scope-level') || 'university') : 'university';
        const defaultTypes = opt ? JSON.parse(opt.getAttribute('data-staff-types') || '["all"]') : ['all'];
        const requiresEmp = opt && opt.getAttribute('data-requires-emp') === '1';

        if (scopeSel) {
            const sysOpt = scopeSel.querySelector('option[value="system"]');
            if (sysOpt) {
                sysOpt.disabled = roleCode !== 'SUPER_ADMIN';
                sysOpt.hidden = roleCode !== 'SUPER_ADMIN';
            }
            Array.from(scopeSel.options).forEach(o => {
                if (o.value !== 'system') {
                    o.disabled = roleCode === 'SUPER_ADMIN';
                }
            });
            if (roleCode === 'SUPER_ADMIN') {
                scopeSel.value = 'system';
            } else if (scopeSel.value === 'system') {
                scopeSel.value = defaultScope === 'system' ? 'university' : defaultScope;
            }
        }

        if (summaryEl) {
            summaryEl.textContent = summary;
            summaryEl.classList.toggle('hidden', summary === '');
        }
        if (!preserveExplicit && scopeSel && opt && opt.value) {
            scopeSel.value = defaultScope;
            window.applyStaffTypeCheckboxes(prefix, defaultTypes);
        }
        window.syncScopeUnitField(prefix);

        if (empHint && empSel) {
            empHint.textContent = requiresEmp
                ? '(مطلوب لهذا الدور ليعرض الموظف ملفه الشخصي)'
                : '(اختياري — لربط الحساب بملف كادر في النظام)';
            empHint.classList.toggle('text-amber-700', !!requiresEmp);
            empHint.classList.toggle('font-bold', !!requiresEmp);
        }
    };

    window.openEditUserModal = function (btnOrUser) {
        const isEl = btnOrUser instanceof HTMLElement;
        const user = isEl ? JSON.parse(btnOrUser.getAttribute('data-user') || '{}') : btnOrUser;
        const updateUrl = isEl ? btnOrUser.getAttribute('data-update-url') : '';
        if (updateUrl) {
            document.getElementById('form-edit-user').action = updateUrl;
        }
        document.getElementById('edit_username').value = user.username || '';
        document.getElementById('edit_scope_level').value = user.scope_level || 'university';
        document.getElementById('edit_scope_unit_id').value = user.scope_unit_id || '';
        const editEmpWrapper = document.getElementById('edit_emp_wrapper');
        if (editEmpWrapper) {
            editEmpWrapper.setAttribute('data-exclude-user-id', user.user_id || '');
        }
        const editEmpLabel = user.employee
            ? `${user.employee.full_name_ar} (${user.employee.employee_number || '—'})`
            : '';
        window.setEmployeeSelection('edit', user.employee_id || '', editEmpLabel);
        document.getElementById('edit_is_active').checked = !!user.is_active;

        const primaryRoleId = (user.roles && user.roles.length > 0) ? user.roles[0].role_id : '';
        const editRoleSel = document.getElementById('edit_role_id');
        if (editRoleSel) {
            editRoleSel.value = primaryRoleId;
        }

        const userTypes = Array.isArray(user.allowed_staff_types) && user.allowed_staff_types.length > 0
            ? user.allowed_staff_types
            : (user.data_domain === 'academic' || user.data_domain === 'academic_and_contractor'
                ? ['academic']
                : (user.data_domain === 'administrative' ? ['administrative'] : ['all']));
        window.applyStaffTypeCheckboxes('edit', userTypes);

        const isCoreAdmin = user.username === 'admin';
        const activeChk = document.getElementById('edit_is_active');
        if (activeChk) {
            activeChk.disabled = isCoreAdmin;
        }
        if (editRoleSel) {
            Array.from(editRoleSel.options).forEach(o => {
                o.disabled = isCoreAdmin && o.getAttribute('data-role-code') !== 'SUPER_ADMIN';
            });
        }

        window.syncRoleFormFields('edit', true);

        openModal('modal-edit-user');
    };

    window.openEditRoleModal = function (btn) {
        const role = JSON.parse(btn.getAttribute('data-role') || '{}');
        const updateUrl = btn.getAttribute('data-update-url') || '';
        const form = document.getElementById('form-edit-role');
        if (form && updateUrl) form.action = updateUrl;

        const nameEl = document.getElementById('edit_role_name');
        const codeEl = document.getElementById('edit_role_code');
        const descEl = document.getElementById('edit_role_description');
        if (nameEl) nameEl.value = role.role_name || '';
        const coreRoleCodes = @json(array_keys(\App\Support\StaffConstants::ROLE_PROFILES));
        if (codeEl) {
            const isCoreRole = coreRoleCodes.includes(role.role_code);
            codeEl.value = role.role_code || '';
            codeEl.readOnly = isCoreRole;
            codeEl.classList.toggle('bg-slate-100', isCoreRole);
        }
        if (descEl) descEl.value = role.description || '';
        openModal('modal-edit-role');
    }

    function rowHasViewPermission(row) {
        const inheritedView = document.querySelector('#matrix-permissions-form [data-matrix-inherited="1"][data-row="' + row + '"][data-col="view"]');
        if (inheritedView) return true;
        const viewChk = document.querySelector('#matrix-permissions-form .matrix-perm-chk[data-row="' + row + '"][data-col="view"]');
        if (!viewChk) return true;
        return viewChk.checked;
    }

    function syncMatrixToggles() {
        const allChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk'));
        if (allChks.length === 0) return;

        const rowMap = new Map();
        allChks.forEach(c => {
            const row = c.getAttribute('data-row');
            if (!rowMap.has(row)) rowMap.set(row, []);
            rowMap.get(row).push(c);
        });

        rowMap.forEach((rowChks, row) => {
            const hasView = rowHasViewPermission(row);
            rowChks.forEach(chk => {
                if (chk.getAttribute('data-col') === 'view') return;
                if (!hasView) {
                    chk.checked = false;
                    chk.disabled = true;
                    chk.classList.add('opacity-40', 'cursor-not-allowed');
                    chk.classList.remove('cursor-pointer');
                    chk.title = 'يتطلب تفعيل صلاحية العرض أولاً';
                } else {
                    chk.disabled = false;
                    chk.classList.remove('opacity-40', 'cursor-not-allowed');
                    chk.classList.add('cursor-pointer');
                    if (chk.dataset.defaultTitle) {
                        chk.title = chk.dataset.defaultTitle;
                    }
                }
            });
        });

        document.querySelectorAll('#matrix-permissions-form .matrix-row-toggle').forEach(rowToggle => {
            const row = rowToggle.getAttribute('data-row');
            const rowChks = rowMap.get(row) || [];
            rowToggle.disabled = rowChks.length === 0;
            rowToggle.checked = rowChks.length > 0 && rowChks.every(c => c.checked);
        });

        document.querySelectorAll('#matrix-permissions-form .matrix-col-toggle').forEach(colToggle => {
            const col = colToggle.getAttribute('data-col');
            const enabledColChks = allChks.filter(c => c.getAttribute('data-col') === col && !c.disabled);
            colToggle.disabled = enabledColChks.length === 0;
            colToggle.checked = enabledColChks.length > 0 && enabledColChks.every(c => c.checked);
        });

        const checkedCount = allChks.filter(c => c.checked).length;
        const countBadge = document.getElementById('matrix-selected-count');
        if (countBadge) {
            countBadge.textContent = checkedCount + ' / ' + allChks.length + ' محددة';
        }
    }

    var SELF_ONLY_MATRIX_PERMISSIONS = @json(\App\Support\StaffConstants::ROLE_DEFAULT_PERMISSIONS['EMPLOYEE_SELF']);

    function maybeUpgradeSelfScopeFromSelection(chks) {
        const scopeSel = document.getElementById('matrix-scope-level');
        if (!scopeSel || scopeSel.value !== 'self') return;
        const list = Array.isArray(chks) ? chks : [chks];
        const hasElevated = list.some(c => c && c.checked && !SELF_ONLY_MATRIX_PERMISSIONS.includes(c.dataset.permCode || ''));
        if (hasElevated) {
            scopeSel.value = 'university';
            toggleMatrixScopeUnit('university');
        }
    }

    window.onMatrixPermChange = function (chk) {
        syncMatrixToggles();
        if (chk && chk.checked) {
            maybeUpgradeSelfScopeFromSelection([chk]);
        }
    };

    window.toggleMatrixRow = function (rowIdx, checked) {
        const rowChks = document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk[data-row="' + rowIdx + '"]');
        if (checked) {
            rowChks.forEach(c => {
                c.disabled = false;
                c.checked = true;
            });
        } else {
            rowChks.forEach(c => { c.checked = false; });
        }
        syncMatrixToggles();
        if (checked) {
            maybeUpgradeSelfScopeFromSelection(Array.from(rowChks));
        }
    };

    window.toggleMatrixCol = function (colKey, checked) {
        const colChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk[data-col="' + colKey + '"]'));
        colChks.forEach(c => {
            if (colKey === 'view' || !c.disabled) {
                c.checked = !!checked;
            }
        });
        syncMatrixToggles();
        if (checked) {
            maybeUpgradeSelfScopeFromSelection(colChks);
        }
    };

    window.toggleMatrixAll = function () {
        const allChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk'));
        if (allChks.length === 0) return;
        const shouldCheck = !allChks.every(c => c.checked);
        if (shouldCheck) {
            allChks.forEach(c => {
                c.disabled = false;
                c.checked = true;
            });
        } else {
            allChks.forEach(c => { c.checked = false; });
        }
        syncMatrixToggles();
        if (shouldCheck) {
            maybeUpgradeSelfScopeFromSelection(allChks);
        }
    };

    window.switchUsersTab = function (tab) {
        const isMatrix = tab === 'matrix';
        const btnUsers = document.getElementById('tab-btn-users');
        const btnMatrix = document.getElementById('tab-btn-matrix');
        const activeCls = ['bg-primary', 'text-white', 'shadow-xs'];
        const idleCls = ['text-slate-700', 'hover:text-slate-900'];

        if (btnUsers && btnMatrix) {
            activeCls.forEach(c => {
                btnUsers.classList.toggle(c, !isMatrix);
                btnMatrix.classList.toggle(c, isMatrix);
            });
            idleCls.forEach(c => {
                btnUsers.classList.toggle(c, isMatrix);
                btnMatrix.classList.toggle(c, !isMatrix);
            });
        }

        document.getElementById('toolbar-users-controls')?.classList.toggle('hidden', isMatrix);
        document.getElementById('toolbar-users-actions')?.classList.toggle('hidden', isMatrix);
        document.getElementById('panel-users')?.classList.toggle('hidden', isMatrix);

        document.getElementById('toolbar-matrix-controls')?.classList.toggle('hidden', !isMatrix);
        document.getElementById('toolbar-matrix-actions')?.classList.toggle('hidden', !isMatrix);
        document.getElementById('panel-matrix')?.classList.toggle('hidden', !isMatrix);

        const url = new URL(window.location.href);
        url.searchParams.set('tab', isMatrix ? 'matrix' : 'users');
        window.history.replaceState({}, '', url.toString());

        if (isMatrix) {
            syncMatrixToggles();
            const scopeSel = document.getElementById('matrix-scope-level');
            if (scopeSel) window.toggleMatrixScopeUnit(scopeSel.value);
        }
    };

    window.loadMatrixSection = async function (url) {
        const panelMatrix = document.getElementById('panel-matrix');
        if (panelMatrix) {
            panelMatrix.classList.add('transition-opacity', 'duration-150', 'opacity-60', 'pointer-events-none');
        }
        try {
            const res = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Pjax-Partial': '1'
                }
            });
            if (!res.ok) {
                window.location.href = url;
                return;
            }
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');

            ['toolbar-matrix-controls', 'toolbar-matrix-actions', 'panel-matrix'].forEach(id => {
                const nextEl = doc.getElementById(id);
                const currEl = document.getElementById(id);
                if (nextEl && currEl) {
                    currEl.replaceWith(nextEl);
                }
            });

            window.history.replaceState({}, '', url);
            window.switchUsersTab('matrix');
        } catch (e) {
            window.location.href = url;
        }
    };

    let matrixUserSearchTimer = null;
    let matrixUserSearchAbort = null;
    let matrixUserSearchIndex = -1;

    window.openMatrixUserSearch = function (input) {
        if (!input) return;
        fetchMatrixUserResults(input, input.value.trim());
    };

    window.debouncedMatrixUserSearch = function (input) {
        clearTimeout(matrixUserSearchTimer);
        matrixUserSearchTimer = setTimeout(() => {
            fetchMatrixUserResults(input, input.value.trim());
        }, 200);
    };

    window.clearMatrixUserSearch = function () {
        const input = document.getElementById('matrix-user-search-input');
        if (!input) return;
        input.value = '';
        input.focus();
        fetchMatrixUserResults(input, '');
    };

    async function fetchMatrixUserResults(input, query) {
        const resultsEl = document.getElementById('matrix-user-search-results');
        const searchUrl = input?.dataset.searchUrl;
        if (!resultsEl || !searchUrl) return;

        if (matrixUserSearchAbort) matrixUserSearchAbort.abort();
        matrixUserSearchAbort = new AbortController();

        try {
            const reqUrl = new URL(searchUrl, window.location.origin);
            if (query !== '') reqUrl.searchParams.set('q', query);
            const res = await fetch(reqUrl.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                signal: matrixUserSearchAbort.signal,
            });
            if (!res.ok) return;
            const items = await res.json();
            renderMatrixUserResults(resultsEl, items);
        } catch (e) {
            if (e.name !== 'AbortError') {
                resultsEl.classList.add('hidden');
            }
        }
    }

    function renderMatrixUserResults(resultsEl, items) {
        matrixUserSearchIndex = -1;
        resultsEl.innerHTML = '';

        if (!Array.isArray(items) || items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'px-3 py-2.5 text-xs text-slate-400 text-center font-medium';
            empty.textContent = 'لا توجد نتائج مطابقة';
            resultsEl.appendChild(empty);
            resultsEl.classList.remove('hidden');
            return;
        }

        items.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.url = item.url;
            btn.className = 'w-full text-right px-3 py-2 text-xs hover:bg-primary/5 focus:bg-primary/10 transition flex items-baseline justify-between gap-2 cursor-pointer';

            const textWrap = document.createElement('div');
            textWrap.className = 'flex flex-wrap items-baseline gap-1.5 min-w-0';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'font-bold text-slate-800 leading-snug';
            nameSpan.textContent = item.name || item.label;
            textWrap.appendChild(nameSpan);

            if (item.meta) {
                const metaSpan = document.createElement('span');
                metaSpan.className = 'text-[10.5px] font-normal text-slate-500';
                metaSpan.textContent = item.meta;
                textWrap.appendChild(metaSpan);
            }

            btn.appendChild(textWrap);

            if (item.employee_number) {
                const numSpan = document.createElement('span');
                numSpan.className = 'text-[10.5px] font-mono text-slate-400 shrink-0';
                numSpan.textContent = item.employee_number;
                btn.appendChild(numSpan);
            }

            btn.addEventListener('click', () => {
                resultsEl.classList.add('hidden');
                loadMatrixSection(item.url);
            });
            resultsEl.appendChild(btn);
        });

        resultsEl.classList.remove('hidden');
    }

    window.handleMatrixUserSearchKey = function (e) {
        const resultsEl = document.getElementById('matrix-user-search-results');
        if (!resultsEl || resultsEl.classList.contains('hidden')) return;
        const buttons = resultsEl.querySelectorAll('button[data-url]');
        if (!buttons.length) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            matrixUserSearchIndex = (matrixUserSearchIndex + 1) % buttons.length;
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            matrixUserSearchIndex = (matrixUserSearchIndex - 1 + buttons.length) % buttons.length;
        } else if (e.key === 'Enter' && matrixUserSearchIndex >= 0) {
            e.preventDefault();
            buttons[matrixUserSearchIndex].click();
            return;
        } else if (e.key === 'Escape') {
            resultsEl.classList.add('hidden');
            return;
        } else {
            return;
        }

        buttons.forEach((b, idx) => {
            b.classList.toggle('bg-primary/10', idx === matrixUserSearchIndex);
        });
        buttons[matrixUserSearchIndex].scrollIntoView({ block: 'nearest' });
    };

    function initUsersMatrixUi() {
        document.querySelectorAll('[id^="modal-"]').forEach(modal => {
            if (modal.dataset.uasBackdropBound === '1') return;
            modal.dataset.uasBackdropBound = '1';
            modal.addEventListener('click', function (e) {
                if (e.target === this) window.closeModal(this.id);
            });
        });

        syncMatrixToggles();
        const scopeSel = document.getElementById('matrix-scope-level');
        if (scopeSel) {
            window.toggleMatrixScopeUnit(scopeSel.value);
        }
    }

    if (!window.__uasUsersBound) {
        window.__uasUsersBound = true;

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[id^="modal-"]').forEach(el => el.classList.add('hidden'));
            }
        });

        document.addEventListener('click', (e) => {
            const box = document.getElementById('matrix-user-search-box');
            const resultsEl = document.getElementById('matrix-user-search-results');
            if (!box || !resultsEl) return;
            if (!box.contains(e.target)) {
                resultsEl.classList.add('hidden');
            }
        });

        document.addEventListener('uas:modal-open', function (e) {
            if (e.detail && e.detail.id === 'modal-create-user') {
                window.setEmployeeSelection('create', '', '');
            }
        });

        document.addEventListener('uas:page-load', initUsersMatrixUi);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initUsersMatrixUi, { once: true });
    } else {
        initUsersMatrixUi();
    }
})();
</script>
@endsection
