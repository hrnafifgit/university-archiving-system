@php
    $customUser = \App\Models\AppUser::current();
    $canCustomAcad = $customUser?->canAccessStaffType('academic') ?? true;
    $canCustomAdmin = $customUser?->canAccessStaffType('administrative') ?? true;
    $customStaffPills = array_filter([
        'all' => 'الكل',
        'academic' => $canCustomAcad ? 'أكاديمي' : null,
        'administrative' => $canCustomAdmin ? 'إداري' : null,
        'dual' => ($canCustomAcad && $canCustomAdmin) ? 'مزدوج' : null,
        'hourly' => ($canCustomAcad || $canCustomAdmin) ? 'متعاقد' : null,
    ], static fn ($label) => $label !== null);
    $currentCustomStaff = (string) request('staff_type', 'all');
    $customFilterKeys = ['faculty_id', 'department_id', 'rank_id', 'appointment_basis', 'status_id', 'gender', 'contract_status'];
    $activeCustomAdvCount = collect($customFilterKeys)
        ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
        ->count();
    $hasCustomFilter = $activeCustomAdvCount > 0 || ($currentCustomStaff !== 'all' && $currentCustomStaff !== '');
    $isCustomGenerated = (bool) ($hasGeneratedCustom ?? false);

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

<div id="custom-builder-wrapper" class="flex-1 flex flex-col min-h-0 gap-2 w-full max-w-full lg:overflow-hidden">

    <form id="custom-builder-form"
          method="GET"
          action="{{ route('reports.index') }}"
          class="bg-white border border-slate-200 rounded-lg shadow-xs shrink-0 print:hidden flex flex-col w-full max-w-full overflow-hidden {{ ! $isCustomGenerated ? 'flex-1 min-h-0' : '' }}">
        <input type="hidden" name="type" value="custom_builder">
        <input type="hidden" name="generated" value="1">
        <input type="hidden" name="staff_type" id="custom-staff-type-input" value="{{ $currentCustomStaff }}">

        {{-- شريط التحكم العلوي --}}
        <div class="px-3 py-2 bg-slate-50/80 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2 text-xs shrink-0">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <div class="inline-flex items-center bg-white border border-slate-200 rounded-md p-0.5 gap-0.5 overflow-x-auto no-scrollbar max-w-full">
                    @foreach($customStaffPills as $stVal => $stLabel)
                        <x-button type="button"
                                  :variant="$currentCustomStaff === $stVal ? 'primary' : 'plain'"
                                  size="none"
                                  onclick="document.getElementById('custom-staff-type-input').value='{{ $stVal }}'; this.form.requestSubmit();"
                                  class="px-2.5 py-1 rounded text-compact whitespace-nowrap {{ $currentCustomStaff === $stVal ? 'shadow-2xs' : 'text-slate-600 hover:text-primary hover:bg-slate-50' }}">
                            {{ $stLabel }}
                        </x-button>
                    @endforeach
                </div>

                @if($isCustomGenerated)
                    <span class="hidden sm:inline-flex items-center gap-1.5 text-compact font-bold text-slate-600 bg-white border border-slate-200 rounded-md px-2.5 py-1">
                        <span>الجهة:</span>
                        <span class="text-slate-900">{{ $selectedFacultyName }}</span>
                    </span>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between lg:justify-end gap-1.5 shrink-0">
                <div class="flex flex-wrap items-center gap-1.5">
                    @if($isCustomGenerated)
                        <x-button type="button"
                                  data-excel-filter-toggle
                                  :variant="$activeCustomAdvCount > 0 ? 'primary-soft' : 'secondary'"
                                  size="xs"
                                  onclick="toggleExcelFilters(this)"
                                  aria-pressed="{{ $activeCustomAdvCount > 0 ? 'true' : 'false' }}"
                                  class="px-2.5 text-xs gap-1.5 rounded-md {{ $activeCustomAdvCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                            <i class="fa-solid fa-filter text-compact"></i>
                            <span>تصفية</span>
                            @if($activeCustomAdvCount > 0)
                                <span class="px-1.5 py-0.5 rounded-full bg-primary text-white font-mono text-2xs leading-none">{{ $activeCustomAdvCount }}</span>
                            @endif
                        </x-button>
                    @endif

                    <x-button type="button"
                              variant="secondary"
                              size="xs"
                              onclick="toggleColumnsPanel()"
                              id="btn-toggle-columns"
                              class="px-2.5 text-xs gap-1.5 rounded-md {{ ! $isCustomGenerated ? 'bg-primary/10 border-primary/40 text-primary' : '' }}"
                              title="إظهار أو طي لوحة اختيار الأعمدة">
                        <i id="icon-toggle-columns" class="fa-solid fa-table-columns text-compact"></i>
                        <span id="text-toggle-columns">{{ $isCustomGenerated ? 'تعديل الأعمدة' : 'الأعمدة المختارة' }}</span>
                        <span id="custom-selected-count-badge" class="bg-primary/10 text-primary font-mono px-1.5 py-0.5 rounded-full text-2xs leading-none font-bold">{{ count($selectedColumns) }}</span>
                    </x-button>

                    @if($hasCustomFilter || $isCustomGenerated)
                        <x-button :href="route('reports.index', ['type' => 'custom_builder'])"
                                  variant="secondary"
                                  size="xs"
                                  class="px-2 rounded-md text-slate-600"
                                  title="إعادة ضبط التقرير"
                                  icon="fa-solid fa-rotate-left">
                            <span class="hidden sm:inline">إعادة</span>
                        </x-button>
                    @endif
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    @if($isCustomGenerated)
                        <span class="inline-flex items-center text-compact font-mono bg-white border border-slate-200 text-slate-700 px-2.5 py-1 rounded-md font-bold">
                            <span id="custom-loaded-count" data-count-mode="number">{{ count($customReportData) }}</span>
                            <span class="mx-1 text-slate-400">/</span>
                            <strong class="text-primary">{{ $customTotalCount ?? count($customReportData) }}</strong>
                        </span>
                    @endif
                    <x-button type="submit"
                              variant="primary"
                              size="xs"
                              class="text-xs px-3.5 py-1.5 rounded-md border-primary-dark shadow-2xs"
                              icon="fa-solid fa-table text-2xs">
                        {{ $isCustomGenerated ? 'تحديث التقرير' : 'إنشاء وعرض التقرير' }}
                    </x-button>
                </div>
            </div>
        </div>

        {{-- لوحة اختيار الأعمدة المنظمة حسب الفئات الرسمية --}}
        <div id="columns-selection-panel"
             data-default-open="{{ ! $isCustomGenerated ? '1' : '0' }}"
             class="{{ $isCustomGenerated ? 'hidden border-t-0' : 'flex-1 flex flex-col min-h-0' }} bg-white w-full max-w-full overflow-hidden">

            <div class="px-3.5 py-2.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs shrink-0">
                <div>
                    <h3 class="text-xs sm:text-sm font-extrabold text-slate-800">اختيار أعمدة التقرير المخصص</h3>
                    <p class="text-2xs-plus text-slate-500 mt-0.5">حدّد الحقول المطلوب تضمينها في الكشف الرسمي ثم اضغط «{{ $isCustomGenerated ? 'تحديث التقرير' : 'إنشاء وعرض التقرير' }}».</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-compact">
                    <x-button type="button" variant="secondary" size="xs" onclick="selectDefaultCustomColumns()" class="px-2.5 rounded-md">
                        الافتراضي
                    </x-button>
                    <x-button type="button" variant="secondary" size="xs" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = true); updateColumnsCount();" class="px-2.5 rounded-md">
                        تحديد الكل
                    </x-button>
                    <x-button type="button" variant="secondary" size="xs" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = false); updateColumnsCount();" class="px-2.5 rounded-md text-slate-600">
                        إلغاء التحديد
                    </x-button>
                </div>
            </div>

            <div class="p-3 sm:p-4 overflow-y-auto no-scrollbar {{ $isCustomGenerated ? 'max-h-[42vh]' : 'flex-1 min-h-0' }}">
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                    @foreach($customColumnGroups as $groupLabel => $groupMeta)
                        @php
                            $groupKeys = array_values(array_filter($groupMeta['keys'], fn ($k) => isset($availableColumns[$k])));
                        @endphp
                        @if(! empty($groupKeys))
                            <fieldset data-col-group class="border border-slate-200 rounded-lg bg-slate-50/40 overflow-hidden flex flex-col">
                                <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
                                    <span class="flex items-center gap-2 text-xs font-extrabold text-slate-800">
                                        <i class="fa-solid {{ $groupMeta['icon'] }} text-slate-500 text-compact"></i>
                                        <span>{{ $groupLabel }}</span>
                                    </span>
                                    <button type="button"
                                            onclick="toggleCustomColGroup(this)"
                                            class="text-2xs font-bold text-primary hover:underline cursor-pointer shrink-0">
                                        تبديل المجموعة
                                    </button>
                                </div>
                                <div class="p-2.5 grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                    @foreach($groupKeys as $cKey)
                                        @php $cLabel = $availableColumns[$cKey]; @endphp
                                        <label class="flex items-center gap-2 px-2.5 py-1.5 rounded-md bg-white border border-slate-200 hover:border-primary/40 hover:bg-slate-50 cursor-pointer transition select-none text-compact font-semibold text-slate-800">
                                            <input type="checkbox"
                                                   name="columns[]"
                                                   value="{{ $cKey }}"
                                                   onchange="updateColumnsCount()"
                                                   class="cb-col-check w-3.5 h-3.5 accent-primary rounded cursor-pointer shrink-0"
                                                   {{ in_array($cKey, $selectedColumns, true) ? 'checked' : '' }}>
                                            <span class="leading-snug">{{ $cLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif
                    @endforeach
                </div>
            </div>

            @if($isCustomGenerated)
                <button type="button"
                        onclick="toggleColumnsPanel()"
                        class="w-full bg-slate-50 hover:bg-slate-100 border-t border-slate-200 py-1.5 text-center cursor-pointer text-2xs-plus font-bold text-slate-600 hover:text-primary transition flex items-center justify-center gap-1.5 select-none shrink-0">
                    <i class="fa-solid fa-chevron-up text-2xs"></i>
                    <span>طي لوحة اختيار الأعمدة</span>
                </button>
            @endif
        </div>
    </form>

    @if($isCustomGenerated)
        {{-- منطقة عرض التقرير المخصص الرسمي --}}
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

            {{-- عرض البطاقات للهاتف --}}
            <div id="custom-builder-mobile-list" class="md:hidden print:hidden flex-1 overflow-y-auto p-2.5 space-y-2.5">
                @include('reports.partials._custom_builder_mobile_cards', [
                    'customReportData' => $customReportData,
                    'selectedColumns' => $selectedColumns,
                    'availableColumns' => $availableColumns,
                ])
            </div>

            {{-- الجدول الرسمي للديسكتوب والطباعة (تمرير داخلي واحد فقط) --}}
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
                                @endphp
                                <th class="py-2 px-2.5 border-b border-slate-300 {{ $isCenterHead ? 'text-center' : 'text-right' }} {{ $cKey === 'serial' ? 'w-12' : '' }}">
                                    @if($cKey === 'gender')
                                        <x-excel-col-filter
                                            :label="$availableColumns[$cKey] ?? $cKey"
                                            name="gender"
                                            form="custom-builder-form"
                                            :selected="request('gender')"
                                            :options="['male' => 'ذكور', 'female' => 'إناث']"
                                            align="center" />
                                    @elseif($cKey === 'appointment_basis')
                                        <x-excel-col-filter
                                            :label="$availableColumns[$cKey] ?? $cKey"
                                            name="appointment_basis"
                                            form="custom-builder-form"
                                            :selected="request('appointment_basis')"
                                            :options="collect($distinctAppointmentBases ?? [])->mapWithKeys(fn ($b) => [$b => $b])->all()"
                                            allLabel="كافة المواقف" />
                                    @elseif($cKey === 'faculty')
                                        <x-excel-col-filter
                                            :label="$availableColumns[$cKey] ?? $cKey"
                                            name="faculty_id"
                                            form="custom-builder-form"
                                            :selected="request('faculty_id')"
                                            :options="$faculties->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                            allLabel="كافة الكليات" />
                                    @elseif($cKey === 'dept')
                                        <x-excel-col-filter
                                            :label="$availableColumns[$cKey] ?? $cKey"
                                            name="department_id"
                                            form="custom-builder-form"
                                            :selected="request('department_id')"
                                            :options="$departments->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                            allLabel="كافة الأقسام" />
                                    @elseif($cKey === 'academic_rank')
                                        <x-excel-col-filter
                                            :label="$availableColumns[$cKey] ?? $cKey"
                                            name="rank_id"
                                            form="custom-builder-form"
                                            :selected="request('rank_id')"
                                            :options="$ranks->pluck('rank_name_ar', 'academic_rank_id')->all()"
                                            allLabel="كافة الرتب" />
                                    @elseif($cKey === 'academic_status')
                                        <x-excel-col-filter
                                            :label="$availableColumns[$cKey] ?? $cKey"
                                            name="status_id"
                                            form="custom-builder-form"
                                            :selected="request('status_id')"
                                            :options="$statuses->pluck('status_name_ar', 'employment_status_id')->all()"
                                            allLabel="كافة الحالات" />
                                    @elseif($cKey === 'contract_status')
                                        <x-excel-col-filter
                                            :label="$availableColumns[$cKey] ?? $cKey"
                                            name="contract_status"
                                            form="custom-builder-form"
                                            :selected="request('contract_status')"
                                            :options="['active' => 'سارٍ', 'expired' => 'منتهٍ', 'upcoming' => 'قادم']"
                                            allLabel="الكل"
                                            align="center" />
                                    @else
                                        {{ $availableColumns[$cKey] ?? $cKey }}
                                    @endif
                                </th>
                            @endforeach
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

            <div class="print:hidden px-3 py-1.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-2xs-plus text-slate-600 shrink-0">
                <span>
                    عدد الأعمدة المعروضة: <strong class="font-mono text-slate-900">{{ count($selectedColumns) }}</strong>
                </span>
                <span>
                    إجمالي السجلات المطابقة: <strong class="font-mono text-slate-900">{{ number_format((int) ($customTotalCount ?? count($customReportData))) }}</strong> سجل
                </span>
            </div>

            <div class="print:hidden shrink-0 px-2 pb-1">
                <x-browse-cap-banner
                    bannerId="custom-scroll-container-cap-banner"
                    :capReached="$customCapReached ?? false"
                    :actualTotal="$customTotalCount ?? 0"
                    searchTarget="#custom-builder-form input[name='search']" />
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

</div>
