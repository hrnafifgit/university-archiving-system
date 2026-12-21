@extends('layouts.app')

@section('title', 'جامعة إب - تقرير عقود المتعاقدين والمستحقات')

@section('content')
<div id="reports-workspace" class="contractors-report-scrollbars-hidden flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-clip transition-opacity duration-150">

    @include('reports.partials._tabs_bar', ['activeTab' => 'contractors'])

    <div class="flex-1 flex flex-col gap-1.5 min-h-0">

        {{-- ترويسة التقرير للطباعة فقط --}}
        <div class="hidden print:flex items-center justify-between border-b-2 border-primary pb-2 mb-2">
            <div class="text-right">
                <div class="text-2xs font-bold text-slate-600">الجمهورية اليمنية — جامعة إب</div>
                <h2 class="text-sm font-black text-primary">تقرير عقود المتعاقدين وحالاتها والمستحقات التقديرية</h2>
            </div>
            <x-university-logo class="w-10 h-10" />
            <div class="text-left font-mono text-2xs text-slate-600">
                <div>التاريخ: <strong>{{ date('Y-m-d') }}م</strong></div>
                <div>العقود المعروضة: <strong>{{ $contracts->count() }}</strong></div>
            </div>
        </div>

        {{-- شريط التصفية المدمج والملخص --}}
        @php
            $quickStatuses = [
                'all'           => ['label' => 'الكل',           'count' => $summary['total']],
                'active'        => ['label' => 'نشط',            'count' => $summary['active']],
                'expiring_soon' => ['label' => 'ينتهي قريباً',  'count' => $summary['expiring_soon']],
                'expired'       => ['label' => 'منتهي',          'count' => $summary['expired']],
                'upcoming'      => ['label' => 'قادم',           'count' => $summary['upcoming']],
            ];
            $activeSecondaryCount = collect(['faculty_id', 'job_classification', 'contract_year'])
                ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
                ->count();
            $hasAnyFilter = $activeSecondaryCount > 0 || request()->filled('search') || $statusFilter !== 'all';
        @endphp

        <div class="sticky top-0 z-20 md:static md:z-auto bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-xs shrink-0 print:hidden">
            <form id="contractors-filter-form" method="GET" action="{{ route('reports.contractors') }}" class="m-0 flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-1.5 text-xs">
                <input type="hidden" name="contract_status" value="{{ $statusFilter }}">

                {{-- أزرار الحالة السريعة --}}
                <div class="inline-flex items-center justify-between sm:justify-start bg-slate-100/80 border border-slate-200 rounded-md p-0.5 gap-0.5 w-full sm:w-auto overflow-x-auto no-scrollbar">
                    @foreach($quickStatuses as $qsKey => $qs)
                        <a href="{{ route('reports.contractors', array_merge(request()->except('contract_status'), ['contract_status' => $qsKey])) }}"
                           class="px-2 py-0.5 rounded font-bold transition text-compact whitespace-nowrap shrink-0 {{ $statusFilter === $qsKey ? 'bg-primary text-white shadow-2xs' : 'text-slate-600 hover:text-primary hover:bg-white' }}">
                            {{ $qs['label'] }}
                            <span class="font-mono text-2xs opacity-80 mr-0.5">{{ number_format($qs['count']) }}</span>
                        </a>
                    @endforeach
                </div>

                {{-- زر التصفية والعداد في سطر واحد متوازن --}}
                <div class="flex items-center justify-between sm:justify-end gap-1.5 w-full sm:w-auto">
                    <div class="flex items-center gap-1.5">
                        <x-button type="button"
                                :variant="$activeSecondaryCount > 0 ? 'primary-soft' : 'secondary'"
                                size="xs"
                                onclick="document.getElementById('contractors-adv-filters').classList.toggle('hidden')"
                                class="px-2.5 text-xs gap-1.5 rounded-md {{ $activeSecondaryCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                            <i class="fa-solid fa-filter text-compact"></i>
                            <span>تصفية</span>
                            @if($activeSecondaryCount > 0)
                                <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeSecondaryCount }}</span>
                            @endif
                        </x-button>

                        @if($hasAnyFilter)
                            <x-button :href="route('reports.contractors')" variant="subtle" size="xs" class="rounded-md text-slate-600" icon="fa-solid fa-rotate-left" title="إعادة ضبط التصفية" />
                        @endif
                    </div>

                    <span class="bg-slate-50 border border-slate-200 text-slate-700 px-2 py-1 rounded font-mono text-compact">
                        المعروض: <strong>{{ number_format($contracts->count()) }}</strong>
                    </span>
                </div>

                {{-- لوحة التصفية المتقدمة القابلة للطي --}}
                <div id="contractors-adv-filters" class="{{ $activeSecondaryCount > 0 ? '' : 'hidden ' }}w-full pt-2 mt-1 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-3 gap-2 max-h-[50dvh] overflow-y-auto md:max-h-none md:overflow-visible overscroll-contain">
                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الكلية / الجهة</label>
                        <select name="faculty_id" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="all">كل الكليات</option>
                            @foreach($faculties as $fac)
                                <option value="{{ $fac->organizational_unit_id }}" {{ request('faculty_id') === $fac->organizational_unit_id ? 'selected' : '' }}>{{ $fac->unit_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">التصنيف الوظيفي</label>
                        <select name="job_classification" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="all">كل التصنيفات</option>
                            <option value="academic" {{ in_array(request('job_classification'), ['academic', 'أكاديمي'], true) ? 'selected' : '' }}>متعاقد أكاديمي</option>
                            <option value="administrative" {{ in_array(request('job_classification'), ['administrative', 'إداري'], true) ? 'selected' : '' }}>متعاقد إداري</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">سنة العقد</label>
                        <select name="contract_year" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md font-mono text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="">كل السنوات</option>
                            @foreach($availableYears as $yr)
                                <option value="{{ $yr }}" {{ (string) request('contract_year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>
        </div>

        {{-- جدول العقود (بطاقات للهاتف + جدول للديسكتوب والطباعة) --}}
        <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col min-h-0 overflow-hidden print:border-slate-400">
            <div id="contractors-scroll-container"
                 data-infinite-scroll
                 data-url="{{ route('reports.contractors') }}"
                 data-has-more="{{ ($contractsHasMore ?? false) ? '1' : '0' }}"
                 data-form-id="contractors-filter-form"
                 data-tbody-id="contractors-tbody"
                 data-mobile-list-id="contractors-mobile-list"
                 data-spinner-id="contractors-scroll-spinner"
                 data-cap-banner-id="contractors-cap-banner"
                 class="flex-1 overflow-y-auto overflow-x-auto no-scrollbar min-h-0">
                {{-- هيكلية الهاتف: بطاقات بدون تمرير أفقي --}}
                <div id="contractors-mobile-list" class="md:hidden print:hidden p-2.5 space-y-2.5">
                    @include('decisions.partials._contractors_report_mobile_cards')
                </div>

                {{-- جدول الديسكتوب والطباعة --}}
                <div class="hidden md:block print:block">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                            <tr>
                                <th class="py-2.5 px-2.5 w-10 text-center text-slate-500">#</th>
                                <th class="py-2.5 px-2.5">رقم العقد</th>
                                <th class="py-2.5 px-2.5">اسم المتعاقد</th>
                                <th class="py-2.5 px-2.5">التصنيف</th>
                                <th class="py-2.5 px-2.5">الكلية / القسم</th>
                                <th class="py-2.5 px-2.5 text-center">ساعات</th>
                                <th class="py-2.5 px-2.5 text-center">البداية</th>
                                <th class="py-2.5 px-2.5 text-center">الانتهاء</th>
                                <th class="py-2.5 px-2.5 text-center">الحالة</th>
                                <th class="py-2.5 px-2.5 text-center print:hidden">طباعة</th>
                            </tr>
                        </thead>
                        <tbody id="contractors-tbody" class="divide-y divide-slate-100">
                            @include('decisions.partials._contractors_report_rows')
                        </tbody>
                    </table>
                </div>

                <div id="contractors-scroll-spinner" class="hidden py-2.5 text-center text-xs text-slate-500 font-bold border-t border-slate-100">
                    <i class="fa-solid fa-circle-notch fa-spin text-primary ml-1.5"></i>
                    جاري تحميل المزيد...
                </div>

                <x-browse-cap-banner
                    id="contractors-cap-banner"
                    :capReached="$contractsCapReached ?? false"
                    :actualTotal="$contractsActualTotal ?? 0"
                    searchTarget="#global-search-input" />
            </div>
        </div>

    </div>

    <style>
        @media print {
            @page {
                size: A4 landscape;
                margin: 0;
            }
            body.uas-app-shell {
                padding: 6mm 8mm !important;
            }
            #reports-workspace,
            #reports-workspace > div:not(.print\:hidden),
            #reports-workspace .overflow-auto:not(.hidden):not(.print\:hidden),
            #reports-workspace .overflow-x-auto:not(.hidden):not(.print\:hidden),
            #reports-workspace .overflow-y-auto:not(.hidden):not(.print\:hidden) {
                width: 100% !important;
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
                background: transparent !important;
                overflow: visible !important;
                height: auto !important;
                max-height: none !important;
                display: block !important;
                border: none !important;
                box-shadow: none !important;
            }
            #reports-workspace thead {
                position: static !important;
                display: table-header-group !important;
            }
            #reports-workspace table {
                width: 100% !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                border-collapse: collapse !important;
                white-space: normal !important;
            }
            #reports-workspace tr,
            #reports-workspace th,
            #reports-workspace td {
                white-space: normal !important;
                overflow-wrap: break-word !important;
                word-break: break-word !important;
                padding: 2px 3px !important;
                font-size: 8px !important;
                line-height: 1.25 !important;
                border: 1px solid #64748b !important;
            }
            #reports-workspace thead th {
                background-color: #e2e8f0 !important;
                color: #0f172a !important;
                font-weight: 800 !important;
                border-color: #334155 !important;
            }
            #reports-workspace th:first-child,
            #reports-workspace td:first-child {
                width: 24px !important;
            }
        }
    </style>

</div>
@endsection
