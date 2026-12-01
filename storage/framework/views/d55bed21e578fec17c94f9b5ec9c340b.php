<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'icon' => 'fa-solid fa-folder-open',
    'title' => 'لا توجد بيانات متاحة حالياً',
    'description' => null,
    'colspan' => null,
]));

foreach ($attributes->all() as $__key => $__value) {
    if (in_array($__key, $__propNames)) {
        $$__key = $$__key ?? $__value;
    } else {
        $__newAttributes[$__key] = $__value;
    }
}

$attributes = new \Illuminate\View\ComponentAttributeBag($__newAttributes);

unset($__propNames);
unset($__newAttributes);

foreach (array_filter(([
    'icon' => 'fa-solid fa-folder-open',
    'title' => 'لا توجد بيانات متاحة حالياً',
    'description' => null,
    'colspan' => null,
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php if($colspan): ?>
    <tr>
        <td colspan="<?php echo e($colspan); ?>" class="px-6 py-10 text-center text-slate-500">
            <div class="flex flex-col items-center justify-center gap-2">
                <i class="<?php echo e($icon); ?> text-2xl text-slate-300"></i>
                <p class="font-bold text-sm text-slate-600"><?php echo e($title); ?></p>
                <?php if($description): ?>
                    <p class="text-xs text-slate-400"><?php echo e($description); ?></p>
                <?php endif; ?>
                <?php echo e($slot); ?>

            </div>
        </td>
    </tr>
<?php else: ?>
    <div <?php echo e($attributes->merge(['class' => 'px-6 py-10 text-center text-slate-500 flex flex-col items-center justify-center gap-2'])); ?>>
        <i class="<?php echo e($icon); ?> text-2xl text-slate-300"></i>
        <p class="font-bold text-sm text-slate-600"><?php echo e($title); ?></p>
        <?php if($description): ?>
            <p class="text-xs text-slate-400"><?php echo e($description); ?></p>
        <?php endif; ?>
        <?php echo e($slot); ?>

    </div>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/components/empty-state.blade.php ENDPATH**/ ?>