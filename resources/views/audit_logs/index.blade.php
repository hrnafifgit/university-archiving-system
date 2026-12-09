@extends('layouts.app')

@section('title', 'جامعة إب - سجل التدقيق والرقابة الأمنية')

@php
    $activeAuditFilterCount = collect(['action_code', 'entity_name'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
    $hasAnyAuditFilter = $activeAuditFilterCount > 0 || request()->filled('search');
@endphp

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-1.5 flex-auto min-w-0 max-w-full text-xs select-none">
        <form id="audit-filter-form" method="GET" action="{{ route('audit_logs.index') }}" class="m-0 flex items-center gap-1 flex-1 min-w-[180px] sm:flex-initial sm:min-w-0">
            <div class="relative flex-1 min-w-[120px] sm:flex-none sm:w-48 xl:w-52">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                    placeholder="بحث بالرمز، الكيان، IP..."
                    class="w-full text-xs pr-2.5 pl-8 py-1 bg-slate-50 border border-slate-300 rounded-md focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary focus:bg-white font-medium">
                <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
            </div>
            <span data-result-count class="h-[30px] min-w-[72px] px-2.5 inline-flex items-center justify-center whitespace-nowrap rounded-md border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                {{ number_format((int) $logs->total()) }} نتيجة
            </span>

            <x-button type="button"
                    :variant="$activeAuditFilterCount > 0 ? 'primary-soft' : 'secondary'"
                    size="xs"
                    onclick="document.getElementById('audit-adv-filters')?.classList.toggle('hidden')"
                    class="rounded-md text-xs shrink-0 {{ $activeAuditFilterCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}"
                    title="تصفية حسب العملية أو الكيان">
                <i class="fa-solid fa-sliders text-2xs-plus"></i>
                <span>تصفية</span>
                @if($activeAuditFilterCount > 0)
                    <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeAuditFilterCount }}</span>
                @endif
            </x-button>

            @if($hasAnyAuditFilter)
                <x-button :href="route('audit_logs.index')" variant="secondary" size="xs" class="px-1.5 rounded-md text-slate-600 hover:bg-slate-100 shrink-0" title="إعادة الضبط" icon="fa-solid fa-rotate-left text-2xs-plus" />
            @endif
        </form>

    </div>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-12 lg:pb-0">

    {{-- ملخص إحصائيات العمليات --}}
    @if(!empty($auditStats))
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-xs shrink-0">
            <div class="bg-white border border-slate-200 rounded-lg px-3 py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div>
                    <div class="text-2xs-plus font-bold text-slate-500">إجمالي الحركات</div>
                    <div class="text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['total'] ?? 0) }}</div>
                </div>
                <span class="w-8 h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-clipboard-list text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-3 py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div>
                    <div class="text-2xs-plus font-bold text-slate-500">حركات اليوم</div>
                    <div class="text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['today'] ?? 0) }}</div>
                </div>
                <span class="w-8 h-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0">
                    <i class="fa-regular fa-calendar-check text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-3 py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div>
                    <div class="text-2xs-plus font-bold text-slate-500">إضافة وتعديل واعتماد</div>
                    <div class="text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['mutations'] ?? 0) }}</div>
                </div>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-pen-to-square text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-3 py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div>
                    <div class="text-2xs-plus font-bold text-slate-500">حذف ورفض وفشل</div>
                    <div class="text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['critical'] ?? 0) }}</div>
                </div>
                <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-triangle-exclamation text-xs"></i>
                </span>
            </div>
        </div>
    @endif

    <x-data-table
        :url="route('audit_logs.index')"
        :hasMore="$auditHasMore ?? $logs->hasMorePages()"
        :capReached="$auditCapReached ?? false"
        :actualTotal="$auditActualTotal ?? $logs->total()"
        searchInputSelector="#audit-filter-form input[name='search']"
        formId="audit-filter-form"
        scrollId="audit-scroll-container"
        tbodyId="audit-logs-tbody"
        mobileListId="audit-logs-mobile-list"
        spinnerId="audit-scroll-spinner"
        countId="audit-loaded-count"
        scrollClass="hidden md:block flex-1 overflow-auto no-scrollbar min-h-0 relative"
        tableClass="w-full min-w-[820px] text-right border-collapse text-xs"
        theadClass="bg-slate-50 sticky top-0 border-b border-slate-200 text-slate-700 font-bold select-none z-10"
        tbodyClass="divide-y divide-slate-100 font-medium text-slate-700">
        <x-slot:filters>
            {{-- لوحة التصفية المتقدمة القابلة للطي --}}
            <div id="audit-adv-filters" class="hidden px-3 py-2 border-b border-slate-200 bg-slate-50/70 grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs shrink-0">
                <div class="min-w-0">
                    <label class="block text-2xs-plus font-bold text-slate-500 mb-1">نوع العملية</label>
                    <select name="action_code" form="audit-filter-form" onchange="this.form.requestSubmit()" class="w-full text-xs py-1 px-2 bg-white border border-slate-300 rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
                        <option value="">جميع العمليات</option>
                        @foreach($actionCodes as $code)
                            <option value="{{ $code }}" {{ request('action_code') == $code ? 'selected' : '' }}>
                                {{ \App\Models\AuditLog::actionLabelFor($code) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-0">
                    <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الكيان / الوثيقة</label>
                    <select name="entity_name" form="audit-filter-form" onchange="this.form.requestSubmit()" class="w-full text-xs py-1 px-2 bg-white border border-slate-300 rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
                        <option value="">جميع الكيانات والوثائق</option>
                        @foreach($entityNames as $entity)
                            <option value="{{ $entity }}" {{ request('entity_name') == $entity ? 'selected' : '' }}>
                                {{ \App\Models\AuditLog::entityLabelFor($entity) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-slot:filters>
        <x-slot:mobile>
            @include('audit_logs._mobile_cards', ['logs' => $logs])
        </x-slot:mobile>
        <x-slot:head>
            <tr>
                <th class="p-2.5 w-16 text-center font-mono text-slate-400">#</th>
                <th class="p-2.5 w-44">التاريخ والوقت</th>
                <th class="p-2.5 w-44">المستخدم / الفاعل</th>
                <th class="p-2.5 w-36">نوع العملية</th>
                <th class="p-2.5 w-40">الكيان المتأثر</th>
                <th class="p-2.5 w-32">معرف الكيان</th>
                <th class="p-2.5 w-32">عنوان IP</th>
                <th class="p-2.5 text-center w-28">البيانات المعدلة</th>
            </tr>
        </x-slot:head>
        @include('audit_logs._rows', ['logs' => $logs])
    </x-data-table>

</div>

<x-modal id="payloadModal" title="تفاصيل حمولة التعديل" titleId="modalTitle" icon="fa-solid fa-code-compare" iconClass="text-gold" headerClass="bg-slate-800 text-white" closeBtnClass="text-slate-300 hover:text-white" maxWidth="max-w-4xl">
    <x-slot:headerActions>
        <x-button id="toggleRawJsonBtn" onclick="toggleAuditRawJson()" variant="dark" size="xs" class="px-2.5 bg-slate-700 hover:bg-slate-600 text-slate-200">
            <i class="fa-solid fa-code ml-1"></i> <span id="toggleRawJsonLabel">عرض JSON الخام</span>
        </x-button>
    </x-slot:headerActions>
    <x-slot:subheader>
        <div id="auditMetaStrip" class="bg-slate-50 border-b border-slate-200 px-4 py-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-compact text-slate-600 shrink-0">
            <span>معرف السجل: <strong id="auditMetaEntityId" class="font-mono text-slate-800" dir="ltr">—</strong></span>
            <span>عنوان IP: <strong id="auditMetaIp" class="font-mono text-slate-800" dir="ltr">—</strong></span>
            <span>التوقيت: <strong id="auditMetaTime" class="font-mono text-slate-800" dir="ltr">—</strong></span>
        </div>
    </x-slot:subheader>
    <div class="p-3.5 sm:p-4 space-y-3">
                <div id="auditDiffTableWrap" class="border border-slate-200 rounded-lg overflow-x-auto">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact">
                            <tr>
                                <th class="p-2.5 w-44">الحقل / الصفة</th>
                                <th class="p-2.5 text-rose-800 bg-rose-50/50">القيمة السابقة</th>
                                <th class="p-2.5 text-emerald-800 bg-emerald-50/50">القيمة الجديدة</th>
                            </tr>
                        </thead>
                        <tbody id="auditDiffTbody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>

                <div id="auditRawJsonWrap" class="hidden flex-col md:flex-row gap-3">
                    <div class="flex-1 flex flex-col">
                        <h4 class="text-xs font-bold text-rose-700 mb-1.5 flex items-center gap-1">
                            <i class="fa-solid fa-circle-minus"></i> القيم السابقة (Old Values)
                        </h4>
                        <pre id="oldValuesPre" class="p-3 bg-rose-50/50 border border-rose-200 rounded-lg text-slate-800 text-xs font-mono overflow-auto no-scrollbar flex-1 max-h-72 leading-relaxed text-left" dir="ltr"></pre>
                    </div>

                    <div class="flex-1 flex flex-col">
                        <h4 class="text-xs font-bold text-emerald-700 mb-1.5 flex items-center gap-1">
                            <i class="fa-solid fa-circle-plus"></i> القيم الجديدة (New Values)
                        </h4>
                        <pre id="newValuesPre" class="p-3 bg-emerald-50/50 border border-emerald-200 rounded-lg text-slate-800 text-xs font-mono overflow-auto no-scrollbar flex-1 max-h-72 leading-relaxed text-left" dir="ltr"></pre>
                    </div>
                </div>
    </div>
    <x-slot:footer>
        <div class="p-3 bg-slate-50 border-t border-slate-200 flex justify-end shrink-0">
            <x-button onclick="closePayloadModal()" variant="subtle" size="sm" class="px-4 bg-slate-200 hover:bg-slate-300 border-0">
                إغلاق
            </x-button>
        </div>
    </x-slot:footer>
</x-modal>

<script type="application/json" id="AUDIT_FIELD_LABELS">@json(\App\Support\StaffConstants::FIELD_LABELS_AR)</script>
@endsection
