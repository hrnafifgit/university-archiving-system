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

    $nodeCompletion = ($unitCompletion ?? [])[(string) $nodeId] ?? null;
    $nodeCompletionTone = $nodeCompletion === null ? '' : ($nodeCompletion['pct'] >= 80 ? 'arx-tone-ok' : ($nodeCompletion['pct'] >= 50 ? 'arx-tone-mid' : 'arx-tone-low'));
    $totalDocs = $sumArchiveDocs($node);
    $hasChildren = $nodeChildren->isNotEmpty();
    $isSelected = $activeUnitId === (string) $nodeId;
    $isTopBranch = ($depth ?? 2) <= 2;
    $isExpanded = $hasChildren && ($isSelected || $hasActiveDescendant($node));
    $nodeUrl = route('archive.index', array_merge(request()->except(['unit_id', 'page']), ['unit_id' => $nodeId]));
    $indentPrefix = str_repeat('— ', max(0, ($depth ?? 2) - 2));
    $unitTypeCode = strtolower((string) ($node->unit_type ?? ''));
    $unitIcon = match ($unitTypeCode) {
        'faculty', 'college', 'center', 'institute', 'administration' => 'fa-building-columns',
        'department' => 'fa-sitemap',
        'office', 'unit', 'other' => 'fa-building',
        default => $isTopBranch ? 'fa-building-columns' : 'fa-sitemap',
    };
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
    <li class="archive-tree-item {{ $isTopBranch ? 'archive-root-branch' : '' }} {{ !$hasChildren ? 'archive-dept-card' : '' }}"
        data-unit-id="{{ $nodeId }}"
        @if($isTopBranch) data-root-branch-id="{{ $nodeId }}" @endif
        data-search-text="{{ $collectSearch($node) }}">
        <div data-archive-center-row
             data-unit-id="{{ $nodeId }}"
             class="group flex flex-wrap lg:flex-nowrap items-center gap-x-2 gap-y-1 px-2 lg:px-2.5 py-2.5 lg:py-1.5 rounded-lg lg:rounded-md border transition-colors cursor-pointer select-none {{ $isSelected ? 'bg-primary/10 border-primary/30 text-primary' : 'border-transparent hover:bg-slate-50 text-slate-800' }}">
            @if($hasChildren)
                <button type="button"
                        onclick="event.stopPropagation(); toggleArchiveUnitNode(this)"
                        class="archive-toggle-btn w-5 h-5 lg:w-4 lg:h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-compact font-mono leading-none shrink-0 rounded-md flex items-center justify-center cursor-pointer transition-colors">{{ $isExpanded ? '−' : '+' }}</button>
            @else
                <button type="button"
                        onclick="event.stopPropagation(); toggleArchiveDeptEmployees(this, '{{ $nodeId }}')"
                        class="archive-dept-toggle-btn w-5 h-5 lg:w-4 lg:h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-compact font-mono leading-none shrink-0 rounded-md flex items-center justify-center cursor-pointer transition-colors"
                        title="عرض ملفات الكوادر">+</button>
            @endif

            <i class="fa-solid {{ $unitIcon }} {{ $isTopBranch ? 'text-primary' : 'text-amber-500' }} text-xs shrink-0"></i>

            <a href="{{ $nodeUrl }}"
               data-archive-unit-link
               data-archive-unit-target="unit"
               data-archive-unit-id="{{ $nodeId }}"
               data-archive-root-id="{{ $rootId ?? $nodeId }}"
               data-archive-unit-name="{{ $node->unit_name_ar }}"
               class="flex-1 min-w-0 flex flex-wrap lg:flex-nowrap items-center gap-x-2 gap-y-0.5 text-right"
               title="{{ $node->unit_name_ar }}">
                <span class="{{ $isTopBranch ? 'font-bold text-slate-900' : 'font-semibold text-slate-800' }} min-w-0 flex-1 lg:flex-initial leading-snug line-clamp-2 lg:line-clamp-none lg:truncate">{{ $node->unit_name_ar }}</span>
                <span class="w-full lg:w-auto text-slate-400 font-normal text-compact shrink-0">
                    @if($hasChildren)
                        ({{ $nodeChildren->count() }} {{ $nodeChildren->count() === 1 ? 'فرع' : 'فروع' }} · {{ number_format($totalDocs) }} وثيقة)
                    @else
                        ({{ number_format($totalDocs) }} وثيقة)
                    @endif
                </span>
            </a>

            @if($nodeCompletion !== null)
                <span class="arx-unit-pct" title="اكتمال الأرشيف لـ {{ number_format($nodeCompletion['employees']) }} كادر">
                    <span class="arx-meter arx-sm {{ $nodeCompletionTone }}"><i style="width: {{ $nodeCompletion['pct'] }}%"></i></span>
                    {{ $nodeCompletion['pct'] }}%
                </span>
            @endif

            <button type="button"
                    data-archive-mobile-stats-btn
                    data-unit-id="{{ $nodeId }}"
                    data-unit-name="{{ $node->unit_name_ar }}"
                    class="lg:hidden shrink-0 w-7 h-7 rounded-md bg-slate-100 hover:bg-primary/10 text-slate-600 hover:text-primary border border-slate-200 inline-flex items-center justify-center cursor-pointer"
                    title="إحصائيات الوحدة"
                    aria-label="إحصائيات الوحدة">
                <i class="fa-solid fa-chart-pie text-xs"></i>
            </button>
        </div>

        @if($hasChildren)
            <ul class="archive-children-list {{ $isExpanded ? '' : 'hidden' }} border-r border-slate-200 mr-2 pr-2 lg:mr-5 lg:pr-2.5 py-0.5 space-y-1 lg:space-y-0.5">
                @foreach($nodeChildren as $childNode)
                    @include('archive.partials._folder_tree_node', [
                        'node'                 => $childNode,
                        'depth'                => ($depth ?? 2) + 1,
                        'rootId'               => $rootId ?? $nodeId,
                        'archiveUnitsByParent' => $archiveUnitsByParent,
                        'staffCountsByUnit'    => $staffCountsByUnit,
                        'docCountsByUnit'      => $docCountsByUnit,
                    ])
                @endforeach
            </ul>
        @else
            <div class="archive-dept-employees hidden border-r border-slate-200 mr-2 pr-2 lg:mr-5 lg:pr-2.5 py-1 space-y-1"
                 data-unit-id="{{ $nodeId }}"
                 data-loaded="0"></div>
        @endif
    </li>
@endif
