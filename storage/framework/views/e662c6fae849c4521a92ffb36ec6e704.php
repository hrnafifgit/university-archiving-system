<?php
    $isSuperArchiveTab = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $archiveTabPerms = session('logged_permissions', []);
    $canManageArchiveTab = $isSuperArchiveTab || in_array('archive.create', $archiveTabPerms) || in_array('archive.update', $archiveTabPerms);
?>

<?php if($activeArchiveTab === 'compliance'): ?>
    <?php $__env->startSection('subnav_actions'); ?>
        <div class="inline-flex items-center rounded overflow-hidden shadow-2xs border border-emerald-800 text-xs">
            <a href="<?php echo e(route('archive.compliance', array_merge(request()->query(), ['export' => 'xlsx']))); ?>"
               class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-2.5 py-1 text-xs transition flex items-center gap-1 cursor-pointer">
                <i class="fa-solid fa-file-excel text-emerald-200 text-[10px]"></i> Excel (.xlsx)
            </a>
            <a href="<?php echo e(route('archive.compliance', array_merge(request()->query(), ['export' => 'csv']))); ?>"
               class="bg-emerald-800 hover:bg-emerald-900 text-emerald-100 font-bold px-2 py-1 text-[11px] border-r border-emerald-600 transition cursor-pointer" title="CSV UTF-8">
                CSV
            </a>
        </div>
    <?php $__env->stopSection(); ?>
<?php else: ?>
<div class="bg-white border border-slate-200 p-2 px-3 flex flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none print:hidden w-full max-w-full">
    <div class="flex flex-wrap items-center gap-2 flex-1 min-w-0 text-xs">
        <?php if($activeArchiveTab === 'index'): ?>
            <form method="GET" action="<?php echo e(route('archive.index')); ?>" class="flex flex-wrap items-center gap-1.5 flex-1 min-w-0">
                <?php if(request()->filled('type_id')): ?>
                    <input type="hidden" name="type_id" value="<?php echo e(request('type_id')); ?>">
                <?php endif; ?>
                <div class="relative w-full sm:w-56 md:w-64 shrink-0">
                    <input type="text" name="search" value="<?php echo e(request('search')); ?>" data-auto-filter
                           placeholder="بحث بالعنوان، القيد، أو الكادر..."
                           class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-7 font-medium rounded-md">
                    <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>

                <?php if(isset($faculties)): ?>
                    <select name="unit_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-44">
                        <option value="">كافة الكليات والوحدات</option>
                        <?php $__currentLoopData = $faculties; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fac): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($fac->organizational_unit_id); ?>" <?php echo e(request('unit_id') == $fac->organizational_unit_id ? 'selected' : ''); ?>>
                                <?php echo e($fac->unit_name_ar); ?>

                            </option>
                            <?php $__currentLoopData = $fac->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dept): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($dept->organizational_unit_id); ?>" <?php echo e(request('unit_id') == $dept->organizational_unit_id ? 'selected' : ''); ?>>
                                    — <?php echo e($dept->unit_name_ar); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                <?php endif; ?>

                <?php if(request()->anyFilled(['search', 'type_id', 'unit_id', 'year', 'has_file', 'linked_to', 'confidential'])): ?>
                    <a href="<?php echo e(route('archive.index')); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1 px-2 rounded-md text-xs transition border border-slate-300 shrink-0" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left text-[11px]"></i>
                    </a>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>

    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-1.5 text-xs shrink-0 pt-1 sm:pt-0 border-t border-slate-100 sm:border-t-0">
        <?php if($activeArchiveTab === 'index'): ?>
            <?php if($canManageArchiveTab): ?>
                <button type="button"
                        onclick="document.getElementById('directUploadModal').classList.remove('hidden')"
                        title="أرشفة وثيقة"
                        aria-label="أرشفة وثيقة"
                        class="w-8 h-8 bg-primary hover:bg-primary-dark text-white rounded-lg transition flex items-center justify-center shadow-2xs cursor-pointer">
                    <i class="fa-solid fa-cloud-arrow-up text-xs"></i>
                </button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/archive/partials/_tabs_bar.blade.php ENDPATH**/ ?>