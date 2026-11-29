<?php $__env->startSection('title', 'جامعة إب - مراقبة صحة النظام'); ?>

<?php $__env->startSection('content'); ?>
<div class="flex-1 flex flex-col gap-2.5 lg:min-h-0 overflow-y-auto pb-4">

    
    <div class="bg-white border border-slate-200 p-2 px-3 rounded-lg shadow-xs flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-heart-pulse text-primary"></i>
            <span>مراقب صحة النظام</span>
        </span>

        <div class="flex flex-wrap items-center gap-1.5 text-xs shrink-0">
            <a href="<?php echo e(route('maintenance.backups.index')); ?>"
               class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-3 py-1 rounded-md border border-slate-300 inline-flex items-center gap-1.5 transition">
                <i class="fa-solid fa-database text-primary"></i>
                <span>النسخ الاحتياطي</span>
            </a>

            <form method="POST" action="<?php echo e(route('maintenance.system.run')); ?>" class="inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="task" value="verify_archive">
                <button type="submit" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-3 py-1 rounded-md border border-slate-300 inline-flex items-center gap-1.5 cursor-pointer transition">
                    <i class="fa-solid fa-fingerprint text-primary"></i>
                    <span>فحص الأرشيف</span>
                </button>
            </form>

            <form method="POST" action="<?php echo e(route('maintenance.system.run')); ?>" class="inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="task" value="clear_cache">
                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white font-bold px-3 py-1 rounded-md inline-flex items-center gap-1.5 cursor-pointer transition">
                    <i class="fa-solid fa-broom"></i>
                    <span>تحديث الكاش</span>
                </button>
            </form>

            <form method="POST" action="<?php echo e(route('maintenance.system.run')); ?>" class="inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="task" value="alerts_scan">
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 rounded-md inline-flex items-center gap-1.5 cursor-pointer transition">
                    <i class="fa-solid fa-bell"></i>
                    <span>فحص التنبيهات</span>
                </button>
            </form>
        </div>
    </div>

    
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-xs shrink-0">
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-[11px] font-semibold">
                <span>قاعدة البيانات</span>
                <span class="font-mono font-bold text-emerald-700"><?php echo e(strtoupper($dbHealth['driver'])); ?></span>
            </div>
            <div class="font-mono font-black text-base text-slate-900 mt-0.5" dir="ltr"><?php echo e($dbHealth['db_size_mb']); ?> MB</div>
            <div class="text-[11px] text-slate-500">اتصالات نشطة: <strong class="font-mono text-slate-700"><?php echo e($dbHealth['active_connections'] ?? '—'); ?></strong></div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-[11px] font-semibold">
                <span>فهارس البحث (pg_trgm)</span>
                <span class="font-mono font-bold <?php echo e($dbHealth['pg_trgm_version'] ? 'text-emerald-700' : 'text-rose-700'); ?>">
                    <?php echo e($dbHealth['pg_trgm_version'] ? 'v' . $dbHealth['pg_trgm_version'] : 'غير مفعل'); ?>

                </span>
            </div>
            <div class="font-mono font-black text-base text-slate-900 mt-0.5"><?php echo e($dbHealth['pg_trgm_indexes']); ?> GIN</div>
            <div class="text-[11px] text-slate-500">الكاش: <span class="font-mono">v<?php echo e($cacheStats['stats_version']); ?></span></div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-[11px] font-semibold">
                <span>الطابور</span>
                <span class="font-mono text-slate-600"><?php echo e($queueStats['connection']); ?></span>
            </div>
            <div class="flex items-baseline gap-2.5 mt-0.5">
                <span class="font-mono font-black text-base text-slate-900"><?php echo e($queueStats['pending_jobs']); ?> منتظرة</span>
                <span class="font-mono font-bold text-xs <?php echo e($queueStats['failed_jobs_count'] > 0 ? 'text-rose-600' : 'text-emerald-700'); ?>">
                    <?php echo e($queueStats['failed_jobs_count']); ?> فاشلة
                </span>
            </div>
            <div class="text-[11px] text-slate-500">النسخ: <strong class="font-mono text-slate-700"><?php echo e($runtime['backups_count']); ?></strong></div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-[11px] font-semibold">
                <span>الخادم والقرص</span>
                <span class="font-mono font-bold text-primary">PHP <?php echo e(PHP_MAJOR_VERSION); ?>.<?php echo e(PHP_MINOR_VERSION); ?></span>
            </div>
            <div class="font-mono font-black text-base text-slate-900 mt-0.5"><?php echo e($runtime['disk_free_gb']); ?> GB <span class="text-[11px] font-medium text-slate-400">متاح</span></div>
            <div class="text-[11px] text-slate-500 font-mono">Laravel <?php echo e($runtime['laravel_version']); ?></div>
        </div>
    </div>

    
    <?php if(count($scheduledTasks) > 0): ?>
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden shrink-0">
        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs">
            <span class="font-bold text-slate-800 flex items-center gap-1.5">
                <i class="fa-regular fa-clock text-primary"></i> المهام المجدولة
            </span>
            <span class="font-mono text-[11px] text-slate-500"><?php echo e(count($scheduledTasks)); ?></span>
        </div>

        <div class="md:hidden divide-y divide-slate-100">
            <?php $__currentLoopData = $scheduledTasks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $t): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="p-2.5 text-xs flex items-center justify-between gap-2">
                    <span class="font-mono font-bold text-slate-900 truncate" dir="ltr"><?php echo e($t['command']); ?></span>
                    <span class="font-mono text-[11px] text-primary font-bold shrink-0" dir="ltr"><?php echo e($t['expression']); ?></span>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                    <tr>
                        <th class="p-2 px-3">الأمر</th>
                        <th class="p-2 px-3 font-mono w-40 text-center">Cron</th>
                        <th class="p-2 px-3 font-mono w-40 text-center">المنطقة الزمنية</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php $__currentLoopData = $scheduledTasks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $t): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr class="hover:bg-slate-50/70">
                            <td class="p-2 px-3 font-mono font-bold text-slate-800 text-right" dir="ltr"><?php echo e($t['command']); ?></td>
                            <td class="p-2 px-3 font-mono text-primary font-bold text-center" dir="ltr"><?php echo e($t['expression']); ?></td>
                            <td class="p-2 px-3 font-mono text-slate-500 text-center" dir="ltr"><?php echo e($t['timezone']); ?></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden shrink-0">
        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="font-bold text-slate-800 flex items-center gap-1.5">
                <i class="fa-solid fa-triangle-exclamation <?php echo e($queueStats['failed_jobs_count'] > 0 ? 'text-rose-600' : 'text-slate-400'); ?>"></i>
                <span>المهام الفاشلة</span>
                <span class="font-mono text-[11px] text-slate-500">(<?php echo e($queueStats['failed_jobs_count']); ?>)</span>
            </span>
            <?php if($queueStats['failed_jobs_count'] > 0): ?>
                <form method="POST" action="<?php echo e(route('maintenance.system.flush_failed')); ?>" onsubmit="return confirm('تأكيد تفريغ كافة المهام الفاشلة؟');">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="px-2.5 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] cursor-pointer transition">
                        تفريغ الكل
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if($queueStats['failed_jobs_count'] > 0): ?>
            <div class="divide-y divide-slate-100 text-xs">
                <?php $__currentLoopData = $queueStats['failed_jobs']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fj): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div class="p-2.5 px-3 flex flex-col sm:flex-row sm:items-start justify-between gap-2 hover:bg-slate-50/50">
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-mono font-bold text-slate-900 flex flex-wrap items-center gap-2 text-[11px]">
                                <span>#<?php echo e($fj->id); ?></span>
                                <span><?php echo e($fj->queue); ?> (<?php echo e($fj->connection); ?>)</span>
                                <span class="text-slate-400 font-normal" dir="ltr"><?php echo e($fj->failed_at); ?></span>
                            </div>
                            <div class="font-mono text-[11px] text-rose-700 truncate" dir="ltr">
                                <?php echo e(strtok((string) $fj->exception, "\n")); ?>

                            </div>
                            <?php if(str_contains((string) $fj->exception, "\n")): ?>
                                <details class="text-[11px]">
                                    <summary class="text-slate-500 hover:text-primary font-bold cursor-pointer select-none">التفاصيل</summary>
                                    <pre class="mt-1 p-2 bg-slate-900 text-slate-100 rounded overflow-x-auto font-mono text-[10.5px] max-h-48 text-left" dir="ltr"><?php echo e($fj->exception); ?></pre>
                                </details>
                            <?php endif; ?>
                        </div>
                        <form method="POST" action="<?php echo e(route('maintenance.system.retry_failed', $fj->uuid ?: $fj->id)); ?>" class="shrink-0">
                            <?php echo csrf_field(); ?>
                            <button type="submit" class="px-2.5 py-1 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 font-bold text-[11px] cursor-pointer transition">
                                <i class="fa-solid fa-rotate-right ml-1"></i> إعادة
                            </button>
                        </form>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        <?php else: ?>
            <div class="px-3 py-3 text-xs text-slate-500 flex items-center gap-2">
                <i class="fa-solid fa-circle-check text-emerald-500"></i>
                <span>لا توجد مهام فاشلة.</span>
            </div>
        <?php endif; ?>
    </div>

</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/maintenance/system.blade.php ENDPATH**/ ?>