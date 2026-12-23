@php
    $uId = (string) $node['id'];
    $children = ($childrenByParent[$uId] ?? collect());
    $hasChildren = $children->isNotEmpty();
    $isSelected = $selectedId !== '' && $selectedId === $uId;
    $typeKey = strtolower((string) ($node['unit_type'] ?? ''));
    $isTop = (bool) ($node['is_top_branch'] ?? false) || $level === 1;
    $iconClass = match (true) {
        $isTop || in_array($typeKey, ['university', 'faculty', 'college', 'center', 'institute', 'administration'], true) => 'fa-building-columns text-primary',
        $typeKey === 'department' => 'fa-sitemap text-amber-600',
        $hasChildren => 'fa-folder-tree text-slate-500',
        default => 'fa-building text-slate-400',
    };
    $pathLabel = (string) ($node['full_path'] ?: $node['name']);
    $typeName = (string) ($node['unit_type_name_ar'] ?? '');
    $searchText = mb_strtolower(trim($node['name'].' '.$typeName.' '.$pathLabel));
@endphp

<li data-unit-tree-item
    data-unit-id="{{ $uId }}"
    data-level="{{ $level }}"
    data-search-text="{{ $searchText }}">
    <div data-unit-tree-option
         role="treeitem"
         aria-selected="{{ $isSelected ? 'true' : 'false' }}"
         data-unit-id="{{ $uId }}"
         data-unit-name="{{ $node['name'] }}"
         data-unit-path="{{ $pathLabel }}"
         data-unit-type="{{ $typeName }}"
         @class([
             'flex items-center gap-1.5 px-2 py-1.5 rounded-lg border transition cursor-pointer select-none',
             'bg-primary/10 border-primary/30 text-primary font-bold' => $isSelected,
             'border-transparent hover:bg-slate-50 text-slate-800' => ! $isSelected,
         ])>
        @if($hasChildren)
            <button type="button"
                    data-unit-tree-toggle
                    aria-label="طي أو توسيع الفروع"
                    class="w-5 h-5 rounded border border-slate-300 bg-white text-slate-600 hover:border-primary hover:text-primary font-mono text-xs leading-none shrink-0 flex items-center justify-center cursor-pointer">{{ $level === 1 ? '−' : '+' }}</button>
        @else
            <span class="w-5 h-5 shrink-0 inline-flex items-center justify-center text-slate-300 text-xs">•</span>
        @endif

        <i class="fa-solid {{ $iconClass }} text-[11px] shrink-0" aria-hidden="true"></i>

        <span class="min-w-0 flex-1 truncate {{ $hasChildren ? 'font-bold' : 'font-semibold' }}" title="{{ $pathLabel }}">
            {{ $node['name'] }}
        </span>

        @if($typeName !== '')
            <span class="hidden sm:inline-flex text-2xs px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 shrink-0 whitespace-nowrap">{{ $typeName }}</span>
        @endif

        <i data-unit-tree-check class="fa-solid fa-circle-check text-primary text-xs shrink-0 {{ $isSelected ? '' : 'hidden' }}" aria-hidden="true"></i>
    </div>

    @if($hasChildren)
        <ul data-unit-tree-children class="{{ $level === 1 ? '' : 'hidden' }} border-r border-slate-200 mr-2.5 pr-2 py-0.5 space-y-0.5">
            @foreach($children as $child)
                @include('components.unit-tree-dropdown-node', [
                    'node' => $child,
                    'childrenByParent' => $childrenByParent,
                    'selectedId' => $selectedId,
                    'level' => $level + 1,
                ])
            @endforeach
        </ul>
    @endif
</li>
