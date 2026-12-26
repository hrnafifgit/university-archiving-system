@php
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

@forelse($users as $u)
    @php
        $rowNumber = ($users->firstItem() ?? 1) + $loop->index;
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
        $isSessionOnline = $u->hasActiveSessionNow();
        $isPrimaryOwner = $u->isPrimarySystemOwner();
        $isDelegatedSuper = $u->isSuperAdmin() && !$isPrimaryOwner;
        $isSelfRow = (string) $u->user_id === (string) session('logged_user_id');
        $directAllowCount = $u->directPermissions->filter(fn ($p) => strtolower((string) ($p->pivot?->effect ?? 'allow')) !== 'deny')->count();
        $directDenyCount = $u->directPermissions->filter(fn ($p) => strtolower((string) ($p->pivot?->effect ?? 'allow')) === 'deny')->count();
        $canSwipeEditUser = \App\Models\AppUser::canCurrent('users.update');
    @endphp
    <tr class="hover:bg-slate-50/80 transition cursor-pointer {{ $rowNumber % 2 == 0 ? 'bg-slate-50/30' : 'bg-white' }}"
        data-user-row
        data-swipe-row
        data-swipe-right-url="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id]) }}"
        data-swipe-right-label="الصلاحيات"
        data-swipe-right-icon="fa-solid fa-shield-halved"
        data-swipe-right-tone="emerald"
        @if($canSwipeEditUser)
        data-swipe-left-action="user-edit"
        data-swipe-left-label="تعديل"
        data-swipe-left-icon="fa-solid fa-pen-to-square"
        data-swipe-left-tone="amber"
        @endif
        data-user="{{ json_encode($projectUserPayload($u), JSON_UNESCAPED_UNICODE) }}"
        data-username="{{ $u->username }}"
        data-is-admin="{{ $isPrimaryOwner ? '1' : '0' }}"
        data-is-primary-owner="{{ $isPrimaryOwner ? '1' : '0' }}"
        data-is-super-admin="{{ $u->isSuperAdmin() ? '1' : '0' }}"
        data-is-self="{{ $isSelfRow ? '1' : '0' }}"
        data-is-active="{{ $u->is_active ? '1' : '0' }}"
        data-is-locked="{{ $u->isLocked() ? '1' : '0' }}"
        data-update-url="{{ route('users.update', $u->user_id) }}"
        data-toggle-url="{{ route('users.toggle', $u->user_id) }}"
        data-lock-url="{{ route('users.lock', $u->user_id) }}"
        data-unlock-url="{{ route('users.unlock', $u->user_id) }}"
        data-perms-url="{{ route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id]) }}">
        <td class="py-2.5 px-3 text-center text-slate-400 font-mono">{{ $rowNumber }}</td>
        <td class="py-2.5 px-3 font-mono font-bold text-slate-900 truncate">
            {{ $u->username }}
            @if($isPrimaryOwner)
                <span class="text-2xs font-sans font-semibold bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded border border-slate-300 mr-1" title="مالك النظام الرئيسي — محصّن ضد التخفيض والتعطيل والمنع">مالك رئيسي</span>
            @elseif($isDelegatedSuper)
                <span class="text-2xs font-sans font-semibold bg-amber-50 text-amber-800 px-1.5 py-0.5 rounded border border-amber-200 mr-1" title="مدير نظام إضافي — ينوب عن المدير الرئيسي ويمكن تعديل دوره أو تقييد صلاحياته">مدير إضافي</span>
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
                          title="{{ $role->role_code }}">
                        <i class="fa-solid {{ $rb['icon'] }} text-2xs"></i>
                        <span>{{ $role->role_name }}</span>
                    </span>
                @endforeach
                @if($directAllowCount > 0)
                    <span class="text-2xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded px-1" title="صلاحيات استثنائية إضافية">+{{ $directAllowCount }}</span>
                @endif
                @if($directDenyCount > 0)
                    <span class="text-2xs font-semibold text-rose-700 bg-rose-50 border border-rose-200 rounded px-1" title="استثناءات منع نشطة">−{{ $directDenyCount }} منع</span>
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
        <td class="py-2.5 px-2 text-center whitespace-nowrap">
            <span class="inline-block w-2.5 h-2.5 rounded-full {{ $isSessionOnline ? 'bg-emerald-500 ring-2 ring-emerald-500/20' : 'bg-rose-500 ring-2 ring-rose-500/20' }}"
                  role="img"
                  title="{{ $isSessionOnline ? 'جلسة نشطة' : 'غير نشط' }}"
                  aria-label="{{ $isSessionOnline ? 'جلسة نشطة' : 'غير نشط' }}"></span>
        </td>
        <td class="py-2.5 px-3 text-center font-mono text-compact text-slate-500 whitespace-nowrap">
            {{ $u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : '—' }}
        </td>
    </tr>
@empty
    @if($users->currentPage() === 1)
        <tr>
            <td colspan="9" class="py-12 text-center text-slate-400 font-medium">
                <i class="fa-solid fa-users text-3xl text-slate-300 mb-2 block"></i>
                لا توجد حسابات مطابقة لمعايير البحث.
            </td>
        </tr>
    @endif
@endforelse
