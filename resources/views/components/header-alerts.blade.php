@php
    $alertUser = \App\Models\AppUser::current(request());
    $alertData = $alertUser
        ? app(\App\Services\OperationalAlertService::class)->alertsForUser($alertUser)
        : ['alerts' => [], 'unread_count' => 0, 'dismissed_count' => 0, 'scanned_at' => now()->toDateTimeString()];
    $alertCount = $alertData['unread_count'];
    $canManageSystemAlerts = $alertUser && ($alertUser->isSuperAdmin() || $alertUser->hasPermission('manage_users'));
@endphp

<div class="relative shrink-0" id="header-alerts-wrapper"
     data-csrf="{{ csrf_token() }}"
     data-scan-url="{{ route('alerts.scan') }}"
     data-dismiss-url="{{ route('alerts.dismiss') }}"
     data-reset-url="{{ route('alerts.reset') }}">
    <button type="button"
            onclick="toggleHeaderAlerts()"
            id="header-alerts-toggle"
            class="relative w-7 h-7 rounded-full border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 hover:text-primary flex items-center justify-center transition cursor-pointer"
            title="التنبيهات والإشعارات التشغيلية ({{ $alertCount }})">
        <i class="fa-regular fa-bell text-[11px]"></i>
        <span id="header-alerts-badge"
              class="{{ $alertCount > 0 ? '' : 'hidden ' }}absolute -top-1 -left-1 min-w-[15px] h-3.5 px-1 rounded-full bg-rose-600 text-white font-mono text-[9px] font-black flex items-center justify-center shadow-xs">
            {{ $alertCount > 99 ? '99+' : $alertCount }}
        </span>
    </button>

    {{-- نافذة/نموذج التنبيهات العائمة داخل حدود الشاشة --}}
    <div id="header-alerts-popover"
         class="hidden fixed top-[54px] inset-x-2 sm:inset-x-auto sm:absolute sm:top-full sm:left-0 sm:right-auto sm:mt-1.5 sm:w-96 max-w-[calc(100vw-1rem)] bg-white border border-slate-200 rounded-xl shadow-2xl z-[80] overflow-hidden text-xs">
        <div class="bg-slate-900 text-white px-3.5 py-2.5 flex items-center justify-between border-b border-slate-800">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-bell text-gold text-xs"></i>
                <span class="font-bold text-xs">التنبيهات التشغيلية</span>
                <span id="header-alerts-count-badge" class="bg-white/10 text-amber-300 font-mono text-[10px] px-1.5 py-0.5 rounded font-bold">{{ $alertCount }}</span>
            </div>
            <div class="flex items-center gap-1.5">
                <form method="POST" action="{{ route('alerts.scan') }}" class="inline" data-alert-ajax>
                    @csrf
                    <button type="submit" class="text-[11px] bg-white/10 hover:bg-white/20 text-white px-2 py-0.5 rounded font-bold cursor-pointer transition" title="إعادة فحص الآن">
                        <i class="fa-solid fa-rotate text-[10px]"></i> تحديث
                    </button>
                </form>
                <button type="button" onclick="toggleHeaderAlerts()" class="text-slate-400 hover:text-white px-1 font-bold cursor-pointer" aria-label="إغلاق">&times;</button>
            </div>
        </div>

        <div id="header-alerts-list" class="max-h-72 overflow-y-auto divide-y divide-slate-100">
            @forelse($alertData['alerts'] as $alert)
                @php
                    $toneStyle = match($alert['severity'] ?? 'info') {
                        'danger' => ['dot' => 'bg-rose-600', 'text' => 'text-rose-800'],
                        'warning' => ['dot' => 'bg-amber-500', 'text' => 'text-amber-800'],
                        default => ['dot' => 'bg-sky-600', 'text' => 'text-slate-800'],
                    };
                @endphp
                <div class="p-2.5 px-3 hover:bg-slate-50/90 transition flex items-start justify-between gap-2">
                    <div class="flex items-start gap-2 min-w-0 flex-1">
                        <span class="w-2 h-2 rounded-full {{ $toneStyle['dot'] }} mt-1.5 shrink-0"></span>
                        <div class="min-w-0 flex-1">
                            <a href="{{ $alert['url'] }}" class="font-bold {{ $toneStyle['text'] }} hover:text-primary hover:underline block leading-snug">
                                {{ $alert['title'] }}
                            </a>
                            <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">{{ $alert['summary'] }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('alerts.dismiss') }}" class="shrink-0" data-alert-ajax>
                        @csrf
                        <input type="hidden" name="alert_key" value="{{ $alert['alert_key'] }}">
                        <button type="submit" class="text-slate-400 hover:text-slate-700 px-1 py-0.5 text-[11px] cursor-pointer" title="إخفاء التنبيه">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </form>
                </div>
            @empty
                <div class="p-6 text-center text-slate-400">
                    <i class="fa-regular fa-circle-check text-2xl text-emerald-500 mb-1.5 block"></i>
                    <p class="font-bold text-slate-600">لا توجد تنبيهات نشطة حالياً</p>
                    <p class="text-[11px] mt-0.5">جميع السجلات والعقود والطلبات محدثة.</p>
                </div>
            @endforelse
        </div>

        <div class="bg-slate-50 border-t border-slate-200 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
            <div id="header-alerts-footer-actions" class="flex items-center gap-2">
                @if($alertCount > 0)
                    <form method="POST" action="{{ route('alerts.dismiss') }}" class="inline" data-alert-ajax>
                        @csrf
                        <input type="hidden" name="alert_key" value="__all__">
                        <button type="submit" class="text-slate-600 hover:text-primary font-bold cursor-pointer">تجاهل الكل</button>
                    </form>
                @endif
                @if(($alertData['dismissed_count'] ?? 0) > 0)
                    <form method="POST" action="{{ route('alerts.reset') }}" class="inline" data-alert-ajax>
                        @csrf
                        <button type="submit" class="text-primary hover:underline font-bold cursor-pointer">
                            إظهار المخفي ({{ $alertData['dismissed_count'] }})
                        </button>
                    </form>
                @endif
            </div>
            @if($canManageSystemAlerts)
                <a href="{{ route('maintenance.backups.index') }}" class="text-primary hover:underline font-bold flex items-center gap-1">
                    <i class="fa-solid fa-database text-[10px]"></i> النسخ والسلامة
                </a>
            @endif
        </div>
    </div>
</div>
