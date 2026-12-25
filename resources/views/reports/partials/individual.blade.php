        <div class="flex-1 flex gap-1 min-h-0 overflow-hidden relative w-full max-w-full">
            
            <!-- خلفية التعتيم للهاتف المحمول عند فتح قائمة الكادر الجانبية -->
            <div id="emp-drawer-backdrop" onclick="closeEmpDrawer()" 
                 class="fixed inset-0 bg-slate-900/60 z-40 transition-opacity duration-200 hidden md:hidden"></div>

            <!-- قائمة الكادر الجانبية للاختيار السريع عالي الكثافة (Print Hidden) -->
            <!-- على الشاشات الصغيرة تنطوي خارج الشاشة وتنزلق بالسهم الجانبي، وعلى الحواسيب تظل ثابتة بأناقة -->
            <div id="emp-sidebar" 
                 class="fixed inset-y-0 right-0 z-40 md:z-auto w-72 max-w-[85vw] bg-white border-l border-slate-300 shadow-2xl flex flex-col min-h-0 print:hidden transition-transform duration-300 ease-in-out md:static md:w-64 lg:w-72 md:border md:shadow-xs md:rounded-xs md:transform-none md:transition-none translate-x-full md:translate-x-0 overflow-hidden shrink-0">
                <div class="p-1 px-1.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-1">
                    <!-- زر السهم الجانبي لطي وإغلاق القائمة على شاشات الهاتف -->
                    <x-button type="button" variant="ghost" size="none" onclick="closeEmpDrawer()"
                            class="md:hidden hover:text-primary p-1 rounded hover:bg-slate-200 text-xs shrink-0"
                            title="طي القائمة"
                            icon="fa-solid fa-chevron-right text-primary text-xs">
                        طي
                    </x-button>
                    <form id="emp-sidebar-search-form" method="GET" action="{{ route('reports.index') }}" class="hidden md:flex flex-1 items-center">
                        <input type="hidden" name="type" value="individual">
                        <div class="relative w-full">
                            <input type="text" id="emp-sidebar-search-input" name="search_emp" value="{{ request('search_emp') }}" placeholder="بحث بالاسم أو الرقم..." autocomplete="off"
                                   class="w-full text-xs border border-slate-300 px-2 py-0.5 bg-white focus:outline-none focus:border-primary pr-5 font-bold rounded-xs">
                            <i class="fa-solid fa-search absolute right-1.5 top-1.5 text-muted text-micro"></i>
                        </div>
                    </form>
                    <span id="emp-sidebar-count" class="text-2xs font-mono font-bold bg-primary-surface text-primary px-1.5 py-0.5 rounded border border-primary/20 shrink-0">
                        {{ $sidebarTotal ?? count($employeeList) }}
                    </span>
                </div>

                <div id="emp-sidebar-list" class="flex-1 overflow-y-auto no-scrollbar divide-y divide-slate-100 min-h-0">
                    @include('reports.partials._individual_sidebar_list', ['employee' => $sidebarEmployee ?? $employee])
                </div>
                <x-browse-cap-banner
                    bannerId="emp-sidebar-cap-banner"
                    :capReached="$sidebarCapReached ?? false"
                    :actualTotal="$sidebarTotal ?? 0"
                    searchTarget="#emp-sidebar-search-input" />
            </div>

            <!-- منطقة المعاينة المباشرة مع عارض A4 التفاعلي -->
            <div id="individual-preview-pane"
                 class="flex-1 flex flex-col min-h-0 overflow-hidden bg-[#c9d3db] rounded-xs border border-slate-300 relative print:bg-white print:border-none w-full max-w-full transition-opacity duration-150">
                @include('reports.partials._individual_preview')
            </div>

        </div>

        @php
            $individualReportConfig = [
                'employeeId' => $activeEmployeeId ?? $employee?->employee_id,
                'deferPreview' => $deferIndividualPreview ?? false,
                'previewMode' => $previewMode ?? 'statement',
                'sidebarHasMore' => $sidebarHasMore ?? false,
                'reportsIndexUrl' => route('reports.index'),
            ];
        @endphp
        <script type="application/json" id="individual-report-config">@json($individualReportConfig)</script>
