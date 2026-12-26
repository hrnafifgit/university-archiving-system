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

        {{-- نموذج خفي لربط فلاتر رؤوس الأعمدة (نمط إكسل) والتمرير اللانهائي --}}
        <form id="contractors-filter-form" method="GET" action="{{ route('reports.contractors') }}" class="hidden print:hidden">
            @if(request()->filled('search'))
                <input type="hidden" name="search" value="{{ request('search') }}">
            @endif
        </form>

        {{-- جدول العقود (نفس نمط الكمبيوتر على كافة الشاشات مع تقريب وتبعيد GPU تلقائي) --}}
        <div class="flex-1 flex flex-col min-h-0 overflow-hidden bg-[#c9d3db] border border-slate-300 rounded-xs print:bg-white print:border-none print:rounded-none">
            <div id="report-preview-container"
                 data-allow-zoom="true"
                 data-infinite-scroll
                 data-infinite-self-scroll="1"
                 data-url="{{ route('reports.contractors') }}"
                 data-has-more="{{ ($contractsHasMore ?? false) ? '1' : '0' }}"
                 data-form-id="contractors-filter-form"
                 data-tbody-id="contractors-tbody"
                 data-spinner-id="contractors-scroll-spinner"
                 data-cap-banner-id="contractors-cap-banner"
                 dir="ltr"
                 class="isolate block print:!block flex-1 overflow-auto min-h-0 relative p-2 sm:p-3 print:p-0 print:overflow-visible w-full max-w-full"
                 style="contain: layout paint; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; touch-action: pan-x pan-y;">
                <div id="a4-zoom-sizer">
                    <div id="a4-paper"
                         dir="rtl"
                         class="report-sheet-canvas matrices-desktop-sheet a4-landscape-sheet bg-white border border-slate-300 shadow-lg p-3 print:border-none print:shadow-none print:p-0 print:w-full print:min-w-0 shrink-0">
                        {{-- جدول الديسكتوب والطباعة --}}
                        <div class="block print:block">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                            <tr>
                                <th class="py-2.5 px-2.5 w-10 text-center text-slate-500">#</th>
                                <th class="py-2.5 px-2.5">رقم العقد</th>
                                <th class="py-2.5 px-2.5">اسم المتعاقد</th>
                                <th class="py-2.5 px-2.5">
                                    <x-excel-col-filter
                                        label="التصنيف"
                                        name="job_classification"
                                        form="contractors-filter-form"
                                        :selected="request('job_classification')"
                                        :options="['academic' => 'متعاقد أكاديمي', 'administrative' => 'متعاقد إداري']"
                                        allLabel="كل التصنيفات" />
                                </th>
                                <th class="py-2.5 px-2.5">
                                    <x-excel-col-filter
                                        label="الكلية / القسم"
                                        name="faculty_id"
                                        form="contractors-filter-form"
                                        :selected="request('faculty_id')"
                                        :options="$faculties->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                        allLabel="كل الكليات" />
                                </th>
                                <th class="py-2.5 px-2.5 text-center">ساعات</th>
                                <th class="py-2.5 px-2.5 text-center">
                                    <x-excel-col-filter
                                        label="البداية"
                                        name="contract_year"
                                        form="contractors-filter-form"
                                        :selected="request('contract_year')"
                                        :options="collect($availableYears)->mapWithKeys(fn ($yr) => [$yr => $yr])->all()"
                                        allLabel="كل السنوات"
                                        align="center" />
                                </th>
                                <th class="py-2.5 px-2.5 text-center">الانتهاء</th>
                                <th class="py-2.5 px-2.5 text-center">
                                    <x-excel-col-filter
                                        label="الحالة"
                                        name="contract_status"
                                        form="contractors-filter-form"
                                        :selected="$statusFilter === 'all' ? '' : $statusFilter"
                                        :options="['active' => 'نشط', 'expiring_soon' => 'ينتهي قريباً', 'expired' => 'منتهي', 'upcoming' => 'قادم']"
                                        allLabel="كل الحالات"
                                        align="center" />
                                </th>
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
            #report-preview-container,
            #a4-zoom-sizer,
            #a4-paper,
            #reports-workspace .overflow-auto:not(.hidden):not(.print\:hidden),
            #reports-workspace .overflow-x-auto:not(.hidden):not(.print\:hidden),
            #reports-workspace .overflow-y-auto:not(.hidden):not(.print\:hidden) {
                position: static !important;
                transform: none !important;
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
                background: transparent !important;
                overflow: visible !important;
                height: auto !important;
                min-height: 0 !important;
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
