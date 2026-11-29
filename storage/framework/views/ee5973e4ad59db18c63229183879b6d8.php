<!-- نافذة تسجيل أو تعديل وحدة تنظيمية تاريخية (علاقة يعمل_في N:M) -->
<div id="modal-unit-assignment" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-sitemap text-gold"></i>
                <span id="unit_modal_title">تسجيل انتقال / وحدة تنظيمية (يعمل_في)</span>
            </span>
            <button type="button" onclick="closeModal('modal-unit-assignment')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-unit-assignment" method="POST" action="<?php echo e(route('employees.units.store', $employee->employee_id)); ?>" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="_method" id="unit_form_method" value="POST">

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">الوحدة التنظيمية (الكلية / القسم / المركز) <span class="text-rose-600">*</span></label>
                <select name="organizational_unit_id" id="unit_modal_org_id" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                    <option value="">-- اختر الوحدة التنظيمية --</option>
                    <?php $__currentLoopData = $colleges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <optgroup label="<?php echo e($col->unit_name_ar); ?>">
                            <option value="<?php echo e($col->organizational_unit_id); ?>"><?php echo e($col->unit_name_ar); ?> (عام)</option>
                            <?php $__currentLoopData = $col->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dept): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($dept->organizational_unit_id); ?>">قسم: <?php echo e($dept->unit_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </optgroup>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ البدء <span class="text-rose-600">*</span></label>
                    <input type="date" name="start_date" id="unit_modal_start_date" required value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ الانتهاء</label>
                    <input type="date" name="end_date" id="unit_modal_end_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>

            <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                <input type="checkbox" name="is_primary_unit" id="unit_modal_is_primary" value="1" checked class="rounded text-primary">
                <span>وحدة تنظيمية أساسية للكادر</span>
            </label>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-unit-assignment')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ الحركة</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/modals/new_unit_assignment.blade.php ENDPATH**/ ?>