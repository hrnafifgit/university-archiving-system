@php
    $activeReportType = request('type', 'individual');
    $isMatricesActive = request()->routeIs('reports.index') && $activeReportType === 'matrices';
    $activeMatrixCode = request('matrix', 'eh2');
    $subnavItems = [];
    $subnavTitle = 'لوحة التحكم';
    $subnavIcon = 'fa-chart-pie';

    $canEmployees = $canViewEmployeesNav ?? false;
    $canDecisions = $canViewDecisionsNav ?? false;
    $canReports   = $canViewReportsNav ?? false;
    $canArchive   = $canViewArchiveNav ?? false;

    if ($isEmployeesNavActive && $canEmployees) {
        $subnavTitle = 'الكادر';
        $subnavIcon = 'fa-users';
        $subnavItems[] = [
            'label' => 'السجل',
            'icon' => 'fa-table-list',
            'url' => route('employees.index'),
            'active' => request()->routeIs('employees.index'),
        ];
        if ($isAdmin || in_array('employees.create', $perms)) {
            $subnavItems[] = [
                'label' => 'استيراد',
                'icon' => 'fa-file-excel',
                'url' => route('employees.import.index'),
                'active' => request()->routeIs('employees.import.*'),
            ];
        }
    } elseif ($isDecisionsNavActive && $canDecisions) {
        $subnavTitle = 'الشؤون القانونية';
        $subnavIcon = 'fa-file-signature';
        $subnavItems[] = [
            'label' => 'السجل',
            'icon' => 'fa-gavel',
            'url' => route('decisions.index'),
            'active' => request()->routeIs('decisions.index'),
        ];
        if ($isAdmin || in_array('decisions.create', $perms)) {
            $subnavItems[] = [
                'label' => 'إصدار',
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
                'label' => 'الحالة',
                'icon' => 'fa-id-card',
                'url' => route('reports.index', ['type' => 'individual']),
                'active' => request()->routeIs('reports.index') && $activeReportType === 'individual',
            ],
            [
                'label' => 'الكشف',
                'icon' => 'fa-table-list',
                'url' => route('reports.index', ['type' => 'roster_19']),
                'active' => request()->routeIs('reports.index') && $activeReportType === 'roster_19',
            ],
            [
                'label' => 'مخصص',
                'icon' => 'fa-sliders',
                'url' => route('reports.index', ['type' => 'custom_builder']),
                'active' => request()->routeIs('reports.index') && $activeReportType === 'custom_builder',
            ],
            [
                'label' => 'إحصائيات',
                'icon' => 'fa-chart-column',
                'url' => route('reports.index', ['type' => 'matrices', 'matrix' => 'eh2']),
                'active' => $isMatricesActive,
            ],
        ];
        if ($isAdmin || in_array('decisions.export', $perms) || in_array('reports.view', $perms)) {
            $subnavItems[] = [
                'label' => 'العقود',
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
    } elseif ($isToolsNavActive) {
        $subnavTitle = 'أدوات النظام';
        $subnavIcon = 'fa-sliders';
        if ($isAdmin || in_array('users.view', $perms)) {
            $subnavItems[] = [
                'id' => 'tab-btn-users',
                'label' => 'المستخدمون',
                'icon' => 'fa-users-gear',
                'url' => route('users.index', ['tab' => 'users']),
                'active' => request()->routeIs('users.*') && request('tab', 'users') !== 'matrix',
            ];
        }
        if ($isAdmin || in_array('roles.view', $perms) || in_array('roles.update', $perms) || in_array('users.update', $perms)) {
            $subnavItems[] = [
                'id' => 'tab-btn-matrix',
                'label' => 'الصلاحيات',
                'icon' => 'fa-table-cells',
                'url' => route('users.index', ['tab' => 'matrix']),
                'active' => request()->routeIs('users.*') && request('tab') === 'matrix',
            ];
        }
        if ($isAdmin || in_array('audit_logs.view', $perms)) {
            $subnavItems[] = [
                'label' => 'التدقيق',
                'icon' => 'fa-clipboard-list',
                'url' => route('audit_logs.index'),
                'active' => request()->routeIs('audit_logs.*'),
            ];
            $subnavItems[] = [
                'label' => 'النسخ',
                'icon' => 'fa-database',
                'url' => route('maintenance.backups.index'),
                'active' => request()->routeIs('maintenance.backups.*'),
            ];
            $subnavItems[] = [
                'label' => 'النظام',
                'icon' => 'fa-heart-pulse',
                'url' => route('maintenance.system.index'),
                'active' => request()->routeIs('maintenance.system.*'),
            ];
        }
    } elseif ($isChangesNavActive) {
        $subnavTitle = 'الاعتمادات';
        $subnavIcon = 'fa-code-pull-request';
        $crHasFilter = request()->filled('status') || request()->filled('request_type') || request()->filled('search') || request()->filled('sla');
        $crQueue = request('queue', (($isSelf ?? false) || $crHasFilter) ? 'all' : 'my_turn');
        $crStatus = request('status');

        if (! ($isSelf ?? false)) {
            $subnavItems[] = [
                'label' => 'بانتظاري',
                'icon' => 'fa-clock',
                'url' => route('change_requests.index', ['queue' => 'my_turn']),
                'active' => $crQueue === 'my_turn' && empty($crStatus),
            ];
        }
        $subnavItems[] = [
            'label' => 'الكل',
            'icon' => 'fa-table-list',
            'url' => route('change_requests.index', ['queue' => 'all']),
            'active' => $crQueue === 'all' && empty($crStatus),
        ];
        $subnavItems[] = [
            'label' => 'المعتمدة',
            'icon' => 'fa-circle-check',
            'url' => route('change_requests.index', ['queue' => 'all', 'status' => 'applied']),
            'active' => $crStatus === 'applied',
        ];
        $subnavItems[] = [
            'label' => 'المرفوضة',
            'icon' => 'fa-circle-xmark',
            'url' => route('change_requests.index', ['queue' => 'all', 'status' => 'rejected']),
            'active' => $crStatus === 'rejected',
        ];
    } elseif ($isMasterNavActive) {
        $subnavTitle = 'الهيكل التنظيمي';
        $subnavIcon = 'fa-sitemap';
    } elseif ($isOwnProfileRoute) {
        $subnavTitle = 'الملف الشخصي';
        $subnavIcon = 'fa-user';
    } elseif (request()->routeIs('alerts.*')) {
        $subnavTitle = 'الإشعارات والتنبيهات';
        $subnavIcon = 'fa-bell';
    } elseif (request()->routeIs('account.*')) {
        $subnavTitle = 'إعدادات الحساب والأمان';
        $subnavIcon = 'fa-shield-halved';
    } elseif (request()->routeIs('dashboard')) {
        $subnavTitle = ($isSelf && ! ($canViewDashboard ?? false)) ? 'بوابة الكادر الذاتية' : 'لوحة المؤشرات الرئيسية';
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
@endphp

@if(!empty($subnavItems) || $isMasterNavActive || $isChangesNavActive || request()->routeIs('alerts.*'))
<div id="system-subnav-header" class="bg-white border-b border-slate-200 px-2.5 py-1.5 md:px-4 shrink-0 select-none print:hidden">
    <div id="system-subnav-content">
        <div class="flex flex-wrap items-center justify-between gap-1.5 md:gap-2">
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar min-w-0 max-w-full">
                @if(!empty($subnavItems))
                    <nav class="flex items-center gap-1 sm:gap-1.5" aria-label="التنقل الفرعي">
                        @foreach($subnavItems as $item)
                            <a @if(!empty($item['id'])) id="{{ $item['id'] }}" @endif
                               href="{{ $item['url'] }}"
                               class="h-7 md:h-8 px-2.5 rounded-md font-bold transition inline-flex flex-row items-center justify-center gap-1.5 whitespace-nowrap shrink-0 {{ $item['active'] ? 'bg-primary text-white shadow-2xs' : 'bg-slate-100/70 md:bg-transparent text-slate-600 hover:bg-slate-100 hover:text-primary' }}">
                                <i class="fa-solid {{ $item['icon'] }} text-[11px] md:text-xs {{ $item['active'] ? 'text-white' : 'text-slate-500' }}"></i>
                                <span class="text-[11px] md:text-xs leading-none">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </nav>
                @elseif($isMasterNavActive || $isChangesNavActive)
                    <div class="inline-flex items-center gap-2 px-1 md:px-2.5 py-1 text-primary font-extrabold text-xs md:text-sm whitespace-nowrap">
                        <i class="fa-solid {{ $subnavIcon }} text-slate-500"></i>
                        <span>{{ $subnavTitle }}</span>
                    </div>
                @endif
            </div>

            @hasSection('subnav_actions')
                <div @if($isMasterNavActive) id="master-data-structure-actions" @endif
                     class="flex flex-wrap items-center justify-end gap-1.5 grow max-w-full min-w-0">
                    @yield('subnav_actions')
                </div>
            @endif
        </div>

        @hasSection('subnav_secondary_actions')
            <div id="system-subnav-secondary"
                 class="border-t border-slate-100 py-1 flex flex-wrap items-center justify-end gap-1.5 min-h-10 {{ request('tab') === 'matrix' && request('mode', 'roles') !== 'roles' ? '' : 'hidden' }}">
                @yield('subnav_secondary_actions')
            </div>
        @endif

        @if($isMatricesActive)
            <div id="submenu-reports-matrices" class="border-t border-slate-100 py-1 flex items-center gap-1.5 overflow-x-auto no-scrollbar">
                @foreach($matrixHeaderItems as $mCode => $mMeta)
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => $mCode]) }}"
                       class="px-2 py-1 rounded-md font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 {{ $activeMatrixCode === $mCode ? 'bg-gold/15 text-dark border border-gold/50' : 'text-slate-600 hover:bg-slate-100 hover:text-primary border border-transparent' }}">
                        <i class="fa-solid {{ $mMeta['icon'] }} text-xs {{ $activeMatrixCode === $mCode ? 'text-gold' : 'text-slate-500' }}"></i>
                        <span class="text-micro-plus leading-tight">{{ $mMeta['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endif
