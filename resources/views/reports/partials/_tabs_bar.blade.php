@php
    $csvUrl = $activeTab === 'roster_19'
        ? route('reports.export', array_merge(request()->query(), ['type' => 'roster_19', 'format' => 'csv']))
        : null;
    $printFullUrl = (in_array($activeTab, ['roster_19', 'custom_builder'], true) && !request()->boolean('print'))
        ? route('reports.index', array_merge(request()->query(), ['print' => 1, 'autoprint' => 1]))
        : null;
@endphp

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0 print:hidden">
        @if(in_array($activeTab, ['roster_19', 'contractors'], true))
            <form method="GET"
                  action="{{ $activeTab === 'contractors' ? route('reports.contractors') : route('reports.index') }}"
                  class="flex items-center m-0">
                @if($activeTab === 'roster_19')
                    <input type="hidden" name="type" value="roster_19">
                    <input type="hidden" name="staff_type" value="{{ request('staff_type', '') }}">
                    <div class="relative w-44 sm:w-56">
                        <input type="text" name="search" value="{{ request('search') }}" data-auto-filter data-auto-filter-delay="650"
                               placeholder="بحث بالاسم أو الرقم..."
                               class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2.5 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white rounded-md">
                        <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                    </div>
                    <span data-result-count class="h-[34px] min-w-[72px] px-2.5 inline-flex items-center justify-center whitespace-nowrap rounded-md border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                        {{ number_format(method_exists($rosterEmployees ?? null, 'total') ? (int) $rosterEmployees->total() : count($rosterEmployees ?? [])) }} نتيجة
                    </span>
                @else
                    <input type="hidden" name="contract_status" value="{{ request('contract_status', 'all') }}">
                    <div class="relative w-44 sm:w-56">
                        <input type="text" name="search" value="{{ request('search') }}" data-auto-filter data-auto-filter-delay="650"
                               placeholder="بحث بالاسم أو العقد..."
                               class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2.5 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white rounded-md">
                        <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                    </div>
                    <span data-result-count class="h-[34px] min-w-[72px] px-2.5 inline-flex items-center justify-center whitespace-nowrap rounded-md border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                        {{ number_format((int) ($summary['total'] ?? (isset($contracts) ? $contracts->count() : 0))) }} نتيجة
                    </span>
                @endif
            </form>
        @endif
        @if($csvUrl && \App\Models\AppUser::canCurrent('reports.export'))
            <a href="{{ $csvUrl }}"
               title="تنزيل كشف الكادر بصيغة CSV"
               aria-label="تنزيل CSV"
               class="h-8 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white px-2.5 flex items-center justify-center gap-1.5 shadow-2xs transition border border-emerald-800 cursor-pointer">
                <i class="fa-solid fa-file-csv text-sm" aria-hidden="true"></i>
                <span class="text-xs font-bold">CSV</span>
            </a>
        @endif

        <x-button type="button"
                variant="primary"
                size="icon-md"
                data-print-url="{{ $printFullUrl ?? '' }}"
                onclick="if (this.dataset.printUrl) { window.location.href = this.dataset.printUrl; } else { window.print(); }"
                title="طباعة التقرير"
                aria-label="طباعة التقرير"
                class="shadow-2xs border-primary-dark"
                icon="fa-solid fa-print text-gold text-sm" />
    </div>
@endsection
