<?php $__env->startSection('title', 'جامعة إب - سجل التدقيق والرقابة الأمنية'); ?>

<?php $__env->startSection('content'); ?>
<div class="flex-1 flex flex-col gap-2 lg:min-h-0 pb-2 lg:pb-0">

    
    <div class="bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-xs shrink-0 select-none">
        <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-2">
            <form id="audit-filter-form" method="GET" action="<?php echo e(route('audit_logs.index')); ?>" class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2 flex-1 min-w-0">
                <div class="relative w-full sm:flex-1 sm:min-w-[200px] md:max-w-xs">
                    <input type="text" name="search" value="<?php echo e(request('search')); ?>" data-auto-filter
                        placeholder="بحث بالرمز، الكيان، IP، المستخدم..."
                        class="w-full text-xs pr-8 pl-3 py-1.5 bg-slate-50 border border-slate-300 rounded-md focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary focus:bg-white">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                </div>

                <div class="grid grid-cols-2 sm:flex items-center gap-2">
                    <select name="action_code" onchange="this.form.requestSubmit()" class="w-full sm:w-auto text-xs py-1.5 px-2.5 bg-slate-50 border border-slate-300 rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
                        <option value="">جميع العمليات</option>
                        <?php $__currentLoopData = $actionCodes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $code): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($code); ?>" <?php echo e(request('action_code') == $code ? 'selected' : ''); ?>>
                                <?php echo e(\App\Models\AuditLog::actionLabelFor($code)); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>

                    <select name="entity_name" onchange="this.form.requestSubmit()" class="w-full sm:w-auto text-xs py-1.5 px-2.5 bg-slate-50 border border-slate-300 rounded-md focus:outline-none focus:border-primary font-medium text-slate-700">
                        <option value="">جميع الكيانات والوثائق</option>
                        <?php $__currentLoopData = $entityNames; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entity): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($entity); ?>" <?php echo e(request('entity_name') == $entity ? 'selected' : ''); ?>>
                                <?php echo e(\App\Models\AuditLog::entityLabelFor($entity)); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <?php if(request()->anyFilled(['search', 'action_code', 'entity_name'])): ?>
                    <a href="<?php echo e(route('audit_logs.index')); ?>" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-md border border-slate-300 transition-colors text-center" title="إعادة الضبط">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                <?php endif; ?>
            </form>

            <div class="text-xs text-slate-600 font-mono shrink-0 flex items-center justify-between md:justify-end gap-1.5">
                <span class="md:hidden text-slate-500 font-sans font-bold">السجلات المعروضة:</span>
                <span class="flex items-center gap-1.5">
                    <i class="fa-solid fa-shield-halved text-gold"></i>
                    <span><strong id="audit-loaded-count" class="text-primary"><?php echo e(min($logs->perPage(), $logs->total())); ?></strong> / <strong class="text-slate-900"><?php echo e($logs->total()); ?></strong></span>
                </span>
            </div>
        </div>
    </div>

    
    <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden flex flex-col lg:min-h-0">
        <div id="audit-logs-mobile-list" class="md:hidden divide-y divide-slate-200">
            <?php echo $__env->make('audit_logs._mobile_cards', ['logs' => $logs], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>

        <div id="audit-scroll-container" class="hidden md:block flex-1 overflow-auto min-h-0 relative">
            <table class="w-full min-w-[820px] text-right border-collapse text-xs">
                <thead class="bg-slate-50 sticky top-0 border-b border-slate-200 text-slate-700 font-bold select-none z-10">
                    <tr>
                        <th class="p-2.5 w-16 text-center font-mono text-slate-400">#</th>
                        <th class="p-2.5 w-44">التاريخ والوقت</th>
                        <th class="p-2.5 w-44">المستخدم / الفاعل</th>
                        <th class="p-2.5 w-36">نوع العملية</th>
                        <th class="p-2.5 w-40">الكيان المتأثر</th>
                        <th class="p-2.5 w-32">معرف الكيان</th>
                        <th class="p-2.5 w-32">عنوان IP</th>
                        <th class="p-2.5 text-center w-28">البيانات المعدلة</th>
                    </tr>
                </thead>
                <tbody id="audit-logs-tbody" class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php echo $__env->make('audit_logs._rows', ['logs' => $logs], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </tbody>
            </table>
        </div>

        <div id="audit-scroll-spinner" class="hidden py-2.5 bg-slate-50 text-center text-xs text-slate-500 font-semibold border-t border-slate-200 shrink-0">
            <i class="fa-solid fa-circle-notch fa-spin text-primary ml-1"></i> جاري تحميل المزيد...
        </div>
    </div>

</div>


<div id="payloadModal" data-modal-backdrop="payloadModal" class="hidden fixed inset-0 bg-slate-900/55 backdrop-blur-xs z-50 p-2.5 sm:p-4 overflow-y-auto">
    <div class="min-h-full flex items-center justify-center pointer-events-none">
        <div class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full max-w-4xl overflow-hidden flex flex-col max-h-[88vh] pointer-events-auto animate-modal-pop">
            <div class="p-3.5 bg-slate-800 text-white flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <i class="fa-solid fa-code-compare text-gold"></i>
                    <h3 class="font-bold text-xs sm:text-sm truncate" id="modalTitle">تفاصيل حمولة التعديل</h3>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" id="toggleRawJsonBtn" onclick="toggleAuditRawJson()" class="px-2.5 py-1 rounded bg-slate-700 hover:bg-slate-600 text-[11px] font-bold text-slate-200 cursor-pointer transition">
                        <i class="fa-solid fa-code ml-1"></i> <span id="toggleRawJsonLabel">عرض JSON الخام</span>
                    </button>
                    <button type="button" onclick="closePayloadModal()" class="text-slate-300 hover:text-white transition-colors text-base px-1 cursor-pointer" aria-label="إغلاق">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <div id="auditMetaStrip" class="bg-slate-50 border-b border-slate-200 px-4 py-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-600 shrink-0">
                <span>معرف السجل: <strong id="auditMetaEntityId" class="font-mono text-slate-800" dir="ltr">—</strong></span>
                <span>عنوان IP: <strong id="auditMetaIp" class="font-mono text-slate-800" dir="ltr">—</strong></span>
                <span>التوقيت: <strong id="auditMetaTime" class="font-mono text-slate-800" dir="ltr">—</strong></span>
            </div>

            <div class="p-3.5 sm:p-4 overflow-y-auto flex-1 space-y-3">
                <div id="auditDiffTableWrap" class="border border-slate-200 rounded-lg overflow-hidden">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                            <tr>
                                <th class="p-2.5 w-44">الحقل / الصفة</th>
                                <th class="p-2.5 text-rose-800 bg-rose-50/50">القيمة السابقة</th>
                                <th class="p-2.5 text-emerald-800 bg-emerald-50/50">القيمة الجديدة</th>
                            </tr>
                        </thead>
                        <tbody id="auditDiffTbody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>

                <div id="auditRawJsonWrap" class="hidden flex-col md:flex-row gap-3">
                    <div class="flex-1 flex flex-col">
                        <h4 class="text-xs font-bold text-rose-700 mb-1.5 flex items-center gap-1">
                            <i class="fa-solid fa-circle-minus"></i> القيم السابقة (Old Values)
                        </h4>
                        <pre id="oldValuesPre" class="p-3 bg-rose-50/50 border border-rose-200 rounded-lg text-slate-800 text-xs font-mono overflow-auto flex-1 max-h-72 leading-relaxed text-left" dir="ltr"></pre>
                    </div>

                    <div class="flex-1 flex flex-col">
                        <h4 class="text-xs font-bold text-emerald-700 mb-1.5 flex items-center gap-1">
                            <i class="fa-solid fa-circle-plus"></i> القيم الجديدة (New Values)
                        </h4>
                        <pre id="newValuesPre" class="p-3 bg-emerald-50/50 border border-emerald-200 rounded-lg text-slate-800 text-xs font-mono overflow-auto flex-1 max-h-72 leading-relaxed text-left" dir="ltr"></pre>
                    </div>
                </div>
            </div>

            <div class="p-3 bg-slate-50 border-t border-slate-200 flex justify-end shrink-0">
                <button type="button" onclick="closePayloadModal()" class="px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-md cursor-pointer transition">
                    إغلاق
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const AUDIT_FIELD_LABELS = <?php echo json_encode(\App\Support\StaffConstants::FIELD_LABELS_AR, JSON_UNESCAPED_UNICODE, 512) ?>;

function formatAuditVal(v) {
    if (v === null || v === undefined || v === '') return '—';
    if (typeof v === 'boolean') return v ? 'نعم (1)' : 'لا (0)';
    if (typeof v === 'object') return JSON.stringify(v, null, 0);
    return String(v);
}

function toggleAuditRawJson() {
    const rawWrap = document.getElementById('auditRawJsonWrap');
    const diffWrap = document.getElementById('auditDiffTableWrap');
    const label = document.getElementById('toggleRawJsonLabel');
    const showingRaw = !rawWrap.classList.contains('hidden');
    if (showingRaw) {
        rawWrap.classList.add('hidden');
        rawWrap.classList.remove('flex');
        diffWrap.classList.remove('hidden');
        label.textContent = 'عرض JSON الخام';
    } else {
        rawWrap.classList.remove('hidden');
        rawWrap.classList.add('flex');
        diffWrap.classList.add('hidden');
        label.textContent = 'عرض جدول المقارنة';
    }
}

function openPayloadModalFromBtn(btn) {
    const payload = JSON.parse(btn.getAttribute('data-audit-payload') || '{}');
    openPayloadModal(payload.id, payload.actionLabel || payload.action, payload.entityLabel || payload.entity, payload.old, payload.new, payload);
}

function openPayloadModal(id, action, entity, oldVals, newVals, meta = {}) {
    const actionText = meta.actionLabel || action;
    const entityText = meta.entityLabel || entity;
    document.getElementById('modalTitle').textContent = `سجل #${id} — ${actionText} [${entityText}]`;
    document.getElementById('auditMetaEntityId').textContent = meta.entityId || '—';
    document.getElementById('auditMetaIp').textContent = meta.ip || '127.0.0.1';
    document.getElementById('auditMetaTime').textContent = meta.occurredAt || '—';

    document.getElementById('oldValuesPre').textContent = oldVals ? JSON.stringify(oldVals, null, 2) : '— لا توجد قيم سابقة —';
    document.getElementById('newValuesPre').textContent = newVals ? JSON.stringify(newVals, null, 2) : '— لا توجد قيم جديدة —';

    const oldObj = (oldVals && typeof oldVals === 'object' && !Array.isArray(oldVals)) ? oldVals : {};
    const newObj = (newVals && typeof newVals === 'object' && !Array.isArray(newVals)) ? newVals : {};
    const keys = Array.from(new Set([...Object.keys(oldObj), ...Object.keys(newObj)]));

    const tbody = document.getElementById('auditDiffTbody');
    tbody.innerHTML = '';

    if (keys.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="p-4 text-center text-slate-400">لا توجد حقول مهيكلة للمقارنة — يمكنك عرض JSON الخام.</td></tr>';
    } else {
        keys.forEach((k) => {
            const oStr = formatAuditVal(oldObj[k]);
            const nStr = formatAuditVal(newObj[k]);
            const changed = (k in oldObj) && (k in newObj) && oStr !== nStr;
            const label = AUDIT_FIELD_LABELS[k] || k;

            const tr = document.createElement('tr');
            tr.className = changed ? 'bg-amber-50/40' : 'hover:bg-slate-50';

            const tdKey = document.createElement('td');
            tdKey.className = 'p-2.5 font-bold text-slate-800 align-top';
            const spanLbl = document.createElement('span');
            spanLbl.textContent = label;
            tdKey.appendChild(spanLbl);
            if (label !== k) {
                const codeEl = document.createElement('span');
                codeEl.className = 'block text-[10px] font-mono text-slate-400 font-normal';
                codeEl.textContent = k;
                tdKey.appendChild(codeEl);
            }

            const tdOld = document.createElement('td');
            tdOld.className = 'p-2.5 font-mono text-[11px] break-all align-top ' + (changed ? 'bg-rose-50/60 text-rose-900 font-semibold' : 'text-slate-500');
            tdOld.textContent = oStr;

            const tdNew = document.createElement('td');
            tdNew.className = 'p-2.5 font-mono text-[11px] break-all align-top ' + (changed ? 'bg-emerald-50/60 text-emerald-900 font-bold' : 'text-slate-700');
            tdNew.textContent = nStr;

            tr.appendChild(tdKey);
            tr.appendChild(tdOld);
            tr.appendChild(tdNew);
            tbody.appendChild(tr);
        });
    }

    document.getElementById('auditRawJsonWrap').classList.add('hidden');
    document.getElementById('auditRawJsonWrap').classList.remove('flex');
    document.getElementById('auditDiffTableWrap').classList.remove('hidden');
    document.getElementById('toggleRawJsonLabel').textContent = 'عرض JSON الخام';
    document.getElementById('payloadModal').classList.remove('hidden');
}

function closePayloadModal() {
    document.getElementById('payloadModal').classList.add('hidden');
}

(function () {
    let nextPage = 2;
    let hasMorePages = <?php echo e($logs->hasMorePages() ? 'true' : 'false'); ?>;
    let isLoading = false;
    const scrollContainer = document.getElementById('audit-scroll-container');
    const mobileList = document.getElementById('audit-logs-mobile-list');
    const tbody = document.getElementById('audit-logs-tbody');
    const spinner = document.getElementById('audit-scroll-spinner');
    const loadedCountEl = document.getElementById('audit-loaded-count');

    function getQueryParams() {
        const form = document.getElementById('audit-filter-form');
        const params = form ? new URLSearchParams(new FormData(form)) : new URLSearchParams(window.location.search);
        params.set('page', nextPage);
        params.set('ajax', '1');
        return params.toString();
    }

    async function loadMoreLogs() {
        if (!hasMorePages || isLoading) return;
        isLoading = true;
        if (spinner) spinner.classList.remove('hidden');

        try {
            const res = await fetch(`<?php echo e(route('audit_logs.index')); ?>?${getQueryParams()}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });
            if (!res.ok) throw new Error('Failed to load');
            const data = await res.json();

            if (data.html && data.html.trim().length > 0) {
                if (tbody) tbody.insertAdjacentHTML('beforeend', data.html);
                if (mobileList && data.mobile_html) mobileList.insertAdjacentHTML('beforeend', data.mobile_html);
                nextPage = data.nextPage;
                hasMorePages = data.hasMore;
                if (loadedCountEl) loadedCountEl.textContent = data.loadedCount;
                setTimeout(checkViewportFill, 120);
            } else {
                hasMorePages = false;
            }
        } catch (err) {
            console.error('Error loading audit logs:', err);
        } finally {
            isLoading = false;
            if (spinner) spinner.classList.add('hidden');
        }
    }

    function checkViewportFill() {
        if (!scrollContainer || !hasMorePages || isLoading || window.innerWidth < 768) return;
        if (scrollContainer.scrollHeight <= scrollContainer.clientHeight + 30) {
            loadMoreLogs();
        }
    }

    if (scrollContainer) {
        scrollContainer.addEventListener('scroll', function () {
            if (scrollContainer.scrollTop + scrollContainer.clientHeight >= scrollContainer.scrollHeight - 80) {
                loadMoreLogs();
            }
        });
    }

    window.addEventListener('scroll', function () {
        if (window.innerWidth >= 768) return;
        if (window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 160) {
            loadMoreLogs();
        }
    }, { passive: true });

    document.addEventListener('DOMContentLoaded', function () {
        setTimeout(checkViewportFill, 150);
    });
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/audit_logs/index.blade.php ENDPATH**/ ?>