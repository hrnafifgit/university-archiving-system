@extends('layouts.app')

@section('title', 'جامعة إب - دليل وسجلات الكادر')

@php
    $activeEmpFilterCount = collect(['staff_type', 'college_id', 'rank_id'])
        ->filter(fn ($k) => request()->filled($k))
        ->count();
    $hasAnyEmpFilter = $activeEmpFilterCount > 0 || request()->filled('search');
@endphp

@section('subnav_actions')
    @php
        $canExportEmp = in_array('employees.export', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN';
        $canUpdateEmp = in_array('employees.update', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN';
        $canDeleteEmp = in_array('employees.delete', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN';
        $canCreateEmp = in_array('employees.create', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN';
        $canSwitchArchive = in_array(session('logged_scope_level'), ['system', 'university']) || session('logged_role_code') === 'SUPER_ADMIN';
    @endphp
    <div class="flex flex-wrap items-center gap-2">
        {{-- شريط الإجراءات الجماعية: لا يظهر إلا عند تحديد سجل أو أكثر --}}
        <div id="bulk-actions-group" class="hidden items-center gap-1.5 rounded-md border border-primary/30 bg-primary-surface px-2 py-1">
            <span class="text-xs font-semibold text-primary">محدد: <span id="bulk-selected-count">0</span></span>
            @if($canUpdateEmp)
                <button type="button" id="top-bulk-transfer-btn" onclick="openBulkTransferModal()" class="btn btn-secondary btn-sm"><i class="fa-solid fa-right-left"></i> نقل</button>
            @endif
            @if($canExportEmp)
                <button type="button" id="top-bulk-export-btn" onclick="submitBulkExport('xlsx')" class="btn btn-secondary btn-sm"><i class="fa-solid fa-file-export"></i> تصدير المحدد</button>
            @endif
            @if($canDeleteEmp)
                @if(empty($isArchivedView))
                    <button type="button" id="top-bulk-status-btn" onclick="submitBulkStatus('archive')" class="btn btn-secondary btn-sm"><i class="fa-solid fa-box-archive"></i> أرشفة</button>
                @else
                    <button type="button" id="top-bulk-status-btn" onclick="submitBulkStatus('restore')" class="btn btn-secondary btn-sm"><i class="fa-solid fa-rotate-left"></i> تنشيط</button>
                @endif
            @endif
        </div>

        <span class="text-xs text-slate-500" title="عدد الكوادر المطابقة"><span id="header-loaded-count" class="font-semibold text-slate-700">{{ min(15, $totalMatched) }}</span> من <span id="header-total-count">{{ $totalMatched }}</span></span>

        <button type="button" id="top-emp-print-btn" onclick="handleTopEmployeePrint()" class="btn btn-secondary" title="طباعة القائمة أو بيان حالة السجل المحدد"><i class="fa-solid fa-print"></i> طباعة</button>

        @if($canExportEmp)
            <details class="relative">
                <summary class="btn btn-secondary list-none [&::-webkit-details-marker]:hidden"><i class="fa-solid fa-download"></i> تصدير <i class="fa-solid fa-chevron-down text-xs"></i></summary>
                <div class="absolute end-0 z-30 mt-1 w-44 rounded-md border border-line bg-white py-1 shadow-lg">
                    <a class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-slate-50" href="{{ route('employees.export', array_merge(request()->all(), ['format' => 'xlsx'])) }}"><i class="fa-solid fa-file-excel text-green-700"></i> ملف Excel <bdi class="text-xs text-slate-400">(.xlsx)</bdi></a>
                    <a class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-slate-50" href="{{ route('employees.export', array_merge(request()->all(), ['format' => 'csv'])) }}"><i class="fa-solid fa-file-csv text-slate-600"></i> ملف CSV <bdi class="text-xs text-slate-400">(UTF-8)</bdi></a>
                </div>
            </details>
        @endif

        @if($canCreateEmp)
            <a href="{{ route('employees.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus"></i> إضافة كادر</a>
        @endif
    </div>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    <!-- جدول السجلات المكتبي وبطاقات الهاتف المتكاملة -->
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">

        <!-- شريط التصفية المدمج (سطر واحد + لوحة فلاتر متقدمة قابلة للطي) -->
        <form id="filter-form" method="GET" action="{{ route('employees.index') }}" class="m-0 px-2.5 py-1.5 border-b border-slate-200 bg-slate-50/60 text-xs shrink-0 print:hidden w-full max-w-full">
            @if(request()->has('archived'))
                <input type="hidden" name="archived" value="{{ request('archived') }}">
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                    <div class="relative w-48 sm:w-60">
                        <input type="text" name="search" id="filter_search" value="{{ request('search') }}" data-auto-filter
                               placeholder="بحث بالاسم أو الرقم..."
                               class="w-full bg-white border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary font-medium rounded-md">
                        <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    </div>

                    <button type="button"
                            onclick="document.getElementById('employees-adv-filters').classList.toggle('hidden')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border font-bold cursor-pointer transition {{ $activeEmpFilterCount > 0 ? 'bg-primary/10 border-primary/40 text-primary' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' }}">
                        <i class="fa-solid fa-sliders text-xs"></i>
                        <span>تصفية</span>
                        @if($activeEmpFilterCount > 0)
                            <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-xs">{{ $activeEmpFilterCount }}</span>
                        @endif
                    </button>

                    @if($hasAnyEmpFilter)
                        <a href="{{ route('employees.index', request()->has('archived') ? ['archived' => request('archived')] : []) }}"
                           class="bg-white hover:bg-slate-100 text-slate-600 font-bold py-1 px-2 rounded-md text-xs transition border border-slate-300 shrink-0" title="إلغاء التصفية">
                            <i class="fa-solid fa-rotate-left text-xs"></i>
                        </a>
                    @endif
                </div>
            </div>

            <!-- لوحة التصفية المتقدمة القابلة للطي -->
            <div id="employees-adv-filters" class="{{ $activeEmpFilterCount > 0 ? '' : 'hidden ' }}pt-2 mt-1.5 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <div class="min-w-0">
                    <label class="block text-xs font-bold text-slate-500 mb-1">التصنيف الوظيفي</label>
                    <select name="staff_type" id="filter_staff_type" onchange="this.form.submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                        <option value="">كل الأصناف</option>
                        <option value="academic" {{ request('staff_type') == 'academic' ? 'selected' : '' }}>أكاديمي</option>
                        <option value="administrative" {{ request('staff_type') == 'administrative' ? 'selected' : '' }}>إداري</option>
                        <option value="dual" {{ request('staff_type') == 'dual' ? 'selected' : '' }}>مزدوج</option>
                        <option value="hourly" {{ request('staff_type') == 'hourly' ? 'selected' : '' }}>متعاقد بالساعة</option>
                    </select>
                </div>

                <div class="min-w-0">
                    <label class="block text-xs font-bold text-slate-500 mb-1">الكلية / الجهة</label>
                    <select name="college_id" id="filter_college" onchange="this.form.submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md truncate">
                        <option value="">كل الكليات والجهات</option>
                        @foreach($colleges as $col)
                            <option value="{{ $col->organizational_unit_id }}" {{ request('college_id') == $col->organizational_unit_id ? 'selected' : '' }}>
                                {{ $col->unit_name_ar }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-0">
                    <label class="block text-xs font-bold text-slate-500 mb-1">الرتبة العلمية</label>
                    <select name="rank_id" id="filter_rank" onchange="this.form.submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                        <option value="">كل الرتب</option>
                        @foreach($ranks as $rnk)
                            <option value="{{ $rnk->academic_rank_id }}" {{ request('rank_id') == $rnk->academic_rank_id ? 'selected' : '' }}>
                                {{ $rnk->rank_name_ar }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </form>
        
        <!-- 1) هيكلية الهاتف: بطاقات كادر مرتبة بدون تمرير أفقي أو تكدس -->
        <div id="employees-mobile-list" class="md:hidden divide-y divide-slate-200">
            @include('employees._mobile_cards', ['employees' => $employees])
        </div>

        <!-- 2) جدول السجلات المكتبي للديسكتوب والطباعة -->
        <div id="table-scroll-container" class="hidden md:block print:block flex-1 overflow-x-auto overflow-y-auto no-scrollbar min-h-0 relative">
            <table class="w-full min-w-[920px] text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        <th class="py-2.5 px-2 w-8 text-center print:hidden">
                            <input type="checkbox" id="bulk-select-all" class="rounded border-slate-300 text-primary focus:ring-primary cursor-pointer" title="تحديد / إلغاء تحديد الكل">
                        </th>
                        <th class="py-2.5 px-2.5 w-10 text-center text-slate-500 font-mono">#</th>
                        <th class="py-2.5 px-3 w-28 text-center text-slate-700 whitespace-nowrap">الرقم الوظيفي</th>
                        <th class="py-2.5 px-3 text-slate-900">الاسم الرباعي</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">التصنيف</th>
                        <th class="py-2.5 px-3 w-48 text-slate-700">الجهة / القسم</th>
                        <th class="py-2.5 px-3 w-36 text-slate-700">الرتبة / المسمى</th>
                        <th class="py-2.5 px-3 w-36 text-center text-slate-700">الحالة</th>
                    </tr>
                </thead>
                <tbody id="employees-tbody" class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    @include('employees._rows', ['employees' => $employees, 'startIndex' => 0])
                </tbody>
            </table>
        </div>

        <!-- مؤشر التحميل المشترك للديسكتوب والهاتف -->
        <div id="scroll-spinner-container" class="hidden py-2.5 bg-slate-50 border-t border-slate-200 text-center text-xs font-bold text-slate-600 flex items-center justify-center gap-2 shrink-0">
            <i class="fa-solid fa-circle-notch fa-spin text-primary text-sm"></i>
            <span>جاري التحميل...</span>
        </div>

        <!-- مؤشر التمرير الهادئ (رمز ^ معكوس / v) للدلالة على توفر بيانات إضافية للتمرير -->
        <button type="button" id="scroll-down-indicator" onclick="scrollTableDown()" 
                class="hidden absolute bottom-3 left-1/2 -translate-x-1/2 z-30 transition-all duration-300 bg-white/95 hover:bg-white text-slate-600 hover:text-primary border border-slate-200/90 rounded-full w-8 h-8 shadow-sm flex items-center justify-center cursor-pointer select-none"
                title="توجد بيانات إضافية (انقر أو مرر للتمرير لأسفل)">
            <i class="fa-solid fa-chevron-down text-primary text-xs animate-subtle-bounce"></i>
        </button>

    </div>

</div>

{{-- تم دمج أزرار العمليات الجماعية في الشريط العلوي بدلاً من الشريط العائم --}}

{{-- نماذج الإرسال المخفية للعمليات الجماعية --}}
<form id="bulk-status-form" method="POST" action="{{ route('employees.bulk_status') }}" class="hidden">
    @csrf
    <input type="hidden" name="action" id="bulk-status-action" value="archive">
    <div id="bulk-status-inputs"></div>
</form>
<form id="bulk-export-form" method="POST" action="{{ route('employees.bulk_export') }}" class="hidden">
    @csrf
    <input type="hidden" name="format" id="bulk-export-format" value="xlsx">
    <div id="bulk-export-inputs"></div>
</form>

{{-- نافذة النقل الجماعي إلى وحدة تنظيمية --}}
<div id="bulkTransferModal" class="hidden fixed inset-0 z-50 bg-black/45 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-md max-h-[90vh] flex flex-col rounded-xl shadow-2xl overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-people-arrows text-primary"></i>
                نقل وتكليف الكوادر المحددين (<span id="bulk-transfer-count" class="font-mono text-primary">0</span>)
            </span>
            <button type="button" onclick="document.getElementById('bulkTransferModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form id="bulk-transfer-form" method="POST" action="{{ route('employees.bulk_transfer') }}" class="p-4 text-xs space-y-3 overflow-y-auto flex-1">
            @csrf
            <div id="bulk-transfer-inputs"></div>

            <div>
                <label class="block font-bold mb-1 text-slate-700">الوحدة التنظيمية المستهدفة: <span class="text-rose-600">*</span></label>
                <select name="organizational_unit_id" required class="w-full bg-slate-50 border border-slate-300 p-2 rounded-md text-xs font-medium focus:outline-none focus:border-primary">
                    <option value="">-- اختر الكلية أو القسم --</option>
                    @foreach($unitHierarchyOptions ?? [] as $opt)
                        <option value="{{ $opt['id'] }}" title="{{ $opt['full_path'] }}">{{ $opt['indented_label'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ مباشرة النقل: <span class="text-rose-600">*</span></label>
                    <input type="date" name="start_date" required value="{{ date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 p-2 rounded-md text-xs font-mono focus:outline-none focus:border-primary">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم القرار الإداري (اختياري):</label>
                    <input type="text" name="decision_number" placeholder="يُنشأ قرار مرتبط تلقائياً..." class="w-full bg-slate-50 border border-slate-300 p-2 rounded-md text-xs font-mono focus:outline-none focus:border-primary">
                </div>
            </div>

            <div class="modal-footer flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('bulkTransferModal').classList.add('hidden')" class="px-3 py-1.5 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="px-4 py-1.5 rounded-md bg-primary hover:bg-primary-dark text-white font-bold cursor-pointer">
                    تأكيد النقل الجماعي
                </button>
            </div>
        </form>
    </div>
</div>

<!-- نظام التمرير اللانهائي الذكي ومؤشر التمرير الهادئ -->
<script>
    let nextPage = 2;
    let hasMorePages = {{ $employees->hasMorePages() ? 'true' : 'false' }};
    let isLoading = false;
    const totalRecords = {{ $totalMatched }};
    const scrollContainer = document.getElementById('table-scroll-container');
    const mobileList = document.getElementById('employees-mobile-list');
    const tbody = document.getElementById('employees-tbody');
    const spinner = document.getElementById('scroll-spinner-container');
    const headerLoadedCount = document.getElementById('header-loaded-count');
    const scrollIndicator = document.getElementById('scroll-down-indicator');

    // دالة فحص وتحديث مؤشر التمرير السفلي (رمز ^ معكوس)
    function updateScrollIndicator() {
        if (!scrollIndicator || !scrollContainer) return;

        const canScroll = scrollContainer.scrollHeight > scrollContainer.clientHeight + 10;
        const isNearBottom = (scrollContainer.scrollTop + scrollContainer.clientHeight) >= (scrollContainer.scrollHeight - 25);

        if (canScroll && (!isNearBottom || hasMorePages)) {
            scrollIndicator.classList.remove('hidden');
        } else {
            scrollIndicator.classList.add('hidden');
        }
    }

    // التمرير السلس للأسفل عند النقر على الرمز
    function scrollTableDown() {
        if (!scrollContainer) return;
        scrollContainer.scrollBy({
            top: 220,
            behavior: 'smooth'
        });
    }

    // كاش معايير الفلترة الحالية لبنائها مع طلب الـ AJAX من النموذج مباشرة لضمان دقة التمرير
    function getFilterParams() {
        const form = document.getElementById('filter-form') || document.querySelector('form');
        const urlParams = form ? new URLSearchParams(new FormData(form)) : new URLSearchParams(window.location.search);
        urlParams.set('page', nextPage);
        urlParams.set('ajax', '1');
        return urlParams.toString();
    }

    // دالة فحص وتعبئة شاشة العرض لضمان تفعيل شريط التمرير (Scroll) في كافة الشاشات
    function checkAndFillViewport() {
        if (!scrollContainer || !hasMorePages || isLoading) return;
        if (scrollContainer.scrollHeight <= scrollContainer.clientHeight + 30) {
            loadMoreEmployees();
        }
    }

    // دالة جلب الدفعة التالية
    async function loadMoreEmployees() {
        if (!hasMorePages || isLoading) return;

        isLoading = true;
        if (spinner) spinner.classList.remove('hidden');

        try {
            const queryUrl = `{{ route('employees.index') }}?${getFilterParams()}`;
            const response = await fetch(queryUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            if (!response.ok) throw new Error('فشل جلب البيانات');

            const data = await response.json();

            if (data.html && data.html.trim().length > 0) {
                if (tbody) tbody.insertAdjacentHTML('beforeend', data.html);
                if (mobileList && data.mobile_html) mobileList.insertAdjacentHTML('beforeend', data.mobile_html);
                nextPage = data.nextPage;
                hasMorePages = data.hasMore;

                if (headerLoadedCount) headerLoadedCount.textContent = data.loadedCount;

                setTimeout(() => {
                    checkAndFillViewport();
                    updateScrollIndicator();
                }, 150);
            } else {
                hasMorePages = false;
                updateScrollIndicator();
            }
        } catch (error) {
            console.error('Error loading employees:', error);
        } finally {
            isLoading = false;
            if (spinner) spinner.classList.add('hidden');
        }
    }

    if (scrollContainer) {
        scrollContainer.addEventListener('scroll', function() {
            const nearBottom = scrollContainer.scrollTop + scrollContainer.clientHeight >= scrollContainer.scrollHeight - 80;
            if (nearBottom && hasMorePages && !isLoading) {
                loadMoreEmployees();
            }
            updateScrollIndicator();
        });
    }

    window.addEventListener('scroll', function() {
        if (window.innerWidth >= 768) return;
        const nearPageBottom = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 160;
        if (nearPageBottom && hasMorePages && !isLoading) {
            loadMoreEmployees();
        }
    }, { passive: true });

    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(() => {
            checkAndFillViewport();
            updateScrollIndicator();
        }, 200);
    });

    window.addEventListener('resize', updateScrollIndicator);

    // منطق التحديد المتعدد والعمليات الجماعية (متزامن بين الجدول والهاتف والتحميل التدريجي)
    const selectedEmpIds = new Set();

    function syncBulkUi() {
        const selectAll = document.getElementById('bulk-select-all');
        const checkboxes = Array.from(document.querySelectorAll('.emp-bulk-checkbox'));
        const hasSelection = selectedEmpIds.size > 0;

        checkboxes.forEach(cb => {
            const isChecked = selectedEmpIds.has(cb.value);
            cb.checked = isChecked;
            const tr = cb.closest('tr');
            if (tr) {
                tr.classList.toggle('bg-primary-surface', isChecked);
                tr.classList.toggle('ring-1', isChecked);
                tr.classList.toggle('ring-inset', isChecked);
                tr.classList.toggle('ring-primary/40', isChecked);
            }
        });

        const bulkGroup = document.getElementById('bulk-actions-group');
        if (bulkGroup) {
            bulkGroup.classList.toggle('hidden', !hasSelection);
            bulkGroup.classList.toggle('inline-flex', hasSelection);
            const cnt = document.getElementById('bulk-selected-count');
            if (cnt) cnt.textContent = selectedEmpIds.size;
        }

        const printBtn = document.getElementById('top-emp-print-btn');
        if (printBtn) {
            printBtn.title = hasSelection
                ? (selectedEmpIds.size === 1 ? 'طباعة بيان الحالة للسجل المحدد' : 'طباعة القائمة')
                : 'طباعة القائمة A4';
        }

        if (selectAll && checkboxes.length > 0) {
            const visibleIds = Array.from(new Set(checkboxes.map(cb => cb.value)));
            selectAll.checked = visibleIds.length > 0 && visibleIds.every(id => selectedEmpIds.has(id));
        }
    }

    function appendBulkInputs(containerId) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';
        selectedEmpIds.forEach(id => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'employee_ids[]';
            input.value = id;
            container.appendChild(input);
        });
    }

    window.clearBulkSelection = function() {
        selectedEmpIds.clear();
        syncBulkUi();
    };

    window.openBulkTransferModal = function() {
        if (selectedEmpIds.size === 0) return;
        appendBulkInputs('bulk-transfer-inputs');
        const cnt = document.getElementById('bulk-transfer-count');
        if (cnt) cnt.textContent = selectedEmpIds.size;
        const modal = document.getElementById('bulkTransferModal');
        if (modal) modal.classList.remove('hidden');
    };

    window.submitBulkStatus = function(action) {
        if (selectedEmpIds.size === 0) return;
        const msg = action === 'restore'
            ? `تأكيد إعادة تنشيط (${selectedEmpIds.size}) ملف كادر؟`
            : `تأكيد أرشفة وتعطيل (${selectedEmpIds.size}) ملف كادر؟`;
        if (!confirm(msg)) return;
        document.getElementById('bulk-status-action').value = action;
        appendBulkInputs('bulk-status-inputs');
        document.getElementById('bulk-status-form').submit();
    };

    window.submitBulkExport = function(fmt) {
        if (selectedEmpIds.size === 0) return;
        document.getElementById('bulk-export-format').value = fmt || 'xlsx';
        appendBulkInputs('bulk-export-inputs');
        document.getElementById('bulk-export-form').submit();
    };

    document.addEventListener('change', function(e) {
        if (e.target && e.target.id === 'bulk-select-all') {
            const checked = e.target.checked;
            document.querySelectorAll('.emp-bulk-checkbox').forEach(cb => {
                if (checked) selectedEmpIds.add(cb.value);
                else selectedEmpIds.delete(cb.value);
            });
            syncBulkUi();
            return;
        }
        if (e.target && e.target.classList && e.target.classList.contains('emp-bulk-checkbox')) {
            if (e.target.checked) selectedEmpIds.add(e.target.value);
            else selectedEmpIds.delete(e.target.value);
            syncBulkUi();
        }
    });

    window.selectEmployeeRow = function(tr) {
        const cb = tr.querySelector('.emp-bulk-checkbox');
        if (!cb) return;
        const wasOnlySelected = selectedEmpIds.size === 1 && selectedEmpIds.has(cb.value);
        selectedEmpIds.clear();
        if (!wasOnlySelected) {
            selectedEmpIds.add(cb.value);
        }
        syncBulkUi();
    };

    window.handleTopEmployeePrint = function() {
        if (selectedEmpIds.size === 1) {
            const onlyId = Array.from(selectedEmpIds)[0];
            const cb = document.querySelector(`.emp-bulk-checkbox[value="${onlyId}"]`);
            const tr = cb ? cb.closest('tr') : null;
            if (tr && tr.dataset.reportUrl) {
                window.location.href = tr.dataset.reportUrl;
                return;
            }
        }
        window.print();
    };
</script>
@endsection
