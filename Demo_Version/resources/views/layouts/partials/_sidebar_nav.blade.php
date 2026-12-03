        <!-- روابط القائمة الجانبية الرئيسية (بدون قوائم فرعية منسدلة؛ الفروع تظهر في الهيدر الثابت) -->
        <nav id="system-sidebar-nav" 
             class="flex-1 overflow-y-auto py-2.5 px-2 space-y-1 font-semibold text-xs lg:text-[13px] text-gray-700"
             style="-webkit-overflow-scrolling: touch;">

            {{-- 1. الرئيسية --}}
            @if($canViewDashboard)
            <a href="{{ route('dashboard') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ request()->routeIs('dashboard') ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الرئيسية">
                <i class="sidebar-icon fa-solid fa-chart-pie text-sm {{ request()->routeIs('dashboard') ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الرئيسية</span>
            </a>
            @endif

            {{-- 2. الكادر --}}
            @if($canViewEmployeesNav)
            <a href="{{ route('employees.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ $isEmployeesNavActive ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الكادر">
                <i class="sidebar-icon fa-solid fa-users text-sm {{ $isEmployeesNavActive ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الكادر</span>
            </a>
            @endif

            {{-- 3. الشؤون القانونية --}}
            @if($canViewDecisionsNav)
            <a href="{{ route('decisions.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ $isDecisionsNavActive ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الشؤون القانونية">
                <i class="sidebar-icon fa-solid fa-file-signature text-sm {{ $isDecisionsNavActive ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">الشؤون القانونية</span>
                <span class="sidebar-text truncate sidebar-short-label">القانونية</span>
            </a>
            @endif

            {{-- 4. التقارير --}}
            @if($canViewReportsNav)
            <a href="{{ route('reports.index', ['type' => 'individual']) }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ $isReportsNavActive ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="التقارير">
                <i class="sidebar-icon fa-solid fa-file-lines text-sm {{ $isReportsNavActive ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">التقارير</span>
            </a>
            @endif

            {{-- 5. الأرشيف --}}
            @if($canViewArchiveNav)
            <a href="{{ route('archive.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ $isArchiveNavActive ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الأرشيف">
                <i class="sidebar-icon fa-solid fa-box-archive text-sm {{ $isArchiveNavActive ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الأرشيف</span>
            </a>
            @endif

            {{-- 6. الاعتمادات --}}
            @if($canViewChangesNav)
            <a href="{{ route('change_requests.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ $isChangesNavActive ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الاعتمادات">
                <i class="sidebar-icon fa-solid fa-code-pull-request text-sm {{ $isChangesNavActive ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الاعتمادات</span>
            </a>
            @endif

            {{-- 7. الهيكل التنظيمي --}}
            @if($canViewMasterNav)
            <a href="{{ route('master_data.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ $isMasterNavActive ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الهيكل التنظيمي">
                <i class="sidebar-icon fa-solid fa-sitemap text-sm {{ $isMasterNavActive ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">الهيكل التنظيمي</span>
                <span class="sidebar-text truncate sidebar-short-label">الهيكل</span>
            </a>
            @endif

            {{-- 8. أدوات النظام --}}
            @php
                $toolsLandingRoute = null;
                if ($isAdmin || in_array('users.view', $perms, true) || in_array('roles.view', $perms, true)) {
                    $toolsLandingRoute = route('users.index');
                } elseif ($isAdmin || in_array('audit_logs.view', $perms, true)) {
                    $toolsLandingRoute = route('audit_logs.index');
                }
            @endphp
            @if($toolsLandingRoute)
            <a href="{{ $toolsLandingRoute }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group border-r-3
                      {{ $isToolsNavActive ? 'bg-primary text-white font-bold border-primary shadow-xs' : 'border-transparent text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="أدوات النظام">
                <i class="sidebar-icon fa-solid fa-sliders text-sm {{ $isToolsNavActive ? 'text-white' : 'text-slate-400 group-hover:text-primary' }} w-5 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">أدوات النظام</span>
                <span class="sidebar-text truncate sidebar-short-label">الأدوات</span>
            </a>
            @endif

        </nav>
