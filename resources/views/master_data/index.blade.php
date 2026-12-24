@extends('layouts.app')

@section('title', 'جامعة إب — البيانات المرجعية والهيكل التنظيمي')

@section('subnav_actions')
    @php
        $mdActor = $currentUser ?? \App\Models\AppUser::current();
        $isMdSuper = (bool) $mdActor?->isSuperAdmin();
        $canCreateMaster = $isMdSuper && ($mdActor?->hasPermission('master_data.create') ?? false);
        $canUpdateMaster = $isMdSuper && ($mdActor?->hasPermission('master_data.update') ?? false);
        $canDeleteMaster = (bool) $mdActor?->isSystemOwner() && ($mdActor?->hasPermission('master_data.delete') ?? false);
        $headerAddModalMap = [
            'org_units' => 'modal-add-unit',
            'unit_types' => 'modal-add-unittype',
            'ranks' => 'modal-add-rank',
            'grades' => 'modal-add-grade',
            'statuses' => 'modal-add-status',
            'job_positions' => 'modal-add-position',
            'doc_types' => 'modal-add-doctype',
            'job_titles' => 'modal-add-jobtitle',
            'decision_types' => 'modal-add-decisiontype',
            'specializations' => 'modal-add-specialization',
            'qualification_levels' => 'modal-add-quallevel',
            'qualification_grades' => 'modal-add-qualgrade',
            'countries' => 'modal-add-country',
            'governorates' => 'modal-add-governorate',
            'appointing_authorities' => 'modal-add-appointingauthority',
        ];
    @endphp
    <x-subnav-toolbar>
        <x-slot:extra>
            @if($canCreateMaster && $tab === 'countries')
                <x-subnav-action id="master-header-add-university-btn"
                                 data-modal="modal-add-university"
                                 onclick="openMasterHeaderAddModal('master-header-add-university-btn')"
                                 icon="fa-solid fa-graduation-cap" label="إضافة جامعة" title="إضافة جامعة" />
            @endif
        </x-slot:extra>

        <x-slot:search>
            @if($tab === 'org_units' || in_array($tab, ['unit_types','ranks','grades','statuses','job_positions','doc_types','job_titles','decision_types','specializations','qualification_levels','qualification_grades','countries','governorates','appointing_authorities'], true))
                <label for="org-tree-search" class="sr-only">ابحث في البيانات المرجعية</label>
                <div class="relative w-full md:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input id="org-tree-search" type="search" onkeydown="if(event.key==='Enter'){event.preventDefault();filterOrgTree(this.value)}"
                           placeholder="{{ $tab === 'org_units' ? 'بحث في الهيكل...' : 'بحث في البيانات...' }}"
                           class="w-full h-8 bg-slate-50 border border-slate-200 rounded-md pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                </div>
            @endif
        </x-slot:search>

        @if($canDeleteMaster)
            <x-slot:delete>
                <x-subnav-action id="md-hdr-delete"
                                 onclick="{{ $tab === 'org_units' ? 'deleteSelectedOrgUnit()' : 'deleteReferenceSelection()' }}"
                                 variant="danger" :disabled="true"
                                 icon="fa-solid fa-trash-can"
                                 :label="$tab === 'org_units' ? 'تعطيل' : 'حذف'"
                                 :title="$tab === 'org_units' ? 'تعطيل أو تفعيل الوحدة المحددة (نشط 0/1)' : 'حذف السجل المحدد'" />
            </x-slot:delete>
        @endif

        @if($canUpdateMaster)
            <x-slot:edit>
                <x-subnav-action id="md-hdr-edit"
                                 onclick="{{ $tab === 'org_units' ? 'openEditUnitFromDetail()' : 'openEditReferenceDetail()' }}"
                                 :disabled="true"
                                 icon="fa-solid fa-pen-to-square"
                                 label="تعديل"
                                 :title="$tab === 'org_units' ? 'تعديل الوحدة المحددة' : 'تعديل السجل المحدد'" />
            </x-slot:edit>
        @endif

        @if($canCreateMaster)
            <x-slot:add>
                <x-subnav-action id="master-header-add-btn"
                                 data-modal="{{ $headerAddModalMap[$tab] ?? '' }}"
                                 onclick="openMasterHeaderAddModal()"
                                 variant="primary"
                                 icon="fa-solid fa-plus"
                                 :label="$tab === 'countries' ? 'إضافة دولة' : 'إضافة'"
                                 title="إضافة" />
            </x-slot:add>
        @endif
    </x-subnav-toolbar>
@endsection

@section('content')
<div class="flex-1 min-h-0 flex flex-col lg:flex-row gap-1.5 overflow-hidden">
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

<div id="md-modals-container">
    @include('master_data.partials._modals')
</div>
@endsection
