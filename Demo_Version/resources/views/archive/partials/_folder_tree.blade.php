@php
    $activeUnitId = (string) request('unit_id', '');
    $allUnitsUrl = route('archive.index', request()->except(['unit_id', 'page']));
@endphp
<div id="archive-folder-explorer" class="w-full lg:w-64 xl:w-72 shrink-0 bg-white rounded-lg border border-slate-200/80 flex flex-col overflow-hidden max-h-64 lg:max-h-none lg:h-full select-none">

    {{-- ترويسة الشجرة النظيفة --}}
    <div class="px-3 py-2.5 flex items-center justify-between gap-1.5 shrink-0">
        <div class="flex items-center gap-2 text-xs min-w-0">
            <i class="fa-solid fa-sitemap text-primary text-sm shrink-0"></i>
            <span class="font-bold text-slate-800 truncate">الهيكل التنظيمي</span>
        </div>
        @if($activeUnitId !== '')
            <a href="{{ $allUnitsUrl }}" class="text-xs font-bold text-primary hover:underline shrink-0" title="عرض كافة الجهات">
                الكل
            </a>
        @endif
    </div>

    {{-- بحث سريع في الجهات --}}
    <div class="px-2.5 pb-2 shrink-0">
        <div class="relative">
            <input type="text" id="archive-tree-search" placeholder="بحث في الوحدات..."
                   oninput="filterArchiveTree(this.value)"
                   class="w-full bg-slate-50/80 border border-transparent focus:border-primary/40 rounded-lg pr-8 pl-2.5 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:bg-white transition">
            <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
        </div>
    </div>

    {{-- قائمة شجرية مسطحة نظيفة بدون خطوط مزعجة --}}
    <div class="flex-1 overflow-y-auto no-scrollbar px-2 pb-2 text-xs" id="archive-tree-list">
        <a href="{{ $allUnitsUrl }}"
           class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg border transition mb-1 {{ $activeUnitId === '' ? 'bg-primary/10 text-primary border-primary/20 font-bold' : 'border-transparent text-slate-700 hover:bg-slate-50 hover:border-slate-200/70 font-semibold' }}">
            <span class="flex items-center gap-2 min-w-0">
                <i class="fa-solid fa-building-columns text-xs shrink-0"></i>
                <span class="truncate">كافة الكليات والجهات</span>
            </span>
            <span class="text-[11px] font-mono {{ $activeUnitId === '' ? 'text-primary' : 'text-slate-400' }}">{{ number_format($totalDocsCount) }}</span>
        </a>

        @if($faculties->count() > 0)
            <ul class="space-y-0.5">
                @foreach($faculties as $fac)
                    @include('archive.partials._folder_tree_node', [
                        'node'                 => $fac,
                        'depth'                => 1,
                        'archiveUnitsByParent' => $archiveUnitsByParent ?? collect(),
                        'docCountsByUnit'      => $docCountsByUnit,
                        'activeUnitId'         => $activeUnitId,
                    ])
                @endforeach
            </ul>
        @else
            <x-empty-state title="لا توجد وحدات تنظيمية متاحة" />
        @endif
    </div>
</div>

<script>
    function toggleArchiveTreeNode(btn, e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        const li = btn?.closest('li');
        const list = li?.querySelector(':scope > ul.archive-children-list');
        if (!list) return;
        const willOpen = list.classList.contains('hidden');
        list.classList.toggle('hidden', !willOpen);
        const icon = btn.querySelector('i');
        if (icon) {
            icon.classList.toggle('-rotate-90', willOpen);
        }
    }

    function filterArchiveTree(query) {
        const ql = (query || '').trim().toLowerCase();
        document.querySelectorAll('#archive-tree-list li.archive-tree-item').forEach(item => {
            const match = !ql || (item.dataset.searchText || '').toLowerCase().includes(ql);
            item.classList.toggle('hidden', !match);
            if (ql && match) {
                const sub = item.querySelector(':scope > ul.archive-children-list');
                if (sub) {
                    sub.classList.remove('hidden');
                    const icon = item.querySelector(':scope > div .archive-chevron i');
                    if (icon) icon.classList.add('-rotate-90');
                }
            }
        });
    }
</script>
