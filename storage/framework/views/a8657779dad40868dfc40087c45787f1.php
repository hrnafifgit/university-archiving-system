<?php
    $navTabs = [
        ['key' => 'org_units',            'label' => 'الكليات والأقسام',   'icon' => 'fa-sitemap',           'count' => ($faculties->count() + ($rootUniv ? 1 : 0))],
        ['key' => 'ranks',                'label' => 'الرتب الأكاديمية',   'icon' => 'fa-award',             'count' => $ranks->count()],
        ['key' => 'grades',               'label' => 'الدرجات الوظيفية',   'icon' => 'fa-briefcase',         'count' => $grades->count()],
        ['key' => 'statuses',             'label' => 'الحالات الوظيفية',   'icon' => 'fa-user-check',        'count' => $statuses->count()],
        ['key' => 'job_positions',        'label' => 'المواقف الوظيفية',   'icon' => 'fa-user-tie',          'count' => $jobPositions->count()],
        ['key' => 'payroll_statuses',     'label' => 'حالات الراتب',       'icon' => 'fa-money-bill-wave',   'count' => $payrollStatuses->count()],
        ['key' => 'doc_types',            'label' => 'أنواع الوثائق',      'icon' => 'fa-file-lines',        'count' => $documentTypes->count()],
        ['key' => 'job_titles',           'label' => 'المسميات الوظيفية',  'icon' => 'fa-id-badge',          'count' => $jobTitles->count()],
        ['key' => 'decision_types',       'label' => 'أنواع القرارات',     'icon' => 'fa-gavel',             'count' => $decisionTypes->count()],
        ['key' => 'universities',         'label' => 'الجامعات المانحة',   'icon' => 'fa-graduation-cap',    'count' => $universities->count()],
        ['key' => 'specializations',      'label' => 'التخصصات العلمية',   'icon' => 'fa-flask',             'count' => $specializations->count()],
        ['key' => 'qualification_levels', 'label' => 'المستويات العلمية',  'icon' => 'fa-layer-group',       'count' => $qualificationLevels->count()],
        ['key' => 'countries',            'label' => 'الدول والجنسيات',    'icon' => 'fa-earth-americas',    'count' => $countries->count()],
    ];
?>

<aside id="md-sidebar"
       class="w-full lg:w-56 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-2 lg:h-full flex flex-col select-none">

    
    <div class="lg:hidden flex items-center gap-2">
        <label for="md-mobile-tab-select" class="text-xs font-bold text-slate-600 shrink-0">القسم:</label>
        <select id="md-mobile-tab-select" onchange="switchMasterTab(this.value)"
                class="flex-1 bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
            <?php $__currentLoopData = $navTabs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($item['key']); ?>" <?php echo e($tab === $item['key'] ? 'selected' : ''); ?>>
                    <?php echo e($item['label']); ?> (<?php echo e($item['count']); ?>)
                </option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
    </div>

    
    <div id="md-sidebar-list" class="hidden lg:flex flex-col gap-0.5 flex-1 overflow-y-auto no-scrollbar">
        <?php $__currentLoopData = $navTabs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php $active = ($tab === $item['key']); ?>
            <button type="button"
                    id="md-nav-<?php echo e($item['key']); ?>"
                    data-tab-btn="<?php echo e($item['key']); ?>"
                    data-tab-label="<?php echo e($item['label']); ?>"
                    onclick="switchMasterTab('<?php echo e($item['key']); ?>')"
                    class="w-full text-right px-2.5 py-1.5 rounded-md text-xs font-semibold flex items-center justify-between gap-2 transition cursor-pointer <?php echo e($active ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50'); ?>">
                <span class="flex items-center gap-2 min-w-0">
                    <i class="fa-solid <?php echo e($item['icon']); ?> text-[11px] w-4 text-center shrink-0 opacity-80"></i>
                    <span class="truncate"><?php echo e($item['label']); ?></span>
                </span>
                <span class="md-sidebar-count px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 <?php echo e($active ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500'); ?>">
                    <?php echo e($item['count']); ?>

                </span>
            </button>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
</aside>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/master_data/partials/_sidebar.blade.php ENDPATH**/ ?>