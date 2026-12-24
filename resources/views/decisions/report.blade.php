@extends('layouts.app')

@section('title', 'جامعة إب - تقرير القرارات الإدارية حسب السنة والنوع')

@section('content')
<div id="reports-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-clip transition-opacity duration-150">

    @include('reports.partials._tabs_bar', ['activeTab' => 'decisions'])

    <div class="flex-1 flex flex-col gap-1.5 pb-12 lg:pb-0 lg:min-h-0">

        {{-- ترويسة التقرير للطباعة فقط --}}
        <div class="hidden print:flex items-center justify-between border-b-2 border-primary pb-2 mb-2">
            <div class="text-right">
                <div class="text-2xs font-bold text-slate-600">الجمهورية اليمنية — جامعة إب</div>
                <h2 class="text-sm font-black text-primary">تقرير القرارات الإدارية حسب السنة والنوع</h2>
            </div>
            <x-university-logo class="w-10 h-10" />
            <div class="text-left font-mono text-2xs text-slate-600">
                <div>التاريخ: <strong>{{ date('Y-m-d') }}م</strong></div>
                <div>إجمالي القرارات: <strong>{{ number_format($decisions->count()) }}</strong></div>
            </div>
        </div>

        {{-- شريط التصفية المدمج --}}
        <div class="sticky top-0 z-20 md:static md:z-auto max-h-[45dvh] overflow-y-auto md:max-h-none md:overflow-visible overscroll-contain bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-xs flex flex-wrap items-center justify-between gap-2 shrink-0 print:hidden">
            <form id="decisions-report-filter-form" method="GET" action="{{ route('reports.decisions') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <div class="relative w-44 sm:w-52 shrink-0">
                    <input type="text" name="search" value="{{ request('search') }}" data-search-on-enter
                           placeholder="بحث برقم القرار أو الكادر..."
                           class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2.5 py-1.5 rounded-md text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                </div>
                <select name="decision_year" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 rounded-md font-mono text-slate-700 focus:outline-none focus:border-primary">
                    <option value="">-- كل السنوات --</option>
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" {{ (string) request('decision_year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                    @endforeach
                </select>

                <select name="type_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 rounded-md text-slate-700 focus:outline-none focus:border-primary">
                    <option value="">-- كافة أنواع القرارات --</option>
                    @foreach($decisionTypes as $dt)
                        <option value="{{ $dt->decision_type_id }}" {{ (string) request('type_id') === (string) $dt->decision_type_id ? 'selected' : '' }}>
                            {{ $dt->type_name_ar }}
                        </option>
                    @endforeach
                </select>

                <select name="is_valid" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 rounded-md text-slate-700 focus:outline-none focus:border-primary">
                    <option value="">-- كل الحالات --</option>
                    <option value="1" {{ request('is_valid') === '1' ? 'selected' : '' }}>سارٍ</option>
                    <option value="expired" {{ request('is_valid') === 'expired' ? 'selected' : '' }}>منتهي المدة</option>
                    <option value="0" {{ request('is_valid') === '0' ? 'selected' : '' }}>غير سارٍ</option>
                </select>

                @if(request()->anyFilled(['search', 'decision_year', 'type_id', 'is_valid']))
                    <a href="{{ route('reports.decisions') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1.5 px-2.5 rounded-md text-xs transition border border-slate-300" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </form>

            <div class="flex flex-wrap items-center gap-1.5 text-compact font-mono">
                @foreach($byYear->take(5) as $row)
                    <a href="{{ route('reports.decisions', ['decision_year' => $row->decision_year]) }}"
                       class="px-2 py-1 rounded border {{ (string) request('decision_year') === (string) $row->decision_year ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }} transition">
                        {{ $row->decision_year }}: <strong>{{ number_format($row->cnt) }}</strong>
                    </a>
                @endforeach
                <span class="bg-slate-100 border border-slate-200 text-slate-700 px-2 py-1 rounded">
                    الإجمالي: <strong>{{ number_format($decisions->count()) }}</strong>
                </span>
            </div>
        </div>

        {{-- جدول القرارات --}}
        <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden">
            <div class="flex-1 overflow-y-auto overflow-x-auto no-scrollbar min-h-0">
                <table class="w-full table-fixed text-right text-xs border-collapse">
                    <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                        <tr>
                            <th class="py-2.5 px-3 w-10 text-center text-slate-500">#</th>
                            <th class="py-2.5 px-3 w-24 text-center">رقم القرار</th>
                            <th class="py-2.5 px-3 w-24 text-center">السنة</th>
                            <th class="py-2.5 px-3 w-32">النوع</th>
                            <th class="py-2.5 px-3 w-44">الكادر المعني</th>
                            <th class="py-2.5 px-3 w-24 text-center">الإصدار</th>
                            <th class="py-2.5 px-3 w-24 text-center">الانتهاء</th>
                            <th class="py-2.5 px-3 w-20 text-center">الحالة</th>
                            <th class="py-2.5 px-3">البيان</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($decisions as $idx => $dec)
                            @php
                                $members = $dec->employees->pluck('full_name_ar')->filter();
                                $memberText = $members->count() > 1
                                    ? 'قرار جماعي (' . $members->count() . ' كوادر)'
                                    : ($members->first() ?? '—');
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}">
                                <td class="py-2 px-3 text-center font-mono text-slate-400">{{ $idx + 1 }}</td>
                                <td class="py-2 px-3 text-center font-mono font-bold text-slate-900 truncate">{{ $dec->decision_number }}</td>
                                <td class="py-2 px-3 text-center font-mono text-slate-600 whitespace-nowrap">{{ $dec->issue_date?->format('Y') ?? '—' }}</td>
                                <td class="py-2 px-3 font-semibold text-slate-800 truncate">{{ $dec->type?->type_name_ar ?? '—' }}</td>
                                <td class="py-2 px-3 font-semibold text-primary max-w-0 truncate" title="{{ $memberText }}">{{ $memberText }}</td>
                                <td class="py-2 px-3 text-center font-mono text-slate-600 whitespace-nowrap">{{ $dec->issue_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="py-2 px-3 text-center font-mono text-slate-600 whitespace-nowrap">{{ $dec->effective_end_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="py-2 px-3 text-center whitespace-nowrap">
                                    <x-status-badge :label="$dec->effective_status_label" :tone="$dec->effective_status_tone" />
                                </td>
                                <td class="py-2 px-3 text-slate-600 max-w-0 truncate overflow-hidden" title="{{ $dec->statement ?? '' }}">{{ $dec->statement ?? '—' }}</td>
                            </tr>
                        @empty
                            <x-empty-state colspan="9" title="لا توجد قرارات مطابقة لمعايير التصفية." />
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($decisions instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $decisions->hasPages())
                <div class="p-2.5 border-t border-slate-200 bg-slate-50 text-xs print:hidden">
                    {{ $decisions->links() }}
                </div>
            @endif
            <x-browse-cap-banner
                :capReached="$decisionsCapReached ?? false"
                :actualTotal="$decisionsActualTotal ?? 0"
                searchTarget="#decisions-report-filter-form input[name='search']" />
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
        }
    </style>

</div>
@endsection
