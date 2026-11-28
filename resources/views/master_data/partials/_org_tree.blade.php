<div id="md-panel-org_units" data-tab-panel="org_units" class="{{ $tab === 'org_units' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs flex flex-col flex-1 min-h-0 overflow-hidden">
    <!-- شريط الأدوات العلوي -->
    <div class="px-3.5 py-2 border-b border-slate-200 bg-white flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
        <div class="flex items-center gap-2 text-xs">
            <i class="fa-solid fa-folder-open text-amber-500 text-sm"></i>
            <span class="font-extrabold text-slate-800">{{ $rootUniv ? $rootUniv->unit_name_ar : 'الهيكل التنظيمي' }}</span>
            <span class="text-slate-400 font-normal text-[11px]">({{ $faculties->count() }} وحدة)</span>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 w-full sm:w-auto justify-end">
            <div class="relative flex-1 sm:w-56">
                <input type="text" id="org-tree-search" placeholder="بحث في الكليات والأقسام..."
                       oninput="filterOrgTree(this.value)"
                       class="w-full bg-slate-50 border border-slate-300 rounded-md pr-7 pl-2.5 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
            </div>
            <button type="button" onclick="toggleAllOrgNodes(true)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition">
                توسيع
            </button>
            <button type="button" onclick="toggleAllOrgNodes(false)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition">
                طي
            </button>
            <button type="button" onclick="openModal('modal-add-unit')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1 rounded-md text-xs font-bold flex items-center gap-1 cursor-pointer transition shrink-0">
                <i class="fa-solid fa-plus text-[10px]"></i> إضافة وحدة
            </button>
        </div>
    </div>

    <!-- عرض الشجرة النظيف بدون خطوط أو حشو -->
    <div class="flex-1 overflow-y-auto no-scrollbar px-4 py-3 text-xs">
        @if($faculties->count() > 0)
            <ul class="space-y-1">
                @foreach($faculties as $fac)
                    @php
                        $facPayload = [
                            'unit_name_ar' => $fac->unit_name_ar,
                            'unit_name_en' => $fac->unit_name_en,
                            'unit_code' => $fac->unit_code,
                            'unit_type' => $fac->unit_type,
                            'parent_unit_id' => $fac->parent_unit_id,
                            'is_active' => (bool) $fac->is_active,
                        ];
                    @endphp
                    <li class="org-unit-card" data-search-text="{{ $fac->unit_name_ar }} {{ $fac->unit_name_en }} {{ $fac->unit_code }} {{ $fac->children->pluck('unit_name_ar')->implode(' ') }}">
                        <div class="group flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg hover:bg-amber-50/50 border border-transparent hover:border-amber-200/70 transition">
                            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                <button type="button"
                                        onclick="toggleOrgNode(this)"
                                        class="org-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-slate-400 flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0"
                                        title="طي / توسيع">+</button>
                                <i class="org-folder-icon fa-solid fa-folder text-amber-500 text-sm shrink-0"></i>
                                <button type="button"
                                        onclick="toggleOrgNode(this.closest('.org-unit-card').querySelector('.org-toggle-btn'))"
                                        class="text-right font-bold text-slate-900 truncate cursor-pointer">
                                    {{ $fac->unit_name_ar }}
                                </button>
                                <span class="text-slate-400 font-normal text-[11px] shrink-0">({{ $fac->children_count }} {{ $fac->children_count == 1 ? 'قسم' : 'أقسام' }})</span>
                                @if(!$fac->is_active)
                                    <span class="text-[10.5px] text-rose-600 font-normal shrink-0">· معطلة</span>
                                @endif
                            </div>

                            <div class="flex items-center gap-2 shrink-0 md:opacity-0 md:group-hover:opacity-100 transition-opacity">
                                <button type="button"
                                        data-update-url="{{ route('master_data.units.update', $fac->organizational_unit_id) }}"
                                        data-payload='@json($facPayload)'
                                        onclick="openEditUnit(this)"
                                        class="text-slate-500 hover:text-primary text-[11px] font-semibold cursor-pointer">
                                    تعديل
                                </button>
                                <form method="POST" action="{{ route('master_data.units.destroy', $fac->organizational_unit_id) }}" onsubmit="return confirm('تأكيد حذف هذه الوحدة؟')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-slate-400 hover:text-rose-600 text-[11px] font-semibold cursor-pointer">حذف</button>
                                </form>
                            </div>
                        </div>

                        <!-- الأقسام الفرعية (مطوية افتراضياً) -->
                        <ul class="dept-list hidden pr-9 pl-2 py-0.5 space-y-0.5">
                            @forelse($fac->children as $dept)
                                @php
                                    $deptPayload = [
                                        'unit_name_ar' => $dept->unit_name_ar,
                                        'unit_name_en' => $dept->unit_name_en,
                                        'unit_code' => $dept->unit_code,
                                        'unit_type' => $dept->unit_type,
                                        'parent_unit_id' => $dept->parent_unit_id,
                                        'is_active' => (bool) $dept->is_active,
                                    ];
                                @endphp
                                <li class="org-dept-row group flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg hover:bg-slate-50 transition" data-dept-text="{{ $dept->unit_name_ar }} {{ $dept->unit_name_en }} {{ $dept->unit_code }}">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <i class="fa-solid fa-folder text-amber-400/80 text-xs shrink-0"></i>
                                        <span class="font-semibold {{ $dept->is_active ? 'text-slate-700' : 'text-slate-400 line-through' }} truncate">{{ $dept->unit_name_ar }}</span>
                                        @if(($dept->unit_assignments_count ?? 0) > 0)
                                            <span class="text-slate-400 font-normal text-[11px] shrink-0">({{ $dept->unit_assignments_count }} كادر)</span>
                                        @endif
                                        @if(!$dept->is_active)
                                            <span class="text-[10px] text-rose-500 shrink-0">· معطل</span>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0 md:opacity-0 md:group-hover:opacity-100 transition-opacity">
                                        <button type="button"
                                                data-update-url="{{ route('master_data.units.update', $dept->organizational_unit_id) }}"
                                                data-payload='@json($deptPayload)'
                                                onclick="openEditUnit(this)"
                                                class="text-slate-500 hover:text-primary text-[11px] font-semibold cursor-pointer">
                                            تعديل
                                        </button>
                                        <form method="POST" action="{{ route('master_data.units.destroy', $dept->organizational_unit_id) }}" onsubmit="return confirm('تأكيد حذف القسم؟')" class="inline">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-slate-400 hover:text-rose-600 text-[11px] font-semibold cursor-pointer">حذف</button>
                                        </form>
                                    </div>
                                </li>
                            @empty
                                <li class="px-2.5 py-1 text-[11px] text-slate-400 italic">
                                    لا توجد أقسام فرعية مسجلة تحت هذه الوحدة حتى الآن.
                                </li>
                            @endforelse
                        </ul>
                    </li>
                @endforeach
            </ul>
        @else
            <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
        @endif
    </div>
