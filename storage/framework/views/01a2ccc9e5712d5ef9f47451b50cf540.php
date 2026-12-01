<?php
    $activeReportType = request('type', 'individual');
    $isMatricesActive = request()->routeIs('reports.index') && $activeReportType === 'matrices';
    $activeMatrixCode = request('matrix', 'eh2');
    $subnavItems = [];
    $subnavTitle = 'لوحة التحكم';
    $subnavIcon = 'fa-chart-pie';

    $canEmployees = (!$isSelf && ($isAdmin || in_array('employees.view', $perms))) || in_array('employees.view', $directPerms ?? []);
    $canDecisions = (!$isSelf && ($isAdmin || in_array('decisions.view', $perms))) || in_array('decisions.view', $directPerms ?? []);
    $canReports   = (!$isSelf && ($isAdmin || in_array('reports.view', $perms))) || in_array('reports.view', $directPerms ?? []);
    $canArchive   = (!$isSelf && ($isAdmin || in_array('archive.view', $perms))) || in_array('archive.view', $directPerms ?? []);

    if ($isEmployeesNavActive && $canEmployees) {
        $subnavTitle = 'الكادر';
        $subnavIcon = 'fa-users';
        $subnavItems[] = [
            'label' => 'سجل الكادر',
            'icon' => 'fa-table-list',
            'url' => route('employees.index'),
            'active' => request()->routeIs('employees.index'),
        ];
        if ($isAdmin || in_array('employees.create', $perms)) {
            $subnavItems[] = [
                'label' => 'إضافة كادر',
                'icon' => 'fa-user-plus',
                'url' => route('employees.create'),
                'active' => request()->routeIs('employees.create'),
            ];
            $subnavItems[] = [
                'label' => 'استيراد الكوادر',
                'icon' => 'fa-file-excel',
                'url' => route('employees.import.index'),
                'active' => request()->routeIs('employees.import.*'),
            ];
        }
    } elseif ($isDecisionsNavActive && $canDecisions) {
        $subnavTitle = 'الشؤون القانونية';
        $subnavIcon = 'fa-file-signature';
        $subnavItems[] = [
            'label' => 'سجل القرارات',
            'icon' => 'fa-gavel',
            'url' => route('decisions.index'),
            'active' => request()->routeIs('decisions.index'),
        ];
        if ($isAdmin || in_array('decisions.create', $perms)) {
            $subnavItems[] = [
                'label' => 'إصدار قرار إداري',
                'icon' => 'fa-plus',
                'url' => route('decisions.create'),
                'active' => request()->routeIs('decisions.create'),
            ];
        }
    } elseif ($isReportsNavActive && $canReports) {
        $subnavTitle = 'التقارير';
        $subnavIcon = 'fa-file-lines';
        $subnavItems = [
            [
                'label' => 'بيان الحالة',
                'icon' => 'fa-id-card',
                'url' => route('reports.index', ['type' => 'individual']),
                'active' => request()->routeIs('reports.index') && $activeReportType === 'individual',
            ],
            [
                'label' => 'كشف الكادر',
                'icon' => 'fa-table-list',
                'url' => route('reports.index', ['type' => 'roster_19']),
                'active' => request()->routeIs('reports.index') && $activeReportType === 'roster_19',
            ],
            [
                'label' => 'تقرير مخصص',
                'icon' => 'fa-sliders',
                'url' => route('reports.index', ['type' => 'custom_builder']),
                'active' => request()->routeIs('reports.index') && $activeReportType === 'custom_builder',
            ],
            [
                'label' => 'الإحصائيات',
                'icon' => 'fa-chart-column',
                'url' => route('reports.index', ['type' => 'matrices', 'matrix' => 'eh2']),
                'active' => $isMatricesActive,
            ],
        ];
        if ($isAdmin || in_array('decisions.export', $perms) || in_array('reports.view', $perms)) {
            $subnavItems[] = [
                'label' => 'القرارات',
                'icon' => 'fa-gavel',
                'url' => route('reports.decisions'),
                'active' => request()->routeIs('reports.decisions'),
            ];
            $subnavItems[] = [
                'label' => 'المتعاقدون',
                'icon' => 'fa-file-signature',
                'url' => route('reports.contractors'),
                'active' => request()->routeIs('reports.contractors'),
            ];
        }
    } elseif ($isArchiveNavActive && $canArchive) {
        $subnavTitle = 'الأرشيف';
        $subnavIcon = 'fa-box-archive';
        $subnavItems[] = [
            'label' => 'المستودع',
            'icon' => 'fa-folder-open',
            'url' => route('archive.index'),
            'active' => request()->routeIs('archive.index'),
        ];
        if ($isAdmin || in_array('archive.compliance', $perms) || in_array('audit_logs.view', $perms)) {
            $subnavItems[] = [
                'label' => 'اكتمال الأرشيف',
                'icon' => 'fa-list-check',
                'url' => route('archive.compliance'),
                'active' => request()->routeIs('archive.compliance'),
            ];
        }
    } elseif ($isToolsNavActive) {
        $subnavTitle = 'أدوات النظام';
        $subnavIcon = 'fa-sliders';
        if ($isAdmin || in_array('users.view', $perms) || in_array('roles.view', $perms)) {
            $subnavItems[] = [
                'label' => 'المستخدمون',
                'icon' => 'fa-users-gear',
                'url' => route('users.index'),
                'active' => request()->routeIs('users.*'),
            ];
        }
        if ($isAdmin || in_array('audit_logs.view', $perms)) {
            $subnavItems[] = [
                'label' => 'سجل التدقيق',
                'icon' => 'fa-clipboard-list',
                'url' => route('audit_logs.index'),
                'active' => request()->routeIs('audit_logs.*'),
            ];
            $subnavItems[] = [
                'label' => 'النسخ الاحتياطي',
                'icon' => 'fa-database',
                'url' => route('maintenance.backups.index'),
                'active' => request()->routeIs('maintenance.backups.*'),
            ];
            $subnavItems[] = [
                'label' => 'صحة النظام',
                'icon' => 'fa-heart-pulse',
                'url' => route('maintenance.system.index'),
                'active' => request()->routeIs('maintenance.system.*'),
            ];
        }
        if ($isAdmin) {
            $subnavItems[] = [
                'label' => 'توثيق API',
                'icon' => 'fa-terminal',
                'url' => route('developer.api_docs'),
                'active' => request()->routeIs('developer.*'),
            ];
        }
    } elseif ($isChangesNavActive) {
        $subnavTitle = 'الاعتمادات';
        $subnavIcon = 'fa-code-pull-request';
    } elseif ($isMasterNavActive) {
        $subnavTitle = 'الهيكل التنظيمي';
        $subnavIcon = 'fa-sitemap';
    } elseif ($isOwnProfileRoute) {
        $subnavTitle = 'الملف الشخصي';
        $subnavIcon = 'fa-user';
    } elseif (request()->routeIs('account.*')) {
        $subnavTitle = 'إعدادات الحساب والأمان';
        $subnavIcon = 'fa-shield-halved';
    } elseif (request()->routeIs('dashboard')) {
        $subnavTitle = $isSelf ? 'بوابة الكادر الذاتية' : 'لوحة المؤشرات الرئيسية';
        $subnavIcon = 'fa-chart-pie';
    }

    $matrixHeaderItems = [
        'star1' => ['label' => 'لوحة المؤشرات', 'icon' => 'fa-gauge-high'],
        'eh1'   => ['label' => 'حسب القسم', 'icon' => 'fa-sitemap'],
        'eh2'   => ['label' => 'حالة الراتب', 'icon' => 'fa-money-check-dollar'],
        'eh3'   => ['label' => 'الحالة الأكاديمية', 'icon' => 'fa-graduation-cap'],
        'eh4'   => ['label' => 'درجة الراتب', 'icon' => 'fa-layer-group'],
        'eh5'   => ['label' => 'الدرجة الأكاديمية', 'icon' => 'fa-award'],
        'eh6'   => ['label' => 'المؤهل العلمي', 'icon' => 'fa-certificate'],
        'eh7'   => ['label' => 'الموقف الوظيفي', 'icon' => 'fa-user-check'],
        'eh8'   => ['label' => 'النوع / الجنس', 'icon' => 'fa-venus-mars'],
        'eh9'   => ['label' => 'المتعاقدون', 'icon' => 'fa-user-clock'],
    ];
