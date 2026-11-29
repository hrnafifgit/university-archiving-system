<!-- نافذة رفع طلب تعديل رسمي وسير عمل رقمي (change_requests) -->
<div id="modal-new-change-request" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-indigo-900 text-white p-3 px-4 flex justify-between items-center border-b border-indigo-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-code-pull-request text-amber-400"></i> تقديم طلب تعديل رسمي (سير العمل الرقمي)
            </span>
            <button type="button" onclick="closeModal('modal-new-change-request')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="cr-form" method="POST" action="<?php echo e(route('change_requests.store')); ?>" onsubmit="prepareChangeRequest(event)" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="employee_id" value="<?php echo e($employee->employee_id); ?>">
            <input type="hidden" name="target_table" id="cr_hidden_target_table" value="employees">
            <input type="hidden" name="target_record_id" id="cr_hidden_target_record_id" value="">
            <input type="hidden" name="change_category" id="cr_hidden_change_category" value="personal_data">

            <div class="p-2.5 bg-indigo-50/70 border border-indigo-200 rounded text-indigo-900 text-[11px] leading-relaxed">
                <i class="fa-solid fa-circle-info ml-1 text-indigo-600"></i>
                يُرفع هذا الطلب عبر علاقة <strong>يرفعه</strong> و <strong>يخص</strong> إلى مسار الموافقات الرقمية. لا تُعدّل البيانات إلا بعد الاعتماد النهائي.
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">نوع الطلب</label>
                    <select name="request_type" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                        <?php $__currentLoopData = \App\Support\StaffConstants::CHANGE_REQUEST_TYPES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rtKey => $rtLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($rtKey); ?>" <?php echo e($rtKey === 'modification' ? 'selected' : ''); ?>><?php echo e($rtLabel); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الجهة المختصة بالمراجعة</label>
                    <select name="competent_authority" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                        <?php $__currentLoopData = \App\Support\StaffConstants::COMPETENT_AUTHORITIES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $caKey => $caLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($caKey); ?>" <?php echo e((($employee->isAcademic() || $employee->isHourly()) ? 'academic_affairs' : 'hr') === $caKey ? 'selected' : ''); ?>><?php echo e($caLabel); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="col-span-1 sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">قناة تقديم الطلب</label>
                    <select name="request_channel" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                        <?php $__currentLoopData = \App\Support\StaffConstants::REQUEST_CHANNELS; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $chKey => $chLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($chKey); ?>" <?php echo e($chKey === 'web_portal' ? 'selected' : ''); ?>><?php echo e($chLabel); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="col-span-1 sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">مجال التعديل المطلوب <span class="text-rose-600">*</span></label>
                    <select id="cr_category_select" onchange="toggleCrFields(this.value)" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                        <option value="personal">البيانات الأساسية (رقم الهاتف / الجهة المعين بها / ملاحظات)</option>
                        <option value="employment">السجل الوظيفي (الحالة / الموقف / المسمى)</option>
                        <?php if($employee->isAcademic()): ?>
                            <option value="rank">الرتبة العلمية للأكاديمي (تحديث سجل يتدرج_برتبة)</option>
                        <?php endif; ?>
                        <?php if($employee->isAdministrative()): ?>
                            <option value="grade">الدرجة الوظيفية للإداري (تحديث سجل ينال_درجة الأولى–15)</option>
                        <?php endif; ?>
                        <option value="contract">عقود المتعاقدين (إضافة أو تعديل عقد وأجر)</option>
                        <option value="payroll">كشف الراتب الأخير (حالة الصرف / الوظيفة / الدرجة)</option>
                        <option value="custom">تعديل مخصص (JSON يدوي)</option>
                    </select>
                </div>

                <div id="cr-group-personal" class="col-span-1 sm:col-span-2 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم الهاتف المقترح</label>
                            <input type="text" id="cr_phone" value="<?php echo e($employee->phone_number); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-indigo-600">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الجهة المعين بها أول مرة</label>
                            <input type="text" id="cr_entity" value="<?php echo e($employee->initial_appointing_entity); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-indigo-600">
                        </div>
                    </div>
                </div>

                <div id="cr-group-employment" class="col-span-1 sm:col-span-2 hidden space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الموقف الوظيفي</label>
                            <select id="cr_job_position_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="">-- بدون تغيير --</option>
                                <?php $__currentLoopData = $positions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pos): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($pos->job_position_id); ?>" <?php echo e($employee->active_employment?->job_position_id === $pos->job_position_id ? 'selected' : ''); ?>><?php echo e($pos->position_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الحالة الوظيفية</label>
                            <select id="cr_employment_status_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="">-- بدون تغيير --</option>
                                <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $st): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($st->employment_status_id); ?>" <?php echo e($employee->active_employment?->employment_status_id === $st->employment_status_id ? 'selected' : ''); ?>><?php echo e($st->status_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">المسمى الوظيفي</label>
                            <select id="cr_job_title_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="">-- بدون تغيير --</option>
                                <?php $__currentLoopData = $titles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($jt->job_title_id); ?>" <?php echo e($employee->active_employment?->job_title_id === $jt->job_title_id ? 'selected' : ''); ?>><?php echo e($jt->title_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div id="cr-group-grade" class="col-span-1 sm:col-span-2 hidden space-y-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">الدرجة الوظيفية للإداري (الأولى – الخامسة عشرة)</label>
                        <select id="cr_job_grade_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                            <option value="">-- اختر الدرجة الوظيفية --</option>
                            <?php $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jg): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($jg->job_grade_id); ?>" <?php echo e($employee->current_job_grade?->job_grade_id === $jg->job_grade_id ? 'selected' : ''); ?>><?php echo e($jg->grade_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div id="cr-group-rank" class="col-span-1 sm:col-span-2 hidden space-y-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">الرتبة العلمية المقترحة</label>
                        <select id="cr_academic_rank_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                            <?php $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rk): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($rk->academic_rank_id); ?>" <?php echo e($employee->current_academic_rank?->academic_rank_id === $rk->academic_rank_id ? 'selected' : ''); ?>><?php echo e($rk->rank_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div id="cr-group-contract" class="col-span-1 sm:col-span-2 hidden space-y-3">
                    <?php
                        $latestCrContract = $employee->hourlyContractor?->latestContract;
                    ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">العقد المستهدف</label>
                            <select id="cr_target_contract_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="">+ إضافة عقد جديد</option>
                                <?php $__currentLoopData = $employee->hourlyContractor?->contracts ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cntItem): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($cntItem->contract_id); ?>" <?php echo e($latestCrContract?->contract_id === $cntItem->contract_id ? 'selected' : ''); ?>>
                                        تعديل العقد: <?php echo e($cntItem->contract_number ?: $cntItem->contract_start_date?->format('Y-m-d')); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم العقد</label>
                            <input type="text" id="cr_contract_number" value="<?php echo e($latestCrContract?->contract_number ?? ''); ?>" placeholder="تلقائي عند الترك فارغاً" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-indigo-600">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">نظام الأجر</label>
                            <select id="cr_wage_system" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="hourly" <?php echo e(($latestCrContract?->normalized_wage_system ?? 'hourly') === 'hourly' ? 'selected' : ''); ?>>بالساعة</option>
                                <option value="monthly" <?php echo e(($latestCrContract?->normalized_wage_system ?? '') === 'monthly' ? 'selected' : ''); ?>>شهري</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الأجر المعتمد</label>
                            <input type="number" step="0.01" min="0" id="cr_approved_wage" value="<?php echo e($latestCrContract?->approved_wage ?? ''); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-indigo-600">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الساعات الأسبوعية</label>
                            <input type="number" min="1" max="168" id="cr_weekly_hours" value="<?php echo e($latestCrContract?->weekly_hours ?? ''); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-indigo-600">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ بدء العقد</label>
                            <input type="date" id="cr_contract_start_date" value="<?php echo e($latestCrContract?->contract_start_date?->format('Y-m-d') ?? date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-indigo-600">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ انتهاء العقد</label>
                            <input type="date" id="cr_contract_end_date" value="<?php echo e($latestCrContract?->contract_end_date?->format('Y-m-d') ?? ''); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-indigo-600">
                        </div>
                    </div>
                </div>

                <div id="cr-group-payroll" class="col-span-1 sm:col-span-2 hidden space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الحالة بكشف الراتب</label>
                            <select id="cr_payroll_status_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="">-- بدون تغيير --</option>
                                <?php $__currentLoopData = $payrollStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ps): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($ps->payroll_status_id); ?>" <?php echo e($employee->latestPayroll?->payroll_status_id === $ps->payroll_status_id ? 'selected' : ''); ?>><?php echo e($ps->status_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الوظيفة بكشف الراتب</label>
                            <select id="cr_payroll_job_title_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="">-- بدون تغيير --</option>
                                <?php $__currentLoopData = $titles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($jt->job_title_id); ?>" <?php echo e($employee->latestPayroll?->job_title_id === $jt->job_title_id ? 'selected' : ''); ?>><?php echo e($jt->title_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">الدرجة بكشف الراتب</label>
                            <select id="cr_payroll_job_grade_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-indigo-600">
                                <option value="">-- بدون تغيير --</option>
                                <?php $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jg): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($jg->job_grade_id); ?>" <?php echo e($employee->latestPayroll?->job_grade_id === $jg->job_grade_id ? 'selected' : ''); ?>><?php echo e($jg->grade_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div id="cr-group-custom" class="col-span-1 sm:col-span-2 hidden space-y-2.5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">الجدول المستهدف</label>
                        <select id="cr_custom_target_table" onchange="document.getElementById('cr_hidden_target_table').value = this.value;" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono text-xs focus:bg-white focus:border-indigo-600">
                            <option value="employees">employees (البيانات الأساسية)</option>
                            <option value="academic_staff">academic_staff (البيانات الأكاديمية)</option>
                            <option value="administrative_staff">administrative_staff (البيانات الإدارية)</option>
                            <option value="hourly_contractors">hourly_contractors (بيانات التعاقد بالساعة)</option>
                            <option value="contractor_contracts">contractor_contracts (عقود المتعاقدين والأجر)</option>
                            <option value="employee_organizational_units">employee_organizational_units (الوحدة التنظيمية)</option>
                            <?php if($employee->isAcademic()): ?>
                                <option value="academic_rank_histories">academic_rank_histories (الرتبة العلمية)</option>
                            <?php endif; ?>
                            <option value="employment_records">employment_records (السجل الوظيفي)</option>
                            <option value="administrative_grade_histories">administrative_grade_histories (الدرجة الوظيفية للإداري)</option>
                            <option value="payroll_records">payroll_records (كشف الراتب)</option>
                            <option value="employee_qualifications">employee_qualifications (المؤهلات)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">القيم المعدلة (صيغة JSON صالحة)</label>
                        <textarea id="cr_custom_raw" rows="3" placeholder='{"phone_number": "771234567"}' class="w-full bg-slate-50 border border-slate-300 rounded p-2.5 font-mono text-xs focus:bg-white focus:border-indigo-600"></textarea>
                    </div>
                </div>

                <div class="col-span-1 sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">مبرر التعديل / المرجع <span class="text-rose-600">*</span></label>
                    <textarea name="notes" id="cr_notes" rows="2" required placeholder="بناءً على طلب الكادر ومطابقة الوثائق الرسمية..." class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-indigo-600"></textarea>
                </div>
            </div>

            <input type="hidden" name="proposed_changes_raw" id="cr_proposed_changes_raw">

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-new-change-request')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-indigo-800 hover:bg-indigo-900 text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer flex items-center gap-1.5">
                    <i class="fa-solid fa-paper-plane text-[10px]"></i> رفع الطلب للاعتماد الرقمي
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleCrFields(val) {
        ['personal', 'employment', 'rank', 'grade', 'contract', 'payroll', 'custom'].forEach(g => {
            const el = document.getElementById('cr-group-' + g);
            if (el) el.classList.add('hidden');
        });

        const hiddenTable = document.getElementById('cr_hidden_target_table');
        const hiddenRecordId = document.getElementById('cr_hidden_target_record_id');
        const hiddenCategory = document.getElementById('cr_hidden_change_category');
        const currentEmpRecordId = <?php echo json_encode($employee->active_employment?->employment_record_id ?? '', 15, 512) ?>;
        const currentRankHistoryId = <?php echo json_encode($employee->academicStaff?->currentRankAssignment?->rank_history_id ?? '', 15, 512) ?>;
        const currentGradeHistoryId = <?php echo json_encode($employee->administrativeStaff?->currentGradeAssignment?->admin_grade_history_id ?? '', 15, 512) ?>;
        const currentPayrollId = <?php echo json_encode($employee->latestPayroll?->payroll_id ?? '', 15, 512) ?>;

        if (val === 'personal') {
            document.getElementById('cr-group-personal').classList.remove('hidden');
            hiddenTable.value = 'employees';
            hiddenRecordId.value = '';
            hiddenCategory.value = 'personal_data';
        } else if (val === 'employment') {
            document.getElementById('cr-group-employment').classList.remove('hidden');
            hiddenTable.value = 'employment_records';
            hiddenRecordId.value = currentEmpRecordId;
            hiddenCategory.value = 'employment_data';
        } else if (val === 'rank') {
            document.getElementById('cr-group-rank').classList.remove('hidden');
            hiddenTable.value = 'academic_rank_histories';
            hiddenRecordId.value = currentRankHistoryId;
            hiddenCategory.value = 'rank_data';
        } else if (val === 'grade') {
            document.getElementById('cr-group-grade').classList.remove('hidden');
            hiddenTable.value = 'administrative_grade_histories';
            hiddenRecordId.value = currentGradeHistoryId;
            hiddenCategory.value = 'admin_data';
        } else if (val === 'contract') {
            document.getElementById('cr-group-contract').classList.remove('hidden');
            hiddenTable.value = 'contractor_contracts';
            hiddenRecordId.value = document.getElementById('cr_target_contract_id')?.value || '';
            hiddenCategory.value = 'hourly_data';
        } else if (val === 'payroll') {
            document.getElementById('cr-group-payroll').classList.remove('hidden');
            hiddenTable.value = 'payroll_records';
            hiddenRecordId.value = currentPayrollId;
            hiddenCategory.value = 'payroll_data';
        } else {
            document.getElementById('cr-group-custom').classList.remove('hidden');
            const customTableEl = document.getElementById('cr_custom_target_table');
            hiddenTable.value = customTableEl ? customTableEl.value : 'employees';
            hiddenRecordId.value = '';
            hiddenCategory.value = 'other';
        }
    }

    function prepareChangeRequest(event) {
        const cat = document.getElementById('cr_category_select').value;
        const rawInput = document.getElementById('cr_proposed_changes_raw');
        let payload = {};

        if (cat === 'personal') {
            const phone = document.getElementById('cr_phone').value.trim();
            const entity = document.getElementById('cr_entity').value.trim();
            if (phone !== '') payload.phone_number = phone;
            if (entity !== '') payload.initial_appointing_entity = entity;
        } else if (cat === 'employment') {
            const pos = document.getElementById('cr_job_position_id').value;
            const st = document.getElementById('cr_employment_status_id').value;
            const ttl = document.getElementById('cr_job_title_id').value;
            if (pos) payload.job_position_id = pos;
            if (st) payload.employment_status_id = st;
            if (ttl) payload.job_title_id = ttl;
        } else if (cat === 'grade') {
            const grdEl = document.getElementById('cr_job_grade_id');
            if (grdEl && grdEl.value) payload.job_grade_id = grdEl.value;
        } else if (cat === 'rank') {
            const rankEl = document.getElementById('cr_academic_rank_id');
            if (rankEl && rankEl.value) payload.academic_rank_id = rankEl.value;
        } else if (cat === 'contract') {
            const targetSel = document.getElementById('cr_target_contract_id');
            document.getElementById('cr_hidden_target_record_id').value = targetSel ? targetSel.value : '';
            const cNum = document.getElementById('cr_contract_number')?.value.trim();
            const ws = document.getElementById('cr_wage_system')?.value;
            const wage = document.getElementById('cr_approved_wage')?.value.trim();
            const hrs = document.getElementById('cr_weekly_hours')?.value.trim();
            const sDate = document.getElementById('cr_contract_start_date')?.value;
            const eDate = document.getElementById('cr_contract_end_date')?.value;
            if (cNum) payload.contract_number = cNum;
            if (ws) payload.wage_system = ws;
            if (wage !== '' && wage !== undefined) payload.approved_wage = wage;
            if (hrs !== '' && hrs !== undefined) payload.weekly_hours = hrs;
            if (sDate) payload.contract_start_date = sDate;
            if (eDate) payload.contract_end_date = eDate;
        } else if (cat === 'payroll') {
            const ps = document.getElementById('cr_payroll_status_id').value;
            const pt = document.getElementById('cr_payroll_job_title_id')?.value;
            const pg = document.getElementById('cr_payroll_job_grade_id')?.value;
            if (ps) payload.payroll_status_id = ps;
            if (pt) payload.job_title_id = pt;
            if (pg) payload.job_grade_id = pg;
        } else {
            const rawText = document.getElementById('cr_custom_raw').value.trim();
            try {
                const parsed = JSON.parse(rawText);
                if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed) || Object.keys(parsed).length === 0) {
                    throw new Error('empty');
                }
            } catch (e) {
                if (event) event.preventDefault();
                alert('يرجى إدخال كائن JSON صالح يحتوي على حقل واحد على الأقل.');
                return false;
            }
            rawInput.value = rawText;
            return true;
        }

        if (Object.keys(payload).length === 0) {
            if (event) event.preventDefault();
            alert('يرجى إدخال أو تحديد قيمة واحدة على الأقل للتعديل.');
            return false;
        }

        rawInput.value = JSON.stringify(payload);
        return true;
    }
</script>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/modals/new_change_request.blade.php ENDPATH**/ ?>