@php
    $allUnitsUrl = route('archive.index', request()->except(['unit_id', 'page', 'view']));
@endphp
<div id="archive-folder-explorer"
     data-summary-url="{{ route('archive.summary') }}"
     data-index-url="{{ route('archive.index') }}"
     class="w-full lg:w-56 xl:w-72 shrink-0 bg-white rounded-lg border border-slate-200/80 flex flex-col overflow-hidden max-h-64 lg:max-h-none lg:h-full select-none">

    {{-- شريط الأدوات العلوي (مطابق تماماً لشريط واجهة الهيكل) --}}
    <div class="px-2.5 py-2 border-b border-slate-200 bg-white flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
        <div class="flex items-center gap-1.5 text-xs min-w-0">
            <i class="fa-solid fa-building-columns text-primary text-sm shrink-0"></i>
            <span class="font-extrabold text-slate-800 truncate">الوحدات التنظيمية</span>
            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-2xs-plus shrink-0">{{ $faculties->count() }} جهة</span>
            <a href="{{ $allUnitsUrl }}" data-archive-all-units class="text-xs font-bold text-primary hover:underline shrink-0" title="عرض كافة الجهات">الكل</a>
        </div>

        <div class="w-full sm:w-auto sm:flex-1 min-w-[150px] flex items-center">
            <div class="relative w-full">
                <input type="text" id="archive-tree-search" placeholder="بحث في الوحدات..."
                       oninput="filterArchiveTree(this.value)"
                       class="w-full bg-slate-50 border border-slate-300 rounded-md pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
            </div>
        </div>
    </div>

    {{-- الشجرة المتداخلة المضمنة (نفس هيكل الفتح + / − في واجهة الهيكل) --}}
    <div class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-2 text-xs" id="archive-tree-list">
        @if($faculties->count() > 0)
            <ul class="space-y-0.5">
                @foreach($faculties as $fac)
                    @include('archive.partials._folder_tree_node', [
                        'node'                 => $fac,
                        'depth'                => 2,
                        'archiveUnitsByParent' => $archiveUnitsByParent ?? collect(),
                        'staffCountsByUnit'    => $staffCountsByUnit,
                        'docCountsByUnit'      => $docCountsByUnit,
                    ])
                @endforeach
            </ul>
        @else
            <x-empty-state title="لا توجد وحدات تنظيمية متاحة" />
        @endif
    </div>
</div>
