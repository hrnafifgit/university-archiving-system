@php
    $exportMeta = match ($activeTab) {
        'roster_19' => [
            'permission' => 'reports.export',
            'label' => 'تصدير كشف الكادر (Excel)',
            'query' => array_merge(request()->query(), ['type' => 'roster_19', 'format' => 'xlsx']),
            'syncMasked' => false,
        ],
        'custom_builder' => [
            'permission' => 'reports.export',
            'label' => 'تصدير التقرير المخصص (Excel)',
            'query' => array_merge(
                request()->except(['masked', 'columns']),
                ['type' => 'custom_builder', 'format' => 'xlsx'],
                ! empty($selectedColumns) ? ['columns' => array_values($selectedColumns)] : []
            ),
            'syncColumns' => true,
        ],
        'contractors' => [
            'permission' => 'reports.export|decisions.export',
            'label' => 'تصدير تقرير المتعاقدين (Excel)',
            'query' => array_merge(request()->query(), ['type' => 'contractors', 'format' => 'xlsx']),
            'syncMasked' => false,
        ],
        default => null,
    };
    $xlsxUrl = ($exportMeta && \App\Models\AppUser::canCurrent($exportMeta['permission']))
        ? route('reports.export', $exportMeta['query'])
        : null;
    $printQuery = request()->query();
    if ($activeTab === 'custom_builder') {
        unset($printQuery['masked']);
        if (! empty($selectedColumns)) {
            $printQuery['columns'] = array_values($selectedColumns);
        }
    }
    $printFullUrl = (in_array($activeTab, ['roster_19', 'custom_builder'], true) && !request()->boolean('print'))
        ? route('reports.index', array_merge($printQuery, ['print' => 1, 'autoprint' => 1]))
        : null;
@endphp

@section('subnav_actions')
    <x-subnav-toolbar :crud="false" class="print:hidden">
        <x-slot:extra>
            @if($activeTab === 'roster_19')
                <span data-result-count class="hidden sm:inline-flex h-[34px] min-w-[72px] px-2.5 items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                    {{ number_format(method_exists($rosterEmployees ?? null, 'total') ? (int) $rosterEmployees->total() : count($rosterEmployees ?? [])) }} نتيجة
                </span>
            @elseif($activeTab === 'custom_builder')
                <span data-result-count class="hidden sm:inline-flex h-[34px] min-w-[72px] px-2.5 items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                    {{ number_format((int) ($customTotalCount ?? count($customReportData ?? []))) }} نتيجة
                </span>
            @elseif($activeTab === 'contractors')
                <span data-result-count class="hidden sm:inline-flex h-[34px] min-w-[72px] px-2.5 items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600" aria-live="polite">
                    {{ number_format((int) ($summary['total'] ?? (isset($contracts) ? $contracts->count() : 0))) }} نتيجة
                </span>
            @endif
        </x-slot:extra>

        @if(in_array($activeTab, ['roster_19', 'custom_builder', 'contractors'], true))
            <x-slot:search>
                <form id="subnav-search-form"
                      method="GET"
                      action="{{ $activeTab === 'contractors' ? route('reports.contractors') : route('reports.index') }}"
                      class="m-0">
                    @if($activeTab === 'roster_19')
                        <input type="hidden" name="type" value="roster_19">
                        <input type="hidden" name="staff_type" value="{{ request('staff_type', '') }}">
                        <div class="relative w-full md:w-52">
                            <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                            <input type="text" name="search" value="{{ request('search') }}" data-search-on-enter
                                   placeholder="بحث بالاسم أو الرقم..."
                                   class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white rounded-md">
                        </div>
                    @elseif($activeTab === 'custom_builder')
                        <input type="hidden" name="type" value="custom_builder">
                        <input type="hidden" name="generated" value="1">
                        @foreach(['staff_type', 'gender', 'appointment_basis', 'faculty_id', 'department_id', 'rank_id', 'status_id', 'contract_status'] as $keepKey)
                            @if(request()->filled($keepKey) && request($keepKey) !== 'all')
                                <input type="hidden" name="{{ $keepKey }}" value="{{ request($keepKey) }}">
                            @endif
                        @endforeach
                        <div data-custom-search-columns>
                            @foreach(array_values($selectedColumns ?? []) as $sCol)
                                <input type="hidden" name="columns[]" value="{{ $sCol }}">
                            @endforeach
                        </div>
                        <div class="relative w-full md:w-52">
                            <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                            <input type="text" name="search" value="{{ request('search') }}" data-search-on-enter
                                   placeholder="بحث بالاسم أو الرقم..."
                                   class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white rounded-md">
                        </div>
                    @else
                        <input type="hidden" name="contract_status" value="{{ request('contract_status', 'all') }}">
                        <div class="relative w-full md:w-52">
                            <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                            <input type="text" name="search" value="{{ request('search') }}" data-search-on-enter
                                   placeholder="بحث بالاسم أو العقد..."
                                   class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white rounded-md">
                        </div>
                    @endif
                </form>
            </x-slot:search>
        @endif

        @if(in_array($activeTab, ['contractors', 'roster_19'], true))
            <x-slot:filter>
                @php
                    $subnavFilterKeys = $activeTab === 'contractors'
                        ? ['faculty_id', 'job_classification', 'contract_year', 'contract_status']
                        : ['faculty_id', 'department_id', 'rank_id', 'appointment_basis', 'status_id', 'contract_status', 'gender', 'staff_type'];
                    $subnavFilterCount = collect($subnavFilterKeys)
                        ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
                        ->count();
                @endphp
                <x-subnav-action data-excel-filter-toggle
                                 onclick="toggleExcelFilters(this)"
                                 aria-pressed="{{ $subnavFilterCount > 0 ? 'true' : 'false' }}"
                                 :variant="$subnavFilterCount > 0 ? 'primary-soft' : 'secondary'"
                                 :badge="$subnavFilterCount > 0 ? $subnavFilterCount : null"
                                 icon="fa-solid fa-filter"
                                 label="تصفية"
                                 title="إظهار أسهم التصفية في أعمدة الجدول" />
            </x-slot:filter>
        @endif

        <x-slot:actions>
            @if($xlsxUrl && $exportMeta)
                <x-subnav-action :href="$xlsxUrl"
                                 data-excel-export
                                 data-no-pjax
                                 data-export-label="{{ $exportMeta['label'] }}"
                                 :data-custom-export-sync="($exportMeta['syncColumns'] ?? false) ? '1' : null"
                                 icon="fa-solid fa-file-excel text-emerald-700"
                                 label="Excel"
                                 :title="$exportMeta['label']"
                                 :aria-label="$exportMeta['label']" />
            @endif
            <x-subnav-action variant="primary"
                             data-print-trigger
                             data-print-url="{{ $printFullUrl ?? '' }}"
                             onclick="if (window.uasTriggerPrint) { window.uasTriggerPrint(this); } else if (this.dataset.printUrl) { window.location.href = this.dataset.printUrl; } else { window.print(); }"
                             icon="fa-solid fa-print" label="طباعة" title="طباعة التقرير" aria-label="طباعة التقرير" />
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection
