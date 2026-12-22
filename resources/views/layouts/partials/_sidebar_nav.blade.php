        <!-- روابط القائمة الجانبية الرئيسية (بدون قوائم فرعية منسدلة؛ الفروع تظهر في الهيدر الثابت) -->
        <nav id="system-sidebar-nav" 
             class="flex-1 overflow-y-auto py-2.5 px-2 space-y-1 font-semibold text-xs lg:text-body-sm text-gray-700">

            {{-- 1. الرئيسية --}}
            @if($canViewDashboard)
            <a href="{{ route('dashboard') }}"
               data-nav-tab="dashboard"
               @if(request()->routeIs('dashboard')) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ request()->routeIs('dashboard') ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الرئيسية">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-chart-pie text-[21px] {{ request()->routeIs('dashboard') ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-dot="dashboard" class="hidden absolute -top-0.5 -left-0.5 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-white" title="توجد تحديثات جديدة"></span>
                </span>
                <span class="sidebar-text truncate">الرئيسية</span>
            </a>
            @endif

            {{-- 2. الكادر --}}
            @if($canViewEmployeesNav)
            <a href="{{ route('employees.index') }}"
               data-nav-tab="employees"
               @if($isEmployeesNavActive) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isEmployeesNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الكادر">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-people-group text-[21px] {{ $isEmployeesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-dot="employees" class="hidden absolute -top-0.5 -left-0.5 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-white" title="توجد تحديثات جديدة"></span>
                </span>
                <span class="sidebar-text truncate">الكادر</span>
            </a>
            @endif

            {{-- 3. الشؤون القانونية --}}
            @if($canViewDecisionsNav)
            <a href="{{ route('decisions.index') }}"
               data-nav-tab="decisions"
               @if($isDecisionsNavActive) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isDecisionsNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الشؤون القانونية">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-scale-balanced text-[21px] {{ $isDecisionsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-dot="decisions" class="hidden absolute -top-0.5 -left-0.5 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-white" title="توجد تحديثات جديدة"></span>
                </span>
                <span class="sidebar-text truncate sidebar-full-label">الشؤون القانونية</span>
                <span class="sidebar-text truncate sidebar-short-label">القانونية</span>
            </a>
            @endif

            {{-- 4. الأرشيف --}}
            @if($canViewArchiveNav)
            <a href="{{ route('archive.index') }}"
               data-nav-tab="archive"
               @if($isArchiveNavActive) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isArchiveNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الأرشيف">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-box-archive text-[21px] {{ $isArchiveNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-dot="archive" class="hidden absolute -top-0.5 -left-0.5 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-white" title="توجد تحديثات جديدة"></span>
                </span>
                <span class="sidebar-text truncate">الأرشيف</span>
            </a>
            @endif

            {{-- 5. الهيكل التنظيمي --}}
            @if($canViewMasterNav)
            <a href="{{ route('master_data.index') }}"
               data-nav-tab="master_data"
               @if($isMasterNavActive) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isMasterNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الهيكل التنظيمي">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-sitemap text-[21px] {{ $isMasterNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-dot="master_data" class="hidden absolute -top-0.5 -left-0.5 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-white" title="توجد تحديثات جديدة"></span>
                </span>
                <span class="sidebar-text truncate sidebar-full-label">الهيكل التنظيمي</span>
                <span class="sidebar-text truncate sidebar-short-label">الهيكل</span>
            </a>
            @endif

            {{-- 6. الاعتمادات --}}
            @if($canViewChangesNav)
            @php
                $navAuthUser = \App\Models\AppUser::current();
                $pendingApprovalsBadge = $navAuthUser ? \App\Services\WorkflowService::pendingApprovalsCountForUser($navAuthUser) : 0;
            @endphp
            <a href="{{ route('change_requests.index') }}"
               data-nav-tab="change_requests"
               @if($isChangesNavActive) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isChangesNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الاعتمادات">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-file-circle-check text-[21px] {{ $isChangesNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-badge="change_requests"
                          class="{{ $pendingApprovalsBadge > 0 ? '' : 'hidden' }} absolute -top-1.5 -left-2 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-extrabold leading-none flex items-center justify-center ring-2 ring-white"
                          title="طلبات بانتظار اعتمادك ({{ $pendingApprovalsBadge }})">{{ $pendingApprovalsBadge > 99 ? '99+' : $pendingApprovalsBadge }}</span>
                </span>
                <span class="sidebar-text truncate">الاعتمادات</span>
            </a>
            @endif

            {{-- 7. التقارير --}}
            @if($canViewReportsNav)
            <a href="{{ route('reports.index', ['type' => 'individual']) }}"
               data-nav-tab="reports"
               @if($isReportsNavActive) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isReportsNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="التقارير">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-chart-column text-[21px] {{ $isReportsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-dot="reports" class="hidden absolute -top-0.5 -left-0.5 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-white" title="توجد تحديثات جديدة"></span>
                </span>
                <span class="sidebar-text truncate">التقارير</span>
            </a>
            @endif

            {{-- 8. أدوات النظام --}}
            @php
                $toolsLandingRoute = $toolsLandingRoute ?? ($isSystemOwner ? route('users.index') : null);
            @endphp
            @if($toolsLandingRoute)
            <a href="{{ $toolsLandingRoute }}"
               data-nav-tab="tools"
               @if($isToolsNavActive) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isToolsNavActive ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الإعدادات">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-gears text-[21px] {{ $isToolsNavActive ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    <span data-nav-dot="tools" class="hidden absolute -top-0.5 -left-0.5 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-white" title="توجد تحديثات جديدة"></span>
                </span>
                <span class="sidebar-text truncate sidebar-full-label">الإعدادات</span>
                <span class="sidebar-text truncate sidebar-short-label">الإعدادات</span>
            </a>
            @endif

            {{-- الملف الشخصي يظهر مباشرة ومستقلاً لكل مستخدم مرتبط بملف كادر ومصرح له بـ profile.view --}}
            @if($canViewProfileNav ?? false)
            <a href="{{ route('profile.self') }}"
               data-nav-tab="profile"
               @if($isOwnProfileRoute) data-nav-active="1" @endif
               class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                      {{ $isOwnProfileRoute ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
               title="الملف الشخصي">
                <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                    <i class="sidebar-icon fa-solid fa-id-badge text-[21px] {{ $isOwnProfileRoute ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                </span>
                <span class="sidebar-text truncate sidebar-full-label">الملف الشخصي</span>
                <span class="sidebar-text truncate sidebar-short-label">ملفي</span>
            </a>
            @endif

            {{-- عرض ضبط الحساب كتبويب مباشر عند وجود أقل من 3 تبويبات --}}
            @if($showAccountLinksInline ?? false)
                <a href="{{ route('account.show') }}"
                   data-nav-tab="account"
                   @if(request()->routeIs('account.*')) data-nav-active="1" @endif
                   class="sidebar-btn-wrapper flex items-center gap-2.5 px-3 py-2 leading-5 rounded-lg transition-colors group
                          {{ request()->routeIs('account.*') ? 'bg-gold/10 text-dark font-bold' : 'text-gray-700 hover:bg-slate-50 hover:text-primary' }}"
                   title="ضبط الحساب">
                    <span class="relative inline-flex items-center justify-center w-7 shrink-0">
                        <i class="sidebar-icon fa-solid fa-gear text-[21px] {{ request()->routeIs('account.*') ? 'text-gold' : 'text-slate-400 group-hover:text-primary' }}"></i>
                    </span>
                    <span class="sidebar-text truncate sidebar-full-label">ضبط الحساب</span>
                    <span class="sidebar-text truncate sidebar-short-label">الحساب</span>
                </a>
            @endif
        </nav>
