@php
    $selectedUnitId = (string) ($selectedUnitId ?? '');
    $allUnitsCollection = $units instanceof \Illuminate\Support\Collection ? $units : collect($units ?? []);
    $unitsByParent = $allUnitsCollection->groupBy(fn ($u) => (string) ($u->parent_unit_id ?? ''));
    $unitIdsMap = $allUnitsCollection->pluck('organizational_unit_id')->map(fn ($id) => (string) $id)->flip();
    $rootNodes = $allUnitsCollection
        ->filter(fn ($u) => empty($u->parent_unit_id) || ! $unitIdsMap->has((string) $u->parent_unit_id))
        ->values();
    $selectedUnitObj = $selectedUnitId !== ''
        ? $allUnitsCollection->firstWhere('organizational_unit_id', $selectedUnitId)
        : null;
    $compact = (bool) ($compact ?? false);
    $fillHeight = (bool) ($fillHeight ?? false);
@endphp

<div id="{{ $prefix }}_unit_tree_picker"
     data-prefix="{{ $prefix }}"
     class="users-unit-tree-picker rounded-lg border border-slate-200 bg-white overflow-hidden {{ $fillHeight ? 'flex flex-col flex-1 min-h-0' : '' }}">
    <input type="hidden"
           name="scope_unit_id"
           id="{{ $prefix }}_scope_unit_id"
           value="{{ $selectedUnitId }}">

    {{-- شريط البحث وأدوات التوسيع/الطي --}}
    <div class="p-2.5 sm:p-3 bg-slate-50/90 border-b border-slate-200 space-y-2 shrink-0">
        <div class="flex flex-col sm:flex-row sm:items-center gap-2">
            <div class="relative flex-1 min-w-0">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-2xs pointer-events-none"></i>
                <input type="text"
                       id="{{ $prefix }}_unit_tree_search"
                       autocomplete="off"
                       placeholder="ابحث عن وحدة تنظيمية ثم اضغط Enter..."
                       oninput="if(this.value.trim()===''){filterUsersUnitTree('{{ $prefix }}', '')}"
                       onkeydown="if(event.key==='Enter'){event.preventDefault();filterUsersUnitTree('{{ $prefix }}', this.value)}"
                       class="w-full h-8 bg-white border border-slate-300 rounded-md pr-8 pl-2.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-primary focus:outline-none">
            </div>
            <div class="flex items-center justify-end gap-1.5 shrink-0">
                <button type="button"
                        onclick="expandOrCollapseUsersTree('{{ $prefix }}', true)"
                        title="توسيع الكل"
                        class="h-8 text-2xs-plus font-semibold px-2.5 rounded-md border border-slate-200 bg-white text-slate-600 hover:border-primary hover:text-primary transition cursor-pointer whitespace-nowrap">
                    توسيع الكل
                </button>
                <button type="button"
                        onclick="expandOrCollapseUsersTree('{{ $prefix }}', false)"
                        title="طي الفروع"
                        class="h-8 text-2xs-plus font-semibold px-2.5 rounded-md border border-slate-200 bg-white text-slate-600 hover:border-primary hover:text-primary transition cursor-pointer whitespace-nowrap">
                    طي الفروع
                </button>
            </div>
        </div>

        <div class="flex items-center gap-1.5 text-xs text-slate-600 bg-white border border-slate-200/80 rounded-md px-2.5 py-1.5 min-w-0">
            <span class="font-bold text-slate-500 shrink-0">المحددة:</span>
            <span id="{{ $prefix }}_unit_selected_label"
                  class="font-bold truncate min-w-0 {{ $selectedUnitObj ? 'text-primary' : 'text-slate-400' }}">
                {{ $selectedUnitObj ? ($selectedUnitObj->unit_name_ar.' ('.$selectedUnitObj->unit_type_name.')') : 'اختر وحدة من القائمة أدناه' }}
            </span>
        </div>
    </div>

    {{-- قائمة الهيكل التنظيمي --}}
    <div id="{{ $prefix }}_unit_tree_list"
         class="p-2 sm:p-2.5 overflow-y-auto {{ $fillHeight ? 'flex-1 min-h-[220px] max-h-[55dvh]' : ($compact ? 'max-h-52 sm:max-h-60' : 'max-h-72 sm:max-h-96') }} space-y-0.5">
        @if($rootNodes->isEmpty())
            <div class="text-center py-8 text-xs text-slate-400">
                لا توجد وحدات تنظيمية متاحة ضمن نطاقك.
            </div>
        @else
            <ul class="space-y-0.5">
                @foreach($rootNodes as $rootNode)
                    @include('users.partials._unit_tree_picker_node', [
                        'node' => $rootNode,
                        'unitsByParent' => $unitsByParent,
                        'prefix' => $prefix,
                        'depth' => 1,
                        'selectedUnitId' => $selectedUnitId,
                        'parentPath' => '',
                    ])
                @endforeach
            </ul>
        @endif
    </div>
</div>
