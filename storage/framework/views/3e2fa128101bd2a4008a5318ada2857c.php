<!-- شريط الأدوات: زر قائمة الكادر + مبدل عرض الهاتف (بطاقات قراءة / ورقة A4) + أدوات الزوم -->
<div class="bg-white/95 backdrop-blur-xs border-b border-slate-300 p-1.5 px-2 sm:px-3 flex flex-wrap items-center justify-between gap-1.5 shrink-0 shadow-xs z-30 select-none print:hidden w-full max-w-full">

    <div class="flex items-center gap-1.5 min-w-0">
        <!-- زر السهم الجانبي لفتح قائمة الكادر واختيار موظف على شاشات الهاتف -->
        <button type="button" onclick="toggleEmpDrawer()" id="btn-toggle-emp-drawer"
                class="md:hidden bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1 rounded text-xs transition flex items-center gap-1.5 shadow-2xs cursor-pointer border border-primary-dark shrink-0"
                title="فتح / طي قائمة الكادر">
            <i class="fa-solid fa-users text-gold text-[10px]"></i>
            <span class="text-xs">الكادر</span>
            <i id="emp-drawer-icon" class="fa-solid fa-chevron-left text-[10px] text-emerald-200"></i>
        </button>

        <span class="text-xs font-bold text-dark flex items-center gap-1 min-w-0 truncate">
            <i class="fa-solid fa-file-contract text-primary shrink-0 hidden sm:inline"></i>
            <span class="truncate max-w-[140px] sm:max-w-[220px]"><?php echo e($employee ? $employee->full_name_ar : 'معاينة بيان الحالة'); ?></span>
        </span>
    </div>

    <?php if($employee): ?>
        <!-- مبدل وضع العرض للهاتف فقط: بطاقة واضحة للقراءة مقابل ورقة A4 التفاعلية -->
        <div class="md:hidden inline-flex items-center bg-slate-100 border border-slate-300 rounded p-0.5 text-[11px]">
            <button type="button" id="ind-mode-cards-btn" onclick="switchIndividualMode('cards')" class="px-2 py-0.5 rounded font-bold bg-primary text-white cursor-pointer transition">
                بطاقات
            </button>
            <button type="button" id="ind-mode-a4-btn" onclick="switchIndividualMode('a4')" class="px-2 py-0.5 rounded font-bold text-slate-600 cursor-pointer transition">
                ورقة A4
            </button>
        </div>
    <?php endif; ?>

    <!-- أزرار التقريب والتبعيد والقرص باللمس (تظهر على الديسكتوب أو عند اختيار A4 في الهاتف) -->
    <div id="ind-zoom-controls" class="hidden md:flex items-center gap-1 text-xs shrink-0">
        <button type="button" onclick="fitToPage()"
                class="bg-primary-surface hover:bg-primary text-primary hover:text-white font-bold px-1.5 sm:px-2 py-0.5 rounded text-[11px] sm:text-xs transition border border-primary/30 flex items-center gap-1 cursor-pointer shadow-2xs"
                title="توسيط الشاشة وملاءمة أبعاد الوثيقة">
            <i class="fa-solid fa-expand text-gold text-[10px]"></i>
            <span class="hidden sm:inline">توسيط</span>
        </button>

        <div class="h-4 w-px bg-slate-300 mx-0.5"></div>

        <button type="button" onclick="zoomStep(-0.05)"
                class="bg-slate-100 hover:bg-slate-200 text-dark font-bold w-6 h-6 rounded flex items-center justify-center transition border border-slate-300 cursor-pointer shadow-2xs"
                title="تصغير (تبعيد الزوم)">
            <i class="fa-solid fa-minus text-[10px]"></i>
        </button>

        <span id="zoom-percentage-badge" class="font-mono font-bold text-[11px] sm:text-xs bg-slate-50 border border-slate-300 px-1 sm:px-2 py-0.5 rounded text-primary min-w-[42px] sm:min-w-[50px] text-center shadow-2xs">
            100%
        </span>

        <button type="button" onclick="zoomStep(0.05)"
                class="bg-slate-100 hover:bg-slate-200 text-dark font-bold w-6 h-6 rounded flex items-center justify-center transition border border-slate-300 cursor-pointer shadow-2xs"
                title="تكبير (تقريب الزوم)">
            <i class="fa-solid fa-plus text-[10px]"></i>
        </button>

        <button type="button" onclick="setZoom(1.0)"
                class="bg-slate-100 hover:bg-slate-200 text-dark font-bold px-1.5 py-0.5 rounded text-[10.5px] sm:text-[11px] transition border border-slate-300 cursor-pointer hidden xs:inline-block"
                title="الحجم الأصلي الطبيعي 100%">
            100%
        </button>
    </div>

