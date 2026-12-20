@extends('layouts.app')

@section('title', 'جامعة إب — لوحة التحكم والمؤشرات')

@section('content')
    @php
        $greetUser = $currentUser ?? null;
        $greetName = $greetUser?->employee?->full_name_ar ?: (session('logged_username') ?: 'بك');
        $greetFirst = \Illuminate\Support\Str::of($greetName)->explode(' ')->first() ?: $greetName;
        $greetHour = (int) now()->format('G');
        $greetText = $greetHour < 12 ? 'صباح الخير' : 'مساء الخير';
        $greetRole = $greetUser?->roles?->pluck('role_name')->filter()->implode('، ') ?: session('logged_role_name', '');
        $greetDate = now()->locale('ar')->translatedFormat('l، j F Y');
    @endphp
    <div class="uas-dash-hero relative shrink-0 mb-3 overflow-hidden rounded-2xl border border-slate-200 bg-white px-4 py-3 sm:px-5 sm:py-3.5 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <div class="flex items-center gap-3 min-w-0">
            <span class="uas-topbar-icon hidden sm:inline-flex w-11 h-11 rounded-2xl items-center justify-center shrink-0" aria-hidden="true">
                <i class="fa-solid {{ $greetHour < 17 ? 'fa-sun' : 'fa-moon' }} text-base"></i>
            </span>
            <div class="min-w-0">
                <p class="text-xs font-bold text-gold">{{ $greetDate }}</p>
                <h1 class="mt-0.5 text-lg sm:text-xl font-black text-slate-900 truncate">{{ $greetText }}، {{ $greetFirst }}</h1>
                @if($greetRole)
                    <p class="text-xs text-slate-500 font-semibold truncate">{{ $greetRole }} — نظرة عامة على مؤشرات الكادر والأرشيف</p>
                @endif
            </div>
        </div>
        <span class="uas-status-pill relative inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-bold text-slate-600 shadow-xs">
            <span class="relative flex w-2 h-2"><span class="absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-60 animate-ping motion-reduce:animate-none"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-emerald-500"></span></span>
            تحديث لحظي للمؤشرات
        </span>
    </div>
    <div id="dashboard-live-root"
         data-live-url="{{ route('dashboard.live_data') }}"
         data-live-audit-url="{{ route('dashboard.live_audit_stats') }}"
         class="flex-1 flex flex-col min-h-0">
        @include('dashboard._admin')
    </div>
@endsection
