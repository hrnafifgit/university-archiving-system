<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'id',
    'title',
    'subtitle' => null,
    'maxWidth' => 'max-w-lg',
    'headerClass' => 'bg-primary text-white',
    'icon' => null,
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
    'id',
    'title',
    'subtitle' => null,
    'maxWidth' => 'max-w-lg',
    'headerClass' => 'bg-primary text-white',
    'icon' => null,
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<div id="<?php echo e($id); ?>" <?php echo e($attributes->merge(['class' => 'hidden fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto'])); ?> data-modal-backdrop="<?php echo e($id); ?>">
    <div class="bg-white rounded-xl w-full <?php echo e($maxWidth); ?> shadow-2xl border border-slate-200 overflow-hidden my-auto">
        <div class="<?php echo e($headerClass); ?> px-5 py-3.5 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-sm flex items-center gap-2">
                    <?php if($icon): ?>
                        <i class="<?php echo e($icon); ?>"></i>
                    <?php endif; ?>
                    <span><?php echo e($title); ?></span>
                </h3>
                <?php if($subtitle): ?>
                    <p class="text-[11px] opacity-85 mt-0.5"><?php echo e($subtitle); ?></p>
                <?php endif; ?>
            </div>
            <button type="button" onclick="closeModal('<?php echo e($id); ?>')" class="text-white/80 hover:text-white text-lg leading-none px-1.5 py-0.5 rounded transition cursor-pointer" aria-label="إغلاق">✕</button>
        </div>

        <div class="max-h-[85vh] overflow-y-auto">
            <?php echo e($slot); ?>

        </div>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/components/modal.blade.php ENDPATH**/ ?>