</div>

<?php if($employee): ?>
    <?php
        $mPrimaryRec = $employee->active_employment;
        $mOu = $employee->current_unit;
        $mFaculty = $mOu?->parent ?? $mOu;
        $mDept = ($mOu && $mOu->parent_unit_id) ? $mOu : null;
        $mPayroll = $employee->latestPayroll;
        $mEarliestRankHistory = $employee->academicStaff?->rankHistories->sortBy('start_date')->first();
        $mBachelor = $qualificationsByLevel['bachelor'];
        $mMaster = $qualificationsByLevel['master'];
        $mPhd = $qualificationsByLevel['phd'];
        $mExactSpec = $employee->exactSpecialization?->specialization_name_ar
            ?? $mPhd?->specialization?->specialization_name_ar
            ?? $mMaster?->specialization?->specialization_name_ar
            ?? $mBachelor?->specialization?->specialization_name_ar
            ?? ($mBachelor?->degree_title ?? '—');
        $mFirstDoc = $employee->documents->first();
        $mFirstDocVersion = $mFirstDoc?->versions?->firstWhere('is_current', true) ?? $mFirstDoc?->versions?->first();
        $mDocNum = $mFirstDoc?->auto_link_number ?? ($employee->employee_number ?: '—');
        $mGenderText = \App\Support\StaffConstants::genderLabel($employee->gender);
        $mFirstAppointDate = $employee->first_appointment_date
            ?? $employee->academicStaff?->academic_appointment_date
            ?? $employee->administrativeStaff?->admin_appointment_date
            ?? $mPrimaryRec?->start_date;
    ?>

    <!-- هيكلية الهاتف المخصصة: بطاقات بيان الحالة القابلة للقراءة الواضحة بدون تصغير 40% -->
    <div id="individual-mobile-summary" class="md:hidden print:hidden p-2.5 space-y-2.5 bg-slate-100 overflow-y-auto">
        <div class="bg-white border border-slate-200 rounded-lg p-3 shadow-2xs">
            <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2 mb-2">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-primary">بيان حالة الكادر التدريسي</div>
                    <h3 class="text-sm font-black text-slate-900"><?php echo e($employee->full_name_ar); ?></h3>
                    <div class="text-[11px] text-slate-500 mt-0.5"><?php echo e($mFaculty?->unit_name_ar ?? 'غير محدد'); ?> <?php echo e($mDept ? '— ' . $mDept->unit_name_ar : ''); ?></div>
                </div>
                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[11px] font-bold shrink-0">ملف #<?php echo e($mDocNum); ?></span>
            </div>
            <div class="grid grid-cols-2 gap-2 text-xs">
                <div class="bg-slate-50 rounded p-2"><span class="block text-[10px] text-slate-500">الموقف الوظيفي</span><strong class="text-slate-900"><?php echo e($mPrimaryRec?->jobPosition?->position_name_ar ?? 'غير محدد'); ?></strong></div>
                <div class="bg-sky-50 rounded p-2"><span class="block text-[10px] text-sky-700">الدرجة الحالية</span><strong class="text-slate-900"><?php echo e($employee->current_academic_rank?->rank_name_ar ?? ($mPrimaryRec?->jobTitle?->title_name_ar ?? 'غير محدد')); ?></strong></div>
                <div class="bg-rose-50 rounded p-2"><span class="block text-[10px] text-rose-700">الوضع الحالي</span><strong class="text-slate-900"><?php echo e($mPrimaryRec?->employmentStatus?->status_name_ar ?? 'غير محدد'); ?></strong></div>
                <div class="bg-emerald-50 rounded p-2"><span class="block text-[10px] text-emerald-700">التخصص الدقيق</span><strong class="text-slate-900"><?php echo e($mExactSpec); ?></strong></div>
            </div>
            <div class="grid grid-cols-2 gap-x-3 gap-y-1.5 text-[11px] mt-2.5 pt-2 border-t border-slate-100">
                <div><span class="text-slate-500">الرقم الوظيفي:</span> <strong class="font-mono"><?php echo e($employee->employee_number ?? '—'); ?></strong></div>
                <div><span class="text-slate-500">الوطني:</span> <strong class="font-mono"><?php echo e($employee->national_id ?? '—'); ?></strong></div>
                <div><span class="text-slate-500">الجوال:</span> <strong class="font-mono"><?php echo e($employee->phone_number ?? '—'); ?></strong></div>
                <div><span class="text-slate-500">الجنس / الميلاد:</span> <strong><?php echo e($mGenderText); ?> <?php echo e($employee->date_of_birth ? '(' . $employee->date_of_birth->format('Y') . ')' : ''); ?></strong></div>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-3 shadow-2xs text-xs space-y-1.5">
            <h4 class="font-black text-slate-800 border-b border-slate-100 pb-1">البيانات بحسب كشف الراتب والتعيين</h4>
            <div class="grid grid-cols-2 gap-2 text-[11px]">
                <div><span class="text-slate-500 block">حالة الراتب:</span> <strong><?php echo e($mPayroll?->payrollStatus?->status_name_ar ?? 'غير محدد'); ?></strong></div>
                <div><span class="text-slate-500 block">الدرجة بالراتب:</span> <strong><?php echo e($mPayroll?->jobGrade?->grade_name_ar ?? $employee->current_job_grade?->grade_name_ar ?? 'غير محدد'); ?></strong></div>
                <div><span class="text-slate-500 block">أول تعيين:</span> <strong class="font-mono"><?php echo e($mFirstAppointDate ? $mFirstAppointDate->format('Y/m/d') : '—'); ?></strong></div>
                <div><span class="text-slate-500 block">تعيين أكاديمي:</span> <strong class="font-mono"><?php echo e($employee->academicStaff?->academic_appointment_date ? $employee->academicStaff->academic_appointment_date->format('Y/m/d') : '—'); ?></strong></div>
                <div><span class="text-slate-500 block">مؤهل التعيين:</span> <strong><?php echo e($employee->appointmentQualLevel?->level_name_ar ?? '—'); ?></strong></div>
                <div><span class="text-slate-500 block">الرتبة عند التعيين:</span> <strong><?php echo e($mEarliestRankHistory?->academicRank?->rank_name_ar ?? '—'); ?></strong></div>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-3 shadow-2xs text-xs space-y-2">
            <h4 class="font-black text-slate-800 border-b border-slate-100 pb-1">المؤهلات العلمية</h4>
            <?php $__currentLoopData = ['الدكتوراة' => $mPhd, 'الماجستير' => $mMaster, 'البكالوريوس' => $mBachelor]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $qHeading => $qObj): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="bg-slate-50 rounded p-2 text-[11px]">
                    <div class="font-bold text-primary mb-0.5"><?php echo e($qHeading); ?>: <?php echo e($qObj?->specialization?->specialization_name_ar ?? ($qObj?->degree_title ?? '—')); ?></div>
                    <div class="text-slate-600 flex flex-wrap gap-x-3">
                        <span>الجامعة: <?php echo e($qObj?->university?->university_name_ar ?? '—'); ?></span>
                        <span>الدولة: <?php echo e($qObj?->country?->country_name_ar ?? '—'); ?></span>
                        <span>التقدير: <?php echo e($qObj?->grade_or_gpa ?? '—'); ?></span>
                        <span>السنة: <strong class="font-mono"><?php echo e($qObj?->graduation_date ? $qObj->graduation_date->format('Y') : '—'); ?></strong></span>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>

        <?php if($employee->isHourly()): ?>
            <?php
                $mHourly = $employee->hourlyContractor;
                $mLatestContract = $mHourly?->latestContract;
            ?>
            <div class="bg-white border border-amber-200 rounded-lg p-3 shadow-2xs text-xs space-y-1.5">
                <h4 class="font-black text-amber-900 border-b border-amber-100 pb-1">بيانات التعاقد والعقد الحالي</h4>
                <div class="grid grid-cols-2 gap-2 text-[11px]">
                    <div><span class="text-slate-500 block">تصنيف الوظيفة:</span> <strong><?php echo e($mHourly?->job_classification ?? 'غير محدد'); ?></strong></div>
                    <div><span class="text-slate-500 block">أول تعاقد:</span> <strong class="font-mono"><?php echo e($mHourly?->first_contract_date?->format('Y/m/d') ?? '—'); ?></strong></div>
                    <div><span class="text-slate-500 block">رقم العقد:</span> <strong class="font-mono"><?php echo e($mLatestContract?->contract_number ?? '—'); ?></strong></div>
                    <div><span class="text-slate-500 block">نظام الأجر / المعتمد:</span> <strong><?php echo e($mLatestContract?->wage_system_label ?? '—'); ?> (<?php echo e($mLatestContract?->approved_wage !== null ? number_format((float) $mLatestContract->approved_wage, 2) : '—'); ?>)</strong></div>
                    <div><span class="text-slate-500 block">المدة:</span> <strong class="font-mono"><?php echo e(($mLatestContract?->contract_start_date ?? $mHourly?->contract_start_date)?->format('Y/m/d') ?? '—'); ?> → <?php echo e(($mLatestContract?->contract_end_date ?? $mHourly?->contract_end_date)?->format('Y/m/d') ?? 'مفتوح'); ?></strong></div>
                    <div><span class="text-slate-500 block">حالة العقد:</span> <strong><?php echo e($mLatestContract?->contract_status_label ?? '—'); ?></strong></div>
                </div>
            </div>
        <?php endif; ?>

        <div class="bg-white border border-slate-200 rounded-lg p-3 shadow-2xs text-xs space-y-1.5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-1">
                <h4 class="font-black text-slate-800">آخر قرار إداري والملف الإلكتروني</h4>
                <?php if($mFirstDocVersion): ?>
                    <a href="<?php echo e(route('archive.preview', $mFirstDocVersion->document_version_id)); ?>" target="_blank" class="px-2 py-0.5 rounded bg-primary-surface text-primary font-bold text-[11px]">فتح الملف</a>
                <?php endif; ?>
            </div>
            <div class="grid grid-cols-2 gap-2 text-[11px]">
                <div><span class="text-slate-500 block">رقم القرار:</span> <strong class="font-mono"><?php echo e($latestDecision?->decision_number ?? '—'); ?></strong></div>
                <div><span class="text-slate-500 block">نوع القرار:</span> <strong><?php echo e($latestDecision?->type?->type_name_ar ?? '—'); ?></strong></div>
                <div><span class="text-slate-500 block">من / إلى:</span> <strong class="font-mono"><?php echo e($latestDecision?->effective_start_date ? $latestDecision->effective_start_date->format('Y/m/d') : '—'); ?> → <?php echo e($latestDecision?->effective_end_date ? $latestDecision->effective_end_date->format('Y/m/d') : '—'); ?></strong></div>
                <div><span class="text-slate-500 block">حالة القرار:</span> <strong><?php echo e($latestDecision ? ($latestDecision->is_valid ? 'سارٍ' : 'غير سارٍ') : '—'); ?></strong></div>
            </div>
            <?php if($employee->notes): ?>
                <div class="text-[11px] text-slate-600 pt-1 border-t border-slate-100"><span class="font-bold">ملاحظات:</span> <?php echo e($employee->notes); ?></div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- مساحة المعاينة الحاوية القابلة للتمرير والقرص باللمس (مخفية افتراضياً على الهاتف حتى يضغط المستخدم ورقة A4، ودائمة الظهور في الطباعة والديسكتوب) -->
