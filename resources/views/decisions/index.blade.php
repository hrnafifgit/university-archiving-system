@extends('layouts.app')

@section('title', 'جامعة إب - سجل القرارات الإدارية')

@php
    $canUpdateDecisions = $canUpdateDecisions ?? \App\Models\AppUser::canCurrent('decisions.update');
    $canManageDecisions = $canManageDecisions ?? $canUpdateDecisions;
    $canDeleteDecisions = $canDeleteDecisions ?? ((\App\Models\AppUser::current()?->isSystemOwner() ?? false) && \App\Models\AppUser::canCurrent('decisions.delete'));
    $canCreateDecisions = \App\Models\AppUser::canCurrent('decisions.create');
    $hasDecFilter = request()->filled('type_id') || request()->filled('is_valid');
@endphp

@section('subnav_actions')
    <x-subnav-toolbar extra-align="start">
        <x-slot:extra>
            <span id="decisions-loaded-count" data-result-count class="hidden sm:inline-flex h-[34px] min-w-[72px] px-2.5 items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                {{ number_format((int) $decisions->total()) }} نتيجة
            </span>
            <x-subnav-action id="dec-hdr-download" href="#" :disabled="true"
                             icon="fa-solid fa-download" label="تنزيل" title="تنزيل وثيقة القرار" />
        </x-slot:extra>

        <x-slot:search>
            <form id="decisions-filter-form" method="GET" action="{{ route('decisions.index') }}" class="m-0">
                <div class="relative w-full md:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="text" name="search" value="{{ request('search') }}" data-search-on-enter
                           placeholder="بحث برقم القرار أو الكادر..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 rounded-md pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium">
                </div>
            </form>
        </x-slot:search>

        <x-slot:filter>
            <x-subnav-action onclick="document.getElementById('decisions-adv-filters')?.classList.toggle('hidden')"
                             :variant="$hasDecFilter ? 'primary-soft' : 'secondary'"
                             :badge="collect(['type_id', 'is_valid'])->filter(fn ($k) => request()->filled($k))->count() ?: null"
                             icon="fa-solid fa-sliders" label="تصفية" title="تصفية حسب نوع القرار" />
        </x-slot:filter>

        @if($canDeleteDecisions)
            <x-slot:delete>
                <form id="dec-hdr-delete-form" method="POST" action="" data-confirm="تأكيد تغيير حالة تفعيل هذا القرار؟" data-live-form="decisions" class="inline-flex shrink-0 m-0">
                    @csrf
                    @method('DELETE')
                    <x-subnav-action type="submit" id="dec-hdr-delete" variant="danger" :disabled="true"
                                     icon="fa-solid fa-ban" label="تعطيل" title="تعطيل أو تفعيل القرار" />
                </form>
            </x-slot:delete>
        @endif

        @if($canUpdateDecisions)
            <x-slot:edit>
                <x-subnav-action id="dec-hdr-edit" onclick="editSelectedDecision()" :disabled="true"
                                 icon="fa-solid fa-pen-to-square" label="تعديل" title="تعديل القرار" />
            </x-slot:edit>
        @endif

        @if($canCreateDecisions)
            <x-slot:add>
                <x-subnav-action :href="route('decisions.create')" variant="primary"
                                 icon="fa-solid fa-plus" label="إضافة" title="إصدار قرار جديد" />
            </x-slot:add>
        @endif
    </x-subnav-toolbar>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 lg:overflow-hidden pb-2 lg:pb-0">

    <x-data-table
        :url="route('decisions.index')"
        :hasMore="$decisionsHasMore ?? $decisions->hasMorePages()"
        :capReached="$decisionsCapReached ?? false"
        :actualTotal="$decisionsActualTotal ?? $decisions->total()"
        searchInputSelector="#decisions-filter-form input[name='search']"
        formId="decisions-filter-form"
        scrollId="decisions-scroll-container"
        tbodyId="decisions-tbody"
        mobileListId="decisions-mobile-list"
        spinnerId="decisions-scroll-spinner"
        countId="decisions-loaded-count"
        indicatorId="decisions-scroll-down-indicator">
        <x-slot:filters>
            <div id="decisions-adv-filters" class="{{ $hasDecFilter ? '' : 'hidden ' }}px-3 py-2 border-b border-slate-200 bg-slate-50/80 flex flex-wrap items-center gap-2 print:hidden">
                <label for="dec-filter-type" class="text-xs font-bold text-slate-600 shrink-0">نوع القرار:</label>
                <select id="dec-filter-type" name="type_id" form="decisions-filter-form" onchange="document.getElementById('decisions-filter-form').requestSubmit()" class="bg-white border border-slate-300 px-2.5 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-56">
                    <option value="">-- كافة أنواع القرارات --</option>
                    @foreach($decisionTypes as $dt)
                        <option value="{{ $dt->decision_type_id }}" {{ (string)request('type_id') === (string)$dt->decision_type_id ? 'selected' : '' }}>
                            {{ $dt->type_name_ar }}
                        </option>
                    @endforeach
                </select>
                <label for="dec-filter-status" class="text-xs font-bold text-slate-600 shrink-0 mr-2">الحالة:</label>
                <select id="dec-filter-status" name="is_valid" form="decisions-filter-form" onchange="document.getElementById('decisions-filter-form').requestSubmit()" class="bg-white border border-slate-300 px-2.5 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-44">
                    <option value="">-- كل الحالات --</option>
                    <option value="1" {{ request('is_valid') === '1' ? 'selected' : '' }}>سارٍ</option>
                    <option value="expired" {{ request('is_valid') === 'expired' ? 'selected' : '' }}>منتهي المدة</option>
                    <option value="0" {{ request('is_valid') === '0' ? 'selected' : '' }}>غير سارٍ</option>
                </select>
            </div>
        </x-slot:filters>
        <x-slot:mobile>
            @include('decisions._mobile_cards', ['decisions' => $decisions, 'startIndex' => 0, 'canUpdateDecisions' => $canUpdateDecisions, 'canManageDecisions' => $canManageDecisions, 'canDeleteDecisions' => $canDeleteDecisions])
        </x-slot:mobile>
        <x-slot:head>
            <tr>
                <th class="py-2.5 px-3 w-10 text-center text-slate-500 font-bold">#</th>
                <th class="py-2.5 px-3 w-36 text-center font-mono text-slate-700">رقم القرار</th>
                <th class="py-2.5 px-3 w-36 text-slate-700">نوع القرار</th>
                <th class="py-2.5 px-3 w-52 text-slate-900">الكادر المعني</th>
                <th class="py-2.5 px-3 w-28 text-center text-slate-700">تاريخ الإصدار</th>
                <th class="py-2.5 px-3 w-28 text-center text-slate-700">تاريخ الانتهاء</th>
                <th class="py-2.5 px-3 w-24 text-center text-slate-700">الحالة</th>
                <th class="py-2.5 px-3 text-slate-700">ملاحظات</th>
            </tr>
        </x-slot:head>
        @include('decisions._rows', ['decisions' => $decisions, 'startIndex' => 0, 'canUpdateDecisions' => $canUpdateDecisions, 'canManageDecisions' => $canManageDecisions, 'canDeleteDecisions' => $canDeleteDecisions])
    </x-data-table>
</div>
@endsection
