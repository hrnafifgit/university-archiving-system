@php
    $nodeId = $node->organizational_unit_id;
    $nodeChildren = ($archiveUnitsByParent[$nodeId] ?? collect());

    $sumArchiveStaff = function ($u) use (&$sumArchiveStaff, $archiveUnitsByParent, $staffCountsByUnit): int {
        $total = (int) ($staffCountsByUnit[$u->organizational_unit_id] ?? 0);
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $total += $sumArchiveStaff($child);
        }
        return $total;
    };

    $sumArchiveDocs = function ($u) use (&$sumArchiveDocs, $archiveUnitsByParent, $docCountsByUnit): int {
        $total = (int) ($docCountsByUnit[$u->organizational_unit_id] ?? 0);
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $total += $sumArchiveDocs($child);
        }
        return $total;
    };

    $collectSearch = function ($u) use (&$collectSearch, $archiveUnitsByParent): string {
        $parts = [$u->unit_name_ar];
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $parts[] = $collectSearch($child);
        }
        return trim(implode(' ', $parts));
    };

    $directStaff = (int) ($staffCountsByUnit[$nodeId] ?? 0);
    $totalStaff = $sumArchiveStaff($node);
    $totalDocs = $sumArchiveDocs($node);
    $isTopBranch = ($depth ?? 2) <= 2;
@endphp

<li class="{{ $isTopBranch ? 'archive-unit-card' : 'archive-dept-card' }}"
    data-search-text="{{ $collectSearch($node) }}">

    @if($nodeChildren->isNotEmpty() || $isTopBranch)
        <div class="group flex items-center gap-2 px-2.5 py-1.5 rounded-md border border-transparent hover:bg-slate-50 transition-colors cursor-pointer select-none"
             onclick="toggleArchiveUnitNode(this.querySelector('.archive-toggle-btn'))">
            <button type="button"
                    onclick="event.stopPropagation(); toggleArchiveUnitNode(this)"
                    class="archive-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
            <i class="fa-solid {{ $isTopBranch ? 'fa-building-columns text-primary' : 'fa-folder text-amber-500' }} text-xs shrink-0"></i>
            <span class="{{ $isTopBranch ? 'font-bold text-slate-900' : 'font-semibold text-slate-800' }} truncate">{{ $node->unit_name_ar }}</span>
            <span class="text-slate-400 font-normal text-[11px] shrink-0">
                ({{ $nodeChildren->count() }} {{ $nodeChildren->count() === 1 ? 'فرع' : 'فروع' }} · {{ number_format($totalStaff) }} كادر · {{ number_format($totalDocs) }} وثيقة)
            </span>
        </div>

        <ul class="archive-children-list hidden border-r border-slate-200 mr-5 pr-2 mt-0.5 mb-1 space-y-0.5">
            @foreach($nodeChildren as $childNode)
                @include('archive.partials._folder_tree_node', [
                    'node'                 => $childNode,
                    'depth'                => ($depth ?? 2) + 1,
                    'archiveUnitsByParent' => $archiveUnitsByParent,
                    'staffCountsByUnit'    => $staffCountsByUnit,
                    'docCountsByUnit'      => $docCountsByUnit,
                ])
            @endforeach

            @if($nodeChildren->isEmpty() || $directStaff > 0)
                <li class="archive-dept-card">
                    <div class="group flex items-center gap-2 px-2 py-1.5 rounded-md hover:bg-slate-50 transition-colors cursor-pointer select-none"
                         onclick="toggleArchiveDeptEmployees(this.querySelector('.archive-dept-toggle-btn'), '{{ $nodeId }}')">
                        <button type="button"
                                onclick="event.stopPropagation(); toggleArchiveDeptEmployees(this, '{{ $nodeId }}')"
                                class="archive-dept-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
                        <i class="fa-regular fa-folder-open text-slate-500 text-xs shrink-0"></i>
                        <span class="font-semibold text-slate-700 truncate">كوادر {{ $node->unit_name_ar }}</span>
                        <span class="text-slate-400 font-normal text-[11px] shrink-0">({{ number_format($directStaff) }} كادر)</span>
                    </div>
                    <div class="archive-dept-employees hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-0.5"
                         data-unit-id="{{ $nodeId }}"
                         data-loaded="0"></div>
                </li>
            @endif
        </ul>
    @else
        <div class="group flex items-center gap-2 px-2 py-1.5 rounded-md hover:bg-slate-50 transition-colors cursor-pointer select-none"
             onclick="toggleArchiveDeptEmployees(this.querySelector('.archive-dept-toggle-btn'), '{{ $nodeId }}')">
            <button type="button"
                    onclick="event.stopPropagation(); toggleArchiveDeptEmployees(this, '{{ $nodeId }}')"
                    class="archive-dept-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
            <i class="fa-solid fa-folder text-amber-500 text-xs shrink-0"></i>
            <span class="font-semibold text-slate-800 truncate">{{ $node->unit_name_ar }}</span>
            <span class="text-slate-400 font-normal text-[11px] shrink-0">
                ({{ number_format($totalStaff) }} كادر · {{ number_format($totalDocs) }} وثيقة)
            </span>
        </div>

        <div class="archive-dept-employees hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-0.5"
             data-unit-id="{{ $nodeId }}"
             data-loaded="0"></div>
    @endif
</li>
