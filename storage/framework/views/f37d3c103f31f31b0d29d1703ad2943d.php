<?php
    $digitalPct = $filteredDocsCount > 0 ? round(($filteredDigitalCount / $filteredDocsCount) * 100) : 0;
    $sizeLabel = $filteredTotalBytes >= 1073741824
        ? number_format($filteredTotalBytes / 1073741824, 2).' GB'
        : ($filteredTotalBytes >= 1048576
            ? number_format($filteredTotalBytes / 1048576, 1).' MB'
            : number_format($filteredTotalBytes / 1024, 0).' KB');
    $maxTypeTotal = max(1, (int) ($topTypesBreakdown->max('total') ?? 1));
    $maxUnitTotal = max(1, (int) ($topUnitsBreakdown->max('total') ?? 1));
?>

<aside id="archive-stats-panel"
       class="w-full lg:w-56 xl:w-64 2xl:w-72 shrink-0 bg-white rounded-lg border border-slate-200 p-2.5 overflow-y-auto no-scrollbar flex flex-col gap-2.5 min-h-0 text-xs">

    <div class="grid grid-cols-2 gap-1.5">
        <div class="border border-slate-200 rounded-md p-2">
            <div class="text-[10.5px] text-slate-500">المطابق</div>
            <div class="text-sm font-extrabold text-slate-900 font-mono mt-0.5"><?php echo e(number_format($filteredDocsCount)); ?></div>
        </div>
        <div class="border border-slate-200 rounded-md p-2">
            <div class="text-[10.5px] text-slate-500">الحجم</div>
            <div class="text-sm font-extrabold text-primary font-mono mt-0.5"><?php echo e($sizeLabel); ?></div>
        </div>
    </div>

    <div class="space-y-1">
        <div class="flex items-center justify-between text-[11px]">
            <span class="font-bold text-slate-700">رقمي <?php echo e(number_format($filteredDigitalCount)); ?> · ورقي <?php echo e(number_format($filteredPaperCount)); ?></span>
            <span class="font-mono font-bold text-primary"><?php echo e($digitalPct); ?>%</span>
        </div>
        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
            <div class="h-full bg-primary rounded-full" style="width: <?php echo e($digitalPct); ?>%"></div>
        </div>
    </div>

    <?php if($topTypesBreakdown->count() > 1): ?>
        <div class="space-y-1.5 pt-2 border-t border-slate-100">
            <div class="font-bold text-slate-700 text-[11px]">أبرز التصنيفات</div>
            <?php $__currentLoopData = $topTypesBreakdown; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tb): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php $w = round(($tb->total / $maxTypeTotal) * 100); ?>
                <div class="space-y-0.5">
                    <div class="flex items-center justify-between gap-1.5 text-[11px]">
                        <span class="text-slate-700 truncate"><?php echo e($tb->label); ?></span>
                        <span class="font-mono font-bold text-slate-900 shrink-0"><?php echo e(number_format($tb->total)); ?></span>
                    </div>
                    <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-primary/80 rounded-full" style="width: <?php echo e($w); ?>%"></div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>

    <?php if($topUnitsBreakdown->isNotEmpty()): ?>
        <div class="space-y-1.5 pt-2 border-t border-slate-100">
            <div class="font-bold text-slate-700 text-[11px]">أبرز الجهات</div>
            <?php $__currentLoopData = $topUnitsBreakdown; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ub): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php $w = round(($ub->total / $maxUnitTotal) * 100); ?>
                <div class="space-y-0.5">
                    <div class="flex items-center justify-between gap-1.5 text-[11px]">
                        <span class="text-slate-700 truncate"><?php echo e($ub->label); ?></span>
                        <span class="font-mono font-bold text-slate-900 shrink-0"><?php echo e(number_format($ub->total)); ?></span>
                    </div>
                    <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-gold rounded-full" style="width: <?php echo e($w); ?>%"></div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>

    <div class="mt-auto pt-2 border-t border-slate-100 grid grid-cols-2 gap-1.5">
        <a href="<?php echo e(route('archive.export', array_merge(request()->query(), ['format' => 'xlsx']))); ?>"
           class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold py-1.5 px-2 rounded text-[11px] flex items-center justify-center gap-1 transition">
            <i class="fa-solid fa-file-excel text-[10px]"></i> Excel
        </a>
        <a href="<?php echo e(route('archive.export', array_merge(request()->query(), ['format' => 'csv']))); ?>"
           class="bg-slate-800 hover:bg-slate-900 text-white font-bold py-1.5 px-2 rounded text-[11px] flex items-center justify-center gap-1 transition">
            <i class="fa-solid fa-file-csv text-[10px]"></i> CSV
        </a>
    </div>
</aside>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/archive/partials/_stats_panel.blade.php ENDPATH**/ ?>