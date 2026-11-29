<?php $__empty_1 = true; $__currentLoopData = $employees; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $emp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <?php
        $rowNum = isset($startIndex) ? ($startIndex + $loop->iteration) : ($loop->iteration);
        $unit = $emp->current_unit;
        $collegeName = $unit?->parent?->unit_name_ar ?? $unit?->unit_name_ar ?? '—';
        $deptName = $unit?->parent ? $unit->unit_name_ar : ($unit?->unit_name_ar ?? '—');
        $empRec = $emp->active_employment;
        $acadRank = $emp->current_academic_rank;
        $docsCount = $emp->documents_count ?? $emp->documents->count();
    ?>
    <div class="p-3 bg-white hover:bg-slate-50/70 transition space-y-2.5 text-xs">
        <div class="flex items-start justify-between gap-2">
            <div class="flex items-start gap-2 min-w-0 flex-1">
                <input type="checkbox" value="<?php echo e($emp->employee_id); ?>" class="emp-bulk-checkbox mt-2 rounded border-slate-300 text-primary focus:ring-primary cursor-pointer shrink-0 print:hidden" aria-label="تحديد <?php echo e($emp->full_name_ar); ?>">
                <a href="<?php echo e(route('employees.show', $emp->employee_id)); ?>" class="flex items-center gap-2.5 min-w-0 flex-1 group">
                <?php if($emp->photoDocument?->currentVersion): ?>
                    <img src="<?php echo e(route('archive.preview', $emp->photoDocument->currentVersion->document_version_id)); ?>" class="w-9 h-9 rounded-full object-cover shrink-0 border border-slate-200" alt="">
                <?php else: ?>
                    <span class="w-9 h-9 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                <?php endif; ?>
                <div class="min-w-0">
                    <div class="font-extrabold text-slate-900 group-hover:text-primary truncate"><?php echo e($emp->full_name_ar); ?></div>
                    <div class="text-[11px] text-slate-500 font-mono flex items-center gap-1.5 mt-0.5">
                        <span class="text-slate-400">#<?php echo e($rowNum); ?></span>
                        <span>•</span>
                        <span><?php echo e($emp->employee_number ?? 'بدون رقم'); ?></span>
                    </div>
                </div>
            </a>
            </div>

            <div class="shrink-0">
                <?php if($emp->isAcademic() && $emp->isAdministrative()): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-950 border border-gold/60">
                        <i class="fa-solid fa-user-graduate text-gold"></i> مزدوج
                    </span>
                <?php elseif($emp->isAcademic()): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-primary/10 text-primary-dark border border-primary/25">
                        <i class="fa-solid fa-graduation-cap text-gold"></i> أكاديمي
                    </span>
                <?php elseif($emp->isAdministrative()): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-800 border border-slate-300">
                        <i class="fa-solid fa-briefcase text-slate-600"></i> إداري
                    </span>
                <?php elseif($emp->isHourly()): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-300">
                        <i class="fa-solid fa-clock text-slate-500"></i> بالساعة
                    </span>
                <?php else: ?>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200">
                        غير مصنف
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-1.5 text-[11px]">
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                <span class="text-slate-400 block text-[10px]">الجهة / الكلية</span>
                <strong class="text-slate-800 block truncate"><?php echo e($collegeName); ?></strong>
            </div>
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                <span class="text-slate-400 block text-[10px]">القسم / الوحدة</span>
                <strong class="text-slate-700 block truncate"><?php echo e($deptName); ?></strong>
            </div>
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                <span class="text-slate-400 block text-[10px]">الرتبة / المسمى</span>
                <strong class="text-primary block truncate">
                    <?php if($emp->isAcademic()): ?>
                        <?php echo e($acadRank?->rank_name_ar ?? 'عضو هيئة تدريس'); ?>

                    <?php elseif($emp->isAdministrative()): ?>
                        <?php echo e($empRec?->jobTitle?->title_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'كادر إداري'); ?>

                    <?php elseif($emp->isHourly()): ?>
                        <?php echo e($emp->hourlyContractor?->weekly_hours ? $emp->hourlyContractor->weekly_hours . ' ساعة/أسبوع' : 'متعاقد تدريس'); ?>

                    <?php else: ?>
                        —
                    <?php endif; ?>
                </strong>
            </div>
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0 flex items-center justify-between gap-1">
                <div class="min-w-0">
                    <span class="text-slate-400 block text-[10px]">الحالة</span>
                    <strong class="block truncate <?php echo e($empRec?->employmentStatus?->is_active_status ? 'text-primary-dark' : 'text-slate-600'); ?>">
                        <?php echo e($empRec?->employmentStatus?->status_name_ar ?? ($emp->is_active_record ? 'على رأس العمل' : 'مؤرشف')); ?>

                    </strong>
                </div>
                <?php if($docsCount > 0): ?>
                    <span class="px-1.5 py-0.5 rounded bg-white border border-primary/20 font-mono text-[10px] font-bold text-primary shrink-0">
                        <i class="fa-solid fa-file-pdf text-gold"></i> <?php echo e($docsCount); ?>

                    </span>
                <?php endif; ?>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-1.5 pt-1 border-t border-slate-100">
            <a href="<?php echo e(route('employees.show', $emp->employee_id)); ?>" class="flex-1 sm:flex-initial justify-center px-3 py-1.5 bg-primary text-white hover:bg-primary-dark rounded text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                <i class="fa-solid fa-id-card text-gold text-[10px]"></i>
                <span>ملف 360°</span>
            </a>
            <a href="<?php echo e(route('reports.index', ['employee_id' => $emp->employee_id])); ?>" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded border border-slate-300 text-xs font-bold flex items-center gap-1">
                <i class="fa-solid fa-print text-slate-500 text-[10px]"></i>
                <span>بيان حالة</span>
            </a>
            <?php if(!$emp->is_active_record && (in_array(session('logged_scope_level'), ['system', 'university']) || session('logged_role_code') === 'SUPER_ADMIN')): ?>
                <form method="POST" action="<?php echo e(route('employees.restore', $emp->employee_id)); ?>" onsubmit="return confirm('هل أنت متأكد من رغبتك في إعادة تنشيط هذا الملف؟')" class="inline">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-xs font-bold flex items-center gap-1 cursor-pointer">
                        <i class="fa-solid fa-rotate-left text-[10px]"></i>
                        <span>تنشيط</span>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
    <?php if(!isset($isAppend) || !$isAppend): ?>
        <div id="empty-mobile-records" class="py-10 text-center text-slate-400 font-medium bg-white px-4">
            <i class="fa-solid fa-folder-open text-3xl text-slate-300 mb-2 block"></i>
            لا توجد نتائج مطابقة لمعايير البحث.
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/_mobile_cards.blade.php ENDPATH**/ ?>