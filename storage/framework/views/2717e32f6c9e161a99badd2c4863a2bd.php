<?php
    $isPjaxPartial = request()->header('X-Pjax-Partial') === '1';
    $authUser = \App\Models\AppUser::current(request());
    $isSelf = $authUser ? $authUser->isSelfOnly() : (bool) (session('logged_is_self') ?? (session('logged_scope_level') === 'self' || session('logged_role_code') === 'EMPLOYEE_SELF'));
    $isAdmin = $authUser ? $authUser->isSuperAdmin() : (bool) (session('logged_is_super_admin') ?? (in_array('SUPER_ADMIN', session('logged_role_codes', []), true) || session('logged_role_code') === 'SUPER_ADMIN'));
    $perms = $authUser ? $authUser->effectivePermissions() : session('logged_permissions', []);
    $directPerms = $authUser ? $authUser->directPermissionCodes() : [];
    $loggedEmpId = $authUser?->employee_id ?? session('logged_employee_id');
    $canViewDashboard = (! $isSelf && ($isAdmin || in_array('dashboard.view', $perms))) || in_array('dashboard.view', $directPerms);
    $canUseGlobalSearch = ! $isSelf || $isAdmin || ! empty($directPerms);
    $isOwnProfileRoute = request()->routeIs('profile.self')
        || ($loggedEmpId && request()->routeIs('employees.show') && (string) request()->route('id') === (string) $loggedEmpId);
    $isEmployeesNavActive = request()->routeIs('employees.*') && ! $isOwnProfileRoute;
    $isDecisionsNavActive = request()->routeIs('decisions.*');
    $isReportsNavActive = request()->routeIs('reports.*');
    $isArchiveNavActive = request()->routeIs('archive.*');
    $isChangesNavActive = request()->routeIs('change_requests.*');
    $isMasterNavActive = request()->routeIs('master_data.*');
    $isToolsNavActive = request()->routeIs('users.*', 'audit_logs.*', 'maintenance.*', 'developer.*');
