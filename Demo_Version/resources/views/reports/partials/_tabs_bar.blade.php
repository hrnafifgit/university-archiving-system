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
@endphp

@section('subnav_actions')
    <div class="flex items-center gap-1.5 shrink-0 print:hidden">
        @if($xlsxUrl)
            <a href="{{ $xlsxUrl }}"
               title="تصدير التقرير إلى Excel"
               class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-file-excel text-green-700" aria-hidden="true"></i>
                <span>تصدير Excel</span>
            </a>
        @else
            <span title="تصدير Excel غير متاح في هذا التبويب"
                  aria-disabled="true"
                  class="btn btn-secondary btn-sm cursor-not-allowed opacity-50">
                <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                <span>تصدير Excel</span>
            </span>
        @endif

        <button type="button"
                onclick="window.print()"
                title="طباعة التقرير"
                class="btn btn-primary btn-sm">
            <i class="fa-solid fa-print" aria-hidden="true"></i>
            <span>طباعة</span>
        </button>
    </div>
@endsection
