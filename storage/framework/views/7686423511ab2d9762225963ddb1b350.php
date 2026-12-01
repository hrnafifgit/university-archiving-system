<?php
    $alertUser = \App\Models\AppUser::current(request());
    $alertData = $alertUser
        ? app(\App\Services\OperationalAlertService::class)->alertsForUser($alertUser)
        : ['alerts' => [], 'unread_count' => 0, 'dismissed_count' => 0, 'scanned_at' => now()->toDateTimeString()];
    $alertCount = $alertData['unread_count'];
    $canManageSystemAlerts = $alertUser && ($alertUser->isSuperAdmin() || $alertUser->hasPermission('users.view|audit_logs.view'));
?>

<div class="relative shrink-0" id="header-alerts-wrapper"
     data-csrf="<?php echo e(csrf_token()); ?>"
     data-scan-url="<?php echo e(route('alerts.scan')); ?>"
     data-dismiss-url="<?php echo e(route('alerts.dismiss')); ?>"
     data-reset-url="<?php echo e(route('alerts.reset')); ?>">
    <button type="button"
            onclick="toggleHeaderAlerts()"
            id="header-alerts-toggle"
            class="relative w-8 h-8 rounded-full border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 hover:text-primary flex items-center justify-center transition cursor-pointer"
            title="التنبيهات والإشعارات التشغيلية (<?php echo e($alertCount); ?>)">
        <i class="fa-regular fa-bell text-sm"></i>
        <span id="header-alerts-badge"
              class="<?php echo e($alertCount > 0 ? '' : 'hidden '); ?>absolute -top-1 -left-1 min-w-[17px] h-4 px-1 rounded-full bg-rose-600 text-white font-mono text-[10px] font-black flex items-center justify-center shadow-xs">
            <?php echo e($alertCount > 99 ? '99+' : $alertCount); ?>

        </span>
    </button>

    
    <div id="header-alerts-popover"
         class="hidden fixed bottom-14 inset-x-2 sm:inset-x-auto sm:absolute sm:bottom-full sm:top-auto sm:right-0 sm:left-auto sm:mb-1.5 sm:w-80 max-w-[calc(100vw-1rem)] bg-white border border-slate-200 rounded-lg shadow-xl z-[80] overflow-hidden text-xs">
        <div class="bg-slate-50 text-slate-800 px-3.5 py-2.5 flex items-center justify-between border-b border-slate-200">
            <div class="flex items-center gap-2">
                <i class="fa-regular fa-bell text-primary text-xs"></i>
                <span class="font-bold text-xs">التنبيهات</span>
                <span id="header-alerts-count-badge" class="bg-slate-200/80 text-slate-700 font-mono text-[10px] px-1.5 py-0.5 rounded font-bold"><?php echo e($alertCount); ?></span>
            </div>
            <div class="flex items-center gap-1.5">
                <form method="POST" action="<?php echo e(route('alerts.scan')); ?>" class="inline" data-alert-ajax>
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="text-[11px] bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-0.5 rounded font-semibold cursor-pointer transition" title="تحديث">
                        <i class="fa-solid fa-rotate text-[10px]"></i>
                    </button>
                </form>
                <button type="button" onclick="toggleHeaderAlerts()" class="text-slate-400 hover:text-slate-700 px-1 font-bold cursor-pointer" aria-label="إغلاق">&times;</button>
            </div>
        </div>

        <div id="header-alerts-list" class="max-h-72 overflow-y-auto divide-y divide-slate-100">
            <?php $__empty_1 = true; $__currentLoopData = $alertData['alerts']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $alert): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php
                    $dotColor = match($alert['severity'] ?? 'info') {
                        'danger' => 'bg-rose-500',
                        'warning' => 'bg-amber-500',
                        default => 'bg-primary',
                    };
                ?>
                <div class="px-3.5 py-2.5 hover:bg-slate-50 transition flex items-start justify-between gap-2">
                    <div class="flex items-start gap-2 min-w-0 flex-1">
                        <span class="w-1.5 h-1.5 rounded-full <?php echo e($dotColor); ?> mt-1.5 shrink-0"></span>
                        <div class="min-w-0 flex-1">
                            <a href="<?php echo e($alert['url']); ?>" class="font-semibold text-slate-800 hover:text-primary hover:underline block truncate leading-snug" title="<?php echo e($alert['title']); ?>">
                                <?php echo e($alert['title']); ?>

                            </a>
                            <p class="text-[11px] text-slate-500 mt-0.5 truncate leading-snug" title="<?php echo e($alert['summary']); ?>"><?php echo e($alert['summary']); ?></p>
                        </div>
                    </div>
                    <form method="POST" action="<?php echo e(route('alerts.dismiss')); ?>" class="shrink-0" data-alert-ajax>
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="alert_key" value="<?php echo e($alert['alert_key']); ?>">
                        <button type="submit" class="text-slate-400 hover:text-slate-700 px-1 py-0.5 text-[11px] cursor-pointer" title="إخفاء">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </form>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="p-6 text-center text-slate-400">
                    <i class="fa-regular fa-circle-check text-xl text-emerald-500 mb-1 block"></i>
                    <p class="font-semibold text-slate-600">لا توجد تنبيهات حالياً</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex items-center justify-between gap-2 text-[11px] text-slate-500">
            <div id="header-alerts-footer-actions" class="flex items-center gap-2">
                <?php if($alertCount > 0): ?>
                    <form method="POST" action="<?php echo e(route('alerts.dismiss')); ?>" class="inline" data-alert-ajax>
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="alert_key" value="__all__">
                        <button type="submit" class="text-slate-600 hover:text-primary font-semibold cursor-pointer">تجاهل الكل</button>
                    </form>
                <?php endif; ?>
                <?php if(($alertData['dismissed_count'] ?? 0) > 0): ?>
                    <form method="POST" action="<?php echo e(route('alerts.reset')); ?>" class="inline" data-alert-ajax>
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="text-primary hover:underline font-semibold cursor-pointer">
                            إظهار المخفي (<?php echo e($alertData['dismissed_count']); ?>)
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/components/header-alerts.blade.php ENDPATH**/ ?>