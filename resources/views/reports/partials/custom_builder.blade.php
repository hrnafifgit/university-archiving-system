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
    $allColumnKeys = array_keys($availableColumns);
    $selectedSet = array_flip($selectedColumns ?? []);
    $defaultColumnsList = $defaultCustomColumns ?? $allColumnKeys;
    $isCustomGenerated = (bool) ($hasGeneratedCustom ?? true);

    $customTitleScope = match (request('staff_type')) {
        'hourly' => 'تقرير بيانات المتعاقدين',
        'administrative' => 'تقرير بيانات الكادر الإداري',
        'dual' => 'تقرير بيانات الكادر المزدوج',
        'academic' => 'تقرير بيانات الكادر الأكاديمي',
        default => 'تقرير بيانات كادر الجامعة',
    };

    $columnGroupDefs = [
        'personal' => [
            'label' => 'البيانات الشخصية',
            'icon' => 'fa-id-card',
            'keys' => ['serial', 'employee_number', 'national_id', 'full_name_ar', 'gender', 'date_of_birth', 'birth_governorate', 'place_of_birth', 'phone_number'],
        ],
        'job' => [
            'label' => 'التعيين والموقع',
            'icon' => 'fa-briefcase',
            'keys' => ['staff_type', 'appointment_basis', 'first_appointment_date', 'appointing_authority', 'academic_appointment_date', 'faculty', 'dept', 'academic_rank', 'academic_status', 'dual_role_conflict'],
        ],
        'qualifications' => [
            'label' => 'المؤهلات والتخصص',
            'icon' => 'fa-graduation-cap',
            'keys' => ['qualification_at_appointment', 'initial_rank', 'specialization', 'bachelor_date', 'master_date', 'phd_date'],
        ],
        'decisions' => [
            'label' => 'القرارات والمرفقات',
            'icon' => 'fa-gavel',
            'keys' => ['decision_number', 'decision_date', 'decision_status', 'doc_link'],
        ],
        'contracts' => [
            'label' => 'العقود',
            'icon' => 'fa-file-signature',
            'keys' => ['contractor_classification', 'first_contract_date', 'contract_number', 'weekly_hours', 'contract_start_date', 'contract_end_date', 'contract_status'],
        ],
    ];
    $assignedKeys = [];
    $columnGroups = [];
    foreach ($columnGroupDefs as $gKey => $gDef) {
        $gCols = [];
        foreach ($gDef['keys'] as $colKey) {
            if (isset($availableColumns[$colKey])) {
                $gCols[$colKey] = $availableColumns[$colKey];
                $assignedKeys[$colKey] = true;
            }
        }
        if (! empty($gCols)) {
            $columnGroups[$gKey] = [
                'label' => $gDef['label'],
                'icon' => $gDef['icon'],
                'columns' => $gCols,
                'selected_count' => count(array_intersect_key($gCols, $selectedSet)),
            ];
        }
    }
    $extraCols = array_diff_key($availableColumns, $assignedKeys);
    if (! empty($extraCols)) {
        $columnGroups['other'] = [
            'label' => 'أخرى',
            'icon' => 'fa-ellipsis',
            'columns' => $extraCols,
            'selected_count' => count(array_intersect_key($extraCols, $selectedSet)),
        ];
    }
@endphp

