@extends('layouts.app')

@section('title', 'جامعة إب - دليل وسجلات الكادر')

@php
    $activeEmpFilterCount = collect(['staff_type', 'college_id', 'rank_id', 'appointing_authority_id', 'is_active'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
    $empIndexUser = \App\Models\AppUser::current();
    $canCreateEmp = $empIndexUser ? $empIndexUser->hasPermission('employees.create') : \App\Models\AppUser::canCurrent('employees.create');
    $canUpdateEmp = ($empIndexUser ? $empIndexUser->hasPermission('employees.update') : \App\Models\AppUser::canCurrent('employees.update'))
        && ! ($empIndexUser?->isSelfOnly() ?? false);
    $canDisableEmp = ($empIndexUser?->isSystemOwner() ?? false) && ($empIndexUser ? $empIndexUser->hasPermission('employees.delete') : \App\Models\AppUser::canCurrent('employees.delete'));
@endphp

@section('subnav_actions')
    <x-subnav-toolbar>
        <x-slot:search>
            <form id="filter-form" method="GET" action="{{ route('employees.index') }}" class="m-0">
                @if(request()->has('archived'))
                    <input type="hidden" name="archived" value="{{ request('archived') }}">
                @endif
                <div class="relative w-full md:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="text" name="search" id="filter_search" value="{{ request('search') }}" data-search-on-enter
                           placeholder="بحث بالاسم أو الرقم..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                </div>
            </form>
        </x-slot:search>

        <x-slot:filter>
            <x-subnav-action onclick="document.getElementById('employees-adv-filters').classList.toggle('hidden')"
                             :variant="$activeEmpFilterCount > 0 ? 'primary-soft' : 'secondary'"
                             :badge="$activeEmpFilterCount > 0 ? $activeEmpFilterCount : null"
                             icon="fa-solid fa-filter" label="تصفية" title="خيارات التصفية" />
        </x-slot:filter>

        @if($canDisableEmp)
            <x-slot:delete>
                <form id="emp-hdr-toggle-form" method="POST" action="#" class="m-0 inline-flex"
                      onsubmit="return submitConfirm(event, window.__selectedEmpToggleMsg || 'هل تريد تغيير حالة تفعيل ملف هذا الكادر؟');">
                    @csrf
                    <x-subnav-action type="submit" id="emp-hdr-toggle" variant="danger" :disabled="true"
                                     icon="fa-solid fa-ban" label="تعطيل" title="تعطيل أو تفعيل الكادر المحدد (نشط 0/1)" />
                </form>
            </x-slot:delete>
        @endif

        @if($canUpdateEmp)
            <x-slot:edit>
                <x-subnav-action id="emp-hdr-edit" href="#" :disabled="true"
                                 icon="fa-solid fa-pen-to-square" label="تعديل" title="تعديل بيانات الكادر المحدد" />
            </x-slot:edit>
        @endif

        @if($canCreateEmp)
            <x-slot:add>
                <x-subnav-action :href="route('employees.create')" variant="primary"
                                 icon="fa-solid fa-plus" label="إضافة" title="إضافة كادر جديد" />
            </x-slot:add>
        @endif
    </x-subnav-toolbar>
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

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">جهة التعيين</label>
                        <select name="appointing_authority_id" id="filter_appointing_authority" form="filter-form" onchange="document.getElementById('filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md truncate">
                            <option value="">كل جهات التعيين</option>
                            @foreach($appointingAuthorities ?? [] as $auth)
                                <option value="{{ $auth->appointing_authority_id }}" {{ (string) request('appointing_authority_id') === (string) $auth->appointing_authority_id ? 'selected' : '' }}>
                                    {{ $auth->name_ar }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">حالة التفعيل (نشط)</label>
                        <select name="is_active" id="filter_is_active" form="filter-form" onchange="document.getElementById('filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                            <option value="">الكل</option>
                            <option value="1" {{ request('is_active') === '1' ? 'selected' : '' }}>نشط (1)</option>
                            <option value="0" {{ request('is_active') === '0' ? 'selected' : '' }}>معطّل (0)</option>
                        </select>
                    </div>
            </div>
        </x-slot:filters>

        <x-slot:mobile>
            @include('employees._mobile_cards', ['employees' => $employees])
        </x-slot:mobile>

        <x-slot:head>
            <tr>
                <th class="py-2.5 px-2.5 w-10 text-center text-slate-500 font-mono">#</th>
                <th class="py-2.5 px-3 w-28 text-center font-mono text-slate-700 whitespace-nowrap">الرقم الوظيفي</th>
                <th class="py-2.5 px-3 text-slate-900">الاسم الرباعي</th>
                <th class="py-2.5 px-3 w-24 text-center text-slate-700">التصنيف</th>
                <th class="py-2.5 px-3 w-48 text-slate-700">الجهة / القسم</th>
                <th class="py-2.5 px-3 w-36 text-slate-700">الرتبة / المسمى</th>
                <th class="py-2.5 px-3 w-24 text-center text-slate-700">الحالة</th>
            </tr>
        </x-slot:head>

        @include('employees._rows', ['employees' => $employees, 'startIndex' => 0])
    </x-data-table>

</div>
@endsection
