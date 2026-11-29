<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'class' => '',
    'imgClass' => 'max-h-full max-w-full object-contain p-0.5',
    'fallbackIcon' => 'fa-solid fa-building-columns',
    'fallbackSize' => 'text-base text-gold',
    'alt' => 'شعار جامعة إب'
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
    'class' => '',
    'imgClass' => 'max-h-full max-w-full object-contain p-0.5',
    'fallbackIcon' => 'fa-solid fa-building-columns',
    'fallbackSize' => 'text-base text-gold',
    'alt' => 'شعار جامعة إب'
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
    $logoCandidates = [
        'images/logo.png',
        'images/logo.svg',
        'images/logo.jpg',
        'images/logo.jpeg',
    ];
    $logoUrl = null;
    foreach ($logoCandidates as $candidate) {
        if (file_exists(public_path($candidate))) {
            $logoUrl = asset($candidate);
            break;
        }
    }
?>

<div <?php echo e($attributes->merge(['class' => "flex items-center justify-center overflow-hidden shrink-0 " . ($class ?: 'w-10 h-10')])); ?>>
    <?php if($logoUrl): ?>
        <img src="<?php echo e($logoUrl); ?>" alt="<?php echo e($alt); ?>" class="<?php echo e($imgClass); ?>">
    <?php else: ?>
        <i class="<?php echo e($fallbackIcon); ?> <?php echo e($fallbackSize); ?>"></i>
    <?php endif; ?>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/components/university-logo.blade.php ENDPATH**/ ?>