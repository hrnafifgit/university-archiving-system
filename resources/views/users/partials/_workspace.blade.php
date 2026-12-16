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
            'session_timeout_minutes' => $userItem->session_timeout_minutes,
            'is_locked' => $userItem->isLocked(),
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
                @php
                    $userScopeLabel = match($u->scope_level) {
                        'system' => 'نظام شامل',
                        'university' => 'الجامعة',
                        'faculty' => 'الكلية',
                        'department' => 'القسم',
                        'unit' => 'وحدة',
                        default => 'ذاتي',
                    };
                    $userStatusLabel = $u->isLocked() ? 'مقفل' : ($u->is_active ? 'نشط' : 'معطل');
                    $userStatusCls = ($u->isLocked() || !$u->is_active)
                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                        : 'bg-primary/5 text-primary border-primary/20';
                @endphp
                <div class="p-3 space-y-1.5 text-xs cursor-pointer transition hover:bg-slate-50"
                     data-user-row
                     data-user="{{ json_encode($projectUserPayload($u), JSON_UNESCAPED_UNICODE) }}"
                     data-username="{{ $u->username }}"
                     data-is-admin="{{ $u->username === 'admin' ? '1' : '0' }}"
                     data-is-active="{{ $u->is_active ? '1' : '0' }}"
                     data-is-locked="{{ $u->isLocked() ? '1' : '0' }}"
                     data-update-url="{{ route('users.update', $u->user_id) }}"
                     data-delete-url="{{ route('users.destroy', $u->user_id) }}"
                     data-toggle-url="{{ route('users.toggle', $u->user_id) }}"
                     data-lock-url="{{ route('users.lock', $u->user_id) }}"
                     data-unlock-url="{{ route('users.unlock', $u->user_id) }}"
                     data-perms-url="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id]) }}">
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
                        <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-md border text-2xs font-bold {{ $userStatusCls }}">
                            {{ $userStatusLabel }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-2 text-compact text-slate-500 pt-1">
                        <div class="flex flex-wrap items-center gap-1 min-w-0">
                            @foreach($u->roles->take(2) as $role)
                                @php $rb = $roleBadgeMeta($role); @endphp
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-2xs-plus font-bold border {{ $rb['cls'] }}">
                                    <i class="fa-solid {{ $rb['icon'] }} text-2xs"></i>
                                    <span>{{ $role->role_name }}</span>
                                </span>
                            @endforeach
                        </div>
                        <span class="truncate text-2xs text-slate-500">{{ $userScopeLabel }}{{ $u->scopeUnit ? ' · ' . $u->scopeUnit->unit_name_ar : '' }}</span>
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
                        <th class="py-2.5 px-3 w-48 text-slate-700">الكادر المرتبط</th>
                        <th class="py-2.5 px-3 w-44 text-slate-700">الدور</th>
                        <th class="py-2.5 px-3 w-28 text-slate-700">نطاق الوصول</th>
                        <th class="py-2.5 px-3 text-slate-700">الوحدة التنظيمية</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-3 w-32 text-center text-slate-700">آخر دخول</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800">
                    @forelse($users as $index => $u)
                        @php
                            $userScopeLabel = match($u->scope_level) {
                                'system'     => 'نظام شامل',
                                'university' => 'الجامعة',
                                'faculty'    => 'الكلية',
                                'department' => 'القسم',
                                'unit'       => 'وحدة',
                                default      => 'ذاتي'
                            };
                            $userStatusLabel = $u->isLocked() ? 'مقفل' : ($u->is_active ? 'نشط' : 'معطل');
                            $userStatusCls = ($u->isLocked() || !$u->is_active)
                                ? 'bg-rose-50 text-rose-700 border-rose-200'
                                : 'bg-primary/5 text-primary border-primary/20';
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition cursor-pointer {{ $loop->iteration % 2 == 0 ? 'bg-slate-50/30' : 'bg-white' }}"
                            data-user-row
                            data-user="{{ json_encode($projectUserPayload($u), JSON_UNESCAPED_UNICODE) }}"
                            data-username="{{ $u->username }}"
                            data-is-admin="{{ $u->username === 'admin' ? '1' : '0' }}"
                            data-is-active="{{ $u->is_active ? '1' : '0' }}"
                            data-is-locked="{{ $u->isLocked() ? '1' : '0' }}"
                            data-update-url="{{ route('users.update', $u->user_id) }}"
                            data-delete-url="{{ route('users.destroy', $u->user_id) }}"
                            data-toggle-url="{{ route('users.toggle', $u->user_id) }}"
                            data-lock-url="{{ route('users.lock', $u->user_id) }}"
                            data-unlock-url="{{ route('users.unlock', $u->user_id) }}"
                            data-perms-url="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id]) }}">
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
                                <div class="flex flex-wrap items-center gap-1">
                                    @foreach($u->roles as $role)
                                        @php $rb = $roleBadgeMeta($role); @endphp
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-compact font-bold border {{ $rb['cls'] }}"
                                              title="{{ $role->description ?: $role->role_code }}">
                                            <i class="fa-solid {{ $rb['icon'] }} text-2xs"></i>
                                            <span>{{ $role->role_name }}</span>
                                        </span>
                                    @endforeach
                                    @if($u->directPermissions->count() > 0)
                                        <span class="text-2xs font-semibold text-slate-500 px-1" title="صلاحيات استثنائية إضافية">+{{ $u->directPermissions->count() }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 whitespace-nowrap">
                                {{ $userScopeLabel }}
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="{{ $u->scopeUnit?->unit_name_ar ?? '' }}">
                                {{ $u->scopeUnit?->unit_name_ar ?? '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md border text-2xs font-bold {{ $userStatusCls }}">
                                    {{ $userStatusLabel }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-compact text-slate-500 whitespace-nowrap">
                                {{ $u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-slate-400 font-medium">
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
