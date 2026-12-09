@extends('layouts.app')

@section('title', 'جامعة إب - دليل وسجلات الكادر')

@php
    $activeEmpFilterCount = collect(['staff_type', 'college_id', 'rank_id'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
@endphp

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-end gap-1.5 text-xs max-w-full min-w-0">
        <form id="filter-form" method="GET" action="{{ route('employees.index') }}" class="contents">
            @if(request()->has('archived'))
                <input type="hidden" name="archived" value="{{ request('archived') }}">
            @endif
            <div class="relative min-w-[140px] flex-1 sm:flex-none sm:w-56">
                <input type="text" name="search" id="filter_search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث بالاسم أو الرقم..."
                       class="w-full h-[34px] bg-white border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary font-medium rounded-lg">
                <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
            </div>
            <span id="header-loaded-count"
                  class="h-[34px] min-w-[72px] px-2.5 inline-flex items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600"
                  aria-live="polite">
                {{ number_format((int) $totalMatched) }} نتيجة
            </span>
            <x-button type="button"
                    :variant="$activeEmpFilterCount > 0 ? 'primary-soft' : 'secondary'"
                    size="xs"
                    onclick="document.getElementById('employees-adv-filters').classList.toggle('hidden')"
                    class="h-[34px] px-2.5 text-xs gap-1.5 rounded-lg {{ $activeEmpFilterCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                <i class="fa-solid fa-sliders text-compact"></i>
                <span>تصفية</span>
                @if($activeEmpFilterCount > 0)
                    <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeEmpFilterCount }}</span>
                @endif
            </x-button>
        </form>

        @php
            $empIndexUser = \App\Models\AppUser::current();
            $canSwitchArchivedView = $empIndexUser
                ? ($empIndexUser->isUniversityScoped() || $empIndexUser->isSuperAdmin())
                : (in_array(session('logged_scope_level'), ['system', 'university']) || session('logged_role_code') === 'SUPER_ADMIN');
        @endphp
        @if($canSwitchArchivedView)
            <a href="{{ route('employees.index', array_merge(request()->except('archived', 'status_filter', 'page'), ['archived' => 0])) }}"
               class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[50px] border {{ empty($isArchivedView) ? 'bg-primary text-white border-primary shadow-2xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-primary' }}">
                <i class="fa-solid fa-user-check text-sm {{ empty($isArchivedView) ? 'text-white' : 'text-slate-500' }}"></i>
                <span class="text-[11px] leading-tight">النشط</span>
            </a>
            <a href="{{ route('employees.index', array_merge(request()->except('archived', 'status_filter', 'page'), ['archived' => 1])) }}"
               class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[50px] border {{ !empty($isArchivedView) ? 'bg-primary text-white border-primary shadow-2xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-primary' }}"
               title="عرض سجلات المتقاعدين">
                <i class="fa-solid fa-box-archive text-sm {{ !empty($isArchivedView) ? 'text-white' : 'text-slate-500' }}"></i>
                <span class="text-[11px] leading-tight">متقاعد</span>
            </a>
        @endif


        @perm('employees.export')
            <button type="button" id="top-emp-print-btn" onclick="window.print()"
                    class="px-2.5 py-1.5 rounded-lg bg-white text-slate-400 border-slate-200 opacity-50 font-bold transition border inline-flex flex-col items-center justify-center gap-0.5 shrink-0 min-w-[50px] cursor-pointer whitespace-nowrap"
                    title="طباعة القائمة A4">
                <i class="fa-solid fa-print text-sm"></i>
                <span class="text-[11px] leading-tight">طباعة</span>
            </button>
        @endperm

        @if(\App\Models\AppUser::current()?->isSystemOwner())
            <div class="h-8 w-px bg-slate-200 shrink-0 hidden sm:block mx-0.5"></div>
            <div class="inline-flex items-center gap-1.5 shrink-0">
                @perm('employees.delete')
                    @if(empty($isArchivedView))
                        <button type="button" id="top-bulk-status-btn" disabled onclick="submitBulkStatus('archive')"
                                class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[46px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                                title="تقاعد المحددين">
                            <i class="fa-solid fa-box-archive text-sm"></i>
                            <span class="text-[11px] leading-tight">متقاعد</span>
                        </button>
                    @else
                        <button type="button" id="top-bulk-status-btn" disabled onclick="submitBulkStatus('restore')"
                                class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[46px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                                title="تنشيط المحددين">
                            <i class="fa-solid fa-rotate-left text-sm"></i>
                            <span class="text-[11px] leading-tight">تنشيط</span>
                        </button>
                    @endif
                @endperm
            </div>
        @endif
    </div>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    <x-data-table
        :url="route('employees.index')"
        :hasMore="$employeesHasMore ?? $employees->hasMorePages()"
        :capReached="$employeesCapReached ?? false"
        :actualTotal="$totalMatched ?? $employees->total()"
        searchInputSelector="#filter-form input[name='search']"
        formId="filter-form"
        scrollId="table-scroll-container"
        tbodyId="employees-tbody"
        mobileListId="employees-mobile-list"
        spinnerId="scroll-spinner-container"
        countId="header-loaded-count"
        indicatorId="scroll-down-indicator"
        scrollClass="hidden md:block print:block flex-1 overflow-x-auto overflow-y-auto no-scrollbar min-h-0 relative"
        tableClass="w-full min-w-[920px] text-right text-xs border-collapse">
        <x-slot:filters>
            <!-- لوحة التصفية المتقدمة القابلة للطي -->
            <div id="employees-adv-filters" class="{{ $activeEmpFilterCount > 0 ? '' : 'hidden ' }}px-2.5 py-2 border-b border-slate-200 bg-slate-50/80 grid grid-cols-1 sm:grid-cols-3 gap-2 print:hidden">
                    <div class="min-w-0">
                        @php
                            $empFilterUser = \App\Models\AppUser::current();
                            $canFilterAcad = $empFilterUser?->canAccessStaffType('academic') ?? true;
                            $canFilterAdmin = $empFilterUser?->canAccessStaffType('administrative') ?? true;
                        @endphp
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">التصنيف الوظيفي</label>
                        <select name="staff_type" id="filter_staff_type" form="filter-form" onchange="document.getElementById('filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                            <option value="">كل الأصناف</option>
                            @if($canFilterAcad)
                                <option value="academic" {{ request('staff_type') == 'academic' ? 'selected' : '' }}>أكاديمي (شامل المتعاقدين)</option>
                            @endif
                            @if($canFilterAdmin)
                                <option value="administrative" {{ request('staff_type') == 'administrative' ? 'selected' : '' }}>إداري (شامل المتعاقدين)</option>
                            @endif
                            @if($canFilterAcad || $canFilterAdmin)
                                <option value="hourly" {{ request('staff_type') == 'hourly' ? 'selected' : '' }}>متعاقد (أكاديمي / إداري)</option>
                            @endif
                            @if($canFilterAcad && $canFilterAdmin)
                                <option value="dual" {{ request('staff_type') == 'dual' ? 'selected' : '' }}>مزدوج المهام (ملاحظة)</option>
                            @endif
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الكلية / الجهة</label>
                        <select name="college_id" id="filter_college" form="filter-form" onchange="document.getElementById('filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md truncate">
                            <option value="">كل الكليات والجهات</option>
                            @foreach($colleges as $col)
                                <option value="{{ $col->organizational_unit_id }}" {{ request('college_id') == $col->organizational_unit_id ? 'selected' : '' }}>
                                    {{ $col->unit_name_ar }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الرتبة العلمية</label>
                        <select name="rank_id" id="filter_rank" form="filter-form" onchange="document.getElementById('filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                            <option value="">كل الرتب</option>
                            @foreach($ranks as $rnk)
                                <option value="{{ $rnk->academic_rank_id }}" {{ request('rank_id') == $rnk->academic_rank_id ? 'selected' : '' }}>
                                    {{ $rnk->rank_name_ar }}
                                </option>
                            @endforeach
                        </select>
                    </div>
            </div>
        </x-slot:filters>

        <x-slot:mobile>
            @include('employees._mobile_cards', ['employees' => $employees])
        </x-slot:mobile>

        <x-slot:head>
            <tr>
                <th class="py-2.5 px-2 w-8 text-center print:hidden">
                    <input type="checkbox" id="bulk-select-all" class="rounded border-slate-300 text-primary focus:ring-primary cursor-pointer" title="تحديد / إلغاء تحديد الكل">
                </th>
                <th class="py-2.5 px-2.5 w-10 text-center text-slate-500 font-mono">#</th>
                <th class="py-2.5 px-3 w-28 text-center font-mono text-slate-700 whitespace-nowrap">الرقم الوظيفي</th>
                <th class="py-2.5 px-3 text-slate-900">الاسم الرباعي</th>
                <th class="py-2.5 px-3 w-24 text-center text-slate-700">التصنيف</th>
                <th class="py-2.5 px-3 w-48 text-slate-700">الجهة / القسم</th>
                <th class="py-2.5 px-3 w-36 text-slate-700">الرتبة / المسمى</th>
                <th class="py-2.5 px-3 w-24 text-center text-slate-700">الحالة</th>
                <th class="py-2.5 px-3 w-24 text-center text-slate-700">إجراءات</th>
            </tr>
        </x-slot:head>

        @include('employees._rows', ['employees' => $employees, 'startIndex' => 0])
    </x-data-table>

</div>

{{-- نماذج الإرسال المخفية للعمليات الجماعية --}}
<form id="bulk-status-form" method="POST" action="{{ route('employees.bulk_status') }}" class="hidden">
    @csrf
    <input type="hidden" name="action" id="bulk-status-action" value="archive">
    <div id="bulk-status-inputs"></div>
</form>
@endsection