<div id="report-preview-container" class="allow-zoom <?php echo e($employee ? 'hidden md:flex' : 'flex'); ?> print:!flex flex-1 overflow-auto p-2 justify-center items-start min-h-0 relative select-none print:p-0 print:overflow-visible w-full max-w-full" data-allow-zoom="true">
    <?php if(!$employee): ?>
        <div class="bg-white p-6 text-center rounded border border-slate-300 my-auto text-xs shadow-md max-w-sm mx-auto">
            <i class="fa-solid fa-user-tie text-3xl text-slate-300 mb-2 block"></i>
            <p class="font-bold text-slate-600 mb-3">اختر أحد أعضاء الكادر من القائمة لعرض بيان حالته الرسمي.</p>
            <button type="button" onclick="openEmpDrawer()" class="md:hidden bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded text-xs transition inline-flex items-center gap-2 shadow cursor-pointer">
                <i class="fa-solid fa-users text-gold"></i>
                <span>فتح قائمة الكادر للاختيار</span>
                <i class="fa-solid fa-chevron-left text-xs"></i>
            </button>
        </div>
    <?php else: ?>
        <?php
            $primaryRec = $employee->active_employment;
            $ou = $employee->current_unit;
            $faculty = $ou?->parent ?? $ou;
            $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
            $payroll = $employee->latestPayroll;
            $earliestRankHistory = $employee->academicStaff?->rankHistories->sortBy('start_date')->first();

            $bachelor = $qualificationsByLevel['bachelor'];
            $master = $qualificationsByLevel['master'];
            $phd = $qualificationsByLevel['phd'];

            $exactSpec = $employee->exactSpecialization?->specialization_name_ar
                ?? $phd?->specialization?->specialization_name_ar
                ?? $master?->specialization?->specialization_name_ar
                ?? $bachelor?->specialization?->specialization_name_ar
                ?? ($bachelor?->degree_title ?? '—');

            $firstDoc = $employee->documents->first();
            $firstDocVersion = $firstDoc?->versions?->firstWhere('is_current', true) ?? $firstDoc?->versions?->first();
            $docNum = $firstDoc?->auto_link_number ?? ($employee->employee_number ?: '—');

            $genderText = \App\Support\StaffConstants::genderLabel($employee->gender);
            $firstAppointDate = $employee->first_appointment_date
                ?? $employee->academicStaff?->academic_appointment_date
                ?? $employee->administrativeStaff?->admin_appointment_date
                ?? $primaryRec?->start_date;
            $decisionDurationText = '—';
            if ($latestDecision?->effective_start_date && $latestDecision?->effective_end_date) {
                $days = $latestDecision->effective_start_date->diffInDays($latestDecision->effective_end_date);
                $decisionDurationText = $days >= 360 ? (round($days / 365, 1) . ' سنة') : ($days . ' يوماً');
            }
        ?>

        <!-- مستند A4 الرسمي مع التحجيم الأصلي المدمج دون انفصال الطبقات -->
        <div id="a4-paper" class="bg-white border border-slate-400 shadow-xl p-5 text-slate-900 text-xs space-y-2.5 print:border-none print:shadow-none print:p-0 print:max-w-none print:w-full shrink-0"
             style="width: 800px; min-width: 800px; max-width: 800px; font-family: Arial, 'Cairo', Tahoma, sans-serif; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important;">

            <!-- 1. الترويسة المعتمدة -->
            <div class="flex justify-between items-start select-none pt-1">
                <div class="w-36 text-right">
                    <img src="<?php echo e(asset('images/logo.png')); ?>" alt="جامعة إب" class="h-[88px] w-auto object-contain inline-block drop-shadow-xs" onerror="this.onerror=null; this.src='/images/logo.png'">
                </div>

                <div class="flex-1 flex flex-col items-center justify-center text-center px-2">
                    <div class="px-8 py-1 rounded-sm border border-[#9bb7d4] text-[#113f67] font-black text-sm tracking-wide shadow-2xs"
                         style="background-color: #d8e5f2;">
                        بيان حالة الكادر التدريسي بالجامعة
                    </div>

                    <div class="font-bold text-[13px] text-dark mt-1">
                        الخاصة بـ / <span class="font-black text-black"><?php echo e($employee->full_name_ar); ?></span>
                    </div>

                    <table class="mt-1 text-center font-bold text-xs border border-black border-collapse" style="width: auto;">
                        <tr>
                            <td style="background-color: #eae5d9; border: 1px solid black; padding: 2px 10px; font-size: 11px;">الموقف الوظيفي</td>
                            <td style="background-color: #ffffff; border: 1px solid black; padding: 2px 14px; font-weight: bold; font-size: 11px;"><?php echo e($primaryRec?->jobPosition?->position_name_ar ?? 'غير محدد'); ?></td>
                        </tr>
                    </table>
                </div>

                <div class="w-32 flex justify-end">
                    <table class="border border-black border-collapse text-center font-bold text-xs" style="width: 75px;">
                        <tr>
                            <td style="background-color: #eae5d9; border: 1px solid black; padding: 2px; font-size: 10.5px;">رقم الملف</td>
                        </tr>
                        <tr>
                            <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-size: 12px; font-family: monospace;">
                                <?php echo e($docNum); ?>

                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- 2. جدول البيانات الشخصية -->
            <table class="w-full text-center border border-black border-collapse text-[11px] font-bold" style="border: 1.5px solid black;">
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 3px;">الرقم</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 36%; padding: 3px; font-family: monospace;"><?php echo e($docNum); ?></td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 16%; padding: 3px;">الرقم الوطني</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 34%; padding: 3px; font-family: monospace;"><?php echo e($employee->national_id ?? '-'); ?></td>
                </tr>
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">الاسم</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;" class="font-black"><?php echo e($employee->full_name_ar); ?></td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">الرقم الوظيفي</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-family: monospace;"><?php echo e($employee->employee_number ?? '-'); ?></td>
                </tr>
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">الجنس</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;"><?php echo e($genderText); ?></td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">رقم الجوال</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-family: monospace;"><?php echo e($employee->phone_number ?? '-'); ?></td>
                </tr>
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">تاريخ الميلاد</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-family: monospace;"><?php echo e($employee->date_of_birth ? $employee->date_of_birth->format('Y') : '-'); ?></td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">مكان الميلاد</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;"><?php echo e($employee->place_of_birth ?? '-'); ?></td>
                </tr>
            </table>

            <!-- 3. جدول البيانات بحسب كشف الراتب -->
            <table class="w-full text-center border border-black border-collapse text-[11px] font-bold" style="border: 1.5px solid black;">
                <tr>
                    <td rowspan="2" style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 4px; font-size: 10px;">البيانات بحسب كشف الراتب</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 28%; padding: 3px;">الحالة بحسب كشف الراتب</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 30%; padding: 3px;">الوظيفة الحالية بكشف الراتب</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 28%; padding: 3px;">الدرجة بحسب كشف الراتب</td>
                </tr>
                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;"><?php echo e($payroll?->payrollStatus?->status_name_ar ?? 'غير محدد'); ?></td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;"><?php echo e($payroll?->jobTitle?->title_name_ar ?? $primaryRec?->jobTitle?->title_name_ar ?? 'غير محدد'); ?></td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;"><?php echo e($payroll?->jobGrade?->grade_name_ar ?? $employee->current_job_grade?->grade_name_ar ?? 'غير محدد'); ?></td>
                </tr>
            </table>

            <!-- 4. جدول الشؤون الأكاديمية والشهادات والقرارات -->
            <table class="w-full text-center border border-black border-collapse text-[10.5px] font-bold" style="border: 1.5px solid black;">
                <tr>
                    <td colspan="5" style="background-color: #eae5d9; border: 1px solid black; padding: 4px; font-size: 11.5px; font-weight: bold;">
                        البيانات بحسب الملفات بالادارة العامة للشئون الاكاديمية
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #fce4d6; border: 1px solid black; width: 44%; padding: 3px; font-size: 11px;">بيانات التعيين</td>
                    <td rowspan="19" style="background-color: #eae5d9; border: 1px solid black; width: 26px; padding: 4px; writing-mode: vertical-rl; transform: rotate(180deg); font-weight: bold; font-size: 11px; white-space: nowrap;">
                        بيانات الشهادات العلمية
                    </td>
                    <td colspan="3" style="background-color: #fce4d6; border: 1px solid black; width: 52%; padding: 3px; font-size: 11px;">شهادة البكالوريوس</td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ التعيين بالوظيفة لاول مرة</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 2.5px;">التخصص</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($bachelor?->specialization?->specialization_name_ar ?? ($bachelor?->degree_title ?? '—')); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($firstAppointDate ? $firstAppointDate->format('Y/m/d') : '—'); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التقدير</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($bachelor?->grade_or_gpa ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجهة المعين بها</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخها</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($bachelor?->graduation_date ? $bachelor->graduation_date->format('Y') : '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;"><?php echo e($employee->initial_appointing_entity ?? ($faculty?->unit_name_ar ?? '—')); ?></td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجامعة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($bachelor?->university?->university_name_ar ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ التعين بالجامعة اكاديمي</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدولة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($bachelor?->country?->country_name_ar ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($employee->academicStaff?->academic_appointment_date ? $employee->academicStaff->academic_appointment_date->format('Y/m/d') : '—'); ?>

                    </td>
                    <td colspan="3" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">شهادة الماجستير</td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">المؤهل عند التعيين بالجامعة</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التخصص</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($master?->specialization?->specialization_name_ar ?? ($master?->degree_title ?? '—')); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($employee->appointmentQualLevel?->level_name_ar ?? '—'); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التقدير</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($master?->grade_or_gpa ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدرجة المعين فيها</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخها</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($master?->graduation_date ? $master->graduation_date->format('Y') : '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($earliestRankHistory?->academicRank?->rank_name_ar ?? '—'); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجامعة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($master?->university?->university_name_ar ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الكلية</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدولة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($master?->country?->country_name_ar ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($faculty?->unit_name_ar ?? 'غير محدد'); ?>

                    </td>
                    <td colspan="3" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">شهادة الدكتوراة</td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">القسم</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التخصص</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($phd?->specialization?->specialization_name_ar ?? ($phd?->degree_title ?? '—')); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($dept?->unit_name_ar ?? '—'); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التقدير</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($phd?->grade_or_gpa ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدرجة الحالية</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخها</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($phd?->graduation_date ? $phd->graduation_date->format('Y') : '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #e6f0fa; border: 1px solid black; padding: 2.5px; font-weight: black; color: #000;">
                        <?php echo e($employee->current_academic_rank?->rank_name_ar ?? ($primaryRec?->jobTitle?->title_name_ar ?? 'غير محدد')); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجامعة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($phd?->university?->university_name_ar ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الوضع الحالي</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدولة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($phd?->country?->country_name_ar ?? '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #fde8e8; border: 1px solid black; padding: 2.5px; font-weight: black; color: #000;">
                        <?php echo e($primaryRec?->employmentStatus?->status_name_ar ?? 'غير محدد'); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التخصص الدقيق</td>
                    <td colspan="2" style="background-color: #e2f5ee; border: 1px solid black; padding: 2.5px; font-weight: black;">
                        <?php echo e($exactSpec); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الملف الالكتروني</td>
                    <td colspan="4" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">
                        خاص بأخر القرارات / ايفاد / تفرغ / اجازة
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($firstDoc?->document_title ?? ($docNum !== '—' ? $docNum . '.PDF' : '—')); ?>

                    </td>
                    <td colspan="2" style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 2.5px;">رقم اخر قرار</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 12%; padding: 2.5px; font-family: monospace;">
                        <?php echo e($latestDecision?->decision_number ?? '—'); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 13%; padding: 2.5px;">تاريخ بدايته</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 15%; padding: 2.5px; font-family: monospace;">
                        <?php echo e($latestDecision?->effective_start_date ? $latestDecision->effective_start_date->format('Y/m/d') : '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; color: #888;">
                        <?php if($firstDocVersion): ?>
                            <a href="<?php echo e(route('archive.preview', $firstDocVersion->document_version_id)); ?>" target="_blank" class="text-primary underline">فتح الملف</a>
                        <?php else: ?>
                            غير مرفق
                        <?php endif; ?>
                    </td>
                    <td colspan="2" style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">نوعة</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($latestDecision?->type?->type_name_ar ?? '—'); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ نهايته</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($latestDecision?->effective_end_date ? $latestDecision->effective_end_date->format('Y/m/d') : '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        <?php echo e($docNum); ?>

                    </td>
                    <td colspan="2" style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">مدته</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($decisionDurationText); ?>

                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">حالة القرار</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        <?php echo e($latestDecision ? ($latestDecision->is_valid ? 'سارٍ' : 'غير سارٍ') : '—'); ?>

                    </td>
                </tr>

                <tr>
                    <td colspan="5" style="border: none; padding: 0;">
                        <table class="w-full text-center border-collapse" style="border-top: 1px solid black;">
                            <tr>
                                <td style="background-color: #ffffff; border: 1px solid black; width: 85%; padding: 3px; font-weight: bold;">
                                    <?php echo e($employee->notes ?: '—'); ?>

                                </td>
                                <td style="background-color: #eae5d9; border: 1px solid black; width: 15%; padding: 3px; font-weight: bold;">
                                    ملاحظات
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <?php if($employee->isHourly()): ?>
                <?php
                    $a4Hourly = $employee->hourlyContractor;
                    $a4Contract = $a4Hourly?->latestContract;
                ?>
                <table class="w-full text-center border border-black border-collapse text-[10.5px] font-bold" style="border: 1.5px solid black;">
                    <tr>
                        <td colspan="6" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">
                            بيانات التعاقد والعقد الحالي (المتعاقدون)
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تصنيف الوظيفة</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;"><?php echo e($a4Hourly?->job_classification ?? 'غير محدد'); ?></td>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ التعاقد الأول</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;"><?php echo e($a4Hourly?->first_contract_date?->format('Y/m/d') ?? '—'); ?></td>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">رقم العقد</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;"><?php echo e($a4Contract?->contract_number ?? '—'); ?></td>
                    </tr>
                    <tr>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">نظام الأجر</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;"><?php echo e($a4Contract?->wage_system_label ?? '—'); ?></td>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الأجر / الساعات</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;"><?php echo e($a4Contract?->approved_wage !== null ? number_format((float) $a4Contract->approved_wage, 2) : '—'); ?> / <?php echo e($a4Contract?->weekly_hours ?? $a4Hourly?->weekly_hours ?? '—'); ?> س</td>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">مدة وحالة العقد</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;"><?php echo e(($a4Contract?->contract_start_date ?? $a4Hourly?->contract_start_date)?->format('Y/m/d') ?? '—'); ?> → <?php echo e(($a4Contract?->contract_end_date ?? $a4Hourly?->contract_end_date)?->format('Y/m/d') ?? 'مفتوح'); ?> (<?php echo e($a4Contract?->contract_status_label ?? '—'); ?>)</td>
                    </tr>
                </table>
            <?php endif; ?>

        </div>
    <?php endif; ?>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/reports/partials/_individual_preview.blade.php ENDPATH**/ ?>