<?php $__env->startSection('title', 'جامعة إب - تقرير عقود المتعاقدين والمستحقات'); ?>

<?php $__env->startSection('content'); ?>
<div id="reports-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-hidden transition-opacity duration-150">

    <?php echo $__env->make('reports.partials._tabs_bar', ['activeTab' => 'contractors'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <div class="flex-1 flex flex-col gap-1.5 pb-4 lg:pb-0 lg:min-h-0">

        
        <div class="hidden print:flex items-center justify-between border-b-2 border-primary pb-2 mb-2">
            <div class="text-right">
                <div class="text-[10px] font-bold text-slate-600">الجمهورية اليمنية — جامعة إب</div>
                <h2 class="text-sm font-black text-primary">تقرير عقود المتعاقدين وحالاتها والمستحقات التقديرية</h2>
            </div>
            <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-10 h-10']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-10 h-10']); ?>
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
            <div class="text-left font-mono text-[10px] text-slate-600">
                <div>التاريخ: <strong><?php echo e(date('Y-m-d')); ?>م</strong></div>
                <div>العقود المعروضة: <strong><?php echo e($contracts->count()); ?></strong></div>
            </div>
        </div>

        
        <div class="bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-xs space-y-2 shrink-0 print:hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2 text-xs">
                <div class="flex flex-wrap items-center gap-1.5">
                    <?php
                        $quickStatuses = [
                            'all'           => ['label' => 'الكل',               'count' => $summary['total']],
                            'active'        => ['label' => 'نشط',                'count' => $summary['active']],
                            'expiring_soon' => ['label' => 'ينتهي قريباً',      'count' => $summary['expiring_soon']],
                            'expired'       => ['label' => 'منتهي',              'count' => $summary['expired']],
                            'upcoming'      => ['label' => 'قادم',               'count' => $summary['upcoming']],
                        ];
                    ?>
                    <?php $__currentLoopData = $quickStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $qsKey => $qs): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <a href="<?php echo e(route('reports.contractors', ['contract_status' => $qsKey])); ?>"
                           class="px-2.5 py-1 rounded-md font-bold border transition <?php echo e($statusFilter === $qsKey ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200'); ?>">
                            <?php echo e($qs['label']); ?> <span class="font-mono text-[11px] opacity-80 mr-1"><?php echo e(number_format($qs['count'])); ?></span>
                        </a>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>

                <div class="flex flex-wrap items-center gap-2 font-mono text-[11px] text-slate-600">
                    <?php if(($summary['pending_approval'] ?? 0) > 0): ?>
                        <span class="bg-slate-100 border border-slate-200 text-slate-700 px-2 py-1 rounded font-sans font-bold">
                            بانتظار الاعتماد: <?php echo e($summary['pending_approval']); ?>

                        </span>
                    <?php endif; ?>
                    <span class="bg-slate-50 border border-slate-200 text-slate-700 px-2 py-1 rounded">
                        المعروض: <strong><?php echo e(number_format($contracts->count())); ?></strong>
                    </span>
                    <span class="bg-slate-50 border border-slate-200 text-slate-700 px-2 py-1 rounded">
                        المستحق الشهري: <strong class="text-slate-900"><?php echo e(number_format($financialSummary['displayed_estimated_due'], 2)); ?></strong>
                    </span>
                </div>
            </div>

            <form method="GET" action="<?php echo e(route('reports.contractors')); ?>" class="flex flex-wrap items-center gap-1.5 text-xs">
                <div class="relative w-44">
                    <input type="text" name="search" value="<?php echo e(request('search')); ?>" placeholder="بحث بالاسم أو العقد..."
                           class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2 py-1.5 rounded-md text-slate-700 focus:outline-none focus:border-primary">
                    <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>

                <select name="contract_status" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                    <option value="all" <?php echo e($statusFilter === 'all' ? 'selected' : ''); ?>>كل الحالات</option>
                    <option value="active" <?php echo e($statusFilter === 'active' ? 'selected' : ''); ?>>نشط</option>
                    <option value="expiring_soon" <?php echo e($statusFilter === 'expiring_soon' ? 'selected' : ''); ?>>ينتهي خلال 30 يوماً</option>
                    <option value="expired" <?php echo e($statusFilter === 'expired' ? 'selected' : ''); ?>>منتهٍ</option>
                    <option value="upcoming" <?php echo e($statusFilter === 'upcoming' ? 'selected' : ''); ?>>قادم</option>
                </select>

                <select name="faculty_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary max-w-[160px]">
                    <option value="all">كل الكليات</option>
                    <?php $__currentLoopData = $faculties; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fac): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($fac->organizational_unit_id); ?>" <?php echo e(request('faculty_id') === $fac->organizational_unit_id ? 'selected' : ''); ?>><?php echo e($fac->unit_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>

                <select name="job_classification" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                    <option value="all">كل التصنيفات</option>
                    <option value="أكاديمي" <?php echo e(request('job_classification') === 'أكاديمي' ? 'selected' : ''); ?>>أكاديمي</option>
                    <option value="إداري" <?php echo e(request('job_classification') === 'إداري' ? 'selected' : ''); ?>>إداري</option>
                    <option value="فني" <?php echo e(request('job_classification') === 'فني' ? 'selected' : ''); ?>>فني</option>
                </select>

                <select name="wage_system" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                    <option value="all">كل أنظمة الأجر</option>
                    <option value="hourly" <?php echo e(request('wage_system') === 'hourly' ? 'selected' : ''); ?>>بالساعة</option>
                    <option value="monthly" <?php echo e(request('wage_system') === 'monthly' ? 'selected' : ''); ?>>شهري</option>
                </select>

                <select name="approval_status" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                    <option value="all">كل الاعتماد</option>
                    <option value="approved" <?php echo e(request('approval_status') === 'approved' ? 'selected' : ''); ?>>معتمد</option>
                    <option value="pending" <?php echo e(request('approval_status') === 'pending' ? 'selected' : ''); ?>>بانتظار الاعتماد</option>
                    <option value="under_review" <?php echo e(request('approval_status') === 'under_review' ? 'selected' : ''); ?>>قيد المراجعة</option>
                </select>

                <select name="contract_year" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded-md font-mono text-slate-700 font-medium focus:outline-none focus:border-primary">
                    <option value="">كل السنوات</option>
                    <?php $__currentLoopData = $availableYears; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $yr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($yr); ?>" <?php echo e((string) request('contract_year') === (string) $yr ? 'selected' : ''); ?>><?php echo e($yr); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>

                <?php if(request()->anyFilled(['faculty_id', 'job_classification', 'wage_system', 'approval_status', 'contract_year', 'search']) || ($statusFilter !== 'all')): ?>
                    <a href="<?php echo e(route('reports.contractors')); ?>" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-md border border-slate-300 font-bold" title="تصفير">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                <?php endif; ?>
            </form>
        </div>

        
        <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden print:border-slate-400">
            <div class="flex-1 overflow-y-auto overflow-x-auto min-h-0">
                <table class="w-full text-right text-xs border-collapse">
                    <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                        <tr>
                            <th class="py-2.5 px-2.5 w-10 text-center text-slate-500">#</th>
                            <th class="py-2.5 px-2.5">رقم العقد</th>
                            <th class="py-2.5 px-2.5">اسم المتعاقد</th>
                            <th class="py-2.5 px-2.5">التصنيف</th>
                            <th class="py-2.5 px-2.5">الكلية / القسم</th>
                            <th class="py-2.5 px-2.5">نظام الأجر</th>
                            <th class="py-2.5 px-2.5 text-center">الأجر</th>
                            <th class="py-2.5 px-2.5 text-center">ساعات</th>
                            <th class="py-2.5 px-2.5 text-center">المستحق الشهري</th>
                            <th class="py-2.5 px-2.5 text-center">البداية</th>
                            <th class="py-2.5 px-2.5 text-center">الانتهاء</th>
                            <th class="py-2.5 px-2.5 text-center">الحالة</th>
                            <th class="py-2.5 px-2.5 text-center">الاعتماد</th>
                            <th class="py-2.5 px-2.5 text-center print:hidden">طباعة</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php $__empty_1 = true; $__currentLoopData = $contracts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $con): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <?php
                                $emp = $con->employee;
                                $ou = $emp?->current_unit;
                                $faculty = $ou?->parent ?? $ou;
                                $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
                                $statusBadge = match($con->contract_status) {
                                    'active'   => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'نشط'],
                                    'expired'  => ['bg-rose-50 text-rose-700 border-rose-200', 'منتهٍ'],
                                    default    => ['bg-slate-100 text-slate-600 border-slate-200', $con->contract_status === 'upcoming' ? 'قادم' : 'غير محدد'],
                                };
                                $apStatus = $emp?->approval_status ?? 'approved';
                                $apBadge = match($apStatus) {
                                    'approved' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'معتمد'],
                                    'rejected' => ['bg-rose-50 text-rose-700 border-rose-200', 'مرفوض'],
                                    default    => ['bg-slate-100 text-slate-600 border-slate-200', \App\Support\StaffConstants::approvalStatusLabel($apStatus)],
                                };
                            ?>
                            <tr class="hover:bg-slate-50/70 transition <?php echo e($idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30'); ?>">
                                <td class="py-2 px-2.5 text-center font-mono text-slate-400"><?php echo e($idx + 1); ?></td>
                                <td class="py-2 px-2.5 font-mono font-bold text-slate-900 whitespace-nowrap"><?php echo e($con->contract_number ?? '—'); ?></td>
                                <td class="py-2 px-2.5 font-semibold text-primary">
                                    <?php if($emp): ?>
                                        <a href="<?php echo e(route('employees.show', $emp->employee_id)); ?>" class="hover:underline"><?php echo e($emp->full_name_ar); ?></a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td class="py-2 px-2.5 text-slate-700 whitespace-nowrap"><?php echo e($emp?->hourlyContractor?->job_classification ?? 'غير محدد'); ?></td>
                                <td class="py-2 px-2.5 text-slate-600">
                                    <div><?php echo e($faculty?->unit_name_ar ?? '—'); ?></div>
                                    <?php if($dept): ?>
                                        <div class="text-[10.5px] text-slate-400"><?php echo e($dept->unit_name_ar); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2 px-2.5 font-semibold text-slate-700 whitespace-nowrap"><?php echo e($con->wage_system_label); ?></td>
                                <td class="py-2 px-2.5 text-center font-mono whitespace-nowrap"><?php echo e($con->approved_wage !== null ? number_format((float) $con->approved_wage, 2) : '—'); ?></td>
                                <td class="py-2 px-2.5 text-center font-mono"><?php echo e($con->weekly_hours ?? '—'); ?></td>
                                <td class="py-2 px-2.5 text-center font-mono font-bold text-slate-800 whitespace-nowrap"><?php echo e($con->estimated_monthly_due !== null ? number_format($con->estimated_monthly_due, 2) : '—'); ?></td>
                                <td class="py-2 px-2.5 text-center font-mono text-slate-600 whitespace-nowrap"><?php echo e($con->contract_start_date?->format('Y-m-d') ?? '—'); ?></td>
                                <td class="py-2 px-2.5 text-center font-mono text-slate-600 whitespace-nowrap"><?php echo e($con->contract_end_date?->format('Y-m-d') ?? '—'); ?></td>
                                <td class="py-2 px-2.5 text-center whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium border <?php echo e($statusBadge[0]); ?>">
                                        <?php echo e($statusBadge[1]); ?>

                                    </span>
                                </td>
                                <td class="py-2 px-2.5 text-center whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium border <?php echo e($apBadge[0]); ?>">
                                        <?php echo e($apBadge[1]); ?>

                                    </span>
                                </td>
                                <td class="py-2 px-2.5 text-center print:hidden">
                                    <?php if($emp): ?>
                                        <a href="<?php echo e(route('employees.contracts.print', [$emp->employee_id, $con->contract_id])); ?>" target="_blank" class="text-slate-500 hover:text-primary font-bold" title="طباعة نموذج العقد">
                                            <i class="fa-solid fa-print"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="14" class="py-10 text-center text-slate-400 text-xs">لا توجد عقود مطابقة لمعايير التصفية.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if($contracts->count() > 0): ?>
                <div class="shrink-0 bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                    <span class="text-slate-700">إجمالي المستحق الشهري التقديري للعقود المعروضة:</span>
                    <span class="font-mono text-slate-900 font-extrabold text-sm"><?php echo e(number_format($financialSummary['displayed_estimated_due'], 2)); ?></span>
                </div>
            <?php endif; ?>
        </div>

    </div>

</div>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<?php echo $__env->make('reports.partials._workspace_scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\decisions\contractors_report.blade.php ENDPATH**/ ?>