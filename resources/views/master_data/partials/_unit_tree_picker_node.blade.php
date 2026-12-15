@php
    $uId = (string) $node->organizational_unit_id;
    $children = $orgUnitsByParent[$uId] ?? collect();
    $hasChildren = $children->isNotEmpty();
    $isRoot = ($depth ?? 1) === 1;
    $displayLabel = $isRoot ? ($node->unit_name_ar . ' (الجذر)') : $node->unit_name_ar;
@endphp
<li class="unit-picker-item" data-unit-id="{{ $uId }}">
    <div class="flex items-center gap-1.5 px-2 py-1.5 rounded-md hover:bg-white transition cursor-pointer select-none text-xs"
         data-unit-picker-row="{{ $uId }}"
         onclick="selectUnitTreePickerNode(this, '{{ $uId }}', @js($displayLabel))">
        @if($hasChildren)
            <button type="button"
                    onclick="event.stopPropagation(); toggleUnitTreePickerBranch(this)"
                    class="unit-picker-toggle w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-2xs font-mono leading-none shrink-0 rounded-sm flex items-center justify-center cursor-pointer">{{ $isRoot ? '−' : '+' }}</button>
        @else
            <span class="w-4 h-4 shrink-0 inline-flex items-center justify-center text-slate-300 text-2xs">•</span>
        @endif
        <i class="fa-solid {{ $isRoot ? 'fa-building-columns text-primary' : 'fa-folder text-amber-500' }} text-2xs shrink-0"></i>
        <span class="truncate {{ $isRoot ? 'font-extrabold text-slate-900' : 'font-semibold text-slate-800' }}">{{ $displayLabel }}</span>
    </div>

    @if($hasChildren)
        <ul class="unit-picker-children {{ $isRoot ? '' : 'hidden' }} border-r border-slate-200 mr-3 pr-2 py-0.5 space-y-0.5">
            @foreach($children as $child)
                @include('master_data.partials._unit_tree_picker_node', [
                    'node' => $child,
                    'depth' => ($depth ?? 1) + 1,
                    'orgUnitsByParent' => $orgUnitsByParent,
                ])
            @endforeach
        </ul>
    @endif
</li>
