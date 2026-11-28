        @php
            $hasRosterFilters = request()->anyFilled(['faculty_id', 'department_id', 'rank_id', 'appointment_basis', 'payroll_status', 'status_id', 'staff_type', 'approval_status', 'contract_status', 'gender', 'search']);
        @endphp
        <div class="flex-1 bg-white border border-slate-300 shadow-xs flex flex-col lg:min-h-0 rounded-xs w-full max-w-full overflow-hidden">
            
            <!-- شريط طي وإظهار الفلاتر على الهاتف -->
            <div class="md:hidden px-2.5 py-2 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-2 print:hidden">
                <button type="button" onclick="document.getElementById('roster-filter-form').classList.toggle('hidden'); document.getElementById('roster-filter-form').classList.toggle('grid');" class="flex items-center gap-1.5 text-xs font-extrabold text-slate-800 cursor-pointer">
                    <i class="fa-solid fa-filter text-primary text-[11px]"></i>
                    <span>فلاتر كشف الكادر</span>
                    @if($hasRosterFilters)
                        <span class="px-1.5 py-0.5 rounded bg-primary text-white text-[10px] font-mono">مفعل</span>
                    @endif
                    <i class="fa-solid fa-chevron-down text-[10px] text-slate-400"></i>
                </button>
                <span class="text-[11px] font-mono text-slate-600 font-bold">النتائج: {{ $rosterEmployees->count() }}</span>
            </div>

            <!-- نموذج الفلترة والبحث المتجاوب (مطوي على الهاتف افتراضياً لتوفير المساحة إلا عند تفعيل فلتر) -->
            <form id="roster-filter-form" method="GET" action="{{ route('reports.index') }}" class="p-2 border-b border-slate-300 bg-slate-50 {{ $hasRosterFilters ? 'grid' : 'hidden' }} md:grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-2 text-xs shrink-0 print:hidden w-full max-w-full">
                <input type="hidden" name="type" value="roster_19">

                <!-- 1. الكلية -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">الكلية / المركز:</label>
                    <select name="faculty_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- كافة الكليات --</option>
                        @foreach($faculties as $f)
                            <option value="{{ $f->organizational_unit_id }}" {{ request('faculty_id') == $f->organizational_unit_id ? 'selected' : '' }}>{{ $f->unit_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- 2. القسم -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">القسم العلمي:</label>
                    <select name="department_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- كافة الأقسام --</option>
                        @foreach($departments as $d)
                            <option value="{{ $d->organizational_unit_id }}" {{ request('department_id') == $d->organizational_unit_id ? 'selected' : '' }}>{{ $d->unit_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- 3. الرتبة الأكاديمية -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">الدرجة الحالية (الرتبة):</label>
                    <select name="rank_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- كافة الرتب --</option>
                        @foreach($ranks as $r)
                            <option value="{{ $r->academic_rank_id }}" {{ request('rank_id') == $r->academic_rank_id ? 'selected' : '' }}>{{ $r->rank_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- 4. الموقف الوظيفي -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">الموقف الوظيفي:</label>
                    <select name="appointment_basis" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- كافة المواقف --</option>
                        @foreach($distinctAppointmentBases as $b)
                            <option value="{{ $b }}" {{ request('appointment_basis') == $b ? 'selected' : '' }}>{{ $b }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- 5. الحالة بكشف الراتب -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">الحالة بكشف الراتب:</label>
                    <select name="payroll_status" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- الكل --</option>
                        @foreach($distinctPayrollStatuses as $ps)
                            <option value="{{ $ps }}" {{ request('payroll_status') == $ps ? 'selected' : '' }}>{{ $ps }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- 6. الوضع الحالي الأكاديمي -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">الوضع الحالي (أكاديمي):</label>
                    <select name="status_id" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- كافة الحالات --</option>
                        @foreach($statuses as $st)
                            <option value="{{ $st->employment_status_id }}" {{ request('status_id') == $st->employment_status_id ? 'selected' : '' }}>{{ $st->status_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- 7. فئة الكادر -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">فئة الكادر:</label>
                    <select name="staff_type" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- جميع الفئات --</option>
                        <option value="academic" {{ request('staff_type') === 'academic' ? 'selected' : '' }}>أكاديمي</option>
                        <option value="administrative" {{ request('staff_type') === 'administrative' ? 'selected' : '' }}>إداري</option>
                        <option value="dual" {{ request('staff_type') === 'dual' ? 'selected' : '' }}>مزدوج</option>
                        <option value="hourly" {{ request('staff_type') === 'hourly' ? 'selected' : '' }}>متعاقد</option>
                    </select>
                </div>

                <!-- 8. حالة الاعتماد -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">حالة الاعتماد:</label>
                    <select name="approval_status" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- الكل --</option>
                        <option value="approved" {{ request('approval_status') === 'approved' ? 'selected' : '' }}>معتمد ومدرج رسمياً</option>
                        <option value="pending" {{ request('approval_status') === 'pending' ? 'selected' : '' }}>قيد انتظار الاعتماد</option>
                        <option value="under_review" {{ request('approval_status') === 'under_review' ? 'selected' : '' }}>قيد المراجعة والتأكيد</option>
                    </select>
                </div>

                <!-- 9. الجنس -->
                <div class="min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">الجنس:</label>
                    <select name="gender" onchange="this.form.requestSubmit()" class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs truncate rounded-xs">
                        <option value="">-- الكل --</option>
                        <option value="male" {{ in_array(request('gender'), ['M', 'male'], true) ? 'selected' : '' }}>ذكور</option>
                        <option value="female" {{ in_array(request('gender'), ['F', 'female'], true) ? 'selected' : '' }}>إناث</option>
                    </select>
                </div>

                <!-- 10. بحث عام -->
                <div class="col-span-1 sm:col-span-2 min-w-0">
                    <label class="block text-[10px] font-bold text-dark mb-0.5 truncate">بحث بالاسم أو الرقم الوظيفي أو الوطني:</label>
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter placeholder="اكتب للبحث..." class="w-full max-w-full border border-slate-300 p-1 bg-white focus:outline-none focus:border-primary text-xs rounded-xs">
                </div>

                <!-- زر إعادة الضبط -->
                <div class="col-span-1 sm:col-span-2 md:col-span-1 flex items-end gap-1">
                    @if($hasRosterFilters)
                        <a href="{{ route('reports.index', ['type' => 'roster_19']) }}" class="w-full bg-slate-200 hover:bg-slate-300 text-slate-700 px-2.5 py-1 font-bold text-xs rounded transition text-center flex items-center justify-center gap-1">
                            <i class="fa-solid fa-rotate-left text-[10px]"></i> تصفير
                        </a>
                    @endif
                </div>
            </form>

            <!-- محتوى الكشف المطبوع بـ 19 عموداً (Landscape A4) -->
            <div class="flex-1 overflow-auto p-2 bg-slate-50 print:bg-white print:p-0">
                <div class="bg-white p-3 border border-slate-300 shadow-sm print:border-none print:shadow-none print:p-0">
                    
                    <!-- ترويسة الكشف الرسمية + بطاقة الفلاتر العلوية (مطابقة لـ Sheet2 Row 1-4) -->
                    <div class="border-b-2 border-primary pb-2 mb-2">
                        <div class="flex justify-between items-center mb-1.5">
                            <div class="text-right">
                                <h4 class="text-[10px] font-bold text-slate-600">جامعة إب | الشؤون الأكاديمية</h4>
                                <h2 class="text-sm font-black text-primary">كشف بيانات الكادر التدريسي في الجامعة</h2>
                            </div>
                            <div class="flex items-center gap-2">
                                <x-university-logo class="w-10 h-10" />
                            </div>
                            <div class="text-left font-mono text-[10px] text-slate-600">
                                <div>التاريخ: <strong>{{ date('Y-m-d') }}م</strong></div>
                                <div>إجمالي السجلات: <strong class="text-primary text-xs">{{ $rosterEmployees->count() }}</strong></div>
                            </div>
                        </div>

                        <!-- بطاقة محددات التصفية المطبقة (مطابقة لترويسة Sheet2) -->
                        <div class="bg-slate-100 border border-slate-300 p-1.5 rounded text-[10px] flex flex-wrap gap-x-4 gap-y-1">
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
                    <div class="md:hidden print:hidden space-y-2.5">
                        @forelse($rosterEmployees as $idx => $emp)
                            @php
                                $empRec = $emp->active_employment;
                                $ou = $emp->current_unit;
                                $faculty = $ou?->parent ?? $ou;
                                $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
                                $payroll = $emp->latestPayroll;
                                $earliestRankHistory = $emp->academicStaff?->rankHistories->sortBy('start_date')->first();
                                $firstAppDate = $emp->first_appointment_date
                                    ?? $emp->academicStaff?->academic_appointment_date
                                    ?? $emp->administrativeStaff?->admin_appointment_date
                                    ?? $empRec?->start_date;
                            @endphp
                            <div class="border border-slate-200 rounded-lg bg-white p-2.5 shadow-2xs text-xs space-y-2">
                                <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-1.5">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-1.5">
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">#{{ $idx + 1 }}</span>
                                            <a href="{{ route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]) }}" class="font-extrabold text-primary hover:underline truncate">
                                                {{ $emp->full_name_ar }}
                                            </a>
                                        </div>
                                        <div class="text-[11px] text-slate-500 mt-0.5 truncate">
                                            {{ $faculty?->unit_name_ar ?? 'غير محدد' }}{{ $dept ? ' — ' . $dept->unit_name_ar : '' }}
                                        </div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold shrink-0">
                                        {{ $empRec?->employmentStatus?->status_name_ar ?? 'غير محدد' }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                    <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-[10px]">الدرجة الحالية</span><strong class="text-primary">{{ $emp->current_academic_rank?->rank_name_ar ?? ($empRec?->jobTitle?->title_name_ar ?? '-') }}</strong></div>
                                    <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-[10px]">الموقف الوظيفي</span><strong>{{ $empRec?->jobPosition?->position_name_ar ?? 'غير محدد' }}</strong></div>
                                    <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-[10px]">الرقم الوظيفي / الوطني</span><strong class="font-mono">{{ $emp->employee_number ?? '-' }} / {{ $emp->national_id ?? '-' }}</strong></div>
                                    <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-[10px]">الحالة بالراتب</span><strong class="text-slate-800">{{ $payroll?->payrollStatus?->status_name_ar ?? 'غير محدد' }}</strong></div>
                                </div>

                                <details class="text-[11px]">
                                    <summary class="text-primary font-bold cursor-pointer select-none">تفاصيل التعيين والراتب والميلاد</summary>
                                    <div class="mt-1.5 pt-1.5 border-t border-slate-100 grid grid-cols-2 gap-1.5 text-slate-700">
                                        <div><span class="text-slate-400">الجنس / الميلاد:</span> <strong>{{ \App\Support\StaffConstants::genderLabel($emp->gender) }} ({{ $emp->date_of_birth ? $emp->date_of_birth->format('Y') : '-' }})</strong></div>
                                        <div><span class="text-slate-400">أول تعيين:</span> <strong class="font-mono">{{ $firstAppDate ? $firstAppDate->format('Y-m-d') : '-' }}</strong></div>
                                        <div><span class="text-slate-400">الوظيفة بالراتب:</span> <strong>{{ $payroll?->jobTitle?->title_name_ar ?? $empRec?->jobTitle?->title_name_ar ?? '-' }}</strong></div>
                                        <div><span class="text-slate-400">الدرجة بالراتب:</span> <strong>{{ $payroll?->jobGrade?->grade_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? '-' }}</strong></div>
                                        <div><span class="text-slate-400">مؤهل التعيين:</span> <strong>{{ $emp->appointmentQualLevel?->level_name_ar ?? '-' }}</strong></div>
                                        <div><span class="text-slate-400">الرتبة المعين بها:</span> <strong>{{ $earliestRankHistory?->academicRank?->rank_name_ar ?? '-' }}</strong></div>
                                    </div>
                                </details>
                            </div>
                        @empty
                            <div class="p-6 text-center text-slate-400 font-bold border border-slate-200 rounded-lg bg-white">
                                لا توجد سجلات مطابقة للفلترة الحالية.
                            </div>
                        @endforelse
                    </div>

                    <!-- جدول الـ 19 عموداً الرسمي للديسكتوب والطباعة فقط -->
                    <div class="hidden md:block print:block overflow-x-auto w-full border border-slate-300 rounded-xs">
                        <table class="w-full text-right text-[10px] border-collapse whitespace-nowrap">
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
                            <tbody class="divide-y divide-slate-200">
                                @forelse($rosterEmployees as $idx => $emp)
                                    @php
                                        $empRec = $emp->active_employment;
                                        $ou = $emp->current_unit;
                                        $faculty = $ou?->parent ?? $ou;
                                        $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
                                        $payroll = $emp->latestPayroll;
                                        $earliestRankHistory = $emp->academicStaff?->rankHistories->sortBy('start_date')->first();
                                        $firstAppDate = $emp->first_appointment_date
                                            ?? $emp->academicStaff?->academic_appointment_date
                                            ?? $emp->administrativeStaff?->admin_appointment_date
                                            ?? $empRec?->start_date;
                                    @endphp
                                    <tr class="hover:bg-slate-50 {{ $idx % 2 == 1 ? 'bg-slate-50/60' : '' }}">
                                        <td class="p-1 border border-slate-300 text-center font-mono font-bold">{{ $idx + 1 }}</td>
                                        <td class="p-1 border border-slate-300 font-bold text-primary">
                                            <a href="{{ route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]) }}" class="hover:underline">
                                                {{ $emp->full_name_ar }}
                                            </a>
                                        </td>
                                        <td class="p-1 border border-slate-300 text-center">{{ \App\Support\StaffConstants::genderLabel($emp->gender) }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-mono">{{ $emp->date_of_birth ? $emp->date_of_birth->format('Y') : '-' }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-semibold">{{ $empRec?->jobPosition?->position_name_ar ?? 'غير محدد' }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-mono">{{ $emp->national_id ?? '-' }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-mono font-bold">{{ $emp->employee_number ?? '-' }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-bold text-primary">{{ $payroll?->payrollStatus?->status_name_ar ?? 'غير محدد' }}</td>
                                        <td class="p-1 border border-slate-300">{{ $payroll?->jobTitle?->title_name_ar ?? $empRec?->jobTitle?->title_name_ar ?? 'غير محدد' }}</td>
                                        <td class="p-1 border border-slate-300 text-center">{{ $payroll?->jobGrade?->grade_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'غير محدد' }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-mono">{{ $firstAppDate ? $firstAppDate->format('Y-m-d') : '-' }}</td>
                                        <td class="p-1 border border-slate-300 text-slate-600">{{ $emp->initial_appointing_entity ?? ($faculty?->unit_name_ar ?? '-') }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-mono">{{ $emp->academicStaff?->academic_appointment_date ? $emp->academicStaff->academic_appointment_date->format('Y-m-d') : '-' }}</td>
                                        <td class="p-1 border border-slate-300 font-medium">{{ $emp->appointmentQualLevel?->level_name_ar ?? 'غير محدد' }}</td>
                                        <td class="p-1 border border-slate-300 text-center">{{ $earliestRankHistory?->academicRank?->rank_name_ar ?? '-' }}</td>
                                        <td class="p-1 border border-slate-300 font-bold">{{ $faculty?->unit_name_ar ?? 'غير محدد' }}</td>
                                        <td class="p-1 border border-slate-300">{{ $dept?->unit_name_ar ?? '-' }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-bold text-primary">{{ $emp->current_academic_rank?->rank_name_ar ?? ($empRec?->jobTitle?->title_name_ar ?? '-') }}</td>
                                        <td class="p-1 border border-slate-300 text-center font-bold text-emerald-800">{{ $empRec?->employmentStatus?->status_name_ar ?? 'غير محدد' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="19" class="p-8 text-center text-slate-400 font-bold">
                                            لا توجد سجلات مطابقة للفلترة الحالية.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                </div>
            </div>

        </div>
