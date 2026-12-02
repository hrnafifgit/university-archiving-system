@php
    $xlsxUrl = null;
    $currentMatrix = $matrixCode ?? 'eh2';

    if ($activeTab === 'matrices' && $currentMatrix !== 'star1') {
        $xlsxUrl = route('reports.matrix.export', array_merge(['matrix' => $currentMatrix, 'format' => 'xlsx'], request()->except('matrix', 'format')));
    } elseif (in_array($activeTab, ['roster_19', 'custom_builder'], true)) {
        $xlsxUrl = route('reports.export', array_merge(request()->query(), ['format' => 'xlsx']));
    } elseif ($activeTab === 'decisions') {
        $xlsxUrl = route('reports.decisions', array_merge(request()->query(), ['format' => 'xlsx']));
    } elseif ($activeTab === 'contractors') {
        $xlsxUrl = route('reports.contractors', array_merge(request()->query(), ['format' => 'xlsx']));
    }

    $printFullUrl = (in_array($activeTab, ['roster_19', 'custom_builder'], true) && !request()->boolean('print'))
        ? route('reports.index', array_merge(request()->query(), ['print' => 1, 'autoprint' => 1]))
        : null;
@endphp

@section('subnav_actions')
    <div class="flex items-center gap-1.5 shrink-0 print:hidden">
        @if($xlsxUrl)
            <a href="{{ $xlsxUrl }}"
               title="تصدير Excel (.xlsx)"
               aria-label="تصدير Excel"
               class="w-8 h-8 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white flex items-center justify-center shadow-2xs transition border border-emerald-800 cursor-pointer">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6z" fill="currentColor" fill-opacity="0.2" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                    <path d="M14 2v6h6" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                    <path d="M9.5 11.5l5 6m0-6l-5 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </a>
        @else
            <span title="تصدير Excel غير متاح في هذا التبويب"
                  aria-label="تصدير Excel غير متاح"
                  class="w-8 h-8 rounded-lg bg-slate-100 text-slate-300 flex items-center justify-center border border-slate-200 cursor-not-allowed">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6z" fill="currentColor" fill-opacity="0.15" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                    <path d="M14 2v6h6" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                    <path d="M9.5 11.5l5 6m0-6l-5 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </span>
        @endif

        <button type="button"
                data-print-url="{{ $printFullUrl ?? '' }}"
                onclick="if (this.dataset.printUrl) { window.location.href = this.dataset.printUrl; } else { window.print(); }"
                title="طباعة التقرير"
                aria-label="طباعة التقرير"
                class="w-8 h-8 rounded-lg bg-primary hover:bg-primary-dark text-white flex items-center justify-center shadow-2xs transition border border-primary-dark cursor-pointer">
            <i class="fa-solid fa-print text-gold text-sm"></i>
        </button>
    </div>
@endsection
