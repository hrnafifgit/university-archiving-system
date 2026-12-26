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
    <form id="user-header-toggle-form" method="POST" action="" data-confirm="" data-live-form="users" class="hidden">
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
        scrollClass="hidden md:block flex-1 overflow-x-hidden overflow-y-auto no-scrollbar min-h-0 relative"
        tableClass="w-full table-fixed text-right text-xs border-collapse"
        theadClass="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none"
        tbodyClass="divide-y divide-slate-100 font-semibold text-slate-800">
        <x-slot:mobile>
            @include('users.partials._mobile_cards', ['users' => $users, 'roleBadgeMeta' => $roleBadgeMeta, 'projectUserPayload' => $projectUserPayload])
        </x-slot:mobile>

        <x-slot:head>
            <tr>
                <th class="py-2.5 px-2 w-[4%] text-center text-slate-500">#</th>
                <th class="py-2.5 px-2.5 w-[15%] text-slate-900">اسم المستخدم</th>
                <th class="py-2.5 px-2.5 w-[17%] text-slate-700">الكادر المرتبط</th>
                <th class="py-2.5 px-2.5 w-[16%] text-slate-700">
                    <x-excel-col-filter
                        label="الدور"
                        name="role_code"
                        form="users-filter-form"
                        :selected="request('role_code')"
                        :options="$roles->pluck('role_name', 'role_code')->all()"
                        allLabel="كافة الأدوار" />
                </th>
                <th class="py-2.5 px-2 w-[9%] text-slate-700">
                    <x-excel-col-filter
                        label="نطاق الوصول"
                        name="scope_level"
                        form="users-filter-form"
                        :selected="request('scope_level')"
                        :options="($allScopeLevels ?? \App\Support\StaffConstants::assignableScopeLevels(true))"
                        allLabel="كافة النطاقات" />
                </th>
                <th class="py-2.5 px-2.5 w-[15%] text-slate-700">الوحدة التنظيمية</th>
                <th class="py-2.5 px-2 w-[8%] text-center text-slate-700">
                    <x-excel-col-filter
                        label="الحالة"
                        name="status"
                        form="users-filter-form"
                        :selected="request('status')"
                        :options="['active' => 'نشط', 'inactive' => 'معطل']"
                        allLabel="كل الحالات"
                        align="center" />
                </th>
                <th class="py-2.5 px-1.5 w-[5%] text-center text-slate-700" title="حالة الجلسة النشطة">الجلسة</th>
                <th class="py-2.5 px-2 w-[11%] text-center text-slate-700">آخر دخول</th>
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
