<div id="md-panel-org_units" data-tab-panel="org_units" class="{{ $tab === 'org_units' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs flex flex-col">
    <!-- شريط علوي مدمج -->
    <div class="px-3 py-2 border-b border-slate-200 bg-white flex flex-wrap items-center justify-between gap-2 sticky top-0 z-10 rounded-t-lg">
        <div class="flex items-center gap-2 text-xs">
            <i class="fa-solid fa-sitemap text-primary"></i>
            <span class="font-extrabold text-slate-800">{{ $rootUniv ? $rootUniv->unit_name_ar : 'الهيكل التنظيمي' }}</span>
            <span class="text-slate-400 font-mono text-[11px]">({{ $faculties->count() }} وحدة)</span>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto justify-end">
            <div class="relative w-full sm:w-56">
                <input type="text" id="org-tree-search" placeholder="بحث في الكليات والأقسام..."
                       oninput="filterOrgTree(this.value)"
                       class="w-full bg-slate-50 border border-slate-300 rounded-md pr-7 pl-2.5 py-1.5 sm:py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px]"></i>
            </div>
            <button type="button" onclick="openModal('modal-add-unit')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 sm:py-1 rounded-md text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer transition shrink-0">
                <i class="fa-solid fa-plus text-[11px]"></i> إضافة وحدة
            </button>
        </div>
    </div>

    <!-- شبكة الكليات والأقسام باستغلال كامل للمساحة -->
    <div class="p-2.5 grid grid-cols-1 xl:grid-cols-2 gap-2.5 items-start">
        @forelse($faculties as $fac)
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
            <div class="org-unit-card border {{ $fac->is_active ? 'border-slate-200' : 'border-rose-200 bg-rose-50/20' }} rounded-lg overflow-hidden bg-white" data-search-text="{{ $fac->unit_name_ar }} {{ $fac->unit_name_en }} {{ $fac->unit_code }} {{ $fac->children->pluck('unit_name_ar')->implode(' ') }}">
                <div class="bg-slate-50/80 px-3 py-2 flex items-center justify-between gap-2 border-b border-slate-200">
                    <button type="button" onclick="this.closest('.org-unit-card').querySelector('.dept-list').classList.toggle('hidden')" class="flex items-center gap-2 text-right min-w-0 flex-1 cursor-pointer group" title="طي / توسيع">
                        <i class="fa-solid fa-chevron-down text-[10px] text-slate-400 group-hover:text-primary shrink-0"></i>
                        <span class="text-xs font-extrabold text-slate-800 truncate">{{ $fac->unit_name_ar }}</span>
                        @if($fac->unit_name_en)
                            <span class="text-[10.5px] text-slate-400 hidden sm:inline truncate">({{ $fac->unit_name_en }})</span>
                        @endif
                        @if(!$fac->is_active)
                            <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[9.5px] font-bold shrink-0">غير نشطة</span>
                        @endif
                        <span class="text-[11px] text-slate-400 font-mono shrink-0">({{ $fac->children_count }})</span>
                    </button>
                    <div class="flex items-center gap-1 shrink-0">
                        <button type="button"
                                data-update-url="{{ route('master_data.units.update', $fac->organizational_unit_id) }}"
                                data-payload='@json($facPayload)'
                                onclick="openEditUnit(this)"
                                class="px-2 py-0.5 rounded border border-slate-200 bg-white text-slate-600 hover:text-primary hover:border-primary/40 text-[11px] font-bold cursor-pointer">
                            تعديل
                        </button>
                        <form method="POST" action="{{ route('master_data.units.destroy', $fac->organizational_unit_id) }}" onsubmit="return confirm('تأكيد حذف هذه الوحدة؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="px-2 py-0.5 rounded border border-slate-200 bg-white text-rose-600 hover:bg-rose-50 hover:border-rose-200 text-[11px] font-bold cursor-pointer">حذف</button>
                        </form>
                    </div>
                </div>

                <div class="dept-list divide-y divide-slate-100 bg-white">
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
                        <div class="org-dept-row px-3 py-1.5 flex items-center justify-between gap-2 text-xs hover:bg-slate-50" data-dept-text="{{ $dept->unit_name_ar }} {{ $dept->unit_name_en }} {{ $dept->unit_code }}">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-1.5 h-1.5 rounded-full {{ $dept->is_active ? 'bg-slate-300' : 'bg-rose-400' }} shrink-0"></span>
                                <span class="font-semibold {{ $dept->is_active ? 'text-slate-700' : 'text-slate-400 line-through' }} truncate">{{ $dept->unit_name_ar }}</span>
                                @if($dept->unit_name_en)
                                    <span class="text-[10px] text-slate-400 hidden sm:inline truncate">{{ $dept->unit_name_en }}</span>
                                @endif
                                @if(!$dept->is_active)
                                    <span class="px-1 py-0.5 rounded bg-rose-50 text-rose-600 text-[9px] font-bold shrink-0">معطل</span>
                                @endif
                                <span class="text-[11px] text-slate-400 font-mono shrink-0">{{ ($dept->unit_assignments_count ?? 0) > 0 ? $dept->unit_assignments_count : '' }}</span>
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button"
                                        data-update-url="{{ route('master_data.units.update', $dept->organizational_unit_id) }}"
                                        data-payload='@json($deptPayload)'
                                        onclick="openEditUnit(this)"
                                        class="text-slate-500 hover:text-primary text-[11px] font-bold px-1.5 py-0.5 rounded cursor-pointer">
                                    تعديل
                                </button>
                                <form method="POST" action="{{ route('master_data.units.destroy', $dept->organizational_unit_id) }}" onsubmit="return confirm('تأكيد حذف القسم؟')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-500 hover:text-rose-700 text-[11px] font-bold px-1.5 py-0.5 rounded cursor-pointer">حذف</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="px-3 py-1.5 text-[11px] text-slate-400">لا توجد أقسام فرعية.</div>
                    @endforelse
                </div>
            </div>
        @empty
            <div class="col-span-full">
                <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
            </div>
        @endforelse
    </div>
</div>

<script>
    function filterOrgTree(query) {
        const q = (query || '').trim().toLowerCase();
        document.querySelectorAll('.org-unit-card').forEach(function (card) {
            const text = (card.getAttribute('data-search-text') || '').toLowerCase();
            card.classList.toggle('hidden', q !== '' && !text.includes(q));
        });
    }
</script>
