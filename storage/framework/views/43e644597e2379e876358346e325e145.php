<?php $__env->startSection('title', 'جامعة إب - دليل وسجلات الكادر'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $hasEmpSelectFilters = request()->filled('college_id') || request()->filled('staff_type') || request()->filled('rank_id');
?>
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    <!-- 1. شريط البحث والعمليات المتجاوب -->
    <div class="bg-white border border-slate-200 p-2 px-2.5 flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none">
        
        <!-- نموذج الفلترة والبحث السريع -->
        <form id="filter-form" method="GET" action="<?php echo e(route('employees.index')); ?>" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-1.5 flex-1 min-w-0 text-xs sm:flex-wrap lg:flex-nowrap">
            
            <!-- صف البحث الأول + زر إظهار الفلاتر الإضافية على الهاتف -->
            <div class="flex items-center gap-1.5 w-full sm:w-auto lg:flex-1 min-w-0 max-w-full lg:max-w-[230px]">
                <div class="relative flex-1 min-w-0">
                    <input type="text" name="search" id="filter_search" value="<?php echo e(request('search')); ?>" data-auto-filter
                           placeholder="بحث بالاسم أو الرقم..." 
                           class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-7 font-medium rounded-md shadow-2xs">
                    <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                </div>
                <button type="button" onclick="document.getElementById('emp-secondary-filters').classList.toggle('hidden'); document.getElementById('emp-secondary-filters').classList.toggle('flex');"
                        class="sm:hidden px-2.5 py-1.5 rounded-md border <?php echo e($hasEmpSelectFilters ? 'bg-primary text-white border-primary-dark' : 'bg-slate-100 text-slate-700 border-slate-300'); ?> text-xs font-bold flex items-center gap-1 shrink-0 cursor-pointer"
                        title="مرشحات البحث">
                    <i class="fa-solid fa-sliders text-[11px]"></i>
                    <span>تصفية</span>
                </button>
            </div>

            <!-- مرشحات الاختيار (مطوية افتراضياً على الهاتف ما لم يتم تفعيل أحدها) -->
            <div id="emp-secondary-filters" class="<?php echo e($hasEmpSelectFilters ? 'flex' : 'hidden'); ?> sm:flex flex-col sm:flex-row sm:flex-wrap lg:flex-nowrap items-stretch sm:items-center gap-1.5 w-full sm:w-auto min-w-0">
                <div class="w-full sm:w-28 lg:w-28 shrink-0">
                    <select name="staff_type" id="filter_staff_type" onchange="this.form.submit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                        <option value="">الأصناف</option>
                        <option value="academic" <?php echo e(request('staff_type') == 'academic' ? 'selected' : ''); ?>>أكاديمي</option>
                        <option value="administrative" <?php echo e(request('staff_type') == 'administrative' ? 'selected' : ''); ?>>إداري</option>
                        <option value="dual" <?php echo e(request('staff_type') == 'dual' ? 'selected' : ''); ?>>مزدوج</option>
                        <option value="hourly" <?php echo e(request('staff_type') == 'hourly' ? 'selected' : ''); ?>>متعاقد بالساعة</option>
                    </select>
                </div>

                <div class="w-full sm:w-36 lg:w-36 shrink-0">
                    <select name="college_id" id="filter_college" onchange="this.form.submit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                        <option value="">الكليات والجهات</option>
                        <?php $__currentLoopData = $colleges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($col->organizational_unit_id); ?>" <?php echo e(request('college_id') == $col->organizational_unit_id ? 'selected' : ''); ?>>
                                <?php echo e($col->unit_name_ar); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div class="w-full sm:w-28 lg:w-28 shrink-0">
                    <select name="rank_id" id="filter_rank" onchange="this.form.submit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                        <option value="">الرتب</option>
                        <?php $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rnk): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($rnk->academic_rank_id); ?>" <?php echo e(request('rank_id') == $rnk->academic_rank_id ? 'selected' : ''); ?>>
                                <?php echo e($rnk->rank_name_ar); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <?php if(request('search') || request('college_id') || request('staff_type') || request('rank_id')): ?>
                    <a href="<?php echo e(route('employees.index')); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1.5 px-2 rounded-md text-xs transition border border-slate-300 text-center shrink-0" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left text-[11px]"></i> <span class="sm:hidden">تصفير</span>
                    </a>
                <?php endif; ?>
            </div>

        </form>

        <!-- الإجراءات والعداد -->
        <div class="flex flex-wrap lg:flex-nowrap items-center justify-between lg:justify-end gap-1.5 shrink-0">
            
            <?php if(in_array(session('logged_scope_level'), ['system', 'university']) || session('logged_role_code') === 'SUPER_ADMIN'): ?>
            <div class="inline-flex rounded-md shadow-xs bg-slate-100 p-0.5 border border-slate-200 text-xs font-bold shrink-0">
                <a href="<?php echo e(route('employees.index', array_merge(request()->except('archived', 'status_filter', 'page'), ['archived' => 0]))); ?>" 
                   class="px-2 py-1 rounded transition <?php echo e(empty($isArchivedView) ? 'bg-primary text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'); ?>">
                   النشط
                </a>
                <a href="<?php echo e(route('employees.index', array_merge(request()->except('archived', 'status_filter', 'page'), ['archived' => 1]))); ?>" 
                   class="px-2 py-1 rounded transition <?php echo e(!empty($isArchivedView) ? 'bg-amber-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'); ?>">
                   الأرشيف
                </a>
            </div>
            <?php endif; ?>

            <span class="text-xs bg-primary/5 text-slate-800 font-bold px-2 py-1.5 rounded-md border border-primary/20 font-mono shrink-0 flex items-center gap-1 select-none whitespace-nowrap" title="عدد الكوادر المطابقة">
                <i class="fa-solid fa-users text-gold text-[11px]"></i>
                <span id="header-loaded-count" class="font-bold text-primary"><?php echo e(min(15, $totalMatched)); ?></span>/<span id="header-total-count" class="text-slate-600"><?php echo e($totalMatched); ?></span>
            </span>

            <?php if(in_array('employees.export', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN'): ?>
            <div class="inline-flex items-center rounded-md shadow-xs overflow-hidden shrink-0">
                <a href="<?php echo e(route('employees.export', array_merge(request()->all(), ['format' => 'xlsx']))); ?>" class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-2 py-1.5 text-xs transition flex items-center gap-1 cursor-pointer whitespace-nowrap" title="تصدير Excel (.xlsx)">
                    <i class="fa-solid fa-file-excel text-xs"></i> <span class="hidden sm:inline">Excel</span>
                </a>
                <a href="<?php echo e(route('employees.export', array_merge(request()->all(), ['format' => 'csv']))); ?>" class="bg-emerald-800 hover:bg-emerald-900 text-emerald-100 font-bold px-1.5 py-1.5 text-[11px] border-r border-emerald-600 transition cursor-pointer" title="تنزيل CSV UTF-8">
                    CSV
                </a>
            </div>
            <button type="button" onclick="window.print()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-2 py-1.5 rounded-md text-xs transition border border-slate-300 flex items-center gap-1 shrink-0 cursor-pointer whitespace-nowrap" title="طباعة القائمة A4">
                <i class="fa-solid fa-print text-xs"></i> <span class="hidden 2xl:inline">طباعة</span>
            </button>
            <?php endif; ?>

            <?php if(in_array('employees.create', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN'): ?>
            <a href="<?php echo e(route('employees.import.index')); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-2 py-1.5 rounded-md text-xs transition flex items-center gap-1 cursor-pointer shrink-0 whitespace-nowrap" title="استيراد Excel">
                <i class="fa-solid fa-file-import text-xs"></i> <span class="hidden xl:inline">استيراد</span>
            </a>
            <a href="<?php echo e(route('employees.create')); ?>" class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1.5 rounded-md text-xs transition flex items-center gap-1 shadow-xs cursor-pointer shrink-0 whitespace-nowrap">
                <i class="fa-solid fa-plus text-xs"></i> <span>إضافة كادر</span>
            </a>
            <?php endif; ?>
        </div>

    </div>

    <!-- جدول السجلات المكتبي وبطاقات الهاتف المتكاملة -->
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">
        
        <!-- 1) هيكلية الهاتف: بطاقات كادر مرتبة بدون تمرير أفقي أو تكدس -->
        <div id="employees-mobile-list" class="md:hidden divide-y divide-slate-200">
            <?php echo $__env->make('employees._mobile_cards', ['employees' => $employees], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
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
                        <th class="py-2.5 px-3 w-28 text-center font-mono text-slate-700 whitespace-nowrap">الرقم الوظيفي</th>
                        <th class="py-2.5 px-3 text-slate-900">الاسم الرباعي</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">التصنيف</th>
                        <th class="py-2.5 px-3 w-48 text-slate-700">الجهة / القسم</th>
                        <th class="py-2.5 px-3 w-36 text-slate-700">الرتبة / المسمى</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody id="employees-tbody" class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    <?php echo $__env->make('employees._rows', ['employees' => $employees, 'startIndex' => 0], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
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
            <i class="fa-solid fa-chevron-down text-primary text-[11px] animate-subtle-bounce"></i>
        </button>

    </div>

</div>


<div id="employees-bulk-bar"
     class="hidden fixed bottom-3 left-1/2 -translate-x-1/2 z-40 w-[calc(100%-1.5rem)] max-w-3xl bg-slate-900 text-white border border-slate-700 rounded-xl shadow-2xl px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs print:hidden">
    <div class="flex items-center gap-2 font-bold">
        <span class="w-6 h-6 rounded-full bg-gold text-slate-900 font-mono font-black flex items-center justify-center text-[11px]" id="bulk-selected-count">0</span>
        <span>كادر محدد للعمليات الجماعية</span>
    </div>

    <div class="flex flex-wrap items-center gap-1.5">
        <?php if(in_array('employees.update', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN'): ?>
            <button type="button" onclick="openBulkTransferModal()"
                    class="px-2.5 py-1.5 rounded-lg bg-primary hover:bg-primary-dark text-white font-bold flex items-center gap-1 cursor-pointer transition">
                <i class="fa-solid fa-people-arrows text-[11px]"></i>
                <span>نقل لوحدة</span>
            </button>
        <?php endif; ?>

        <?php if(in_array('employees.export', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN'): ?>
            <button type="button" onclick="submitBulkExport('xlsx')"
                    class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold flex items-center gap-1 cursor-pointer transition">
                <i class="fa-solid fa-file-excel text-[11px]"></i>
                <span>تصدير المحددين</span>
            </button>
        <?php endif; ?>

        <?php if(in_array('employees.delete', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN'): ?>
            <?php if(empty($isArchivedView)): ?>
                <button type="button" onclick="submitBulkStatus('archive')"
                        class="px-2.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold flex items-center gap-1 cursor-pointer transition">
                    <i class="fa-solid fa-box-archive text-[11px]"></i>
                    <span>أرشفة</span>
                </button>
            <?php else: ?>
                <button type="button" onclick="submitBulkStatus('restore')"
                        class="px-2.5 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white font-bold flex items-center gap-1 cursor-pointer transition">
                    <i class="fa-solid fa-rotate-left text-[11px]"></i>
                    <span>تنشيط</span>
                </button>
            <?php endif; ?>
        <?php endif; ?>

        <button type="button" onclick="clearBulkSelection()"
                class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold cursor-pointer">
            إلغاء
        </button>
    </div>
</div>


<form id="bulk-status-form" method="POST" action="<?php echo e(route('employees.bulk_status')); ?>" class="hidden">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" id="bulk-status-action" value="archive">
    <div id="bulk-status-inputs"></div>
</form>
<form id="bulk-export-form" method="POST" action="<?php echo e(route('employees.bulk_export')); ?>" class="hidden">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="format" id="bulk-export-format" value="xlsx">
    <div id="bulk-export-inputs"></div>
</form>


<div id="bulkTransferModal" class="hidden fixed inset-0 z-50 bg-black/45 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-md max-h-[90vh] flex flex-col rounded-xl shadow-2xl overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-people-arrows text-primary"></i>
                نقل وتكليف الكوادر المحددين (<span id="bulk-transfer-count" class="font-mono text-primary">0</span>)
            </span>
            <button type="button" onclick="document.getElementById('bulkTransferModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form id="bulk-transfer-form" method="POST" action="<?php echo e(route('employees.bulk_transfer')); ?>" class="p-4 text-xs space-y-3 overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <div id="bulk-transfer-inputs"></div>

            <div>
                <label class="block font-bold mb-1 text-slate-700">الوحدة التنظيمية المستهدفة: <span class="text-rose-600">*</span></label>
                <select name="organizational_unit_id" required class="w-full bg-slate-50 border border-slate-300 p-2 rounded-md text-xs font-medium focus:outline-none focus:border-primary">
                    <option value="">-- اختر الكلية أو القسم --</option>
                    <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($u->organizational_unit_id); ?>"><?php echo e($u->unit_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ مباشرة النقل: <span class="text-rose-600">*</span></label>
                    <input type="date" name="start_date" required value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 p-2 rounded-md text-xs font-mono focus:outline-none focus:border-primary">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم القرار الإداري (اختياري):</label>
                    <input type="text" name="decision_number" placeholder="يُنشأ قرار مرتبط تلقائياً..." class="w-full bg-slate-50 border border-slate-300 p-2 rounded-md text-xs font-mono focus:outline-none focus:border-primary">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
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
    let hasMorePages = <?php echo e($employees->hasMorePages() ? 'true' : 'false'); ?>;
    let isLoading = false;
    const totalRecords = <?php echo e($totalMatched); ?>;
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
            const queryUrl = `<?php echo e(route('employees.index')); ?>?${getFilterParams()}`;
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
        const bar = document.getElementById('employees-bulk-bar');
        const countEl = document.getElementById('bulk-selected-count');
        const selectAll = document.getElementById('bulk-select-all');
        const checkboxes = Array.from(document.querySelectorAll('.emp-bulk-checkbox'));

        checkboxes.forEach(cb => {
            cb.checked = selectedEmpIds.has(cb.value);
        });

        if (countEl) countEl.textContent = selectedEmpIds.size;
        if (bar) bar.classList.toggle('hidden', selectedEmpIds.size === 0);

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
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/index.blade.php ENDPATH**/ ?>