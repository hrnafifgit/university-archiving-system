<?php $__env->startSection('title', 'جامعة إب — ' . (($isSelf ?? false) ? 'بوابة الكادر الذاتية' : 'لوحة التحكم والمؤشرات')); ?>

<?php $__env->startSection('content'); ?>
    <?php if($isSelf ?? false): ?>
        <?php echo $__env->make('dashboard._self', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php else: ?>
        <?php echo $__env->make('dashboard._admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\dashboard.blade.php ENDPATH**/ ?>