?>

<div id="system-subnav-header" class="bg-white border-b border-slate-200 px-3 sm:px-4 shrink-0 select-none print:hidden">
    <div class="min-h-12 py-1 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2.5 overflow-x-auto no-scrollbar min-w-0">
            <span class="inline-flex flex-col items-center justify-center gap-0.5 text-[10px] font-extrabold text-slate-700 shrink-0 pl-2.5 border-l border-slate-200">
                <i class="fa-solid <?php echo e($subnavIcon); ?> text-primary text-sm"></i>
                <span><?php echo e($subnavTitle); ?></span>
            </span>

            <?php if(!empty($subnavItems)): ?>
                <nav class="flex items-center gap-1.5" aria-label="التنقل الفرعي">
                    <?php $__currentLoopData = $subnavItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <a href="<?php echo e($item['url']); ?>"
                           class="px-2.5 py-1 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[54px] <?php echo e($item['active'] ? 'bg-primary text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-100 hover:text-primary'); ?>">
                            <i class="fa-solid <?php echo e($item['icon']); ?> text-sm <?php echo e($item['active'] ? 'text-gold' : 'text-slate-500'); ?>"></i>
                            <span class="text-[10px] leading-tight"><?php echo e($item['label']); ?></span>
                        </a>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </nav>
            <?php endif; ?>
        </div>

        <div class="flex items-center gap-1.5 shrink-0">
            <?php echo $__env->yieldContent('subnav_actions'); ?>
        </div>
    </div>

    <?php if($isMatricesActive): ?>
        <div id="submenu-reports-matrices" class="border-t border-slate-100 py-1 flex items-center gap-1.5 overflow-x-auto no-scrollbar">
            <?php $__currentLoopData = $matrixHeaderItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $mCode => $mMeta): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a href="<?php echo e(route('reports.index', ['type' => 'matrices', 'matrix' => $mCode])); ?>"
                   class="px-2 py-1 rounded-md font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 <?php echo e($activeMatrixCode === $mCode ? 'bg-gold/15 text-dark border border-gold/50' : 'text-slate-600 hover:bg-slate-100 hover:text-primary border border-transparent'); ?>">
                    <i class="fa-solid <?php echo e($mMeta['icon']); ?> text-xs <?php echo e($activeMatrixCode === $mCode ? 'text-gold' : 'text-slate-500'); ?>"></i>
                    <span class="text-[9.5px] leading-tight"><?php echo e($mMeta['label']); ?></span>
                </a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/layouts/partials/_subnav_header.blade.php ENDPATH**/ ?>