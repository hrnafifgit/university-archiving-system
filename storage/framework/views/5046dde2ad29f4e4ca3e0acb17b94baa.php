<?php $__empty_1 = true; $__currentLoopData = $employees; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $emp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <?php
        $rowNum = isset($startIndex) ? ($startIndex + $loop->iteration) : ($loop->iteration);
        $unit = $emp->current_unit;
        $collegeName = $unit?->parent?->unit_name_ar ?? $unit?->unit_name_ar ?? '—';
        $deptName = $unit?->parent ? $unit->unit_name_ar : ($unit?->unit_name_ar ?? '—');
        $empRec = $emp->active_employment;
        $acadRank = $emp->current_academic_rank;
    ?>
    <tr class="hover:bg-slate-50/80 transition cursor-pointer <?php echo e($rowNum % 2 == 0 ? 'bg-slate-50/30' : 'bg-white'); ?>"
        onclick="window.location='<?php echo e(route('employees.show', $emp->employee_id)); ?>'">
        <td class="py-2.5 px-2 text-center print:hidden" onclick="event.stopPropagation()">
            <input type="checkbox" value="<?php echo e($emp->employee_id); ?>" class="emp-bulk-checkbox rounded border-slate-300 text-primary focus:ring-primary cursor-pointer" aria-label="تحديد <?php echo e($emp->full_name_ar); ?>">
        </td>
        <td class="py-2.5 px-2.5 text-center text-slate-400 font-mono text-xs"><?php echo e($rowNum); ?></td>
        <td class="py-2.5 px-2.5 font-mono font-bold text-slate-800 text-center text-xs whitespace-nowrap">
            <?php echo e($emp->employee_number ?? '—'); ?>

        </td>
        <td class="py-2.5 px-2.5 font-bold text-slate-900 hover:text-primary transition">
            <div class="flex items-center gap-2 min-w-0">
                <?php if($emp->photoDocument?->currentVersion): ?>
                    <img src="<?php echo e(route('archive.preview', $emp->photoDocument->currentVersion->document_version_id)); ?>" class="w-6 h-6 rounded-full object-cover shrink-0 border border-slate-200" alt="">
                <?php else: ?>
                    <span class="w-6 h-6 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-[10px] shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                <?php endif; ?>
                <span class="truncate max-w-[220px]" title="<?php echo e($emp->full_name_ar); ?>"><?php echo e($emp->full_name_ar); ?></span>
                <?php if($emp->hasDualRoleConflict()): ?>
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold border shrink-0 bg-white text-rose-700 border-rose-200" title="<?php echo e($emp->dual_role_conflict_note); ?>">
                        تضارب مسار
                    </span>
                <?php endif; ?>
            </div>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            <?php if($emp->isAcademic() && $emp->isAdministrative()): ?>
                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-white text-slate-700 border border-slate-200 select-none">مزدوج</span>
            <?php elseif($emp->isAcademic()): ?>
                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-primary/5 text-primary border border-primary/20 select-none">أكاديمي</span>
            <?php elseif($emp->isAdministrative()): ?>
                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200 select-none">إداري</span>
            <?php elseif($emp->isHourly()): ?>
                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 select-none">بالساعة</span>
            <?php else: ?>
                <span class="text-slate-400 text-[11px]">—</span>
            <?php endif; ?>
        </td>
        <td class="py-2.5 px-2.5 text-slate-700 truncate max-w-[200px]" title="<?php echo e($collegeName); ?><?php echo e($deptName !== '—' && $deptName !== $collegeName ? ' — ' . $deptName : ''); ?>">
            <?php echo e($deptName !== '—' && $deptName !== $collegeName ? $deptName : $collegeName); ?>

        </td>
        <td class="py-2.5 px-2.5 text-slate-800 font-medium truncate max-w-[150px]">
            <?php if($emp->isAcademic()): ?>
                <span class="text-slate-800 font-semibold"><?php echo e($acadRank?->rank_name_ar ?? 'عضو هيئة تدريس'); ?></span>
            <?php elseif($emp->isAdministrative()): ?>
                <span class="text-slate-800 font-semibold"><?php echo e($empRec?->jobTitle?->title_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'كادر إداري'); ?></span>
            <?php elseif($emp->isHourly()): ?>
                <span class="text-slate-700 font-medium text-[11px]"><?php echo e($emp->hourlyContractor?->weekly_hours ? $emp->hourlyContractor->weekly_hours . ' ساعة/أسبوع' : 'متعاقد تدريس'); ?></span>
            <?php else: ?>
                <span class="text-slate-400">—</span>
            <?php endif; ?>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            <?php $isEmpActive = (bool) ($empRec?->employmentStatus?->is_active_status ?? $emp->is_active_record); ?>
            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-medium border select-none <?php echo e($isEmpActive ? 'bg-primary/5 text-primary border-primary/20' : 'bg-white text-slate-600 border-slate-200'); ?>">
                <span class="w-1.5 h-1.5 rounded-full <?php echo e($isEmpActive ? 'bg-primary' : 'bg-slate-400'); ?>"></span>
                <?php echo e($empRec?->employmentStatus?->status_name_ar ?? ($emp->is_active_record ? 'على رأس العمل' : 'مؤرشف')); ?>

            </span>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap" onclick="event.stopPropagation()">
            <div class="inline-flex items-center justify-center gap-1">
                <a href="<?php echo e(route('employees.show', $emp->employee_id)); ?>" class="p-1 px-1.5 bg-white text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs" title="عرض ملف الكادر">
                    <i class="fa-solid fa-eye"></i>
                </a>
                <?php if(!$emp->is_active_record && (in_array(session('logged_scope_level'), ['system', 'university']) || session('logged_role_code') === 'SUPER_ADMIN')): ?>
                    <form method="POST" action="<?php echo e(route('employees.restore', $emp->employee_id)); ?>" onsubmit="return confirm('هل أنت متأكد من رغبتك في إعادة تنشيط هذا الملف؟')" class="inline">
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="p-1 px-1.5 bg-white text-primary hover:bg-primary/5 rounded border border-slate-200 transition text-xs cursor-pointer" title="تنشيط الملف">
                            <i class="fa-solid fa-rotate-left"></i>
                        </button>
                    </form>
                <?php endif; ?>
                <a href="<?php echo e(route('reports.index', ['employee_id' => $emp->employee_id])); ?>" class="p-1 px-1.5 bg-white text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs" title="طباعة بيان الحالة">
                    <i class="fa-solid fa-print"></i>
                </a>
            </div>
        </td>
    </tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
    <?php if(!isset($isAppend) || !$isAppend): ?>
        <tr id="empty-records-row">
            <td colspan="9" class="py-12 text-center text-slate-400 font-medium bg-white">
                <i class="fa-solid fa-folder-open text-3xl text-slate-300 mb-2 block"></i>
                لا توجد نتائج مطابقة لمعايير البحث.
            </td>
        </tr>
    <?php endif; ?>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\_rows.blade.php ENDPATH**/ ?>