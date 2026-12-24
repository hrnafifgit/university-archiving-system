        @php
            $secondaryRosterKeys = ['faculty_id', 'department_id', 'rank_id', 'appointment_basis', 'status_id', 'contract_status', 'gender'];
            $activeSecondaryRosterCount = collect($secondaryRosterKeys)
                ->filter(fn ($k) => request()->filled($k))
                ->count();
            $hasRosterFilters = $activeSecondaryRosterCount > 0 || request()->filled('staff_type') || request()->filled('search');
            $rosterUser = \App\Models\AppUser::current();
            $canRosterAcad = $rosterUser?->canAccessStaffType('academic') ?? true;
            $canRosterAdmin = $rosterUser?->canAccessStaffType('administrative') ?? true;
            $staffTypePills = array_filter([
                '' => 'الكل',
                'academic' => $canRosterAcad ? 'أكاديمي' : null,
                'administrative' => $canRosterAdmin ? 'إداري' : null,
                'hourly' => ($canRosterAcad || $canRosterAdmin) ? 'متعاقد' : null,
                'dual' => ($canRosterAcad && $canRosterAdmin) ? 'مزدوج المهام (ملاحظة)' : null,
            ], static fn ($label) => $label !== null);
            $currentStaffType = (string) request('staff_type', '');
        @endphp
        <div id="roster-19-wrapper" class="flex-1 bg-white flex flex-col lg:min-h-0 w-full max-w-full md:overflow-hidden">
            
            <!-- شريط التصفية المدمج (سطر واحد + لوحة فلاتر متقدمة قابلة للطي) -->
            <form id="roster-filter-form" method="GET" action="{{ route('reports.index') }}" class="m-0 sticky top-0 z-20 md:static md:z-auto shadow-xs md:shadow-none px-2 sm:px-3 py-1.5 border-b border-slate-200 bg-slate-50 md:bg-slate-50/60 text-xs shrink-0 print:hidden w-full max-w-full">
                <input type="hidden" name="type" value="roster_19">
                <input type="hidden" name="staff_type" value="{{ $currentStaffType }}">

                <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0 w-full sm:w-auto">
                        <div class="inline-flex flex-wrap items-center justify-between sm:justify-start bg-white border border-slate-200 rounded-md p-0.5 gap-0.5 w-full sm:w-auto">
                            @foreach($staffTypePills as $stVal => $stLabel)
                                @php
                                    $pillQuery = array_merge(request()->except('staff_type'), ['type' => 'roster_19']);
                                    if ($stVal !== '') {
                                        $pillQuery['staff_type'] = $stVal;
                                    }
                                @endphp
                                <a href="{{ route('reports.index', $pillQuery) }}"
                                   class="flex-1 sm:flex-initial text-center px-2 py-0.5 rounded font-bold transition text-compact whitespace-nowrap {{ $currentStaffType === $stVal ? 'bg-primary text-white shadow-2xs' : 'text-slate-600 hover:text-primary hover:bg-slate-50' }}">
                                    {{ $stLabel }}
                                </a>
                            @endforeach
                        </div>

                        <div class="flex items-center gap-1.5 w-full sm:w-auto justify-between sm:justify-start">
                            <div class="flex items-center gap-1.5">
                                <x-button type="button"
                                        data-excel-filter-toggle
                                        :variant="$activeSecondaryRosterCount > 0 ? 'primary-soft' : 'secondary'"
                                        size="xs"
                                        onclick="toggleExcelFilters(this)"
                                        aria-pressed="{{ $activeSecondaryRosterCount > 0 ? 'true' : 'false' }}"
                                        class="px-2.5 text-xs gap-1.5 rounded-md {{ $activeSecondaryRosterCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                                    <i class="fa-solid fa-filter text-compact"></i>
                                    <span>تصفية</span>
                                    @if($activeSecondaryRosterCount > 0)
                                        <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeSecondaryRosterCount }}</span>
                                    @endif
                                </x-button>

                                @if($hasRosterFilters)
                                    <x-button :href="route('reports.index', ['type' => 'roster_19'])" variant="secondary" size="xs" class="rounded-md text-slate-600 hover:bg-slate-100" title="إعادة ضبط التصفية" icon="fa-solid fa-rotate-left" />
                                @endif
                            </div>

                            <span class="sm:hidden text-compact font-mono bg-white border border-slate-200 text-slate-700 px-2 py-1 rounded font-bold shrink-0">
                                النتائج: <strong class="text-primary">{{ method_exists($rosterEmployees, 'total') ? $rosterEmployees->total() : $rosterEmployees->count() }}</strong>
                            </span>
                        </div>
                    </div>

                    <span class="hidden sm:inline-flex text-compact font-mono bg-white border border-slate-200 text-slate-700 px-2.5 py-1 rounded font-bold shrink-0">
                        النتائج: <strong class="text-primary mr-1">{{ method_exists($rosterEmployees, 'total') ? $rosterEmployees->total() : $rosterEmployees->count() }}</strong>
                    </span>
                </div>

            </form>

            <!-- محتوى الكشف المطبوع بـ 19 عموداً (Landscape A4) -->
            <div id="roster-scroll-container"
                 data-infinite-scroll
                 data-url="{{ route('reports.index') }}"
                 data-has-more="{{ ($rosterHasMore ?? false) ? '1' : '0' }}"
                 data-form-id="roster-filter-form"
                 data-tbody-id="roster-19-tbody"
                 data-mobile-list-id="roster-19-mobile-list"
                 data-spinner-id="roster-scroll-spinner"
                 data-count-id="roster-loaded-count"
                 data-cap-banner-id="roster-scroll-container-cap-banner"
                 class="flex-1 overflow-auto no-scrollbar p-2 sm:p-3 print:p-0">
                <div class="bg-white print:p-0">
                    
                    <!-- ترويسة الكشف الرسمية + بطاقة الفلاتر العلوية (تظهر في الطباعة فقط) -->
                    <div class="hidden print:block border-b-2 border-primary pb-2 mb-2 print:pb-1 print:mb-1">
                        <div class="flex justify-between items-center mb-1.5 print:mb-1">
                            <div class="text-right">
                                <h4 class="text-2xs font-bold text-slate-600 print:text-[8px]">جامعة إب | الشؤون الأكاديمية</h4>
                                <h2 class="text-sm font-black text-primary print:text-xs">كشف بيانات الكادر التدريسي في الجامعة</h2>
                            </div>
                            <div class="flex items-center gap-2">
                                <x-university-logo class="w-10 h-10 print:w-8 print:h-8" />
                            </div>
                            <div class="text-left font-mono text-2xs text-slate-600 print:text-[8px]">
                                <div>التاريخ: <strong>{{ date('Y-m-d') }}م</strong></div>
                                <div>إجمالي السجلات: <strong class="text-primary text-xs print:text-[8px]"><span id="roster-loaded-count" data-count-mode="number">{{ $rosterEmployees->count() }}</span> / {{ $rosterActualTotal ?? (method_exists($rosterEmployees, 'total') ? $rosterEmployees->total() : $rosterEmployees->count()) }}</strong></div>
                            </div>
                        </div>

                        <!-- بطاقة محددات التصفية المطبقة (مطابقة لترويسة Sheet2) -->
                        <div class="bg-slate-100 border border-slate-300 p-1.5 rounded text-2xs flex flex-wrap gap-x-4 gap-y-1 print:p-1 print:text-[7px] print:gap-x-2.5 print:gap-y-0.5">
                            <div>الجهة: <strong class="text-primary">{{ $appliedFilters['الجهة / الكلية'] ?? 'كافة الكليات' }}</strong></div>
                            <div>القسم: <strong class="text-primary">{{ $appliedFilters['القسم'] ?? 'كافة الأقسام' }}</strong></div>
                            <div>الرتبة: <strong class="text-primary">{{ $appliedFilters['الدرجة الحالية'] ?? 'الكل' }}</strong></div>
                            <div>الموقف الوظيفي: <strong class="text-primary">{{ $appliedFilters['الموقف الوظيفي'] ?? 'الكل' }}</strong></div>
                            <div>الوضع الحالي: <strong class="text-primary">{{ $appliedFilters['الوضع الحالي'] ?? 'الكل' }}</strong></div>
                            <div>فئة الكادر: <strong class="text-primary">{{ $appliedFilters['فئة الكادر'] ?? 'الكل' }}</strong></div>
                            <div>الاعتماد: <strong class="text-primary">{{ $appliedFilters['حالة الاعتماد'] ?? 'الكل' }}</strong></div>
                            <div>الجنس: <strong class="text-primary">{{ $appliedFilters['الجنس'] ?? 'الكل' }}</strong></div>
                            <div class="font-bold text-emerald-800">إجمالي العدد المفلتر: {{ $rosterEmployees->count() }}</div>
                        </div>
                    </div>

                    <!-- هيكلية الهاتف: بطاقات كشف الكادر الشامل بدلاً من تمرير 19 عموداً -->
                    <div id="roster-19-mobile-list" class="md:hidden print:hidden space-y-2.5">
                        @include('reports.partials._roster_19_mobile_cards', ['rosterEmployees' => $rosterEmployees, 'startIndex' => 0])
                    </div>

                    <!-- جدول الـ 19 عموداً الرسمي للديسكتوب والطباعة فقط -->
                    <div class="hidden md:block print:block overflow-x-auto no-scrollbar w-full border border-slate-300 rounded-xs">
                        <table class="w-full text-right text-2xs border-collapse whitespace-nowrap">
                            <thead class="bg-primary text-white font-bold sticky top-0 select-none">
                                <tr>
                                    <th class="p-1 border border-primary-dark text-center w-6">م</th>
                                    <th class="p-1 border border-primary-dark">الاسم الرباعي</th>
                                    <th class="p-1 border border-primary-dark text-center">
                                        <x-excel-col-filter
                                            label="الجنس"
                                            name="gender"
                                            form="roster-filter-form"
                                            :selected="request('gender')"
                                            :options="['male' => 'ذكور', 'female' => 'إناث']"
                                            align="center" />
                                    </th>
                                    <th class="p-1 border border-primary-dark text-center">تاريخ الميلاد</th>
                                    <th class="p-1 border border-primary-dark text-center">
                                        <x-excel-col-filter
                                            label="الموقف الوظيفي"
                                            name="appointment_basis"
                                            form="roster-filter-form"
                                            :selected="request('appointment_basis')"
                                            :options="collect($distinctAppointmentBases)->mapWithKeys(fn ($b) => [$b => $b])->all()"
                                            allLabel="كافة المواقف"
                                            align="center" />
                                    </th>
                                    <th class="p-1 border border-primary-dark text-center">الرقم الوطني</th>
                                    <th class="p-1 border border-primary-dark text-center">الرقم الوظيفي</th>
                                    <th class="p-1 border border-primary-dark">المسمى الوظيفي</th>
                                    <th class="p-1 border border-primary-dark text-center">الدرجة الوظيفية</th>
                                    <th class="p-1 border border-primary-dark text-center">تعيين أول مرة</th>
                                    <th class="p-1 border border-primary-dark">الجهة المعين بها</th>
                                    <th class="p-1 border border-primary-dark text-center">تعيين أكاديمي</th>
                                    <th class="p-1 border border-primary-dark">المؤهل عند التعيين</th>
                                    <th class="p-1 border border-primary-dark text-center">الدرجة المعين فيها</th>
                                    <th class="p-1 border border-primary-dark">
                                        <x-excel-col-filter
                                            label="الجهة (الكلية)"
                                            name="faculty_id"
                                            form="roster-filter-form"
                                            :selected="request('faculty_id')"
                                            :options="$faculties->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                            allLabel="كافة الكليات" />
                                    </th>
                                    <th class="p-1 border border-primary-dark">
                                        <x-excel-col-filter
                                            label="الإدارة / القسم"
                                            name="department_id"
                                            form="roster-filter-form"
                                            :selected="request('department_id')"
                                            :options="$departments->pluck('unit_name_ar', 'organizational_unit_id')->all()"
                                            allLabel="كافة الأقسام" />
                                    </th>
                                    <th class="p-1 border border-primary-dark text-center">
                                        <x-excel-col-filter
                                            label="الدرجة الحالية"
                                            name="rank_id"
                                            form="roster-filter-form"
                                            :selected="request('rank_id')"
                                            :options="$ranks->pluck('rank_name_ar', 'academic_rank_id')->all()"
                                            allLabel="كافة الرتب"
                                            align="center" />
                                    </th>
                                    <th class="p-1 border border-primary-dark text-center">
                                        <x-excel-col-filter
                                            label="الوضع الحالي"
                                            name="status_id"
                                            form="roster-filter-form"
                                            :selected="request('status_id')"
                                            :options="$statuses->pluck('status_name_ar', 'employment_status_id')->all()"
                                            allLabel="كافة الحالات"
                                            align="center" />
                                    </th>
                                </tr>
                            </thead>
                            <tbody id="roster-19-tbody" class="divide-y divide-slate-200">
                                @include('reports.partials._roster_19_rows', ['rosterEmployees' => $rosterEmployees, 'startIndex' => 0])
                            </tbody>
                        </table>
                    </div>

                    <div id="roster-scroll-spinner" class="hidden py-1.5 text-center print:hidden">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white border border-primary/25 shadow-xs text-2xs font-extrabold text-primary">
                            <span class="w-3 h-3 rounded-full border-2 border-primary/25 border-t-primary animate-spin"></span>
                            <span class="tracking-wide">UAS</span>
                        </span>
                    </div>

                    <div class="print:hidden mt-2">
                        <x-browse-cap-banner
                            bannerId="roster-scroll-container-cap-banner"
                            :capReached="$rosterCapReached ?? false"
                            :actualTotal="$rosterActualTotal ?? 0"
                            searchTarget="#roster-filter-form input[name='search']" />
                    </div>

                </div>
            </div>

        </div>
