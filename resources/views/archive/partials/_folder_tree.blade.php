@php
    $activeUnitId = (string) request('unit_id', '');
    $allUnitsUrl = route('archive.index', request()->except(['unit_id', 'page', 'view']));
@endphp
<aside id="archive-folder-explorer"
       data-summary-url="{{ route('archive.summary') }}"
       data-index-url="{{ route('archive.index') }}"
       class="w-full lg:w-60 xl:w-64 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-2 lg:h-full flex flex-col select-none">

    {{-- شريط الهاتف: قائمة منسدلة واحدة مطابقة لواجهة الهيكل + زر الإحصائيات --}}
    <div class="lg:hidden flex items-center gap-2">
        <label for="archive-mobile-unit-select" class="text-xs font-bold text-slate-600 shrink-0">الجهة:</label>
        <select id="archive-mobile-unit-select"
                onchange="navigateArchiveUnitFromSelect(this)"
                class="flex-1 min-w-0 bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
            <option value="" data-unit-name="الأرشيف" {{ $activeUnitId === '' ? 'selected' : '' }}>
                كافة الجهات ({{ number_format($totalDocsCount) }})
            </option>
            @foreach($faculties as $fac)
                @include('archive.partials._folder_tree_node', [
                    'node'                 => $fac,
                    'depth'                => 2,
                    'renderAsSelectOption' => true,
                    'archiveUnitsByParent' => $archiveUnitsByParent ?? collect(),
                    'staffCountsByUnit'    => $staffCountsByUnit,
                    'docCountsByUnit'      => $docCountsByUnit,
                ])
            @endforeach
        </select>
        <button type="button"
                id="archive-mobile-stats-btn"
                onclick="toggleArchiveMobileStats()"
                class="px-2.5 py-1.5 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-xs font-bold inline-flex items-center gap-1 shrink-0 cursor-pointer"
                title="الإحصائيات">
            <i class="fa-solid fa-chart-pie text-primary"></i>
            <span>إحصائيات</span>
        </button>
    </div>

    {{-- قائمة الكمبيوتر الجانبية: مطابقة تماماً لقائمة واجهة الهيكل (#md-sidebar-list) --}}
    <div id="archive-tree-list" class="hidden lg:flex flex-col gap-0.5 flex-1 overflow-y-auto no-scrollbar">
        <a href="{{ $allUnitsUrl }}"
           data-archive-all-units
           data-archive-unit-id=""
           data-archive-unit-name="الأرشيف"
           data-archive-unit-row
           data-unit-id=""
           class="w-full shrink-0 whitespace-nowrap text-right px-2.5 py-1.5 rounded-md text-xs font-semibold flex items-center justify-between gap-2 transition-colors {{ $activeUnitId === '' ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
            <span class="flex flex-1 items-center gap-2 min-w-0">
                <i class="fa-solid fa-layer-group text-compact w-4 text-center shrink-0 opacity-80"></i>
                <span class="flex-1 min-w-0 truncate text-right">كافة الجهات</span>
            </span>
            <span class="archive-unit-count w-9 px-1.5 py-0.5 rounded text-2xs font-mono text-center shrink-0 {{ $activeUnitId === '' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                {{ number_format($totalDocsCount) }}
            </span>
        </a>

        @if($faculties->count() > 0)
            <ul class="space-y-0.5 mt-0.5">
                @foreach($faculties as $fac)
                    @include('archive.partials._folder_tree_node', [
                        'node'                 => $fac,
                        'depth'                => 2,
                        'archiveUnitsByParent' => $archiveUnitsByParent ?? collect(),
                        'staffCountsByUnit'    => $staffCountsByUnit,
                        'docCountsByUnit'      => $docCountsByUnit,
                    ])
                @endforeach
            </ul>
        @else
            <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
        @endif
    </div>
</aside>
