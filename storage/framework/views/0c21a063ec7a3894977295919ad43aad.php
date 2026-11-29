<!-- 5. نافذة تعديل المؤهل الأكاديمي -->
<div id="modal-edit-qual" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-graduation-cap text-slate-300"></i> تعديل المؤهل الأكاديمي
            </span>
            <button onclick="closeModal('modal-edit-qual')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-edit-qual" method="POST" action="" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <!-- المستوى العلمي -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">المستوى العلمي <span class="text-rose-600">*</span></label>
                    <select name="qualification_level_id" id="edit_qual_level_id" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <?php $__currentLoopData = $qualLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ql): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($ql->qualification_level_id); ?>"><?php echo e($ql->level_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <!-- عنوان الدرجة العلمية -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">عنوان الدرجة العلمية <span class="text-rose-600">*</span></label>
                    <input type="text" name="degree_title" id="edit_qual_degree_title" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                </div>
            </div>

            <!-- التخصص العلمي الدقيق -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="text-[11px] font-bold text-slate-700">التخصص العلمي الدقيق</label>
                    <button type="button" onclick="openQuickAdd('specialization', 'edit_qual_specialization_id', 'اسم التخصص العلمي الجديد:', 'إضافة تخصص')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة تخصص جديد">
                        <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                    </button>
                </div>
                <select name="specialization_id" id="edit_qual_specialization_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- اختر التخصص (إن وجد) --</option>
                    <?php $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($sp->specialization_id); ?>"><?php echo e($sp->specialization_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <!-- الجامعة المانحة للمؤهل -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="text-[11px] font-bold text-slate-700">الجامعة المانحة للمؤهل</label>
                    <button type="button" onclick="openQuickAdd('university', 'edit_qual_university_id', 'اسم الجامعة الجديدة:', 'إضافة جامعة')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة جامعة جديدة">
                        <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                    </button>
                </div>
                <select name="university_id" id="edit_qual_university_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- اختر الجامعة --</option>
                    <?php $__currentLoopData = $universities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $un): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($un->university_id); ?>"><?php echo e($un->university_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <!-- بلد الدراسة والتقدير -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">بلد التخرج / المانح</label>
                    <select name="country_id" id="edit_qual_country_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- اختر الدولة --</option>
                        <?php $__currentLoopData = $countries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $co): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($co->country_id); ?>"><?php echo e($co->country_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">التقدير / المعدل</label>
                    <input type="text" name="grade_or_gpa" id="edit_qual_grade_or_gpa" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                </div>
            </div>

            <!-- تاريخ التخرج وتاريخ المنح -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ التخرج</label>
                    <input type="date" name="graduation_date" id="edit_qual_graduation_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ منح المؤهل / المعادلة</label>
                    <input type="date" name="award_date" id="edit_qual_award_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>

            <!-- نمط الدراسة وقرار الإيفاد -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">نمط الدراسة</label>
                    <select name="study_mode" id="edit_qual_study_mode" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- غير محدد --</option>
                        <option value="internal">داخلي</option>
                        <option value="external">خارجي (إيفاد)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">قرار الإيفاد (إن وجد)</label>
                    <select name="dispatch_decision_id" id="edit_qual_dispatch_decision_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- بدون قرار إيفاد --</option>
                        <?php $__currentLoopData = $employee->decisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $d): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($d->decision_id); ?>"><?php echo e($d->decision_number); ?> — <?php echo e($d->type?->type_name_ar ?? 'قرار'); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center pt-1">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">حالة التحقق والمصادقة</label>
                    <select name="verification_status" id="edit_qual_verification_status" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="verified">موثق ومطابق</option>
                        <option value="pending">قيد المراجعة / المعادلة</option>
                        <option value="unknown">غير محدد</option>
                        <option value="rejected">مرفوض / غير معتمد</option>
                    </select>
                </div>
                <div class="flex items-center gap-2 pt-3">
                    <input type="checkbox" id="edit_is_highest" name="is_highest" value="1" class="rounded border-slate-300 text-primary focus:ring-primary cursor-pointer">
                    <label for="edit_is_highest" class="text-[11px] font-bold text-slate-800 cursor-pointer">اعتماد كأعلى مؤهل علمي</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-qual')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ التعديلات</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/modals/edit_qual.blade.php ENDPATH**/ ?>