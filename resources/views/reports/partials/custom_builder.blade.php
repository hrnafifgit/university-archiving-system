@php
    $customUser = \App\Models\AppUser::current();
    $canCustomAcad = $customUser?->canAccessStaffType('academic') ?? true;
    $canCustomAdmin = $customUser?->canAccessStaffType('administrative') ?? true;
    $customStaffOptions = array_filter([
        'academic' => $canCustomAcad ? 'أكاديمي' : null,
        'administrative' => $canCustomAdmin ? 'إداري' : null,
        'dual' => ($canCustomAcad && $canCustomAdmin) ? 'مزدوج' : null,
        'hourly' => ($canCustomAcad || $canCustomAdmin) ? 'متعاقد' : null,
    ], static fn ($label) => $label !== null);

    $currentCustomStaff = (string) request('staff_type', '');
    $customColumnToFilter = [
        'staff_type' => 'staff_type',
        'gender' => 'gender',
        'appointment_basis' => 'appointment_basis',
        'faculty' => 'faculty_id',
        'dept' => 'department_id',
        'academic_rank' => 'rank_id',
        'academic_status' => 'status_id',
        'contract_status' => 'contract_status',
    ];
    $filterLabels = [
        'staff_type' => 'فئة الكادر',
        'gender' => 'الجنس',
        'appointment_basis' => 'الموقف الوظيفي',
        'faculty_id' => 'الكلية',
        'department_id' => 'القسم',
        'rank_id' => 'الرتبة',
        'status_id' => 'الحالة',
        'contract_status' => 'حالة العقد',
        'search' => 'بحث',
    ];
    $activeFiltersMap = [];
    foreach ($filterLabels as $fKey => $fLabel) {
        $fVal = trim((string) request($fKey, ''));
        if ($fVal !== '' && $fVal !== 'all') {
            $activeFiltersMap[$fKey] = [
                'label' => $fLabel,
                'value' => match ($fKey) {
                    'staff_type' => $customStaffOptions[$fVal] ?? $fVal,
                    'gender' => match ($fVal) {
                        'male' => 'ذكور',
                        'female' => 'إناث',
                        default => $fVal,
                    },
                    'faculty_id' => $faculties->firstWhere('organizational_unit_id', $fVal)?->unit_name_ar ?? $fVal,
                    'department_id' => $departments->firstWhere('organizational_unit_id', $fVal)?->unit_name_ar ?? $fVal,
                    'rank_id' => $ranks->firstWhere('academic_rank_id', $fVal)?->rank_name_ar ?? $fVal,
                    'status_id' => $statuses->firstWhere('employment_status_id', $fVal)?->status_name_ar ?? $fVal,
                    'contract_status' => match ($fVal) {
                        'active' => 'سارٍ',
                        'expired' => 'منتهٍ',
                        'upcoming' => 'قادم',
                        default => $fVal,
                    },
                    default => $fVal,
                },
            ];
        }
    }

    $hasActiveCustomFilters = ! empty($activeFiltersMap);
    $defaultCustomCols = [
        'serial',
        'employee_number',
        'full_name_ar',
        'gender',
        'appointment_basis',
        'faculty',
        'dept',
        'academic_rank',
        'academic_status',
    ];
    $isColumnsModified = $selectedColumns !== $defaultCustomCols;
    $canRemoveColumn = count($selectedColumns) > 1;
    $isCustomGenerated = (bool) ($hasGeneratedCustom ?? true);

    $customColumnGroups = [
        'البيانات الأساسية والشخصية' => [
            'icon' => 'fa-id-card',
            'keys' => ['serial', 'employee_number', 'national_id', 'full_name_ar', 'gender', 'date_of_birth', 'birth_governorate', 'place_of_birth', 'phone_number'],
        ],
        'البيانات الوظيفية والتعيين' => [
            'icon' => 'fa-briefcase',
            'keys' => ['staff_type', 'appointment_basis', 'first_appointment_date', 'appointing_authority', 'academic_appointment_date', 'faculty', 'dept', 'academic_status'],
        ],
        'المؤهلات والرتب العلمية' => [
            'icon' => 'fa-graduation-cap',
            'keys' => ['qualification_at_appointment', 'initial_rank', 'academic_rank', 'specialization', 'bachelor_date', 'master_date', 'phd_date'],
        ],
        'القرارات والوثائق والتنبيهات' => [
            'icon' => 'fa-gavel',
            'keys' => ['decision_number', 'decision_date', 'decision_status', 'doc_link', 'dual_role_conflict'],
        ],
        'بيانات التعاقد بالساعات' => [
            'icon' => 'fa-file-contract',
            'keys' => ['contractor_classification', 'first_contract_date', 'contract_number', 'weekly_hours', 'contract_start_date', 'contract_end_date', 'contract_status'],
        ],
    ];

    $customTitleScope = match (request('staff_type')) {
        'hourly' => 'تقرير بيانات المتعاقدين',
        'administrative' => 'تقرير بيانات الكادر الإداري',
        'dual' => 'تقرير بيانات الكادر المزدوج',
        'academic' => 'تقرير بيانات الكادر الأكاديمي',
        default => 'تقرير بيانات كادر الجامعة',
    };
