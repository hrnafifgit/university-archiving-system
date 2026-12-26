        <div class="flex-1 flex gap-1 min-h-0 overflow-hidden relative w-full max-w-full">
            
            <!-- خلفية التعتيم للهاتف المحمول عند فتح قائمة الكادر الجانبية -->
            <div id="emp-drawer-backdrop" onclick="closeEmpDrawer()"
                 class="fixed inset-0 bg-slate-900/60 z-[45] transition-opacity duration-200 hidden md:hidden"></div>

            <!-- قائمة الكادر الجانبية للاختيار السريع عالي الكثافة (Print Hidden) -->
            <!-- على الشاشات الصغيرة تنطوي خارج الشاشة وتنزلق بالسهم الجانبي، وعلى الحواسيب تظل ثابتة بأناقة -->
            <div id="emp-sidebar"
                 class="fixed inset-y-0 right-0 z-50 md:z-auto w-[min(86vw,300px)] h-dvh md:h-auto bg-white border-l border-slate-300 shadow-2xl flex flex-col min-h-0 print:hidden transition-transform duration-300 ease-in-out md:static md:w-64 lg:w-72 md:border md:shadow-xs md:rounded-xs md:transform-none md:transition-none translate-x-full md:translate-x-0 overflow-hidden shrink-0">
                <div class="p-2 md:p-1.5 border-b border-slate-200 bg-slate-50 flex flex-wrap md:flex-nowrap items-center justify-between gap-1.5 shrink-0">
                    <!-- زر السهم الجانبي لطي وإغلاق القائمة على شاشات الهاتف -->
                    <x-button type="button" variant="ghost" size="none" onclick="closeEmpDrawer()"
                            class="md:hidden hover:text-primary px-2 py-1 rounded hover:bg-slate-200 text-xs shrink-0 gap-1"
                            title="طي القائمة"
                            icon="fa-solid fa-chevron-right text-primary text-xs">
                        طي
                    </x-button>
                    <span id="emp-sidebar-count" class="order-2 md:order-3 text-2xs font-mono font-bold bg-primary-surface text-primary px-1.5 py-0.5 rounded border border-primary/20 shrink-0">
                        {{ $sidebarTotal ?? count($employeeList) }}
                    </span>
                    <form id="emp-sidebar-search-form" method="GET" action="{{ route('reports.index') }}" class="order-3 md:order-2 flex w-full md:w-auto md:flex-1 items-center">
                        <input type="hidden" name="type" value="individual">
                        <div class="relative w-full">
                            <input type="text" id="emp-sidebar-search-input" name="search_emp" value="{{ request('search_emp') }}" placeholder="بحث بالاسم أو الرقم..." autocomplete="off"
                                   class="w-full h-8 md:h-7 text-xs border border-slate-300 px-2 py-0.5 bg-white focus:outline-none focus:border-primary pr-6 font-bold rounded-md md:rounded-xs">
                            <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-muted text-[10px] pointer-events-none"></i>
                        </div>
                    </form>
                </div>

                <div id="emp-sidebar-list" class="flex-1 overflow-y-auto no-scrollbar divide-y divide-slate-100 min-h-0 pb-6 md:pb-0">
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