?>
<?php if($isPjaxPartial): ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title><?php echo $__env->yieldContent('title', 'جامعة إب - نظام إدارة وأرشفة الكادر'); ?></title>
</head>
<body>
    <?php echo $__env->make('layouts.partials._sidebar_nav', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('layouts.partials._subnav_header', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <main id="system-main-container" class="flex-1 overflow-y-auto no-scrollbar p-2 sm:p-3 flex flex-col bg-white w-full max-w-full overflow-x-hidden min-h-0" style="-webkit-overflow-scrolling: touch;">
        <?php if (isset($component)) { $__componentOriginal5b09c79149dfb771c232996af5f9dae4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal5b09c79149dfb771c232996af5f9dae4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.flash-messages','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('flash-messages'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal5b09c79149dfb771c232996af5f9dae4)): ?>
<?php $attributes = $__attributesOriginal5b09c79149dfb771c232996af5f9dae4; ?>
<?php unset($__attributesOriginal5b09c79149dfb771c232996af5f9dae4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal5b09c79149dfb771c232996af5f9dae4)): ?>
<?php $component = $__componentOriginal5b09c79149dfb771c232996af5f9dae4; ?>
<?php unset($__componentOriginal5b09c79149dfb771c232996af5f9dae4); ?>
<?php endif; ?>
        <?php echo $__env->yieldContent('content'); ?>
    </main>
    <div id="pjax-page-scripts">
        <?php echo $__env->yieldContent('scripts'); ?>
        <?php echo $__env->yieldPushContent('scripts'); ?>
    </div>
</body>
</html>
<?php else: ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full overflow-hidden">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo $__env->yieldContent('title', 'جامعة إب - نظام إدارة وأرشفة الكادر'); ?></title>

    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
    <style>
        /* توحيد مقاييس الخطوط والأرقام والـ Box Sizing بدقة بين Chrome و Firefox */
        *, *::before, *::after {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }

        html {
            font-size: 15px;
            height: 100%;
            -webkit-text-size-adjust: 100%;
            text-size-adjust: 100%;
            font-feature-settings: "locl" 0, "numr" 0, "tnum" 1;
            font-variant-numeric: tabular-nums lining-nums;
        }

        /* تحجيم ذكي للخطوط ومقاييس النظام حسب دقة ونوع الشاشة */
        @media (max-width: 640px) {
            html { font-size: 13px; }
        }
        @media (min-width: 641px) and (max-width: 1024px) {
            html { font-size: 14px; }
        }
        @media (min-width: 1025px) {
            html { font-size: 15.5px; }
        }
        @media (min-width: 1440px) {
            html { font-size: 16.5px; }
        }

        body { 
            font-family: 'Cairo', 'Dubai', 'Segoe UI', Tahoma, sans-serif; 
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            user-select: auto;
            line-height: 1.5;
            font-feature-settings: "locl" 0, "numr" 0, "tnum" 1;
            font-variant-numeric: tabular-nums lining-nums;
            background-color: #ffffff !important;
        }

        /* توحيد أسلوب الأرقام في الجداول ليكون متطابقاً دون تباين في جميع المتصفحات */
        .font-mono, td.font-mono, th.font-mono, table td, table th {
            font-family: 'Cairo', 'Dubai', 'Segoe UI', Tahoma, sans-serif !important;
            font-variant-numeric: tabular-nums lining-nums;
            font-feature-settings: "tnum" 1, "locl" 0, "numr" 0;
        }

        /* توحيد مبدأ القالب: خلفية بيضاء واحدة متصلة، حدود خطية رفيعة كأنها بقلم بدون ظلال أو فروقات خلفيات */
        body, #system-main-container {
            background-color: #ffffff !important;
        }
        #system-main-container .shadow-xs,
        #system-main-container .shadow-2xs,
        #system-main-container .shadow-sm,
        #system-main-container .shadow {
            box-shadow: none !important;
        }
        #system-main-container .border,
        #system-main-container .border-slate-200,
        #system-main-container .border-slate-100 {
            border-color: #cbd5e1 !important;
        }
        #system-main-container .bg-slate-50,
        #system-main-container .bg-slate-50\/50,
        #system-main-container .bg-slate-50\/60,
        #system-main-container .bg-slate-50\/30 {
            background-color: #ffffff !important;
        }
        #system-main-container table:not(.matrix-table) thead:not([class*="text-white"]):not([class*="bg-primary"]):not([class*="bg-[#"]) tr:not([class*="text-white"]):not([class*="bg-primary"]):not([class*="bg-[#"]) th:not([class*="bg-"]):not([class*="text-white"]) {
            border-bottom: 1px solid #94a3b8 !important;
            background-color: #ffffff !important;
        }

        /* توحيد أحجام الخطوط في الواجهات على غرار واجهة إضافة كادر (مع استثناء الجداول الإحصائية والتقارير المطبوعة) */
        #system-main-container :where(h2, h3):not(#star1-container *):not(#report-preview-container *) {
            font-size: 0.875rem;
            line-height: 1.4;
        }
        #system-main-container :where(input:not([type="checkbox"]):not([type="radio"]):not([type="file"]), select, textarea):not(#star1-container *):not(#report-preview-container *) {
            font-size: 0.875rem;
        }
        #system-main-container label:not(#star1-container *):not(#report-preview-container *) {
            font-size: 0.75rem;
        }
        #system-main-container table:not(.matrix-table):not(#star1-container table):not(#report-preview-container table) td {
            font-size: 0.8125rem;
        }
        #system-main-container table:not(.matrix-table):not(#star1-container table):not(#report-preview-container table) th {
            font-size: 0.75rem;
        }

        /* إخفاء شريط التمرير تماماً وبشكل قاطع في القائمة الجانبية مع إبقاء التمرير التفاعلي فعالاً 100% */
        #system-sidebar-nav, .no-scrollbar, * {
            scrollbar-width: none !important;
            -ms-overflow-style: none !important;
        }
        #system-sidebar-nav::-webkit-scrollbar, .no-scrollbar::-webkit-scrollbar, *::-webkit-scrollbar {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        /* حركات وانتقالات انسيابية للقائمة الجانبية */
        .sidebar-transition {
            transition: width 0.22s cubic-bezier(0.4, 0, 0.2, 1), transform 0.22s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* حالة طي القائمة الجانبية (Collapsed Mode - للديسكتوب فقط) */
        .sidebar-short-label {
            display: none;
        }
        @media (min-width: 1024px) {
            body.sidebar-is-collapsed #system-sidebar {
                width: 5.25rem !important; /* 84px */
                border-left: 1.5px solid rgba(198, 154, 71, 0.6) !important;
            }
            body.sidebar-is-collapsed #system-sidebar > div:first-child .sidebar-text,
            body.sidebar-is-collapsed #sidebar-search-box,
            body.sidebar-is-collapsed #system-sidebar-nav .sidebar-full-label {
                display: none !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group > .sidebar-btn-wrapper,
            body.sidebar-is-collapsed #system-sidebar [data-menu="reports-matrices"] > button {
                position: relative !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-chevron {
                display: inline-block !important;
                position: absolute !important;
                top: 0.38rem !important;
                left: 0.38rem !important;
                font-size: 8px !important;
                opacity: 0.7 !important;
            }
            body.sidebar-is-collapsed #system-sidebar-nav .sidebar-short-label {
                display: block !important;
            }
            body.sidebar-is-collapsed #system-sidebar-nav .sidebar-text:not(.sidebar-full-label) {
                display: block !important;
                font-size: 10px !important;
                line-height: 1.15 !important;
                font-weight: 700 !important;
                text-align: center !important;
                max-width: 100% !important;
                overflow: hidden !important;
                white-space: nowrap !important;
                text-overflow: clip !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-btn-wrapper {
                flex-direction: column !important;
                align-items: center !important;
                justify-content: center !important;
                padding: 0.45rem 0.2rem !important;
                gap: 0.2rem !important;
                text-align: center !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-btn-wrapper > div {
                flex-direction: column !important;
                align-items: center !important;
                justify-content: center !important;
                gap: 0.2rem !important;
                width: 100% !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-icon {
                margin: 0 !important;
                font-size: 1.3rem !important;
                width: auto !important;
            }
            body.sidebar-is-collapsed #system-sidebar .tree-submenu {
                margin-right: 0 !important;
                padding-right: 0 !important;
                margin-top: 0.2rem !important;
            }
            body.sidebar-is-collapsed #system-sidebar .tree-submenu::before,
            body.sidebar-is-collapsed #system-sidebar .tree-item::before {
                display: none !important;
            }
            body.sidebar-is-collapsed #system-sidebar .tree-submenu a.tree-item,
            body.sidebar-is-collapsed #system-sidebar .tree-submenu .tree-item > button {
                flex-direction: column !important;
                align-items: center !important;
                justify-content: center !important;
                text-align: center !important;
                padding: 0.35rem 0.15rem !important;
                gap: 0.15rem !important;
            }
            body.sidebar-is-collapsed #system-sidebar .tree-submenu [data-menu="reports-matrices"] > button > span {
                flex-direction: column !important;
                align-items: center !important;
                justify-content: center !important;
                gap: 0.15rem !important;
            }
            body.sidebar-is-collapsed #system-sidebar .tree-submenu .tree-item i {
                font-size: 0.95rem !important;
                margin: 0 !important;
            }
            body.sidebar-is-collapsed #system-sidebar .tree-submenu .tree-item span:not(.sidebar-full-label) {
                font-size: 9.5px !important;
                line-height: 1.15 !important;
                font-weight: 700 !important;
                text-align: center !important;
                max-width: 100% !important;
                overflow: hidden !important;
                white-space: nowrap !important;
                text-overflow: clip !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group:has(> .sidebar-submenu.open) > .sidebar-btn-wrapper,
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group.is-submenu-open > .sidebar-btn-wrapper {
                background-color: rgba(10, 97, 104, 0.08) !important;
                border-right: 3px solid #0a6168 !important;
                color: #0a6168 !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group:has(> .sidebar-submenu.open) > .sidebar-btn-wrapper .sidebar-icon,
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group.is-submenu-open > .sidebar-btn-wrapper .sidebar-icon,
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group:has(> .sidebar-submenu.open) > .sidebar-btn-wrapper .sidebar-text,
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group.is-submenu-open > .sidebar-btn-wrapper .sidebar-text {
                color: #0a6168 !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group > .sidebar-submenu.open {
                background-color: rgba(198, 154, 71, 0.07) !important;
                border-right: 2px solid rgba(198, 154, 71, 0.6) !important;
                border-radius: 0.5rem !important;
                padding: 0.2rem 0.1rem !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group > .sidebar-submenu.open .tree-item i {
                color: #c69a47 !important;
            }
            body.sidebar-is-collapsed #system-sidebar .sidebar-menu-group > .sidebar-submenu.open .tree-item.is-active {
                background-color: rgba(198, 154, 71, 0.18) !important;
                color: #8c651c !important;
            }
            body.sidebar-is-collapsed #sidebar-toggle-icon {
                transform: rotate(180deg);
            }
            body.sidebar-is-collapsed #sidebar-bottom-actions {
                flex-direction: column !important;
                align-items: center !important;
                gap: 0.45rem !important;
            }
        }

        /* تنسيق القوائم الفرعية المنسدلة */
        .submenu-wrapper {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.25s ease-in-out, opacity 0.2s ease-in-out;
            opacity: 0;
        }
        .submenu-wrapper.open {
            max-height: 900px;
            opacity: 1;
        }

        /* هيكلية خطوط الملفات (File Tree Structure) للقوائم الفرعية المنسدلة */
        .tree-submenu {
            position: relative;
            margin-right: 1.6rem !important; /* إزاحة شجرية كافية */
            padding-right: 0.85rem !important; /* مسافة بين الخط العمودي والعناصر */
        }

        /* الخط العمودي الرئيسي للشجرة */
        .tree-submenu::before {
            content: '';
            position: absolute;
            top: 2px;
            bottom: 14px; /* يتوقف عند منتصف آخر عنصر تماماً */
            right: 0;
            width: 1.5px;
            background-color: #cbd5e1; /* slate-300 */
        }

        /* الخط الأفقي الفرعي المتفرع لكل بند في الشجرة */
        .tree-item {
            position: relative;
        }

        .tree-item::before {
            content: '';
            position: absolute;
            top: 50%;
            right: -0.85rem; /* يصل تماماً إلى الخط الرأسي */
            width: 0.85rem;
            height: 1.5px;
            background-color: #cbd5e1; /* slate-300 */
            transition: background-color 0.15s ease-in-out;
        }

        /* تمييز خط الشجرة الفرعي عند تحويم الماوس أو عندما يكون العنصر نشطاً */
        .tree-item:hover::before,
        .tree-item.is-active::before {
            background-color: #0a6168; /* primary */
        }

        /* السماح بالزوم التفاعلي للأجزاء المخصصة فقط (مثل بيان الحالة وعارض الوثائق) */
        #report-preview-container, .allow-zoom, [data-allow-zoom] {
            touch-action: pinch-zoom pan-x pan-y;
        }
        /* توحيد خط حقول الإدخال مع احترام زوايا Tailwind المحددة */
        input:not([type="checkbox"]):not([type="radio"]), select, textarea {
            font-family: 'Cairo', 'Dubai', 'Segoe UI', Tahoma, sans-serif;
        }

        @media print {
            html { font-size: 14px !important; }
            *, *::before, *::after {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            body { 
                background: #ffffff !important; 
                overflow: visible !important; 
                height: auto !important; 
                zoom: 1 !important; 
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            header, footer, aside, #sidebar-backdrop, .print\:hidden, #globalQuickAddModal { display: none !important; }
            main { padding: 0 !important; margin: 0 !important; background: transparent !important; overflow: visible !important; height: auto !important; width: 100% !important; }
            @page { size: auto; margin: 6mm 8mm; }
            table { 
                page-break-inside: auto; 
                -webkit-print-color-adjust: exact !important; 
                print-color-adjust: exact !important; 
            }
            tr { 
                page-break-inside: avoid; 
                page-break-after: auto; 
                -webkit-print-color-adjust: exact !important; 
                print-color-adjust: exact !important; 
            }
            th, td { 
                -webkit-print-color-adjust: exact !important; 
                print-color-adjust: exact !important; 
            }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
        }
    </style>
</head>
<body class="bg-white text-dark h-full min-h-screen lg:h-screen flex overflow-hidden w-full max-w-full text-sm leading-normal">

    <!-- شريط تقدم التحميل المتدرج العلوي (Progressive Navigation Top Bar) -->
    <div id="system-top-progress" class="fixed top-0 left-0 right-0 h-[2.5px] z-[99999] pointer-events-none transition-all duration-200 opacity-0" style="background: linear-gradient(90deg, #c69a47, #0a6168, #10b981, #c69a47); width: 0%;"></div>

    <!-- طبقة التعتيم للشاشات الصغيرة عند فتح القائمة الجانبية (Mobile Backdrop Overlay) -->
    <div id="sidebar-backdrop" 
         onclick="closeMobileSidebar()"
         class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 hidden lg:hidden transition-opacity duration-200"></div>

    <?php
        $homeRoute = ($isSelf || $canViewDashboard)
            ? route('dashboard')
            : (isset($currentUser) && $currentUser ? $currentUser->defaultLandingRoute() : ($loggedEmpId ? route('profile.self') : route('account.show')));

        /* بيانات المستخدم والأفاتار والدور للملف الشخصي */
        $authUser = \App\Models\AppUser::current(request());
        $userDisplayName = $authUser?->employee?->full_name_ar ?: (session('logged_username') ?: 'المستخدم');
        $userRoleName = $authUser?->roles?->pluck('role_name')->filter()->implode('، ') ?: session('logged_role_name', 'مستخدم نظام');
        $footerScopeLevel = $authUser?->scope_level ?? session('logged_scope_level');
        $footerUnitName = in_array($footerScopeLevel, ['faculty', 'department'], true)
            ? $authUser?->scopeUnit?->unit_name_ar
            : null;
        $footerRoleDisplay = $footerUnitName
            ? "{$userRoleName} — {$footerUnitName}"
            : $userRoleName;
        $profileLink = $loggedEmpId ? route('profile.self') : route('account.show');
    ?>

    <!-- ========================================================================= -->
    <!-- 1. شريط التنقل الرأسي الجانبي (Vertical Sidebar) على يمين الشاشة (RTL)      -->
    <!-- ========================================================================= -->
    <aside id="system-sidebar" 
           class="sidebar-transition bg-white border-l border-gray-200 select-none shrink-0 z-50 flex flex-col h-full fixed lg:static inset-y-0 right-0 w-72 lg:w-60 max-w-[85vw] max-lg:translate-x-full max-lg:shadow-2xl">
        
        <!-- ترويسة القائمة الجانبية: الشعار + اسم الجامعة + التنبيهات + زر الطي / الإغلاق -->
        <div class="h-[52px] lg:h-[58px] px-3 flex items-center justify-between border-b border-gray-200 shrink-0">
            <a href="<?php echo e($homeRoute); ?>" class="flex items-center gap-2 overflow-hidden group min-w-0" title="<?php echo e($isSelf ? 'ملفي الشخصي' : 'الرئيسية'); ?>">
                <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-8 h-8 rounded-full border border-gold/70 bg-white p-0.5 shrink-0','fallbackSize' => 'text-xs text-primary']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-8 h-8 rounded-full border border-gold/70 bg-white p-0.5 shrink-0','fallbackSize' => 'text-xs text-primary']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $attributes = $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $component = $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
                <div class="sidebar-text flex flex-col leading-tight whitespace-nowrap overflow-hidden">
                    <span class="font-black text-sm lg:text-[14px] text-gray-900 flex items-center gap-1">
                        <span>جامعة إب</span>
                        <span class="text-[9px] bg-primary/10 text-primary px-1.5 py-0.2 rounded font-bold">UAS</span>
                    </span>
                    <span class="text-[10px] font-medium text-slate-500 truncate">شؤون الكادر والأرشفة</span>
                </div>
            </a>
            
            <div class="flex items-center gap-1 shrink-0">
                <!-- زر طي / توسيع القائمة -->
                <button type="button" 
                        id="sidebar-toggle-btn" 
                        onclick="handleSidebarToggleClick()" 
                        class="w-7 h-7 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center cursor-pointer transition shrink-0"
                        title="طي / توسيع القائمة">
                    <i id="sidebar-toggle-icon" class="fa-solid fa-chevron-right text-xs transition-transform duration-200"></i>
                </button>
            </div>
        </div>

        <?php if($canUseGlobalSearch): ?>
        <!-- شريط البحث الشامل داخل القائمة الجانبية -->
        <div class="px-2.5 pt-2 pb-1.5 sidebar-text border-b border-slate-100 shrink-0" id="sidebar-search-box">
            <div id="header-global-search-wrapper"
                 data-global-search-wrapper
                 data-search-url="<?php echo e(route('search.global', [], false)); ?>"
                 class="relative w-full">
                <div class="relative flex items-center">
                    <i class="fa-solid fa-magnifying-glass text-primary/70 text-xs absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="search"
                           id="global-search-input"
                           data-global-search-input
                           autocomplete="off"
                           placeholder="بحث... (Ctrl+K)"
                           aria-label="بحث شامل"
                           class="w-full bg-slate-50 hover:bg-slate-100 focus:bg-white text-slate-800 placeholder:text-slate-400 border border-slate-200 focus:border-primary focus:ring-1 focus:ring-primary/20 rounded-lg pr-7 pl-6 py-1.5 text-xs font-medium focus:outline-none transition-all shadow-2xs">
                    <button type="button"
                            id="header-global-search-clear"
                            data-global-search-clear
                            class="hidden w-4 h-4 rounded-full text-slate-400 hover:text-slate-700 items-center justify-center text-[10px] cursor-pointer transition absolute left-1.5 top-1/2 -translate-y-1/2"
                            title="مسح البحث">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                
                <div id="header-global-search-dropdown"
                     data-global-search-dropdown
                     class="hidden fixed top-24 right-3 sm:right-64 w-80 max-w-[calc(100vw-2rem)] bg-white border border-slate-200 rounded-xl shadow-2xl z-[9980] overflow-hidden flex-col max-h-[72vh]">
                    <div class="overflow-y-auto p-2.5 space-y-2.5 text-xs divide-y divide-slate-100 max-h-[64vh]" data-global-search-results></div>
                    <div class="bg-slate-50 border-t border-slate-200 px-3 py-1.5 flex items-center justify-between text-[10px] text-slate-500 shrink-0 select-none">
                        <span>التنقل ↑↓ والفتح بـ <kbd class="px-1 bg-white border border-slate-300 rounded font-mono text-[9px]">Enter</kbd></span>
                        <span>إغلاق <kbd class="px-1 bg-white border border-slate-300 rounded font-mono text-[9px]">Esc</kbd></span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php echo $__env->make('layouts.partials._sidebar_nav', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <!-- أسفل القائمة الجانبية: صف أيقونات مدمج (الملف الشخصي + التنبيهات + الأمان + تسجيل الخروج) -->
        <div class="border-t border-gray-200 px-2 py-2 shrink-0 bg-slate-50/70">
            <div id="sidebar-bottom-actions" class="flex items-center justify-around gap-1.5">
                <a href="<?php echo e($profileLink); ?>"
                   class="relative w-8 h-8 rounded-full border border-slate-200 bg-white hover:border-gold hover:bg-gold/10 text-primary flex items-center justify-center transition shrink-0 <?php echo e($isOwnProfileRoute ? 'border-gold bg-gold/10 ring-1 ring-gold/40' : ''); ?>"
                   title="الملف الشخصي: <?php echo e($userDisplayName); ?> (<?php echo e($footerRoleDisplay); ?>)"
                   aria-label="الملف الشخصي">
                    <i class="fa-solid fa-user text-xs"></i>
                    <span class="absolute bottom-0 left-0 w-2 h-2 bg-emerald-500 border border-white rounded-full"></span>
                </a>

                <?php if(!$isSelf): ?>
                    <?php if (isset($component)) { $__componentOriginalbf149edcecf83f76160db38a04725d48 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalbf149edcecf83f76160db38a04725d48 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.header-alerts','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('header-alerts'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalbf149edcecf83f76160db38a04725d48)): ?>
<?php $attributes = $__attributesOriginalbf149edcecf83f76160db38a04725d48; ?>
<?php unset($__attributesOriginalbf149edcecf83f76160db38a04725d48); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalbf149edcecf83f76160db38a04725d48)): ?>
<?php $component = $__componentOriginalbf149edcecf83f76160db38a04725d48; ?>
<?php unset($__componentOriginalbf149edcecf83f76160db38a04725d48); ?>
<?php endif; ?>
                <?php endif; ?>

                <a href="<?php echo e(route('account.show')); ?>"
                   class="w-8 h-8 rounded-full border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 hover:text-primary flex items-center justify-center transition shrink-0 <?php echo e(request()->routeIs('account.*') ? 'border-primary text-primary bg-primary/5' : ''); ?>"
                   title="إعدادات الحساب والأمان"
                   aria-label="إعدادات الحساب والأمان">
                    <i class="fa-solid fa-shield-halved text-xs"></i>
                </a>

                <form method="POST" action="<?php echo e(route('logout')); ?>" class="inline-flex shrink-0">
                    <?php echo csrf_field(); ?>
                    <button type="submit"
                            class="w-8 h-8 rounded-full border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-slate-600 hover:text-rose-600 flex items-center justify-center transition cursor-pointer"
                            title="تسجيل الخروج"
                            aria-label="تسجيل الخروج">
                        <i class="fa-solid fa-right-from-bracket text-xs"></i>
                    </button>
                </form>
            </div>
        </div>

    </aside>

    <!-- ========================================================================= -->
    <!-- 2. منطقة العمل الرئيسية والمحتوى (Main Content Area)                          -->
    <!-- ========================================================================= -->
    <div class="flex-1 flex flex-col min-w-0 h-full overflow-hidden bg-white relative">

        
        <header id="mobile-top-header" class="lg:hidden h-12 bg-white border-b border-slate-200 px-3 flex items-center justify-between shrink-0 z-30 select-none shadow-2xs">
            <a href="<?php echo e($homeRoute); ?>" class="flex items-center gap-2 min-w-0" title="<?php echo e($isSelf ? 'ملفي الشخصي' : 'الرئيسية'); ?>">
                <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-7 h-7 rounded-full border border-gold/70 bg-white p-0.5 shrink-0','fallbackSize' => 'text-xs text-primary']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-7 h-7 rounded-full border border-gold/70 bg-white p-0.5 shrink-0','fallbackSize' => 'text-xs text-primary']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $attributes = $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $component = $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
                <div class="flex flex-col leading-tight min-w-0">
                    <span class="font-black text-xs text-gray-900 flex items-center gap-1">
                        <span>جامعة إب</span>
                        <span class="text-[8px] bg-primary/10 text-primary px-1 py-0.2 rounded font-bold">UAS</span>
                    </span>
                    <span class="text-[9px] text-slate-500 font-medium truncate">نظام الأرشفة والكادر</span>
                </div>
            </a>

            <div class="flex items-center gap-1.5 shrink-0">
                <?php if(!$isSelf): ?>
                    <button type="button"
                            onclick="openMobileSidebar(); setTimeout(() => document.getElementById('global-search-input')?.focus(), 250);"
                            class="w-8 h-8 rounded-lg text-slate-500 hover:text-primary hover:bg-slate-100 flex items-center justify-center transition"
                            title="بحث"
                            aria-label="بحث">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </button>
                    <button type="button"
                            id="mobile-alerts-toggle"
                            onclick="toggleMobileAlerts()"
                            class="relative w-8 h-8 rounded-full border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 hover:text-primary flex items-center justify-center transition cursor-pointer"
                            title="التنبيهات"
                            aria-label="التنبيهات">
                        <i class="fa-regular fa-bell text-sm"></i>
                        <span id="mobile-alerts-badge"
                              class="hidden absolute -top-1 -left-1 min-w-[17px] h-4 px-1 rounded-full bg-rose-600 text-white font-mono text-[10px] font-black flex items-center justify-center shadow-xs"></span>
                    </button>
                <?php endif; ?>

                <a href="<?php echo e($profileLink); ?>" 
                   class="w-8 h-8 rounded-full bg-slate-50 border border-slate-200 text-slate-600 hover:text-primary flex items-center justify-center transition text-xs" 
                   title="الملف الشخصي: <?php echo e($userDisplayName); ?>"
                   aria-label="الملف الشخصي">
                    <i class="fa-solid fa-user text-xs"></i>
                </a>

                <button type="button"
                        id="mobile-menu-toggle"
                        onclick="openMobileSidebar()"
                        class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 flex items-center justify-center cursor-pointer transition focus:outline-none"
                        aria-label="فتح القائمة الرئيسية"
                        title="القائمة">
                    <i class="fa-solid fa-bars text-sm"></i>
                </button>
            </div>
        </header>

        <?php echo $__env->make('layouts.partials._subnav_header', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <!-- مساحة العمل الرئيسية (تحتفظ بكامل تصاميم وجداول ونماذج النظام الأصلية بدون أي مساس أو تغيير في الألوان) -->
        <main id="system-main-container" class="flex-1 overflow-y-auto no-scrollbar p-2 sm:p-3 flex flex-col bg-white w-full max-w-full overflow-x-hidden min-h-0" style="-webkit-overflow-scrolling: touch;">
            <?php if (isset($component)) { $__componentOriginal5b09c79149dfb771c232996af5f9dae4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal5b09c79149dfb771c232996af5f9dae4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.flash-messages','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('flash-messages'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal5b09c79149dfb771c232996af5f9dae4)): ?>
<?php $attributes = $__attributesOriginal5b09c79149dfb771c232996af5f9dae4; ?>
<?php unset($__attributesOriginal5b09c79149dfb771c232996af5f9dae4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal5b09c79149dfb771c232996af5f9dae4)): ?>
<?php $component = $__componentOriginal5b09c79149dfb771c232996af5f9dae4; ?>
<?php unset($__componentOriginal5b09c79149dfb771c232996af5f9dae4); ?>
<?php endif; ?>
            <?php echo $__env->yieldContent('content'); ?>
        </main>

        <footer id="system-role-footer"
                class="shrink-0 bg-white border-t border-slate-200 px-3 sm:px-5 py-0.5 flex items-center justify-between text-[11px] leading-tight text-slate-600 print:hidden select-none">
            <div class="text-slate-400 text-[10px]">جامعة إب &copy; نظام إدارة وأرشفة الكادر</div>
            <span class="inline-flex items-center gap-1.5 font-semibold text-slate-800">
                <i class="fa-solid fa-user-shield text-[10px] text-primary"></i>
                <span><?php echo e($footerRoleDisplay); ?></span>
            </span>
        </footer>

    </div>

    <!-- سكريبتات إدارة القائمة الجانبية (الطي / التوسيع / الذاكرة / الأكورديون) -->
    <script>
        function toggleSidebarSubmenu(menuKey) {
            const submenu = document.getElementById('submenu-' + menuKey);
            const parentGroup = document.querySelector('[data-menu="' + menuKey + '"]');
            const chevron = parentGroup ? parentGroup.querySelector('.sidebar-chevron') : null;
            if (!submenu) return;
            const isOpen = submenu.classList.contains('open');
            submenu.classList.toggle('open', !isOpen);
            if (parentGroup) {
                parentGroup.classList.toggle('is-submenu-open', !isOpen);
            }
            if (chevron) {
                chevron.classList.toggle('-rotate-90', !isOpen);
            }
        }

        function toggleSystemSidebar() {
            const isCollapsed = document.body.classList.toggle('sidebar-is-collapsed');
            const expandBtn = document.getElementById('desktop-expand-sidebar-btn');
            if (expandBtn) {
                if (isCollapsed) {
                    expandBtn.classList.remove('lg:hidden');
                    expandBtn.classList.add('lg:flex');
                } else {
                    expandBtn.classList.add('lg:hidden');
                    expandBtn.classList.remove('lg:flex');
                }
            }
            try {
                localStorage.setItem('uas_sidebar_collapsed', isCollapsed ? 'true' : 'false');
            } catch (e) {}
        }

        function openMobileSidebar() {
            document.body.classList.remove('sidebar-is-collapsed');
            const sidebar = document.getElementById('system-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            if (sidebar) sidebar.classList.remove('max-lg:translate-x-full');
            if (backdrop) backdrop.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeMobileSidebar() {
            const sidebar = document.getElementById('system-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            if (sidebar) sidebar.classList.add('max-lg:translate-x-full');
            if (backdrop) backdrop.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function handleSidebarToggleClick() {
            if (window.innerWidth < 1024) {
                closeMobileSidebar();
            } else {
                toggleSystemSidebar();
            }
        }

        function syncMobileAlertsBadge() {
            const desktopBadge = document.getElementById('header-alerts-badge');
            const mobileBadge = document.getElementById('mobile-alerts-badge');
            if (!desktopBadge || !mobileBadge) return;
            mobileBadge.textContent = desktopBadge.textContent.trim();
            mobileBadge.classList.toggle('hidden', desktopBadge.classList.contains('hidden'));
        }

        function toggleMobileAlerts() {
            const panel = document.getElementById('header-alerts-popover');
            if (!panel) return;
            if (!panel.dataset.originParent) {
                panel.dataset.originParent = 'header-alerts-wrapper';
            }
            if (panel.parentElement !== document.body) {
                document.body.appendChild(panel);
            }
            panel.classList.remove('bottom-14', 'sm:bottom-full', 'sm:absolute');
            panel.classList.add('fixed', 'top-13', 'bottom-auto', 'inset-x-2', 'z-[90]');
            panel.classList.toggle('hidden');
        }

        function restoreDesktopAlertsPopover() {
            const panel = document.getElementById('header-alerts-popover');
            const wrapper = document.getElementById('header-alerts-wrapper');
            if (!panel || !wrapper) return;
            if (panel.parentElement !== wrapper) {
                wrapper.appendChild(panel);
                panel.classList.remove('top-13', 'bottom-auto', 'z-[90]');
                panel.classList.add('bottom-14', 'sm:bottom-full', 'sm:absolute');
            }
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && window.innerWidth < 1024) {
                closeMobileSidebar();
            }
        });

        function syncSidebarStateForViewport() {
            try {
                const expandBtn = document.getElementById('desktop-expand-sidebar-btn');
                if (window.innerWidth >= 1024) {
                    closeMobileSidebar();
                    restoreDesktopAlertsPopover();
                    const isCollapsed = localStorage.getItem('uas_sidebar_collapsed') === 'true';
                    document.body.classList.toggle('sidebar-is-collapsed', isCollapsed);
                    if (expandBtn) {
                        expandBtn.classList.toggle('lg:hidden', !isCollapsed);
                        expandBtn.classList.toggle('lg:flex', isCollapsed);
                    }
                } else {
                    document.body.classList.remove('sidebar-is-collapsed');
                }
            } catch (e) {}
        }

        // استعادة حالة طي القائمة ومزامنة شارة التنبيهات عند التحميل وتغيير حجم الشاشة
        syncSidebarStateForViewport();
        syncMobileAlertsBadge();
        const _desktopAlertBadge = document.getElementById('header-alerts-badge');
        if (_desktopAlertBadge && typeof MutationObserver !== 'undefined') {
            new MutationObserver(syncMobileAlertsBadge).observe(_desktopAlertBadge, { childList: true, attributes: true, attributeFilter: ['class'] });
        }
        window.addEventListener('resize', syncSidebarStateForViewport);
    </script>

    <!-- نافذة الإضافة السريعة للتصنيفات والقوائم المنسدلة (Quick Add Modal) -->
    <script>
        window.openQuickAdd = function(entityType, targetSelectId, labelText, titleText, parentId = null) {
            const modal = document.getElementById('globalQuickAddModal');
            if (!modal) return;
            document.getElementById('quickAddType').value = entityType || '';
            document.getElementById('quickAddTargetSelectId').value = targetSelectId || '';
            document.getElementById('quickAddParentId').value = parentId || '';
            document.getElementById('quickAddLabel').innerText = labelText || 'الاسم الجديد:';
            document.getElementById('quickAddTitle').innerHTML = `<i class="fa-solid fa-plus-circle text-gold"></i> ${titleText || 'إضافة جديدة'}`;
            const input = document.getElementById('quickAddInput');
            input.value = '';
            const errBox = document.getElementById('quickAddError');
            if (errBox) errBox.classList.add('hidden');

            modal.classList.remove('hidden');
            modal.style.display = 'flex';
            setTimeout(() => input.focus(), 100);
        };

        window.closeQuickAdd = function() {
            const modal = document.getElementById('globalQuickAddModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.style.display = 'none';
            }
            const targetSelectId = document.getElementById('quickAddTargetSelectId')?.value;
            if (targetSelectId) {
                const targetSelect = document.getElementById(targetSelectId);
                if (targetSelect && targetSelect.value === '__add_new__') {
                    targetSelect.value = targetSelect.dataset.previousValue || '';
                }
            }
        };

        window.submitQuickAdd = function(e) {
            e.preventDefault();
            const type = document.getElementById('quickAddType').value;
            const targetSelectId = document.getElementById('quickAddTargetSelectId').value;
            let parentId = document.getElementById('quickAddParentId').value;
            const name = document.getElementById('quickAddInput').value.trim();
            const btn = document.getElementById('quickAddSubmitBtn');
            const errBox = document.getElementById('quickAddError');

            if (!name) return;

            if (type === 'department' && !parentId) {
                const parentSelect = document.getElementById('desktop_faculty_select') || document.getElementById('faculty_select') || document.getElementById('college_id') || document.getElementById('parent_unit_id');
                if (parentSelect && parentSelect.value && parentSelect.value !== '__add_new__') {
                    parentId = parentSelect.value;
                }
            }

            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> جاري الحفظ...';
            if (errBox) errBox.classList.add('hidden');

            let url = '';
            let payload = {};

            if (type === 'faculty') {
                url = '<?php echo e(route("quick.add.unit")); ?>';
                payload = { unit_name_ar: name, unit_type: 'faculty' };
            } else if (type === 'department') {
                url = '<?php echo e(route("quick.add.unit")); ?>';
                payload = { unit_name_ar: name, unit_type: 'department', parent_unit_id: parentId || null };
            } else if (type === 'rank') {
                url = '<?php echo e(route("quick.add.rank")); ?>';
                payload = { rank_name_ar: name };
            } else if (type === 'grade') {
                url = '<?php echo e(route("quick.add.grade")); ?>';
                payload = { grade_name_ar: name };
            } else if (type === 'status') {
                url = '<?php echo e(route("quick.add.status")); ?>';
                payload = { status_name_ar: name };
            } else if (type === 'job_position') {
                url = '<?php echo e(route("quick.add.jobposition")); ?>';
                payload = { position_name_ar: name };
            } else if (type === 'payroll_status') {
                url = '<?php echo e(route("quick.add.payrollstatus")); ?>';
                payload = { status_name_ar: name };
            } else if (type === 'doc_type') {
                url = '<?php echo e(route("quick.add.doctype")); ?>';
                payload = { type_name_ar: name };
            } else if (type === 'qual_level') {
                url = '<?php echo e(route("quick.add.quallevel")); ?>';
                payload = { level_name_ar: name };
            } else if (type === 'specialization') {
                url = '<?php echo e(route("quick.add.specialization")); ?>';
                payload = { specialization_name_ar: name };
            } else if (type === 'job_title') {
                url = '<?php echo e(route("quick.add.jobtitle")); ?>';
                payload = { title_name_ar: name };
            } else if (type === 'university') {
                url = '<?php echo e(route("quick.add.university")); ?>';
                payload = { university_name_ar: name };
            } else if (type === 'decision_type') {
                url = '<?php echo e(route("quick.add.decisiontype")); ?>';
                payload = { type_name_ar: name };
            }

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-check"></i> حفظ وإدراج';
                if (data.success) {
                    const select = document.getElementById(targetSelectId);
                    if (select) {
                        const opt = document.createElement('option');
                        opt.value = data.id;
                        opt.text = data.name;
                        opt.selected = true;
                        if (type === 'department' && parentId) {
                            opt.setAttribute('data-parent', parentId);
                        }
                        const addNewOpt = select.querySelector('option[value="__add_new__"]');
                        if (addNewOpt) {
                            select.insertBefore(opt, addNewOpt);
                        } else {
                            select.appendChild(opt);
                        }
                        select.dataset.previousValue = data.id;
                        select.dispatchEvent(new Event('change'));
                    }
                    closeQuickAdd();
                } else {
                    if (errBox) {
                        errBox.innerText = data.message || 'حدث خطأ أثناء الحفظ.';
                        errBox.classList.remove('hidden');
                    }
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-check"></i> حفظ وإدراج';
                if (errBox) {
                    errBox.innerText = 'فشل الاتصال: ' + err.message;
                    errBox.classList.remove('hidden');
                }
            });
        };
    </script>

    <?php if(!$isSelf && ($isAdmin || in_array('master_data.create', $perms))): ?>
    <!-- نافذة الإضافة السريعة للتصنيفات والقوائم المنسدلة (Quick Add Modal) - متاحة حصرياً لمدراء النظام والتهيئة -->
    <div id="globalQuickAddModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center p-3 select-none" style="display: none; z-index: 99999;">
        <div class="bg-white border border-primary w-full max-w-sm rounded-lg shadow-2xl overflow-hidden">
            <div class="bg-primary text-white px-3.5 py-2 flex items-center justify-between">
                <span id="quickAddTitle" class="font-bold text-xs flex items-center gap-1.5">
                    <i class="fa-solid fa-plus text-xs"></i> إضافة تصنيف جديد
                </span>
                <button type="button" onclick="closeQuickAdd()" class="text-white hover:text-slate-200 font-bold text-base cursor-pointer">&times;</button>
            </div>
            <form id="quickAddForm" onsubmit="submitQuickAdd(event)" class="p-3 text-xs space-y-2">
                <input type="hidden" id="quickAddType">
                <input type="hidden" id="quickAddTargetSelectId">
                <input type="hidden" id="quickAddParentId">
                
                <div>
                    <label id="quickAddLabel" class="block font-bold mb-1 text-slate-700">اسم العنصر الجديد:</label>
                    <input type="text" id="quickAddInput" required class="w-full border border-slate-300 p-1.5 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs font-bold rounded" placeholder="اكتب الاسم هنا...">
                </div>

                <div id="quickAddError" class="hidden text-rose-700 bg-rose-50 border border-rose-200 p-1.5 rounded text-[11px]"></div>

                <div class="flex justify-end gap-1.5 pt-2 border-t border-slate-200">
                    <button type="button" onclick="closeQuickAdd()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                    <button type="submit" id="quickAddSubmitBtn" class="bg-primary hover:bg-primary-dark text-white px-4 py-1 rounded text-xs font-bold flex items-center gap-1 cursor-pointer">
                        <i class="fa-solid fa-check"></i> حفظ وإدراج
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- نظام حماية استقرار الواجهات ومنع التكبير/التصغير العام للصفحة ككل -->
    <script>
        (function() {
            window.addEventListener('wheel', function(e) {
                if (e.ctrlKey) {
                    const targetEl = e.target instanceof Element ? e.target : null;
                    const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                    if (!localZoomArea) {
                        e.preventDefault();
                    }
                }
            }, { passive: false });

            window.addEventListener('keydown', function(e) {
                if (e.ctrlKey || e.metaKey) {
                    const key = e.key;
                    if (key === '+' || key === '-' || key === '=' || key === '_' || key === '0' || e.code === 'NumpadAdd' || e.code === 'NumpadSubtract') {
                        e.preventDefault();
                        if (document.getElementById('report-preview-container')) {
                            if (typeof window.zoomStep === 'function') {
                                if (key === '+' || key === '=' || e.code === 'NumpadAdd') {
                                    window.zoomStep(0.05);
                                } else if (key === '-' || key === '_' || e.code === 'NumpadSubtract') {
                                    window.zoomStep(-0.05);
                                }
                            }
                            if (key === '0' && typeof window.setZoom === 'function') {
                                window.setZoom(0.90);
                            }
                        }
                    }
                }
            }, { passive: false });

            window.addEventListener('pageshow', function() {
                const bar = document.getElementById('system-top-progress');
                if (bar) {
                    bar.style.opacity = '0';
                    bar.style.width = '0%';
                }
            });

            const pjaxLoadedScripts = window.__pjaxLoadedScripts || new Set(
                Array.from(document.querySelectorAll('script[src]')).map(s => s.src)
            );
            window.__pjaxLoadedScripts = pjaxLoadedScripts;
            let pjaxAbort = null;
            const pjaxPrefetchCache = new Map();
            const pjaxInflight = new Map();
            const PJAX_PREFETCH_TTL_MS = 4000;

            function isPjaxEligibleLink(link) {
                if (!link || link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-pjax') || link.hasAttribute('data-doc-viewer')) return false;
                const url = link.href;
                if (!url || url.startsWith('#') || !url.startsWith(window.location.origin)) return false;
                if (url.includes('/export') || url.includes('/download') || url.includes('/preview') || url.includes('/logout') || url.includes('format=') || url.includes('refresh=')) return false;
                return true;
            }

            function fetchPjaxPayload(url, signal) {
                const cached = pjaxPrefetchCache.get(url);
                if (cached && (Date.now() - cached.ts) < PJAX_PREFETCH_TTL_MS) {
                    pjaxPrefetchCache.delete(url);
                    return Promise.resolve(cached);
                }
                const inflight = pjaxInflight.get(url);
                if (inflight) {
                    pjaxInflight.delete(url);
                    return inflight;
                }
                return fetch(url, {
                    headers: { 'X-Pjax-Partial': '1' },
                    signal,
                }).then(async (res) => {
                    if (!res.ok || (res.redirected && res.url.includes('/login'))) {
                        return { redirect: res.url || url };
                    }
                    const contentType = res.headers.get('content-type') || '';
                    if (!contentType.includes('text/html')) {
                        return { redirect: url };
                    }
                    return { html: await res.text(), finalUrl: res.url || url, ts: Date.now() };
                });
            }

            function prefetchPjaxUrl(url) {
                if (!url || url === window.location.href) return;
                const cached = pjaxPrefetchCache.get(url);
                if (cached && (Date.now() - cached.ts) < PJAX_PREFETCH_TTL_MS) return;
                if (pjaxInflight.has(url) || pjaxInflight.size >= 1) return;

                const promise = fetch(url, { headers: { 'X-Pjax-Partial': '1' } })
                    .then(async (res) => {
                        if (!res.ok || (res.redirected && res.url.includes('/login'))) return null;
                        const contentType = res.headers.get('content-type') || '';
                        if (!contentType.includes('text/html')) return null;
                        const payload = { html: await res.text(), finalUrl: res.url || url, ts: Date.now() };
                        if (pjaxPrefetchCache.size >= 8) {
                            const oldestKey = pjaxPrefetchCache.keys().next().value;
                            if (oldestKey) pjaxPrefetchCache.delete(oldestKey);
                        }
                        pjaxPrefetchCache.set(url, payload);
                        return payload;
                    })
                    .catch(() => null)
                    .finally(() => { pjaxInflight.delete(url); });

                pjaxInflight.set(url, promise);
            }

            async function executePjaxScripts(containers) {
                const scripts = [];
                containers.forEach(container => {
                    if (!container) return;
                    container.querySelectorAll('script').forEach(s => scripts.push(s));
                });

                for (const oldScript of scripts) {
                    if (oldScript.src) {
                        if (pjaxLoadedScripts.has(oldScript.src)) continue;
                        await new Promise((resolve) => {
                            const s = document.createElement('script');
                            s.src = oldScript.src;
                            s.onload = () => { pjaxLoadedScripts.add(oldScript.src); resolve(); };
                            s.onerror = () => resolve();
                            document.body.appendChild(s);
                        });
                    } else if (oldScript.textContent && oldScript.textContent.trim() !== '') {
                        try {
                            const s = document.createElement('script');
                            s.textContent = oldScript.textContent;
                            oldScript.parentNode.replaceChild(s, oldScript);
                        } catch (scriptErr) {
                            console.warn('PJAX inline script warning:', scriptErr);
                        }
                    }
                }
            }

            async function pjaxNavigate(url, pushHistory = true) {
                const bar = document.getElementById('system-top-progress');
                const activeMain = document.getElementById('system-main-container');
                if (pjaxAbort) pjaxAbort.abort();
                pjaxAbort = new AbortController();

                if (activeMain) {
                    activeMain.classList.add('transition-opacity', 'duration-150', 'opacity-60', 'pointer-events-none');
                }
                if (bar) {
                    bar.style.opacity = '1';
                    bar.style.width = '65%';
                }

                try {
                    const payload = await fetchPjaxPayload(url, pjaxAbort.signal);
                    if (!payload || payload.redirect) {
                        window.location.href = (payload && payload.redirect) || url;
                        return;
                    }

                    const doc = new DOMParser().parseFromString(payload.html, 'text/html');
                    const nextMain = doc.getElementById('system-main-container');
                    const currMain = document.getElementById('system-main-container');
                    if (!nextMain || !currMain) {
                        window.location.href = url;
                        return;
                    }

                    currMain.replaceWith(nextMain);

                    const nextHeaderTitle = doc.getElementById('header-page-title');
                    const currHeaderTitle = document.getElementById('header-page-title');
                    if (nextHeaderTitle && currHeaderTitle) {
                        currHeaderTitle.replaceWith(nextHeaderTitle);
                    }

                    const nextSidebarNav = doc.getElementById('system-sidebar-nav');
                    const currSidebarNav = document.getElementById('system-sidebar-nav');
                    if (nextSidebarNav && currSidebarNav) {
                        currSidebarNav.replaceWith(nextSidebarNav);
                    }

                    const nextSubnavHeader = doc.getElementById('system-subnav-header');
                    const currSubnavHeader = document.getElementById('system-subnav-header');
                    if (nextSubnavHeader && currSubnavHeader) {
                        currSubnavHeader.replaceWith(nextSubnavHeader);
                    }

                    const nextScriptsWrap = doc.getElementById('pjax-page-scripts');
                    const currScriptsWrap = document.getElementById('pjax-page-scripts');
                    if (nextScriptsWrap && currScriptsWrap) {
                        currScriptsWrap.replaceWith(nextScriptsWrap);
                    }

                    const finalUrl = payload.finalUrl || url;
                    if (doc.title) document.title = doc.title;
                    if (pushHistory) {
                        window.history.pushState({ pjax: true, url: finalUrl }, '', finalUrl);
                    }

                    if (typeof closeMobileSidebar === 'function') {
                        closeMobileSidebar();
                    }

                    await executePjaxScripts([
                        document.getElementById('system-main-container'),
                        document.getElementById('pjax-page-scripts'),
                    ]);

                    document.getElementById('system-main-container')?.scrollTo({ top: 0 });
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                    window.location.href = url;
                    return;
                } finally {
                    const currentMain = document.getElementById('system-main-container');
                    if (currentMain) {
                        currentMain.classList.remove('opacity-60', 'pointer-events-none');
                    }
                    if (bar) {
                        bar.style.width = '100%';
                        setTimeout(() => {
                            bar.style.opacity = '0';
                            bar.style.width = '0%';
                        }, 150);
                    }
                }
            }

            window.pjaxNavigate = pjaxNavigate;

            window.addEventListener('popstate', function() {
                pjaxPrefetchCache.clear();
                pjaxNavigate(window.location.href, false);
            });

            let hoverPrefetchTimer = null;
            document.addEventListener('pointerover', function(e) {
                if (e.pointerType !== 'mouse') return;
                const targetEl = e.target instanceof Element ? e.target : null;
                const link = targetEl ? targetEl.closest('#system-sidebar a[href], #system-main-container a[data-report-tab]') : null;
                if (!isPjaxEligibleLink(link)) return;
                clearTimeout(hoverPrefetchTimer);
                hoverPrefetchTimer = setTimeout(() => prefetchPjaxUrl(link.href), 55);
            });

            document.addEventListener('pointerdown', function(e) {
                const targetEl = e.target instanceof Element ? e.target : null;
                const link = targetEl ? targetEl.closest('#system-sidebar a[href], #system-main-container a[href]') : null;
                if (!isPjaxEligibleLink(link)) return;
                prefetchPjaxUrl(link.href);
            });

            document.addEventListener('click', function(e) {
                if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
                const targetEl = e.target instanceof Element ? e.target : null;
                if (!targetEl) return;
                const link = targetEl.closest('#system-sidebar a[href], #system-subnav-header a[href], #system-main-container a[href]');
                if (!isPjaxEligibleLink(link)) return;
                const url = link.href;
                if (url === window.location.href) {
                    e.preventDefault();
                    return;
                }

                e.preventDefault();
                pjaxNavigate(url, true);
            });

            document.addEventListener('submit', function(e) {
                pjaxPrefetchCache.clear();
                if (e.defaultPrevented) return;
                const form = e.target;
                if (!(form instanceof HTMLFormElement)) return;
                if (!form.closest('#system-main-container, #system-subnav-header')) return;
                if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return;
                if (form.hasAttribute('data-no-pjax') || form.target === '_blank') return;

                let actionUrl;
                try {
                    actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
                } catch {
                    return;
                }
                if (actionUrl.origin !== window.location.origin) return;
                if (actionUrl.pathname.includes('/export') || actionUrl.pathname.includes('/download') || actionUrl.pathname.includes('/preview')) return;

                const params = new URLSearchParams(new FormData(form));
                if (params.has('export') || params.has('format')) return;

                e.preventDefault();
                actionUrl.search = params.toString();
                pjaxNavigate(actionUrl.toString(), true);
            });

            document.addEventListener('touchstart', function(e) {
                if (e.touches.length > 1) {
                    const targetEl = e.target instanceof Element ? e.target : null;
                    const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                    if (!localZoomArea) e.preventDefault();
                }
            }, { passive: false });

            document.addEventListener('touchmove', function(e) {
                if (e.touches.length > 1) {
                    const targetEl = e.target instanceof Element ? e.target : null;
                    const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                    if (!localZoomArea) e.preventDefault();
                }
            }, { passive: false });
        })();
    </script>

    <?php if(session()->has('logged_user_id')): ?>
        <?php if (isset($component)) { $__componentOriginal4654d17f3af20b8a4d640875a2cdadbb = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal4654d17f3af20b8a4d640875a2cdadbb = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.document-viewer-modal','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('document-viewer-modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal4654d17f3af20b8a4d640875a2cdadbb)): ?>
<?php $attributes = $__attributesOriginal4654d17f3af20b8a4d640875a2cdadbb; ?>
<?php unset($__attributesOriginal4654d17f3af20b8a4d640875a2cdadbb); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal4654d17f3af20b8a4d640875a2cdadbb)): ?>
<?php $component = $__componentOriginal4654d17f3af20b8a4d640875a2cdadbb; ?>
<?php unset($__componentOriginal4654d17f3af20b8a4d640875a2cdadbb); ?>
<?php endif; ?>
    <?php endif; ?>

    <div id="pjax-page-scripts">
        <?php echo $__env->yieldContent('scripts'); ?>
        <?php echo $__env->yieldPushContent('scripts'); ?>
    </div>
</body>
</html>
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/layouts/app.blade.php ENDPATH**/ ?>