<div id="archive-folder-explorer" class="flex-1 min-w-0 min-h-0 bg-white rounded-lg border border-slate-200 flex flex-col overflow-hidden">

    
    <div class="px-3 py-2 border-b border-slate-200 bg-white flex flex-wrap lg:flex-nowrap items-center justify-between gap-2 shrink-0 select-none">
        <div class="flex items-center gap-1.5 text-xs min-w-0">
            <i class="fa-solid fa-building-columns text-primary text-sm shrink-0"></i>
            <span class="font-extrabold text-slate-800 truncate">الهيكل التنظيمي للأرشيف</span>
            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10.5px] shrink-0"><?php echo e($faculties->count()); ?> جهة</span>
        </div>

        <div class="flex items-center gap-1.5 shrink-0">
            <div class="relative w-40 sm:w-48">
                <input type="text" id="archive-tree-search" placeholder="بحث في الوحدات..."
                       oninput="filterArchiveTree(this.value)"
                       class="w-full bg-slate-50 border border-slate-300 rounded-md pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
            </div>
            <button type="button" onclick="toggleAllArchiveNodes(true)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition" title="توسيع الكل">توسيع</button>
            <button type="button" onclick="toggleAllArchiveNodes(false)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition" title="طي الكل">طي</button>
        </div>
    </div>

    
    <div class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-2 text-xs" id="archive-tree-list">
        <?php if($faculties->count() > 0): ?>
            <ul class="space-y-0.5">
                <?php $__currentLoopData = $faculties; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fac): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $facDirectStaff = (int) ($staffCountsByUnit[$fac->organizational_unit_id] ?? 0);
                        $facStaff = $facDirectStaff + $fac->children->sum(fn ($d) => (int) ($staffCountsByUnit[$d->organizational_unit_id] ?? 0));
                        $facDocs = (int) ($docCountsByUnit[$fac->organizational_unit_id] ?? 0)
                            + $fac->children->sum(fn ($d) => (int) ($docCountsByUnit[$d->organizational_unit_id] ?? 0));
                    ?>
                    <li class="archive-unit-card"
                        data-search-text="<?php echo e($fac->unit_name_ar); ?> <?php echo e($fac->children->pluck('unit_name_ar')->implode(' ')); ?>">

                        
                        <div class="group flex items-center gap-2 px-2.5 py-1.5 rounded-md border border-transparent hover:bg-slate-50 transition-colors cursor-pointer select-none"
                             onclick="toggleArchiveUnitNode(this.querySelector('.archive-toggle-btn'))">
                            <button type="button"
                                    onclick="event.stopPropagation(); toggleArchiveUnitNode(this)"
                                    class="archive-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
                            <i class="fa-solid fa-building-columns text-primary text-xs shrink-0"></i>
                            <span class="font-bold text-slate-900 truncate"><?php echo e($fac->unit_name_ar); ?></span>
                            <span class="text-slate-400 font-normal text-[11px] shrink-0">
                                (<?php echo e($fac->children->count()); ?> <?php echo e($fac->children->count() === 1 ? 'قسم' : 'أقسام'); ?> · <?php echo e(number_format($facStaff)); ?> كادر · <?php echo e(number_format($facDocs)); ?> وثيقة)
                            </span>
                        </div>

                        
                        <ul class="archive-children-list hidden border-r border-slate-200 mr-5 pr-2 mt-0.5 mb-1 space-y-0.5">
                            <?php $__currentLoopData = $fac->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dept): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $deptStaff = (int) ($staffCountsByUnit[$dept->organizational_unit_id] ?? 0);
                                    $deptDocs = (int) ($docCountsByUnit[$dept->organizational_unit_id] ?? 0);
                                ?>
                                <li class="archive-dept-card" data-search-text="<?php echo e($dept->unit_name_ar); ?>">
                                    <div class="group flex items-center gap-2 px-2 py-1.5 rounded-md hover:bg-slate-50 transition-colors cursor-pointer select-none"
                                         onclick="toggleArchiveDeptEmployees(this.querySelector('.archive-dept-toggle-btn'), '<?php echo e($dept->organizational_unit_id); ?>')">
                                        <button type="button"
                                                onclick="event.stopPropagation(); toggleArchiveDeptEmployees(this, '<?php echo e($dept->organizational_unit_id); ?>')"
                                                class="archive-dept-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
                                        <i class="fa-solid fa-folder text-amber-500 text-xs shrink-0"></i>
                                        <span class="font-semibold text-slate-800 truncate"><?php echo e($dept->unit_name_ar); ?></span>
                                        <span class="text-slate-400 font-normal text-[11px] shrink-0">
                                            (<?php echo e(number_format($deptStaff)); ?> كادر · <?php echo e(number_format($deptDocs)); ?> وثيقة)
                                        </span>
                                    </div>

                                    
                                    <div class="archive-dept-employees hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-0.5"
                                         data-unit-id="<?php echo e($dept->organizational_unit_id); ?>"
                                         data-loaded="0"></div>
                                </li>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                            <?php if($fac->children->isEmpty() || $facDirectStaff > 0): ?>
                                <li class="archive-dept-card">
                                    <div class="group flex items-center gap-2 px-2 py-1.5 rounded-md hover:bg-slate-50 transition-colors cursor-pointer select-none"
                                         onclick="toggleArchiveDeptEmployees(this.querySelector('.archive-dept-toggle-btn'), '<?php echo e($fac->organizational_unit_id); ?>')">
                                        <button type="button"
                                                onclick="event.stopPropagation(); toggleArchiveDeptEmployees(this, '<?php echo e($fac->organizational_unit_id); ?>')"
                                                class="archive-dept-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm">+</button>
                                        <i class="fa-regular fa-folder-open text-slate-500 text-xs shrink-0"></i>
                                        <span class="font-semibold text-slate-700 truncate">كوادر <?php echo e($fac->unit_name_ar); ?></span>
                                        <span class="text-slate-400 font-normal text-[11px] shrink-0">(<?php echo e(number_format($facDirectStaff)); ?> كادر)</span>
                                    </div>
                                    <div class="archive-dept-employees hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-0.5"
                                         data-unit-id="<?php echo e($fac->organizational_unit_id); ?>"
                                         data-loaded="0"></div>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </ul>
        <?php else: ?>
            <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['title' => 'لا توجد وحدات تنظيمية متاحة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'لا توجد وحدات تنظيمية متاحة']); ?>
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

<script>
    function toggleArchiveUnitNode(btn) {
        if (!btn) return;
        const card = btn.closest('.archive-unit-card');
        const list = card?.querySelector('.archive-children-list');
        if (!list) return;
        const hidden = list.classList.contains('hidden');
        list.classList.toggle('hidden', !hidden);
        btn.textContent = hidden ? '−' : '+';
    }

    function toggleAllArchiveNodes(expand) {
        document.querySelectorAll('#archive-tree-list .archive-children-list').forEach(l => l.classList.toggle('hidden', !expand));
        document.querySelectorAll('#archive-tree-list .archive-toggle-btn').forEach(b => { b.textContent = expand ? '−' : '+'; });
        if (!expand) {
            document.querySelectorAll('#archive-tree-list .archive-dept-employees').forEach(d => d.classList.add('hidden'));
            document.querySelectorAll('#archive-tree-list .archive-dept-toggle-btn').forEach(b => { b.textContent = '+'; });
        }
    }

    function filterArchiveTree(query) {
        const ql = (query || '').trim().toLowerCase();
        document.querySelectorAll('#archive-tree-list .archive-unit-card').forEach(card => {
            const match = !ql || (card.dataset.searchText || '').toLowerCase().includes(ql);
            card.classList.toggle('hidden', !match);
            if (ql && match) {
                card.querySelector('.archive-children-list')?.classList.remove('hidden');
                const btn = card.querySelector('.archive-toggle-btn');
                if (btn) btn.textContent = '−';
            }
        });
    }

    async function toggleArchiveDeptEmployees(btn, unitId) {
        if (!btn) return;
        const deptCard = btn.closest('.archive-dept-card');
        const box = deptCard?.querySelector('.archive-dept-employees');
        if (!box) return;

        const isHidden = box.classList.contains('hidden');
        box.classList.toggle('hidden', !isHidden);
        btn.textContent = isHidden ? '−' : '+';

        if (isHidden && box.dataset.loaded !== '1') {
            await loadInlineUnitEmployees(box, unitId, 1, false);
        }
    }

    async function loadInlineUnitEmployees(box, unitId, page, append) {
        if (!append) {
            box.innerHTML = '<div class="py-1.5 px-2 text-[11px] text-slate-400">جاري تحميل ملفات الكوادر...</div>';
        }
        const url = '/archive/unit/' + encodeURIComponent(unitId) + '/employees?page=' + page;
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) {
            box.innerHTML = '<div class="py-1.5 px-2 text-[11px] text-rose-500">تعذر تحميل الملفات.</div>';
            return;
        }
        const payload = await res.json();
        box.dataset.loaded = '1';
        if (!append) box.innerHTML = '';

        box.querySelector('.archive-load-more-emp')?.remove();

        if ((!payload.data || payload.data.length === 0) && !append) {
            box.innerHTML = '<div class="py-1 px-2 text-[11px] text-slate-400 italic">لا توجد ملفات كوادر مسجلة في هذه الوحدة.</div>';
            return;
        }

        payload.data.forEach(emp => {
            const empWrap = document.createElement('div');
            empWrap.className = 'archive-emp-node';

            const row = document.createElement('div');
            row.className = 'flex items-center gap-2 px-2 py-1 rounded hover:bg-slate-50 cursor-pointer select-none';
            row.onclick = () => toggleInlineEmpDocs(empBtn, emp.employee_id);

            const empBtn = document.createElement('button');
            empBtn.type = 'button';
            empBtn.className = 'archive-emp-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-[11px] font-mono leading-none cursor-pointer shrink-0 rounded-sm';
            empBtn.textContent = '+';
            empBtn.onclick = (e) => { e.stopPropagation(); toggleInlineEmpDocs(empBtn, emp.employee_id); };

            const icon = document.createElement('i');
            icon.className = 'fa-regular fa-user text-primary text-[11px] shrink-0';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'font-bold text-slate-800 truncate';
            nameSpan.textContent = emp.full_name_ar;

            const metaSpan = document.createElement('span');
            metaSpan.className = 'text-[10.5px] text-slate-400 font-normal shrink-0';
            metaSpan.textContent = '(' + (emp.employee_number ? emp.employee_number + ' · ' : '') + emp.documents_count + ' وثيقة)';

            row.appendChild(empBtn);
            row.appendChild(icon);
            row.appendChild(nameSpan);
            row.appendChild(metaSpan);

            const docsBox = document.createElement('div');
            docsBox.className = 'archive-emp-docs hidden border-r border-slate-200 mr-4 pr-3 py-1 space-y-1';
            docsBox.dataset.loaded = '0';

            empWrap.appendChild(row);
            empWrap.appendChild(docsBox);
            box.appendChild(empWrap);
        });

        if (payload.current_page < payload.last_page) {
            const moreBtn = document.createElement('button');
            moreBtn.type = 'button';
            moreBtn.className = 'archive-load-more-emp text-[11px] font-bold text-primary hover:underline px-2 py-1 cursor-pointer';
            moreBtn.textContent = 'عرض المزيد (' + (payload.total - payload.current_page * 25) + ' متبقي)...';
            moreBtn.onclick = () => loadInlineUnitEmployees(box, unitId, payload.current_page + 1, true);
            box.appendChild(moreBtn);
        }
    }

    async function toggleInlineEmpDocs(btn, employeeId) {
        if (!btn) return;
        const empNode = btn.closest('.archive-emp-node');
        const docsBox = empNode?.querySelector('.archive-emp-docs');
        if (!docsBox) return;

        const isHidden = docsBox.classList.contains('hidden');
        docsBox.classList.toggle('hidden', !isHidden);
        btn.textContent = isHidden ? '−' : '+';

        if (isHidden && docsBox.dataset.loaded !== '1') {
            docsBox.innerHTML = '<div class="py-1 text-[11px] text-slate-400">جاري تحميل الوثائق...</div>';
            const res = await fetch('/archive/employee/' + encodeURIComponent(employeeId) + '/documents', { headers: { 'Accept': 'application/json' } });
            if (!res.ok) {
                docsBox.innerHTML = '<div class="py-1 text-[11px] text-rose-500">تعذر تحميل الوثائق.</div>';
                return;
            }
            const payload = await res.json();
            docsBox.dataset.loaded = '1';
            docsBox.innerHTML = '';

            const docs = payload.documents || [];
            if (docs.length === 0) {
                docsBox.innerHTML = '<div class="py-1 text-[11px] text-slate-400 italic">لا توجد وثائق مؤرشفة لهذا الكادر.</div>';
                return;
            }

            docs.forEach(d => {
                const dRow = document.createElement('div');
                dRow.className = 'flex items-center justify-between gap-2 px-2 py-1 rounded border border-slate-100 bg-slate-50/40 hover:bg-slate-50 text-[11px]';

                const left = document.createElement('div');
                left.className = 'min-w-0 flex items-center gap-1.5 flex-1';
                left.innerHTML = '<i class="fa-regular fa-file-lines text-slate-400 shrink-0"></i>';
                const t = document.createElement('span');
                t.className = 'font-semibold text-slate-800 truncate';
                t.textContent = d.document_title;
                const tag = document.createElement('span');
                tag.className = 'text-[10px] text-slate-500 bg-white border border-slate-200 px-1.5 py-0.2 rounded shrink-0';
                tag.textContent = d.type_name;
                const dt = document.createElement('span');
                dt.className = 'text-[10px] text-slate-400 font-mono shrink-0';
                dt.textContent = d.doc_date + (d.has_file ? ' · ' + d.size_kb + 'KB' : ' · ورقي');

                left.appendChild(t);
                left.appendChild(tag);
                left.appendChild(dt);

                const acts = document.createElement('div');
                acts.className = 'flex items-center gap-1 shrink-0';
                if (d.viewer && d.preview_url) {
                    const vLink = document.createElement('a');
                    vLink.href = d.preview_url;
                    vLink.setAttribute('data-doc-viewer', JSON.stringify(d.viewer));
                    vLink.className = 'px-2 py-0.5 rounded bg-white border border-slate-200 text-primary hover:bg-primary hover:text-white font-bold transition';
                    vLink.textContent = 'معاينة';
                    acts.appendChild(vLink);
                }
                if (d.download_url) {
                    const dlLink = document.createElement('a');
                    dlLink.href = d.download_url;
                    dlLink.className = 'px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600 hover:text-primary';
                    dlLink.innerHTML = '<i class="fa-solid fa-download"></i>';
                    acts.appendChild(dlLink);
                }

                dRow.appendChild(left);
                dRow.appendChild(acts);
                docsBox.appendChild(dRow);
            });
        }
    }
</script>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/archive/partials/_folder_tree.blade.php ENDPATH**/ ?>