<?php $__empty_1 = true; $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <div class="p-3 space-y-2 text-xs">
        <div class="flex items-start justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                <span class="font-mono text-slate-400 font-bold text-[11px]">#<?php echo e($log->audit_log_id); ?></span>
                <span class="text-[11px] font-bold <?php echo e($log->actionBadgeClass()); ?>" title="<?php echo e($log->action_code); ?>">
                    <?php echo e($log->actionLabel()); ?>

                </span>
                <span class="font-medium text-slate-800 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded text-[10.5px]" title="<?php echo e($log->entity_name); ?>">
                    <?php echo e($log->entityLabel()); ?>

                </span>
            </div>
            <span class="font-mono text-[10.5px] text-slate-500 shrink-0" dir="ltr"><?php echo e($log->ip_address ?: '127.0.0.1'); ?></span>
        </div>

        <div class="flex items-center justify-between gap-2 text-[11px]">
            <div class="min-w-0 truncate">
                <?php if($log->user): ?>
                    <strong class="text-slate-900"><?php echo e($log->user->username); ?></strong>
                    <?php if($log->user->employee): ?>
                        <span class="text-slate-500">(<?php echo e($log->user->employee->full_name_ar); ?>)</span>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="text-slate-400 italic"><i class="fa-solid fa-robot text-[10px] ml-1"></i>النظام التلقائي</span>
                <?php endif; ?>
            </div>
            <span class="font-mono text-[10.5px] text-slate-500 shrink-0" dir="ltr">
                <?php echo e($log->occurred_at ? $log->occurred_at->format('Y-m-d H:i') : '—'); ?>

            </span>
        </div>

        <?php if($log->entity_id || $log->old_values || $log->new_values): ?>
            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-100">
                <span class="font-mono text-[10.5px] text-slate-400 truncate" dir="ltr"><?php echo e($log->entity_id ? 'ID: ' . Str::limit($log->entity_id, 16) : ''); ?></span>
                <?php if($log->old_values || $log->new_values): ?>
                    <button type="button"
                            data-audit-payload="<?php echo e(json_encode($log->payloadMeta(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"
                            onclick="openPayloadModalFromBtn(this)"
                            class="px-2.5 py-1 bg-slate-100 hover:bg-primary-surface hover:text-primary text-slate-700 border border-slate-200 rounded text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition">
                        <i class="fa-solid fa-code-compare text-[10px]"></i>
                        <span>استعراض التغييرات</span>
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
    <?php if(!request()->ajax() && request()->get('ajax') != '1'): ?>
        <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'fa-solid fa-clipboard-list','title' => 'لا توجد عمليات مسجلة في سجل التدقيق حالياً']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'fa-solid fa-clipboard-list','title' => 'لا توجد عمليات مسجلة في سجل التدقيق حالياً']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/audit_logs/_mobile_cards.blade.php ENDPATH**/ ?>