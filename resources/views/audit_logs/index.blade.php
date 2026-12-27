@extends('layouts.app')

@section('title', 'جامعة إب - سجل التدقيق والرقابة الأمنية')

@php
    $activeAuditFilterCount = collect(['action_code', 'entity_name'])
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
                    <input type="text" name="search" value="{{ request('search') }}" data-search-on-enter
                        placeholder="بحث بالمستخدم، العملية، القسم..."
                        class="w-full h-8 text-xs pr-8 pl-2 bg-slate-50 border border-slate-200 rounded-md focus:outline-none focus:border-primary focus:bg-white font-medium text-slate-800 placeholder-slate-400">
                </div>
            </form>
        </x-slot:search>

        <x-slot:filter>
            <x-subnav-action data-excel-filter-toggle
                             onclick="toggleExcelFilters(this)"
                             aria-pressed="{{ $activeAuditFilterCount > 0 ? 'true' : 'false' }}"
                             :variant="$activeAuditFilterCount > 0 ? 'primary-soft' : 'secondary'"
                             :badge="$activeAuditFilterCount > 0 ? $activeAuditFilterCount : null"
                             icon="fa-solid fa-filter" label="تصفية" title="إظهار أسهم التصفية في أعمدة الجدول" />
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
                <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                    <i class="fa-regular fa-calendar-check text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-2.5 py-2 sm:px-3 sm:py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-2xs sm:text-2xs-plus font-bold text-slate-500 truncate">إضافة وتعديل</div>
                    <div data-audit-stat="mutations" class="text-sm sm:text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['mutations'] ?? 0) }}</div>
                </div>
                <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-pen-to-square text-xs"></i>
                </span>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-2.5 py-2 sm:px-3 sm:py-2.5 shadow-xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-2xs sm:text-2xs-plus font-bold text-slate-500 truncate">حذف ورفض</div>
                    <div data-audit-stat="critical" class="text-sm sm:text-base font-extrabold font-mono text-slate-900">{{ number_format($auditStats['critical'] ?? 0) }}</div>
                </div>
                <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-triangle-exclamation text-xs"></i>
                </span>
            </div>
        </div>
    @endif

    {{-- ترتيب المستخدمين الأكثر نشاطاً داخل النظام (حسب عدد الحركات المسجلة في سجل التدقيق) --}}
    @if(!empty($mostActiveEmployees) && $mostActiveEmployees->isNotEmpty())
        @php
            $maxUserActions = max(1, (int) ($mostActiveEmployees->max('total_actions') ?? 1));
        @endphp
        <details open class="group bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden shrink-0">
            <summary class="px-3 py-2 cursor-pointer flex items-center justify-between gap-2 text-xs font-extrabold text-slate-800 bg-slate-50/70 hover:bg-slate-100/70 select-none list-none [&::-webkit-details-marker]:hidden">
                <span class="flex items-center gap-2 min-w-0">
                    <i class="fa-solid fa-ranking-star text-primary shrink-0"></i>
                    <span class="truncate">المستخدمون الأكثر نشاطاً (بالترتيب — أعلى {{ $mostActiveEmployees->count() }})</span>
                </span>
                <span class="flex items-center gap-2 shrink-0">
                    <span class="text-2xs font-semibold text-slate-500 hidden sm:inline">اضغط على أي مستخدم لتصفية حركاته</span>
                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-white border border-slate-200 text-slate-500 group-hover:border-primary/40 group-hover:text-primary transition">
                        <i class="fa-solid fa-chevron-down text-[10px] transition-transform duration-200 group-open:rotate-180" aria-hidden="true"></i>
                    </span>
                </span>
            </summary>
            <div class="md:hidden p-2 border-t border-slate-200 space-y-2 max-h-60 overflow-y-auto no-scrollbar">
                @foreach($mostActiveEmployees as $idx => $activeUser)
                    @php
                        $rank = $idx + 1;
                        $rankCls = $rank === 1 ? 'bg-amber-100 text-amber-800 border-amber-300' : ($rank === 2 ? 'bg-slate-200 text-slate-700 border-slate-300' : ($rank === 3 ? 'bg-orange-100 text-orange-800 border-orange-300' : 'bg-slate-50 text-slate-500 border-slate-200'));
                        $displayName = $activeUser->employee_name_ar ?: $activeUser->username;
                        $pct = min(100, (int) round(((int) $activeUser->total_actions / $maxUserActions) * 100));
                    @endphp
                    <a href="{{ route('audit_logs.index', ['search' => $activeUser->username]) }}" class="block border border-slate-200 rounded-lg bg-slate-50/50 hover:bg-slate-100/70 p-2.5 text-xs space-y-1.5 transition">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-900 truncate flex items-center gap-1.5">
                                <span class="inline-flex items-center justify-center w-5 h-5 rounded-full border font-mono text-[10px] font-extrabold shrink-0 {{ $rankCls }}">{{ $rank }}</span>
                                <span class="truncate">{{ $displayName }}</span>
                            </span>
                            <span class="font-mono text-2xs text-slate-500 shrink-0" dir="ltr">{{ $activeUser->username }}</span>
                        </div>
                        <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                            <div class="h-full bg-primary rounded-full" style="width: {{ $pct }}%"></div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-1.5 text-2xs">
                            <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-mono font-bold text-slate-800">النشاطات: {{ number_format((int) $activeUser->total_actions) }}</span>
                            <span class="font-mono text-slate-400" dir="ltr">{{ $activeUser->last_activity_at ? \Carbon\Carbon::parse($activeUser->last_activity_at)->format('m-d H:i') : '—' }}</span>
                        </div>
                    </a>
                @endforeach
            </div>
            <div class="hidden md:block p-2.5 border-t border-slate-200 overflow-x-auto no-scrollbar max-h-64 overflow-y-auto">
                <table class="w-full text-right text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200 text-2xs-plus">
                        <tr>
                            <th class="p-2 w-14 text-center">الترتيب</th>
                            <th class="p-2">المستخدم</th>
                            <th class="p-2">اسم الحساب</th>
                            <th class="p-2 text-center w-44">مستوى النشاط</th>
                            <th class="p-2 text-center">إجمالي الحركات</th>
                            <th class="p-2">آخر نشاط</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($mostActiveEmployees as $idx => $activeUser)
                            @php
                                $rank = $idx + 1;
                                $rankCls = $rank === 1 ? 'bg-amber-100 text-amber-800 border-amber-300' : ($rank === 2 ? 'bg-slate-200 text-slate-700 border-slate-300' : ($rank === 3 ? 'bg-orange-100 text-orange-800 border-orange-300' : 'bg-slate-50 text-slate-500 border-slate-200'));
                                $displayName = $activeUser->employee_name_ar ?: $activeUser->username;
                                $pct = min(100, (int) round(((int) $activeUser->total_actions / $maxUserActions) * 100));
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="p-2 text-center">
                                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-full border font-mono text-2xs font-extrabold {{ $rankCls }}">{{ $rank }}</span>
                                </td>
                                <td class="p-2 font-bold text-slate-800">
                                    @if(!empty($activeUser->employee_id))
                                        <a href="{{ route('employees.show', $activeUser->employee_id) }}" class="hover:text-primary hover:underline">
                                            {{ $displayName }}
                                        </a>
                                    @else
                                        <span>{{ $displayName }}</span>
                                    @endif
                                    @if(!empty($activeUser->employee_number))
                                        <span class="font-mono text-2xs text-slate-400">({{ $activeUser->employee_number }})</span>
                                    @endif
                                </td>
                                <td class="p-2 font-mono text-slate-600" dir="ltr">
                                    <a href="{{ route('audit_logs.index', ['search' => $activeUser->username]) }}" class="hover:text-primary hover:underline" title="عرض حركات هذا المستخدم">
                                        {{ $activeUser->username }}
                                    </a>
                                </td>
                                <td class="p-2">
                                    <div class="w-full h-2 bg-slate-100 border border-slate-200 rounded-full overflow-hidden">
                                        <div class="h-full bg-primary rounded-full" style="width: {{ $pct }}%"></div>
                                    </div>
                                </td>
                                <td class="p-2 text-center font-mono font-extrabold text-primary">{{ number_format((int) $activeUser->total_actions) }}</td>
                                <td class="p-2 font-mono text-2xs text-slate-500" dir="ltr">{{ $activeUser->last_activity_at ? \Carbon\Carbon::parse($activeUser->last_activity_at)->format('Y-m-d H:i') : '—' }}</td>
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
        <x-slot:mobile>
            @include('audit_logs._mobile_cards', ['logs' => $logs])
        </x-slot:mobile>
        <x-slot:head>
            @php
                $auditActionOptions = collect($actionCodes)->mapWithKeys(fn ($code) => [$code => \App\Models\AuditLog::actionLabelFor($code)])->all();
                $auditEntityOptions = collect($entityNames)->mapWithKeys(fn ($entity) => [$entity => \App\Models\AuditLog::entityLabelFor($entity)])->all();
            @endphp
            <tr>
                <th class="p-2.5 w-16 text-center font-mono text-slate-400">#</th>
                <th class="p-2.5 w-44">التاريخ والوقت</th>
                <th class="p-2.5 w-44">المستخدم / الفاعل</th>
                <th class="p-2.5 w-40">
                    <x-excel-col-filter
                        label="نوع العملية"
                        name="action_code"
                        form="audit-filter-form"
                        :selected="request('action_code')"
                        :options="$auditActionOptions"
                        allLabel="جميع العمليات" />
                </th>
                <th class="p-2.5 w-24">النتيجة</th>
                <th class="p-2.5 w-44">
                    <x-excel-col-filter
                        label="الكيان المتأثر"
                        name="entity_name"
                        form="audit-filter-form"
                        :selected="request('entity_name')"
                        :options="$auditEntityOptions"
                        allLabel="جميع الكيانات" />
                </th>
                <th class="p-2.5 w-32">رقم السجل</th>
                <th class="p-2.5 w-32">عنوان الشبكة</th>
                <th class="p-2.5 text-center w-28">التفاصيل</th>
            </tr>
        </x-slot:head>
        @include('audit_logs._rows', ['logs' => $logs])
    </x-data-table>

