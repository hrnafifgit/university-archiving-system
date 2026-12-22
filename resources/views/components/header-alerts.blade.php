@props([
    'profileLink' => null,
    'userDisplayName' => null,
    'footerRoleDisplay' => null,
    'showOperationalAlerts' => true,
    'showAccountButtons' => true,
    'showProfileButton' => true,
])

@php
    $showOps = $showOperationalAlerts ?? true;
    $showAccBtns = $showAccountButtons ?? true;
    $showProfBtn = $showProfileButton ?? true;
    $uName = $userDisplayName ?? (session('logged_username') ?: 'المستخدم');
    $uRole = $footerRoleDisplay ?? (session('logged_role_name') ?: 'مستخدم');
    $uProfile = $profileLink ?? route('account.show');
@endphp

<div class="relative z-[9950] shrink-0" id="header-alerts-wrapper"
     data-csrf="{{ csrf_token() }}"
     data-summary-url="{{ route('alerts.summary') }}"
     data-scan-url="{{ route('alerts.scan') }}"
     data-dismiss-url="{{ route('alerts.dismiss') }}"
     data-reset-url="{{ route('alerts.reset') }}">
    <button type="button"
            onclick="toggleHeaderAlerts()"
            id="header-alerts-toggle"
            aria-haspopup="true"
            aria-expanded="false"
            aria-controls="header-alerts-popover"
            class="relative w-10 h-10 rounded-full border border-slate-200 bg-white hover:border-primary hover:bg-primary-surface text-primary flex items-center justify-center transition cursor-pointer shadow-2xs"
            title="{{ $uName }} ({{ $uRole }})"
            aria-label="الحساب والتنبيهات">
        <i class="fa-solid fa-user text-[18px]"></i>
        <span class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-emerald-500 border-2 border-white rounded-full"></span>
        <span id="header-alerts-badge"
              class="hidden absolute -top-1 -left-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white font-mono text-[10px] font-black flex items-center justify-center shadow-xs border border-white">
            0
        </span>
    </button>

    <div id="header-alerts-popover"
         class="hidden fixed bottom-2.5 right-2.5 left-2.5 sm:right-20 sm:left-auto sm:w-80 lg:inset-x-auto lg:absolute lg:bottom-full lg:top-auto lg:right-0 lg:left-auto lg:mb-2 lg:w-80 max-w-[calc(100vw-1.25rem)] max-h-[75dvh] flex-col bg-white border border-slate-200 rounded-xl shadow-2xl z-[9995] overflow-hidden text-xs">
        <div class="bg-white px-3 py-2.5 border-b border-slate-200 shrink-0">
            <div class="flex items-center justify-between gap-2 mb-2">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-7 h-7 rounded-full bg-slate-100 text-primary border border-slate-200 flex items-center justify-center text-xs shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="font-black text-slate-900 text-xs truncate">{{ $uName }}</div>
                        <div class="text-2xs font-semibold text-slate-500 truncate">{{ $uRole }}</div>
                    </div>
                </div>
                <button type="button" onclick="toggleHeaderAlerts()" class="w-6 h-6 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 inline-flex items-center justify-center font-bold text-base cursor-pointer shrink-0" aria-label="إغلاق">&times;</button>
            </div>
            @if($showAccBtns)
            <div class="grid {{ $showProfBtn ? 'grid-cols-2' : 'grid-cols-1' }} gap-1.5">
                @if($showProfBtn)
                <a href="{{ $uProfile }}" class="flex items-center justify-center gap-1.5 px-2 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-800 border border-slate-200 font-bold text-compact transition">
                    <i class="fa-regular fa-id-badge text-primary"></i>
                    <span>الملف الشخصي</span>
                </a>
                @endif
                <a href="{{ route('account.show') }}" class="flex items-center justify-center gap-1.5 px-2 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-800 border border-slate-200 font-bold text-compact transition">
                    <i class="fa-solid fa-gear text-slate-600"></i>
                    <span>ضبط الحساب</span>
                </a>
            </div>
            @endif
        </div>

        @if($showOps)
            <div class="bg-slate-50 text-slate-800 px-3 py-1.5 flex items-center justify-between border-b border-slate-200 shrink-0">
                <div class="flex items-center gap-1.5">
                    <i class="fa-regular fa-bell text-slate-500 text-xs"></i>
                    <span class="font-bold text-xs">التنبيهات</span>
                    <span id="header-alerts-count-badge" class="bg-slate-200/80 text-slate-700 font-mono text-2xs px-1.5 py-0.2 rounded font-bold">0</span>
                </div>
                <form method="POST" action="{{ route('alerts.scan') }}" class="inline" data-alert-ajax>
                    @csrf
                    <button type="submit" class="text-2xs bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-0.5 rounded font-semibold cursor-pointer transition" title="تحديث التنبيهات">
                        <i class="fa-solid fa-rotate text-[10px]"></i>
                    </button>
                </form>
            </div>

            <div id="header-alerts-list" class="max-h-56 overflow-y-auto no-scrollbar divide-y divide-slate-100">
                <div class="p-4 text-center text-slate-400">
                    <i class="fa-solid fa-spinner fa-spin text-primary text-sm mb-1 block"></i>
                    <p class="font-semibold text-slate-600 text-compact">جاري تحميل التنبيهات...</p>
                </div>
            </div>

            <div class="bg-slate-50 border-t border-slate-200 px-3 py-2 flex items-center justify-between gap-2 text-compact text-slate-500 shrink-0">
                <div id="header-alerts-footer-actions" class="flex items-center gap-2"></div>
            </div>
        @endif
    </div>
</div>
