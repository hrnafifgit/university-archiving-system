<div class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-0">

    
    <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs lg:overflow-auto no-scrollbar p-2 sm:p-2.5 lg:min-h-0 flex flex-col print:border-none print:shadow-none print:p-0">
        <?php echo $__env->make('reports.partials._star1_content', ['hideScreenHeader' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>

</div>

<?php $__env->startPush('scripts'); ?>
<script src="<?php echo e(asset('vendor/chartjs/chart.umd.min.js')); ?>"></script>
<script src="<?php echo e(asset('vendor/chartjs/chartjs-plugin-datalabels.min.js')); ?>"></script>
<script>
    (function () {
        let initAttempts = 0;

        function initDashboardStar1Charts() {
            if (typeof Chart === 'undefined') {
                if (initAttempts < 50) {
                    initAttempts++;
                    setTimeout(initDashboardStar1Charts, 50);
                }
                return;
            }

            if (typeof ChartDataLabels !== 'undefined') {
                try { Chart.register(ChartDataLabels); } catch (e) {}
            }

            function safeCreateChart(canvasId, config) {
                const canvas = document.getElementById(canvasId);
                if (!canvas) return null;
                try {
                    const existing = Chart.getChart(canvas);
                    if (existing) existing.destroy();
                } catch (e) {}
                try {
                    return new Chart(canvas, config);
                } catch (e) {
                    return null;
                }
            }

            <?php echo $__env->make('reports.partials._star1_scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initDashboardStar1Charts);
        } else {
            initDashboardStar1Charts();
        }
        window.addEventListener('load', initDashboardStar1Charts);
    })();
</script>
<?php $__env->stopPush(); ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/dashboard/_admin.blade.php ENDPATH**/ ?>