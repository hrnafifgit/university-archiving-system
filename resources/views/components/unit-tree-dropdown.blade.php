@props([
    'id' => 'unit_tree_dropdown',
    'name' => 'organizational_unit_id',
    'value' => '',
    'options' => [],
    'placeholder' => '-- اختر الجهة / الوحدة التنظيمية من الشجرة --',
    'hasError' => false,
    'required' => false,
    'inputClass' => 'w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none transition',
])

@php
    $selectedId = (string) ($value ?? '');
    $allOptions = collect($options ?? [])->map(function ($opt) {
        if (is_object($opt)) {
            return [
                'id' => (string) ($opt->id ?? $opt->organizational_unit_id ?? ''),
                'name' => (string) ($opt->name ?? $opt->unit_name_ar ?? ''),
                'parent_id' => (string) ($opt->parent_id ?? $opt->parent_unit_id ?? ''),
                'unit_type' => (string) ($opt->unit_type ?? ''),
                'unit_type_name_ar' => (string) ($opt->unit_type_name_ar ?? $opt->unit_type_name ?? ''),
                'depth' => (int) ($opt->depth ?? 1),
                'full_path' => (string) ($opt->full_path ?? $opt->unit_name_ar ?? ''),
                'is_top_branch' => (bool) ($opt->is_top_branch ?? false),
            ];
        }

        return [
            'id' => (string) ($opt['id'] ?? ''),
            'name' => (string) ($opt['name'] ?? ''),
            'parent_id' => (string) ($opt['parent_id'] ?? ''),
            'unit_type' => (string) ($opt['unit_type'] ?? ''),
            'unit_type_name_ar' => (string) ($opt['unit_type_name_ar'] ?? ''),
            'depth' => (int) ($opt['depth'] ?? 1),
            'full_path' => (string) ($opt['full_path'] ?? ($opt['name'] ?? '')),
            'is_top_branch' => (bool) ($opt['is_top_branch'] ?? false),
        ];
    })->filter(fn (array $opt): bool => $opt['id'] !== '')->values();

    $idSet = $allOptions->pluck('id')->flip();
    $childrenByParent = $allOptions->groupBy('parent_id');
    $rootNodes = $allOptions->filter(fn (array $opt): bool => $opt['parent_id'] === '' || ! $idSet->has($opt['parent_id']))->values();
    $selectedOpt = $selectedId !== '' ? $allOptions->firstWhere('id', $selectedId) : null;
    $displayText = $selectedOpt ? ($selectedOpt['full_path'] ?: $selectedOpt['name']) : '';
@endphp

<div id="{{ $id }}"
     data-unit-tree-dropdown
     data-selected-id="{{ $selectedId }}"
     class="relative w-full">
    <input type="hidden"
           name="{{ $name }}"
           id="{{ $id }}_input"
           value="{{ $selectedId }}"
           @if($required) required @endif
           data-unit-tree-value>

    {{-- الحقل الواحد المرئي --}}
    <div class="relative flex items-center">
        <button type="button"
                data-unit-tree-trigger
                aria-haspopup="tree"
                aria-expanded="false"
                aria-controls="{{ $id }}_panel"
                title="{{ $displayText !== '' ? $displayText : $placeholder }}"
                @class([
                    $inputClass,
                    'font-bold text-right flex items-center justify-between gap-2 cursor-pointer pr-3 pl-14 min-h-[38px]',
                    'border-rose-500 ring-1 ring-rose-500' => $hasError,
                ])>
            <span data-unit-tree-label
                  @class([
                      'truncate min-w-0 flex-1',
                      'text-slate-800' => $selectedOpt !== null,
                      'text-slate-400 font-normal' => $selectedOpt === null,
                  ])>{{ $displayText !== '' ? $displayText : $placeholder }}</span>
        </button>

        <div class="absolute left-2 top-1/2 -translate-y-1/2 flex items-center gap-1">
            <button type="button"
                    data-unit-tree-clear
                    aria-label="مسح الاختيار"
                    title="مسح الاختيار"
                    @class([
                        'w-5 h-5 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition cursor-pointer',
                        'hidden' => $selectedOpt === null,
                    ])>
                <i class="fa-solid fa-xmark text-[11px]"></i>
            </button>
            <button type="button"
                    data-unit-tree-chevron-btn
                    tabindex="-1"
                    aria-label="فتح شجرة الوحدات"
                    class="w-5 h-5 text-slate-400 hover:text-primary flex items-center justify-center transition cursor-pointer">
                <i data-unit-tree-chevron class="fa-solid fa-chevron-down text-[11px] transition-transform duration-150"></i>
            </button>
        </div>
    </div>

    {{-- اللوحة المنسدلة الشجرية --}}
    <div id="{{ $id }}_panel"
         data-unit-tree-panel
         role="tree"
         class="hidden absolute top-full right-0 left-0 mt-1 z-50 bg-white border border-slate-200 rounded-xl shadow-xl overflow-hidden flex flex-col max-h-80">
        {{-- شريط البحث وأدوات التحكم --}}
        <div class="p-2 bg-slate-50 border-b border-slate-200 flex items-center gap-1.5 shrink-0">
            <div class="relative flex-1 min-w-0">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                <input type="text"
                       data-unit-tree-search
                       autocomplete="off"
                       placeholder="ابحث عن كلية، قسم، وحدة..."
                       class="w-full h-8 bg-white border border-slate-300 rounded-lg pr-8 pl-2.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-primary focus:outline-none">
            </div>
            <button type="button"
                    data-unit-tree-expand-all
                    title="توسيع الكل"
                    class="h-8 px-2 rounded-lg border border-slate-200 bg-white text-2xs font-bold text-slate-600 hover:border-primary hover:text-primary transition cursor-pointer whitespace-nowrap">
                توسيع
            </button>
            <button type="button"
                    data-unit-tree-collapse-all
                    title="طي الفروع"
                    class="h-8 px-2 rounded-lg border border-slate-200 bg-white text-2xs font-bold text-slate-600 hover:border-primary hover:text-primary transition cursor-pointer whitespace-nowrap">
                طي
            </button>
        </div>

        {{-- شجرة الوحدات التكرارية --}}
        <div data-unit-tree-list class="p-2 overflow-y-auto flex-1 space-y-0.5 text-xs">
            @if($rootNodes->isEmpty())
                <div class="py-6 text-center text-slate-400">لا توجد وحدات تنظيمية متاحة ضمن نطاقك.</div>
            @else
                <ul class="space-y-0.5">
                    @foreach($rootNodes as $rootNode)
                        @include('components.unit-tree-dropdown-node', [
                            'node' => $rootNode,
                            'childrenByParent' => $childrenByParent,
                            'selectedId' => $selectedId,
                            'level' => 1,
                        ])
                    @endforeach
                </ul>
                <div data-unit-tree-empty class="hidden py-6 text-center text-slate-400">لا توجد نتائج مطابقة للبحث.</div>
            @endif
        </div>
    </div>
</div>
