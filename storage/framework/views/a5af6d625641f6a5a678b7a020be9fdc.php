        <div class="flex-1 flex flex-col min-h-0 gap-1 pb-0 w-full max-w-full overflow-hidden">
            
            <!-- لوحة التحكم وتحديد الأعمدة المدمجة بهوية النظام (Print Hidden) -->
            <form method="GET" action="<?php echo e(route('reports.index')); ?>" class="bg-white border border-slate-300 shadow-xs shrink-0 rounded-xs select-none print:hidden flex flex-col w-full max-w-full">
                <input type="hidden" name="type" value="custom_builder">

                <!-- شريط الإجراءات والفلترة العلوي المدمج -->
                <div class="p-1 px-2 sm:px-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-1.5 sm:gap-2 w-full max-w-full">
                    <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                        <!-- اختيار الكلية / الجهة -->
                        <div class="flex items-center gap-1.5 text-xs w-full sm:w-auto min-w-0">
                            <label class="font-bold text-dark text-xs whitespace-nowrap shrink-0">الجهة / الكلية:</label>
                            <select name="faculty_id" class="bg-white border border-slate-300 px-2 py-0.5 text-xs text-dark font-bold focus:outline-none focus:border-primary rounded-xs w-full sm:w-auto max-w-full truncate">
                                <option value="all">-- كافة الكليات والمراكز (الكل) --</option>
                                <?php $__currentLoopData = $faculties; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $f): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($f->organizational_unit_id); ?>" <?php echo e(request('faculty_id') == $f->organizational_unit_id ? 'selected' : ''); ?>>
                                        <?php echo e($f->unit_name_ar); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <!-- فئة الكادر -->
                        <div class="flex items-center gap-1 text-xs w-full sm:w-auto min-w-0">
                            <label class="font-bold text-dark text-xs whitespace-nowrap shrink-0">الفئة:</label>
                            <select name="staff_type" class="bg-white border border-slate-300 px-2 py-0.5 text-xs text-dark font-bold focus:outline-none focus:border-primary rounded-xs">
                                <option value="all">الكل</option>
                                <option value="academic" <?php echo e(request('staff_type') === 'academic' ? 'selected' : ''); ?>>أكاديمي</option>
                                <option value="administrative" <?php echo e(request('staff_type') === 'administrative' ? 'selected' : ''); ?>>إداري</option>
                                <option value="dual" <?php echo e(request('staff_type') === 'dual' ? 'selected' : ''); ?>>مزدوج</option>
                                <option value="hourly" <?php echo e(request('staff_type') === 'hourly' ? 'selected' : ''); ?>>متعاقد</option>
                            </select>
                        </div>

                        <!-- حالة الاعتماد -->
                        <div class="flex items-center gap-1 text-xs w-full sm:w-auto min-w-0">
                            <label class="font-bold text-dark text-xs whitespace-nowrap shrink-0">الاعتماد:</label>
                            <select name="approval_status" class="bg-white border border-slate-300 px-2 py-0.5 text-xs text-dark font-bold focus:outline-none focus:border-primary rounded-xs">
                                <option value="all">الكل</option>
                                <option value="approved" <?php echo e(request('approval_status') === 'approved' ? 'selected' : ''); ?>>معتمد رسمياً</option>
                                <option value="pending" <?php echo e(request('approval_status') === 'pending' ? 'selected' : ''); ?>>قيد انتظار الاعتماد</option>
                                <option value="under_review" <?php echo e(request('approval_status') === 'under_review' ? 'selected' : ''); ?>>قيد المراجعة</option>
                            </select>
                        </div>

                        <!-- حالة العقد -->
                        <div class="flex items-center gap-1 text-xs w-full sm:w-auto min-w-0">
                            <label class="font-bold text-dark text-xs whitespace-nowrap shrink-0">العقد:</label>
                            <select name="contract_status" class="bg-white border border-slate-300 px-2 py-0.5 text-xs text-dark font-bold focus:outline-none focus:border-primary rounded-xs">
                                <option value="all">الكل</option>
                                <option value="active" <?php echo e(request('contract_status') === 'active' ? 'selected' : ''); ?>>سارٍ</option>
                                <option value="expired" <?php echo e(request('contract_status') === 'expired' ? 'selected' : ''); ?>>منتهٍ</option>
                                <option value="upcoming" <?php echo e(request('contract_status') === 'upcoming' ? 'selected' : ''); ?>>قادم</option>
                            </select>
                        </div>

                        <!-- شارة إحصائية سريعة -->
                        <span class="text-[11px] font-mono bg-primary-surface text-primary px-2 py-0.5 rounded border border-primary/20 font-bold shrink-0">
                            النتائج: <strong class="text-dark"><?php echo e(count($customReportData)); ?></strong> كادر | الأعمدة: <strong id="custom-selected-count-badge" class="text-gold"><?php echo e(count($selectedColumns)); ?></strong>
                        </span>
                    </div>

                    <!-- أزرار العمليات والتصدير والطباعة وطي لوحة الأعمدة -->
                    <div class="flex flex-wrap items-center gap-1 text-xs w-full md:w-auto justify-end">
                        <!-- زر قفل / طي وإظهار لوحة اختيار الأعمدة لتوفير المساحة -->
                        <button type="button" onclick="toggleColumnsPanel()" id="btn-toggle-columns" 
                                class="bg-white hover:bg-slate-100 text-slate-800 font-bold px-2 py-0.5 rounded text-[11px] border border-slate-300 transition cursor-pointer flex items-center gap-1 shadow-2xs"
                                title="طي أو إظهار لوحة اختيار الأعمدة لتوفير المساحة للشاشة والجدول">
                            <i id="icon-toggle-columns" class="fa-solid fa-chevron-up text-primary text-[10px]"></i>
                            <span id="text-toggle-columns">خيارات الأعمدة</span>
                        </button>

                        <button type="button" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = true); updateColumnsCount();" 
                                class="bg-slate-100 hover:bg-slate-200 text-dark font-bold px-1.5 py-0.5 rounded text-[11px] border border-slate-300 transition cursor-pointer">
                            تحديد الكل
                        </button>
                        <button type="button" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = false); updateColumnsCount();" 
                                class="bg-slate-100 hover:bg-slate-200 text-dark font-bold px-1.5 py-0.5 rounded text-[11px] border border-slate-300 transition cursor-pointer">
                            إلغاء التحديد
                        </button>
                        
                        <button type="submit" 
                                class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-0.5 rounded text-xs transition border border-primary-dark flex items-center gap-1 shadow-2xs cursor-pointer">
                            <i class="fa-solid fa-arrows-rotate text-gold text-[10px]"></i>
                            <span>توليد</span>
                        </button>

                        <button type="button" onclick="window.print()" 
                                class="bg-gold hover:bg-gold-light text-slate-900 font-bold px-2 py-0.5 rounded text-xs transition border border-gold-light flex items-center gap-1 shadow-2xs cursor-pointer">
                            <i class="fa-solid fa-print text-xs"></i>
                            <span>طباعة</span>
                        </button>
                    </div>
                </div>

                <!-- شبكة اختيار الأعمدة الحديثة عالية الكثافة (قابلة للطي والإغلاق) -->
                <div id="columns-selection-panel" class="transition-all duration-200 w-full max-w-full">
                    <div class="p-2 bg-white w-full max-w-full">
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 gap-1.5 text-xs w-full max-w-full">
                            <?php $__currentLoopData = $availableColumns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cKey => $cLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <label class="flex items-center gap-1.5 p-1 px-1.5 rounded-xs border border-slate-200 hover:bg-primary-surface hover:border-primary/40 cursor-pointer transition select-none text-[11px] font-semibold text-slate-800 min-w-0 overflow-hidden">
                                    <input type="checkbox" name="columns[]" value="<?php echo e($cKey); ?>" 
                                           onchange="updateColumnsCount()"
                                           class="cb-col-check w-3.5 h-3.5 accent-primary rounded-xs cursor-pointer shrink-0" 
                                           <?php echo e(in_array($cKey, $selectedColumns) ? 'checked' : ''); ?>>
                                    <span class="truncate block min-w-0" title="<?php echo e($cLabel); ?>"><?php echo e($cLabel); ?></span>
                                </label>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                    <!-- شريط سفلي سريع للطي بعد الاختيار -->
                    <div onclick="toggleColumnsPanel()" 
                         class="bg-slate-50 hover:bg-slate-100 border-t border-slate-200 py-0.5 text-center cursor-pointer text-[10.5px] font-bold text-slate-500 hover:text-primary transition flex items-center justify-center gap-1 select-none">
                        <i class="fa-solid fa-chevron-up text-[9px]"></i>
                        <span>طي لوحة خيارات الأعمدة لتوفير المساحة للجدول</span>
                    </div>
                </div>

            </form>

            <script>
                function updateColumnsCount() {
                    const checked = document.querySelectorAll('.cb-col-check:checked').length;
                    const badge = document.getElementById('custom-selected-count-badge');
                    if (badge) badge.textContent = checked;

                    const panel = document.getElementById('columns-selection-panel');
                    const text = document.getElementById('text-toggle-columns');
                    if (panel && panel.classList.contains('hidden') && text) {
                        text.textContent = `إظهار الأعمدة (${checked})`;
                    }
                }

                function toggleColumnsPanel() {
                    const panel = document.getElementById('columns-selection-panel');
                    const icon = document.getElementById('icon-toggle-columns');
                    const text = document.getElementById('text-toggle-columns');
                    const btn = document.getElementById('btn-toggle-columns');
                    if (!panel) return;

                    const isHidden = panel.classList.contains('hidden');
                    if (isHidden) {
                        panel.classList.remove('hidden');
                        if (icon) icon.className = 'fa-solid fa-chevron-up text-primary text-[10px]';
                        if (text) text.textContent = 'طي خيارات الأعمدة';
                        if (btn) btn.className = 'bg-white hover:bg-slate-100 text-slate-800 font-bold px-2.5 py-0.5 rounded text-[11px] border border-slate-300 transition cursor-pointer flex items-center gap-1.5 shadow-2xs';
                        localStorage.setItem('uas_custom_columns_collapsed', 'false');
                    } else {
                        panel.classList.add('hidden');
                        if (icon) icon.className = 'fa-solid fa-chevron-down text-primary text-[10px]';
                        const count = document.querySelectorAll('.cb-col-check:checked').length;
                        if (text) text.textContent = `إظهار الأعمدة (${count})`;
                        if (btn) btn.className = 'bg-primary-surface hover:bg-primary/10 text-primary font-bold px-2.5 py-0.5 rounded text-[11px] border border-primary/40 transition cursor-pointer flex items-center gap-1.5 shadow-2xs';
                        localStorage.setItem('uas_custom_columns_collapsed', 'true');
                    }
                }

                function restoreCustomColumnsState() {
                    if (localStorage.getItem('uas_custom_columns_collapsed') === 'true') {
                        const panel = document.getElementById('columns-selection-panel');
                        const icon = document.getElementById('icon-toggle-columns');
                        const text = document.getElementById('text-toggle-columns');
                        const btn = document.getElementById('btn-toggle-columns');
                        if (panel) {
                            panel.classList.add('hidden');
                            if (icon) icon.className = 'fa-solid fa-chevron-down text-primary text-[10px]';
                            const count = document.querySelectorAll('.cb-col-check:checked').length;
                            if (text) text.textContent = `إظهار الأعمدة (${count})`;
                            if (btn) btn.className = 'bg-primary-surface hover:bg-primary/10 text-primary font-bold px-2.5 py-0.5 rounded text-[11px] border border-primary/40 transition cursor-pointer flex items-center gap-1.5 shadow-2xs';
                        }
                    }
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', restoreCustomColumnsState);
                } else {
                    restoreCustomColumnsState();
                }
            </script>

            <!-- منطقة عرض التقرير المخصص المتكاملة الممتدة لأسفل الشاشة (Data Grid) -->
            <div class="flex-1 bg-white border border-slate-300 shadow-2xs flex flex-col min-h-0 rounded-xs overflow-hidden print:border-none print:shadow-none">
                
                <div class="flex-1 overflow-auto min-h-0 p-3 print:p-0">
                    
                    <!-- الترويسة المعتمدة للتقرير المخصص (تظهر في الطباعة والمعاينة) -->
                    <div class="border-b-2 border-primary pb-2 mb-2 select-none">
                        <div class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 mb-1">
                            <div class="text-right text-[11px] font-bold text-slate-700 leading-snug">
                                <div class="font-black text-primary">الجمهورية اليمنية</div>
                                <div>جامعة إب - نيابة الشؤون الأكاديمية</div>
                                <div class="text-[10px] text-muted">مركز تقارير ومصفوفات الكادر</div>
                            </div>
                            <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-11 h-11 sm:w-14 sm:h-14 shrink-0']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-11 h-11 sm:w-14 sm:h-14 shrink-0']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $attributes = $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $component = $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
                            <div class="text-left text-[11px] font-mono text-slate-700 leading-snug">
                                <div>التاريخ: <span class="font-bold text-dark"><?php echo e(date('Y/m/d')); ?></span></div>
                                <div>الجهة: <span class="font-bold text-primary"><?php echo e($selectedFacultyName); ?></span></div>
                                <div>العدد: <span class="font-bold text-gold"><?php echo e(count($customReportData)); ?></span></div>
                            </div>
                        </div>

                        <?php
                            $customTitleScope = match(request('staff_type')) {
                                'hourly' => 'تقرير بيانات المتعاقدين',
                                'administrative' => 'تقرير بيانات الكادر الإداري',
                                'dual' => 'تقرير بيانات الكادر المزدوج',
                                'academic' => 'تقرير بيانات الكادر الأكاديمي',
                                default => 'تقرير بيانات كادر الجامعة',
                            };
                        ?>
                        <h2 class="text-center text-sm md:text-base font-black text-dark tracking-wide mt-0.5">
                            <?php echo e($customTitleScope); ?> — <?php echo e($selectedFacultyName); ?>

                        </h2>
                    </div>

                    <!-- هيكلية الهاتف: بطاقات التقرير المخصص حسب الأعمدة المختارة فقط -->
                    <div class="md:hidden print:hidden space-y-2.5 mb-2">
                        <?php $__empty_1 = true; $__currentLoopData = $customReportData; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <div class="border border-slate-200 rounded-lg bg-white p-2.5 shadow-2xs text-xs space-y-1.5">
                                <div class="flex items-center justify-between border-b border-slate-100 pb-1">
                                    <span class="font-extrabold text-primary"><?php echo e($row['full_name_ar'] ?? ('سجل #' . ($idx + 1))); ?></span>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 font-mono text-[10px] text-slate-600">#<?php echo e($idx + 1); ?></span>
                                </div>
                                <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                    <?php $__currentLoopData = $selectedColumns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cKey): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <?php if($cKey !== 'serial' && $cKey !== 'full_name_ar'): ?>
                                            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                                                <span class="block text-[10px] text-slate-500 truncate"><?php echo e($availableColumns[$cKey] ?? $cKey); ?></span>
                                                <strong class="text-slate-900 break-words">
                                                    <?php if($cKey === 'doc_link' && !empty($row['doc_name'])): ?>
                                                        <span class="text-primary">مرفق</span>
                                                    <?php else: ?>
                                                        <?php echo e($row[$cKey] ?? '—'); ?>

                                                    <?php endif; ?>
                                                </strong>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <div class="p-6 text-center text-slate-400 font-bold border border-slate-200 rounded-lg bg-white">لا توجد نتائج مطابقة</div>
                        <?php endif; ?>
                    </div>

                    <!-- جدول الأعمدة المخصصة عالي الكثافة للديسكتوب والطباعة فقط -->
                    <div class="hidden md:block print:block overflow-x-auto w-full border border-slate-300 rounded-xs">
                        <table class="w-full text-right text-xs border-collapse">
                            <thead class="bg-primary text-white font-bold sticky top-0 z-10 select-none text-[11px] border-b-2 border-gold shadow-xs">
                                <tr class="divide-x divide-x-reverse divide-primary-dark whitespace-nowrap">
                                    <?php $__currentLoopData = $selectedColumns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cKey): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <th class="py-1 px-2 text-center">
                                            <?php echo e($availableColumns[$cKey] ?? $cKey); ?>

                                        </th>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 font-semibold text-dark text-[11px]">
                                <?php $__empty_1 = true; $__currentLoopData = $customReportData; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <tr class="hover:bg-primary-surface transition divide-x divide-x-reverse divide-slate-200 <?php echo e($idx % 2 == 0 ? 'bg-white' : 'bg-[#fcfdfd]'); ?> whitespace-nowrap">
                                        <?php $__currentLoopData = $selectedColumns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cKey): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <?php
                                                $isNumericOrCode = in_array($cKey, ['serial', 'employee_number', 'national_id', 'date_of_birth', 'bachelor_date', 'master_date', 'phd_date', 'phone_number', 'first_appointment_date', 'academic_appointment_date', 'decision_date']);
                                                $isCentered = $isNumericOrCode || in_array($cKey, ['gender', 'appointment_basis', 'payroll_status', 'payroll_job_grade', 'initial_rank', 'academic_rank', 'academic_status', 'decision_status']);
                                            ?>
                                            <td class="py-1 px-2 <?php echo e($isCentered ? 'text-center' : 'text-right'); ?> <?php echo e($isNumericOrCode ? 'font-mono text-slate-700' : ''); ?> <?php echo e($cKey === 'serial' ? 'font-mono font-bold text-muted w-10 text-center' : ''); ?> <?php echo e($cKey === 'full_name_ar' ? 'font-bold text-primary' : ''); ?>">
                                                <?php if($cKey === 'doc_link' && !empty($row['doc_name'])): ?>
                                                    <span class="text-primary hover:underline font-bold cursor-pointer">فتح الملف</span>
                                                <?php else: ?>
                                                    <?php echo e($row[$cKey] ?? '—'); ?>

                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <tr>
                                        <td colspan="<?php echo e(count($selectedColumns)); ?>" class="py-12 text-center text-muted font-bold">
                                            <i class="fa-solid fa-inbox text-3xl text-slate-300 mb-2 block"></i>
                                            لا توجد بيانات مطابقة لمعايير التقرير المحددة.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot class="bg-slate-100 font-bold text-dark border-t-2 border-slate-300">
                                <tr>
                                    <td colspan="<?php echo e(count($selectedColumns)); ?>" class="py-1 px-2 text-center text-xs text-muted font-mono">
                                        إجمالي عدد السجلات المطابقة: <strong class="text-primary font-bold"><?php echo e(count($customReportData)); ?></strong> عضواً
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- تذييل التوقيعات عند الطباعة الرسمية -->
                    <div class="mt-6 pt-3 border-t border-slate-300 grid grid-cols-3 gap-4 text-center text-[10.5px] font-bold select-none">
                        <div class="space-y-6">
                            <p>المختص / إعداد التقرير</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                        <div class="space-y-6">
                            <p>مدير عام الشؤون الأكاديمية</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                        <div class="space-y-6">
                            <p>نائب رئيس الجامعة للشؤون الأكاديمية</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                    </div>

                </div>

            </div>

        </div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/reports/partials/custom_builder.blade.php ENDPATH**/ ?>