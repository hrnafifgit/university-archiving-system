@php
    $isPjaxPartial = request()->header('X-Pjax-Partial') === '1';
    $authUser = \App\Models\AppUser::current(request());
    $isSelf = $authUser ? $authUser->isSelfOnly() : (bool) (session('logged_is_self') ?? (session('logged_scope_level') === 'self' || session('logged_role_code') === 'EMPLOYEE_SELF'));
    $isAdmin = $authUser ? $authUser->isSuperAdmin() : (bool) (session('logged_is_super_admin') ?? (in_array('SUPER_ADMIN', session('logged_role_codes', []), true) || session('logged_role_code') === 'SUPER_ADMIN'));
    $isSystemOwner = $authUser?->isSystemOwner() ?? false;
    $perms = $authUser ? $authUser->effectivePermissions() : session('logged_permissions', []);
    $directPerms = $authUser ? $authUser->directPermissionCodes() : [];
    $loggedEmpId = $authUser?->employee_id ?? session('logged_employee_id');
    $hasElevatedPerms = $authUser
        ? $authUser->hasElevatedPermissions()
        : (! $isSelf || count(array_diff($perms, \App\Support\StaffConstants::ROLE_DEFAULT_PERMISSIONS['EMPLOYEE_SELF'] ?? [])) > 0);
    $canViewDashboard = $isAdmin || in_array('dashboard.view', $perms, true);
    $canViewEmployeesNav = $isAdmin || ((! $isSelf || $hasElevatedPerms || in_array('employees.view', $directPerms, true)) && in_array('employees.view', $perms, true));
    $canViewDecisionsNav = $isAdmin || in_array('decisions.view', $perms, true);
    $canViewReportsNav = $isAdmin || in_array('reports.view', $perms, true);
    $canViewArchiveNav = $isAdmin || ((! $isSelf || $hasElevatedPerms || in_array('archive.view', $directPerms, true)) && in_array('archive.view', $perms, true));
    $canViewChangesNav = $isAdmin || in_array('change_requests.view', $perms, true) || in_array('change_requests.create', $perms, true) || in_array('change_requests.approve', $perms, true);
    $canViewMasterNav = $isAdmin
        || ($authUser?->isUniversityScoped() && in_array('master_data.view', $perms, true));
    $canUseGlobalSearch = ! $isSelf || $isAdmin || $hasElevatedPerms || ! empty($directPerms);
    $isOwnProfileRoute = request()->routeIs('profile.self')
        || ($loggedEmpId && request()->routeIs('employees.show') && (string) request()->route('id') === (string) $loggedEmpId);
    $isEmployeesNavActive = request()->routeIs('employees.*') && ! $isOwnProfileRoute;
    $isDecisionsNavActive = request()->routeIs('decisions.*');
    $isReportsNavActive = request()->routeIs('reports.*');
    $isArchiveNavActive = request()->routeIs('archive.*');
    $isChangesNavActive = request()->routeIs('change_requests.*');
    $isMasterNavActive = request()->routeIs('master_data.*');
    $isToolsNavActive = request()->routeIs('users.*', 'audit_logs.*', 'maintenance.*');
@endphp
@if($isPjaxPartial)
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', 'جامعة إب - نظام إدارة وأرشفة الكادر')</title>
</head>
<body>
    @include('layouts.partials._sidebar_nav')
    @include('layouts.partials._subnav_header')
    <main id="system-main-container" class="flex-1 overflow-y-auto no-scrollbar p-2 sm:p-3 flex flex-col bg-white w-full max-w-full overflow-x-hidden min-h-0">
        <x-flash-messages />
        @yield('content')
    </main>
    <div id="pjax-page-scripts">
        @yield('scripts')
        @stack('scripts')
    </div>
    @if($authUser)
        <script type="application/json" id="uas-realtime-config">@json(\App\Support\Realtime\BroadcastChannelMap::frontendConfig(request(), $authUser))</script>
    @endif
