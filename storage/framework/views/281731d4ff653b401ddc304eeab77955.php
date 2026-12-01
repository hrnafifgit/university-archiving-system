<!-- نافذة تعديل البيانات الوصفية والربط للوثيقة الأرشيفية -->
<div id="modal-edit-doc-meta" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-gold"></i> تعديل بيانات وربط الوثيقة
            </span>
            <button type="button" onclick="closeModal('modal-edit-doc-meta')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-edit-doc-meta" method="POST" action="" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            <input type="hidden" name="redirect_to" value="employee">

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تصنيف الوثيقة <span class="text-rose-600">*</span></label>
                <select name="document_type_id" id="edit_doc_meta_type_id" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                    <?php $__currentLoopData = $docTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dtp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($dtp->document_type_id); ?>"><?php echo e($dtp->type_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">عنوان الوثيقة <span class="text-rose-600">*</span></label>
                <input type="text" name="document_title" id="edit_doc_meta_title" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم الربط الآلي / القيد</label>
                    <input type="text" name="auto_link_number" id="edit_doc_meta_link_num" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ الوثيقة</label>
                    <input type="date" name="document_date" id="edit_doc_meta_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>
            <?php if($employee->qualifications->count() > 0): ?>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تثبت مؤهلاً علمياً (اختياري)</label>
                <select name="qualification_id" id="edit_doc_meta_qual_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- غير مرتبط بمؤهل --</option>
                    <?php $__currentLoopData = $employee->qualifications; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $q): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($q->qualification_id); ?>"><?php echo e($q->level?->level_name_ar ?? 'مؤهل'); ?> — <?php echo e($q->degree_title); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if($employee->decisions->count() > 0): ?>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تثبت قراراً إدارياً (اختياري)</label>
                <select name="decision_id" id="edit_doc_meta_dec_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- غير مرتبط بقرار --</option>
                    <?php $__currentLoopData = $employee->decisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $d): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($d->decision_id); ?>"><?php echo e($d->decision_number); ?> — <?php echo e($d->type?->type_name_ar ?? 'قرار'); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <?php endif; ?>
            <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_confidential" id="edit_doc_meta_confidential" value="1" class="rounded text-primary">
                <span>وثيقة سرية / محمية</span>
            </label>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-doc-meta')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ التعديلات</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\modals\edit_doc_meta.blade.php ENDPATH**/ ?>