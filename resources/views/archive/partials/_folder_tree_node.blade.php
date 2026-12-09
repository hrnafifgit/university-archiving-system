@php
    $nodeId = $node->organizational_unit_id;
    $nodeChildren = ($archiveUnitsByParent[$nodeId] ?? collect());
    $activeUnitId = (string) request('unit_id', '');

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

    $hasActiveDescendant = function ($u) use (&$hasActiveDescendant, $archiveUnitsByParent, $activeUnitId): bool {
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            if ((string) $child->organizational_unit_id === $activeUnitId || $hasActiveDescendant($child)) {
                return true;
            }
        }
        return false;
    };

    $directStaff = (int) ($staffCountsByUnit[$nodeId] ?? 0);
    $totalStaff = $sumArchiveStaff($node);
    $totalDocs = $sumArchiveDocs($node);
    $hasChildren = $nodeChildren->isNotEmpty();
    $isSelected = $activeUnitId === (string) $nodeId;
    $isExpanded = $hasChildren && ($isSelected || $hasActiveDescendant($node));
    $nodeUrl = route('archive.index', array_merge(request()->except(['unit_id', 'page']), ['unit_id' => $nodeId]));
    $isTopBranch = ($depth ?? 2) <= 2;
@endphp

<li class="archive-tree-item {{ $isTopBranch ? 'archive-unit-card' : 'archive-dept-card' }}"
    data-unit-id="{{ $nodeId }}"
    data-search-text="{{ $collectSearch($node) }}">

    @if($nodeChildren->isNotEmpty() || $isTopBranch)
        <div data-archive-unit-row data-unit-id="{{ $nodeId }}" class="group flex items-center gap-2 px-2.5 py-1.5 rounded-md border transition-colors select-none {{ $isSelected ? 'bg-primary/10 text-primary border-primary/20 font-bold' : 'border-transparent hover:bg-slate-50' }}">
            <x-button type="button"
                    variant="plain"
                    size="none"
                    onclick="toggleArchiveUnitNode(this)"
                    class="archive-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-compact font-mono leading-none shrink-0 rounded-sm">{{ $isExpanded ? '−' : '+' }}</x-button>
            <a href="{{ $nodeUrl }}" data-archive-unit-link data-archive-unit-target="unit" data-archive-unit-id="{{ $nodeId }}" data-archive-unit-name="{{ $node->unit_name_ar }}" class="min-w-0 flex-1 flex items-center justify-between gap-2 text-xs" title="{{ $node->unit_name_ar }}">
                <span class="flex items-center gap-2 min-w-0">
                    <i class="fa-solid {{ $isTopBranch ? 'fa-building-columns text-primary' : 'fa-folder text-amber-500' }} text-xs shrink-0"></i>
                    <span class="{{ $isTopBranch ? 'font-bold text-slate-900' : 'font-semibold text-slate-800' }} truncate">{{ $node->unit_name_ar }}</span>
                </span>
                <span class="text-slate-500 font-normal text-compact shrink-0"
                      title="{{ $nodeChildren->count() }} فروع · {{ number_format($totalStaff) }} كادر · {{ number_format($totalDocs) }} وثيقة">
                    {{ number_format($totalDocs) }}
                </span>
            </a>
        </div>

        <ul class="archive-children-list {{ $isExpanded ? '' : 'hidden' }} border-r border-slate-200 mr-5 pr-2 mt-0.5 mb-1 space-y-0.5">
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
                    <div data-archive-unit-row data-unit-id="{{ $nodeId }}" class="group flex items-center gap-2 px-2 py-1.5 rounded-md hover:bg-slate-50 transition-colors select-none">
                        <x-button type="button"
                                variant="plain"
                                size="none"
                                onclick="toggleArchiveDeptEmployees(this, '{{ $nodeId }}')"
                                class="archive-dept-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-compact font-mono leading-none shrink-0 rounded-sm">+</x-button>
                        <i class="fa-regular fa-folder-open text-slate-500 text-xs shrink-0"></i>
                        <a href="{{ $nodeUrl }}" data-archive-unit-link data-archive-unit-target="employees" data-archive-unit-id="{{ $nodeId }}" data-archive-unit-name="{{ $node->unit_name_ar }}" class="min-w-0 flex-1 font-semibold text-slate-700 truncate" title="كوادر {{ $node->unit_name_ar }}">كوادر {{ $node->unit_name_ar }}</a>
                        <span class="text-slate-400 font-normal text-compact shrink-0">({{ number_format($directStaff) }} كادر)</span>
                    </div>
                    <div class="archive-dept-employees hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-0.5"
                         data-unit-id="{{ $nodeId }}"
                         data-loaded="0"></div>
                </li>
            @endif
        </ul>
    @else
        <div data-archive-unit-row data-unit-id="{{ $nodeId }}" class="group flex items-center gap-2 px-2 py-1.5 rounded-md border transition-colors select-none {{ $isSelected ? 'bg-primary/10 border-primary/20' : 'border-transparent hover:bg-slate-50' }}">
            <x-button type="button"
                    variant="plain"
                    size="none"
                    onclick="toggleArchiveDeptEmployees(this, '{{ $nodeId }}')"
                    class="archive-dept-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-compact font-mono leading-none shrink-0 rounded-sm">+</x-button>
            <a href="{{ $nodeUrl }}" data-archive-unit-link data-archive-unit-target="unit" data-archive-unit-id="{{ $nodeId }}" data-archive-unit-name="{{ $node->unit_name_ar }}" class="min-w-0 flex-1 flex items-center gap-2 text-xs" title="{{ $node->unit_name_ar }}">
                <i class="fa-solid fa-folder text-amber-500 text-xs shrink-0"></i>
                <span class="font-semibold text-slate-800 truncate">{{ $node->unit_name_ar }}</span>
            </a>
            <span class="text-slate-500 font-normal text-compact shrink-0"
                  title="{{ number_format($totalStaff) }} كادر · {{ number_format($totalDocs) }} وثيقة">
                {{ number_format($totalDocs) }}
            </span>
        </div>

        <div class="archive-dept-employees hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-0.5"
             data-unit-id="{{ $nodeId }}"
             data-loaded="0"></div>
    @endif
</li>