<div id="custom-builder-wrapper" class="flex-1 flex flex-col min-h-0 w-full max-w-full overflow-hidden gap-1.5">

    {{-- نموذج خفي لإرسال الفلاتر والبحث والأعمدة المحددة --}}
    <form id="custom-builder-form"
          method="GET"
          action="{{ route('reports.index') }}"
          class="hidden print:hidden">
        <input type="hidden" name="type" value="custom_builder">
        <input type="hidden" name="generated" value="1">
        @if(request()->filled('search'))
            <input type="hidden" name="search" value="{{ request('search') }}" data-custom-hidden-filter="search">
        @endif
        <div id="custom-builder-columns-hidden">
            @foreach($selectedColumns as $sCol)
                <input type="hidden" name="columns[]" value="{{ $sCol }}" data-custom-hidden-column>
            @endforeach
        </div>
    </form>

    {{-- شريط تبويبات حزم الأعمدة (Checkboxes تظهر أسفل التبويب المحدد) --}}
    <section id="custom-columns-selector-bar"
             data-default-columns="{{ implode(',', $defaultColumnsList) }}"
             class="shrink-0 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-2xs print:hidden"
             aria-label="تحديد أعمدة التقرير المخصص">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1 overflow-x-auto no-scrollbar max-w-full py-0.5" role="tablist" aria-label="حزم أعمدة التقرير">
                @foreach($columnGroups as $gKey => $group)
                    <button type="button"
                            role="tab"
                            aria-selected="false"
                            aria-expanded="false"
                            aria-controls="custom-col-panel-{{ $gKey }}"
                            data-custom-col-group-tab="{{ $gKey }}"
                            class="group inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-[11px] font-bold whitespace-nowrap transition cursor-pointer shrink-0">
                        <i class="fa-solid {{ $group['icon'] }} text-[10px] opacity-80" aria-hidden="true"></i>
                        <span>{{ $group['label'] }}</span>
                        <span data-custom-col-group-count="{{ $gKey }}"
                              class="px-1.5 py-0.2 rounded-full font-mono text-[10px] leading-tight {{ $group['selected_count'] > 0 ? 'bg-primary/10 text-primary' : 'bg-slate-200/80 text-slate-500' }}">
                            {{ $group['selected_count'] }}/{{ count($group['columns']) }}
                        </span>
                        <i class="fa-solid fa-chevron-down text-[9px] text-slate-400 transition-transform duration-200 group-aria-expanded:rotate-180 group-aria-expanded:text-primary" aria-hidden="true"></i>
                    </button>
                @endforeach
            </div>

            <div class="flex items-center gap-1.5 text-2xs shrink-0">
                <span id="custom-selected-cols-count"
                      class="px-1.5 py-0.5 rounded bg-primary-surface text-primary border border-primary/20 font-mono text-2xs font-extrabold">
                    {{ count($selectedColumns) }} / {{ count($availableColumns) }}
                </span>
                <button type="button"
                        data-custom-cols-select-all
                        class="px-2 py-1 rounded-md border border-slate-200 bg-slate-50 hover:bg-primary-surface hover:border-primary/30 hover:text-primary font-bold text-slate-700 transition cursor-pointer">
                    تحديد الكل
                </button>
                <button type="button"
                        data-custom-cols-reset-default
                        class="px-2 py-1 rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-100 font-bold text-slate-600 transition cursor-pointer">
                    الافتراضي
                </button>
            </div>
        </div>

        @foreach($columnGroups as $gKey => $group)
            <div id="custom-col-panel-{{ $gKey }}"
                 role="tabpanel"
                 data-custom-col-group-panel="{{ $gKey }}"
                 class="hidden pt-2 mt-1.5 border-t border-slate-100">
                <div class="flex flex-wrap gap-1.5 max-h-24 md:max-h-28 overflow-y-auto no-scrollbar">
                    @foreach($group['columns'] as $cKey => $cLabel)
                        @php $isChecked = isset($selectedSet[$cKey]); @endphp
                        <label data-custom-col-chip="{{ $cKey }}"
                               class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md border text-[11px] font-semibold select-none cursor-pointer transition {{ $isChecked ? 'bg-primary-surface border-primary/40 text-primary' : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100' }}">
                            <input type="checkbox"
                                   value="{{ $cKey }}"
                                   data-custom-col-checkbox="{{ $cKey }}"
                                   {{ $isChecked ? 'checked' : '' }}
                                   class="w-3.5 h-3.5 rounded accent-primary cursor-pointer shrink-0">
                            <span class="whitespace-nowrap">{{ $cLabel }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </section>

    @if($isCustomGenerated)
        <div class="flex-1 flex flex-col min-h-0 overflow-hidden bg-white md:bg-[#c9d3db] rounded-xs border border-slate-300 relative print:bg-white print:border-none print:rounded-none">

            {{-- مساحة معاينة التقرير: تمرير سلس بالحجم المقروء على الهاتف، ومعاينة ورقة أفقية بالتكبير/التصغير على الكمبيوتر --}}
            <div id="report-preview-container"
                 data-allow-zoom="true"
                 data-infinite-scroll
                 data-infinite-self-scroll="1"
                 data-url="{{ route('reports.index') }}"
                 data-has-more="{{ ($customHasMore ?? false) ? '1' : '0' }}"
                 data-form-id="custom-builder-form"
                 data-tbody-id="custom-builder-tbody"
                 data-spinner-id="custom-scroll-spinner"
                 data-cap-banner-id="custom-scroll-container-cap-banner"
                 dir="ltr"
                 class="mobile-native-container block print:!block isolate flex-1 overflow-auto min-h-0 relative p-0 md:p-3 print:p-0 print:overflow-visible w-full max-w-full"
                 style="-webkit-overflow-scrolling: touch; overscroll-behavior: contain;">
                <div id="a4-zoom-sizer">
                    <div id="a4-paper"
                         dir="rtl"
                         class="report-sheet-canvas matrices-desktop-sheet mobile-native-table a4-landscape-sheet a4-landscape-fluid bg-white md:border md:border-slate-300 md:shadow-lg p-1.5 md:p-3 print:border-none print:shadow-none print:p-0 print:w-full print:min-w-0 shrink-0">

                        {{-- الترويسة الرسمية للتقرير (تظهر في الطباعة فقط) --}}
                        <div class="hidden print:block border-b-2 border-primary pb-2 mb-2 px-1">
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
                            <h2 class="text-center text-xs font-black text-primary mt-1.5">
                                {{ $customTitleScope }} — {{ $selectedFacultyName }}
                            </h2>
                        </div>

                        <table id="custom-builder-table"
                               class="w-full text-right text-2xs border-collapse whitespace-nowrap">
                            <thead class="bg-primary text-white font-bold sticky top-0 z-10 select-none">
                                <tr>
                                    @foreach($availableColumns as $cKey => $colLabel)
                                        @php
                                            $isCenterHead = in_array($cKey, ['serial', 'employee_number', 'national_id', 'gender', 'date_of_birth', 'bachelor_date', 'master_date', 'phd_date', 'phone_number', 'first_appointment_date', 'academic_appointment_date', 'decision_date', 'contract_start_date', 'contract_end_date', 'first_contract_date', 'weekly_hours', 'contract_status', 'decision_status', 'dual_role_conflict'], true);
                                            $mappedFilterParam = $customColumnToFilter[$cKey] ?? null;
                                            $isVisible = isset($selectedSet[$cKey]);
                                        @endphp
                                        <th data-col-key="{{ $cKey }}"
                                            data-col-label="{{ $colLabel }}"
                                            class="py-1.5 px-2 border border-primary-dark {{ $mappedFilterParam ? 'cursor-pointer' : '' }} {{ $isCenterHead ? 'text-center' : 'text-right' }} {{ $cKey === 'serial' ? 'w-14' : '' }} {{ $isVisible ? '' : 'hidden' }}">
                                            <div class="inline-flex items-center gap-1 max-w-full {{ $isCenterHead ? 'justify-center' : 'justify-start' }}">
                                                @if($cKey === 'staff_type')
                                                    <x-excel-col-filter
                                                        :label="$colLabel"
                                                        name="staff_type"
                                                        form="custom-builder-form"
                                                        :selected="$currentCustomStaff"
                                                        :options="$customStaffOptions"
                                                        allLabel="الكل"
                                                        :alwaysVisible="true"
                                                        :removable="false" />
                                                @elseif($cKey === 'gender')
                                                    <x-excel-col-filter
                                                        :label="$colLabel"
                                                        name="gender"
                                                        form="custom-builder-form"
                                                        :selected="request('gender')"
                                                        :options="['male' => 'ذكور', 'female' => 'إناث']"
                                                        align="center"
                                                        :alwaysVisible="true"
                                                        :removable="false" />
                                                @elseif($cKey === 'appointment_basis')
                                                    <x-excel-col-filter
                                                        :label="$colLabel"
                                                        name="appointment_basis"
                                                        form="custom-builder-form"
                                                        :selected="request('appointment_basis')"
                                                        :options="collect($distinctAppointmentBases ?? [])->mapWithKeys(fn ($b) => [$b => $b])->all()"
                                                        allLabel="كافة المواقف"
                                                        :alwaysVisible="true"
                                                        :removable="false" />
                                                @elseif($cKey === 'faculty')
                                                    <x-excel-col-filter
                                                        :label="$colLabel"
                                                        name="faculty_id"
                                                        form="custom-builder-form"
                                                        :selected="request('faculty_id')"
                                                        :options="$faculties->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                                        allLabel="كافة الكليات"
                                                        :alwaysVisible="true"
                                                        :removable="false" />
                                                @elseif($cKey === 'dept')
                                                    <x-excel-col-filter
                                                        :label="$colLabel"
                                                        name="department_id"
                                                        form="custom-builder-form"
                                                        :selected="request('department_id')"
                                                        :options="$departments->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                                        allLabel="كافة الأقسام"
                                                        :alwaysVisible="true"
                                                        :removable="false" />
                                                @elseif($cKey === 'academic_rank')
                                                    <x-excel-col-filter
                                                        :label="$colLabel"
                                                        name="rank_id"
                                                        form="custom-builder-form"
                                                        :selected="request('rank_id')"
                                                        :options="$ranks->pluck('rank_name_ar', 'academic_rank_id')->all()"
                                                        allLabel="كافة الرتب"
                                                        :alwaysVisible="true"
                                                        :removable="false" />
                                                @elseif($cKey === 'academic_status')
                                                    <x-excel-col-filter
                                                        :label="$colLabel"
                                                        name="status_id"
                                                        form="custom-builder-form"
                                                        :selected="request('status_id')"
                                                        :options="$statuses->pluck('status_name_ar', 'employment_status_id')->all()"
                                                        allLabel="كافة الحالات"
                                                        :alwaysVisible="true"
                                                        :removable="false" />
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
                                                        :removable="false" />
                                                @else
                                                    <span class="truncate">{{ $colLabel }}</span>
                                                @endif
                                            </div>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody id="custom-builder-tbody">
                                @include('reports.partials._custom_builder_rows', [
                                    'customReportData' => $customReportData,
                                    'availableColumns' => $availableColumns,
                                    'selectedColumns' => $selectedColumns,
                                ])
                            </tbody>
                        </table>

                        <div id="custom-scroll-spinner" class="hidden py-1.5 text-center print:hidden">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white border border-primary/25 shadow-xs text-2xs font-extrabold text-primary">
                                <span class="w-3 h-3 rounded-full border-2 border-primary/25 border-t-primary animate-spin"></span>
                                <span class="tracking-wide">UAS</span>
                            </span>
                        </div>

                        <div class="print:hidden px-2">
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
                </div>
            </div>
        </div>
    @endif

</div>