@endphp

<div id="custom-builder-wrapper" class="flex-1 flex flex-col min-h-0 w-full max-w-full lg:overflow-hidden">

    {{-- نموذج خفي لإرسال الفلاتر والأعمدة المختارة من رأس الجدول --}}
    <form id="custom-builder-form"
          method="GET"
          action="{{ route('reports.index') }}"
          class="hidden print:hidden">
        <input type="hidden" name="type" value="custom_builder">
        <input type="hidden" name="generated" value="1">
        @if(request()->filled('search'))
            <input type="hidden" name="search" value="{{ request('search') }}" data-custom-hidden-filter="search">
        @endif
        @foreach($customColumnToFilter as $colKey => $paramName)
            @if(! in_array($colKey, $selectedColumns, true) && request()->filled($paramName) && request($paramName) !== 'all')
                <input type="hidden" name="{{ $paramName }}" value="{{ request($paramName) }}" data-custom-hidden-filter="{{ $paramName }}">
            @endif
        @endforeach
        <div id="custom-builder-selected-cols-inputs">
            @foreach($selectedColumns as $cKey)
                <input type="hidden" name="columns[]" value="{{ $cKey }}" data-selected-col-input="{{ $cKey }}">
            @endforeach
        </div>
    </form>

    @if($isCustomGenerated)
        {{-- الجدول فقط: كافة عمليات التصفية والتحكم في الأعمدة تتم مباشرة عبر رأس الجدول --}}
        <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col min-h-0 overflow-hidden print:border-none print:shadow-none print:rounded-none">

            {{-- الترويسة الرسمية للتقرير (تظهر في الطباعة فقط) --}}
            <div class="hidden print:block border-b-2 border-slate-800 pb-2 mb-2">
                <div class="flex items-center justify-between gap-3">
                    <div class="text-right text-[9px] font-bold text-slate-700 leading-relaxed">
                        <div class="font-black text-slate-900">الجمهورية اليمنية</div>
                        <div>جامعة إب — نيابة الشؤون الأكاديمية</div>
                        <div class="text-slate-500">مركز التقارير والإحصائيات</div>
                    </div>
                    <x-university-logo class="w-11 h-11 shrink-0" />
                    <div class="text-left text-[9px] font-mono text-slate-700 leading-relaxed">
                        <div>التاريخ: <span class="font-bold text-slate-900">{{ date('Y-m-d') }}</span></div>
                        <div>الجهة: <span class="font-bold text-slate-900">{{ $selectedFacultyName }}</span></div>
                        <div>عدد السجلات: <span class="font-bold text-slate-900">{{ $customTotalCount ?? count($customReportData) }}</span></div>
                    </div>
                </div>
                <h2 class="text-center text-xs font-black text-slate-900 mt-1.5">
                    {{ $customTitleScope }} — {{ $selectedFacultyName }}
                </h2>
            </div>

            {{-- شريط علوي رفيع للهاتف فقط لإدارة الأعمدة (الديسكتوب يستخدم رأس الجدول مباشرة) --}}
            <div class="md:hidden print:hidden px-2.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 shrink-0">
                <span class="text-xs font-bold text-slate-700">
                    الأعمدة: <span class="font-mono text-primary">{{ count($selectedColumns) }}</span>
                </span>
                <button type="button"
                        onclick="openCustomColumnsPopover(this)"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white border border-slate-300 text-xs font-bold text-slate-700 hover:border-primary/40 hover:text-primary cursor-pointer">
                    <i class="fa-solid fa-table-columns text-compact"></i>
                    <span>إدارة الأعمدة والتصفية</span>
                </button>
            </div>

            {{-- عرض البطاقات للهاتف --}}
            <div id="custom-builder-mobile-list" class="md:hidden print:hidden flex-1 overflow-y-auto p-2.5 space-y-2.5">
                @include('reports.partials._custom_builder_mobile_cards', [
                    'customReportData' => $customReportData,
                    'selectedColumns' => $selectedColumns,
                    'availableColumns' => $availableColumns,
                ])
            </div>

            {{-- الجدول الرئيسي (تمرير داخلي واحد فقط) --}}
            <div id="custom-scroll-container"
                 data-infinite-scroll
                 data-url="{{ route('reports.index') }}"
                 data-has-more="{{ ($customHasMore ?? false) ? '1' : '0' }}"
                 data-form-id="custom-builder-form"
                 data-tbody-id="custom-builder-tbody"
                 data-mobile-list-id="custom-builder-mobile-list"
                 data-spinner-id="custom-scroll-spinner"
                 data-count-id="custom-loaded-count"
                 data-cap-banner-id="custom-scroll-container-cap-banner"
                 class="hidden md:block print:block flex-1 overflow-auto no-scrollbar min-h-0 w-full">
                <table class="w-full text-right text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-800 font-bold sticky top-0 z-10 select-none text-compact border-b border-slate-300">
                        <tr class="divide-x divide-x-reverse divide-slate-200 whitespace-nowrap">
                            @foreach($selectedColumns as $cKey)
                                @php
                                    $isCenterHead = in_array($cKey, ['serial', 'employee_number', 'national_id', 'gender', 'date_of_birth', 'bachelor_date', 'master_date', 'phd_date', 'phone_number', 'first_appointment_date', 'academic_appointment_date', 'decision_date', 'contract_start_date', 'contract_end_date', 'first_contract_date', 'weekly_hours', 'contract_status', 'decision_status', 'dual_role_conflict'], true);
                                    $colLabel = $availableColumns[$cKey] ?? $cKey;
                                    $mappedFilterParam = $customColumnToFilter[$cKey] ?? null;
                                    $isColFiltered = $mappedFilterParam !== null && isset($activeFiltersMap[$mappedFilterParam]);
                                @endphp
                                <th class="py-2 px-2.5 border-b border-slate-300 transition-colors cursor-pointer hover:bg-slate-100/90 {{ $isColFiltered ? 'bg-primary/10 text-primary' : '' }} {{ $isCenterHead ? 'text-center' : 'text-right' }} {{ $cKey === 'serial' ? 'w-14' : '' }}">
                                    @if($cKey === 'staff_type')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="staff_type"
                                            form="custom-builder-form"
                                            :selected="$currentCustomStaff"
                                            :options="$customStaffOptions"
                                            allLabel="الكل"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @elseif($cKey === 'gender')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="gender"
                                            form="custom-builder-form"
                                            :selected="request('gender')"
                                            :options="['male' => 'ذكور', 'female' => 'إناث']"
                                            align="center"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @elseif($cKey === 'appointment_basis')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="appointment_basis"
                                            form="custom-builder-form"
                                            :selected="request('appointment_basis')"
                                            :options="collect($distinctAppointmentBases ?? [])->mapWithKeys(fn ($b) => [$b => $b])->all()"
                                            allLabel="كافة المواقف"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @elseif($cKey === 'faculty')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="faculty_id"
                                            form="custom-builder-form"
                                            :selected="request('faculty_id')"
                                            :options="$faculties->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                            allLabel="كافة الكليات"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @elseif($cKey === 'dept')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="department_id"
                                            form="custom-builder-form"
                                            :selected="request('department_id')"
                                            :options="$departments->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                            allLabel="كافة الأقسام"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @elseif($cKey === 'academic_rank')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="rank_id"
                                            form="custom-builder-form"
                                            :selected="request('rank_id')"
                                            :options="$ranks->pluck('rank_name_ar', 'academic_rank_id')->all()"
                                            allLabel="كافة الرتب"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @elseif($cKey === 'academic_status')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="status_id"
                                            form="custom-builder-form"
                                            :selected="request('status_id')"
                                            :options="$statuses->pluck('status_name_ar', 'employment_status_id')->all()"
                                            allLabel="كافة الحالات"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @elseif($cKey === 'contract_status')
                                        <x-excel-col-filter
                                            :label="$colLabel"
                                            name="contract_status"
                                            form="custom-builder-form"
                                            :selected="request('contract_status')"
                                            :options="['active' => 'سارٍ', 'expired' => 'منتهٍ', 'upcoming' => 'قادم']"
                                            allLabel="الكل"
                                            align="center"
                                            :alwaysVisible="true"
                                            :removable="$canRemoveColumn"
                                            :columnKey="$cKey" />
                                    @else
                                        <div class="inline-flex items-center gap-1 max-w-full {{ $isCenterHead ? 'justify-center' : 'justify-start' }}"
                                             data-col-menu
                                             data-col-key="{{ $cKey }}">
                                            <span class="truncate">{{ $colLabel }}</span>
                                            <button type="button"
                                                    data-col-menu-btn
                                                    aria-haspopup="menu"
                                                    aria-expanded="false"
                                                    title="خيارات العمود: {{ $colLabel }}"
                                                    class="inline-flex print:hidden items-center justify-center w-4.5 h-4.5 rounded border border-transparent bg-transparent hover:bg-slate-200/80 hover:border-slate-300 text-slate-400 hover:text-slate-700 transition shrink-0 cursor-pointer">
                                                <i class="fa-solid fa-caret-down text-[11px]" aria-hidden="true"></i>
                                            </button>

                                            <div data-col-menu-panel
                                                 role="menu"
                                                 class="hidden fixed z-[9985] w-48 max-w-[calc(100vw-1rem)] bg-white border border-slate-300 rounded-lg shadow-xl overflow-hidden text-right font-normal text-xs text-slate-800">
                                                <div class="px-2.5 py-2 bg-slate-50 border-b border-slate-200 font-bold text-slate-700 truncate">
                                                    {{ $colLabel }}
                                                </div>
                                                <div class="p-1 space-y-0.5">
                                                    @if($canRemoveColumn)
                                                        <button type="button"
                                                                role="menuitem"
                                                                data-col-action="remove"
                                                                data-col-key="{{ $cKey }}"
                                                                class="w-full text-right px-2 py-1.5 rounded flex items-center gap-2 text-2xs font-bold text-rose-600 hover:bg-rose-50 transition cursor-pointer">
                                                            <i class="fa-solid fa-eye-slash text-[10px] shrink-0"></i>
                                                            <span>إخفاء هذا العمود</span>
                                                        </button>
                                                    @endif
                                                    <button type="button"
                                                            role="menuitem"
                                                            data-col-action="manage"
                                                            class="w-full text-right px-2 py-1.5 rounded flex items-center gap-2 text-2xs font-bold text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                                                        <i class="fa-solid fa-table-columns text-[10px] text-primary shrink-0"></i>
                                                        <span>إدارة الأعمدة...</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </th>
                            @endforeach

                            {{-- زر إدارة الأعمدة (إضافة / حذف) مدمج داخل شريط رأس الجدول --}}
                            <th class="print:hidden w-12 py-1.5 px-1.5 border-b border-slate-300 text-center bg-slate-100/80">
                                <button type="button"
                                        id="btn-header-add-columns"
                                        onclick="openCustomColumnsPopover(this)"
                                        title="إضافة أو إزالة أعمدة الجدول"
                                        aria-haspopup="dialog"
                                        aria-expanded="false"
                                        class="inline-flex items-center justify-center gap-1 h-6 px-1.5 rounded border border-slate-300 bg-white text-primary hover:bg-primary hover:text-white hover:border-primary shadow-2xs transition cursor-pointer">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span class="sr-only">إدارة الأعمدة</span>
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="custom-builder-tbody" class="divide-y divide-slate-200 font-medium text-slate-800 text-compact">
                        @include('reports.partials._custom_builder_rows', ['customReportData' => $customReportData, 'selectedColumns' => $selectedColumns])
                    </tbody>
                </table>
            </div>

            <div id="custom-scroll-spinner" class="hidden py-1.5 text-center border-t border-slate-100 print:hidden shrink-0">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white border border-slate-200 shadow-xs text-2xs font-bold text-slate-600">
                    <span class="w-3 h-3 rounded-full border-2 border-slate-200 border-t-primary animate-spin"></span>
                    <span>جارٍ التحميل...</span>
                </span>
            </div>

            {{-- شريط حالة سفلي مدمج (يظهر عدد الأعمدة والسجلات + وسوم التصفية النشطة إن وُجدت) --}}
            <div class="print:hidden px-3 py-1.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-2xs-plus text-slate-600 shrink-0">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span>
                        الأعمدة: <strong class="font-mono text-slate-900">{{ count($selectedColumns) }}</strong>
                    </span>
                    <span class="text-slate-300">|</span>
                    <span>
                        المعروض: <strong id="custom-loaded-count" data-count-mode="number" class="font-mono text-slate-900">{{ count($customReportData) }}</strong>
                        /
                        <strong class="font-mono text-primary">{{ number_format((int) ($customTotalCount ?? count($customReportData))) }}</strong> سجل
                    </span>

                    @if($hasActiveCustomFilters)
                        <span class="text-slate-300">|</span>
                        <div class="flex flex-wrap items-center gap-1">
                            @foreach($activeFiltersMap as $fKey => $fMeta)
                                <button type="button"
                                        onclick="clearCustomFilter('{{ $fKey }}')"
                                        title="إزالة تصفية {{ $fMeta['label'] }}"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-primary/10 border border-primary/25 text-primary font-bold text-2xs hover:bg-rose-50 hover:border-rose-200 hover:text-rose-700 transition cursor-pointer">
                                    <span>{{ $fMeta['label'] }}: {{ \Illuminate\Support\Str::limit($fMeta['value'], 18) }}</span>
                                    <i class="fa-solid fa-xmark text-[9px]"></i>
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="button"
                            onclick="openCustomColumnsPopover(this)"
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded border border-slate-200 bg-white text-slate-700 hover:border-primary/40 hover:text-primary font-bold transition cursor-pointer">
                        <i class="fa-solid fa-table-columns text-[10px]"></i>
                        <span>الأعمدة</span>
                    </button>
                    @if($hasActiveCustomFilters)
                        <button type="button"
                                onclick="clearAllCustomFilters()"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 font-bold transition cursor-pointer">
                            <i class="fa-solid fa-filter-circle-xmark text-[10px]"></i>
                            <span>مسح التصفية</span>
                        </button>
                    @endif
                    @if($hasActiveCustomFilters || $isColumnsModified)
                        <a href="{{ route('reports.index', ['type' => 'custom_builder']) }}"
                           class="inline-flex items-center gap-1 px-2 py-0.5 rounded border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 font-bold transition">
                            <i class="fa-solid fa-rotate-left text-[10px]"></i>
                            <span>الافتراضي</span>
                        </a>
                    @endif
                </div>
            </div>

            <div class="print:hidden shrink-0 px-2 pb-1">
                <x-browse-cap-banner
                    bannerId="custom-scroll-container-cap-banner"
                    :capReached="$customCapReached ?? false"
                    :actualTotal="$customTotalCount ?? 0"
                    searchTarget="#subnav-search-form input[name='search']" />
            </div>

            {{-- تذييل التوقيعات الرسمية (يظهر عند الطباعة فقط) --}}
            <div class="hidden print:grid mt-4 pt-2 border-t border-slate-400 grid-cols-3 gap-4 text-center text-[9px] font-bold text-slate-800 break-inside-avoid">
                <div class="space-y-4">
                    <p>إعداد التقرير</p>
                    <p class="text-slate-400 font-mono">...........................</p>
                </div>
                <div class="space-y-4">
                    <p>مدير عام الشؤون الأكاديمية</p>
                    <p class="text-slate-400 font-mono">...........................</p>
                </div>
                <div class="space-y-4">
                    <p>نائب رئيس الجامعة للشؤون الأكاديمية</p>
                    <p class="text-slate-400 font-mono">...........................</p>
                </div>
            </div>
        </div>
    @endif

    {{-- نافذة اختيار وإدارة الأعمدة المنبثقة من رأس الجدول --}}
    <div id="custom-columns-popover"
         role="dialog"
         aria-label="إدارة أعمدة التقرير"
         class="hidden print:hidden fixed z-[9986] w-[340px] max-w-[calc(100vw-1rem)] bg-white border border-slate-300 rounded-lg shadow-2xl overflow-hidden text-right text-xs text-slate-800 flex flex-col max-h-[min(78vh,520px)]">
        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 shrink-0">
            <div class="flex items-center gap-1.5 font-extrabold text-slate-800">
                <i class="fa-solid fa-table-columns text-primary text-compact"></i>
                <span>إدارة أعمدة الجدول</span>
                <span id="custom-selected-count-badge" class="bg-primary text-white font-mono px-1.5 py-0.5 rounded-full text-2xs leading-none font-bold">{{ count($selectedColumns) }}</span>
            </div>
            <button type="button"
                    onclick="closeCustomColumnsPopover()"
                    class="w-6 h-6 inline-flex items-center justify-center rounded hover:bg-slate-200 text-slate-500 hover:text-slate-800 cursor-pointer"
                    aria-label="إغلاق">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="p-2 border-b border-slate-100 bg-white space-y-1.5 shrink-0">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-2xs pointer-events-none"></i>
                <input type="text"
                       id="custom-columns-search-input"
                       placeholder="ابحث عن عمود لإضافته أو إزالته..."
                       autocomplete="off"
                       oninput="filterCustomColumnsPopover(this.value)"
                       class="w-full h-7 pr-7 pl-2 bg-slate-50 border border-slate-200 rounded text-xs focus:bg-white focus:border-primary focus:outline-none">
            </div>
            <div class="flex items-center justify-between gap-1 text-2xs">
                <button type="button"
                        onclick="selectDefaultCustomColumns()"
                        class="flex-1 px-2 py-1 rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 font-bold text-slate-700 cursor-pointer">
                    الافتراضي
                </button>
                <button type="button"
                        onclick="setAllCustomColumns(true)"
                        class="flex-1 px-2 py-1 rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 font-bold text-slate-700 cursor-pointer">
                    تحديد الكل
                </button>
                <button type="button"
                        onclick="setAllCustomColumns(false)"
                        class="flex-1 px-2 py-1 rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 font-bold text-slate-600 cursor-pointer">
                    إلغاء الكل
                </button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-2 space-y-2">
            @foreach($customColumnGroups as $groupLabel => $groupMeta)
                @php
                    $groupKeys = array_values(array_filter($groupMeta['keys'], fn ($k) => isset($availableColumns[$k])));
                @endphp
                @if(! empty($groupKeys))
                    <fieldset data-col-group class="border border-slate-200 rounded-md bg-slate-50/40 overflow-hidden">
                        <div class="px-2 py-1 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-1.5">
                            <span class="flex items-center gap-1.5 text-2xs font-extrabold text-slate-800 truncate">
                                <i class="fa-solid {{ $groupMeta['icon'] }} text-slate-500 text-[10px]"></i>
                                <span class="truncate">{{ $groupLabel }}</span>
                            </span>
                            <button type="button"
                                    onclick="toggleCustomColGroup(this)"
                                    class="text-2xs font-bold text-primary hover:underline cursor-pointer shrink-0">
                                الكل
                            </button>
                        </div>
                        <div class="p-1.5 grid grid-cols-1 gap-1">
                            @foreach($groupKeys as $cKey)
                                @php $cLabel = $availableColumns[$cKey]; @endphp
                                <label data-col-item="{{ mb_strtolower($cLabel . ' ' . $cKey) }}"
                                       class="flex items-center justify-between gap-2 px-2 py-1 rounded bg-white border border-slate-200 hover:border-primary/40 hover:bg-slate-50 cursor-pointer transition select-none text-2xs font-semibold text-slate-800">
                                    <span class="inline-flex items-center gap-1.5 min-w-0">
                                        <input type="checkbox"
                                               value="{{ $cKey }}"
                                               onchange="updateColumnsCount()"
                                               class="cb-col-check w-3.5 h-3.5 accent-primary rounded cursor-pointer shrink-0"
                                               {{ in_array($cKey, $selectedColumns, true) ? 'checked' : '' }}>
                                        <span class="truncate">{{ $cLabel }}</span>
                                    </span>
                                    @if(isset($customColumnToFilter[$cKey]))
                                        <i class="fa-solid fa-filter text-[9px] text-primary/60 shrink-0" title="قابل للتصفية من رأس الجدول"></i>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
            @endforeach
        </div>

        <div class="px-2.5 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-2 shrink-0">
            <span id="custom-columns-popover-hint" class="text-2xs text-slate-500">اختر عموداً واحداً على الأقل</span>
            <div class="flex items-center gap-1.5">
                <button type="button"
                        onclick="closeCustomColumnsPopover()"
                        class="px-2.5 py-1 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 text-2xs font-bold cursor-pointer">
                    إلغاء
                </button>
                <button type="button"
                        id="btn-apply-custom-columns"
                        onclick="applyCustomColumnsPopover()"
                        class="px-3 py-1 rounded bg-primary text-white hover:bg-primary-dark text-2xs font-bold shadow-2xs cursor-pointer">
                    تطبيق الأعمدة
                </button>
            </div>
        </div>
    </div>

</div>
