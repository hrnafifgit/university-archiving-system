        <!-- روابط القائمة الجانبية الرئيسية (بدون قوائم فرعية منسدلة؛ الفروع تظهر في الهيدر الثابت) -->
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
            <a href="<?php echo e(route('employees.index')); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isEmployeesNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="الكادر">
                <i class="sidebar-icon fa-solid fa-users text-sm <?php echo e($isEmployeesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الكادر</span>
            </a>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('decisions.view', $perms))) || in_array('decisions.view', $directPerms ?? [])): ?>
            <a href="<?php echo e(route('decisions.index')); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isDecisionsNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="الشؤون القانونية">
                <i class="sidebar-icon fa-solid fa-file-signature text-sm <?php echo e($isDecisionsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">الشؤون القانونية</span>
                <span class="sidebar-text truncate sidebar-short-label">القانونية</span>
            </a>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('reports.view', $perms))) || in_array('reports.view', $directPerms ?? [])): ?>
            <a href="<?php echo e(route('reports.index', ['type' => 'individual'])); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isReportsNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="التقارير">
                <i class="sidebar-icon fa-solid fa-file-lines text-sm <?php echo e($isReportsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">التقارير</span>
            </a>
            <?php endif; ?>

            
            <?php if((!$isSelf && ($isAdmin || in_array('archive.view', $perms))) || in_array('archive.view', $directPerms ?? [])): ?>
            <a href="<?php echo e(route('archive.index')); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isArchiveNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="الأرشيف">
                <i class="sidebar-icon fa-solid fa-box-archive text-sm <?php echo e($isArchiveNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الأرشيف</span>
            </a>
            <?php endif; ?>

            
            <?php if($isAdmin || in_array('change_requests.view', $perms) || in_array('change_requests.create', $perms) || in_array('change_requests.approve', $perms)): ?>
            <a href="<?php echo e(route('change_requests.index')); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isChangesNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="الاعتمادات">
                <i class="sidebar-icon fa-solid fa-code-pull-request text-sm <?php echo e($isChangesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الاعتمادات</span>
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

            
            <?php
                $toolsLandingRoute = null;
                if ($isAdmin || in_array('users.view', $perms) || in_array('roles.view', $perms)) {
                    $toolsLandingRoute = route('users.index');
                } elseif ($isAdmin || in_array('audit_logs.view', $perms)) {
                    $toolsLandingRoute = route('audit_logs.index');
                } elseif (in_array('archive.view', $perms) || in_array('reports.view', $perms)) {
                    $toolsLandingRoute = route('maintenance.backups.index');
                }
            ?>
            <?php if($toolsLandingRoute): ?>
            <a href="<?php echo e($toolsLandingRoute); ?>"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 rounded-lg transition-colors group
                      <?php echo e($isToolsNavActive ? 'bg-gold/10 text-dark font-bold border-r-3 border-gold shadow-2xs' : 'text-gray-700 hover:bg-slate-50 hover:text-primary'); ?>"
               title="أدوات النظام">
                <i class="sidebar-icon fa-solid fa-sliders text-sm <?php echo e($isToolsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary'); ?> w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">أدوات النظام</span>
                <span class="sidebar-text truncate sidebar-short-label">الأدوات</span>
            </a>
            <?php endif; ?>

        </nav>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/layouts/partials/_sidebar_nav.blade.php ENDPATH**/ ?>