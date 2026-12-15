@extends('layouts.app')

@section('title', 'جامعة إب - مركز الإشعارات والتنبيهات')

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:extra>
            <span id="alerts-result-count" data-result-count class="hidden sm:inline-flex h-[34px] min-w-[72px] px-2.5 items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                {{ number_format($alerts->count()) }} نتيجة
            </span>
        </x-slot:extra>

        <x-slot:search>
            <form method="GET" action="{{ route('alerts.index') }}" class="m-0">
                <input type="hidden" name="category" value="{{ $selectedCategory }}">
                <input type="hidden" name="severity" value="{{ $selectedSeverity }}">
                <input type="hidden" name="alert_type" value="{{ $selectedPersistedType ?? 'all' }}">
                <input type="hidden" name="status" value="{{ $selectedPersistedStatus ?? 'open_all' }}">
                <input type="hidden" name="tab" value="{{ $activeTab ?? 'all' }}">
                <div class="relative w-full md:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="search" name="search" value="{{ $searchQuery }}" data-auto-filter data-auto-filter-delay="650"
                           placeholder="ابحث في الإشعارات..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white rounded-md">
                </div>
            </form>
        </x-slot:search>

        <x-slot:actions>
            <x-subnav-action :href="route('alerts.index')"
                             :disabled="!($selectedCategory !== 'all' || $selectedSeverity !== 'all' || $searchQuery !== '')"
                             icon="fa-solid fa-rotate-left" label="إعادة" title="إعادة ضبط التصفية" />
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection

@section('content')
<div id="alerts-live-workspace"
     data-live-url="{{ request()->fullUrl() }}"
     class="w-full space-y-3 pb-3 lg:pb-4">
    @include('alerts._workspace')
</div>
@endsection
