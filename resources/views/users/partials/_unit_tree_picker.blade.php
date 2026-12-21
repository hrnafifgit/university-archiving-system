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
@endphp

<div id="{{ $prefix }}_unit_tree_picker"
     data-prefix="{{ $prefix }}"
     class="users-unit-tree-picker rounded-lg border border-slate-200 bg-white overflow-hidden">
    <input type="hidden"
           name="scope_unit_id"
           id="{{ $prefix }}_scope_unit_id"
           value="{{ $selectedUnitId }}">

    {{-- شريط الوحدة المختارة + البحث السريع --}}
    <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 space-y-2">
        <div class="flex items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-1.5 min-w-0">
                <i class="fa-solid fa-sitemap text-primary text-xs shrink-0"></i>
                <span class="font-bold text-slate-700 shrink-0">الوحدة المختارة:</span>
                <span id="{{ $prefix }}_unit_selected_label"
                      class="font-bold truncate {{ $selectedUnitObj ? 'text-primary' : 'text-slate-400' }}">
                    {{ $selectedUnitObj ? ($selectedUnitObj->unit_name_ar.' ('.$selectedUnitObj->unit_type_name.')') : 'اختر وحدة من الشجرة أدناه' }}
                </span>
            </div>
            <div class="flex items-center gap-1 shrink-0">
                <button type="button"
                        onclick="expandOrCollapseUsersTree('{{ $prefix }}', true)"
                        title="توسيع الكل"
                        class="text-2xs px-2 py-0.5 rounded border border-slate-200 bg-white text-slate-600 hover:border-primary hover:text-primary transition cursor-pointer">
                    توسيع
                </button>
                <button type="button"
                        onclick="expandOrCollapseUsersTree('{{ $prefix }}', false)"
                        title="طي الفروع"
                        class="text-2xs px-2 py-0.5 rounded border border-slate-200 bg-white text-slate-600 hover:border-primary hover:text-primary transition cursor-pointer">
                    طي
                </button>
            </div>
        </div>

        <div class="relative">
            <input type="text"
                   id="{{ $prefix }}_unit_tree_search"
                   autocomplete="off"
                   placeholder="ابحث عن وحدة ثم اضغط Enter..."
                   oninput="if(this.value.trim()===''){filterUsersUnitTree('{{ $prefix }}', '')}"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();filterUsersUnitTree('{{ $prefix }}', this.value)}"
                   class="w-full bg-white border border-slate-300 rounded-md pr-8 pl-2.5 py-1.5 text-xs focus:border-primary focus:outline-none">
            <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-2xs pointer-events-none"></i>
        </div>
    </div>

    {{-- شجرة الهيكل التنظيمي --}}
    <div id="{{ $prefix }}_unit_tree_list"
         class="p-2 pb-2.5 overflow-y-auto {{ $compact ? 'max-h-52 sm:max-h-56' : 'max-h-72 sm:max-h-80' }} space-y-0.5">
        @if($rootNodes->isEmpty())
            <div class="text-center py-5 text-xs text-slate-400">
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
