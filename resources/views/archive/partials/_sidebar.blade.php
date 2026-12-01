@php
    $selectedTypeId = (string) request('type_id', '');
    $isTreeActive = ! ($isListMode ?? false);
    $isAllListActive = ($isListMode ?? false) && $selectedTypeId === '';
    $baseSidebarParams = request()->except(['type_id', 'view', 'page']);
@endphp

<aside id="archive-sidebar"
       class="w-full lg:w-44 xl:w-48 2xl:w-52 shrink-0 bg-white rounded-lg border border-slate-200 p-1.5 lg:h-full flex flex-col select-none">

    {{-- قائمة الهاتف --}}
    <div class="lg:hidden flex items-center gap-2">
        <label for="archive-mobile-type-select" class="text-xs font-bold text-slate-600 shrink-0">التبويب:</label>
        <select id="archive-mobile-type-select"
                onchange="if(this.value) (window.pjaxNavigate ? window.pjaxNavigate(this.value) : (window.location.href = this.value))"
                class="flex-1 bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
            <option value="{{ route('archive.index') }}" {{ $isTreeActive ? 'selected' : '' }}>
                الهيكل الأرشيفي (المجلدات)
            </option>
            <option value="{{ route('archive.index', array_merge($baseSidebarParams, ['view' => 'list'])) }}" {{ $isAllListActive ? 'selected' : '' }}>
                كافة الوثائق ({{ number_format($totalDocsCount) }})
            </option>
            @foreach($documentTypes as $dt)
                @php $dtCount = (int) ($docCountsByType[$dt->document_type_id] ?? 0); @endphp
                <option value="{{ route('archive.index', array_merge($baseSidebarParams, ['type_id' => $dt->document_type_id])) }}"
                        {{ $selectedTypeId === (string) $dt->document_type_id ? 'selected' : '' }}>
                    {{ $dt->type_name_ar }} ({{ number_format($dtCount) }})
                </option>
            @endforeach
        </select>
    </div>

    {{-- القائمة الجانبية للديسكتوب (بنفس تقسيم وتبويبات واجهة الهيكل) --}}
    <div class="hidden lg:flex flex-col gap-0.5 flex-1 overflow-y-auto no-scrollbar">
        <a href="{{ route('archive.index') }}"
           class="w-full text-right px-2 py-1.5 rounded-md text-xs font-bold flex items-center justify-between gap-1.5 transition {{ $isTreeActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
            <span class="flex items-center gap-1.5 min-w-0">
                <i class="fa-solid fa-sitemap text-[11px] w-3.5 text-center shrink-0 opacity-85"></i>
                <span class="truncate">الهيكل الأرشيفي</span>
            </span>
            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 {{ $isTreeActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                {{ number_format($faculties->count()) }}
            </span>
        </a>

        <a href="{{ route('archive.index', array_merge($baseSidebarParams, ['view' => 'list'])) }}"
           class="w-full text-right px-2 py-1.5 rounded-md text-xs font-semibold flex items-center justify-between gap-1.5 transition {{ $isAllListActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
            <span class="flex items-center gap-1.5 min-w-0">
                <i class="fa-solid fa-layer-group text-[11px] w-3.5 text-center shrink-0 opacity-80"></i>
                <span class="truncate">كافة الوثائق</span>
            </span>
            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 {{ $isAllListActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                {{ number_format($totalDocsCount) }}
            </span>
        </a>

        <div class="my-1 border-t border-slate-100"></div>

        @foreach($documentTypes as $dt)
            @php
                $isActive = $selectedTypeId === (string) $dt->document_type_id;
                $dtCount = (int) ($docCountsByType[$dt->document_type_id] ?? 0);
            @endphp
            <a href="{{ route('archive.index', array_merge($baseSidebarParams, ['type_id' => $dt->document_type_id])) }}"
               class="w-full text-right px-2 py-1 rounded-md text-xs font-semibold flex items-center justify-between gap-1.5 transition {{ $isActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
                <span class="flex items-center gap-1.5 min-w-0">
                    <i class="fa-regular fa-folder text-[11px] w-3.5 text-center shrink-0 opacity-80"></i>
                    <span class="truncate" title="{{ $dt->type_name_ar }}">{{ $dt->type_name_ar }}</span>
                </span>
                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 {{ $isActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ number_format($dtCount) }}
                </span>
            </a>
        @endforeach
    </div>
</aside>