</body>
</html>
@else
<!DOCTYPE html>
<html lang="ar" dir="rtl" class="uas-app-root h-full overflow-hidden">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="csp-nonce" content="{{ $cspNonce ?? '' }}">
    <title>@yield('title', 'جامعة إب - نظام إدارة وأرشفة الكادر')</title>

    <link rel="preload" href="{{ asset('vendor/fonts/cairo/cairo-font-1.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-ai-assistant-path="{{ rtrim(parse_url(route('ai_assistant.index'), PHP_URL_PATH) ?? '/ai-assistant', '/') }}"
      data-login-url="{{ route('login') }}"
      class="uas-app-shell bg-white text-dark h-full h-dvh lg:h-screen flex overflow-hidden w-full max-w-full text-sm leading-normal">

    <!-- شريط تقدم التحميل المتدرج العلوي (Progressive Navigation Top Bar) -->
    <div id="system-top-progress" class="fixed top-0 left-0 right-0 h-[2.5px] z-[99999] pointer-events-none transition-[opacity,transform] duration-200 opacity-0 origin-right"></div>

    @php
        $homeRoute = ($canViewDashboard && ! ($isSelf && ! $hasElevatedPerms))
            ? route('dashboard')
            : (isset($currentUser) && $currentUser ? $currentUser->defaultLandingRoute() : ($loggedEmpId ? route('profile.self') : route('account.show')));

        /* بيانات المستخدم والأفاتار والدور للملف الشخصي */
        $authUser = \App\Models\AppUser::current(request());
        $userDisplayName = $authUser?->employee?->full_name_ar ?: (session('logged_username') ?: 'المستخدم');
        $userRoleName = $authUser?->roles?->pluck('role_name')->filter()->implode('، ') ?: session('logged_role_name', 'مستخدم نظام');
        $footerScopeLevel = $authUser?->resolveAnchoredScopeLevel() ?? session('logged_scope_level');
        $footerUnitName = in_array($footerScopeLevel, ['faculty', 'department', 'unit'], true)
            ? $authUser?->scopeUnit?->unit_name_ar
            : null;
        $footerRoleDisplay = $footerUnitName
            ? "{$userRoleName} — {$footerUnitName}"
            : $userRoleName;
        $profileLink = $loggedEmpId ? route('profile.self') : route('account.show');
    @endphp

    <!-- ========================================================================= -->
    <!-- 1. شريط التنقل الرأسي الجانبي (Vertical Sidebar) على يمين الشاشة (RTL)      -->
    <!-- ========================================================================= -->
    <div id="system-sidebar-slot" class="shrink-0 h-full flex sidebar-is-collapsed">
    <aside id="system-sidebar" 
           class="sidebar-transition bg-white border-l border-gray-200 select-none shrink-0 flex flex-col h-full lg:static">
        
        <!-- ترويسة القائمة الجانبية: الشعار + اسم الجامعة + التنبيهات + زر الطي / الإغلاق -->
        <div class="h-[52px] lg:h-[58px] px-3 flex items-center justify-between border-b border-gray-200 shrink-0">
            <a href="{{ $homeRoute }}" class="flex items-center gap-2 overflow-hidden group min-w-0" title="{{ ($isSelf && ! $canViewDashboard) ? 'ملفي الشخصي' : 'الرئيسية' }}">
                <x-university-logo
                    class="w-14 h-8 shrink-0"
                    imgClass="h-full w-full object-contain"
                    fallbackSize="text-xs text-primary" />
                <div class="sidebar-text flex flex-col leading-tight whitespace-nowrap overflow-hidden">
                    <span class="font-black text-sm lg:text-sm text-gray-900 flex items-center gap-1">
                        <span>جامعة إب</span>
                        <span class="text-micro bg-primary/10 text-primary px-1.5 py-0.2 rounded font-bold">UAS</span>
                    </span>
                </div>
            </a>
            
            <div class="flex items-center gap-1 shrink-0 lg:hidden">
                <!-- زر إغلاق القائمة على الهاتف -->
                <x-button type="button"
                        id="sidebar-toggle-btn"
                        variant="ghost"
                        size="icon-sm"
                        onclick="handleSidebarToggleClick()"
                        class="text-slate-400 hover:text-slate-700 shrink-0"
                        title="إغلاق القائمة">
                    <i id="sidebar-toggle-icon" class="fa-solid fa-chevron-right text-xs transition-transform duration-200"></i>
                </x-button>
            </div>
        </div>

        @if($canUseGlobalSearch)
        <!-- شريط البحث الشامل داخل القائمة الجانبية -->
        <div class="px-2.5 pt-2 pb-1.5 sidebar-text border-b border-slate-100 shrink-0" id="sidebar-search-box">
            <div id="header-global-search-wrapper"
                 data-global-search-wrapper
                 data-search-url="{{ route('search.global', [], false) }}"
                 class="relative w-full">
                <div class="relative flex items-center">
                    <i class="fa-solid fa-magnifying-glass text-primary/70 text-xs absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="search"
                           id="global-search-input"
                           data-global-search-input
                           autocomplete="off"
                           placeholder="بحث... (Ctrl+K)"
                           aria-label="بحث شامل"
                           class="w-full bg-slate-50 hover:bg-slate-100 focus:bg-white text-slate-800 placeholder:text-slate-400 border border-slate-200 focus:border-primary focus:ring-1 focus:ring-primary/20 rounded-lg pr-7 pl-2.5 py-1.5 text-xs font-medium focus:outline-none transition-colors shadow-2xs">
                </div>
                {{-- قائمة النتائج الفورية المنسدلة أسفل حقل البحث مباشرة --}}
                <div id="header-global-search-dropdown"
                     data-global-search-dropdown
                     class="hidden fixed top-24 right-3 sm:right-64 w-80 max-w-[calc(100vw-2rem)] bg-white border border-slate-200 rounded-xl shadow-2xl z-[9980] overflow-hidden flex-col max-h-[72vh]">
                    <div class="overflow-y-auto p-2.5 space-y-2.5 text-xs divide-y divide-slate-100 max-h-[64vh]" data-global-search-results></div>
                    <div class="bg-slate-50 border-t border-slate-200 px-3 py-1.5 flex items-center justify-between text-2xs text-slate-500 shrink-0 select-none">
                        <span>التنقل ↑↓ والفتح بـ <kbd class="px-1 bg-white border border-slate-300 rounded font-mono text-micro">Enter</kbd></span>
                        <span>إغلاق <kbd class="px-1 bg-white border border-slate-300 rounded font-mono text-micro">Esc</kbd></span>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @php
            $toolsLandingRoute = $isSystemOwner ? route('users.index') : null;
            $visibleSidebarTabsCount = collect([
                $canViewDashboard,
                $canViewEmployeesNav,
                $canViewDecisionsNav,
                $canViewArchiveNav,
                $canViewMasterNav,
                $canViewChangesNav,
                $canViewReportsNav,
                (bool) $toolsLandingRoute,
            ])->filter()->count();
            $showAccountLinksInline = $visibleSidebarTabsCount < 3;
            $showOperationalAlerts = ! $isSelf || $hasElevatedPerms;
        @endphp

        @include('layouts.partials._sidebar_nav')

        <!-- أسفل القائمة الجانبية: الحساب والتنبيهات وتسجيل الخروج -->
        <div id="sidebar-bottom-bar" class="border-t border-gray-200 px-2 py-2 shrink-0 bg-slate-50/70">
            <div id="sidebar-bottom-actions" class="flex items-center justify-around gap-1.5">
                @if(! $showAccountLinksInline || $showOperationalAlerts)
                    <x-header-alerts
                        :profileLink="$profileLink"
                        :userDisplayName="$userDisplayName"
                        :footerRoleDisplay="$footerRoleDisplay"
                        :showOperationalAlerts="$showOperationalAlerts"
                        :showAccountButtons="! $showAccountLinksInline" />
                @endif

                <form method="POST" action="{{ route('logout') }}" class="inline-flex shrink-0">
                    @csrf
                    <x-button type="submit"
                            variant="plain"
                            size="none"
                            class="w-9 h-9 rounded-full border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-slate-600 hover:text-rose-600"
                            title="تسجيل الخروج"
                            aria-label="تسجيل الخروج">
                        <i class="fa-solid fa-right-from-bracket text-xs"></i>
                    </x-button>
                </form>
            </div>
        </div>

    </aside>
    </div>
    <div id="sidebar-backdrop" onclick="toggleMobileSidebarVisibility(true)" class="fixed inset-0 z-[9935] bg-transparent lg:hidden"></div>
    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            try {
                const slot = document.getElementById('system-sidebar-slot');
                if (!slot) return;
                if (window.matchMedia('(min-width: 1024px)').matches) {
                    slot.classList.add('sidebar-is-collapsed');
                } else {
                    slot.classList.remove('sidebar-is-collapsed');
                    if (localStorage.getItem('uas_mobile_sidebar_hidden') !== 'false') {
                        slot.classList.add('mobile-sidebar-hidden');
                    }
                }
            } catch (e) {}
        })();
    </script>

    <!-- ========================================================================= -->
    <!-- 2. منطقة العمل الرئيسية والمحتوى (Main Content Area)                          -->
    <!-- ========================================================================= -->
    <div id="system-main-shell" class="flex-1 flex flex-col min-w-0 h-full overflow-hidden bg-white relative">

        {{-- شريط علوي مختصر للهاتف والتابلت (Mobile Top Header) يعرض زر إظهار القائمة عند إخفائها والهوية والبحث --}}
        <header id="mobile-top-header" class="lg:hidden relative min-h-[42px] py-1 bg-white border-b border-slate-200 px-2.5 flex items-center justify-between gap-2 shrink-0 select-none">
            <div class="flex items-center gap-2 min-w-0">
                <x-button type="button"
                        id="mobile-sidebar-reopen-btn"
                        variant="muted-soft"
                        size="icon-sm"
                        onclick="toggleMobileSidebarVisibility(false)"
                        class="hidden shrink-0"
                        title="إظهار القائمة الجانبية"
                        aria-label="إظهار القائمة الجانبية">
                    <i class="fa-solid fa-bars text-xs"></i>
                </x-button>

                <a href="{{ $homeRoute }}" class="flex items-center gap-1.5 min-w-0 shrink-0" title="{{ ($isSelf && ! $canViewDashboard) ? 'ملفي الشخصي' : 'الرئيسية' }}">
                    <span class="font-black text-gray-900 flex items-center gap-1 shrink-0">
                        <span class="text-sm leading-none">جامعة إب</span>
                        <span class="text-nano bg-primary/10 text-primary px-1 py-0.2 rounded font-bold">UAS</span>
                    </span>
                </a>
            </div>

            <div class="flex items-center justify-end gap-1.5 flex-1 min-w-0">
                @if($canUseGlobalSearch)
                    <x-button type="button"
                            variant="muted-soft"
                            size="none"
                            onclick="openMobileGlobalSearch()"
                            class="h-7 w-full max-w-[210px] min-w-[130px] sm:min-w-[165px] px-3 rounded-lg text-slate-500 justify-start gap-2 text-compact font-medium"
                            title="بحث شامل"
                            aria-label="بحث شامل">
                        <i class="fa-solid fa-magnifying-glass text-compact text-primary/70 shrink-0"></i>
                        <span class="truncate">بحث شامل...</span>
                    </x-button>
                @endif
            </div>

            @if($canUseGlobalSearch)
                {{-- شريط البحث السريع المدمج للهاتف (يعمل دون فتح قائمة عريضة) --}}
                <div id="mobile-search-bar" class="hidden absolute inset-0 bg-white px-2 items-center gap-1.5 z-40">
                    <div id="mobile-global-search-wrapper"
                         data-global-search-wrapper
                         data-search-url="{{ route('search.global', [], false) }}"
                         class="relative flex-1 min-w-0">
                        <div class="relative flex items-center">
                            <i class="fa-solid fa-magnifying-glass text-primary/70 text-xs absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                            <input type="search"
                                   id="mobile-global-search-input"
                                   data-global-search-input
                                   autocomplete="off"
                                   placeholder="ابحث بالاسم، الرقم الوظيفي، القرار، أو الوثيقة..."
                                   aria-label="بحث شامل"
                                   class="w-full bg-slate-50 focus:bg-white text-slate-800 placeholder:text-slate-400 border border-primary/40 focus:border-primary focus:ring-1 focus:ring-primary/20 rounded-lg pr-7 pl-2.5 py-1 text-xs font-medium focus:outline-none">
                        </div>
                        <div data-global-search-dropdown
                             class="hidden fixed top-12 right-2 left-2 bg-white border border-slate-200 rounded-xl shadow-2xl z-[9980] overflow-hidden flex-col max-h-[72vh]">
                            <div class="overflow-y-auto p-2.5 space-y-2.5 text-xs divide-y divide-slate-100 max-h-[64vh]" data-global-search-results></div>
                        </div>
                    </div>
                    <x-button type="button"
                            variant="subtle"
                            size="icon-sm"
                            onclick="closeMobileGlobalSearch()"
                            class="rounded-lg border-transparent shrink-0"
                            title="إغلاق البحث"
                            aria-label="إغلاق البحث">
                        <i class="fa-solid fa-xmark"></i>
                    </x-button>
                </div>
            @endif
        </header>

        @include('layouts.partials._subnav_header')

        <!-- مساحة العمل الرئيسية (تحتفظ بكامل تصاميم وجداول ونماذج النظام الأصلية بدون أي مساس أو تغيير في الألوان) -->
        <main id="system-main-container" class="flex-1 overflow-y-auto no-scrollbar p-2 sm:p-3 flex flex-col bg-white w-full max-w-full overflow-x-hidden min-h-0">
            <x-flash-messages />
            @yield('content')
        </main>

        <footer id="system-role-footer"
                class="shrink-0 bg-white border-t border-slate-200 px-3 sm:px-5 py-1 sm:py-0.5 flex items-center justify-between gap-2 text-compact leading-tight text-slate-600 print:hidden select-none">
            <div class="flex items-center gap-2 min-w-0">
                <div class="text-slate-400 text-2xs min-w-0 truncate">جامعة إب &copy; نظام إدارة وأرشفة الكادر</div>
                <span id="uas-realtime-status"
                      class="hidden sm:inline-flex items-center gap-1 text-2xs font-medium text-slate-400 shrink-0"
                      title="حالة الاتصال اللحظي">
                    <span data-rt-dot class="w-1.5 h-1.5 rounded-full bg-slate-300"></span>
                    <span data-rt-label>مزامنة</span>
                </span>
            </div>
            <span class="inline-flex items-center gap-1.5 font-semibold text-slate-800 shrink-0 max-w-[50%] truncate">
                <i class="fa-solid fa-user-shield text-2xs text-primary shrink-0"></i>
                <span class="truncate">{{ $footerRoleDisplay }}</span>
            </span>
        </footer>

    </div>

    <!-- حاوية النوافذ المنبثقة العامة خارج نطاق contain: layout لضمان التوسط الكامل وتعتيم الشاشة بالكامل -->
    <div id="system-modals-portal" class="print:hidden"></div>

    @if($isAdmin || in_array('master_data.create', $perms, true))
    <!-- نافذة الإضافة السريعة للتصنيفات والقوائم المنسدلة (Quick Add Modal) - متاحة حصرياً لمدراء النظام والتهيئة -->
    @php
        $quickAddRoutes = [
            'unit' => route('quick.add.unit'),
            'rank' => route('quick.add.rank'),
            'grade' => route('quick.add.grade'),
            'status' => route('quick.add.status'),
            'jobposition' => route('quick.add.jobposition'),
            'doctype' => route('quick.add.doctype'),
            'quallevel' => route('quick.add.quallevel'),
            'specialization' => route('quick.add.specialization'),
            'jobtitle' => route('quick.add.jobtitle'),
            'university' => route('quick.add.university'),
            'decisiontype' => route('quick.add.decisiontype'),
            'appointingauthority' => route('quick.add.appointing_authority'),
        ];
    @endphp
    <div id="globalQuickAddModal" data-quick-add-routes='@json($quickAddRoutes)' onclick="if (event.target === this) closeQuickAdd()" class="hidden fixed inset-0 bg-slate-900/60 flex items-center justify-center p-2.5 sm:p-3 select-none" style="display: none; z-index: 99999;">
        <div class="bg-white border border-primary w-full max-w-sm max-h-[90dvh] flex flex-col rounded-lg shadow-2xl overflow-hidden">
            <div class="bg-primary text-white px-3.5 py-2 flex items-center justify-between shrink-0">
                <span id="quickAddTitle" class="font-bold text-xs flex items-center gap-1.5">
                    <i class="fa-solid fa-plus text-xs"></i> إضافة تصنيف جديد
                </span>
                <x-button type="button" variant="plain" size="none" onclick="closeQuickAdd()" class="text-white hover:text-slate-200 text-base">&times;</x-button>
            </div>
            <form id="quickAddForm" onsubmit="submitQuickAdd(event)" class="p-3 text-xs space-y-2">
                <input type="hidden" id="quickAddType">
                <input type="hidden" id="quickAddTargetSelectId">
                <input type="hidden" id="quickAddParentId">
                
                <div>
                    <label id="quickAddLabel" class="block font-bold mb-1 text-slate-700">اسم العنصر الجديد:</label>
                    <input type="text" id="quickAddInput" required class="w-full border border-slate-300 p-1.5 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs font-bold rounded" placeholder="اكتب الاسم هنا...">
                </div>

                <div id="quickAddError" class="hidden text-rose-700 bg-rose-50 border border-rose-200 p-1.5 rounded text-compact"></div>

                <div class="flex justify-end gap-1.5 pt-2 border-t border-slate-200">
                    <x-button type="button" variant="subtle" size="xs" class="px-3 py-1 border-transparent font-medium" onclick="closeQuickAdd()">إلغاء</x-button>
                    <x-button type="submit" id="quickAddSubmitBtn" variant="primary" size="xs" class="px-4 py-1" icon="fa-solid fa-check">
                        حفظ وإدراج
                    </x-button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @if(session()->has('logged_user_id'))
        <x-document-viewer-modal />
        <x-confirm-modal />
        @if(\App\Models\AppUser::canCurrent('ai_assistant.view'))
            <x-ai-assistant-widget />
        @endif
    @endif

    <div id="pjax-page-scripts">
        @yield('scripts')
        @stack('scripts')
    </div>
    @if($authUser)
        <script type="application/json" id="uas-realtime-config">@json(\App\Support\Realtime\BroadcastChannelMap::frontendConfig(request(), $authUser))</script>
    @endif
</body>
</html>
@endif
