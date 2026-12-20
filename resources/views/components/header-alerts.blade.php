@props([
    'profileLink' => null,
    'userDisplayName' => null,
    'footerRoleDisplay' => null,
    'showOperationalAlerts' => true,
    'showAccountButtons' => true,
])

@php
    $showOps = $showOperationalAlerts ?? true;
    $showAccBtns = $showAccountButtons ?? true;
    $uName = $userDisplayName ?? (session('logged_username') ?: 'المستخدم');
    $uRole = $footerRoleDisplay ?? (session('logged_role_name') ?: 'مستخدم');
    $uProfile = $profileLink ?? route('account.show');
@endphp

<div class="relative z-[9950] shrink-0" id="header-alerts-wrapper"
     data-csrf="{{ csrf_token() }}"
     data-summary-url="{{ route('alerts.summary') }}"
     data-alerts-url="{{ route('alerts.index') }}"
     data-scan-url="{{ route('alerts.scan') }}"
     data-dismiss-url="{{ route('alerts.dismiss') }}"
     data-reset-url="{{ route('alerts.reset') }}">
    <button type="button"
            onclick="toggleHeaderAlerts()"
            id="header-alerts-toggle"
            aria-haspopup="true"
            aria-expanded="false"
            aria-controls="header-alerts-popover"
            class="uas-rail-btn relative w-10 h-10 rounded-2xl flex items-center justify-center cursor-pointer"
            title="{{ $uName }} ({{ $uRole }})"
            aria-label="الحساب والتنبيهات">
        <i class="fa-solid fa-user text-sm"></i>
        <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 bg-emerald-400 border-2 border-[#0d3b28] rounded-full shadow-[0_0_8px_rgb(52_211_153/0.7)]"></span>
        <span id="header-alerts-badge"
              class="hidden absolute -top-1 -left-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white font-mono text-[10px] font-black flex items-center justify-center shadow-xs border border-white">
            0
        </span>
    </button>

    <div id="header-alerts-popover"
         class="uas-popover hidden fixed bottom-2.5 right-2.5 left-2.5 sm:right-20 sm:left-auto sm:w-80 lg:inset-x-auto lg:absolute lg:bottom-full lg:top-auto lg:right-0 lg:left-auto lg:mb-2 lg:w-[22rem] max-w-[calc(100vw-1.25rem)] max-h-[75dvh] flex-col bg-white border border-slate-200 rounded-2xl shadow-2xl z-[9995] overflow-hidden text-xs">
        <div class="relative bg-gradient-to-b from-primary-surface/70 to-white px-3.5 py-3 border-b border-slate-200 shrink-0">
            <div class="flex items-center justify-between gap-2 mb-2">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-10 h-10 rounded-2xl bg-primary text-gold-light ring-4 ring-white shadow-md flex items-center justify-center text-sm shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="font-black text-slate-900 text-sm truncate">{{ $uName }}</div>
                        <div class="text-2xs font-semibold text-slate-500 truncate">{{ $uRole }}</div>
                    </div>
                </div>
                <button type="button" onclick="toggleHeaderAlerts()" class="w-7 h-7 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white inline-flex items-center justify-center font-bold text-base cursor-pointer shrink-0 transition-colors" aria-label="إغلاق">&times;</button>
            </div>
            @if($showAccBtns)
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ $uProfile }}" class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-xl bg-white hover:bg-slate-50 hover:border-primary/30 text-slate-800 border border-slate-200 font-bold text-compact shadow-xs transition">
                    <i class="fa-regular fa-id-badge text-primary"></i>
                    <span>الملف الشخصي</span>
                </a>
                <a href="{{ route('account.show') }}" class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-xl bg-white hover:bg-slate-50 hover:border-primary/30 text-slate-800 border border-slate-200 font-bold text-compact shadow-xs transition">
                    <i class="fa-solid fa-gear text-slate-600"></i>
                    <span>ضبط الحساب</span>
                </a>
            </div>
            @endif
        </div>

        @if($showOps)
            <div class="bg-white text-slate-800 px-3.5 py-2 flex items-center justify-between border-b border-slate-100 shrink-0">
                <div class="flex items-center gap-1.5">
                    <i class="fa-regular fa-bell text-gold text-xs"></i>
                    <span class="font-bold text-xs">التنبيهات</span>
                    <span id="header-alerts-count-badge" class="bg-primary-surface text-primary font-mono text-2xs px-1.5 py-0.2 rounded-full font-bold">0</span>
                </div>
                <form method="POST" action="{{ route('alerts.scan') }}" class="inline" data-alert-ajax>
                    @csrf
                    <button type="submit" class="text-2xs bg-white hover:bg-slate-50 hover:text-primary text-slate-600 border border-slate-200 w-7 h-7 inline-flex items-center justify-center rounded-lg font-semibold cursor-pointer transition" title="تحديث التنبيهات">
                        <i class="fa-solid fa-rotate text-[10px]"></i>
                    </button>
                </form>
            </div>

            <div id="header-alerts-list" class="max-h-56 overflow-y-auto no-scrollbar divide-y divide-slate-100">
                <div class="uas-skeleton-list p-3" aria-busy="true">
                    <div class="uas-skeleton-row"><span class="uas-skeleton uas-skeleton--dot"></span><span class="uas-skeleton uas-skeleton--w1"></span></div>
                    <div class="uas-skeleton-row"><span class="uas-skeleton uas-skeleton--dot"></span><span class="uas-skeleton uas-skeleton--w2"></span></div>
                    <div class="uas-skeleton-row"><span class="uas-skeleton uas-skeleton--dot"></span><span class="uas-skeleton uas-skeleton--w3"></span></div>
                    <p class="sr-only">جاري تحميل التنبيهات...</p>
                </div>
            </div>

            <div class="bg-slate-50/80 border-t border-slate-200 px-3.5 py-2 flex items-center justify-between gap-2 text-compact text-slate-500 shrink-0">
                <div id="header-alerts-footer-actions" class="flex items-center gap-2"></div>
                <a href="{{ route('alerts.index') }}" class="text-primary hover:text-primary-dark font-bold shrink-0 inline-flex items-center gap-1">عرض الكل <i class="fa-solid fa-arrow-left text-[10px]"></i></a>
            </div>
        @endif
    </div>
</div>
