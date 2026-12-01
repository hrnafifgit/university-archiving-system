<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'label',
    'tone' => 'neutral',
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
    'label',
    'tone' => 'neutral',
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
    $classes = match ($tone) {
        'success' => 'bg-primary/5 text-primary border-primary/20',
        'warning' => 'bg-white text-slate-700 border-slate-200',
        'danger'  => 'bg-white text-rose-700 border-rose-200',
        'info'    => 'bg-white text-slate-700 border-slate-200',
        default   => 'bg-white text-slate-700 border-slate-200',
    };
    $dot = match ($tone) {
        'success' => 'bg-primary',
        'warning' => 'bg-amber-500',
        'danger'  => 'bg-rose-500',
        'info'    => 'bg-primary',
        default   => 'bg-slate-400',
    };
?>

<span <?php echo e($attributes->merge(['class' => "inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-medium border {$classes}"])); ?>>
    <span class="w-1.5 h-1.5 rounded-full <?php echo e($dot); ?>"></span>
    <?php echo e($label); ?>

</span>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\components\status-badge.blade.php ENDPATH**/ ?>