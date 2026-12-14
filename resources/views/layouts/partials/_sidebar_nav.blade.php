        <!-- روابط القائمة الجانبية الرئيسية (بدون قوائم فرعية منسدلة؛ الفروع تظهر في الهيدر الثابت) -->
        <nav id="system-sidebar-nav" 
             class="flex-1 overflow-y-auto py-2.5 px-2 space-y-1 font-semibold text-xs lg:text-body-sm text-gray-700">

            {{-- 1. الرئيسية --}}
            @if($canViewDashboard)
            <a href="{{ route('dashboard') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ request()->routeIs('dashboard') ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الرئيسية">
                <i class="sidebar-icon fa-solid fa-chart-pie text-[21px] {{ request()->routeIs('dashboard') ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الرئيسية</span>
            </a>
            @endif

            {{-- 2. الكادر --}}
            @if($canViewEmployeesNav)
            <a href="{{ route('employees.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isEmployeesNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الكادر">
                <i class="sidebar-icon fa-solid fa-people-group text-[21px] {{ $isEmployeesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الكادر</span>
            </a>
            @endif

            {{-- 3. الشؤون القانونية --}}
            @if($canViewDecisionsNav)
            <a href="{{ route('decisions.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isDecisionsNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الشؤون القانونية">
                <i class="sidebar-icon fa-solid fa-scale-balanced text-[21px] {{ $isDecisionsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">الشؤون القانونية</span>
                <span class="sidebar-text truncate sidebar-short-label">القانونية</span>
            </a>
            @endif

            {{-- 4. الأرشيف --}}
            @if($canViewArchiveNav)
            <a href="{{ route('archive.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isArchiveNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الأرشيف">
                <i class="sidebar-icon fa-solid fa-box-archive text-[21px] {{ $isArchiveNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الأرشيف</span>
            </a>
            @endif

            {{-- 5. الهيكل التنظيمي --}}
            @if($canViewMasterNav)
            <a href="{{ route('master_data.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isMasterNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الهيكل التنظيمي">
                <i class="sidebar-icon fa-solid fa-sitemap text-[21px] {{ $isMasterNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">الهيكل التنظيمي</span>
                <span class="sidebar-text truncate sidebar-short-label">الهيكل</span>
            </a>
            @endif

            {{-- 6. الاعتمادات --}}
            @if($canViewChangesNav)
            <a href="{{ route('change_requests.index') }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isChangesNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الاعتمادات">
                <i class="sidebar-icon fa-solid fa-file-circle-check text-[21px] {{ $isChangesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate">الاعتمادات</span>
            </a>
            @endif

            {{-- 7. التقارير --}}
            @if($canViewReportsNav)
            <a href="{{ route('reports.index', ['type' => 'individual']) }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isReportsNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="التقارير">
                <i class="sidebar-icon fa-solid fa-chart-column text-[21px] {{ $isReportsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate">التقارير</span>
            </a>
            @endif

            {{-- 8. أدوات النظام --}}
            @php
                $toolsLandingRoute = $isSystemOwner ? route('users.index') : null;
            @endphp
            @if($toolsLandingRoute)
            <a href="{{ $toolsLandingRoute }}"
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isToolsNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="أدوات النظام">
                <i class="sidebar-icon fa-solid fa-gears text-[21px] {{ $isToolsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }} w-7 text-center shrink-0"></i>
                <span class="sidebar-text truncate sidebar-full-label">أدوات النظام</span>
                <span class="sidebar-text truncate sidebar-short-label">الأدوات</span>
            </a>
            @endif
        </nav>
