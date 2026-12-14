@php
    $activeUnitId = (string) request('unit_id', '');
    $allUnitsUrl = route('archive.index', request()->except(['unit_id', 'page', 'view']));

    $sumArchiveDocs = function ($u) use (&$sumArchiveDocs, $archiveUnitsByParent, $docCountsByUnit): int {
        $total = (int) ($docCountsByUnit[$u->organizational_unit_id] ?? 0);
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $total += $sumArchiveDocs($child);
        }
        return $total;
    };

    $activeRootId = '';
    if ($activeUnitId !== '') {
        $findRootForUnit = function ($node, string $targetId) use (&$findRootForUnit, $archiveUnitsByParent): bool {
            if ((string) $node->organizational_unit_id === $targetId) {
                return true;
            }
            foreach ($archiveUnitsByParent[$node->organizational_unit_id] ?? [] as $child) {
                if ($findRootForUnit($child, $targetId)) {
                    return true;
                }
            }
            return false;
        };
        foreach ($faculties as $fac) {
            if ($findRootForUnit($fac, $activeUnitId)) {
                $activeRootId = (string) $fac->organizational_unit_id;
                break;
            }
        }
    }
@endphp
<aside id="archive-folder-explorer"
       data-summary-url="{{ route('archive.summary') }}"
       data-index-url="{{ route('archive.index') }}"
       data-active-root-id="{{ $activeRootId }}"
       class="hidden lg:flex w-full lg:w-64 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-2 lg:h-full flex-col select-none">

    {{-- قائمة الكمبيوتر الجانبية: الوحدات الرئيسية فقط (مطابقة لقائمة واجهة الهيكل #md-sidebar-list) --}}
    <div id="archive-tree-list" class="flex flex-col gap-0.5 flex-1 overflow-y-auto no-scrollbar">
        <a href="{{ $allUnitsUrl }}"
           data-archive-all-units
           data-archive-unit-id=""
           data-archive-root-id=""
           data-archive-unit-name="الأرشيف"
           data-archive-unit-row
           data-unit-id=""
           class="w-full shrink-0 whitespace-nowrap text-right px-2.5 py-1.5 rounded-md text-xs font-semibold flex items-center justify-between gap-2 transition-colors {{ $activeUnitId === '' ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
            <span class="flex flex-1 items-center gap-2 min-w-0">
                <i class="fa-solid fa-layer-group text-compact w-4 text-center shrink-0 opacity-80"></i>
                <span class="flex-1 min-w-0 truncate text-right">كافة الجهات</span>
            </span>
            <span class="archive-unit-count w-8 px-1.5 py-0.5 rounded text-2xs font-mono text-center shrink-0 {{ $activeUnitId === '' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                {{ number_format($totalDocsCount) }}
            </span>
        </a>

        @forelse($faculties as $fac)
            @php
                $facId = (string) $fac->organizational_unit_id;
                $facDocs = $sumArchiveDocs($fac);
                $facActive = ($activeRootId === $facId);
                $facUrl = route('archive.index', array_merge(request()->except(['unit_id', 'page']), ['unit_id' => $facId]));
            @endphp
            <a href="{{ $facUrl }}"
               data-archive-unit-link
               data-archive-unit-row
               data-archive-unit-id="{{ $facId }}"
               data-archive-root-id="{{ $facId }}"
               data-unit-id="{{ $facId }}"
               data-archive-unit-name="{{ $fac->unit_name_ar }}"
               class="w-full shrink-0 whitespace-nowrap text-right px-2.5 py-1.5 rounded-md text-xs font-semibold flex items-center justify-between gap-2 transition-colors {{ $facActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}"
               title="{{ $fac->unit_name_ar }}">
                <span class="flex flex-1 items-center gap-2 min-w-0">
                    <i class="fa-solid fa-building-columns text-compact w-4 text-center shrink-0 opacity-80"></i>
                    <span class="flex-1 min-w-0 truncate text-right">{{ $fac->unit_name_ar }}</span>
                </span>
                <span class="archive-unit-count w-8 px-1.5 py-0.5 rounded text-2xs font-mono text-center shrink-0 {{ $facActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ number_format($facDocs) }}
                </span>
            </a>
        @empty
            <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
        @endforelse
    </div>
</aside>
