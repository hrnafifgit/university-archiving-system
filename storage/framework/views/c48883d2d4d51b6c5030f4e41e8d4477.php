<!-- نافذة إصدار أو تعديل قرار إداري للكادر مباشرة من ملف 360° -->
<div id="modal-employee-decision" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-gavel text-gold"></i>
                <span id="emp_dec_modal_title">إصدار قرار إداري للكادر</span>
            </span>
            <button type="button" onclick="closeModal('modal-employee-decision')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-employee-decision" method="POST" action="<?php echo e(route('decisions.store')); ?>" enctype="multipart/form-data" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="_method" id="emp_dec_method" value="POST">
            <input type="hidden" name="employee_id" value="<?php echo e($employee->employee_id); ?>">
            <input type="hidden" name="redirect_to" value="employee">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-[11px] font-bold text-slate-700">نوع القرار <span class="text-rose-600">*</span></label>
                        <button type="button" onclick="openQuickAdd('decision_type', 'emp_dec_type_id', 'اسم نوع القرار الجديد:', 'إضافة نوع قرار')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة نوع قرار جديد">
                            <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                        </button>
                    </div>
                    <select name="decision_type_id" id="emp_dec_type_id" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <?php $__currentLoopData = $decisionTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($dt->decision_type_id); ?>"><?php echo e($dt->type_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم القرار الرسمي <span class="text-rose-600">*</span></label>
                    <input type="text" name="decision_number" id="emp_dec_number" required placeholder="مثال: ق/ر/<?php echo e(date('Y')); ?>/105" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الرقم السنوي</label>
                    <input type="text" name="annual_number" id="emp_dec_annual_number" placeholder="مثال: 105" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">السنة</label>
                    <input type="number" name="decision_year" id="emp_dec_year" min="1950" max="2100" value="<?php echo e(date('Y')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ الإصدار <span class="text-rose-600">*</span></label>
                    <input type="date" name="issue_date" id="emp_dec_issue_date" required value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ النفاذ <span class="text-rose-600">*</span></label>
                    <input type="date" name="effective_start_date" id="emp_dec_start_date" required value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ الانتهاء</label>
                    <input type="date" name="effective_end_date" id="emp_dec_end_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">حالة السريان <span class="text-rose-600">*</span></label>
                    <select name="is_valid" id="emp_dec_is_valid" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="1">سارٍ ونافذ</option>
                        <option value="0">غير سارٍ / منتهٍ</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">ربط بوثيقة مؤرشفة مسبقاً</label>
                    <select name="existing_document_id" id="emp_dec_existing_doc_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- بدون ربط بوثيقة قائمة --</option>
                        <?php $__currentLoopData = $employee->documents; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $empDoc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($empDoc->document_id); ?>"><?php echo e($empDoc->document_title); ?> (<?php echo e($empDoc->auto_link_number ?: 'بدون قيد'); ?>)</option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">بيان القرار الرسمي</label>
                <textarea name="statement" id="emp_dec_statement" rows="2" placeholder="البيان الرسمي المختصر..." class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-primary"></textarea>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">ملاحظات ومضمون القرار</label>
                <textarea name="notes" id="emp_dec_notes" rows="2" placeholder="تفاصيل ومضمون القرار الإداري..." class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-primary"></textarea>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">أو رفع صورة/PDF لنسخة القرار (اختياري)</label>
                <input type="file" name="decision_file" accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded file:text-xs text-xs">
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-employee-decision')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ القرار</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\modals\new_decision.blade.php ENDPATH**/ ?>