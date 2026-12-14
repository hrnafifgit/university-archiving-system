<div id="md-panel-org_units" data-tab-panel="org_units" class="{{ $tab === 'org_units' ? '' : 'hidden' }} flex-1 min-h-0 flex flex-col lg:flex-row gap-2 lg:gap-1.5 lg:overflow-hidden">

    {{-- البطاقة الوسطى: شجرة الهيكل التنظيمي --}}
    <div class="flex-1 min-w-0 min-h-0 bg-white rounded-lg border border-slate-200 shadow-xs flex flex-col overflow-hidden">
        {{-- الشجرة --}}
        <div class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-2 text-xs" id="org-tree-list">
            @if($faculties->count() > 0)
                <ul class="org-tree-root-list space-y-1 lg:space-y-0.5">
                    @foreach($faculties as $fac)
                        @include('master_data.partials._org_tree_node', [
                            'node'             => $fac,
                            'depth'            => 2,
                            'parentName'       => $rootUniv ? $rootUniv->unit_name_ar : '—',
                            'orgUnitsByParent' => $orgUnitsByParent ?? collect(),
                            'docCountsByUnit'  => $docCountsByUnit,
                            'staffStatsByUnit' => $staffStatsByUnit ?? collect(),
                            'rootUniv'         => $rootUniv,
                            'currentUser'      => $currentUser ?? null,
                        ])
                    @endforeach
                </ul>
            @else
                <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
            @endif
        </div>
    </div>

    {{-- البطاقة اليسرى: صندوق الإحصائيات والتفاصيل (تظهر عند اختيار وحدة — وتتحول إلى لوحة سفلية على الهاتف) --}}
    <div id="org-detail-panel"
         onclick="if (event.target === this && !window.matchMedia('(min-width: 1024px)').matches) closeOrgDetailMobile()"
         class="hidden fixed inset-0 z-[9950] bg-slate-900/45 backdrop-blur-[1px] items-end justify-center lg:static lg:inset-auto lg:z-auto lg:bg-transparent lg:backdrop-blur-none lg:items-stretch lg:justify-start lg:w-80 shrink-0 text-xs">

        <div class="w-full max-h-[82vh] overflow-y-auto no-scrollbar bg-white rounded-t-2xl lg:rounded-lg border border-slate-200 shadow-2xl lg:shadow-xs p-4 lg:p-3.5 flex flex-col gap-3 lg:h-full lg:max-h-none lg:min-h-0">
            {{-- مقبض السحب للهاتف --}}
            <div class="lg:hidden w-10 h-1 bg-slate-300 rounded-full mx-auto -mt-1 mb-0.5 shrink-0"></div>

            {{-- اسم الوحدة على العرض الكامل --}}
            <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
                <div class="font-extrabold text-slate-900 text-sm leading-snug w-full truncate" id="od-name">—</div>
                <button type="button" onclick="closeOrgDetailMobile()" class="lg:hidden w-7 h-7 rounded-lg bg-slate-100 text-slate-500 hover:text-slate-800 inline-flex items-center justify-center shrink-0 cursor-pointer" title="إغلاق">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>

        <div class="grid grid-cols-2 gap-2">
            <div class="flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-xl p-2.5 shadow-xs">
                <span class="w-10 h-10 shrink-0 rounded-xl bg-primary/10 text-primary flex items-center justify-center">
                    <i class="fa-solid fa-users"></i>
                </span>
                <div class="min-w-0">
                    <div class="text-compact text-slate-500">كادر</div>
                    <div class="text-xl font-extrabold font-mono text-slate-900 leading-tight" id="od-members">0</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-xl p-2.5 shadow-xs">
                <span class="w-10 h-10 shrink-0 rounded-xl bg-amber-500/10 text-amber-700 flex items-center justify-center">
                    <i class="fa-solid fa-file-lines"></i>
                </span>
                <div class="min-w-0">
                    <div class="text-compact text-slate-500">وثائق</div>
                    <div class="text-xl font-extrabold font-mono text-slate-900 leading-tight" id="od-docs-num">0</div>
                </div>
            </div>
        </div>

        <div class="bg-slate-50/70 border border-slate-200/80 rounded-lg p-2.5 flex items-center gap-3">
            <div class="relative w-20 h-20 shrink-0 flex items-center justify-center">
                <svg id="od-gender-chart" class="w-20 h-20 -rotate-90" viewBox="0 0 36 36" role="img" aria-label="الجنس">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#e2e8f0" stroke-width="3"></circle>
                    <circle id="od-gender-ring-male" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-emerald-900 transition-[stroke-dasharray,stroke-dashoffset] duration-300" stroke-width="3"
                            stroke-dasharray="0 97.4" stroke-linecap="butt"></circle>
                    <circle id="od-gender-ring-female" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-emerald-600 transition-[stroke-dasharray,stroke-dashoffset] duration-300" stroke-width="3"
                            stroke-dasharray="0 97.4" stroke-linecap="butt"></circle>
                    <circle id="od-gender-ring-unknown" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-slate-400 transition-[stroke-dasharray,stroke-dashoffset] duration-300" stroke-width="3"
                            stroke-dasharray="0 97.4" stroke-dashoffset="0" stroke-linecap="butt"></circle>
                </svg>
                <span class="absolute text-center">
                    <span id="od-direct-total" class="block font-mono text-sm font-extrabold text-slate-800 leading-tight">0</span>
                    <span class="text-2xs-plus text-slate-500">الإجمالي</span>
                </span>
            </div>
            <div class="flex-1 min-w-0 space-y-1.5 text-compact">
                <div class="font-bold text-slate-700">الجنس</div>
                <div class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-1.5 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-emerald-900"></span>
                        ذكور
                    </span>
                    <span id="od-gender-male" class="font-mono font-bold text-slate-800">0</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-1.5 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                        إناث
                    </span>
                    <span id="od-gender-female" class="font-mono font-bold text-slate-800">0</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-1.5 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                        مجهول
                    </span>
                    <span id="od-gender-unknown" class="font-mono font-bold text-slate-800">0</span>
                </div>
            </div>
        </div>

        {{-- أيقونات التعديل والحذف البسيطة أسفل اللوحة --}}
        @perm('master_data.update|master_data.delete')
            <div class="mt-auto pt-2.5 border-t border-slate-100 flex items-center justify-end gap-1.5">
                @perm('master_data.update')
                    <x-button id="od-btn-edit"
                              onclick="openEditUnitFromDetail()"
                              variant="secondary" size="icon-md"
                              class="rounded-md border-slate-200 hover:border-primary hover:text-primary text-slate-600"
                              icon="fa-regular fa-pen-to-square text-sm"
                              title="تعديل بيانات الوحدة"
                              aria-label="تعديل بيانات الوحدة" />
                @endperm

                @perm('master_data.delete')
                    <form id="od-form-delete" method="POST" action="#" class="inline" data-confirm="تأكيد حذف هذه الوحدة؟">
                        @csrf @method('DELETE')
                        <x-button type="submit"
                                  variant="danger-outline" size="icon-md"
                                  class="rounded-md border-slate-200 hover:border-rose-400 text-slate-500 hover:text-rose-600"
                                  icon="fa-regular fa-trash-can text-sm"
                                  title="حذف الوحدة"
                                  aria-label="حذف الوحدة" />
                    </form>
                @endperm
            </div>
        @endperm
        </div>
    </div>

</div>
