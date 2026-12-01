        <div class="flex-1 bg-white border border-slate-300 shadow-xs flex flex-col min-h-0 rounded-xs w-full max-w-full overflow-hidden">
            <?php if($matrixCode !== 'star1'): ?>
                <!-- أدوات العرض (كلاهما / الجدول / المخطط) لمصفوفات الإحصاء -->
                <div class="p-1.5 px-2 border-b border-slate-300 bg-slate-50 flex items-center justify-end gap-1.5 print:hidden select-none shrink-0 w-full max-w-full">
                    <div class="inline-flex items-center bg-white border border-slate-300 rounded p-0.5 text-xs shadow-2xs">
                        <button type="button" onclick="toggleMatrixView('both')" id="btn-view-both" class="px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer">
                            كلاهما
                        </button>
                        <button type="button" onclick="toggleMatrixView('table')" id="btn-view-table" class="px-2 py-0.5 rounded font-bold transition text-slate-600 hover:text-primary cursor-pointer">
                            الجدول
                        </button>
                        <button type="button" onclick="toggleMatrixView('chart')" id="btn-view-chart" class="px-2 py-0.5 rounded font-bold transition text-slate-600 hover:text-primary cursor-pointer">
                            المخطط
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <!-- محتوى المصفوفة المحددة -->
            <div class="flex-1 overflow-auto p-3 bg-slate-50 print:bg-white print:p-0">
                <div class="bg-white p-4 border border-slate-300 shadow-sm print:border-none print:shadow-none print:p-0">
                    
                    
                    <?php if($matrixCode === 'star1'): ?>
                        <?php echo $__env->make('reports.partials._star1_content', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php else: ?>
                        <!-- =================== الصفحة الأولى: ورقة الجدول الإحصائي A4 كاملة بالعرض =================== -->
                        <div id="matrix-table-container" class="print-table-sheet">
                            <!-- ترويسة التقرير الرسمية لصفحة الجدول المطابقة للإكسل 1:1 -->
                            <div class="border-b-2 border-slate-700 pb-2 mb-3 flex items-center justify-between flex-wrap gap-2 select-none print:pb-1.5 print:mb-2">
                                <!-- الجانب الأيمن: شعار الجمهورية اليمنية وجامعة إب -->
                                <div class="flex items-center gap-2.5">
                                    <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-12 h-12 print:w-11 print:h-11']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-12 h-12 print:w-11 print:h-11']); ?>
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
                                    <div class="text-right">
                                        <div class="text-[10px] font-bold text-slate-700 leading-tight">الجمهورية اليمنية</div>
                                        <div class="text-xs font-black text-primary leading-tight">جامعة إب</div>
                                        <div class="text-[9.5px] font-bold text-slate-500 leading-tight">نيابة الشؤون الأكاديمية</div>
                                    </div>
                                </div>

                                <!-- الوسط: العنوان الرسمي للإحصائية -->
                                <div class="text-center w-full md:w-auto md:flex-1 print:flex-1">
                                    <h2 class="text-sm sm:text-base font-black text-slate-900 leading-tight print:text-sm">
                                        احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب <?php echo e($matrixData['colHeader']); ?>

                                    </h2>
                                    <p class="text-[10px] font-mono text-slate-500 mt-0.5">رمز المصفوفة المرجعية: <strong class="text-primary font-bold"><?php echo e(strtoupper($matrixCode)); ?></strong> | التاريخ: <strong><?php echo e(date('Y/m/d')); ?>م</strong></p>
                                </div>

                                <!-- الجانب الأيسر: شارة التصفية الرسمية المطابقة للإكسل (مستمر) -->
                                <div class="flex items-center gap-2">
                                    <span class="bg-white border-2 border-black px-3 py-0.5 text-xs font-black shadow-2xs print:px-2.5 print:py-0 print:text-[11px]">
                                        مستمر
                                    </span>
                                </div>
                            </div>

                            <!-- هيكلية الهاتف: ملخص الإجماليات + بطاقة لكل كلية بدون تمرير أفقي عريض -->
                            <div class="md:hidden print:hidden space-y-2.5 mb-3">
                                <div class="bg-[#d9e1f2] border border-slate-400 rounded-lg p-2.5 shadow-2xs text-xs">
                                    <div class="flex items-center justify-between font-black text-slate-900 border-b border-slate-300 pb-1 mb-1.5">
                                        <span>الإجمالي العام لكل التصنيفات</span>
                                        <span class="px-2 py-0.5 rounded bg-primary text-white font-mono"><?php echo e($matrixData['grandTotal']); ?></span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                        <?php $__currentLoopData = $matrixData['columns']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <?php $cTotal = $matrixData['colTotals'][$col] ?? 0; ?>
                                            <div class="bg-white/90 rounded px-2 py-1 flex items-center justify-between gap-1">
                                                <span class="font-bold text-slate-700 truncate"><?php echo e($col); ?></span>
                                                <strong class="font-mono text-slate-900"><?php echo e($cTotal); ?></strong>
                                            </div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>
                                </div>

                                <?php $__currentLoopData = $matrixData['faculties']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $f): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php
                                        $fName = is_object($f) ? $f->unit_name_ar : (string)$f;
                                        $rTotal = $matrixData['rowTotals'][$fName] ?? 0;
                                    ?>
                                    <div class="border border-slate-200 rounded-lg bg-white p-2.5 shadow-2xs text-xs">
                                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1.5 mb-2">
                                            <span class="font-extrabold text-slate-900"><?php echo e($fName); ?></span>
                                            <span class="px-2 py-0.5 rounded bg-[#d9e1f2] text-slate-900 font-mono font-black text-[11px] shrink-0">الإجمالي: <?php echo e($rTotal); ?></span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                            <?php $__currentLoopData = $matrixData['columns']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <?php $val = $matrixData['matrix'][$fName][$col] ?? 0; ?>
                                                <div class="rounded px-2 py-1 flex items-center justify-between gap-1 <?php echo e($val > 0 ? 'bg-[#fce4d6]/60 text-slate-900' : 'bg-slate-50 text-slate-400'); ?>">
                                                    <span class="truncate"><?php echo e($col); ?></span>
                                                    <strong class="font-mono <?php echo e($val > 0 ? 'text-black font-black' : ''); ?>"><?php echo e($val); ?></strong>
                                                </div>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </div>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>

                            <!-- 1. جدول المصفوفة الشبكي المعتمد للديسكتوب والطباعة 1:1 -->
                            <div class="hidden md:block print:block overflow-x-auto pb-1 print:pb-0 w-full">
                                <table class="w-full text-right text-xs border-collapse border border-black shadow-2xs matrix-table">
                                    <thead>
                                        <tr>
                                            <!-- العمود الأول من اليمين: رأس مشترك للتصنيف والجهة -->
                                            <th class="p-1.5 border border-black bg-[#fce4d6] text-black font-black text-center min-w-[190px] print:min-w-0 print:py-1">
                                                <div class="text-[10.5px] font-black print:text-[10px]"><?php echo e($matrixData['colHeader']); ?></div>
                                                <div class="border-t border-black my-0.5"></div>
                                                <div class="text-[10.5px] font-black print:text-[10px]"><?php echo e($matrixData['rowHeader']); ?></div>
                                            </th>

                                            <!-- أعمدة التصنيفات باللون البيج الأصلي للإكسل #fce4d6 -->
                                            <?php $__currentLoopData = $matrixData['columns']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <th class="p-1.5 border border-black bg-[#fce4d6] text-black font-black text-center text-xs print:text-[10px] print:py-1 min-w-[65px] print:min-w-0">
                                                    <?php echo e($col); ?>

                                                </th>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                                            <!-- عمود الإجمالي على أقصى اليسار باللون الأزرق الفاتح #d9e1f2 -->
                                            <th class="p-1.5 border border-black bg-[#d9e1f2] text-black font-black text-center text-xs print:text-[10px] print:py-1 min-w-[70px] print:min-w-0">
                                                الإجمالي
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $__currentLoopData = $matrixData['faculties']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $f): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <?php
                                                $fName = is_object($f) ? $f->unit_name_ar : (string)$f;
                                                $rTotal = $matrixData['rowTotals'][$fName] ?? 0;
                                            ?>
                                            <tr class="hover:bg-amber-50/40">
                                                <!-- اسم الكلية / المركز -->
                                                <td class="p-1 px-2.5 border border-black font-bold text-black text-right text-xs print:text-[9.5px] print:py-0.5 bg-white">
                                                    <?php echo e($fName); ?>

                                                </td>

                                                <!-- خلايا البيانات المتوافقة مع الإكسل -->
                                                <?php $__currentLoopData = $matrixData['columns']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <?php $val = $matrixData['matrix'][$fName][$col] ?? 0; ?>
                                                    <td class="p-1 border border-black text-center font-mono font-black text-xs print:text-[9.5px] print:py-0.5 bg-white text-black">
                                                        <?php echo e($val); ?>

                                                    </td>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                                                <!-- إجمالي الصف باللون الأزرق الفاتح #d9e1f2 -->
                                                <td class="p-1 border border-black text-center font-mono font-black text-xs print:text-[9.5px] print:py-0.5 bg-[#d9e1f2] text-black">
                                                    <?php echo e($rTotal); ?>

                                                </td>
                                            </tr>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                                        <!-- سطر الإجمالي العام في قاع الجدول باللون الأزرق الفاتح #d9e1f2 كاملاً -->
                                        <tr class="bg-[#d9e1f2] font-black text-black border-t-2 border-black">
                                            <td class="p-1.5 px-2.5 border border-black text-center font-black text-xs print:text-[10px] print:py-1 bg-[#d9e1f2] text-black">
                                                الإجمالي العام
                                            </td>
                                            <?php $__currentLoopData = $matrixData['columns']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <?php $cTotal = $matrixData['colTotals'][$col] ?? 0; ?>
                                                <td class="p-1.5 border border-black text-center font-mono font-black text-xs print:text-[10px] print:py-1 bg-[#d9e1f2] text-black">
                                                    <?php echo e($cTotal); ?>

                                                </td>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            <td class="p-1.5 border border-black text-center font-mono font-black text-sm print:text-[11px] bg-[#d9e1f2] text-black">
                                                <?php echo e($matrixData['grandTotal']); ?>

                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- تذييل التوقيعات لصفحة الجدول عند الطباعة -->
                            <div class="mt-4 pt-2 border-t border-slate-400 grid grid-cols-3 gap-4 text-center text-[10px] font-bold select-none print:mt-3 print:pt-1.5">
                                <div class="space-y-4 print:space-y-3">
                                    <p>إعداد / أخصائي الإحصاء</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>مدير عام الشؤون الأكاديمية</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>رئيس الجامعة / نائب رئيس الجامعة</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                            </div>
                        </div>

                        <!-- =================== الصفحة الثانية: ورقة الرسم البياني A4 منفصلة بالعرض =================== -->
                        <div id="matrix-chart-container" class="print-chart-sheet mt-6 pt-4 border-t-2 border-slate-300 print:mt-0 print:pt-0 print:border-none">
                            
                            <!-- ترويسة التقرير الرسمية لصفحة المخطط البياني في الطباعة -->
                            <div class="border-b-2 border-slate-700 pb-2 mb-3 hidden print:flex items-center justify-between select-none print:pb-1.5 print:mb-2">
                                <div class="flex items-center gap-2.5">
                                    <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-12 h-12 print:w-11 print:h-11']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-12 h-12 print:w-11 print:h-11']); ?>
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
                                    <div class="text-right">
                                        <div class="text-[10px] font-bold text-slate-700 leading-tight">الجمهورية اليمنية</div>
                                        <div class="text-xs font-black text-primary leading-tight">جامعة إب</div>
                                        <div class="text-[9.5px] font-bold text-slate-500 leading-tight">نيابة الشؤون الأكاديمية</div>
                                    </div>
                                </div>
                                <div class="text-center flex-1">
                                    <h2 class="text-sm font-black text-slate-900 leading-tight">
                                        المخطط البياني لإحصائية أعضاء هيئة التدريس بالكليات والمراكز بحسب <?php echo e($matrixData['colHeader']); ?>

                                    </h2>
                                    <p class="text-[10px] font-mono text-slate-500 mt-0.5">رمز المصفوفة المرجعية: <strong class="text-primary font-bold"><?php echo e(strtoupper($matrixCode)); ?></strong> | التاريخ: <strong><?php echo e(date('Y/m/d')); ?>م</strong></p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="bg-white border-2 border-black px-3 py-0.5 text-xs font-black">مستمر</span>
                                </div>
                            </div>

                            <div class="bg-white p-3 border border-slate-300 rounded shadow-xs print:border-none print:p-0">
                                <h3 class="text-sm font-black text-slate-900 text-center mb-2 print:hidden">
                                    رسم بياني لاعداد اعضاء هيئة التدريس بالكليات والمراكز بحسب <?php echo e($matrixData['colHeader']); ?>

                                </h3>
                                <div class="h-[320px] sm:h-[460px] print:h-[135mm] w-full">
                                    <canvas id="chart-matrix-clustered"></canvas>
                                </div>
                            </div>

                            <!-- تذييل التوقيعات لصفحة الرسم البياني عند الطباعة -->
                            <div class="mt-4 pt-2 border-t border-slate-400 grid grid-cols-3 gap-4 text-center text-[10px] font-bold select-none print:mt-3 print:pt-1.5">
                                <div class="space-y-4 print:space-y-3">
                                    <p>إعداد / أخصائي الإحصاء</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>مدير عام الشؤون الأكاديمية</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>رئيس الجامعة / نائب رئيس الجامعة</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>

        </div>

