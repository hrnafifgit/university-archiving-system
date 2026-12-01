<?php $__env->startSection('title', 'جامعة إب - مصفوفة اكتمال الأرشيف الرقمي والوثائق الناقصة'); ?>

<?php $__env->startSection('content'); ?>
<div id="archive-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-2 pb-4 lg:pb-1 transition-opacity duration-150">

    <?php echo $__env->make('archive.partials._tabs_bar', ['activeArchiveTab' => 'compliance'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 shrink-0">
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-2xs">
            <div class="text-[11px] text-slate-500 font-semibold">إجمالي الكادر</div>
            <div class="text-lg font-extrabold text-slate-900 font-mono mt-0.5"><?php echo e(number_format($summary['total_employees'])); ?></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-2xs">
            <div class="text-[11px] text-slate-500 font-semibold">مكتملة (4/4)</div>
            <div class="text-lg font-extrabold text-emerald-700 font-mono mt-0.5"><?php echo e(number_format($summary['complete_count'])); ?></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-2xs">
            <div class="text-[11px] text-slate-500 font-semibold">جزئية</div>
            <div class="text-lg font-extrabold text-amber-700 font-mono mt-0.5"><?php echo e(number_format($summary['partial_count'])); ?></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-2xs">
            <div class="text-[11px] text-slate-500 font-semibold">بدون وثائق</div>
            <div class="text-lg font-extrabold text-rose-700 font-mono mt-0.5"><?php echo e(number_format($summary['empty_count'])); ?></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-2xs col-span-2 sm:col-span-1">
            <div class="text-[11px] text-slate-500 font-semibold">نسبة الاكتمال</div>
            <div class="flex items-center gap-2 mt-1">
                <span class="text-lg font-extrabold text-primary font-mono"><?php echo e($summary['avg_completion_pct']); ?>%</span>
                <div class="flex-1 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full bg-primary transition-all" style="width: <?php echo e($summary['avg_completion_pct']); ?>%"></div>
                </div>
            </div>
        </div>
    </div>

    
    <?php if(count($unitBreakdown) > 0): ?>
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-2xs shrink-0">
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <span class="text-xs font-extrabold text-slate-800">الاكتمال حسب الوحدة</span>
                <?php if(request()->filled('unit_id')): ?>
                    <a href="<?php echo e(route('archive.compliance', request()->except('unit_id', 'page'))); ?>"
                       class="text-[11px] font-bold text-primary hover:underline inline-flex items-center gap-1">
                        <i class="fa-solid fa-xmark"></i> كل الوحدات
                    </a>
                <?php endif; ?>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 max-h-32 overflow-y-auto pl-1">
                <?php $__currentLoopData = $unitBreakdown; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ub): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $isCurrentUnit = $ub['unit_id'] && request('unit_id') === $ub['unit_id'];
                        $barColor = $ub['avg_completion_pct'] >= 75 ? 'bg-emerald-500' : ($ub['avg_completion_pct'] >= 40 ? 'bg-amber-500' : 'bg-rose-500');
                    ?>
                    <a href="<?php echo e($ub['unit_id'] ? route('archive.compliance', array_merge(request()->except('page'), ['unit_id' => $isCurrentUnit ? null : $ub['unit_id']])) : '#'); ?>"
                       class="block p-2 rounded-lg border text-xs transition <?php echo e($isCurrentUnit ? 'bg-primary-surface border-primary' : 'bg-slate-50/70 hover:bg-slate-100 border-slate-200'); ?>">
                        <div class="flex items-center justify-between gap-2 font-bold text-slate-800">
                            <span class="truncate"><?php echo e($ub['unit_name']); ?></span>
                            <span class="font-mono shrink-0 text-[11px] <?php echo e($ub['avg_completion_pct'] >= 75 ? 'text-emerald-700' : ($ub['avg_completion_pct'] >= 40 ? 'text-amber-700' : 'text-rose-700')); ?>"><?php echo e($ub['avg_completion_pct']); ?>%</span>
                        </div>
                        <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden my-1">
                            <div class="h-full <?php echo e($barColor); ?>" style="width: <?php echo e($ub['avg_completion_pct']); ?>%"></div>
                        </div>
                        <div class="flex items-center justify-between text-[10px] text-slate-500 font-mono">
                            <span>كادر: <?php echo e($ub['employees_count']); ?></span>
                            <span>مكتمل: <?php echo e($ub['complete_count']); ?> | فارغ: <?php echo e($ub['empty_count']); ?></span>
                        </div>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </div>
    <?php endif; ?>

    
    <form method="GET" action="<?php echo e(route('archive.compliance')); ?>" class="bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2 text-xs shrink-0 select-none">
        <div class="relative">
            <input type="text" name="search" value="<?php echo e(request('search')); ?>" data-auto-filter
                   placeholder="بحث بالاسم أو الرقم الوظيفي..."
                   class="w-full bg-slate-50 border border-slate-300 px-3 py-1.5 pr-8 text-xs rounded-md focus:outline-none focus:border-primary focus:bg-white">
            <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
        </div>

        <select name="unit_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
            <option value="">-- كافة الوحدات --</option>
            <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($u->organizational_unit_id); ?>" <?php echo e(request('unit_id') === $u->organizational_unit_id ? 'selected' : ''); ?>>
                    <?php echo e($u->unit_name_ar); ?>

                </option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>

        <select name="staff_type" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
            <option value="">-- كل الفئات --</option>
            <option value="academic" <?php echo e(request('staff_type') === 'academic' ? 'selected' : ''); ?>>أكاديمي</option>
            <option value="administrative" <?php echo e(request('staff_type') === 'administrative' ? 'selected' : ''); ?>>إداري</option>
            <option value="contractor" <?php echo e(request('staff_type') === 'contractor' ? 'selected' : ''); ?>>متعاقد بالساعة</option>
        </select>

        <select name="status" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
            <option value="">-- كل الحالات --</option>
            <option value="incomplete" <?php echo e(request('status') === 'incomplete' ? 'selected' : ''); ?>>الناقصة فقط</option>
            <option value="empty" <?php echo e(request('status') === 'empty' ? 'selected' : ''); ?>>بدون وثائق (0/4)</option>
            <option value="partial" <?php echo e(request('status') === 'partial' ? 'selected' : ''); ?>>جزئية</option>
            <option value="complete" <?php echo e(request('status') === 'complete' ? 'selected' : ''); ?>>مكتملة (4/4)</option>
        </select>

        <div class="flex items-center gap-1.5">
            <button type="submit" class="flex-1 bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded-md cursor-pointer transition">
                تطبيق
            </button>
            <?php if(request()->anyFilled(['search', 'unit_id', 'staff_type', 'status'])): ?>
                <a href="<?php echo e(route('archive.compliance')); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-2.5 py-1.5 rounded-md border border-slate-300 transition" title="إعادة ضبط">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            <?php endif; ?>
        </div>
    </form>

    
    <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden">

        
        <div class="md:hidden divide-y divide-slate-200">
            <?php $__empty_1 = true; $__currentLoopData = $rows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <a href="<?php echo e(route('employees.show', $row['employee_id'])); ?>" class="font-extrabold text-primary hover:underline block truncate">
                                <?php echo e($row['full_name_ar']); ?>

                            </a>
                            <div class="text-[11px] text-slate-500 font-mono">
                                <?php echo e($row['employee_number'] ? $row['employee_number'] . ' • ' : ''); ?><?php echo e($row['unit_name']); ?>

                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded font-mono font-bold text-[11px] shrink-0 <?php echo e($row['completion_pct'] === 100 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : ($row['completion_pct'] === 0 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-amber-50 text-amber-800 border border-amber-200')); ?>">
                            <?php echo e($row['completion_pct']); ?>%
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 text-[10.5px]">
                        <?php $__currentLoopData = $pillars; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php $st = $row['pillars'][$key] ?? 'missing'; ?>
                            <div class="flex items-center justify-between px-2 py-1 rounded border <?php echo e($st === 'scanned' ? 'bg-emerald-50/70 border-emerald-200 text-emerald-800' : ($st === 'paper_only' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-slate-50 border-slate-200 text-slate-500')); ?>">
                                <span class="truncate"><?php echo e($label); ?></span>
                                <?php if($st === 'scanned'): ?>
                                    <i class="fa-solid fa-circle-check text-emerald-600"></i>
                                <?php elseif($st === 'paper_only'): ?>
                                    <i class="fa-solid fa-file-lines text-amber-500"></i>
                                <?php else: ?>
                                    <i class="fa-solid fa-circle-xmark text-rose-500"></i>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>

                    <div class="flex items-center justify-between pt-1 border-t border-slate-100">
                        <span class="text-[11px] text-slate-500">الوثائق: <strong class="font-mono text-slate-800"><?php echo e($row['docs_count']); ?></strong></span>
                        <a href="<?php echo e(route('employees.show', $row['employee_id'])); ?>" class="text-primary font-bold hover:underline inline-flex items-center gap-1">
                            <i class="fa-solid fa-folder-plus text-[10px]"></i>
                            <span>استكمال</span>
                        </a>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="p-8 text-center text-slate-400 text-xs">لا توجد سجلات مطابقة.</div>
            <?php endif; ?>
        </div>

        
        <div class="hidden md:block flex-1 overflow-auto min-h-0">
            <table class="w-full min-w-[820px] text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-800 font-bold sticky top-0 z-10 border-b border-slate-200 text-[11.5px]">
                    <tr>
                        <th class="py-2.5 px-3 w-10 text-center font-mono text-slate-400">#</th>
                        <th class="py-2.5 px-3">الكادر والرقم الوظيفي</th>
                        <th class="py-2.5 px-3">الوحدة التنظيمية</th>
                        <th class="py-2.5 px-3 text-center">الهوية / الجواز</th>
                        <th class="py-2.5 px-3 text-center">الصورة</th>
                        <th class="py-2.5 px-3 text-center">المؤهل</th>
                        <th class="py-2.5 px-3 text-center">قرار التعيين</th>
                        <th class="py-2.5 px-3 w-36 text-center">الاكتمال</th>
                        <th class="py-2.5 px-3 w-24 text-center">إجراء</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <?php $__empty_1 = true; $__currentLoopData = $rows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-2 px-3 text-center font-mono text-slate-400"><?php echo e($rows->firstItem() + $idx); ?></td>
                            <td class="py-2 px-3">
                                <a href="<?php echo e(route('employees.show', $row['employee_id'])); ?>" class="font-bold text-primary hover:underline block">
                                    <?php echo e($row['full_name_ar']); ?>

                                </a>
                                <span class="text-[11px] text-slate-500 font-mono">
                                    <?php echo e($row['employee_number'] ? $row['employee_number'] . ' • ' : ''); ?><?php echo e($row['staff_type_label']); ?>

                                </span>
                            </td>
                            <td class="py-2 px-3 text-slate-700">
                                <div class="font-medium"><?php echo e($row['unit_name']); ?></div>
                                <?php if($row['sub_unit_name']): ?>
                                    <div class="text-[10.5px] text-slate-400"><?php echo e($row['sub_unit_name']); ?></div>
                                <?php endif; ?>
                            </td>
                            <?php $__currentLoopData = ['personal_id', 'photo', 'qualification_doc', 'decision_doc']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pillarKey): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php $st = $row['pillars'][$pillarKey] ?? 'missing'; ?>
                                <td class="py-2 px-3 text-center">
                                    <?php if($st === 'scanned'): ?>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10.5px] font-bold">
                                            <i class="fa-solid fa-check"></i> مكتمل
                                        </span>
                                    <?php elseif($st === 'paper_only'): ?>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10.5px] font-bold">
                                            <i class="fa-solid fa-file-lines"></i> ورقي
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[10.5px] font-bold">
                                            <i class="fa-solid fa-xmark"></i> ناقص
                                        </span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            <td class="py-2 px-3 text-center">
                                <div class="flex items-center gap-1.5 justify-center">
                                    <div class="w-16 h-1.5 bg-slate-200 rounded-full overflow-hidden">
                                        <div class="h-full <?php echo e($row['completion_pct'] === 100 ? 'bg-emerald-500' : ($row['completion_pct'] === 0 ? 'bg-rose-500' : 'bg-amber-500')); ?>" style="width: <?php echo e($row['completion_pct']); ?>%"></div>
                                    </div>
                                    <span class="font-mono font-bold text-[11px]"><?php echo e($row['completion_pct']); ?>%</span>
                                </div>
                            </td>
                            <td class="py-2 px-3 text-center">
                                <a href="<?php echo e(route('employees.show', $row['employee_id'])); ?>"
                                   class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-primary-surface hover:bg-primary text-primary hover:text-white font-bold text-[11px] transition">
                                    <i class="fa-solid fa-folder-plus text-[10px]"></i> استكمال
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="9" class="py-8 text-center text-slate-400 text-xs">لا توجد سجلات مطابقة.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if($rows->hasPages()): ?>
            <div class="px-3 py-2 border-t border-slate-200 bg-slate-50 shrink-0">
                <?php echo e($rows->links()); ?>

            </div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<?php echo $__env->make('archive.partials._workspace_scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\archive\compliance.blade.php ENDPATH**/ ?>