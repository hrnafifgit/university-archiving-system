<?php $__empty_1 = true; $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<tr class="hover:bg-slate-50/80 transition-colors">
    <td class="p-2.5 text-center font-mono text-slate-400 font-bold text-[11px]">
        <?php echo e($log->audit_log_id); ?>

    </td>
    <td class="p-2.5 font-mono text-[11px] text-slate-600 text-right" dir="ltr">
        <span class="block text-slate-900 font-bold"><?php echo e($log->occurred_at ? $log->occurred_at->format('Y-m-d H:i:s') : '—'); ?></span>
        <span class="text-[10px] text-slate-400"><?php echo e($log->occurred_at ? $log->occurred_at->diffForHumans() : ''); ?></span>
    </td>
    <td class="p-2.5">
        <?php if($log->user): ?>
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-6 h-6 rounded-full bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center text-[10px] font-black shrink-0">
                    <?php echo e(mb_strtoupper(mb_substr($log->user->username, 0, 1))); ?>

                </div>
                <div class="min-w-0">
                    <span class="font-bold text-slate-900 block leading-tight truncate"><?php echo e($log->user->username); ?></span>
                    <?php if($log->user->employee): ?>
                        <span class="text-[10px] text-slate-500 block truncate"><?php echo e($log->user->employee->full_name_ar); ?></span>
                    <?php else: ?>
                        <span class="text-[10px] text-purple-700 font-bold block">حساب نظامي</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <span class="inline-flex items-center gap-1 text-[11px] text-slate-400 italic">
                <i class="fa-solid fa-robot text-[10px]"></i> النظام التلقائي
            </span>
        <?php endif; ?>
    </td>
    <td class="p-2.5">
        <span class="text-xs font-bold <?php echo e($log->actionBadgeClass()); ?>" title="<?php echo e($log->action_code); ?>">
            <?php echo e($log->actionLabel()); ?>

        </span>
    </td>
    <td class="p-2.5">
        <span class="font-medium text-slate-800 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded text-[11px]" title="<?php echo e($log->entity_name); ?>">
            <?php echo e($log->entityLabel()); ?>

        </span>
    </td>
    <td class="p-2.5 font-mono text-[11px] text-slate-500 truncate max-w-[130px]" dir="ltr" title="<?php echo e($log->entity_id); ?>">
        <?php echo e($log->entity_id ? Str::limit($log->entity_id, 12) : '—'); ?>

    </td>
    <td class="p-2.5 font-mono text-[11px] text-slate-600 text-right" dir="ltr">
        <?php echo e($log->ip_address ?: '127.0.0.1'); ?>

    </td>
    <td class="p-2.5 text-center">
        <?php if($log->old_values || $log->new_values): ?>
            <button type="button"
                data-audit-payload="<?php echo e(json_encode($log->payloadMeta(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"
                onclick="openPayloadModalFromBtn(this)"
                class="px-2.5 py-1 bg-slate-100 hover:bg-primary-surface hover:text-primary text-slate-700 border border-slate-200 hover:border-primary/30 rounded text-[11px] font-bold transition-colors inline-flex items-center gap-1 cursor-pointer">
                <i class="fa-solid fa-code-compare text-[10px]"></i>
                <span>استعراض</span>
            </button>
        <?php else: ?>
            <span class="text-slate-300 text-[11px]">—</span>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
<?php if(!request()->ajax() && request()->get('ajax') != '1'): ?>
    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '8','icon' => 'fa-solid fa-clipboard-list','title' => 'لا توجد عمليات مسجلة في سجل التدقيق حالياً']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '8','icon' => 'fa-solid fa-clipboard-list','title' => 'لا توجد عمليات مسجلة في سجل التدقيق حالياً']); ?>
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
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\audit_logs\_rows.blade.php ENDPATH**/ ?>