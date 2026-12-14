@php
    $nodeId = $node->organizational_unit_id;
    $nodeChildren = ($archiveUnitsByParent[$nodeId] ?? collect());
    $activeUnitId = (string) request('unit_id', '');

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

    $totalDocs = $sumArchiveDocs($node);
    $hasChildren = $nodeChildren->isNotEmpty();
    $isSelected = $activeUnitId === (string) $nodeId;
    $isExpanded = $hasChildren && ($isSelected || $hasActiveDescendant($node));
    $nodeUrl = route('archive.index', array_merge(request()->except(['unit_id', 'page']), ['unit_id' => $nodeId]));
    $isTopBranch = ($depth ?? 2) <= 2;
    $indentPrefix = str_repeat('— ', max(0, ($depth ?? 2) - 2));
@endphp

@if(!empty($renderAsSelectOption))
    <option value="{{ $nodeId }}" data-unit-name="{{ $node->unit_name_ar }}" {{ $isSelected ? 'selected' : '' }}>
        {{ $indentPrefix }}{{ $node->unit_name_ar }} ({{ number_format($totalDocs) }})
    </option>
    @foreach($nodeChildren as $childNode)
        @include('archive.partials._folder_tree_node', [
            'node'                 => $childNode,
            'depth'                => ($depth ?? 2) + 1,
            'renderAsSelectOption' => true,
            'archiveUnitsByParent' => $archiveUnitsByParent,
            'staffCountsByUnit'    => $staffCountsByUnit,
            'docCountsByUnit'      => $docCountsByUnit,
        ])
    @endforeach
@else
    <li class="archive-tree-item"
        data-unit-id="{{ $nodeId }}"
        data-search-text="{{ $collectSearch($node) }}">
        <div data-archive-unit-row
             data-unit-id="{{ $nodeId }}"
             class="w-full shrink-0 rounded-md px-2 py-1.5 text-xs font-semibold flex items-center justify-between gap-1.5 transition-colors select-none {{ $isSelected ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
            @if($hasChildren)
                <button type="button"
                        onclick="event.stopPropagation(); toggleArchiveUnitNode(this)"
                        class="archive-toggle-btn w-4 h-4 rounded-sm border text-compact font-mono leading-none shrink-0 flex items-center justify-center cursor-pointer {{ $isSelected ? 'border-white/40 bg-white/10 text-white' : 'border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary' }}">{{ $isExpanded ? '−' : '+' }}</button>
            @else
                <i class="fa-solid {{ $isTopBranch ? 'fa-building-columns' : 'fa-folder' }} text-compact w-4 text-center shrink-0 opacity-80"></i>
            @endif
            <a href="{{ $nodeUrl }}"
               data-archive-unit-link
               data-archive-unit-target="unit"
               data-archive-unit-id="{{ $nodeId }}"
               data-archive-unit-name="{{ $node->unit_name_ar }}"
               class="flex-1 min-w-0 flex items-center justify-between gap-2 text-right"
               title="{{ $node->unit_name_ar }}">
                <span class="flex-1 min-w-0 truncate">{{ $node->unit_name_ar }}</span>
                <span class="archive-unit-count w-9 px-1.5 py-0.5 rounded text-2xs font-mono text-center shrink-0 {{ $isSelected ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ number_format($totalDocs) }}
                </span>
            </a>
        </div>

        @if($hasChildren)
            <ul class="archive-children-list {{ $isExpanded ? '' : 'hidden' }} border-r border-slate-200 mr-3 pr-2 py-0.5 space-y-0.5">
                @foreach($nodeChildren as $childNode)
                    @include('archive.partials._folder_tree_node', [
                        'node'                 => $childNode,
                        'depth'                => ($depth ?? 2) + 1,
                        'archiveUnitsByParent' => $archiveUnitsByParent,
                        'staffCountsByUnit'    => $staffCountsByUnit,
                        'docCountsByUnit'      => $docCountsByUnit,
                    ])
                @endforeach
            </ul>
        @endif
    </li>
@endif
