<!-- نافذة حركة وسجل وظيفي جديد (employment_records + حركة نقل وحدة اختيارية) -->
<div id="modal-new-assignment" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-arrow-right-arrow-left text-gold"></i> إضافة حركة / سجل وظيفي جديد
            </span>
            <button type="button" onclick="closeModal('modal-new-assignment')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="<?php echo e(route('employees.assignments.store', $employee->employee_id)); ?>" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الحالة الوظيفية <span class="text-rose-600">*</span></label>
                    <select name="employment_status_id" id="assignment_status_select" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $st): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($st->employment_status_id); ?>" <?php echo e($st->is_active_status ? 'selected' : ''); ?>><?php echo e($st->status_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الموقف الوظيفي (بموقف)</label>
                    <select name="job_position_id" id="assignment_position_select" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="">-- الإبقاء على الحالي / غير محدد --</option>
                        <?php $__currentLoopData = $positions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pos): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($pos->job_position_id); ?>" <?php echo e(($curr?->job_position_id == $pos->job_position_id) ? 'selected' : ''); ?>><?php echo e($pos->position_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">المسمى الوظيفي (بمسمى)</label>
                    <select name="job_title_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- بدون تحديد / الإبقاء --</option>
                        <?php $__currentLoopData = $titles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ttl): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($ttl->job_title_id); ?>" <?php echo e(($curr?->job_title_id == $ttl->job_title_id) ? 'selected' : ''); ?>><?php echo e($ttl->title_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ البدء <span class="text-rose-600">*</span></label>
                    <input type="date" name="start_date" required value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم القرار الإداري المصاحب (اختياري)</label>
                    <input type="text" name="decision_number" placeholder="مثال: (204) لسنة 2026م" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">نقل/تسكين وحدة تنظيمية بالتزامن (اختياري — علاقة يعمل_في)</label>
                    <select name="organizational_unit_id" id="assignment_unit_select" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- الإبقاء على الوحدة التنظيمية الحالية دون نقل --</option>
                        <?php $__currentLoopData = $colleges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <optgroup label="<?php echo e($col->unit_name_ar); ?>">
                                <option value="<?php echo e($col->organizational_unit_id); ?>"><?php echo e($col->unit_name_ar); ?> (مباشرة بالكلية / الإدارة)</option>
                                <?php $__currentLoopData = $col->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dept): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($dept->organizational_unit_id); ?>">قسم: <?php echo e($dept->unit_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </optgroup>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">ملاحظات السجل الوظيفي</label>
                    <textarea name="notes" rows="2" placeholder="أي تفاصيل توثيقية إضافية..." class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-primary"></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-new-assignment')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">تثبيت السجل الوظيفي</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/modals/new_assignment.blade.php ENDPATH**/ ?>