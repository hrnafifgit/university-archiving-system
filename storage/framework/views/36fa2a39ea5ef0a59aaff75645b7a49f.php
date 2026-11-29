<!-- نافذة تعديل بيانات الكادر الأكاديمي (academic_staff) -->
<div id="modal-edit-academic" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-primary text-white p-3 px-4 flex justify-between items-center border-b border-primary-dark shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-graduation-cap text-gold"></i> <?php echo e($employee->isAcademic() ? 'تعديل بيانات الكادر الأكاديمي' : 'تفعيل التصنيف الأكاديمي'); ?>

            </span>
            <button type="button" onclick="closeModal('modal-edit-academic')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="<?php echo e(route('employees.update.academic', $employee->employee_id)); ?>" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <?php
                    $rankMeta = app(\App\Services\CareerProgressionService::class)->rankSelectionMetaFor($employee);
                    $currentRankId = (string) ($employee->current_academic_rank?->academic_rank_id ?? '');
                ?>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الرتبة العلمية الحالية (يتدرج_برتبة)</label>
                    <select name="academic_rank_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="">-- بدون تحديد الآن --</option>
                        <?php $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rnk): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php
                                $rid = (string) $rnk->academic_rank_id;
                                $isCurrentOpt = $currentRankId !== '' && $currentRankId === $rid;
                                $isAllowed = $isCurrentOpt || in_array($rid, $rankMeta['allowed_ids'], true);
                                $isHeld = in_array($rid, $rankMeta['held_ids'], true) && ! $isCurrentOpt;
                                $suffix = $isCurrentOpt ? ' (الحالية)' : ($isHeld ? ' (محصلة مسبقاً)' : (! $isAllowed ? ' (يتطلب التدرج أولاً)' : ''));
                            ?>
                            <option value="<?php echo e($rnk->academic_rank_id); ?>" <?php echo e($isCurrentOpt ? 'selected' : ''); ?> <?php echo e(! $isAllowed ? 'disabled' : ''); ?>>
                                <?php echo e($rnk->rank_name_ar); ?><?php echo e($suffix); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ بدء الرتبة الحالية</label>
                    <input type="date" name="rank_start_date" value="<?php echo e($employee->academicStaff?->currentRankAssignment?->start_date?->format('Y-m-d') ?? date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ التعيين الأكاديمي</label>
                    <input type="date" name="academic_appointment_date" value="<?php echo e($employee->academicStaff?->academic_appointment_date ? \Carbon\Carbon::parse($employee->academicStaff->academic_appointment_date)->format('Y-m-d') : ''); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div class="flex items-end pb-1">
                    <label for="acad_is_dept_head" class="inline-flex items-center gap-2 text-xs font-bold text-slate-800 cursor-pointer">
                        <input type="checkbox" name="is_department_head" value="1" id="acad_is_dept_head" <?php echo e($employee->academicStaff?->is_department_head ? 'checked' : ''); ?> class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span>يشغل حالياً منصب رئيس قسم علمي</span>
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2 pt-3 border-t border-slate-200">
                <?php if($employee->isAcademic() && ($employee->isAdministrative() || $employee->isHourly())): ?>
                    <button type="submit" name="remove_subtype" value="1" onclick="return confirm('تأكيد إزالة التصنيف الأكاديمي من هذا الكادر؟')" class="text-rose-600 hover:underline font-bold text-[11px] cursor-pointer">
                        إزالة التصنيف الأكاديمي
                    </button>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>
                <div class="flex gap-2">
                    <button type="button" onclick="closeModal('modal-edit-academic')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                    <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ بيانات الأكاديمي</button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/modals/edit_academic.blade.php ENDPATH**/ ?>