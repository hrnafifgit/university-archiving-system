        <!-- روابط وعمليات القائمة الجانبية (مع التمرير الفعال بدون ظهور أي شريط تمرير نهائياً) -->
        <nav id="system-sidebar-nav" 
             class="flex-1 overflow-y-auto py-2.5 px-2 space-y-1 font-semibold text-xs lg:text-[13px] text-gray-700"
             style="-webkit-overflow-scrolling: touch;">

            
            <?php if($canViewDashboard): ?>
            <a href="<?php echo e(route('dashboard')); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e(request()->routeIs('dashboard') ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="الرئيسية">
                <i class="sidebar-icon fa-solid fa-chart-pie text-sm <?php echo e(request()->routeIs('dashboard') ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الرئيسية</span>
            </a>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('employees.view', $perms))) || in_array('employees.view', $directPerms ?? [])): ?>
            <div class="sidebar-menu-group" data-menu="employees">
                <button type="button"
                        onclick="toggleSidebarSubmenu('employees')"
                        class="sidebar-btn-wrapper w-full flex items-center justify-between px-3 py-2 rounded-lg transition-colors group cursor-pointer
                               <?php echo e($isEmployeesNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
                        title="الكادر">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i class="sidebar-icon fa-solid fa-users text-sm <?php echo e($isEmployeesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                        <span class="sidebar-text truncate">الكادر</span>
                    </div>
                    <i class="sidebar-chevron fa-solid fa-chevron-left text-[10px] text-slate-400 transition-transform duration-200 <?php echo e($isEmployeesNavActive ? '-rotate-90 text-gold' : ''); ?>"></i>
                </button>
                <div id="submenu-employees" class="sidebar-submenu submenu-wrapper <?php echo e($isEmployeesNavActive ? 'open' : ''); ?> tree-submenu mt-1 space-y-0.5">
                    <a href="<?php echo e(route('employees.index')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('employees.index') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-table-list text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">سجل الكادر</span>
                        <span class="sidebar-short-label">السجل</span>
                    </a>
                    <?php if($isAdmin || in_array('employees.create', $perms)): ?>
                    <a href="<?php echo e(route('employees.create')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('employees.create') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-user-plus text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">إضافة كادر</span>
                        <span class="sidebar-short-label">إضافة</span>
                    </a>
                    <a href="<?php echo e(route('employees.import.index')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('employees.import.*') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-file-excel text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">استيراد الكوادر</span>
                        <span class="sidebar-short-label">استيراد</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('decisions.view', $perms))) || in_array('decisions.view', $directPerms ?? [])): ?>
            <div class="sidebar-menu-group" data-menu="decisions">
                <button type="button"
                        onclick="toggleSidebarSubmenu('decisions')"
                        class="sidebar-btn-wrapper w-full flex items-center justify-between px-3 py-2 rounded-lg transition-colors group cursor-pointer
                               <?php echo e($isDecisionsNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
                        title="الشؤون القانونية">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i class="sidebar-icon fa-solid fa-file-signature text-sm <?php echo e($isDecisionsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                        <span class="sidebar-text truncate sidebar-full-label">الشؤون القانونية</span>
                        <span class="sidebar-text truncate sidebar-short-label">القانونية</span>
                    </div>
                    <i class="sidebar-chevron fa-solid fa-chevron-left text-[10px] text-slate-400 transition-transform duration-200 <?php echo e($isDecisionsNavActive ? '-rotate-90 text-gold' : ''); ?>"></i>
                </button>
                <div id="submenu-decisions" class="sidebar-submenu submenu-wrapper <?php echo e($isDecisionsNavActive ? 'open' : ''); ?> tree-submenu mt-1 space-y-0.5">
                    <a href="<?php echo e(route('decisions.index')); ?>"
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('decisions.index') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-gavel text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">سجل القرارات</span>
                        <span class="sidebar-short-label">السجل</span>
                    </a>
                    <?php if($isAdmin || in_array('decisions.create', $perms)): ?>
                    <a href="<?php echo e(route('decisions.create')); ?>"
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('decisions.create') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-plus text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">إصدار قرار إداري</span>
                        <span class="sidebar-short-label">إصدار</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('reports.view', $perms))) || in_array('reports.view', $directPerms ?? [])): ?>
            <div class="sidebar-menu-group" data-menu="reports">
                <button type="button"
                        onclick="toggleSidebarSubmenu('reports')"
                        class="sidebar-btn-wrapper w-full flex items-center justify-between px-3 py-2 rounded-lg transition-colors group cursor-pointer
                               <?php echo e($isReportsNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
                        title="التقارير">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i class="sidebar-icon fa-solid fa-file-lines text-sm <?php echo e($isReportsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                        <span class="sidebar-text truncate">التقارير</span>
                    </div>
                    <i class="sidebar-chevron fa-solid fa-chevron-left text-[10px] text-slate-400 transition-transform duration-200 <?php echo e($isReportsNavActive ? '-rotate-90 text-gold' : ''); ?>"></i>
                </button>
                <div id="submenu-reports" class="sidebar-submenu submenu-wrapper <?php echo e($isReportsNavActive ? 'open' : ''); ?> tree-submenu mt-1 space-y-0.5">
                    <?php $activeReportType = request('type', 'individual'); ?>
                    <a href="<?php echo e(route('reports.index', ['type' => 'individual'])); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('reports.index') && $activeReportType === 'individual' ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-id-card text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">بيان الحالة</span>
                        <span class="sidebar-short-label">الحالة</span>
                    </a>
                    <a href="<?php echo e(route('reports.index', ['type' => 'roster_19'])); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('reports.index') && $activeReportType === 'roster_19' ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-table-list text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">كشف الكادر</span>
                        <span class="sidebar-short-label">الكشف</span>
                    </a>
                    <a href="<?php echo e(route('reports.index', ['type' => 'custom_builder'])); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('reports.index') && $activeReportType === 'custom_builder' ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-sliders text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">تقرير مخصص</span>
                        <span class="sidebar-short-label">مخصص</span>
                    </a>
                    <?php
                        $isMatricesActive = request()->routeIs('reports.index') && $activeReportType === 'matrices';
                        $activeMatrixCode = request('matrix', 'eh2');
                        $matrixSubItems = [
                            'star1' => ['label' => 'لوحة المؤشرات', 'short' => 'المؤشرات', 'icon' => 'fa-gauge-high'],
                            'eh1'   => ['label' => 'حسب القسم', 'short' => 'القسم', 'icon' => 'fa-sitemap'],
                            'eh2'   => ['label' => 'حالة الراتب', 'short' => 'الراتب', 'icon' => 'fa-money-check-dollar'],
                            'eh3'   => ['label' => 'الحالة الأكاديمية', 'short' => 'الأكاديمية', 'icon' => 'fa-graduation-cap'],
                            'eh4'   => ['label' => 'درجة الراتب', 'short' => 'الدرجة', 'icon' => 'fa-layer-group'],
                            'eh5'   => ['label' => 'الدرجة الأكاديمية', 'short' => 'العلمية', 'icon' => 'fa-award'],
                            'eh6'   => ['label' => 'المؤهل العلمي', 'short' => 'المؤهل', 'icon' => 'fa-certificate'],
                            'eh7'   => ['label' => 'الموقف الوظيفي', 'short' => 'الموقف', 'icon' => 'fa-user-check'],
                            'eh8'   => ['label' => 'النوع / الجنس', 'short' => 'الجنس', 'icon' => 'fa-venus-mars'],
                            'eh9'   => ['label' => 'المتعاقدون', 'short' => 'المتعاقدون', 'icon' => 'fa-user-clock'],
                        ];
                    ?>
                    <div class="tree-item" data-menu="reports-matrices">
                        <button type="button"
                                onclick="toggleSidebarSubmenu('reports-matrices')"
                                class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors cursor-pointer <?php echo e($isMatricesActive ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                            <span class="flex items-center gap-2 min-w-0">
                                <i class="fa-solid fa-chart-column text-[10px] <?php echo e($isMatricesActive ? 'text-primary' : 'text-slate-400'); ?>"></i>
                                <span class="truncate">الإحصائيات</span>
                            </span>
                            <i class="sidebar-chevron fa-solid fa-chevron-left text-[9px] text-slate-400 transition-transform duration-200 <?php echo e($isMatricesActive ? '-rotate-90 text-primary' : ''); ?>"></i>
                        </button>
                        <div id="submenu-reports-matrices" class="sidebar-submenu submenu-wrapper <?php echo e($isMatricesActive ? 'open' : ''); ?> tree-submenu mt-0.5 space-y-0.5">
                            <?php $__currentLoopData = $matrixSubItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $mCode => $mMeta): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <a href="<?php echo e(route('reports.index', ['type' => 'matrices', 'matrix' => $mCode])); ?>"
                                   class="tree-item flex items-center gap-2 px-2 py-1 rounded-md text-[11px] transition-colors <?php echo e($isMatricesActive && $activeMatrixCode === $mCode ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                                    <i class="fa-solid <?php echo e($mMeta['icon']); ?> text-[9px] text-slate-400"></i>
                                    <span class="truncate sidebar-full-label"><?php echo e($mMeta['label']); ?></span>
                                    <span class="truncate sidebar-short-label"><?php echo e($mMeta['short']); ?></span>
                                </a>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                    <?php if($isAdmin || in_array('decisions.export', $perms) || in_array('reports.view', $perms)): ?>
                    <a href="<?php echo e(route('reports.decisions')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('reports.decisions') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-gavel text-[10px] text-slate-400"></i>
                        <span>القرارات</span>
                    </a>
                    <a href="<?php echo e(route('reports.contractors')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('reports.contractors') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-file-signature text-[10px] text-slate-400"></i>
                        <span>المتعاقدون</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('archive.view', $perms))) || in_array('archive.view', $directPerms ?? [])): ?>
            <div class="sidebar-menu-group" data-menu="archive">
                <button type="button"
                        onclick="toggleSidebarSubmenu('archive')"
                        class="sidebar-btn-wrapper w-full flex items-center justify-between px-3 py-2 rounded-lg transition-colors group cursor-pointer
                               <?php echo e($isArchiveNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
                        title="الأرشيف">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i class="sidebar-icon fa-solid fa-box-archive text-sm <?php echo e($isArchiveNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                        <span class="sidebar-text truncate">الأرشيف</span>
                    </div>
                    <i class="sidebar-chevron fa-solid fa-chevron-left text-[10px] text-slate-400 transition-transform duration-200 <?php echo e($isArchiveNavActive ? '-rotate-90 text-gold' : ''); ?>"></i>
                </button>
                <div id="submenu-archive" class="sidebar-submenu submenu-wrapper <?php echo e($isArchiveNavActive ? 'open' : ''); ?> tree-submenu mt-1 space-y-0.5">
                    <a href="<?php echo e(route('archive.index')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('archive.index') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-folder-open text-[10px] text-slate-400"></i>
                        <span>المستودع</span>
                    </a>
                    <?php if($isAdmin || in_array('archive.compliance', $perms) || in_array('audit_logs.view', $perms)): ?>
                    <a href="<?php echo e(route('archive.compliance')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('archive.compliance') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-list-check text-[10px] text-slate-400"></i>
                        <span class="sidebar-full-label">اكتمال الأرشيف</span>
                        <span class="sidebar-short-label">الاكتمال</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            
            <?php if($isAdmin || in_array('change_requests.view', $perms) || in_array('change_requests.create', $perms) || in_array('change_requests.approve', $perms)): ?>
            <a href="<?php echo e(route('change_requests.index')); ?>"
               class="sidebar-btn-wrapper flex items-center justify-between px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isChangesNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="الاعتمادات">
                <div class="flex items-center gap-2.5 min-w-0">
                    <i class="sidebar-icon fa-solid fa-code-pull-request text-sm <?php echo e($isChangesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                    <span class="sidebar-text truncate">الاعتمادات</span>
                </div>
            </a>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('master_data.view', $perms))) || in_array('master_data.view', $directPerms ?? [])): ?>
            <a href="<?php echo e(route('master_data.index')); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isMasterNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="الهيكل التنظيمي">
                <i class="sidebar-icon fa-solid fa-sitemap text-sm <?php echo e($isMasterNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">الهيكل التنظيمي</span>
                <span class="sidebar-text truncate sidebar-short-label">الهيكل</span>
            </a>
            <?php endif; ?>

            
            <?php if($isAdmin || in_array('users.view', $perms) || in_array('roles.view', $perms) || in_array('audit_logs.view', $perms) || (!$isSelf && (in_array('archive.view', $perms) || in_array('reports.view', $perms))) || in_array('archive.view', $directPerms ?? []) || in_array('reports.view', $directPerms ?? [])): ?>
            <div class="sidebar-menu-group" data-menu="tools">
                <button type="button"
                        onclick="toggleSidebarSubmenu('tools')"
                        class="sidebar-btn-wrapper w-full flex items-center justify-between px-3 py-2 rounded-lg transition-colors group cursor-pointer
                               <?php echo e($isToolsNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
                        title="أدوات النظام">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i class="sidebar-icon fa-solid fa-sliders text-sm <?php echo e($isToolsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                        <span class="sidebar-text truncate sidebar-full-label">أدوات النظام</span>
                        <span class="sidebar-text truncate sidebar-short-label">الأدوات</span>
                    </div>
                    <i class="sidebar-chevron fa-solid fa-chevron-left text-[10px] text-slate-400 transition-transform duration-200 <?php echo e($isToolsNavActive ? '-rotate-90 text-gold' : ''); ?>"></i>
                </button>
                <div id="submenu-tools" class="sidebar-submenu submenu-wrapper <?php echo e($isToolsNavActive ? 'open' : ''); ?> tree-submenu mt-1 space-y-0.5">
                    <?php if($isAdmin || in_array('users.view', $perms) || in_array('roles.view', $perms)): ?>
                    <a href="<?php echo e(route('users.index')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('users.*') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-users-gear text-[10px] text-gold"></i>
                        <span>المستخدمون</span>
                    </a>
                    <?php endif; ?>
                    <?php if($isAdmin || in_array('audit_logs.view', $perms)): ?>
                    <a href="<?php echo e(route('audit_logs.index')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('audit_logs.*') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-clipboard-list text-[10px] text-slate-500"></i>
                        <span class="sidebar-full-label">سجل التدقيق</span>
                        <span class="sidebar-short-label">التدقيق</span>
                    </a>
                    <a href="<?php echo e(route('maintenance.backups.index')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('maintenance.backups.*') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-database text-[10px] text-primary"></i>
                        <span class="sidebar-full-label">النسخ الاحتياطي</span>
                        <span class="sidebar-short-label">النسخ</span>
                    </a>
                    <a href="<?php echo e(route('maintenance.system.index')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('maintenance.system.*') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-heart-pulse text-[10px] text-primary"></i>
                        <span class="sidebar-full-label">صحة النظام</span>
                        <span class="sidebar-short-label">الصحة</span>
                    </a>
                    <?php endif; ?>
                    <?php if($isAdmin): ?>
                    <a href="<?php echo e(route('developer.api_docs')); ?>" 
                       class="tree-item flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs transition-colors <?php echo e(request()->routeIs('developer.*') ? 'is-active text-primary font-bold bg-primary/5' : 'text-slate-600 hover:text-primary hover:bg-slate-50'); ?>">
                        <i class="fa-solid fa-terminal text-[10px] text-indigo-600"></i>
                        <span class="sidebar-full-label">توثيق API</span>
                        <span class="sidebar-short-label">API</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        </nav>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\layouts\partials\_sidebar_nav.blade.php ENDPATH**/ ?>