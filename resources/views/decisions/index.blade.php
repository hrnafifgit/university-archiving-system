@extends('layouts.app')

@section('title', 'جامعة إب - سجل القرارات الإدارية')

@php
    $canUpdateDecisions = $canUpdateDecisions ?? \App\Models\AppUser::canCurrent('decisions.update');
    $canManageDecisions = $canManageDecisions ?? $canUpdateDecisions;
    $canDeleteDecisions = $canDeleteDecisions ?? ((\App\Models\AppUser::current()?->isSystemOwner() ?? false) && \App\Models\AppUser::canCurrent('decisions.delete'));
    $canCreateDecisions = \App\Models\AppUser::canCurrent('decisions.create');
    $hasDecFilter = request()->filled('type_id');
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
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                           placeholder="بحث برقم القرار أو الكادر..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 rounded-md pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium">
                </div>
            </form>
        </x-slot:search>

        <x-slot:filter>
            <x-subnav-action onclick="document.getElementById('decisions-adv-filters')?.classList.toggle('hidden')"
                             :variant="$hasDecFilter ? 'primary-soft' : 'secondary'"
                             :badge="$hasDecFilter ? 1 : null"
                             icon="fa-solid fa-sliders" label="تصفية" title="تصفية حسب نوع القرار" />
        </x-slot:filter>

        <x-slot:preview>
            <x-subnav-action id="dec-hdr-preview" onclick="previewSelectedDecision()" :disabled="true"
                             icon="fa-regular fa-eye" label="معاينة" title="معاينة وثيقة القرار" />
        </x-slot:preview>

        @if($canDeleteDecisions)
            <x-slot:delete>
                <form id="dec-hdr-delete-form" method="POST" action="" data-confirm="تأكيد حذف هذا القرار؟" class="inline-flex shrink-0 m-0">
                    @csrf
                    @method('DELETE')
                    <x-subnav-action type="submit" id="dec-hdr-delete" variant="danger" :disabled="true"
                                     icon="fa-solid fa-trash-can" label="حذف" title="حذف القرار" />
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
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-12 lg:pb-0">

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

@if($canUpdateDecisions)
<x-modal id="editDecisionModal" title="تعديل بيانات القرار الإداري" icon="fa-solid fa-pen-to-square" iconClass="text-primary" headerClass="bg-slate-50 border-b border-slate-200 text-slate-800" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-2xl">
        <form id="form-edit-decision" method="POST" action="" enctype="multipart/form-data" class="p-3.5 sm:p-5 text-xs space-y-4">
            @csrf
            @method('PUT')
            <section class="space-y-3">
                <h4 class="font-bold text-slate-800 border-b border-slate-100 pb-1.5">بيانات القرار</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <x-form.select name="decision_type_id" id="edit_dec_type_id" label="نوع القرار:" required class="p-2 font-medium rounded-md">
                        @foreach($decisionTypes as $dt)
                            <option value="{{ $dt->decision_type_id }}">{{ $dt->type_name_ar }}</option>
                        @endforeach
                    </x-form.select>
                    <x-form.input id="edit_dec_number" label="رقم القرار الرسمي (غير قابل للتعديل):" disabled class="bg-slate-100 p-2 text-slate-500 cursor-not-allowed font-mono font-medium rounded-md" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <x-form.input id="edit_dec_annual_number" label="الرقم السنوي:" disabled class="bg-slate-100 p-2 text-slate-500 cursor-not-allowed font-mono rounded-md" />
                    <x-form.input type="number" id="edit_dec_year" label="سنة القرار:" disabled class="bg-slate-100 p-2 text-slate-500 cursor-not-allowed font-mono rounded-md" />
                </div>
            </section>

            <section class="space-y-3 border-t border-slate-100 pt-3">
                <h4 class="font-bold text-slate-800">تواريخ القرار</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <x-form.input type="date" name="issue_date" id="edit_dec_issue_date" label="تاريخ الإصدار:" required class="p-2 font-mono rounded-md" />
                    <x-form.input type="date" name="effective_start_date" id="edit_dec_effective_start_date" label="تاريخ النفاذ:" required class="p-2 font-mono rounded-md" />
                    <x-form.input type="date" name="effective_end_date" id="edit_dec_effective_end_date" label="تاريخ الانتهاء (إن وجد):" class="p-2 font-mono rounded-md" />
                    <x-form.select name="is_valid" id="edit_dec_is_valid" label="حالة السريان:" required class="p-2 font-medium rounded-md">
                        <option value="1">سارٍ</option>
                        <option value="0">غير سارٍ</option>
                    </x-form.select>
                </div>
            </section>

            <section class="space-y-3 border-t border-slate-100 pt-3">
                <h4 class="font-bold text-slate-800">التفاصيل والمرفق</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <x-form.textarea name="statement" id="edit_dec_statement" label="بيان القرار:" rows="3" placeholder="البيان الرسمي للقرار..." class="rounded-md" />
                    <x-form.textarea name="notes" id="edit_dec_notes" label="ملاحظات ومضمون القرار:" rows="3" class="rounded-md" />
                </div>
                <x-form.input type="file" name="decision_file" label="إرفاق وثيقة القرار PDF/صورة (اختياري):" accept="application/pdf,image/*" class="p-1 file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs" />
            </section>

            <x-modal-footer closeId="editDecisionModal" submitLabel="حفظ التعديل" class="sticky bottom-0 z-10 bg-white pt-3" />
        </form>
</x-modal>
@endif
@endsection
