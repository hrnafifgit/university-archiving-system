@php
    $uId = (string) $node->organizational_unit_id;
    $children = ($unitsByParent[$uId] ?? collect());
    $hasChildren = $children->isNotEmpty();
    $nodeDepth = (int) ($depth ?? 1);
    $isRoot = $node->isRootUniversity() || $nodeDepth === 1;
    $unitScopeLevel = $node->effectiveScopeLevel();
    $unitTypeKey = strtolower((string) $node->unit_type);
    $unitIcon = match (true) {
        $isRoot => 'fa-building-columns text-primary',
        in_array($unitTypeKey, ['faculty', 'college', 'center', 'institute', 'administration'], true) => 'fa-building-columns text-primary',
        $unitTypeKey === 'department' => 'fa-sitemap text-amber-500',
        default => 'fa-building text-slate-500',
    };
    $isSelected = ! empty($selectedUnitId) && (string) $selectedUnitId === $uId;
    $searchText = mb_strtolower(trim($node->unit_name_ar.' '.$node->unit_type_name));
    $pathLabel = ! empty($parentPath) ? ($parentPath.' › '.$node->unit_name_ar) : $node->unit_name_ar;
@endphp

<li class="users-tree-item"
    data-unit-id="{{ $uId }}"
    data-parent-id="{{ (string) ($node->parent_unit_id ?? '') }}"
    data-search-text="{{ $searchText }}"
    data-tree-depth="{{ $nodeDepth }}">
    <div class="users-tree-row flex items-center gap-2 px-2 py-1.5 rounded-md border transition cursor-pointer select-none text-xs {{ $isSelected ? 'bg-primary/10 border-primary/35 text-primary' : 'border-transparent hover:bg-slate-50 text-slate-700' }}"
         data-users-unit-row="{{ $uId }}"
         data-prefix="{{ $prefix }}"
         data-unit-id="{{ $uId }}"
         data-unit-name="{{ $node->unit_name_ar }}"
         data-unit-type="{{ $node->unit_type_name }}"
         data-unit-path="{{ $pathLabel }}"
         data-scope-level="{{ $unitScopeLevel }}"
         data-is-root="{{ $isRoot ? '1' : '0' }}"
         onclick="selectUsersUnitNode('{{ $prefix }}', this, true)">
        @if($hasChildren)
            <button type="button"
                    aria-label="طي أو توسيع الفروع"
                    onclick="event.stopPropagation(); toggleUsersUnitBranch(this)"
                    class="users-tree-toggle w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-2xs font-mono leading-none shrink-0 rounded-sm flex items-center justify-center cursor-pointer">{{ $isRoot ? '−' : '+' }}</button>
        @else
            <span class="w-4 h-4 shrink-0 inline-flex items-center justify-center text-slate-300 text-2xs">•</span>
        @endif

        <i class="fa-solid {{ $unitIcon }} text-xs shrink-0 opacity-85" aria-hidden="true"></i>

        <span class="min-w-0 flex-1 truncate {{ $isRoot ? 'font-bold' : 'font-semibold' }}" title="{{ $node->unit_name_ar }}">
            {{ $node->unit_name_ar }}
        </span>

        <span class="text-2xs px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 shrink-0 whitespace-nowrap">{{ $node->unit_type_name }}</span>

        @if($hasChildren)
            <span class="text-2xs text-slate-400 font-normal shrink-0 whitespace-nowrap tabular-nums">({{ $children->count() }})</span>
        @endif

        <span class="users-tree-check shrink-0 leading-none {{ $isSelected ? '' : 'hidden' }}" aria-hidden="true">
            <i class="fa-solid fa-circle-check text-primary text-xs"></i>
        </span>
    </div>

    @if($hasChildren)
        <ul class="users-tree-children {{ $isRoot ? '' : 'hidden' }} border-r border-slate-200 mr-3.5 pr-2 py-0.5 space-y-0.5">
            @foreach($children as $child)
                @include('users.partials._unit_tree_picker_node', [
                    'node' => $child,
                    'unitsByParent' => $unitsByParent,
                    'prefix' => $prefix,
                    'depth' => $nodeDepth + 1,
                    'selectedUnitId' => $selectedUnitId ?? '',
                    'parentPath' => $pathLabel,
                ])
            @endforeach
        </ul>
    @endif
</li>
