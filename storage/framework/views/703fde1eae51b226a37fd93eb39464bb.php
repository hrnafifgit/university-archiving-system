<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames((['top' => 'top-14']));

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

foreach (array_filter((['top' => 'top-14']), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php if(session('success') || session('error') || (isset($errors) && $errors->any())): ?>
<div id="uas-toast-container"
     class="fixed <?php echo e($top); ?> left-3 sm:left-4 z-[9995] flex flex-col gap-2 w-[calc(100vw-1.5rem)] max-w-sm pointer-events-none print:hidden"
     role="status"
     aria-live="polite">

    <?php if(session('success')): ?>
        <div data-toast data-auto-dismiss="4500"
             class="pointer-events-auto bg-white border border-emerald-200 border-r-4 border-r-emerald-600 text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs flex items-start justify-between gap-2.5 transition-all duration-300">
            <div class="flex items-start gap-2 min-w-0">
                <i class="fa-solid fa-circle-check text-emerald-600 text-sm mt-0.5 shrink-0"></i>
                <span class="font-bold leading-snug break-words"><?php echo e(session('success')); ?></span>
            </div>
            <button type="button" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 font-bold text-xs px-1 cursor-pointer shrink-0" aria-label="إغلاق">✕</button>
        </div>
    <?php endif; ?>

    <?php if(session('error')): ?>
        <div data-toast data-auto-dismiss="6000"
             class="pointer-events-auto bg-white border border-rose-200 border-r-4 border-r-rose-600 text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs flex items-start justify-between gap-2.5 transition-all duration-300">
            <div class="flex items-start gap-2 min-w-0">
                <i class="fa-solid fa-triangle-exclamation text-rose-600 text-sm mt-0.5 shrink-0"></i>
                <span class="font-bold leading-snug break-words"><?php echo e(session('error')); ?></span>
            </div>
            <button type="button" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 font-bold text-xs px-1 cursor-pointer shrink-0" aria-label="إغلاق">✕</button>
        </div>
    <?php endif; ?>

    <?php if(isset($errors) && $errors->any()): ?>
        <div data-toast data-auto-dismiss="8000"
             class="pointer-events-auto bg-white border border-rose-200 border-r-4 border-r-rose-600 text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs transition-all duration-300">
            <div class="flex items-start justify-between gap-2 mb-1">
                <div class="flex items-center gap-2 font-bold text-rose-800">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 text-sm shrink-0"></i>
                    <span>يرجى مراجعة الحقول التالية</span>
                </div>
                <button type="button" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 font-bold text-xs px-1 cursor-pointer shrink-0" aria-label="إغلاق">✕</button>
            </div>
            <ul class="list-disc list-inside space-y-0.5 text-[11px] text-slate-700 pr-4 max-h-32 overflow-y-auto">
                <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $err): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <li><?php echo e($err); ?></li>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php if (! $__env->hasRenderedOnce('83ca67d0-6ec4-40d4-b2d3-3a6327dce65c')): $__env->markAsRenderedOnce('83ca67d0-6ec4-40d4-b2d3-3a6327dce65c'); ?>
<script>
    window.dismissToast = function (el) {
        if (!el || el.dataset.dismissing) return;
        el.dataset.dismissing = '1';
        el.style.opacity = '0';
        el.style.transform = 'translateY(-6px)';
        setTimeout(() => {
            el.remove();
            const c = document.getElementById('uas-toast-container');
            if (c && c.children.length === 0) c.remove();
        }, 280);
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('#uas-toast-container [data-auto-dismiss]').forEach(function (toast) {
            const delay = parseInt(toast.getAttribute('data-auto-dismiss'), 10) || 4500;
            setTimeout(() => window.dismissToast(toast), delay);
        });
    });
</script>
<?php endif; ?>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/components/flash-messages.blade.php ENDPATH**/ ?>