</div>

<script>
    function setOrgNodeExpanded(card, expanded) {
        const list = card.querySelector('.dept-list');
        const btn = card.querySelector('.org-toggle-btn');
        const icon = card.querySelector('.org-folder-icon');
        if (list) list.classList.toggle('hidden', !expanded);
        if (btn) btn.textContent = expanded ? '−' : '+';
        if (icon) {
            icon.classList.toggle('fa-folder-open', expanded);
            icon.classList.toggle('fa-folder', !expanded);
        }
    }

    function toggleOrgNode(btn) {
        const card = btn ? btn.closest('.org-unit-card') : null;
        const list = card ? card.querySelector('.dept-list') : null;
        if (!card || !list) return;
        setOrgNodeExpanded(card, list.classList.contains('hidden'));
    }

    function toggleAllOrgNodes(expanded) {
        document.querySelectorAll('.org-unit-card').forEach(function (card) {
            setOrgNodeExpanded(card, expanded);
        });
    }

    function filterOrgTree(query) {
        const q = (query || '').trim().toLowerCase();
        document.querySelectorAll('.org-unit-card').forEach(function (card) {
            const text = (card.getAttribute('data-search-text') || '').toLowerCase();
            const matchCard = q === '' || text.includes(q);
            card.classList.toggle('hidden', !matchCard);
            if (q !== '' && matchCard) {
                setOrgNodeExpanded(card, true);
            }
        });
    }
</script>
