<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full overflow-x-hidden">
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
            html { font-size: 17px; }
        }
        @media (min-width: 1440px) {
            html { font-size: 18px; }
        }

        body { 
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif; 
            user-select: auto;
            line-height: 1.45;
            font-feature-settings: "locl" 0, "numr" 0, "tnum" 1;
            font-variant-numeric: tabular-nums lining-nums;
        }

        /* توحيد أسلوب الأرقام في الجداول ليكون متطابقاً دون تباين في جميع المتصفحات */
        .font-mono, td.font-mono, th.font-mono, table td, table th {
            font-variant-numeric: tabular-nums lining-nums;
            font-feature-settings: "tnum" 1, "locl" 0, "numr" 0;
        }

        /* السماح بالزوم التفاعلي للأجزاء المخصصة فقط (مثل بيان الحالة وعارض الوثائق) */
        #report-preview-container, .allow-zoom, [data-allow-zoom] {
            touch-action: pinch-zoom pan-x pan-y;
        }
        /* توحيد خط حقول الإدخال مع احترام زوايا Tailwind المحددة */
        input:not([type="checkbox"]):not([type="radio"]), select, textarea {
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
        }
        /* إخفاء شريط التمرير بصرياً في جميع المتصفحات مع إبقاء التمرير العمودي والأفقي فعّالاً */
        * {
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        *::-webkit-scrollbar {
            display: none;
            width: 0;
            height: 0;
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
            header, footer, .print\:hidden, #globalQuickAddModal { display: none !important; }
            main { padding: 0 !important; margin: 0 !important; background: transparent !important; overflow: visible !important; height: auto !important; }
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
<body class="bg-[#f4f6f8] text-dark min-h-screen lg:h-full flex flex-col overflow-y-auto lg:overflow-hidden overflow-x-hidden w-full max-w-full text-sm leading-normal">

    <!-- شريط تقدم التحميل المتدرج العلوي فائق الخفة والسرعة (Progressive Navigation Top Bar) -->
    <div id="system-top-progress" class="fixed top-0 left-0 right-0 h-[2.5px] z-[99999] pointer-events-none transition-all duration-200 opacity-0" style="background: linear-gradient(90deg, #c69a47, #0a6168, #10b981, #c69a47); width: 0%;"></div>

    <!-- 1. شريط الترويسة على طراز الجزيرة - خلفية بيضاء، RTL، شعار يمين، روابط وسط، مستخدم يسار -->
    <header class="bg-white border-b border-gray-200 select-none shrink-0 z-50 shadow-sm sticky top-0" id="main-header">

        <?php
            $isSelf = session('logged_scope_level') === 'self' || session('logged_role_code') === 'EMPLOYEE_SELF';
            $isAdmin = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
            $perms = session('logged_permissions', []);
            $loggedEmpId = session('logged_employee_id');
        ?>

        <div class="flex items-center justify-between px-3 sm:px-4 lg:px-5 h-[52px] lg:h-[60px] gap-2 sm:gap-3">

            
            <div class="flex items-center gap-2 lg:gap-2.5 shrink-0">
                
                <button id="mobile-menu-toggle"
                        type="button"
                        aria-expanded="false"
                        aria-controls="mobile-nav-menu"
                        class="lg:hidden flex flex-col justify-center items-center w-8 h-8 gap-1 rounded hover:bg-slate-100 group focus:outline-none cursor-pointer"
                        aria-label="القائمة">
                    <span class="block w-4 h-[2px] bg-gray-700 rounded transition-all group-hover:bg-primary"></span>
                    <span class="block w-4 h-[2px] bg-gray-700 rounded transition-all group-hover:bg-primary"></span>
                    <span class="block w-4 h-[2px] bg-gray-700 rounded transition-all group-hover:bg-primary"></span>
                </button>

                <a href="<?php echo e(route('dashboard')); ?>" class="flex items-center gap-2 shrink-0 group" title="الرئيسية">
                    <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-8 h-8 lg:w-9 lg:h-9 rounded-full border border-gold/70 bg-white p-0.5 shrink-0','fallbackSize' => 'text-xs text-primary']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-8 h-8 lg:w-9 lg:h-9 rounded-full border border-gold/70 bg-white p-0.5 shrink-0','fallbackSize' => 'text-xs text-primary']); ?>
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
                    <span class="font-black text-[13px] lg:text-base text-gray-900 hidden sm:inline">جامعة إب</span>
                </a>
            </div>

            
            <nav class="hidden lg:flex items-center gap-1 lg:gap-1.5 font-semibold text-sm text-gray-700 flex-1 min-w-0 justify-center overflow-x-auto no-scrollbar" id="desktop-header-nav">

                <?php if($isSelf): ?>
                    
                    <a href="<?php echo e(route('dashboard')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('dashboard') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الرئيسية
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('dashboard') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php if($loggedEmpId): ?>
                    <a href="<?php echo e(route('employees.show', $loggedEmpId)); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('employees.show') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        ملفي الشخصي
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('employees.show') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>
                    <a href="<?php echo e(route('decisions.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('decisions.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        القرارات
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('decisions.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <a href="<?php echo e(route('archive.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('archive.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الأرشيف
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('archive.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php if(in_array('change_requests.view', $perms) || in_array('change_requests.create', $perms)): ?>
                    <a href="<?php echo e(route('change_requests.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('change_requests.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الاعتمادات
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('change_requests.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>
                <?php else: ?>
                    
                    <a href="<?php echo e(route('dashboard')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('dashboard') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الرئيسية
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('dashboard') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>

                    <?php if($isAdmin || in_array('employees.view', $perms)): ?>
                    <a href="<?php echo e(route('employees.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('employees.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الكادر
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('employees.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>

                    <?php if($isAdmin || in_array('decisions.view', $perms)): ?>
                    <a href="<?php echo e(route('decisions.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('decisions.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        القرارات
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('decisions.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>

                    <?php if($isAdmin || in_array('reports.view', $perms)): ?>
                    <a href="<?php echo e(route('reports.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('reports.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        التقارير
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('reports.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>

                    <?php if($isAdmin || in_array('archive.view', $perms)): ?>
                    <a href="<?php echo e(route('archive.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('archive.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الأرشيف
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('archive.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>

                    <?php if($isAdmin || in_array('change_requests.view', $perms) || in_array('change_requests.create', $perms) || in_array('change_requests.approve', $perms)): ?>
                    <a href="<?php echo e(route('change_requests.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('change_requests.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الاعتمادات
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('change_requests.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>

                    <?php if($isAdmin || in_array('master_data.view', $perms)): ?>
                    <a href="<?php echo e(route('master_data.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('master_data.*') ? 'text-dark font-bold' : 'text-gray-600'); ?>">
                        الهيكل
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('master_data.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>

                    <?php if($isAdmin || in_array('users.view', $perms) || in_array('roles.view', $perms) || in_array('audit_logs.view', $perms)): ?>
                    
                    <span class="w-px h-3.5 bg-gray-300 mx-0.5 hidden lg:inline-block"></span>
                    <?php if($isAdmin || in_array('users.view', $perms) || in_array('roles.view', $perms)): ?>
                    <a href="<?php echo e(route('users.index')); ?>"
                       class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('users.*') ? 'text-dark font-bold' : 'text-gray-500'); ?>">
                        المستخدمين
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('users.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>
                    <?php if($isAdmin || in_array('audit_logs.view', $perms)): ?>
                    <a href="<?php echo e(route('audit_logs.index')); ?>"
                       class="relative hidden 2xl:inline-flex items-center px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('audit_logs.*') ? 'text-dark font-bold' : 'text-gray-500'); ?>">
                        التدقيق
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('audit_logs.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <a href="<?php echo e(route('maintenance.backups.index')); ?>"
                       class="relative hidden 2xl:inline-flex items-center px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary group
                              <?php echo e(request()->routeIs('maintenance.backups.*') ? 'text-dark font-bold' : 'text-gray-500'); ?>">
                        النسخ
                        <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all
                                     <?php echo e(request()->routeIs('maintenance.backups.*') ? 'bg-gold' : 'bg-transparent group-hover:bg-gold/40'); ?>"></span>
                    </a>
                    <?php endif; ?>
                    <?php endif; ?>

                    <?php if($isAdmin || in_array('archive.view', $perms) || in_array('reports.view', $perms) || in_array('audit_logs.view', $perms)): ?>
                    <div class="relative inline-flex items-center" id="header-tools-dropdown-wrapper">
                        <button type="button"
                                id="header-tools-dropdown-btn"
                                onclick="toggleHeaderToolsMenu(event)"
                                aria-expanded="false"
                                aria-controls="header-tools-dropdown"
                                class="relative px-2 py-2.5 whitespace-nowrap transition-colors hover:text-primary inline-flex items-center gap-1 cursor-pointer <?php echo e(request()->routeIs('archive.compliance', 'audit_logs.*', 'maintenance.*', 'developer.*', 'account.*') ? 'text-dark font-bold' : 'text-gray-500'); ?>">
                            <span>أدوات</span>
                            <i id="header-tools-chevron" class="fa-solid fa-chevron-down text-[9px] text-slate-400 transition-transform duration-150"></i>
                            <span class="absolute bottom-0 right-0 left-0 h-[2px] transition-all <?php echo e(request()->routeIs('archive.compliance', 'audit_logs.*', 'maintenance.*', 'developer.*', 'account.*') ? 'bg-gold' : 'bg-transparent'); ?>"></span>
                        </button>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>

            </nav>

            
            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">

                <?php if(!$isSelf || !empty($perms)): ?>
                
                <div id="header-global-search-wrapper"
                     data-global-search-wrapper
                     data-search-url="<?php echo e(route('search.global', [], false)); ?>"
                     class="relative hidden sm:block w-40 md:w-48 lg:w-52 xl:w-64 shrink-0">
                    <div class="relative flex items-center">
                        <i class="fa-solid fa-magnifying-glass text-primary/70 text-xs lg:text-sm absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <input type="search"
                               id="global-search-input"
                               data-global-search-input
                               autocomplete="off"
                               placeholder="بحث..."
                               aria-label="بحث شامل"
                               class="w-full bg-slate-100/90 hover:bg-slate-100 focus:bg-white text-slate-800 placeholder:text-slate-400 border border-slate-200 focus:border-primary focus:ring-1 focus:ring-primary/20 rounded-md pr-8 pl-11 py-1.5 text-xs lg:text-sm font-medium focus:outline-none transition-all">
                        <div class="absolute left-1.5 top-1/2 -translate-y-1/2 flex items-center gap-1">
                            <button type="button"
                                    id="header-global-search-clear"
                                    data-global-search-clear
                                    class="hidden w-4 h-4 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-200/80 items-center justify-center text-[10px] cursor-pointer transition"
                                    title="مسح البحث (Esc)">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                            <kbd data-global-search-kbd class="hidden xl:inline-flex items-center px-1 bg-white border border-slate-200 rounded text-[9px] font-mono text-slate-400 pointer-events-none select-none">Ctrl+K</kbd>
                        </div>
                    </div>

                    
                    <div id="header-global-search-dropdown"
                         data-global-search-dropdown
                         class="hidden fixed top-[54px] inset-x-2 sm:inset-x-auto sm:mt-0 w-auto bg-white border border-slate-200 rounded-xl shadow-2xl z-[9980] overflow-hidden flex-col max-h-[72vh]">
                        <div class="overflow-y-auto p-2.5 space-y-2.5 text-xs divide-y divide-slate-100 max-h-[64vh]" data-global-search-results></div>
                        <div class="bg-slate-50 border-t border-slate-200 px-3 py-1.5 flex items-center justify-between text-[10.5px] text-slate-500 shrink-0 select-none">
                            <span>التنقل بالأسهم ↑↓ والفتح بـ <kbd class="px-1 bg-white border border-slate-300 rounded font-mono text-[9.5px]">Enter</kbd></span>
                            <span>إغلاق <kbd class="px-1 bg-white border border-slate-300 rounded font-mono text-[9.5px]">Esc</kbd></span>
                        </div>
                    </div>
                </div>

                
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

                
                <form method="POST" action="<?php echo e(route('logout')); ?>" class="hidden sm:inline">
                    <?php echo csrf_field(); ?>
                    <button type="submit"
                            class="w-8 h-8 rounded-full border border-slate-200 bg-slate-50 hover:bg-rose-50 text-slate-600 hover:text-rose-600 hover:border-rose-200 flex items-center justify-center transition-colors cursor-pointer"
                            title="تسجيل الخروج"
                            aria-label="تسجيل الخروج">
                        <i class="fa-solid fa-right-from-bracket text-sm"></i>
                    </button>
                </form>
            </div>

        </div>

        
        <?php if(!$isSelf && ($isAdmin || in_array('archive.view', $perms) || in_array('reports.view', $perms) || in_array('audit_logs.view', $perms))): ?>
        <div id="header-tools-dropdown" class="hidden fixed left-6 top-[52px] lg:top-[60px] w-60 lg:w-64 bg-white border border-slate-200 rounded-b-xl shadow-xl py-1.5 z-50 text-xs lg:text-sm">
            <?php if($isAdmin || in_array('audit_logs.view', $perms)): ?>
            <a href="<?php echo e(route('audit_logs.index')); ?>" class="flex 2xl:hidden items-center gap-2.5 px-3.5 py-2 hover:bg-slate-50 transition-colors <?php echo e(request()->routeIs('audit_logs.*') ? 'bg-amber-50/70 text-amber-900 font-bold' : 'text-slate-700 font-semibold'); ?>">
                <i class="fa-solid fa-clipboard-list text-slate-600 w-4 text-center"></i>
                <span>سجل التدقيق والرقابة</span>
            </a>
            <a href="<?php echo e(route('maintenance.backups.index')); ?>" class="flex 2xl:hidden items-center gap-2.5 px-3.5 py-2 hover:bg-slate-50 transition-colors <?php echo e(request()->routeIs('maintenance.backups.*') ? 'bg-primary-surface text-primary font-bold' : 'text-slate-700 font-semibold'); ?>">
                <i class="fa-solid fa-database text-primary w-4 text-center"></i>
                <span>النسخ الاحتياطي للأرشيف</span>
            </a>
            <a href="<?php echo e(route('maintenance.system.index')); ?>" class="flex items-center gap-2.5 px-3.5 py-2 hover:bg-slate-50 transition-colors <?php echo e(request()->routeIs('maintenance.system.*') ? 'bg-primary-surface text-primary font-bold' : 'text-slate-700 font-semibold'); ?>">
                <i class="fa-solid fa-heart-pulse text-primary w-4 text-center"></i>
                <span>مراقب صحة النظام</span>
            </a>
            <?php endif; ?>
            <?php if($isAdmin): ?>
            <a href="<?php echo e(route('developer.api_docs')); ?>" class="flex items-center gap-2.5 px-3.5 py-2 hover:bg-slate-50 transition-colors <?php echo e(request()->routeIs('developer.*') ? 'bg-indigo-50 text-indigo-800 font-bold' : 'text-slate-700 font-semibold'); ?>">
                <i class="fa-solid fa-terminal text-indigo-600 w-4 text-center"></i>
                <span>توثيق واجهة التكامل (API)</span>
            </a>
            <?php endif; ?>
            <div class="h-px bg-slate-100 my-1"></div>
            <a href="<?php echo e(route('account.show')); ?>" class="flex items-center gap-2.5 px-3.5 py-2 hover:bg-slate-50 transition-colors <?php echo e(request()->routeIs('account.*') ? 'bg-amber-50 text-amber-900 font-bold' : 'text-slate-700 font-semibold'); ?>">
                <i class="fa-solid fa-shield-halved text-gold w-4 text-center"></i>
                <span>إعدادات الحساب والأمان</span>
            </a>
        </div>
        <?php endif; ?>

        <?php if(!$isSelf || !empty($perms)): ?>
        
        <div id="mobile-header-global-search-bar"
             data-global-search-wrapper
             data-search-url="<?php echo e(route('search.global', [], false)); ?>"
             class="sm:hidden border-t border-slate-200/80 bg-slate-50/90 px-2.5 py-1.5 relative print:hidden">
            <div class="relative flex items-center">
                <i class="fa-solid fa-magnifying-glass text-primary/70 text-xs absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="search"
                       data-global-search-input
                       autocomplete="off"
                       placeholder="بحث مباشر: كادر، قرار، وثيقة..."
                       aria-label="بحث شامل في الكادر والقرارات والأرشيف"
                       class="w-full bg-white text-slate-800 placeholder:text-slate-400 border border-slate-200 focus:border-primary focus:ring-2 focus:ring-primary/15 rounded-lg pr-8 pl-8 py-1.5 text-xs font-medium focus:outline-none transition-all shadow-2xs">
                <button type="button"
                        data-global-search-clear
                        class="hidden w-5 h-5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-200/80 items-center justify-center text-[11px] cursor-pointer transition absolute left-2 top-1/2 -translate-y-1/2"
                        title="مسح البحث">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div data-global-search-dropdown
                 class="hidden absolute top-full inset-x-2 mt-1 bg-white border border-slate-200 rounded-xl shadow-2xl z-[9980] overflow-hidden flex-col max-h-[68vh]">
                <div class="overflow-y-auto p-2.5 space-y-2.5 text-xs divide-y divide-slate-100 max-h-[60vh]" data-global-search-results></div>
            </div>
        </div>
        <?php endif; ?>

        
        <nav id="mobile-nav-menu"
             class="lg:hidden hidden border-t border-gray-200 bg-white px-2.5 py-2.5 flex-col gap-1 max-h-[calc(100vh-92px)] overflow-y-auto shadow-lg"
             style="-webkit-overflow-scrolling: touch;">
            <?php if($isSelf): ?>
                <a href="<?php echo e(route('dashboard')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('dashboard') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-house-chimney text-xs text-gold w-4 text-center"></i> الرئيسية
                </a>
                <?php if($loggedEmpId): ?>
                <a href="<?php echo e(route('employees.show', $loggedEmpId)); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('employees.show') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-address-card text-xs text-gold w-4 text-center"></i> ملفي الشخصي
                </a>
                <?php endif; ?>
                <a href="<?php echo e(route('decisions.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('decisions.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-file-signature text-xs text-gold w-4 text-center"></i> القرارات
                </a>
                <a href="<?php echo e(route('archive.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('archive.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-box-archive text-xs text-gold w-4 text-center"></i> الأرشيف
                </a>
                <?php if(in_array('change_requests.view', $perms) || in_array('change_requests.create', $perms)): ?>
                <a href="<?php echo e(route('change_requests.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('change_requests.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-code-pull-request text-xs text-gold w-4 text-center"></i> الاعتمادات
                </a>
                <?php endif; ?>
            <?php else: ?>
                <a href="<?php echo e(route('dashboard')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('dashboard') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-chart-pie text-xs text-gold w-4 text-center"></i> الرئيسية
                </a>
                <?php if($isAdmin || in_array('employees.view', $perms)): ?>
                <a href="<?php echo e(route('employees.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('employees.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-users text-xs text-gold w-4 text-center"></i> الكادر
                </a>
                <?php endif; ?>
                <?php if($isAdmin || in_array('decisions.view', $perms)): ?>
                <a href="<?php echo e(route('decisions.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('decisions.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-file-signature text-xs text-gold w-4 text-center"></i> القرارات
                </a>
                <?php endif; ?>
                <?php if($isAdmin || in_array('reports.view', $perms)): ?>
                <a href="<?php echo e(route('reports.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('reports.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-file-lines text-xs text-gold w-4 text-center"></i> التقارير
                </a>
                <?php endif; ?>
                <?php if($isAdmin || in_array('archive.view', $perms)): ?>
                <a href="<?php echo e(route('archive.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('archive.index') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-box-archive text-xs text-gold w-4 text-center"></i> الأرشيف
                </a>
                <?php endif; ?>
                <?php if($isAdmin || in_array('change_requests.view', $perms) || in_array('change_requests.create', $perms) || in_array('change_requests.approve', $perms)): ?>
                <a href="<?php echo e(route('change_requests.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('change_requests.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-code-pull-request text-xs text-gold w-4 text-center"></i> الاعتمادات
                </a>
                <?php endif; ?>
                <?php if($isAdmin || in_array('master_data.view', $perms)): ?>
                <div class="h-px bg-gray-100 my-1"></div>
                <a href="<?php echo e(route('master_data.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('master_data.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-sitemap text-xs text-gold w-4 text-center"></i> الهيكل والبيانات المرجعية
                </a>
                <?php endif; ?>
                <?php if($isAdmin || in_array('users.view', $perms) || in_array('roles.view', $perms)): ?>
                <a href="<?php echo e(route('users.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('users.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-users-gear text-xs text-gold w-4 text-center"></i> المستخدمين
                </a>
                <?php endif; ?>
                <?php if($isAdmin || in_array('audit_logs.view', $perms)): ?>
                <a href="<?php echo e(route('audit_logs.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('audit_logs.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-shield-halved text-xs text-gold w-4 text-center"></i> التدقيق
                </a>
                <a href="<?php echo e(route('maintenance.backups.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('maintenance.backups.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-database text-xs text-gold w-4 text-center"></i> النسخ وسلامة الأرشيف
                </a>
                <a href="<?php echo e(route('maintenance.system.index')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('maintenance.system.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-heart-pulse text-xs text-primary w-4 text-center"></i> مراقب صحة النظام
                </a>
                <?php endif; ?>
                <?php if($isAdmin): ?>
                <a href="<?php echo e(route('developer.api_docs')); ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                          <?php echo e(request()->routeIs('developer.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                    <i class="fa-solid fa-terminal text-xs text-indigo-600 w-4 text-center"></i> توثيق واجهة API
                </a>
                <?php endif; ?>
            <?php endif; ?>

            
            <div class="h-px bg-gray-100 my-1"></div>
            <a href="<?php echo e(route('account.show')); ?>"
               class="flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold transition-colors
                      <?php echo e(request()->routeIs('account.*') ? 'bg-gold/10 text-dark border-r-4 border-gold' : 'text-gray-700 hover:bg-gray-50'); ?>">
                <i class="fa-solid fa-shield-halved text-xs text-gold w-4 text-center"></i> حسابي والأمان
            </a>
            <form method="POST" action="<?php echo e(route('logout')); ?>" class="inline">
                <?php echo csrf_field(); ?>
                <button type="submit"
                        class="w-full flex items-center gap-2 px-3 py-2 rounded-md text-sm font-semibold text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer">
                    <i class="fa-solid fa-right-from-bracket text-xs w-4 text-center"></i> تسجيل الخروج
                </button>
            </form>
        </nav>

    </header>

    
    <script>
        function closeHeaderToolsMenu() {
            const menu = document.getElementById('header-tools-dropdown');
            const btn = document.getElementById('header-tools-dropdown-btn');
            const chevron = document.getElementById('header-tools-chevron');
            if (menu) menu.classList.add('hidden');
            if (btn) btn.setAttribute('aria-expanded', 'false');
            if (chevron) chevron.classList.remove('rotate-180');
        }

        function toggleHeaderToolsMenu(e) {
            if (e) e.stopPropagation();
            const menu = document.getElementById('header-tools-dropdown');
            const btn = document.getElementById('header-tools-dropdown-btn');
            const chevron = document.getElementById('header-tools-chevron');
            if (!menu || !btn) return;
            const rect = btn.getBoundingClientRect();
            const menuWidth = 256;
            const leftPos = Math.min(window.innerWidth - menuWidth - 8, Math.max(8, Math.round(rect.left)));
            menu.style.left = leftPos + 'px';
            menu.style.top = Math.round(rect.bottom) + 'px';
            menu.style.right = 'auto';
            const willOpen = menu.classList.contains('hidden');
            menu.classList.toggle('hidden', !willOpen);
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (chevron) chevron.classList.toggle('rotate-180', willOpen);
        }

        document.addEventListener('click', function (e) {
            const menu = document.getElementById('header-tools-dropdown');
            const wrapper = document.getElementById('header-tools-dropdown-wrapper');
            if (menu && !menu.classList.contains('hidden') && !menu.contains(e.target) && (!wrapper || !wrapper.contains(e.target))) {
                closeHeaderToolsMenu();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeHeaderToolsMenu();
            }
        });

        (function () {
            const btn = document.getElementById('mobile-menu-toggle');
            const menu = document.getElementById('mobile-nav-menu');
            if (btn && menu) {
                btn.addEventListener('click', function () {
                    const isOpen = !menu.classList.contains('hidden');
                    menu.classList.toggle('hidden', isOpen);
                    menu.classList.toggle('flex', !isOpen);
                    btn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
                });
            }
        })();
    </script>

    <!-- 2. مساحة العمل الرئيسية (طبيعية الانسياب على الهاتف، وثابتة كاملة الارتفاع على الشاشات الكبيرة) -->
    <main id="system-main-container" class="flex-1 lg:overflow-y-auto no-scrollbar p-1.5 sm:p-2 lg:p-3 flex flex-col lg:min-h-0 bg-[#eaedf0] w-full max-w-full overflow-x-hidden">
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

    <script>
        // نافذة الإضافة السريعة للتصنيفات من أي قائمة منسدلة (+)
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

            // إذا كان المطلوب إضافة قسم، تحقق من الكلية الأب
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
    <!-- نظام حماية استقرار الواجهات المكتبي ومنع التكبير/التصغير العام للصفحة ككل -->
    <!-- مع السماح بالزوم التفاعلي المستقل للأجزاء المخصصة فقط (مثل بيان الحالة A4 وعارض الوثائق) -->
    <script>
        (function() {
            // 1. منع تكبير وتصغير الصفحة بواسطة عجلة الماوس مع زر Ctrl (Ctrl + Mouse Wheel)
            window.addEventListener('wheel', function(e) {
                if (e.ctrlKey) {
                    const targetEl = e.target instanceof Element ? e.target : null;
                    const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                    if (!localZoomArea) {
                        e.preventDefault();
                    }
                }
            }, { passive: false });

            // 2. منع اختصارات لوحة المفاتيح لتكبير وتصغير متصفح الويب (Ctrl + / Ctrl - / Ctrl 0)
            window.addEventListener('keydown', function(e) {
                if (e.ctrlKey || e.metaKey) {
                    const key = e.key;
                    if (key === '+' || key === '-' || key === '=' || key === '_' || key === '0' || e.code === 'NumpadAdd' || e.code === 'NumpadSubtract') {
                        e.preventDefault();

                        // إذا كان المستخدم في واجهة تحتوي على بيان الحالة، توجيه الزوم إلى الاستمارة بدلاً من الواجهة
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

            // 3. مؤشر تقدم علوي خفيف عند التنقل دون تحميل مسبق عشوائي يحجز الخادم أو مسح المحتوى
            window.addEventListener('pageshow', function() {
                const bar = document.getElementById('system-top-progress');
                if (bar) {
                    bar.style.opacity = '0';
                    bar.style.width = '0%';
                }
            });

            document.addEventListener('click', function(e) {
                if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
                const targetEl = e.target instanceof Element ? e.target : null;
                if (!targetEl) return;
                const link = targetEl.closest('header a[href], nav a[href]');
                if (!link || link.target === '_blank' || link.hasAttribute('download')) return;
                const url = link.href;
                if (!url || url.startsWith('#') || url === window.location.href || !url.startsWith(window.location.origin)) return;

                const bar = document.getElementById('system-top-progress');
                if (bar) {
                    bar.style.opacity = '1';
                    bar.style.width = '75%';
                }
            });

            // 3. منع إيماءة التكبير بالقرص اللمسي (Multi-touch Pinch) على مستوى الواجهة العامة
            document.addEventListener('touchstart', function(e) {
                if (e.touches.length > 1) {
                    const targetEl = e.target instanceof Element ? e.target : null;
                    const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                    if (!localZoomArea) {
                        e.preventDefault();
                    }
                }
            }, { passive: false });

            document.addEventListener('touchmove', function(e) {
                if (e.touches.length > 1) {
                    const targetEl = e.target instanceof Element ? e.target : null;
                    const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                    if (!localZoomArea) {
                        e.preventDefault();
                    }
                }
            }, { passive: false });

            // 4. منع إيماءات التكبير الخاصة بمتصفحات سفاري وماك (Gesture Events)
            document.addEventListener('gesturestart', function(e) {
                const targetEl = e.target instanceof Element ? e.target : null;
                const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                if (!localZoomArea) {
                    e.preventDefault();
                }
            }, { passive: false });

            document.addEventListener('gesturechange', function(e) {
                const targetEl = e.target instanceof Element ? e.target : null;
                const localZoomArea = targetEl ? targetEl.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]') : null;
                if (!localZoomArea) {
                    e.preventDefault();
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

    <?php echo $__env->yieldContent('scripts'); ?>
    <?php echo $__env->yieldPushContent('scripts'); ?>
</body>
</html>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/layouts/app.blade.php ENDPATH**/ ?>