<?php if($reportType === 'matrices'): ?>
    <script src="<?php echo e(asset('vendor/chartjs/chartjs-plugin-datalabels.min.js')); ?>"></script>
    <script>
        // دالة التبديل بين عرض الجدول والمخطط البياني في تقارير المصفوفات
        function toggleMatrixView(mode) {
            const tbl = document.getElementById('matrix-table-container');
            const chrt = document.getElementById('matrix-chart-container');
            const btnBoth = document.getElementById('btn-view-both');
            const btnTbl = document.getElementById('btn-view-table');
            const btnChrt = document.getElementById('btn-view-chart');

            [btnBoth, btnTbl, btnChrt].forEach(b => {
                if (b) {
                    b.className = 'px-2 py-0.5 rounded font-bold transition text-slate-600 hover:text-primary cursor-pointer';
                }
            });

            if (mode === 'table') {
                if (tbl) tbl.classList.remove('hidden');
                if (chrt) chrt.classList.add('hidden');
                if (btnTbl) btnTbl.className = 'px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer';
            } else if (mode === 'chart') {
                if (tbl) tbl.classList.add('hidden');
                if (chrt) chrt.classList.remove('hidden');
                if (btnChrt) btnChrt.className = 'px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer';
            } else {
                if (tbl) tbl.classList.remove('hidden');
                if (chrt) chrt.classList.remove('hidden');
                if (btnBoth) btnBoth.className = 'px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer';
            }
            if (window.matrixChartInstance && (mode === 'chart' || mode === 'both')) {
                setTimeout(function() {
                    try { window.matrixChartInstance.resize(); } catch(e) {}
                }, 50);
            }
        }

        (function() {
            let initAttempts = 0;

            function initMatricesCharts() {
                if (typeof Chart === 'undefined') {
                    if (initAttempts < 50) {
                        initAttempts++;
                        setTimeout(initMatricesCharts, 50);
                    }
                    return;
                }

                // تسجيل إضافة كتابة الأرقام أعلى الأعمدة كما في إكسل (DataLabels)
                if (typeof ChartDataLabels !== 'undefined') {
                    try { Chart.register(ChartDataLabels); } catch(e) {}
                }

                function safeCreateChart(canvasId, config) {
                    const canvas = document.getElementById(canvasId);
                    if (!canvas) return null;
                    try {
                        const existing = Chart.getChart(canvas);
                        if (existing) {
                            existing.destroy();
                        }
                    } catch (e) {
                        console.warn('Destroy error on ' + canvasId, e);
                    }
                    try {
                        return new Chart(canvas, config);
                    } catch (e) {
                        console.error('Create error on ' + canvasId, e);
                        return null;
                    }
                }

                <?php if($matrixCode === 'star1'): ?>
                    <?php echo $__env->make('reports.partials._star1_scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php else: ?>
                    // رسم المخطط الشريطي لمصفوفات الكليات (eh1 إلى eh8)
                    window.matrixChartInstance = safeCreateChart('chart-matrix-clustered', {
                        type: 'bar',
                        data: {
                            labels: <?php echo json_encode($matrixData['chartLabels'] ?? []); ?>,
                            datasets: <?php echo json_encode($matrixData['chartDatasets'] ?? []); ?>

                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'left',
                                    labels: {
                                        boxWidth: 12,
                                        font: { size: 10, weight: 'bold' },
                                        padding: 8
                                    }
                                },
                                datalabels: {
                                    anchor: 'end',
                                    align: 'top',
                                    offset: 1,
                                    font: { weight: 'bold', size: 9 },
                                    color: '#000000',
                                    formatter: function(val) {
                                        return val > 0 ? val : '';
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1,
                                        font: { size: 10, weight: 'bold' }
                                    },
                                    grid: { color: '#e2e8f0' }
                                },
                                x: {
                                    ticks: {
                                        font: { size: 9, weight: 'bold' },
                                        maxRotation: 45,
                                        minRotation: 20
                                    },
                                    grid: { display: false }
                                }
                            }
                        }
                    });
                <?php endif; ?>
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initMatricesCharts);
            } else {
                initMatricesCharts();
            }
            window.addEventListener('load', initMatricesCharts);
            window.addEventListener('pageshow', initMatricesCharts);
        })();
    </script>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/reports/partials/matrices.blade.php ENDPATH**/ ?>