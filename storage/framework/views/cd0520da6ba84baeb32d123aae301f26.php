<!-- 1. نافذة تعديل البيانات الأساسية للكيان الأب (employees) -->
<div id="modal-edit-basic" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-slate-300"></i> تعديل البيانات الأساسية للكادر
            </span>
            <button type="button" onclick="closeModal('modal-edit-basic')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="<?php echo e(route('employees.update.basic', $employee->employee_id)); ?>" enctype="multipart/form-data" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الاسم الكامل <span class="text-rose-600">*</span></label>
                    <input type="text" name="full_name_ar" required maxlength="150" value="<?php echo e(old('full_name_ar', $employee->full_name_ar)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                    <?php $__errorArgs = ['full_name_ar'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الجنس <span class="text-rose-600">*</span></label>
                    <select name="gender" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="male" <?php if(\App\Support\StaffConstants::isMale(old('gender', $employee->gender))): echo 'selected'; endif; ?>>ذكر</option>
                        <option value="female" <?php if(\App\Support\StaffConstants::isFemale(old('gender', $employee->gender))): echo 'selected'; endif; ?>>أنثى</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الرقم الوظيفي</label>
                    <input type="text" name="employee_number" maxlength="50" dir="ltr" value="<?php echo e(old('employee_number', $employee->employee_number)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الرقم الوطني</label>
                    <input type="text" name="national_id" maxlength="30" inputmode="numeric" dir="ltr" value="<?php echo e(old('national_id', $employee->national_id)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم الهاتف</label>
                    <input type="tel" name="phone_number" maxlength="25" inputmode="tel" dir="ltr" value="<?php echo e(old('phone_number', $employee->phone_number)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">البريد الإلكتروني</label>
                    <input type="email" name="email" maxlength="120" dir="ltr" value="<?php echo e(old('email', $employee->email)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">العنوان</label>
                    <input type="text" name="address" maxlength="200" value="<?php echo e(old('address', $employee->address)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ الميلاد</label>
                    <input type="date" name="date_of_birth" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e(old('date_of_birth', $employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">محل الميلاد</label>
                    <input type="text" name="place_of_birth" maxlength="100" value="<?php echo e(old('place_of_birth', $employee->place_of_birth)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">التعيين الأول</label>
                    <input type="date" name="first_appointment_date" value="<?php echo e(old('first_appointment_date', $employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : '')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">جهة التعيين الأولى</label>
                    <input type="text" name="initial_appointing_entity" maxlength="150" value="<?php echo e(old('initial_appointing_entity', $employee->initial_appointing_entity)); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">التخصص الدقيق</label>
                    <select name="exact_specialization_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">--</option>
                        <?php $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($sp->specialization_id); ?>" <?php if($employee->exact_specialization_id === $sp->specialization_id): echo 'selected'; endif; ?>>
                                <?php echo e($sp->specialization_name_ar); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">المؤهل عند التعيين</label>
                    <select name="appointment_qual_level_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">--</option>
                        <?php $__currentLoopData = $qualLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ql): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($ql->qualification_level_id); ?>" <?php if((int)$employee->appointment_qual_level_id === (int)$ql->qualification_level_id): echo 'selected'; endif; ?>>
                                <?php echo e($ql->level_name_ar); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">ملاحظات</label>
                    <textarea name="notes" rows="2" maxlength="500" class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-primary"><?php echo e(old('notes', $employee->notes)); ?></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الصورة الشخصية (JPG/PNG)</label>
                    <input type="file" name="photo_file" accept="image/jpeg,image/png" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded file:text-xs text-xs">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-basic')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ التعديلات</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\modals\edit_basic.blade.php ENDPATH**/ ?>