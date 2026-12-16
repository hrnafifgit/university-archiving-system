@extends('layouts.app')

@section('title', 'جامعة إب - سجل التدقيق والرقابة الأمنية')

@php
    $activeAuditFilterCount = collect(['action_code', 'entity_name', 'action_result'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
    $hasAnyAuditFilter = $activeAuditFilterCount > 0 || request()->filled('search');
@endphp

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:extra>
            <span data-result-count class="hidden sm:inline-flex h-[34px] min-w-[72px] px-2.5 items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                {{ number_format((int) $logs->total()) }} نتيجة
            </span>
        </x-slot:extra>

        <x-slot:search>
            <form id="audit-filter-form" method="GET" action="{{ route('audit_logs.index') }}" class="m-0">
                <div class="relative w-full md:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                        placeholder="بحث بالرمز، الكيان، IP..."
                        class="w-full h-8 text-xs pr-8 pl-2 bg-slate-50 border border-slate-200 rounded-md focus:outline-none focus:border-primary focus:bg-white font-medium text-slate-800 placeholder-slate-400">
                </div>
            </form>
        </x-slot:search>

        <x-slot:filter>
            <x-subnav-action onclick="document.getElementById('audit-adv-filters')?.classList.toggle('hidden')"
                             :variant="$activeAuditFilterCount > 0 ? 'primary-soft' : 'secondary'"
                             :badge="$activeAuditFilterCount > 0 ? $activeAuditFilterCount : null"
                             icon="fa-solid fa-sliders" label="تصفية" title="تصفية حسب العملية أو الكيان" />
        </x-slot:filter>

        <x-slot:actions>
            <x-subnav-action :href="route('audit_logs.index')" :disabled="!$hasAnyAuditFilter"
                             icon="fa-solid fa-rotate-left" label="إعادة" title="إعادة ضبط التصفية" />
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 lg:overflow-hidden">

    {{-- ملخص إحصائيات العمليات --}}
    @if(!empty($auditStats))
        <div id="audit-stats-cards" class="grid grid-cols-2 lg:grid-cols-4 gap-1.5 sm:gap-2 text-xs shrink-0">
            <div class="bg-white border border-slate-200 rounded-lg px-2.5 py-2 sm:px-3 sm:py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-2xs sm:text-2xs-plus font-bold text-slate-500 truncate">إجمالي الحركات</div>
                    <div data-audit-stat="total" class="text-sm sm:text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['total'] ?? 0) }}</div>
                </div>
                <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-clipboard-list text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-2.5 py-2 sm:px-3 sm:py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-2xs sm:text-2xs-plus font-bold text-slate-500 truncate">حركات اليوم</div>
                    <div data-audit-stat="today" class="text-sm sm:text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['today'] ?? 0) }}</div>
                </div>
                <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0">
                    <i class="fa-regular fa-calendar-check text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-2.5 py-2 sm:px-3 sm:py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-2xs sm:text-2xs-plus font-bold text-slate-500 truncate">إضافة وتعديل</div>
                    <div data-audit-stat="mutations" class="text-sm sm:text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['mutations'] ?? 0) }}</div>
                </div>
                <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-slate-100 text-primary flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-pen-to-square text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-2.5 py-2 sm:px-3 sm:py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-2xs sm:text-2xs-plus font-bold text-slate-500 truncate">حذف ورفض</div>
                    <div data-audit-stat="critical" class="text-sm sm:text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['critical'] ?? 0) }}</div>
                </div>
                <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-triangle-exclamation text-xs"></i>
                </span>
            </div>
        </div>
    @endif

    {{-- تقرير أكثر الموظفين نشاطاً (v_most_active_employees) --}}
    @if(!empty($mostActiveEmployees) && $mostActiveEmployees->isNotEmpty())
        <details class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden shrink-0">
            <summary class="px-3 py-2 cursor-pointer flex items-center justify-between gap-2 text-xs font-extrabold text-slate-800 bg-slate-50/70 hover:bg-slate-100/70 select-none">
                <span class="flex items-center gap-2 min-w-0">
                    <i class="fa-solid fa-ranking-star text-primary shrink-0"></i>
                    <span class="truncate">الأكثر نشاطاً (أعلى {{ $mostActiveEmployees->count() }})</span>
                </span>
                <span class="text-2xs font-semibold text-slate-500 shrink-0 hidden sm:inline">انقر للعرض / الإخفاء</span>
            </summary>
            <div class="md:hidden p-2 border-t border-slate-200 space-y-2 max-h-60 overflow-y-auto no-scrollbar">
                @foreach($mostActiveEmployees as $idx => $activeEmp)
                    <div class="border border-slate-200 rounded-lg bg-slate-50/50 p-2.5 text-xs space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <a href="{{ route('employees.show', $activeEmp->employee_id) }}" class="font-bold text-slate-900 hover:text-primary truncate">
                                <span class="font-mono text-slate-400 ml-1">#{{ $idx + 1 }}</span>{{ $activeEmp->employee_name_ar }}
                            </a>
                            <span class="font-mono text-2xs text-slate-500 shrink-0" dir="ltr">{{ $activeEmp->username }}</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-1.5 text-2xs">
                            <div class="flex items-center gap-2 font-mono">
                                <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-bold text-slate-800">الكل: {{ number_format((int) $activeEmp->total_actions) }}</span>
                                <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-bold text-primary">ناجح: {{ number_format((int) $activeEmp->successful_actions) }}</span>
                                @if((int) $activeEmp->failed_actions > 0)
                                    <span class="px-1.5 py-0.5 rounded bg-rose-50 border border-rose-200 font-bold text-rose-700">فشل: {{ number_format((int) $activeEmp->failed_actions) }}</span>
                                @endif
                            </div>
                            <span class="font-mono text-slate-400" dir="ltr">{{ $activeEmp->last_activity_at ? \Carbon\Carbon::parse($activeEmp->last_activity_at)->format('m-d H:i') : '—' }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="hidden md:block p-2.5 border-t border-slate-200 overflow-x-auto no-scrollbar">
                <table class="w-full text-right text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200 text-2xs-plus">
                        <tr>
                            <th class="p-2">#</th>
                            <th class="p-2">الموظف</th>
                            <th class="p-2">اسم المستخدم</th>
                            <th class="p-2 text-center">إجمالي الحركات</th>
                            <th class="p-2 text-center">الناجحة</th>
                            <th class="p-2 text-center">الفاشلة / المرفوضة</th>
                            <th class="p-2">آخر نشاط</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($mostActiveEmployees as $idx => $activeEmp)
                            <tr class="hover:bg-slate-50/70">
                                <td class="p-2 font-mono text-slate-400">{{ $idx + 1 }}</td>
                                <td class="p-2 font-bold text-slate-800">
                                    <a href="{{ route('employees.show', $activeEmp->employee_id) }}" class="hover:text-primary hover:underline">
                                        {{ $activeEmp->employee_name_ar }}
                                    </a>
                                    @if(!empty($activeEmp->employee_number))
                                        <span class="font-mono text-2xs text-slate-400">({{ $activeEmp->employee_number }})</span>
                                    @endif
                                </td>
                                <td class="p-2 font-mono text-slate-600" dir="ltr">{{ $activeEmp->username }}</td>
                                <td class="p-2 text-center font-mono font-bold text-slate-900">{{ number_format((int) $activeEmp->total_actions) }}</td>
                                <td class="p-2 text-center font-mono text-emerald-700 font-semibold">{{ number_format((int) $activeEmp->successful_actions) }}</td>
                                <td class="p-2 text-center font-mono {{ (int) $activeEmp->failed_actions > 0 ? 'text-rose-700 font-bold' : 'text-slate-400' }}">{{ number_format((int) $activeEmp->failed_actions) }}</td>
                                <td class="p-2 font-mono text-2xs text-slate-500" dir="ltr">{{ $activeEmp->last_activity_at ? \Carbon\Carbon::parse($activeEmp->last_activity_at)->format('Y-m-d H:i') : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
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
        tableClass="w-full min-w-[900px] text-right border-collapse text-xs"
        theadClass="bg-slate-50 sticky top-0 border-b border-slate-200 text-slate-700 font-bold select-none z-10"
        tbodyClass="divide-y divide-slate-100 font-medium text-slate-700">
        <x-slot:filters>
            {{-- لوحة التصفية المتقدمة القابلة للطي --}}
            <div id="audit-adv-filters" class="hidden px-3 py-2 border-b border-slate-200 bg-slate-50/70 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs shrink-0">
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

                <div class="min-w-0">
                    <label class="block text-2xs-plus font-bold text-slate-500 mb-1">نتيجة العملية</label>
                    <select name="action_result" form="audit-filter-form" onchange="this.form.requestSubmit()" class="w-full text-xs py-1 px-2 bg-white border border-slate-300 rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
                        <option value="">جميع النتائج</option>
                        <option value="success" {{ request('action_result') === 'success' ? 'selected' : '' }}>ناجحة</option>
                        <option value="failure" {{ request('action_result') === 'failure' ? 'selected' : '' }}>فاشلة</option>
                        <option value="denied" {{ request('action_result') === 'denied' ? 'selected' : '' }}>مرفوضة</option>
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
                <th class="p-2.5 w-24">النتيجة</th>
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
