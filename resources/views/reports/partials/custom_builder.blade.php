        @php
            $customStaffPills = [
                'all' => 'الكل',
                'academic' => 'أكاديمي',
                'administrative' => 'إداري',
                'dual' => 'مزدوج',
                'hourly' => 'متعاقد',
            ];
            $currentCustomStaff = (string) request('staff_type', 'all');
            $activeCustomAdvCount = collect(['faculty_id', 'approval_status', 'contract_status'])
                ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
                ->count();
            $hasCustomFilter = $activeCustomAdvCount > 0 || ($currentCustomStaff !== 'all' && $currentCustomStaff !== '');
        @endphp
        <div id="custom-builder-wrapper" class="flex-1 flex flex-col min-h-0 gap-1 pb-0 w-full max-w-full overflow-hidden">
            
            <!-- لوحة التحكم وتحديد الأعمدة المدمجة بهوية النظام (Print Hidden) -->
            <form method="GET" action="{{ route('reports.index') }}" class="bg-white border border-slate-200 shadow-xs shrink-0 rounded-xs select-none print:hidden flex flex-col w-full max-w-full">
                <input type="hidden" name="type" value="custom_builder">
                <input type="hidden" name="staff_type" id="custom-staff-type-input" value="{{ $currentCustomStaff }}">

                <!-- شريط الإجراءات والفلترة العلوي المدمج (سطر واحد) -->
                <div class="px-3 py-2 bg-white border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 w-full max-w-full text-xs">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                        <div class="inline-flex flex-wrap items-center bg-slate-100/80 border border-slate-200 rounded-md p-0.5 gap-0.5">
                            @foreach($customStaffPills as $stVal => $stLabel)
                                <button type="button"
                                        onclick="document.getElementById('custom-staff-type-input').value='{{ $stVal }}'; this.form.requestSubmit();"
                                        class="px-2 py-0.5 rounded font-bold transition text-[11px] whitespace-nowrap cursor-pointer {{ $currentCustomStaff === $stVal ? 'bg-primary text-white shadow-2xs' : 'text-slate-600 hover:text-primary hover:bg-white' }}">
                                    {{ $stLabel }}
                                </button>
                            @endforeach
                        </div>

                        <button type="button"
                                onclick="document.getElementById('custom-adv-filters').classList.toggle('hidden')"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border font-bold cursor-pointer transition {{ $activeCustomAdvCount > 0 ? 'bg-primary/10 border-primary/40 text-primary' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' }}">
                            <i class="fa-solid fa-sliders text-[11px]"></i>
                            <span>تصفية</span>
                            @if($activeCustomAdvCount > 0)
                                <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-[10px]">{{ $activeCustomAdvCount }}</span>
                            @endif
                        </button>

                        <button type="button" onclick="toggleColumnsPanel()" id="btn-toggle-columns"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold cursor-pointer transition"
                                title="طي أو إظهار لوحة اختيار الأعمدة">
                            <i id="icon-toggle-columns" class="fa-solid fa-table-columns text-primary text-[11px]"></i>
                            <span id="text-toggle-columns">الأعمدة</span>
                            <span id="custom-selected-count-badge" class="bg-primary/10 text-primary font-mono px-1.5 py-0.2 rounded-full text-[10px]">{{ count($selectedColumns) }}</span>
                        </button>

                        @if($hasCustomFilter)
                            <a href="{{ route('reports.index', ['type' => 'custom_builder']) }}" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-md border border-slate-300 font-bold" title="إعادة ضبط التصفية">
                                <i class="fa-solid fa-rotate-left"></i>
                            </a>
                        @endif
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <span class="text-[11px] font-mono bg-slate-50 border border-slate-200 text-slate-700 px-2 py-1 rounded font-bold">
                            النتائج: <strong class="text-primary">{{ count($customReportData) }}</strong>
                        </span>
                        <button type="submit"
                                class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 rounded-md text-xs transition border border-primary-dark flex items-center gap-1 shadow-2xs cursor-pointer">
                            <i class="fa-solid fa-arrows-rotate text-gold text-[10px]"></i>
                            <span>توليد</span>
                        </button>
                    </div>
                </div>

                <!-- لوحة الفلاتر المتقدمة القابلة للطي -->
                <div id="custom-adv-filters" class="{{ $activeCustomAdvCount > 0 ? '' : 'hidden ' }}px-3 py-2 bg-slate-50/70 border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                    <div class="min-w-0">
                        <label class="block text-[10.5px] font-bold text-slate-500 mb-1">الجهة / الكلية</label>
                        <select name="faculty_id" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-dark font-medium focus:outline-none focus:border-primary rounded-md truncate">
                            <option value="all">-- كافة الكليات والمراكز (الكل) --</option>
                            @foreach($faculties as $f)
                                <option value="{{ $f->organizational_unit_id }}" {{ request('faculty_id') == $f->organizational_unit_id ? 'selected' : '' }}>
                                    {{ $f->unit_name_ar }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-[10.5px] font-bold text-slate-500 mb-1">حالة الاعتماد</label>
                        <select name="approval_status" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-dark font-medium focus:outline-none focus:border-primary rounded-md">
                            <option value="all">الكل</option>
                            <option value="approved" {{ request('approval_status') === 'approved' ? 'selected' : '' }}>معتمد رسمياً</option>
                            <option value="pending" {{ request('approval_status') === 'pending' ? 'selected' : '' }}>قيد انتظار الاعتماد</option>
                            <option value="under_review" {{ request('approval_status') === 'under_review' ? 'selected' : '' }}>قيد المراجعة</option>
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-[10.5px] font-bold text-slate-500 mb-1">حالة العقد</label>
                        <select name="contract_status" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-dark font-medium focus:outline-none focus:border-primary rounded-md">
                            <option value="all">الكل</option>
                            <option value="active" {{ request('contract_status') === 'active' ? 'selected' : '' }}>سارٍ</option>
                            <option value="expired" {{ request('contract_status') === 'expired' ? 'selected' : '' }}>منتهٍ</option>
                            <option value="upcoming" {{ request('contract_status') === 'upcoming' ? 'selected' : '' }}>قادم</option>
                        </select>
                    </div>
                </div>

                <!-- شبكة اختيار الأعمدة الحديثة عالية الكثافة (مطوية افتراضياً لتوفير المساحة) -->
                <div id="columns-selection-panel" class="hidden transition-opacity duration-200 w-full max-w-full border-b border-slate-200">
                    <div class="px-2 pt-1.5 pb-2 bg-white w-full max-w-full">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-1.5 mb-2 text-[11px]">
                            <span class="text-slate-500 font-semibold">اختر الأعمدة المطلوب تضمينها في التقرير:</span>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = true); updateColumnsCount();" 
                                        class="text-primary hover:underline font-bold cursor-pointer">
                                    تحديد الكل
                                </button>
                                <span class="text-slate-300">|</span>
                                <button type="button" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = false); updateColumnsCount();" 
                                        class="text-slate-500 hover:text-dark hover:underline font-semibold cursor-pointer">
                                    إلغاء التحديد
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 gap-1.5 text-xs w-full max-w-full">
                            @foreach($availableColumns as $cKey => $cLabel)
                                <label class="flex items-center gap-1.5 p-1 px-1.5 rounded-xs border border-slate-200 hover:bg-primary-surface hover:border-primary/40 cursor-pointer transition select-none text-[11px] font-semibold text-slate-800 min-w-0 overflow-hidden">
                                    <input type="checkbox" name="columns[]" value="{{ $cKey }}" 
                                           onchange="updateColumnsCount()"
                                           class="cb-col-check w-3.5 h-3.5 accent-primary rounded-xs cursor-pointer shrink-0" 
                                           {{ in_array($cKey, $selectedColumns) ? 'checked' : '' }}>
                                    <span class="truncate block min-w-0" title="{{ $cLabel }}">{{ $cLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <!-- شريط سفلي سريع للطي بعد الاختيار -->
                    <div onclick="toggleColumnsPanel()" 
                         class="bg-slate-50 hover:bg-slate-100 border-t border-slate-200 py-0.5 text-center cursor-pointer text-[10.5px] font-bold text-slate-500 hover:text-primary transition flex items-center justify-center gap-1 select-none">
                        <i class="fa-solid fa-chevron-up text-[9px]"></i>
                        <span>طي لوحة خيارات الأعمدة لتوفير المساحة للجدول</span>
                    </div>
                </div>

            </form>

            <script nonce="{{ $cspNonce ?? '' }}">
            (function () {
                window.updateColumnsCount = function () {
                    const checked = document.querySelectorAll('.cb-col-check:checked').length;
                    const badge = document.getElementById('custom-selected-count-badge');
                    if (badge) badge.textContent = checked;
                };

                window.toggleColumnsPanel = function () {
                    const panel = document.getElementById('columns-selection-panel');
                    const btn = document.getElementById('btn-toggle-columns');
                    if (!panel) return;

                    const isHidden = panel.classList.contains('hidden');
                    panel.classList.toggle('hidden', !isHidden);
                    if (btn) {
                        btn.classList.toggle('bg-primary/10', isHidden);
                        btn.classList.toggle('border-primary/40', isHidden);
                        btn.classList.toggle('text-primary', isHidden);
                    }
                    localStorage.setItem('uas_custom_columns_collapsed', isHidden ? 'false' : 'true');
                };

                window.restoreCustomColumnsState = function () {
                    if (localStorage.getItem('uas_custom_columns_collapsed') === 'false') {
                        const panel = document.getElementById('columns-selection-panel');
                        const btn = document.getElementById('btn-toggle-columns');
                        if (panel) panel.classList.remove('hidden');
                        if (btn) {
                            btn.classList.add('bg-primary/10', 'border-primary/40', 'text-primary');
                        }
                    }
                };

                if (!window.__uasCustomBuilderBound) {
                    window.__uasCustomBuilderBound = true;
                    document.addEventListener('uas:page-load', window.restoreCustomColumnsState);
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', window.restoreCustomColumnsState, { once: true });
                } else {
                    window.restoreCustomColumnsState();
                }
            })();
            </script>

            <!-- منطقة عرض التقرير المخصص المتكاملة الممتدة لأسفل الشاشة (Data Grid) -->
            <div class="flex-1 bg-white border border-slate-300 shadow-2xs flex flex-col min-h-0 rounded-xs overflow-hidden print:border-none print:shadow-none">
                
                <div class="flex-1 overflow-auto min-h-0 p-3 print:p-0">
                    
                    <!-- الترويسة المعتمدة للتقرير المخصص (تظهر في الطباعة والمعاينة) -->
                    <div class="border-b-2 border-primary pb-2 mb-2 select-none">
                        <div class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 mb-1">
                            <div class="text-right text-[11px] font-bold text-slate-700 leading-snug">
                                <div class="font-black text-primary">الجمهورية اليمنية</div>
                                <div>جامعة إب - نيابة الشؤون الأكاديمية</div>
                                <div class="text-[10px] text-muted">مركز تقارير ومصفوفات الكادر</div>
                            </div>
                            <x-university-logo class="w-11 h-11 sm:w-14 sm:h-14 shrink-0" />
                            <div class="text-left text-[11px] font-mono text-slate-700 leading-snug">
                                <div>التاريخ: <span class="font-bold text-dark">{{ date('Y/m/d') }}</span></div>
                                <div>الجهة: <span class="font-bold text-primary">{{ $selectedFacultyName }}</span></div>
                                <div>العدد: <span class="font-bold text-gold">{{ $customTotalCount ?? count($customReportData) }}</span></div>
                            </div>
                        </div>

                        @php
                            $customTitleScope = match(request('staff_type')) {
                                'hourly' => 'تقرير بيانات المتعاقدين',
                                'administrative' => 'تقرير بيانات الكادر الإداري',
                                'dual' => 'تقرير بيانات الكادر المزدوج',
                                'academic' => 'تقرير بيانات الكادر الأكاديمي',
                                default => 'تقرير بيانات كادر الجامعة',
                            };
                        @endphp
                        <h2 class="text-center text-sm md:text-base font-black text-dark tracking-wide mt-0.5">
                            {{ $customTitleScope }} — {{ $selectedFacultyName }}
                        </h2>
                    </div>

                    <!-- هيكلية الهاتف: بطاقات التقرير المخصص حسب الأعمدة المختارة فقط -->
                    <div class="md:hidden print:hidden space-y-2.5 mb-2">
                        @forelse($customReportData as $idx => $row)
                            <div class="border border-slate-200 rounded-lg bg-white p-2.5 shadow-2xs text-xs space-y-1.5">
                                <div class="flex items-center justify-between border-b border-slate-100 pb-1">
                                    <span class="font-extrabold text-primary">{{ $row['full_name_ar'] ?? ('سجل #' . ($idx + 1)) }}</span>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 font-mono text-[10px] text-slate-600">#{{ $row['serial'] ?? ($idx + 1) }}</span>
                                </div>
                                <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                    @foreach($selectedColumns as $cKey)
                                        @if($cKey !== 'serial' && $cKey !== 'full_name_ar')
                                            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                                                <span class="block text-[10px] text-slate-500 truncate">{{ $availableColumns[$cKey] ?? $cKey }}</span>
                                                <strong class="text-slate-900 break-words">
                                                    @if($cKey === 'doc_link' && !empty($row['doc_name']))
                                                        <span class="text-primary">مرفق</span>
                                                    @else
                                                        {{ $row[$cKey] ?? '—' }}
                                                    @endif
                                                </strong>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <div class="p-6 text-center text-slate-400 font-bold border border-slate-200 rounded-lg bg-white">لا توجد نتائج مطابقة</div>
                        @endforelse
                    </div>

                    <!-- جدول الأعمدة المخصصة عالي الكثافة للديسكتوب والطباعة فقط -->
                    <div class="hidden md:block print:block overflow-x-auto w-full border border-slate-300 rounded-xs">
                        <table class="w-full text-right text-xs border-collapse">
                            <thead class="bg-primary text-white font-bold sticky top-0 z-10 select-none text-[11px] border-b-2 border-gold shadow-xs">
                                <tr class="divide-x divide-x-reverse divide-primary-dark whitespace-nowrap">
                                    @foreach($selectedColumns as $cKey)
                                        <th class="py-1 px-2 text-center">
                                            {{ $availableColumns[$cKey] ?? $cKey }}
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 font-semibold text-dark text-[11px]">
                                @forelse($customReportData as $idx => $row)
                                    <tr class="hover:bg-primary-surface transition divide-x divide-x-reverse divide-slate-200 {{ $idx % 2 == 0 ? 'bg-white' : 'bg-[#fcfdfd]' }} whitespace-nowrap">
                                        @foreach($selectedColumns as $cKey)
                                            @php
                                                $isNumericOrCode = in_array($cKey, ['serial', 'employee_number', 'national_id', 'date_of_birth', 'bachelor_date', 'master_date', 'phd_date', 'phone_number', 'first_appointment_date', 'academic_appointment_date', 'decision_date']);
                                                $isCentered = $isNumericOrCode || in_array($cKey, ['gender', 'appointment_basis', 'payroll_status', 'payroll_job_grade', 'initial_rank', 'academic_rank', 'academic_status', 'decision_status']);
                                            @endphp
                                            <td class="py-1 px-2 {{ $isCentered ? 'text-center' : 'text-right' }} {{ $isNumericOrCode ? 'font-mono text-slate-700' : '' }} {{ $cKey === 'serial' ? 'font-mono font-bold text-muted w-10 text-center' : '' }} {{ $cKey === 'full_name_ar' ? 'font-bold text-primary' : '' }}">
                                                @if($cKey === 'doc_link' && !empty($row['doc_name']))
                                                    <span class="text-primary hover:underline font-bold cursor-pointer">فتح الملف</span>
                                                @else
                                                    {{ $row[$cKey] ?? '—' }}
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ count($selectedColumns) }}" class="py-12 text-center text-muted font-bold">
                                            <i class="fa-solid fa-inbox text-3xl text-slate-300 mb-2 block"></i>
                                            لا توجد بيانات مطابقة لمعايير التقرير المحددة.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot class="bg-slate-100 font-bold text-dark border-t-2 border-slate-300">
                                <tr>
                                    <td colspan="{{ count($selectedColumns) }}" class="py-1 px-2 text-center text-xs text-muted font-mono">
                                        إجمالي عدد السجلات المطابقة: <strong class="text-primary font-bold">{{ $customTotalCount ?? count($customReportData) }}</strong> عضواً
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    @if(!empty($customPaginator) && $customPaginator->hasPages())
                        <div class="mt-3 pt-2 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs print:hidden">
                            <div class="text-slate-500 font-mono">
                                عرض {{ $customPaginator->firstItem() }}–{{ $customPaginator->lastItem() }} من أصل {{ $customPaginator->total() }}
                            </div>
                            <div>
                                {{ $customPaginator->links() }}
                            </div>
                        </div>
                    @endif

                    <!-- تذييل التوقيعات عند الطباعة الرسمية -->
                    <div class="mt-6 pt-3 border-t border-slate-300 grid grid-cols-3 gap-4 text-center text-[10.5px] font-bold select-none">
                        <div class="space-y-6">
                            <p>المختص / إعداد التقرير</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                        <div class="space-y-6">
                            <p>مدير عام الشؤون الأكاديمية</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                        <div class="space-y-6">
                            <p>نائب رئيس الجامعة للشؤون الأكاديمية</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                    </div>

                </div>

            </div>

        </div>
