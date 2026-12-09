        @php
            $secondaryRosterKeys = ['faculty_id', 'department_id', 'rank_id', 'appointment_basis', 'payroll_status', 'status_id', 'approval_status', 'contract_status', 'gender'];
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
        <div id="roster-19-wrapper" class="flex-1 bg-white flex flex-col lg:min-h-0 w-full max-w-full overflow-hidden">
            
            <!-- شريط التصفية المدمج (سطر واحد + لوحة فلاتر متقدمة قابلة للطي) -->
            <form id="roster-filter-form" method="GET" action="{{ route('reports.index') }}" class="m-0 px-2 sm:px-3 py-1.5 border-b border-slate-200 bg-slate-50/60 text-xs shrink-0 print:hidden w-full max-w-full">
                <input type="hidden" name="type" value="roster_19">
                <input type="hidden" name="staff_type" value="{{ $currentStaffType }}">

                <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0 w-full sm:w-auto">
                        <div class="relative w-44 sm:w-48 shrink-0">
                            <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                                   placeholder="بحث بالاسم أو الرقم..."
                                   class="w-full bg-white border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary font-medium rounded-md">
                            <i class="fa-solid fa-magnifying-glass absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                        </div>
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
                                        :variant="$activeSecondaryRosterCount > 0 ? 'primary-soft' : 'secondary'"
                                        size="xs"
                                        onclick="document.getElementById('roster-adv-filters').classList.toggle('hidden')"
                                        class="px-2.5 text-xs gap-1.5 rounded-md {{ $activeSecondaryRosterCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                                    <i class="fa-solid fa-sliders text-compact"></i>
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

                <!-- لوحة التصفية المتقدمة القابلة للطي -->
                <div id="roster-adv-filters" class="{{ $activeSecondaryRosterCount > 0 ? '' : 'hidden ' }}pt-2 mt-1.5 border-t border-slate-200 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">الكلية / المركز</label>
                        <select name="faculty_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- كافة الكليات --</option>
                            @foreach($faculties as $f)
                                <option value="{{ $f->organizational_unit_id }}" {{ request('faculty_id') == $f->organizational_unit_id ? 'selected' : '' }}>{{ $f->unit_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">القسم العلمي</label>
                        <select name="department_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- كافة الأقسام --</option>
                            @foreach($departments as $d)
                                <option value="{{ $d->organizational_unit_id }}" {{ request('department_id') == $d->organizational_unit_id ? 'selected' : '' }}>{{ $d->unit_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">الدرجة الحالية (الرتبة)</label>
                        <select name="rank_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- كافة الرتب --</option>
                            @foreach($ranks as $r)
                                <option value="{{ $r->academic_rank_id }}" {{ request('rank_id') == $r->academic_rank_id ? 'selected' : '' }}>{{ $r->rank_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">الموقف الوظيفي</label>
                        <select name="appointment_basis" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- كافة المواقف --</option>
                            @foreach($distinctAppointmentBases as $b)
                                <option value="{{ $b }}" {{ request('appointment_basis') == $b ? 'selected' : '' }}>{{ $b }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">الحالة بكشف الراتب</label>
                        <select name="payroll_status" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- الكل --</option>
                            @foreach($distinctPayrollStatuses as $ps)
                                <option value="{{ $ps }}" {{ request('payroll_status') == $ps ? 'selected' : '' }}>{{ $ps }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">الوضع الحالي</label>
                        <select name="status_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- كافة الحالات --</option>
                            @foreach($statuses as $st)
                                <option value="{{ $st->employment_status_id }}" {{ request('status_id') == $st->employment_status_id ? 'selected' : '' }}>{{ $st->status_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">حالة الاعتماد</label>
                        <select name="approval_status" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- الكل --</option>
                            <option value="approved" {{ request('approval_status') === 'approved' ? 'selected' : '' }}>معتمد ومدرج رسمياً</option>
                            <option value="pending" {{ request('approval_status') === 'pending' ? 'selected' : '' }}>قيد انتظار الاعتماد</option>
                            <option value="under_review" {{ request('approval_status') === 'under_review' ? 'selected' : '' }}>قيد المراجعة والتأكيد</option>
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1 truncate">الجنس</label>
                        <select name="gender" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 px-2 py-1 bg-slate-50 focus:bg-white focus:outline-none focus:border-primary text-xs truncate rounded-md">
                            <option value="">-- الكل --</option>
                            <option value="male" {{ in_array(request('gender'), ['M', 'male'], true) ? 'selected' : '' }}>ذكور</option>
                            <option value="female" {{ in_array(request('gender'), ['F', 'female'], true) ? 'selected' : '' }}>إناث</option>
                        </select>
                    </div>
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
                 class="flex-1 overflow-auto no-scrollbar p-2 sm:p-3 pb-12 md:pb-3 print:p-0">
                <div class="bg-white print:p-0">
                    
                    <!-- ترويسة الكشف الرسمية + بطاقة الفلاتر العلوية (مطابقة لـ Sheet2 Row 1-4) -->
                    <div class="border-b-2 border-primary pb-2 mb-2 print:pb-1 print:mb-1">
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
                            <div>الحالة بكشف الراتب: <strong class="text-primary">{{ $appliedFilters['الحالة بكشف الراتب'] ?? 'الكل' }}</strong></div>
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
                                    <th class="p-1 border border-primary-dark text-center">الجنس</th>
                                    <th class="p-1 border border-primary-dark text-center">تاريخ الميلاد</th>
                                    <th class="p-1 border border-primary-dark text-center">الموقف الوظيفي</th>
                                    <th class="p-1 border border-primary-dark text-center">الرقم الوطني</th>
                                    <th class="p-1 border border-primary-dark text-center">الرقم الوظيفي</th>
                                    <th class="p-1 border border-primary-dark text-center">الحالة بكشف الراتب</th>
                                    <th class="p-1 border border-primary-dark">الوظيفة بكشف الراتب</th>
                                    <th class="p-1 border border-primary-dark text-center">الدرجة بكشف الراتب</th>
                                    <th class="p-1 border border-primary-dark text-center">تعيين أول مرة</th>
                                    <th class="p-1 border border-primary-dark">الجهة المعين بها</th>
                                    <th class="p-1 border border-primary-dark text-center">تعيين أكاديمي</th>
                                    <th class="p-1 border border-primary-dark">المؤهل عند التعيين</th>
                                    <th class="p-1 border border-primary-dark text-center">الدرجة المعين فيها</th>
                                    <th class="p-1 border border-primary-dark">الجهة (الكلية)</th>
                                    <th class="p-1 border border-primary-dark">الإدارة / القسم</th>
                                    <th class="p-1 border border-primary-dark text-center">الدرجة الحالية</th>
                                    <th class="p-1 border border-primary-dark text-center">الوضع الحالي</th>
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
