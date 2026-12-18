@php
    $activeRole = $activeRole ?? ($roles->firstWhere('role_id', $selectedRoleId) ?? $roles->first());
    $canViewPermissionsMatrix = $canViewPermissionsMatrix ?? (\App\Models\AppUser::current()?->isSystemOwner() ?? false);
    $activeUserFilterCount = $activeUserFilterCount ?? collect(['role_code', 'scope_level', 'status'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
    $hasAnyUserFilter = $hasAnyUserFilter ?? ($activeUserFilterCount > 0 || request()->filled('search'));
    $roleBadgeMeta = $roleBadgeMeta ?? static function (\App\Models\AppRole $role): array {
        $code = strtoupper((string) $role->role_code);
        if ($code === 'SUPER_ADMIN' || str_contains($code, 'ADMIN') || str_starts_with($code, 'UNIV_')) {
            return ['cls' => 'bg-primary/5 text-primary border-primary/20', 'icon' => 'fa-user-shield text-primary'];
        }

        return ['cls' => 'bg-slate-50 text-slate-700 border-slate-200', 'icon' => 'fa-user-tag text-slate-500'];
    };
    $projectUserPayload = $projectUserPayload ?? static function (\App\Models\AppUser $userItem): array {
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

    @if($activeTab === 'users')
    <!-- لوحة جدول المستخدمين -->
    <div id="panel-users" class="flex-1 flex flex-col lg:min-h-0 {{ $activeTab === 'users' ? '' : 'hidden' }}">

    <form id="users-filter-form" method="GET" action="{{ route('users.index') }}" class="hidden">
        @if(request()->has('tab'))
            <input type="hidden" name="tab" value="users">
        @endif
    </form>
    <form id="user-header-delete-form" method="POST" action="" data-confirm="" data-live-form="users" class="hidden">
        @csrf
        @method('DELETE')
    </form>
    <form id="user-header-toggle-form" method="POST" action="" data-live-form="users" class="hidden">
        @csrf
    </form>
    <form id="user-header-lock-form" method="POST" action="" data-live-form="users" class="hidden">
        @csrf
    </form>

    <!-- جدول المستخدمين -->
    <x-data-table
        :url="route('users.index')"
        :hasMore="$users ? $users->hasMorePages() : false"
        :capReached="$usersCapReached ?? false"
        :actualTotal="$usersActualTotal ?? ($users ? $users->total() : 0)"
        searchInputSelector="input[name='search'][form='users-filter-form']"
        formId="users-filter-form"
        scrollId="users-scroll-container"
        tbodyId="users-tbody"
        mobileListId="users-mobile-list"
        spinnerId="users-scroll-spinner"
        indicatorId="users-scroll-indicator"
        scrollClass="hidden md:block flex-1 overflow-x-auto overflow-y-auto no-scrollbar min-h-0 relative"
        tableClass="w-full table-fixed text-right text-xs border-collapse"
        theadClass="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none"
        tbodyClass="divide-y divide-slate-100 font-semibold text-slate-800">
        <x-slot:filters>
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
        </x-slot:filters>

        <x-slot:mobile>
            @include('users.partials._mobile_cards', ['users' => $users, 'roleBadgeMeta' => $roleBadgeMeta, 'projectUserPayload' => $projectUserPayload])
        </x-slot:mobile>

        <x-slot:head>
            <tr>
                <th class="py-2.5 px-3 w-10 text-center text-slate-500">#</th>
                <th class="py-2.5 px-3 w-36 text-slate-900">اسم المستخدم</th>
                <th class="py-2.5 px-3 w-48 text-slate-700">الكادر المرتبط</th>
                <th class="py-2.5 px-3 w-44 text-slate-700">الدور</th>
                <th class="py-2.5 px-3 w-28 text-slate-700">نطاق الوصول</th>
                <th class="py-2.5 px-3 text-slate-700">الوحدة التنظيمية</th>
                <th class="py-2.5 px-3 w-24 text-center text-slate-700">الحالة</th>
                <th class="py-2.5 px-3 w-32 text-center text-slate-700">آخر دخول</th>
            </tr>
        </x-slot:head>

        @include('users.partials._rows', ['users' => $users, 'roleBadgeMeta' => $roleBadgeMeta, 'projectUserPayload' => $projectUserPayload])
    </x-data-table>
    </div>
    @else
    <!-- لوحة مصفوفة الصلاحيات -->
    <div id="panel-matrix" class="flex-1 flex flex-col lg:min-h-0">
        @include('users.partials._permissions_matrix')
    </div>
    @endif
