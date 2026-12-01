<?php $__empty_1 = true; $__currentLoopData = $employeeList; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $emp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <?php $isSelected = $employee && $employee->employee_id === $emp->employee_id; ?>
    <a href="<?php echo e(route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id])); ?>"
       data-emp-link
       data-emp-id="<?php echo e($emp->employee_id); ?>"
       class="p-1.5 px-2 block transition hover:bg-slate-50 <?php echo e($isSelected ? 'bg-primary-surface border-r-3 border-primary font-bold' : ''); ?>">
        <div class="text-xs text-dark truncate"><?php echo e($emp->full_name_ar); ?></div>
        <div class="text-[10px] text-muted font-mono flex items-center justify-between">
            <span><?php echo e($emp->employee_number ?? '-'); ?></span>
            <span data-emp-active-badge class="text-primary font-bold text-[9px] <?php echo e($isSelected ? '' : 'hidden'); ?>">معروض الآن</span>
        </div>
    </a>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
    <div class="p-4 text-center text-slate-400 text-xs">لا يوجد كادر مطابق</div>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/reports/partials/_individual_sidebar_list.blade.php ENDPATH**/ ?>