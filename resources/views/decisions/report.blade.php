@extends('layouts.app')

@section('title', 'جامعة إب - تقرير القرارات الإدارية حسب السنة والنوع')

@section('content')
<div id="reports-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-hidden transition-opacity duration-150">

    @include('reports.partials._tabs_bar', ['activeTab' => 'decisions'])

    <div class="flex-1 flex flex-col gap-2.5 pb-6 lg:min-h-0 overflow-y-auto print:overflow-visible">

    {{-- شريط التصفية --}}
    <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-xs flex flex-wrap items-center justify-between gap-2 print:hidden">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-gavel text-primary"></i>
            تقرير القرارات الإدارية حسب السنة والنوع
        </span>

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
                <option value="1" {{ request('is_valid') === '1' ? 'selected' : '' }}>سارٍ</option>
                <option value="0" {{ request('is_valid') === '0' ? 'selected' : '' }}>غير سارٍ</option>
            </select>
        </form>
    </div>

    {{-- ملخصات إحصائية --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-2.5">
        <div class="bg-white border border-slate-200 rounded-lg p-3 shadow-2xs">
            <h2 class="text-xs font-extrabold text-slate-800 mb-2 flex items-center gap-1.5">
                <i class="fa-regular fa-calendar text-primary"></i>
                توزيع القرارات حسب السنة
            </h2>
            <div class="flex flex-wrap gap-2">
                @forelse($byYear as $row)
                    <a href="{{ route('reports.decisions', ['decision_year' => $row->decision_year]) }}"
                       class="px-3 py-1.5 rounded-md border border-slate-200 bg-slate-50 hover:bg-primary-surface hover:border-primary transition text-xs flex items-center gap-2">
                        <span class="font-mono font-bold text-slate-800">{{ $row->decision_year }}</span>
                        <span class="px-1.5 py-0.5 rounded bg-primary/10 text-primary font-mono font-extrabold text-[11px]">{{ number_format($row->cnt) }}</span>
                    </a>
                @empty
                    <span class="text-xs text-slate-400">لا توجد قرارات مسجلة بسنة.</span>
                @endforelse
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-3 shadow-2xs">
            <h2 class="text-xs font-extrabold text-slate-800 mb-2 flex items-center gap-1.5">
                <i class="fa-solid fa-layer-group text-primary"></i>
                توزيع القرارات حسب النوع
            </h2>
            <div class="flex flex-wrap gap-2">
                @forelse($byType as $row)
                    <a href="{{ route('reports.decisions', ['type_id' => $row->decision_type_id]) }}"
                       class="px-3 py-1.5 rounded-md border border-slate-200 bg-slate-50 hover:bg-primary-surface hover:border-primary transition text-xs flex items-center gap-2">
                        <span class="font-bold text-slate-700">{{ $row->type?->type_name_ar ?? 'غير محدد' }}</span>
                        <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono font-extrabold text-[11px]">{{ number_format($row->cnt) }}</span>
                    </a>
                @empty
                    <span class="text-xs text-slate-400">لا توجد بيانات.</span>
                @endforelse
            </div>
        </div>
    </div>

    {{-- جدول القرارات --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-2xs overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
            <h2 class="text-xs font-extrabold text-slate-800">تفاصيل القرارات المطابقة</h2>
            <span class="text-[11px] font-mono text-slate-500">الإجمالي: {{ number_format($decisions->count()) }}</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                    <tr>
                        <th class="py-2 px-3">م</th>
                        <th class="py-2 px-3">رقم القرار</th>
                        <th class="py-2 px-3">السنوي / السنة</th>
                        <th class="py-2 px-3">النوع</th>
                        <th class="py-2 px-3">الكادر المعني</th>
                        <th class="py-2 px-3">تاريخ الإصدار</th>
                        <th class="py-2 px-3">تاريخ الانتهاء</th>
                        <th class="py-2 px-3 text-center">الحالة</th>
                        <th class="py-2 px-3">البيان</th>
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
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="py-2 px-3 font-mono text-slate-500">{{ $idx + 1 }}</td>
                            <td class="py-2 px-3 font-mono font-bold text-slate-900">{{ $dec->decision_number }}</td>
                            <td class="py-2 px-3 font-mono text-slate-600">{{ $dec->annual_number ? "{$dec->annual_number}/{$dec->decision_year}" : ($dec->decision_year ?? '—') }}</td>
                            <td class="py-2 px-3">{{ $dec->type?->type_name_ar ?? '—' }}</td>
                            <td class="py-2 px-3 font-semibold text-primary">{{ $memberText }}</td>
                            <td class="py-2 px-3 font-mono">{{ $dec->issue_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="py-2 px-3 font-mono">{{ $dec->effective_end_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="py-2 px-3 text-center">
                                <span class="px-2 py-0.5 rounded text-[10.5px] font-bold {{ $dec->is_valid ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                    {{ $dec->is_valid ? 'سارٍ' : 'غير سارٍ' }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-slate-600 max-w-xs truncate">{{ $dec->statement ?? $dec->notes ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-slate-400 text-xs">لا توجد قرارات مطابقة لمعايير التصفية.</td>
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
