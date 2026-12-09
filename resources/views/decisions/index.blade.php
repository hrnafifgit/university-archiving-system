@extends('layouts.app')

@section('title', 'جامعة إب - سجل القرارات الإدارية')

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-1.5 flex-auto min-w-0 max-w-full text-xs select-none">
        <form id="decisions-filter-form" method="GET" action="{{ route('decisions.index') }}" class="flex flex-wrap items-center gap-1.5 text-xs">
            <div class="relative w-44 sm:w-56 shrink-0">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث برقم القرار أو الكادر..."
                       class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-7 font-medium rounded-md">
                <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
            </div>
            <span id="decisions-loaded-count" data-result-count class="h-[30px] min-w-[72px] px-2.5 inline-flex items-center justify-center whitespace-nowrap rounded-md border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                {{ number_format((int) $decisions->total()) }} نتيجة
            </span>

            <select name="type_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-44 shrink-0">
                <option value="">-- كافة أنواع القرارات --</option>
                @foreach($decisionTypes as $dt)
                    <option value="{{ $dt->decision_type_id }}" {{ (string)request('type_id') === (string)$dt->decision_type_id ? 'selected' : '' }}>
                        {{ $dt->type_name_ar }}
                    </option>
                @endforeach
            </select>
        </form>

    </div>
@endsection

@section('content')
@php
    $canManageDecisions = $canManageDecisions ?? false;
    $canDeleteDecisions = $canDeleteDecisions ?? false;
@endphp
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
        <x-slot:mobile>
            @include('decisions._mobile_cards', ['decisions' => $decisions, 'startIndex' => 0, 'canManageDecisions' => $canManageDecisions, 'canDeleteDecisions' => $canDeleteDecisions])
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
                <th class="py-2.5 px-3 w-36 text-center text-slate-700">إجراءات</th>
            </tr>
        </x-slot:head>
        @include('decisions._rows', ['decisions' => $decisions, 'startIndex' => 0, 'canManageDecisions' => $canManageDecisions, 'canDeleteDecisions' => $canDeleteDecisions])
    </x-data-table>
</div>

@if($canManageDecisions)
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
