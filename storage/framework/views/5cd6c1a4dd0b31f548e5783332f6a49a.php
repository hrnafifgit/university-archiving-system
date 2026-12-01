<?php
    $selectedTypeId = (string) request('type_id', '');
    $isTreeActive = ! ($isListMode ?? false);
    $isAllListActive = ($isListMode ?? false) && $selectedTypeId === '';
    $baseSidebarParams = request()->except(['type_id', 'view', 'page']);
?>

<aside id="archive-sidebar"
       class="w-full lg:w-44 xl:w-48 2xl:w-52 shrink-0 bg-white rounded-lg border border-slate-200 p-1.5 lg:h-full flex flex-col select-none">

    
    <div class="lg:hidden flex items-center gap-2">
        <label for="archive-mobile-type-select" class="text-xs font-bold text-slate-600 shrink-0">التبويب:</label>
        <select id="archive-mobile-type-select"
                onchange="if(this.value) (window.pjaxNavigate ? window.pjaxNavigate(this.value) : (window.location.href = this.value))"
                class="flex-1 bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
            <option value="<?php echo e(route('archive.index')); ?>" <?php echo e($isTreeActive ? 'selected' : ''); ?>>
                الهيكل الأرشيفي (المجلدات)
            </option>
            <option value="<?php echo e(route('archive.index', array_merge($baseSidebarParams, ['view' => 'list']))); ?>" <?php echo e($isAllListActive ? 'selected' : ''); ?>>
                كافة الوثائق (<?php echo e(number_format($totalDocsCount)); ?>)
            </option>
            <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php $dtCount = (int) ($docCountsByType[$dt->document_type_id] ?? 0); ?>
                <option value="<?php echo e(route('archive.index', array_merge($baseSidebarParams, ['type_id' => $dt->document_type_id]))); ?>"
                        <?php echo e($selectedTypeId === (string) $dt->document_type_id ? 'selected' : ''); ?>>
                    <?php echo e($dt->type_name_ar); ?> (<?php echo e(number_format($dtCount)); ?>)
                </option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
    </div>

    
    <div class="hidden lg:flex flex-col gap-0.5 flex-1 overflow-y-auto no-scrollbar">
        <a href="<?php echo e(route('archive.index')); ?>"
           class="w-full text-right px-2 py-1.5 rounded-md text-xs font-bold flex items-center justify-between gap-1.5 transition <?php echo e($isTreeActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50'); ?>">
            <span class="flex items-center gap-1.5 min-w-0">
                <i class="fa-solid fa-sitemap text-[11px] w-3.5 text-center shrink-0 opacity-85"></i>
                <span class="truncate">الهيكل الأرشيفي</span>
            </span>
            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 <?php echo e($isTreeActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500'); ?>">
                <?php echo e(number_format($faculties->count())); ?>

            </span>
        </a>

        <a href="<?php echo e(route('archive.index', array_merge($baseSidebarParams, ['view' => 'list']))); ?>"
           class="w-full text-right px-2 py-1.5 rounded-md text-xs font-semibold flex items-center justify-between gap-1.5 transition <?php echo e($isAllListActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50'); ?>">
            <span class="flex items-center gap-1.5 min-w-0">
                <i class="fa-solid fa-layer-group text-[11px] w-3.5 text-center shrink-0 opacity-80"></i>
                <span class="truncate">كافة الوثائق</span>
            </span>
            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 <?php echo e($isAllListActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500'); ?>">
                <?php echo e(number_format($totalDocsCount)); ?>

            </span>
        </a>

        <div class="my-1 border-t border-slate-100"></div>

        <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php
                $isActive = $selectedTypeId === (string) $dt->document_type_id;
                $dtCount = (int) ($docCountsByType[$dt->document_type_id] ?? 0);
            ?>
            <a href="<?php echo e(route('archive.index', array_merge($baseSidebarParams, ['type_id' => $dt->document_type_id]))); ?>"
               class="w-full text-right px-2 py-1 rounded-md text-xs font-semibold flex items-center justify-between gap-1.5 transition <?php echo e($isActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50'); ?>">
                <span class="flex items-center gap-1.5 min-w-0">
                    <i class="fa-regular fa-folder text-[11px] w-3.5 text-center shrink-0 opacity-80"></i>
                    <span class="truncate" title="<?php echo e($dt->type_name_ar); ?>"><?php echo e($dt->type_name_ar); ?></span>
                </span>
                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 <?php echo e($isActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500'); ?>">
                    <?php echo e(number_format($dtCount)); ?>

                </span>
            </a>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
</aside>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/archive/partials/_sidebar.blade.php ENDPATH**/ ?>