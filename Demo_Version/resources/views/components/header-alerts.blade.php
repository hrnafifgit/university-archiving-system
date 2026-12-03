@php
    $alertUser = \App\Models\AppUser::current(request());
    $showOps = $showOperationalAlerts ?? true;
    $alertData = ($alertUser && $showOps)
        ? app(\App\Services\OperationalAlertService::class)->alertsForUser($alertUser)
        : ['alerts' => [], 'unread_count' => 0, 'dismissed_count' => 0, 'scanned_at' => now()->toDateTimeString()];
    $alertCount = $alertData['unread_count'];
    $canManageSystemAlerts = $alertUser && ($alertUser->isSuperAdmin() || $alertUser->hasPermission('users.view|audit_logs.view'));
    $uName = $userDisplayName ?? ($alertUser?->employee?->full_name_ar ?: (session('logged_username') ?: 'المستخدم'));
    $uRole = $footerRoleDisplay ?? (session('logged_role_name') ?: 'مستخدم');
    $uProfile = $profileLink ?? route('account.show');
@endphp

<div class="relative z-[9950] shrink-0" id="header-alerts-wrapper" style="z-index: 9960;"
     data-csrf="{{ csrf_token() }}"
     data-scan-url="{{ route('alerts.scan') }}"
     data-dismiss-url="{{ route('alerts.dismiss') }}"
     data-reset-url="{{ route('alerts.reset') }}">
    <button type="button"
            onclick="toggleHeaderAlerts()"
            id="header-alerts-toggle"
            class="relative w-9 h-9 rounded-full border border-slate-200 bg-white hover:border-primary hover:bg-primary-surface text-primary flex items-center justify-center transition cursor-pointer shadow-2xs"
            title="{{ $uName }} ({{ $uRole }}) — {{ $alertCount }} إشعار">
        <i class="fa-solid fa-user text-sm"></i>
        <span class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-emerald-500 border-2 border-white rounded-full"></span>
        <span id="header-alerts-badge"
              class="{{ $alertCount > 0 ? '' : 'hidden ' }}absolute -top-1 -left-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white font-mono text-[10px] font-black flex items-center justify-center shadow-xs border border-white">
            {{ $alertCount > 99 ? '99+' : $alertCount }}
        </span>
    </button>

    {{-- نافذة الحساب والإعدادات والتنبيهات الموحدة --}}
    <div id="header-alerts-popover"
         style="z-index: 9970;"
         class="hidden fixed bottom-2 right-[70px] left-2 sm:inset-x-auto sm:absolute sm:bottom-full sm:top-auto sm:right-0 sm:left-auto sm:mb-2 sm:w-80 max-w-[calc(100vw-1rem)] bg-white border border-slate-200 rounded-xl shadow-xl z-[9960] overflow-hidden text-xs">
        {{-- بطاقة المستخدم + أزرار الملف الشخصي وإعدادات الحساب --}}
        <div class="bg-primary-surface/60 px-3.5 py-3 border-b border-slate-200">
            <div class="flex items-center justify-between gap-2 mb-2.5">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center text-xs shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="font-black text-slate-900 text-xs truncate">{{ $uName }}</div>
                        <div class="text-[11px] font-bold text-primary truncate">{{ $uRole }}</div>
                    </div>
                </div>
                <button type="button" onclick="toggleHeaderAlerts()" class="text-slate-400 hover:text-slate-700 px-1 font-bold text-base cursor-pointer" aria-label="إغلاق">&times;</button>
            </div>
            <div class="grid grid-cols-2 gap-1.5">
                <a href="{{ $uProfile }}" class="flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white hover:bg-primary hover:text-white text-slate-700 border border-slate-200 font-bold text-xs transition">
                    <i class="fa-regular fa-id-badge"></i>
                    <span>الملف الشخصي</span>
                </a>
                <a href="{{ route('account.show') }}" class="flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white hover:bg-primary hover:text-white text-slate-700 border border-slate-200 font-bold text-xs transition">
                    <i class="fa-solid fa-gear"></i>
                    <span>ضبط الحساب</span>
                </a>
            </div>
        </div>

        @if($showOps)
        <div class="bg-slate-50 text-slate-800 px-3.5 py-2 flex items-center justify-between border-b border-slate-200">
            <div class="flex items-center gap-2">
                <i class="fa-regular fa-bell text-primary text-xs"></i>
                <span class="font-bold text-xs">التنبيهات</span>
                <span id="header-alerts-count-badge" class="bg-rose-100 text-rose-700 font-mono text-[10px] px-1.5 py-0.5 rounded font-bold">{{ $alertCount }}</span>
            </div>
            <form method="POST" action="{{ route('alerts.scan') }}" class="inline" data-alert-ajax>
                @csrf
                <button type="submit" class="text-[11px] bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-0.5 rounded font-semibold cursor-pointer transition" title="تحديث التنبيهات">
                    <i class="fa-solid fa-rotate text-[10px]"></i>
                </button>
            </form>
        </div>
        @endif

        <div id="header-alerts-list" class="max-h-72 overflow-y-auto divide-y divide-slate-100">
            @forelse($alertData['alerts'] as $alert)
                @php
                    $dotColor = match($alert['severity'] ?? 'info') {
                        'danger' => 'bg-rose-500',
                        'warning' => 'bg-amber-500',
                        default => 'bg-primary',
                    };
                @endphp
                <div class="px-3.5 py-2.5 hover:bg-slate-50 transition flex items-start justify-between gap-2">
                    <div class="flex items-start gap-2 min-w-0 flex-1">
                        <span class="w-1.5 h-1.5 rounded-full {{ $dotColor }} mt-1.5 shrink-0"></span>
                        <div class="min-w-0 flex-1">
                            <a href="{{ $alert['url'] }}" class="font-semibold text-slate-800 hover:text-primary hover:underline block truncate leading-snug" title="{{ $alert['title'] }}">
                                {{ $alert['title'] }}
                            </a>
                            <p class="text-[11px] text-slate-500 mt-0.5 truncate leading-snug" title="{{ $alert['summary'] }}">{{ $alert['summary'] }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('alerts.dismiss') }}" class="shrink-0" data-alert-ajax>
                        @csrf
                        <input type="hidden" name="alert_key" value="{{ $alert['alert_key'] }}">
                        <button type="submit" class="text-slate-400 hover:text-slate-700 px-1 py-0.5 text-[11px] cursor-pointer" title="إخفاء">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </form>
                </div>
            @empty
                <div class="p-6 text-center text-slate-400">
                    <i class="fa-regular fa-circle-check text-xl text-emerald-500 mb-1 block"></i>
                    <p class="font-semibold text-slate-600">لا توجد تنبيهات حالياً</p>
                </div>
            @endforelse
        </div>

        <div class="bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex items-center justify-between gap-2 text-[11px] text-slate-500">
            <div id="header-alerts-footer-actions" class="flex items-center gap-2">
                @if($alertCount > 0)
                    <form method="POST" action="{{ route('alerts.dismiss') }}" class="inline" data-alert-ajax>
                        @csrf
                        <input type="hidden" name="alert_key" value="__all__">
                        <button type="submit" class="text-slate-600 hover:text-primary font-semibold cursor-pointer">تجاهل الكل</button>
                    </form>
                @endif
                @if(($alertData['dismissed_count'] ?? 0) > 0)
                    <form method="POST" action="{{ route('alerts.reset') }}" class="inline" data-alert-ajax>
                        @csrf
                        <button type="submit" class="text-primary hover:underline font-semibold cursor-pointer">
                            إظهار المخفي ({{ $alertData['dismissed_count'] }})
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
