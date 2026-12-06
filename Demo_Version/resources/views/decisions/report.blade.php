@extends('layouts.app')

@section('title', 'جامعة إب - تقرير القرارات الإدارية حسب السنة والنوع')

@section('content')
<div id="reports-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-hidden transition-opacity duration-150">

    @include('reports.partials._tabs_bar', ['activeTab' => 'decisions'])

    <div class="flex-1 flex flex-col gap-1.5 pb-4 lg:pb-0 lg:min-h-0">

        {{-- شريط التصفية المدمج --}}
        <div class="bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-xs flex flex-wrap items-center justify-between gap-2 shrink-0 print:hidden">
            <form method="GET" action="{{ route('reports.decisions') }}" class="flex flex-wrap items-center gap-2 text-xs">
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
                    <option value="1" {{ request('is_valid') === '1' ? 'selected' : '' }}>ساري</option>
                    <option value="0" {{ request('is_valid') === '0' ? 'selected' : '' }}>غير ساري</option>
                </select>

                @if(request()->anyFilled(['decision_year', 'type_id', 'is_valid']))
                    <a href="{{ route('reports.decisions') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1.5 px-2.5 rounded-md text-xs transition border border-slate-300" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </form>

            <div class="flex flex-wrap items-center gap-1.5 text-xs font-mono">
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
            <div class="flex-1 overflow-y-auto overflow-x-auto min-h-0">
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
                            <th class="py-2.5 px-3 w-32 text-center">الحالة</th>
                            <th class="py-2.5 px-3">البيان</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($decisions as $idx => $dec)
                            @php
                                $members = $dec->employees->pluck('full_name_ar')->filter();
                                $memberText = $members->count() > 1
                                    ? 'قرار جماعي (' . $members->count() . ' كوادر)'
                                    : ($members->first() ?? $dec->employee?->full_name_ar ?? '—');
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}">
                                <td class="py-2 px-3 text-center font-mono text-slate-400">{{ $idx + 1 }}</td>
                                <td class="py-2 px-3 text-center font-mono font-bold text-slate-900 truncate"><bdi dir="ltr">{{ $dec->decision_number }}</bdi></td>
                                <td class="py-2 px-3 text-center font-mono text-slate-600 whitespace-nowrap">{{ $dec->annual_number ? "{$dec->annual_number}/{$dec->decision_year}" : ($dec->decision_year ?? '—') }}</td>
                                <td class="py-2 px-3 font-semibold text-slate-800 truncate">{{ $dec->type?->type_name_ar ?? '—' }}</td>
                                <td class="py-2 px-3 font-semibold text-primary max-w-0 truncate" title="{{ $memberText }}">{{ $memberText }}</td>
                                <td class="py-2 px-3 text-center font-mono text-slate-600 whitespace-nowrap">{{ $dec->issue_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="py-2 px-3 text-center font-mono text-slate-600 whitespace-nowrap">{{ $dec->effective_end_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="py-2 px-3 text-center whitespace-nowrap">
                                    <span class="inline-block whitespace-nowrap px-2.5 py-0.5 rounded text-xs font-medium border {{ $dec->is_valid ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                        {{ $dec->is_valid ? 'ساري' : 'غير ساري' }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-slate-600 max-w-0 truncate overflow-hidden" title="{{ $dec->statement ?? $dec->notes ?? '' }}">{{ $dec->statement ?? $dec->notes ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-10 text-center text-slate-400 text-xs">لا توجد قرارات مطابقة لمعايير التصفية.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>

</div>
@endsection

@section('scripts')
@include('reports.partials._workspace_scripts')
@endsection
