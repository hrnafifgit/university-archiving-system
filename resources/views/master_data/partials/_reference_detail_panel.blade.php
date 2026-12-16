<aside id="reference-detail-panel"
       onclick="if (event.target === this && !window.matchMedia('(min-width: 1024px)').matches) closeReferenceDetailMobile()"
       class="hidden fixed inset-0 z-[9950] bg-slate-900/45 backdrop-blur-[1px] items-end justify-center lg:static lg:inset-auto lg:z-auto lg:bg-transparent lg:backdrop-blur-none lg:items-stretch lg:justify-start lg:w-80 shrink-0 text-xs"
       aria-live="polite">
    <div class="w-full max-h-[82vh] overflow-y-auto no-scrollbar bg-white rounded-t-2xl lg:rounded-lg border border-slate-200 shadow-2xl lg:shadow-xs p-4 lg:p-3.5 flex flex-col gap-3 lg:h-full lg:max-h-none lg:min-h-0">
        {{-- مقبض السحب للهاتف --}}
        <div class="lg:hidden w-10 h-1 bg-slate-300 rounded-full mx-auto -mt-1 mb-0.5 shrink-0"></div>

        <div class="flex items-start justify-between gap-2 pb-2 border-b border-slate-100">
            <div class="min-w-0 flex-1">
                <div id="rd-name" class="font-extrabold text-slate-900 text-sm leading-snug w-full truncate">—</div>
                <span id="rd-type" class="inline-block text-2xs-plus text-slate-500 mt-1">—</span>
            </div>
            <button type="button" onclick="closeReferenceDetailMobile()" class="lg:hidden w-7 h-7 rounded-lg bg-slate-100 text-slate-500 hover:text-slate-800 inline-flex items-center justify-center shrink-0 cursor-pointer" title="إغلاق">
                <i class="fa-solid fa-xmark text-xs"></i>
            </button>
        </div>

    <div id="rd-summary-grid" class="grid grid-cols-2 gap-2">
        <div id="rd-children-card" class="flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-xl p-2.5 shadow-xs">
            <span class="w-10 h-10 shrink-0 rounded-xl bg-primary/10 text-primary flex items-center justify-center">
                <i id="rd-children-icon" class="fa-solid fa-sitemap"></i>
            </span>
            <div class="min-w-0">
                <div id="rd-children-label" class="text-compact text-slate-500">وحدات</div>
                <div id="rd-children" class="text-xl font-extrabold font-mono text-slate-900 leading-tight">0</div>
            </div>
        </div>
        <div id="rd-usage-card" class="flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-xl p-2.5 shadow-xs">
            <span class="w-10 h-10 shrink-0 rounded-xl bg-emerald-500/10 text-emerald-700 flex items-center justify-center">
                <i id="rd-usage-icon" class="fa-solid fa-users"></i>
            </span>
            <div class="min-w-0">
                <div id="rd-usage-label" class="text-compact text-slate-500">استخدامات</div>
                <div id="rd-usage" class="text-xl font-extrabold font-mono text-primary leading-tight">0</div>
            </div>
        </div>
    </div>

    <div id="rd-rank-scope-notice" data-rank-scope-notice role="status"
         class="hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] leading-relaxed text-amber-900">
        لا تتوفر بيانات الكادر لهذه الرتبة ضمن نطاق صلاحياتك الحالي.
    </div>

    <div id="rd-chart-wrap" class="hidden bg-primary/5 border border-primary/15 rounded-lg p-2.5 flex items-center gap-3">
        <div class="relative w-14 h-14 shrink-0 flex items-center justify-center">
            <svg id="rd-chart-graphic" class="w-16 h-16 -rotate-90" viewBox="0 0 36 36" role="img" aria-label="مقارنة">
                <circle cx="18" cy="18" r="15.5" fill="none" stroke="#e2e8f0" stroke-width="3"></circle>
                <circle id="rd-chart-ring" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                        class="text-primary transition-[stroke-dashoffset] duration-300" stroke-width="3"
                        stroke-dasharray="97.4" stroke-dashoffset="97.4" stroke-linecap="round"></circle>
            </svg>
            <span id="rd-chart-percent" class="absolute font-mono text-2xs-plus font-extrabold text-slate-800">0%</span>
        </div>
        <div class="flex-1 min-w-0 space-y-1">
            <div id="rd-chart-title" class="text-compact font-bold text-slate-700"></div>
            <div id="rd-chart-value-label" class="text-2xs-plus text-slate-600"></div>
            <div id="rd-chart-total-label" class="text-2xs-plus text-slate-500"></div>
        </div>
    </div>

    @if($canUpdate)
        <button id="rd-edit-trigger" type="button" class="hidden" onclick="{{ $panel['editClick'] }}"></button>
        @if($tab === 'countries')
            <button id="rd-edit-trigger-university" type="button" class="hidden"
                    onclick="openEditModalFromBtn(this, 'form-edit-university', 'modal-edit-university', { university_name_ar: 'edit_university_name_ar', country_id: 'edit_university_country_id' })"></button>
            <button id="rd-edit-trigger-qualification_level" type="button" class="hidden"
                    onclick="openEditModalFromBtn(this, 'form-edit-quallevel', 'modal-edit-quallevel', { level_code: 'edit_quallevel_code', level_name_ar: 'edit_quallevel_name_ar', level_name_en: 'edit_quallevel_name_en', level_order: 'edit_quallevel_order', prerequisite_level_id: 'edit_quallevel_prereq', min_graduation_age: 'edit_quallevel_min_age' })"></button>
        @endif
    @endif

    @if($canUpdate || $canDelete)
        <div class="mt-auto pt-2.5 border-t border-slate-100 flex items-center justify-end gap-1.5">
            @if($canUpdate)
                <x-button id="rd-btn-edit" type="button" onclick="openEditReferenceDetail()"
                          variant="secondary" size="icon-md"
                          class="hidden rounded-md border-slate-200 hover:border-primary hover:text-primary text-slate-600"
                          icon="fa-regular fa-pen-to-square text-sm"
                          title="تعديل السجل" aria-label="تعديل السجل" />
            @endif
            @if($canDelete)
                <form id="rd-form-delete" method="POST" action="#" data-live-form="master-data" class="hidden">
                    @csrf
                    @method('DELETE')
                    <x-button type="button" onclick="deleteReferenceSelection()"
                              variant="danger-outline" size="icon-md"
                              class="rounded-md border-slate-200 hover:border-rose-400 text-slate-500 hover:text-rose-600"
                              icon="fa-regular fa-trash-can text-sm"
                              title="حذف السجل" aria-label="حذف السجل" />
                </form>
            @endif
        </div>
    @endif
    </div>
</aside>
