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
                    <button type="button" onclick="closeEmpDrawer()" 
                            class="md:hidden text-slate-600 hover:text-primary p-1 rounded hover:bg-slate-200 flex items-center gap-1 text-xs font-bold shrink-0 cursor-pointer" 
                            title="طي القائمة">
                        <i class="fa-solid fa-chevron-right text-primary text-xs"></i>
                        <span>طي</span>
                    </button>
                    <form id="emp-sidebar-search-form" method="GET" action="{{ route('reports.index') }}" class="flex-1 flex items-center">
                        <input type="hidden" name="type" value="individual">
                        <div class="relative w-full">
                            <input type="text" id="emp-sidebar-search-input" name="search_emp" value="{{ request('search_emp') }}" placeholder="بحث بالاسم أو الرقم..." autocomplete="off"
                                   class="w-full text-xs border border-slate-300 px-2 py-0.5 bg-white focus:outline-none focus:border-primary pr-5 font-bold rounded-xs">
                            <i class="fa-solid fa-search absolute right-1.5 top-1.5 text-muted text-[9px]"></i>
                        </div>
                    </form>
                    <span id="emp-sidebar-count" class="text-[10px] font-mono font-bold bg-primary-surface text-primary px-1.5 py-0.5 rounded border border-primary/20 shrink-0">
                        {{ $sidebarTotal ?? count($employeeList) }}
                    </span>
                </div>

                <div id="emp-sidebar-list" class="flex-1 overflow-y-auto divide-y divide-slate-100 min-h-0">
                    @include('reports.partials._individual_sidebar_list')
                </div>
            </div>

            <!-- منطقة المعاينة المباشرة مع بطاقة قراءة هاتفية متكاملة + عارض A4 التفاعلي -->
            <div id="individual-preview-pane"
                 class="flex-1 flex flex-col lg:min-h-0 overflow-hidden bg-[#c9d3db] rounded-xs border border-slate-300 relative print:bg-white print:border-none w-full max-w-full transition-opacity duration-150">
                @include('reports.partials._individual_preview')
            </div>

        </div>

        <!-- دالة تحكم درج قائمة الكادر المتجاوبة للشاشات الصغيرة + التبديل السلس لبيان الحالة دون تحديث الصفحة -->
        <script nonce="{{ $cspNonce ?? '' }}">
            (function () {
                let activeIndividualEmpId = @json($employee?->employee_id);
                let activeIndividualFetchController = null;
                let activeSidebarSearchController = null;
                let individualMobileMode = window.__individualMobileMode || 'cards';
                let sidebarPage = 1;
                let sidebarHasMore = @json($sidebarHasMore ?? false);
                let sidebarLoadingMore = false;

                window.openEmpDrawer = function () {
                    const sb = document.getElementById('emp-sidebar');
                    const bd = document.getElementById('emp-drawer-backdrop');
                    const icon = document.getElementById('emp-drawer-icon');
                    if (sb) {
                        sb.classList.remove('translate-x-full');
                        sb.classList.add('translate-x-0');
                    }
                    if (bd) bd.classList.remove('hidden');
                    if (icon) icon.className = 'fa-solid fa-chevron-right text-[10px] text-gold';
                };

                window.closeEmpDrawer = function () {
                    const sb = document.getElementById('emp-sidebar');
                    const bd = document.getElementById('emp-drawer-backdrop');
                    const icon = document.getElementById('emp-drawer-icon');
                    if (sb) {
                        sb.classList.add('translate-x-full');
                        sb.classList.remove('translate-x-0');
                    }
                    if (bd) bd.classList.add('hidden');
                    if (icon) icon.className = 'fa-solid fa-chevron-left text-[10px] text-emerald-200';
                };

                window.toggleEmpDrawer = function () {
                    const sb = document.getElementById('emp-sidebar');
                    if (!sb) return;
                    if (sb.classList.contains('translate-x-full')) {
                        window.openEmpDrawer();
                    } else {
                        window.closeEmpDrawer();
                    }
                };

                function highlightSidebarEmployee(empId) {
                    activeIndividualEmpId = empId || null;
                    document.querySelectorAll('#emp-sidebar-list a[data-emp-link]').forEach(function (link) {
                        const isSelected = Boolean(empId) && link.getAttribute('data-emp-id') === empId;
                        link.classList.toggle('bg-primary-surface', isSelected);
                        link.classList.toggle('border-r-3', isSelected);
                        link.classList.toggle('border-primary', isSelected);
                        link.classList.toggle('font-bold', isSelected);
                        const badge = link.querySelector('[data-emp-active-badge]');
                        if (badge) {
                            badge.classList.toggle('hidden', !isSelected);
                        }
                    });
                }

                window.loadIndividualEmployee = async function (empId, targetUrl, pushHistory = true) {
                    const pane = document.getElementById('individual-preview-pane');
                    if (!pane) {
                        window.location.href = targetUrl;
                        return;
                    }

                    highlightSidebarEmployee(empId);
                    window.closeEmpDrawer();

                    if (activeIndividualFetchController) {
                        activeIndividualFetchController.abort();
                    }
                    activeIndividualFetchController = new AbortController();

                    const fetchUrl = new URL(targetUrl, window.location.origin);
                    fetchUrl.searchParams.set('type', 'individual');
                    fetchUrl.searchParams.set('partial', 'preview');
                    if (empId) {
                        fetchUrl.searchParams.set('employee_id', empId);
                    }

                    pane.classList.add('opacity-60');

                    try {
                        const response = await fetch(fetchUrl.toString(), {
                            method: 'GET',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'text/html',
                            },
                            signal: activeIndividualFetchController.signal,
                        });

                        if (!response.ok) {
                            window.location.href = targetUrl;
                            return;
                        }

                        pane.innerHTML = await response.text();
                        pane.classList.remove('opacity-60');

                        if (typeof window.switchIndividualMode === 'function' && individualMobileMode === 'a4') {
                            window.switchIndividualMode('a4');
                        }
                        if (typeof window.initReportPreviewZoom === 'function') {
                            window.initReportPreviewZoom(true);
                        }

                        if (pushHistory && window.history && typeof window.history.pushState === 'function') {
                            window.history.pushState({ employeeId: empId }, '', targetUrl);
                        }
                    } catch (err) {
                        if (err && err.name === 'AbortError') return;
                        pane.classList.remove('opacity-60');
                        window.location.href = targetUrl;
                    }
                };

                async function refreshSidebarList(searchTerm, append = false) {
                    const listEl = document.getElementById('emp-sidebar-list');
                    const countEl = document.getElementById('emp-sidebar-count');
                    if (!listEl) return;

                    if (!append) {
                        sidebarPage = 1;
                        if (activeSidebarSearchController) {
                            activeSidebarSearchController.abort();
                        }
                        activeSidebarSearchController = new AbortController();
                    }

                    const url = new URL(@json(route('reports.index')), window.location.origin);
                    url.searchParams.set('type', 'individual');
                    url.searchParams.set('partial', 'sidebar');
                    url.searchParams.set('sidebar_page', String(sidebarPage));
                    if (searchTerm.trim() !== '') {
                        url.searchParams.set('search_emp', searchTerm.trim());
                    }
                    if (activeIndividualEmpId) {
                        url.searchParams.set('employee_id', activeIndividualEmpId);
                    }

                    try {
                        const res = await fetch(url.toString(), {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                            },
                            signal: activeSidebarSearchController ? activeSidebarSearchController.signal : undefined,
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (append) {
                            listEl.insertAdjacentHTML('beforeend', data.html || '');
                        } else {
                            listEl.innerHTML = data.html || '';
                            listEl.scrollTop = 0;
                        }
                        sidebarHasMore = Boolean(data.has_more);
                        if (countEl && typeof data.count !== 'undefined') {
                            countEl.textContent = data.count;
                        }
                    } catch (err) {
                        if (err && err.name === 'AbortError') return;
                    }
                }

                function initIndividualSidebar() {
                    const listEl = document.getElementById('emp-sidebar-list');
                    const searchInput = document.getElementById('emp-sidebar-search-input');

                    if (listEl) {
                        listEl.addEventListener('click', function (e) {
                            const link = e.target.closest('a[data-emp-link]');
                            if (!link) return;
                            if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) return;

                            e.preventDefault();
                            const empId = link.getAttribute('data-emp-id');
                            if (empId && empId === activeIndividualEmpId) {
                                window.closeEmpDrawer();
                                return;
                            }
                            window.loadIndividualEmployee(empId, link.href, true);
                        });

                        listEl.addEventListener('scroll', async function () {
                            if (!sidebarHasMore || sidebarLoadingMore) return;
                            if (listEl.scrollTop + listEl.clientHeight >= listEl.scrollHeight - 60) {
                                sidebarLoadingMore = true;
                                sidebarPage += 1;
                                try {
                                    await refreshSidebarList(searchInput ? searchInput.value : '', true);
                                } finally {
                                    sidebarLoadingMore = false;
                                }
                            }
                        });
                    }

                    const searchForm = document.getElementById('emp-sidebar-search-form');
                    let searchTimer = null;

                    if (searchForm && searchInput) {
                        searchForm.addEventListener('submit', function (e) {
                            e.preventDefault();
                            clearTimeout(searchTimer);
                            refreshSidebarList(searchInput.value);
                        });
                        searchInput.addEventListener('input', function () {
                            clearTimeout(searchTimer);
                            searchTimer = setTimeout(function () {
                                refreshSidebarList(searchInput.value);
                            }, 250);
                        });
                    }
                }

                if (!window.__uasIndSidebarBound) {
                    window.__uasIndSidebarBound = true;
                    document.addEventListener('uas:page-load', initIndividualSidebar);
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', initIndividualSidebar, { once: true });
                } else {
                    initIndividualSidebar();
                }

                if (!window.__indEscapeBound) {
                    window.__indEscapeBound = true;
                    document.addEventListener('keydown', function(e) {
                        if (e.key === 'Escape' && typeof window.closeEmpDrawer === 'function') {
                            window.closeEmpDrawer();
                        }
                    });
                }

                window.switchIndividualMode = function(mode) {
                    individualMobileMode = (mode === 'a4') ? 'a4' : 'cards';
                    window.__individualMobileMode = individualMobileMode;
                    const cards = document.getElementById('individual-mobile-summary');
                    const a4Wrap = document.getElementById('report-preview-container');
                    const zoomBar = document.getElementById('ind-zoom-controls');
                    const btnCards = document.getElementById('ind-mode-cards-btn');
                    const btnA4 = document.getElementById('ind-mode-a4-btn');
                    const isA4 = (mode === 'a4');

                    if (cards) cards.classList.toggle('hidden', isA4);
                    if (a4Wrap) {
                        a4Wrap.classList.toggle('hidden', !isA4);
                        a4Wrap.classList.toggle('flex', isA4);
                    }
                    if (zoomBar) {
                        zoomBar.classList.toggle('hidden', !isA4);
                        zoomBar.classList.toggle('flex', isA4);
                    }
                    if (btnCards) {
                        btnCards.className = !isA4
                            ? 'px-2 py-0.5 rounded font-bold bg-primary text-white cursor-pointer transition'
                            : 'px-2 py-0.5 rounded font-bold text-slate-600 cursor-pointer transition';
                    }
                    if (btnA4) {
                        btnA4.className = isA4
                            ? 'px-2 py-0.5 rounded font-bold bg-primary text-white cursor-pointer transition'
                            : 'px-2 py-0.5 rounded font-bold text-slate-600 cursor-pointer transition';
                    }
                    if (isA4 && typeof window.fitToPage === 'function') {
                        setTimeout(() => window.fitToPage(), 40);
                    }
                };
            })();
        </script>
