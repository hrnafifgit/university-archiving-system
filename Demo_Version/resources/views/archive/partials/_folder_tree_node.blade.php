@php
    $nodeId = (string) $node->organizational_unit_id;
    $nodeChildren = ($archiveUnitsByParent[$nodeId] ?? collect());
    $hasChildren = $nodeChildren->isNotEmpty();
    $isSelected = ($activeUnitId ?? '') === $nodeId;

    $sumArchiveDocs = function ($u) use (&$sumArchiveDocs, $archiveUnitsByParent, $docCountsByUnit): int {
        $total = (int) ($docCountsByUnit[$u->organizational_unit_id] ?? 0);
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $total += $sumArchiveDocs($child);
        }
        return $total;
    };

    $hasActiveDescendant = function ($u) use (&$hasActiveDescendant, $archiveUnitsByParent, $activeUnitId): bool {
        if (($activeUnitId ?? '') === '') return false;
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            if ((string) $child->organizational_unit_id === (string) $activeUnitId || $hasActiveDescendant($child)) {
                return true;
            }
        }
        return false;
    };

    $collectSearch = function ($u) use (&$collectSearch, $archiveUnitsByParent): string {
        $parts = [$u->unit_name_ar];
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $parts[] = $collectSearch($child);
        }
        return trim(implode(' ', $parts));
    };

    $totalDocs = $sumArchiveDocs($node);
    $isExpanded = $hasChildren && $hasActiveDescendant($node);
    $nodeUrl = route('archive.index', array_merge(request()->except(['unit_id', 'page']), ['unit_id' => $nodeId]));
@endphp

<li class="archive-tree-item" data-search-text="{{ $collectSearch($node) }}">
    <div class="group flex items-center gap-1.5 px-2 py-1.5 rounded-lg border transition-colors {{ $isSelected ? 'bg-primary/10 text-primary border-primary/20 font-bold' : 'border-transparent text-slate-700 hover:bg-slate-50/90 hover:border-slate-200/70' }}">
        @if($hasChildren)
            <button type="button"
                    onclick="toggleArchiveTreeNode(this, event)"
                    class="archive-chevron w-5 h-5 flex items-center justify-center text-slate-400 hover:text-primary rounded shrink-0 cursor-pointer transition"
                    title="توسيع / طي">
                <i class="fa-solid fa-chevron-left text-[10px] transition-transform duration-150 {{ $isExpanded ? '-rotate-90 text-primary' : '' }}"></i>
            </button>
        @else
            <span class="w-5 h-5 shrink-0"></span>
        @endif

        <a href="{{ $nodeUrl }}"
           class="flex-1 min-w-0 flex items-center justify-between gap-2 py-0.5 text-xs">
            <span class="flex items-center gap-2 min-w-0">
                <i class="fa-solid {{ ($depth ?? 1) === 1 ? 'fa-building-columns' : 'fa-building' }} text-xs shrink-0 {{ $isSelected ? 'text-primary' : 'text-slate-400 group-hover:text-primary/80' }}"></i>
                <span class="truncate {{ ($depth ?? 1) === 1 ? 'font-bold' : 'font-medium' }}" title="{{ $node->unit_name_ar }}">{{ $node->unit_name_ar }}</span>
            </span>
            @if($totalDocs > 0)
                <span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-mono shrink-0 {{ $isSelected ? 'bg-primary text-white' : 'bg-emerald-50 text-emerald-700' }}">
                    {{ number_format($totalDocs) }}
                </span>
            @else
                <span class="text-[10.5px] font-mono text-slate-300 shrink-0 px-1">0</span>
            @endif
        </a>
    </div>

    @if($hasChildren)
        <ul class="archive-children-list {{ $isExpanded ? '' : 'hidden' }} mr-4 pr-1.5 mt-0.5 space-y-0.5">
            @foreach($nodeChildren as $childNode)
                @include('archive.partials._folder_tree_node', [
                    'node'                 => $childNode,
                    'depth'                => ($depth ?? 1) + 1,
                    'archiveUnitsByParent' => $archiveUnitsByParent,
                    'docCountsByUnit'      => $docCountsByUnit,
                    'activeUnitId'         => $activeUnitId,
                ])
            @endforeach
        </ul>
    @endif
</li>
