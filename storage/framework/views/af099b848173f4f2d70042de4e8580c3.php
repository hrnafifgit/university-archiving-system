<div id="md-panel-org_units" data-tab-panel="org_units" class="<?php echo e($tab === 'org_units' ? '' : 'hidden'); ?> flex-1 min-h-0 flex flex-col lg:flex-row gap-1.5 overflow-hidden">

    
    <div class="flex-1 min-w-0 min-h-0 bg-white rounded-lg border border-slate-200 shadow-xs flex flex-col overflow-hidden">

        
        <div class="px-3 py-2 border-b border-slate-200 bg-white flex flex-wrap lg:flex-nowrap items-center justify-between gap-2 shrink-0 select-none">
            <div class="flex items-center gap-1.5 text-xs min-w-0">
                <i class="fa-solid fa-building-columns text-primary text-sm shrink-0"></i>
                <span class="font-extrabold text-slate-800 truncate"><?php echo e($rootUniv ? $rootUniv->unit_name_ar : 'الهيكل التنظيمي'); ?></span>
                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10.5px] shrink-0"><?php echo e($faculties->count()); ?> جهة</span>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <div class="relative w-40 sm:w-44">
                    <input type="text" id="org-tree-search" placeholder="بحث..."
                           oninput="filterOrgTree(this.value)"
                           class="w-full bg-slate-50 border border-slate-300 rounded-md pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>
                <button type="button" onclick="toggleAllOrgNodes(true)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition" title="توسيع الكل">توسيع</button>
                <button type="button" onclick="toggleAllOrgNodes(false)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition" title="طي الكل">طي</button>
                <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
                    <button type="button" onclick="openModal('modal-add-unit')" class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded-md text-xs font-bold flex items-center gap-1 cursor-pointer transition shrink-0">
                        <i class="fa-solid fa-plus text-[10px]"></i> إضافة جهة
                    </button>
                <?php endif; ?>
            </div>
        </div>

        
        <?php
            $totalUnivMembers = max(1, (int) $faculties->sum(fn ($f) => ($f->unit_assignments_count ?? 0) + $f->children->sum('unit_assignments_count')));
            $totalUnivDocs = max(1, (int) $faculties->sum(fn ($f) => ($docCountsByUnit[$f->organizational_unit_id] ?? 0) + $f->children->sum(fn ($d) => $docCountsByUnit[$d->organizational_unit_id] ?? 0)));
        ?>
        <div class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-2 text-xs" id="org-tree-list">
            <?php if($faculties->count() > 0): ?>
                <ul class="space-y-0.5">
                    <?php $__currentLoopData = $faculties; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fac): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php
                            $facTotalMembers = ($fac->unit_assignments_count ?? 0) + $fac->children->sum('unit_assignments_count');
                            $facTotalDocs = ($docCountsByUnit[$fac->organizational_unit_id] ?? 0)
                                + $fac->children->sum(fn ($d) => $docCountsByUnit[$d->organizational_unit_id] ?? 0);
                            $childrenStats = $fac->children->map(fn ($d) => [
                                'name' => $d->unit_name_ar,
                                'members' => (int) ($d->unit_assignments_count ?? 0),
                                'docs' => (int) ($docCountsByUnit[$d->organizational_unit_id] ?? 0),
                            ])->sortByDesc('members')->take(5)->values()->all();
                            $facPayload = [
                                'id'             => $fac->organizational_unit_id,
                                'unit_name_ar'   => $fac->unit_name_ar,
                                'unit_name_en'   => $fac->unit_name_en,
                                'unit_code'      => $fac->unit_code,
                                'unit_type'      => $fac->unit_type,
                                'parent_name'    => $rootUniv ? $rootUniv->unit_name_ar : '—',
                                'parent_unit_id' => $fac->parent_unit_id,
                                'is_active'      => (bool) $fac->is_active,
                                'children_count' => $fac->children_count,
                                'members_count'  => $facTotalMembers,
                                'docs_count'     => $facTotalDocs,
                                'total_univ_members' => $totalUnivMembers,
                                'total_univ_docs'    => $totalUnivDocs,
                                'children_stats'     => $childrenStats,
                                'update_url'     => route('master_data.units.update', $fac->organizational_unit_id),
                                'destroy_url'    => route('master_data.units.destroy', $fac->organizational_unit_id),
                                'employees_url'  => route('employees.index', ['college_id' => $fac->organizational_unit_id]),
                                'add_employee_url' => route('employees.create', ['unit_id' => $fac->organizational_unit_id]),
                                'archive_url'    => route('archive.index', ['unit_id' => $fac->organizational_unit_id]),
                            ];
                        ?>
                        <li class="org-unit-card"
                            data-search-text="<?php echo e($fac->unit_name_ar); ?> <?php echo e($fac->unit_name_en); ?> <?php echo e($fac->unit_code); ?> <?php echo e($fac->children->pluck('unit_name_ar')->implode(' ')); ?>">

                            
                            <div class="org-row group flex items-center gap-2 px-2.5 py-1.5 rounded-md border border-transparent hover:bg-slate-50 transition-colors cursor-pointer select-none"
                                 data-unit="<?php echo e(json_encode($facPayload, JSON_UNESCAPED_UNICODE)); ?>"
                                 onclick="selectOrgUnit(this)">
                                <button type="button"
                                        onclick="event.stopPropagation(); toggleOrgNode(this)"
                                        class="org-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
                                <i class="org-folder-icon fa-solid fa-building-columns text-primary text-xs shrink-0"></i>
                                <span class="font-bold text-slate-900 truncate"><?php echo e($fac->unit_name_ar); ?></span>
                                <span class="text-slate-400 font-normal text-[11px] shrink-0">
                                    (<?php echo e($fac->children_count); ?> <?php echo e($fac->children_count == 1 ? 'قسم' : 'أقسام'); ?> · <?php echo e($facTotalMembers); ?> كادر)
                                </span>
                                <?php if(!$fac->is_active): ?>
                                    <span class="text-[10px] text-rose-600 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded shrink-0">معطلة</span>
                                <?php endif; ?>
                                <div class="mr-auto flex items-center gap-1 shrink-0 opacity-0 group-hover:opacity-100 transition-opacity" onclick="event.stopPropagation()">
                                    <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
                                        <button type="button"
                                                onclick="openAddDepartmentModal('<?php echo e($fac->organizational_unit_id); ?>')"
                                                class="px-2 py-0.5 rounded bg-primary hover:bg-primary-dark text-white text-[10.5px] font-bold inline-flex items-center gap-1 cursor-pointer transition"
                                                title="إضافة قسم فرعي">
                                            <i class="fa-solid fa-plus text-[9px]"></i> قسم
                                        </button>
                                    <?php endif; ?>
                                    <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                        <button type="button"
                                                onclick="selectOrgUnit(this.closest('.org-row')); openEditUnitFromDetail()"
                                                class="p-1 px-1.5 rounded bg-white hover:bg-slate-100 text-slate-600 hover:text-primary border border-slate-200 text-[11px] cursor-pointer transition"
                                                title="تعديل">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                    <?php endif; ?>
                                    <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                        <button type="button"
                                                onclick="deleteOrgUnitRow(this.closest('.org-row'))"
                                                class="p-1 px-1.5 rounded bg-white hover:bg-rose-50 text-slate-500 hover:text-rose-600 border border-slate-200 hover:border-rose-300 text-[11px] cursor-pointer transition"
                                                title="حذف">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            
                            <ul class="dept-list hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-1">
                                <?php $__empty_1 = true; $__currentLoopData = $fac->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dept): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <?php
                                        $deptMembers = $dept->unit_assignments_count ?? 0;
                                        $deptDocs = $docCountsByUnit[$dept->organizational_unit_id] ?? 0;
                                        $deptPayload = [
                                            'id'             => $dept->organizational_unit_id,
                                            'unit_name_ar'   => $dept->unit_name_ar,
                                            'unit_name_en'   => $dept->unit_name_en,
                                            'unit_code'      => $dept->unit_code,
                                            'unit_type'      => $dept->unit_type,
                                            'parent_name'    => $fac->unit_name_ar,
                                            'parent_unit_id' => $dept->parent_unit_id,
                                            'is_active'      => (bool) $dept->is_active,
                                            'children_count' => 0,
                                            'members_count'  => $deptMembers,
                                            'docs_count'     => $deptDocs,
                                            'total_univ_members' => $totalUnivMembers,
                                            'total_univ_docs'    => $totalUnivDocs,
                                            'children_stats'     => [],
                                            'update_url'     => route('master_data.units.update', $dept->organizational_unit_id),
                                            'destroy_url'    => route('master_data.units.destroy', $dept->organizational_unit_id),
                                            'employees_url'  => route('employees.index', ['unit_id' => $dept->organizational_unit_id]),
                                            'add_employee_url' => route('employees.create', ['unit_id' => $dept->organizational_unit_id]),
                                            'archive_url'    => route('archive.index', ['unit_id' => $dept->organizational_unit_id]),
                                        ];
                                    ?>
                                    <li class="org-dept-node" data-dept-text="<?php echo e($dept->unit_name_ar); ?> <?php echo e($dept->unit_name_en); ?> <?php echo e($dept->unit_code); ?>">
                                        <div class="org-dept-row org-row group flex items-center gap-2 px-2.5 py-1.5 rounded-md border border-transparent hover:bg-slate-50 transition cursor-pointer select-none"
                                             data-unit="<?php echo e(json_encode($deptPayload, JSON_UNESCAPED_UNICODE)); ?>"
                                             onclick="selectOrgUnit(this)">
                                            <button type="button"
                                                    onclick="event.stopPropagation(); toggleDeptNode(this)"
                                                    class="dept-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
                                            <i class="dept-folder-icon fa-solid fa-folder text-amber-500 text-xs shrink-0"></i>
                                            <span class="font-semibold <?php echo e($dept->is_active ? 'text-slate-800' : 'text-slate-400 line-through'); ?> truncate"><?php echo e($dept->unit_name_ar); ?></span>
                                            <span class="text-slate-400 font-normal text-[11px] shrink-0">(<?php echo e($deptMembers); ?> كادر)</span>
                                            <?php if(!$dept->is_active): ?>
                                                <span class="text-[10px] text-rose-600 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded shrink-0">معطل</span>
                                            <?php endif; ?>
                                            <div class="mr-auto flex items-center gap-1 shrink-0 opacity-0 group-hover:opacity-100 transition-opacity" onclick="event.stopPropagation()">
                                                <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                                    <button type="button"
                                                            onclick="selectOrgUnit(this.closest('.org-row')); openEditUnitFromDetail()"
                                                            class="p-1 px-1.5 rounded bg-white hover:bg-slate-100 text-slate-600 hover:text-primary border border-slate-200 text-[11px] cursor-pointer transition"
                                                            title="تعديل القسم">
                                                        <i class="fa-solid fa-pen-to-square"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                                    <button type="button"
                                                            onclick="deleteOrgUnitRow(this.closest('.org-row'))"
                                                            class="p-1 px-1.5 rounded bg-white hover:bg-rose-50 text-slate-500 hover:text-rose-600 border border-slate-200 hover:border-rose-300 text-[11px] cursor-pointer transition"
                                                            title="حذف القسم">
                                                        <i class="fa-solid fa-trash-can"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        
                                        <?php
                                            $uStats = $staffStatsByUnit[$dept->organizational_unit_id] ?? null;
                                            $deptActiveTotal = (int) ($uStats->active_total ?? $deptMembers);
                                            $deptAcademic = (int) ($uStats->academic_count ?? 0);
                                            $deptAdminAndContractor = (int) ($uStats->admin_count ?? 0) + (int) ($uStats->contractor_count ?? 0);
                                        ?>
                                        <div class="dept-actions-list hidden border-r border-slate-200 mr-4 pr-3 py-1.5 space-y-1.5">
                                            <?php
                                                $barTotal = max(1, $deptActiveTotal);
                                                $acadPct = round(($deptAcademic / $barTotal) * 100);
                                                $otherPct = max(0, 100 - $acadPct);
                                            ?>
                                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-600">
                                                <span class="inline-flex items-center gap-1">
                                                    <i class="fa-solid fa-users text-slate-400 text-[10px]"></i>
                                                    <span>الكادر</span>
                                                    <strong class="font-mono text-slate-900"><?php echo e($deptActiveTotal); ?></strong>
                                                </span>
                                                <span class="inline-flex items-center gap-1">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-primary"></span>
                                                    <span>أكاديمي</span>
                                                    <strong class="font-mono text-primary"><?php echo e($deptAcademic); ?></strong>
                                                </span>
                                                <span class="inline-flex items-center gap-1">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                                    <span>إداري/متعاقد</span>
                                                    <strong class="font-mono text-slate-800"><?php echo e($deptAdminAndContractor); ?></strong>
                                                </span>
                                                <span class="inline-flex items-center gap-1">
                                                    <i class="fa-regular fa-file-lines text-amber-500 text-[10px]"></i>
                                                    <span>الوثائق</span>
                                                    <strong class="font-mono text-amber-700"><?php echo e($deptDocs); ?></strong>
                                                </span>
                                            </div>
                                            <?php if($deptActiveTotal > 0): ?>
                                                <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden flex">
                                                    <div class="h-full bg-primary" style="width: <?php echo e($acadPct); ?>%" title="أكاديمي: <?php echo e($acadPct); ?>%"></div>
                                                    <div class="h-full bg-slate-400" style="width: <?php echo e($otherPct); ?>%" title="إداري/متعاقد: <?php echo e($otherPct); ?>%"></div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <li class="px-2.5 py-1 text-[11px] text-slate-400 italic">
                                        لا توجد أقسام فرعية مسجلة تحت هذه الوحدة حتى الآن.
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ul>
            <?php else: ?>
                <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['title' => 'لا توجد كليات أو وحدات تنظيمية مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'لا توجد كليات أو وحدات تنظيمية مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    
    <div id="org-detail-panel"
         class="hidden w-full lg:w-72 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-3.5 overflow-y-auto no-scrollbar flex flex-col gap-3 min-h-0 text-xs">

        
        <div class="pb-2 border-b border-slate-100">
            <div class="font-extrabold text-slate-900 text-sm leading-snug w-full truncate" id="od-name">—</div>
        </div>

        
        <div class="grid grid-cols-3 gap-1.5 text-center">
            <div class="bg-slate-50 border border-slate-200/80 rounded-md p-2">
                <div class="text-base font-extrabold font-mono text-slate-900 leading-none" id="od-members">0</div>
                <div class="text-[10.5px] text-slate-500 mt-1">الكادر</div>
            </div>
            <div id="od-children-card" class="bg-slate-50 border border-slate-200/80 rounded-md p-2">
                <div class="text-base font-extrabold font-mono text-slate-900 leading-none" id="od-children">0</div>
                <div class="text-[10.5px] text-slate-500 mt-1">الأقسام</div>
            </div>
            <div class="bg-slate-50 border border-slate-200/80 rounded-md p-2">
                <div class="text-base font-extrabold font-mono text-slate-900 leading-none" id="od-docs-num">0</div>
                <div class="text-[10.5px] text-slate-500 mt-1">الوثائق</div>
            </div>
        </div>

        
        <div class="bg-slate-50/70 border border-slate-200/80 rounded-lg p-2.5 flex items-center gap-3">
            <div class="relative w-14 h-14 shrink-0 flex items-center justify-center">
                <svg class="w-14 h-14 -rotate-90" viewBox="0 0 36 36">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#e2e8f0" stroke-width="3"></circle>
                    <circle id="od-ring-circle" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-primary transition-all duration-300" stroke-width="3"
                            stroke-dasharray="97.4" stroke-dashoffset="97.4" stroke-linecap="round"></circle>
                </svg>
                <span id="od-members-pct" class="absolute font-mono text-[10.5px] font-extrabold text-slate-800">0%</span>
            </div>
            <div class="flex-1 min-w-0 space-y-2 text-[11px]">
                <div>
                    <div class="flex items-center justify-between text-slate-600 mb-0.5">
                        <span>حصة الكادر</span>
                        <span class="font-mono font-bold text-slate-800" id="od-members-pct-label">0%</span>
                    </div>
                    <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                        <div id="od-bar-members" class="h-full bg-primary rounded-full transition-all duration-300" style="width: 0%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex items-center justify-between text-slate-600 mb-0.5">
                        <span>حصة الأرشيف</span>
                        <span class="font-mono font-bold text-slate-800" id="od-docs-pct-label">0%</span>
                    </div>
                    <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                        <div id="od-bar-docs" class="h-full bg-amber-500 rounded-full transition-all duration-300" style="width: 0%"></div>
                    </div>
                </div>
            </div>
        </div>

        
        <div id="od-dept-chart-wrap" class="hidden bg-white border border-slate-200/80 rounded-lg p-2.5 space-y-1.5">
            <div class="text-[11px] font-bold text-slate-700 flex items-center justify-between">
                <span>توزيع الكادر بالأقسام</span>
                <i class="fa-solid fa-chart-bar text-primary text-[10px]"></i>
            </div>
            <div id="od-dept-chart" class="space-y-1.5"></div>
        </div>

        
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update') || ($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
            <div class="mt-auto pt-2.5 border-t border-slate-100 flex items-center justify-end gap-1.5">
                <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                    <button type="button"
                            id="od-btn-edit"
                            onclick="openEditUnitFromDetail()"
                            title="تعديل بيانات الوحدة"
                            aria-label="تعديل بيانات الوحدة"
                            class="w-8 h-8 rounded-md bg-white border border-slate-200 hover:border-primary hover:text-primary text-slate-600 flex items-center justify-center transition cursor-pointer">
                        <i class="fa-regular fa-pen-to-square text-sm"></i>
                    </button>
                <?php endif; ?>

                <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                    <form id="od-form-delete" method="POST" action="#" class="inline" onsubmit="return confirm('تأكيد حذف هذه الوحدة؟')">
                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                        <button type="submit"
                                title="حذف الوحدة"
                                aria-label="حذف الوحدة"
                                class="w-8 h-8 rounded-md bg-white border border-slate-200 hover:border-rose-400 hover:text-rose-600 hover:bg-rose-50 text-slate-500 flex items-center justify-center transition cursor-pointer">
                            <i class="fa-regular fa-trash-can text-sm"></i>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

</div>

<script>
    /* ======================================================
       Org-Tree: toggle expand/collapse
    ====================================================== */
    function setOrgNodeExpanded(card, expanded) {
        const list = card.querySelector('.dept-list');
        const btn  = card.querySelector('.org-toggle-btn');
        if (list) list.classList.toggle('hidden', !expanded);
        if (btn)  btn.textContent = expanded ? '−' : '+';
        if (!expanded) {
            card.querySelectorAll('.org-dept-node').forEach(d => setDeptNodeExpanded(d, false));
        }
    }

    function toggleOrgNode(btn) {
        const card = btn ? btn.closest('.org-unit-card') : null;
        const list = card ? card.querySelector('.dept-list') : null;
        if (!card || !list) return;
        setOrgNodeExpanded(card, list.classList.contains('hidden'));
    }

    function setDeptNodeExpanded(deptNode, expanded) {
        const list = deptNode.querySelector('.dept-actions-list');
        const btn  = deptNode.querySelector('.dept-toggle-btn');
        const icon = deptNode.querySelector('.dept-folder-icon');
        if (list) list.classList.toggle('hidden', !expanded);
        if (btn)  btn.textContent = expanded ? '−' : '+';
        if (icon) {
            icon.classList.toggle('fa-folder-open', expanded);
            icon.classList.toggle('fa-folder',      !expanded);
        }
    }

    function toggleDeptNode(btn) {
        const deptNode = btn ? btn.closest('.org-dept-node') : null;
        const list     = deptNode ? deptNode.querySelector('.dept-actions-list') : null;
        if (!deptNode || !list) return;
        setDeptNodeExpanded(deptNode, list.classList.contains('hidden'));
    }

    function toggleAllOrgNodes(expanded) {
        document.querySelectorAll('.org-unit-card').forEach(function (card) {
            setOrgNodeExpanded(card, expanded);
        });
    }

    /* ======================================================
       Org-Tree: search / filter
    ====================================================== */
    function filterOrgTree(query) {
        const q = (query || '').trim().toLowerCase();
        document.querySelectorAll('.org-unit-card').forEach(function (card) {
            const text = (card.getAttribute('data-search-text') || '').toLowerCase();
            const matchCard = q === '' || text.includes(q);
            card.classList.toggle('hidden', !matchCard);
            if (q !== '' && matchCard) setOrgNodeExpanded(card, true);
        });
    }

    /* ======================================================
       Org-Tree: selection & detail panel
    ====================================================== */
    let _orgSelected = null;

    function selectOrgUnit(rowEl, payloadArg) {
        let payload = payloadArg;
        if (!payload && rowEl) {
            try {
                payload = JSON.parse(rowEl.getAttribute('data-unit') || '{}');
            } catch (e) {
                payload = {};
            }
        }
        if (!payload || !payload.id) return;

        document.querySelectorAll('.org-row').forEach(r => {
            r.classList.remove('bg-primary/5', 'border-primary/30');
            r.classList.add('border-transparent');
        });

        rowEl.classList.remove('border-transparent');
        rowEl.classList.add('bg-primary/5', 'border-primary/30');

        const card = rowEl.closest('.org-unit-card');
        if (card && !rowEl.classList.contains('org-dept-row')) {
            setOrgNodeExpanded(card, true);
        }

        const deptNode = rowEl.closest('.org-dept-node');
        if (deptNode) {
            setDeptNodeExpanded(deptNode, true);
        }

        _orgSelected = payload;
        populateDetailPanel(payload);

        const panel = document.getElementById('org-detail-panel');
        if (panel) panel.classList.remove('hidden');
    }

    function openAddDepartmentModal(parentUnitId) {
        const modal = document.getElementById('modal-add-unit');
        if (modal) {
            const parentSelect = modal.querySelector('select[name="parent_unit_id"]');
            const typeSelect   = modal.querySelector('select[name="unit_type"]');
            if (parentSelect && parentUnitId) parentSelect.value = parentUnitId;
            if (typeSelect) typeSelect.value = 'department';
        }
        openModal('modal-add-unit');
    }

    document.addEventListener('DOMContentLoaded', function () {
        const firstRow = document.querySelector('#org-tree-list .org-unit-card > .org-row');
        if (firstRow) {
            selectOrgUnit(firstRow);
        }
    });

    function populateDetailPanel(d) {
        const typeLabel = formatUnitType(d.unit_type);
        const members = Number(d.members_count ?? 0);
        const docs = Number(d.docs_count ?? 0);
        const totalM = Math.max(1, Number(d.total_univ_members ?? 1));
        const totalD = Math.max(1, Number(d.total_univ_docs ?? 1));
        const mPct = Math.min(100, Math.round((members / totalM) * 100));
        const dPct = Math.min(100, Math.round((docs / totalD) * 100));

        setText('od-name',        d.unit_name_ar || '—');
        setText('od-parent-sub',  d.parent_name  || '—');
        setText('od-members',     String(members));
        setText('od-children',    String(d.children_count ?? 0));
        setText('od-docs-num',    String(docs));
        setText('od-code',        d.unit_code || '—');
        setText('od-archive-label', 'ملفات وأرشيف ' + (d.unit_name_ar || 'الوحدة'));

        setText('od-members-pct', mPct + '%');
        setText('od-members-pct-label', mPct + '%');
        setText('od-docs-pct-label', dPct + '%');

        const ring = document.getElementById('od-ring-circle');
        if (ring) {
            const circ = 97.4;
            ring.style.strokeDashoffset = String(circ - (circ * mPct / 100));
        }
        const barM = document.getElementById('od-bar-members');
        if (barM) barM.style.width = mPct + '%';
        const barD = document.getElementById('od-bar-docs');
        if (barD) barD.style.width = dPct + '%';

        const childrenCard = document.getElementById('od-children-card');
        if (childrenCard) {
            childrenCard.classList.toggle('opacity-50', d.unit_type === 'department');
        }

        const chartWrap = document.getElementById('od-dept-chart-wrap');
        const chartEl = document.getElementById('od-dept-chart');
        const stats = Array.isArray(d.children_stats) ? d.children_stats : [];
        if (chartWrap && chartEl) {
            chartEl.innerHTML = '';
            if (stats.length > 0) {
                const maxM = Math.max(1, ...stats.map(s => Number(s.members || 0)));
                stats.forEach(s => {
                    const w = Math.round((Number(s.members || 0) / maxM) * 100);
                    const item = document.createElement('div');
                    item.className = 'text-[10.5px]';
                    item.innerHTML = `
                        <div class="flex items-center justify-between gap-2 text-slate-600 mb-0.5">
                            <span class="truncate">${s.name}</span>
                            <span class="font-mono font-bold text-slate-800 shrink-0">${s.members}</span>
                        </div>
                        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full bg-primary/80 rounded-full" style="width: ${w}%"></div>
                        </div>
                    `;
                    chartEl.appendChild(item);
                });
                chartWrap.classList.remove('hidden');
            } else {
                chartWrap.classList.add('hidden');
            }
        }

        const typeBadge = document.getElementById('od-type-badge');
        if (typeBadge) typeBadge.textContent = typeLabel;

        const statusBadge = document.getElementById('od-status-badge');
        const statusText  = document.getElementById('od-status-text');
        if (statusBadge) {
            if (d.is_active) {
                statusBadge.textContent = 'نشط';
                statusBadge.className = 'px-2 py-0.5 rounded text-[10.5px] font-semibold border border-emerald-200 bg-emerald-50 text-emerald-700 shrink-0';
            } else {
                statusBadge.textContent = 'معطل';
                statusBadge.className = 'px-2 py-0.5 rounded text-[10.5px] font-semibold border border-rose-200 bg-rose-50 text-rose-700 shrink-0';
            }
        }
        if (statusText) {
            if (d.is_active) {
                statusText.className = 'font-semibold text-[11px] text-emerald-700 flex items-center gap-1.5';
                statusText.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span> نشط ومعتمد';
            } else {
                statusText.className = 'font-semibold text-[11px] text-rose-600 flex items-center gap-1.5';
                statusText.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-rose-500 inline-block"></span> معطل';
            }
        }

        setHref('od-link-employees',    d.employees_url    || '#');
        setHref('od-link-add-employee', d.add_employee_url || '#');
        setHref('od-link-archive',      d.archive_url      || '#');

        const editBtn = document.getElementById('od-btn-edit');
        if (editBtn) {
            editBtn.dataset.updateUrl = d.update_url;
            editBtn.dataset.payload   = JSON.stringify({
                unit_name_ar:   d.unit_name_ar,
                unit_name_en:   d.unit_name_en,
                unit_code:      d.unit_code,
                unit_type:      d.unit_type,
                parent_unit_id: d.parent_unit_id,
                is_active:      d.is_active,
            });
        }

        const deleteForm = document.getElementById('od-form-delete');
        if (deleteForm) deleteForm.action = d.destroy_url || '#';
    }

    function openEditUnitFromDetail() {
        const btn = document.getElementById('od-btn-edit');
        if (btn) openEditUnit(btn);
    }

    function deleteOrgUnitRow(rowEl) {
        if (!rowEl) return;
        selectOrgUnit(rowEl);
        const form = document.getElementById('od-form-delete');
        const name = (_orgSelected && _orgSelected.unit_name_ar) ? _orgSelected.unit_name_ar : 'هذه الوحدة';
        if (form && confirm('تأكيد حذف [' + name + ']؟')) {
            form.submit();
        }
    }

    function clearOrgSelection() {
        _orgSelected = null;
        document.querySelectorAll('.org-row').forEach(r => {
            r.classList.remove('bg-primary/5', 'border-primary/30');
            r.classList.add('border-transparent');
        });
        const panel = document.getElementById('org-detail-panel');
        if (panel) panel.classList.add('hidden');
    }

    /* ======================================================
       Helpers
    ====================================================== */
    function setText(id, text) {
        const el = document.getElementById(id);
        if (el) el.textContent = text;
    }
    function setHref(id, href) {
        const el = document.getElementById(id);
        if (el) el.href = href;
    }
    function formatUnitType(type) {
        const map = {
            faculty:        'كلية',
            college:        'كلية',
            department:     'قسم أكاديمي',
            center:         'مركز',
            institute:      'معهد',
            administration: 'إدارة',
            office:         'مكتب',
            unit:           'وحدة',
            university:     'جامعة',
        };
        return map[type] || type || '—';
    }
</script>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\master_data\partials\_org_tree.blade.php ENDPATH**/ ?>