</div>

<x-modal id="payloadModal" title="تفاصيل العملية المسجلة" titleId="modalTitle" icon="fa-solid fa-file-lines" iconClass="text-white/90" headerClass="bg-primary text-white" closeBtnClass="text-white/80 hover:text-white" maxWidth="max-w-4xl">
    <x-slot:subheader>
        <div id="auditMetaStrip" class="bg-slate-50 border-b border-slate-200 px-4 py-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-compact text-slate-600 shrink-0">
            <span>رقم السجل: <strong id="auditMetaEntityId" class="font-mono text-slate-800" dir="ltr">—</strong></span>
            <span>عنوان الشبكة: <strong id="auditMetaIp" class="font-mono text-slate-800" dir="ltr">—</strong></span>
            <span>التوقيت: <strong id="auditMetaTime" class="font-mono text-slate-800" dir="ltr">—</strong></span>
        </div>
    </x-slot:subheader>
    <div class="p-3.5 sm:p-4">
        <div id="auditDiffTableWrap" class="border border-slate-200 rounded-lg overflow-x-auto">
            <table class="w-full text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact">
                    <tr>
                        <th class="p-2.5 w-44">الحقل</th>
                        <th class="p-2.5 text-slate-700 border-r border-slate-200">القيمة السابقة</th>
                        <th class="p-2.5 text-slate-900 border-r border-slate-200">القيمة الجديدة</th>
                    </tr>
                </thead>
                <tbody id="auditDiffTbody" class="divide-y divide-slate-100"></tbody>
            </table>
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
