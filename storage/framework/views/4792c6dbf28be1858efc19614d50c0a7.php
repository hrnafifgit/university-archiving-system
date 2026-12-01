<!-- 3. نافذة إضافة مؤهل أكاديمي -->
<div id="modal-new-qual" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-graduation-cap text-slate-300"></i> إضافة مؤهل أكاديمي معتمد
            </span>
            <button onclick="closeModal('modal-new-qual')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="<?php echo e(route('employees.qualifications.store', $employee->employee_id)); ?>" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <!-- المستوى العلمي -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-[11px] font-bold text-slate-700">المستوى العلمي <span class="text-rose-600">*</span></label>
                        <button type="button" onclick="openQuickAdd('qual_level', 'new_qual_level_select', 'اسم المستوى التعليمي الجديد:', 'إضافة مستوى')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة مستوى جديد">
                            <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                        </button>
                    </div>
                    <select name="qualification_level_id" id="new_qual_level_select" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <?php $__currentLoopData = $qualLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ql): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($ql->qualification_level_id); ?>"><?php echo e($ql->level_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <!-- عنوان الدرجة العلمية -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">عنوان الدرجة العلمية <span class="text-rose-600">*</span></label>
                    <input type="text" name="degree_title" required placeholder="مثال: دكتوراه في علوم الحاسوب" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                </div>
            </div>

            <!-- التخصص العلمي الدقيق -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="text-[11px] font-bold text-slate-700">التخصص العلمي الدقيق</label>
                    <button type="button" onclick="openQuickAdd('specialization', 'new_qual_specialization_select', 'اسم التخصص العلمي الجديد:', 'إضافة تخصص')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة تخصص جديد">
                        <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                    </button>
                </div>
                <select name="specialization_id" id="new_qual_specialization_select" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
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
                    <button type="button" onclick="openQuickAdd('university', 'new_qual_university_select', 'اسم الجامعة الجديدة:', 'إضافة جامعة')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة جامعة جديدة">
                        <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                    </button>
                </div>
                <select name="university_id" id="new_qual_university_select" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- اختر الجامعة أو أضف جديدة --</option>
                    <?php $__currentLoopData = $universities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $un): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($un->university_id); ?>"><?php echo e($un->university_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <!-- بلد الدراسة والتقدير -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">بلد التخرج / المانح</label>
                    <select name="country_id" id="new_qual_country_select" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- اختر الدولة --</option>
                        <?php $__currentLoopData = $countries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $co): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($co->country_id); ?>"><?php echo e($co->country_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">التقدير / المعدل</label>
                    <input type="text" name="grade_or_gpa" placeholder="امتياز مع مرتبة الشرف" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                </div>
            </div>

            <!-- تاريخ التخرج وتاريخ المنح -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ التخرج</label>
                    <input type="date" name="graduation_date" value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ منح المؤهل / المعادلة</label>
                    <input type="date" name="award_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>

            <!-- نمط الدراسة وقرار الإيفاد -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">نمط الدراسة</label>
                    <select name="study_mode" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- غير محدد --</option>
                        <option value="internal">داخلي</option>
                        <option value="external">خارجي (إيفاد)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">قرار الإيفاد (إن وجد)</label>
                    <select name="dispatch_decision_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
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
                    <select name="verification_status" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="verified" selected>موثق ومطابق</option>
                        <option value="pending">قيد المراجعة / المعادلة</option>
                        <option value="unknown">غير محدد</option>
                        <option value="rejected">مرفوض / غير معتمد</option>
                    </select>
                </div>
                <div class="flex items-center gap-2 pt-3">
                    <input type="checkbox" id="is_highest" name="is_highest" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary cursor-pointer">
                    <label for="is_highest" class="text-[11px] font-bold text-slate-800 cursor-pointer">اعتماد كأعلى مؤهل علمي</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-new-qual')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">إضافة المؤهل</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/modals/new_qual.blade.php ENDPATH**/ ?>