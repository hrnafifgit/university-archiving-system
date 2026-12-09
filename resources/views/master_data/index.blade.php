@extends('layouts.app')

@section('title', 'جامعة إب — البيانات المرجعية والهيكل التنظيمي')

@section('subnav_actions')
    @if($tab === 'org_units' || in_array($tab, ['unit_types','ranks','grades','statuses','job_positions','payroll_statuses','doc_types','job_titles','decision_types','specializations','qualification_levels','countries'], true))
        <div class="flex flex-wrap items-center justify-end gap-1.5 min-w-0">
            <label for="org-tree-search" class="sr-only">ابحث في البيانات المرجعية</label>
            <div class="relative min-w-[140px] flex-1 sm:flex-none sm:w-48">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input id="org-tree-search" type="search" oninput="filterOrgTree(this.value)"
                       placeholder="{{ $tab === 'org_units' ? 'بحث في الهيكل...' : 'بحث في البيانات...' }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-md pr-8 pl-2 py-1.5 text-xs focus:outline-none focus:border-primary focus:bg-white">
            </div>
        </div>
    @endif

    @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
        @php
            $headerAddModalMap = [
                'org_units' => 'modal-add-unit',
                'unit_types' => 'modal-add-unittype',
                'ranks' => 'modal-add-rank',
                'grades' => 'modal-add-grade',
                'statuses' => 'modal-add-status',
                'job_positions' => 'modal-add-position',
                'payroll_statuses' => 'modal-add-payrollstatus',
                'doc_types' => 'modal-add-doctype',
                'job_titles' => 'modal-add-jobtitle',
                'decision_types' => 'modal-add-decisiontype',
                'specializations' => 'modal-add-specialization',
                'qualification_levels' => 'modal-add-quallevel',
                'countries' => 'modal-add-country',
            ];
        @endphp
        <x-button id="master-header-add-btn"
                  type="button" variant="primary" size="xs"
                  data-modal="{{ $headerAddModalMap[$tab] ?? '' }}"
                  onclick="openMasterHeaderAddModal()"
                  class="px-2.5 py-1.5 rounded-lg font-bold min-w-[54px] flex-col gap-0.5"
                  title="إضافة">
            <i class="fa-solid fa-plus text-sm"></i>
            <span class="text-[11px] leading-tight">{{ $tab === 'countries' ? 'إضافة دولة' : 'إضافة' }}</span>
        </x-button>
        @if($tab === 'countries')
            <x-button id="master-header-add-university-btn"
                      type="button" variant="secondary" size="xs"
                      data-modal="modal-add-university"
                      onclick="openMasterHeaderAddModal('master-header-add-university-btn')"
                      class="px-2.5 py-1.5 rounded-lg font-bold min-w-[54px] flex-col gap-0.5"
                      title="إضافة جامعة">
                <i class="fa-solid fa-graduation-cap text-sm"></i>
                <span class="text-[11px] leading-tight">إضافة جامعة</span>
            </x-button>
        @endif
    @endif
@endsection

@section('content')
<div class="flex-1 min-h-0 flex flex-col lg:flex-row gap-1.5 lg:overflow-hidden pb-12 lg:pb-0">
    @include('master_data.partials._sidebar')

    <div class="flex-1 min-w-0 min-h-0 w-full flex flex-col lg:flex-row gap-1.5 lg:h-full lg:overflow-hidden">
        <div class="flex-1 min-w-0 min-h-0 flex flex-col lg:h-full lg:overflow-y-auto no-scrollbar">
            @if($tab === 'org_units')
                @include('master_data.partials._org_tree')
            @else
                @include('master_data.partials._lookup_tables')
            @endif
        </div>
    </div>
</div>

@include('master_data.partials._modals')
@endsection
