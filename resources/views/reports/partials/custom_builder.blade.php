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
            $activeCustomAdvCount = collect(['faculty_id', 'approval_status', 'contract_status'])
                ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
                ->count();
            $hasCustomFilter = $activeCustomAdvCount > 0 || ($currentCustomStaff !== 'all' && $currentCustomStaff !== '');
        @endphp
        <div id="custom-builder-wrapper" class="flex-1 flex flex-col min-h-0 gap-1 pb-0 w-full max-w-full overflow-hidden">
            
            <!-- لوحة التحكم وتحديد الأعمدة المدمجة بهوية النظام (Print Hidden) -->
            <form id="custom-builder-form" method="GET" action="{{ route('reports.index') }}" class="bg-white border border-slate-200 shadow-xs shrink-0 rounded-xs select-none print:hidden flex flex-col w-full max-w-full">
                <input type="hidden" name="type" value="custom_builder">
                <input type="hidden" name="staff_type" id="custom-staff-type-input" value="{{ $currentCustomStaff }}">

                <!-- شريط الإجراءات والفلترة العلوي المدمج (سطر واحد) -->
                <div class="px-3 py-2 bg-white border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 w-full max-w-full text-xs">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                        <div class="relative w-44 sm:w-48 shrink-0">
                            <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                                   placeholder="بحث بالاسم أو الرقم..."
                                   class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                            <i class="fa-solid fa-magnifying-glass absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                        </div>
                        <div class="inline-flex flex-wrap items-center bg-slate-100/80 border border-slate-200 rounded-md p-0.5 gap-0.5">
                            @foreach($customStaffPills as $stVal => $stLabel)
                                <x-button type="button"
                                        :variant="$currentCustomStaff === $stVal ? 'primary' : 'plain'"
                                        size="none"
                                        onclick="document.getElementById('custom-staff-type-input').value='{{ $stVal }}'; this.form.requestSubmit();"
                                        class="px-2 py-0.5 rounded text-compact {{ $currentCustomStaff === $stVal ? 'shadow-2xs' : 'text-slate-600 hover:text-primary hover:bg-white' }}">
                                    {{ $stLabel }}
                                </x-button>
                            @endforeach
                        </div>

                        <x-button type="button"
                                :variant="$activeCustomAdvCount > 0 ? 'primary-soft' : 'secondary'"
                                size="xs"
                                onclick="document.getElementById('custom-adv-filters').classList.toggle('hidden')"
                                class="px-2.5 text-xs gap-1.5 rounded-md {{ $activeCustomAdvCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                            <i class="fa-solid fa-sliders text-compact"></i>
                            <span>تصفية</span>
                            @if($activeCustomAdvCount > 0)
                                <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeCustomAdvCount }}</span>
                            @endif
                        </x-button>

                        <x-button type="button" variant="secondary" size="xs" onclick="toggleColumnsPanel()" id="btn-toggle-columns"
                                class="px-2.5 text-xs gap-1.5 rounded-md"
                                title="طي أو إظهار لوحة اختيار الأعمدة">
                            <i id="icon-toggle-columns" class="fa-solid fa-table-columns text-primary text-compact"></i>
                            <span id="text-toggle-columns">الأعمدة</span>
                            <span id="custom-selected-count-badge" class="bg-primary/10 text-primary font-mono px-1.5 py-0.2 rounded-full text-2xs">{{ count($selectedColumns) }}</span>
                        </x-button>

                        @if($hasCustomFilter)
                            <x-button :href="route('reports.index', ['type' => 'custom_builder'])" variant="subtle" size="xs" class="rounded-md text-slate-600" title="إعادة ضبط التصفية" icon="fa-solid fa-rotate-left" />
                        @endif
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <span class="text-compact font-mono bg-slate-50 border border-slate-200 text-slate-700 px-2 py-1 rounded font-bold">
                            النتائج: <span id="custom-loaded-count" data-count-mode="number">{{ count($customReportData) }}</span> / <strong class="text-primary">{{ $customTotalCount ?? count($customReportData) }}</strong>
                        </span>
                        <x-button type="submit" variant="primary" size="xs" class="text-xs px-3 py-1 rounded-md border-primary-dark shadow-2xs" icon="fa-solid fa-arrows-rotate text-gold text-2xs">
                            توليد
                        </x-button>
                    </div>
                </div>

                <!-- لوحة الفلاتر المتقدمة القابلة للطي -->
                <div id="custom-adv-filters" class="{{ $activeCustomAdvCount > 0 ? '' : 'hidden ' }}px-3 py-2 bg-slate-50/70 border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الجهة / الكلية</label>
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
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">حالة الاعتماد</label>
                        <select name="approval_status" onchange="this.form.requestSubmit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-dark font-medium focus:outline-none focus:border-primary rounded-md">
                            <option value="all">الكل</option>
                            <option value="approved" {{ request('approval_status') === 'approved' ? 'selected' : '' }}>معتمد رسمياً</option>
                            <option value="pending" {{ request('approval_status') === 'pending' ? 'selected' : '' }}>قيد انتظار الاعتماد</option>
                            <option value="under_review" {{ request('approval_status') === 'under_review' ? 'selected' : '' }}>قيد المراجعة</option>
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">حالة العقد</label>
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
                        <div class="flex items-center justify-between border-b border-slate-100 pb-1.5 mb-2 text-compact">
                            <span class="text-slate-500 font-semibold">اختر الأعمدة المطلوب تضمينها في التقرير:</span>
                            <div class="flex items-center gap-2">
                                <x-button type="button" variant="link-primary" size="inline" class="text-compact" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = true); updateColumnsCount();">
                                    تحديد الكل
                                </x-button>
                                <span class="text-slate-300">|</span>
                                <x-button type="button" variant="link-muted" size="inline" class="text-compact text-slate-500 hover:text-dark hover:underline font-semibold" onclick="document.querySelectorAll('.cb-col-check').forEach(c => c.checked = false); updateColumnsCount();">
                                    إلغاء التحديد
                                </x-button>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 gap-1.5 text-xs w-full max-w-full">
                            @foreach($availableColumns as $cKey => $cLabel)
                                <label class="flex items-center gap-1.5 p-1 px-1.5 rounded-xs border border-slate-200 hover:bg-primary-surface hover:border-primary/40 cursor-pointer transition select-none text-compact font-semibold text-slate-800 min-w-0 overflow-hidden">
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
                         class="bg-slate-50 hover:bg-slate-100 border-t border-slate-200 py-0.5 text-center cursor-pointer text-2xs-plus font-bold text-slate-500 hover:text-primary transition flex items-center justify-center gap-1 select-none">
                        <i class="fa-solid fa-chevron-up text-micro"></i>
                        <span>طي لوحة خيارات الأعمدة لتوفير المساحة للجدول</span>
                    </div>
                </div>

            </form>

            <!-- منطقة عرض التقرير المخصص المتكاملة الممتدة لأسفل الشاشة (Data Grid) -->
            <div class="flex-1 bg-white border border-slate-300 shadow-2xs flex flex-col min-h-0 rounded-xs overflow-hidden print:border-none print:shadow-none">
                
                <div class="flex-1 overflow-auto no-scrollbar min-h-0 p-3 pb-12 md:pb-3 print:p-0">
                    
                    <!-- الترويسة المعتمدة للتقرير المخصص (تظهر في الطباعة والمعاينة) -->
                    <div class="border-b-2 border-primary pb-2 mb-2 select-none print:pb-1 print:mb-1">
                        <div class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 mb-1">
                            <div class="text-right text-compact font-bold text-slate-700 leading-snug print:text-[8px]">
                                <div class="font-black text-primary">الجمهورية اليمنية</div>
                                <div>جامعة إب - نيابة الشؤون الأكاديمية</div>
                                <div class="text-2xs text-muted print:text-[7px]">مركز تقارير ومصفوفات الكادر</div>
                            </div>
                            <x-university-logo class="w-11 h-11 sm:w-14 sm:h-14 print:w-9 print:h-9 shrink-0" />
                            <div class="text-left text-compact font-mono text-slate-700 leading-snug print:text-[8px]">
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
                        <h2 class="text-center text-sm md:text-base font-black text-dark tracking-wide mt-0.5 print:text-xs">
                            {{ $customTitleScope }} — {{ $selectedFacultyName }}
                        </h2>
                    </div>

                    <!-- هيكلية الهاتف: بطاقات التقرير المخصص حسب الأعمدة المختارة فقط -->
                    <div id="custom-builder-mobile-list" class="md:hidden print:hidden space-y-2.5 mb-2">
                        @include('reports.partials._custom_builder_mobile_cards', ['customReportData' => $customReportData, 'selectedColumns' => $selectedColumns, 'availableColumns' => $availableColumns])
                    </div>

                    <!-- جدول الأعمدة المخصصة عالي الكثافة للديسكتوب والطباعة فقط -->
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
                         class="hidden md:block print:block overflow-x-auto overflow-y-auto no-scrollbar max-h-[62vh] w-full border border-slate-300 rounded-xs">
                        <table class="w-full text-right text-xs border-collapse">
                            <thead class="bg-primary text-white font-bold sticky top-0 z-10 select-none text-compact border-b-2 border-gold shadow-xs">
                                <tr class="divide-x divide-x-reverse divide-primary-dark whitespace-nowrap">
                                    @foreach($selectedColumns as $cKey)
                                        <th class="py-1 px-2 text-center">
                                            {{ $availableColumns[$cKey] ?? $cKey }}
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody id="custom-builder-tbody" class="divide-y divide-slate-200 font-semibold text-dark text-compact">
                                @include('reports.partials._custom_builder_rows', ['customReportData' => $customReportData, 'selectedColumns' => $selectedColumns])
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

                    <div id="custom-scroll-spinner" class="hidden py-1.5 text-center print:hidden">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white border border-primary/25 shadow-xs text-2xs font-extrabold text-primary">
                            <span class="w-3 h-3 rounded-full border-2 border-primary/25 border-t-primary animate-spin"></span>
                            <span class="tracking-wide">UAS</span>
                        </span>
                    </div>

                    <div class="print:hidden mt-2">
                        <x-browse-cap-banner
                            bannerId="custom-scroll-container-cap-banner"
                            :capReached="$customCapReached ?? false"
                            :actualTotal="$customTotalCount ?? 0"
                            searchTarget="#custom-builder-form input[name='search']" />
                    </div>

                    <!-- تذييل التوقيعات عند الطباعة الرسمية -->
                    <div class="mt-6 pt-3 border-t border-slate-300 grid grid-cols-3 gap-4 text-center text-2xs-plus font-bold select-none print:mt-2 print:pt-1.5 print:text-[8px]">
                        <div class="space-y-6 print:space-y-2">
                            <p>المختص / إعداد التقرير</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                        <div class="space-y-6 print:space-y-2">
                            <p>مدير عام الشؤون الأكاديمية</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                        <div class="space-y-6 print:space-y-2">
                            <p>نائب رئيس الجامعة للشؤون الأكاديمية</p>
                            <p class="text-slate-300 font-mono">.................................</p>
                        </div>
                    </div>

                </div>

            </div>

        </div>
