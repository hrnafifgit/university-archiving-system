        <div id="roster-19-wrapper" class="flex-1 bg-white flex flex-col min-h-0 w-full max-w-full overflow-hidden">

            {{-- نموذج خفي لربط فلاتر رؤوس الأعمدة (نمط إكسل) والتمرير اللانهائي --}}
            <form id="roster-filter-form" method="GET" action="{{ route('reports.index') }}" class="hidden print:hidden">
                <input type="hidden" name="type" value="roster_19">
                @if(request()->filled('staff_type') && request('staff_type') !== 'all')
                    <input type="hidden" name="staff_type" value="{{ request('staff_type') }}">
                @endif
                @if(request()->filled('search'))
                    <input type="hidden" name="search" value="{{ request('search') }}">
                @endif
            </form>

            <!-- محتوى الكشف المطبوع بـ 19 عموداً: تمرير سلس بالحجم المقروء على الهاتف، ومعاينة ورقة أفقية بالتكبير/التصغير على الكمبيوتر -->
            <div id="report-preview-container"
                 data-allow-zoom="true"
                 data-infinite-scroll
                 data-infinite-self-scroll="1"
                 data-url="{{ route('reports.index') }}"
                 data-has-more="{{ ($rosterHasMore ?? false) ? '1' : '0' }}"
                 data-form-id="roster-filter-form"
                 data-tbody-id="roster-19-tbody"
                 data-spinner-id="roster-scroll-spinner"
                 data-count-id="roster-loaded-count"
                 data-cap-banner-id="roster-scroll-container-cap-banner"
                 dir="ltr"
                 class="mobile-native-container isolate block print:!block flex-1 overflow-auto min-h-0 relative bg-white md:bg-[#c9d3db] border border-slate-300 rounded-xs p-0 md:p-3 print:bg-white print:border-none print:rounded-none print:p-0 print:overflow-visible w-full max-w-full"
                 style="-webkit-overflow-scrolling: touch; overscroll-behavior: contain;">
                <div id="a4-zoom-sizer">
                <div id="a4-paper" dir="rtl" class="report-sheet-canvas matrices-desktop-sheet mobile-native-table a4-landscape-sheet a4-landscape-fluid bg-white md:border md:border-slate-300 md:shadow-lg p-1.5 md:p-3 print:border-none print:shadow-none print:p-0 print:w-full print:min-w-0 shrink-0">
                    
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

                    <!-- جدول الـ 19 عموداً الرسمي لكافة الشاشات والطباعة -->
                    <div class="block print:block w-full border border-slate-300 rounded-xs">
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

        </div>
