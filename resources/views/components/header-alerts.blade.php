@props([
    'profileLink' => null,
    'userDisplayName' => null,
    'footerRoleDisplay' => null,
    'showOperationalAlerts' => true,
])

@php
    $showOps = $showOperationalAlerts ?? true;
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
            class="relative w-9 h-9 rounded-full border border-slate-200 bg-white hover:border-primary hover:bg-primary-surface text-primary flex items-center justify-center transition cursor-pointer shadow-2xs"
            title="{{ $uName }} ({{ $uRole }})"
            aria-label="الحساب والتنبيهات">
        <i class="fa-solid fa-user text-sm"></i>
        <span class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-emerald-500 border-2 border-white rounded-full"></span>
        <span id="header-alerts-badge"
              class="hidden absolute -top-1 -left-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white font-mono text-[10px] font-black flex items-center justify-center shadow-xs border border-white">
            0
        </span>
    </button>

    <div id="header-alerts-popover"
         class="hidden fixed bottom-2 right-[70px] left-2 sm:inset-x-auto sm:absolute sm:bottom-full sm:top-auto sm:right-0 sm:left-auto sm:mb-2 sm:w-80 max-w-[calc(100vw-1rem)] bg-white border border-slate-200 rounded-xl shadow-xl z-[9970] overflow-hidden text-xs">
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
                    <span id="header-alerts-count-badge" class="bg-rose-100 text-rose-700 font-mono text-[10px] px-1.5 py-0.5 rounded font-bold">0</span>
                </div>
                <form method="POST" action="{{ route('alerts.scan') }}" class="inline" data-alert-ajax>
                    @csrf
                    <button type="submit" class="text-[11px] bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-0.5 rounded font-semibold cursor-pointer transition" title="تحديث التنبيهات">
                        <i class="fa-solid fa-rotate text-[10px]"></i>
                    </button>
                </form>
            </div>

            <div id="header-alerts-list" class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                <div class="p-6 text-center text-slate-400">
                    <i class="fa-solid fa-spinner fa-spin text-primary text-base mb-1 block"></i>
                    <p class="font-semibold text-slate-600">يتم تحميل التنبيهات عند فتح القائمة</p>
                </div>
            </div>

            <div class="bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex items-center justify-between gap-2 text-[11px] text-slate-500">
                <div id="header-alerts-footer-actions" class="flex items-center gap-2"></div>
                <a href="{{ route('alerts.index') }}" class="text-primary hover:underline font-semibold shrink-0">عرض الكل</a>
            </div>
        @endif
    </div>
</div>
