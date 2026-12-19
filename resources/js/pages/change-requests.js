/**
 * Change Requests queue: approval/resubmit modal hydrators and bulk workflow bar.
 */
import { escapeHtml } from '../modules/dom-utils.js';

const selectedCrIds = new Set();
const changeRequestDetailsCache = new Map();

function syncCrBulkUi() {
    const all = document.getElementById('cr-select-all');
    const topApprove = document.getElementById('top-cr-approve-btn');
    const topReject = document.getElementById('top-cr-reject-btn');
    const boxes = Array.from(document.querySelectorAll('.cr-bulk-checkbox'));
    boxes.forEach((cb) => {
        cb.checked = selectedCrIds.has(cb.value);
    });
    const hasSelection = selectedCrIds.size > 0;

    document.querySelectorAll('.cr-top-count').forEach((badge) => {
        badge.textContent = hasSelection ? `(${selectedCrIds.size})` : '';
        badge.classList.toggle('hidden', !hasSelection);
    });

    [topApprove, topReject].forEach((btn) => {
        if (!btn) return;
        const isApprove = btn === topApprove;
        btn.disabled = !hasSelection;
        btn.classList.remove('hidden', 'md:inline-flex');
        btn.classList.add('inline-flex');
        btn.classList.toggle('opacity-40', !hasSelection);
        btn.classList.toggle('pointer-events-none', !hasSelection);
        btn.classList.toggle('cursor-not-allowed', !hasSelection);
        btn.classList.toggle('cursor-pointer', hasSelection);
        btn.classList.toggle('bg-white', !hasSelection);
        btn.classList.toggle('text-slate-400', !hasSelection);
        btn.classList.toggle('border-slate-200', !hasSelection);
        btn.classList.toggle('bg-emerald-50', hasSelection && isApprove);
        btn.classList.toggle('text-emerald-700', hasSelection && isApprove);
        btn.classList.toggle('border-emerald-300', hasSelection && isApprove);
        btn.classList.toggle('hover:bg-emerald-100', hasSelection && isApprove);
        btn.classList.toggle('bg-rose-50', hasSelection && !isApprove);
        btn.classList.toggle('text-rose-700', hasSelection && !isApprove);
        btn.classList.toggle('border-rose-300', hasSelection && !isApprove);
        btn.classList.toggle('hover:bg-rose-100', hasSelection && !isApprove);
    });

    if (all) {
        const ids = Array.from(new Set(boxes.map((cb) => cb.value)));
        all.checked = ids.length > 0 && ids.every((id) => selectedCrIds.has(id));
    }
}

window.openApprovalModal = async function (btn) {
    const processUrl = btn.getAttribute('data-process-url') || '';
    const detailsUrl = btn.getAttribute('data-details-url') || '';
    let details = {};

    if (processUrl) {
        document.getElementById('approvalForm').action = processUrl;
    }

    const changesContainer = document.getElementById('modalChangesContainer');
    changesContainer.innerHTML = '<div class="text-slate-500 text-center py-3">جارٍ تحميل تفاصيل الطلب...</div>';
    window.openModal('approvalModal');

    if (!detailsUrl) return;

    try {
        let payload = changeRequestDetailsCache.get(detailsUrl);
        if (!payload) {
            const response = await fetch(detailsUrl, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            });
            payload = await response.json();
            if (!response.ok || !payload.ok) {
                throw new Error(payload.error || 'تعذر تحميل تفاصيل الطلب.');
            }
            changeRequestDetailsCache.set(detailsUrl, payload);
        }
        details = payload.data || {};
    } catch (error) {
        changesContainer.innerHTML = `<div class="text-rose-700 text-center py-3">${escapeHtml(error.message)}</div>`;
        return;
    }

    document.getElementById('modalRefCode').textContent = details.reference ? '#' + details.reference : '';
    const reqInfo = details.requester_info || {};
    const tgtInfo = details.target_info || {};
    const isOnBehalf = Boolean(details.is_on_behalf);
    const reqName = reqInfo.name || details.requester || '—';
    const reqRole = reqInfo.role || 'مستخدم';
    const reqUnit = reqInfo.unit || '—';
    const empName = tgtInfo.name || details.employee_name || '—';

    const headlineEl = document.getElementById('modalHeadlineText');
    if (headlineEl) {
        if (isOnBehalf) {
            headlineEl.innerHTML = `يرفع <span class="text-primary">${escapeHtml(reqName)}</span> (${escapeHtml(reqRole)} — ${escapeHtml(reqUnit)}) <span>${escapeHtml(details.request_type || 'طلب')}</span> لتعديل بيانات الكادر <span class="text-slate-950 underline decoration-slate-300">${escapeHtml(empName)}</span>`;
        } else {
            headlineEl.innerHTML = `يرفع الكادر <span class="text-primary">${escapeHtml(empName)}</span> (${escapeHtml(tgtInfo.staff_type || '—')} — ${escapeHtml(tgtInfo.unit || '—')}) <span>${escapeHtml(details.request_type || 'طلب تعديل')}</span> لملفه الشخصي`;
        }
    }

    document.getElementById('modalRequesterName').textContent = reqName;
    document.getElementById('modalRequesterRole').textContent = reqRole;
    document.getElementById('modalRequesterUnit').textContent = reqUnit;
    const addrRow = document.getElementById('modalRequesterAddrRow');
    const addrEl = document.getElementById('modalRequesterAddr');
    if (addrRow && addrEl) {
        if (reqInfo.address) {
            addrEl.textContent = reqInfo.address;
            addrRow.classList.remove('hidden');
        } else {
            addrRow.classList.add('hidden');
        }
    }

    const targetCard = document.getElementById('modalTargetCard');
    if (targetCard) {
        targetCard.classList.toggle('hidden', !isOnBehalf);
    }
    document.getElementById('modalEmpName').textContent = empName;
    document.getElementById('modalTargetMeta').textContent = `${tgtInfo.employee_number || 'بدون رقم'} · ${tgtInfo.staff_type || '—'}`;
    document.getElementById('modalUnitName').textContent = tgtInfo.unit || details.unit_name || '—';
    document.getElementById('modalAuthorityShort').textContent = details.category || 'تلقائي';
    document.getElementById('modalSubmittedAt').textContent = details.submitted_at || '—';
    document.getElementById('modalCategoryBadge').textContent = details.category || '';

    const attWrap = document.getElementById('modalAttachmentWrap');
    const attName = document.getElementById('modalAttachmentName');
    const attLink = document.getElementById('modalAttachmentOpenLink');
    const attBox = document.getElementById('modalAttachmentPreviewBox');
    const att = details.attachment;
    if (attWrap && att && att.available && att.url) {
        attWrap.classList.remove('hidden');
        if (attName) attName.textContent = att.file_name || 'الوثيقة المرفقة';
        if (attLink) attLink.href = att.url;
        if (attBox) {
            if (String(att.mime_type || '').startsWith('image/')) {
                attBox.innerHTML = `<img src="${escapeHtml(att.url)}" alt="${escapeHtml(att.file_name || 'وثيقة')}" class="max-h-56 w-auto mx-auto object-contain">`;
                attBox.classList.remove('hidden');
            } else {
                attBox.innerHTML = '';
                attBox.classList.add('hidden');
            }
        }
    } else if (attWrap) {
        attWrap.classList.add('hidden');
        if (attBox) {
            attBox.innerHTML = '';
            attBox.classList.add('hidden');
        }
    }

    const changes = Array.isArray(details.changes) ? details.changes : [];
    if (changes.length > 0) {
        changesContainer.innerHTML = changes
            .map(
                (chg) => `
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 last:border-b-0 pb-1 last:pb-0">
                <span class="text-slate-600 font-semibold shrink-0">${escapeHtml(chg.label)}:</span>
                <span class="font-mono text-slate-900 text-left break-all">
                    ${chg.old && chg.old !== '—' ? `<span class="text-slate-400 line-through ml-1">${escapeHtml(chg.old)}</span><span class="text-slate-400 ml-1">←</span>` : ''}
                    <span class="font-bold text-primary">${escapeHtml(chg.new)}</span>
                </span>
            </div>
        `,
            )
            .join('');
    } else {
        changesContainer.innerHTML = `<div class="text-slate-700 font-medium">${escapeHtml(details.summary || 'لا توجد تفاصيل إضافية')}</div>`;
    }

    const reqNotesBox = document.getElementById('modalReqNotesBox');
    if (details.notes) {
        document.getElementById('modalReqNotes').textContent = details.notes;
        reqNotesBox.classList.remove('hidden');
    } else {
        reqNotesBox.classList.add('hidden');
    }

    const prevWrap = document.getElementById('modalPrevApprovalsWrap');
    const prevContainer = document.getElementById('modalPrevApprovals');
    const approvals = Array.isArray(details.approvals) ? details.approvals : [];
    if (approvals.length > 0) {
        prevContainer.innerHTML = approvals
            .map(
                (a) => `
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 last:border-b-0 pb-1 last:pb-0">
                <span><strong class="text-slate-800">${escapeHtml(a.level)}</strong> (${escapeHtml(a.approver)})</span>
                <span class="text-emerald-700 font-bold">${escapeHtml(a.action)}</span>
            </div>
            ${a.notes ? `<div class="text-slate-500 text-2xs-plus mb-1">ملاحظة: ${escapeHtml(a.notes)}</div>` : ''}
        `,
            )
            .join('');
        prevWrap.classList.remove('hidden');
    } else {
        prevWrap.classList.add('hidden');
    }

};

window.closeApprovalModal = function () {
    window.closeModal('approvalModal');
};

window.openResubmitModal = async function (btn, empName) {
    const resolvedEmpName =
        typeof empName === 'string' && empName !== '' ? empName : btn?.getAttribute('data-emp-name') || '';
    document.getElementById('resubmitEmpName').textContent = resolvedEmpName;
    document.getElementById('resubmitForm').action = btn.getAttribute('data-resubmit-url') || '';
    document.getElementById('resubmitNotes').value = btn.getAttribute('data-notes') || '';

    const container = document.getElementById('resubmitDynamicFields');
    const catBadge = document.getElementById('resubmitCategoryBadge');
    const docWrap = document.getElementById('resubmitDocFileWrap');
    const docHint = document.getElementById('resubmitExistingFileHint');
    const reasonBox = document.getElementById('resubmitReasonBox');
    const reasonTitle = document.getElementById('resubmitReasonTitle');
    const reasonMeta = document.getElementById('resubmitReasonMeta');
    const reasonText = document.getElementById('resubmitReasonText');

    if (reasonBox) reasonBox.classList.add('hidden');
    if (reasonMeta) reasonMeta.textContent = '';
    if (reasonText) reasonText.textContent = '';

    let values = {};
    try {
        values = JSON.parse(btn.getAttribute('data-proposed') || '{}') || {};
    } catch (_) {
        values = {};
    }

    let schema = [];
    let targetTable = '';
    let categoryLabel = '';
    let approvalsList = [];
    let rejectionReason = '';
    const detailsUrl = btn.getAttribute('data-details-url') || '';

    if (container) {
        container.innerHTML = '<div class="sm:col-span-2 text-center py-3 text-slate-500">جارٍ تحميل بيانات الطلب وملاحظات المراجع...</div>';
    }
    window.openModal('resubmitModal');

    if (detailsUrl) {
        try {
            const resp = await fetch(detailsUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const json = await resp.json();
            if (resp.ok && json.ok && json.data) {
                values = json.data.editable_values || values;
                schema = Array.isArray(json.data.fields_schema) ? json.data.fields_schema : [];
                targetTable = json.data.target_table || '';
                categoryLabel = json.data.category || '';
                approvalsList = Array.isArray(json.data.approvals) ? json.data.approvals : [];
                rejectionReason = String(json.data.rejection_reason || '').trim();
            }
        } catch (_) {
            // fallback to attribute payload
        }
    }

    if (reasonBox && reasonText) {
        const revEntry = [...approvalsList]
            .reverse()
            .find((a) => a.action_code === 'revision_requested' || a.action_code === 'rejected' || a.action === 'إعادة للتعديل' || a.action === 'رفض');
        const noteStr = (revEntry?.notes || rejectionReason || '').trim();
        if (revEntry || noteStr) {
            if (reasonTitle) {
                reasonTitle.textContent = revEntry?.action_code === 'rejected' || revEntry?.action === 'رفض'
                    ? 'سبب رفض الطلب'
                    : 'سبب إعادة الطلب للمراجعة';
            }
            if (reasonMeta && revEntry) {
                const bits = [];
                if (revEntry.level) bits.push(revEntry.level);
                if (revEntry.approver) bits.push(revEntry.approver);
                if (revEntry.acted_at) bits.push(revEntry.acted_at);
                reasonMeta.textContent = bits.join(' • ');
            }
            reasonText.textContent = noteStr || 'لم يُسجّل المراجع ملاحظة نصية؛ يرجى مراجعة البيانات وإعادة الإرسال.';
            reasonBox.classList.remove('hidden');
        }
    }

    if (catBadge) {
        catBadge.textContent = categoryLabel;
    }

    if (docWrap) {
        const isDoc = targetTable === 'documents' || targetTable === 'employee_decisions';
        docWrap.classList.toggle('hidden', !isDoc);
        if (docHint) {
            docHint.textContent = values._staged_file_name ? `الملف الحالي المرفق: ${values._staged_file_name}` : '';
        }
    }

    if (!container) return;

    if (schema.length === 0) {
        schema = Object.keys(values)
            .filter((k) => !k.startsWith('_'))
            .map((k) => ({ name: k, label: k, type: 'text', options: null }));
    }

    // عرض الحقول الفعلية الموجودة في الطلب فقط لتقليل التشتت ومنع التضارب
    const activeKeys = new Set(Object.keys(values).filter((k) => !k.startsWith('_') && values[k] !== null && values[k] !== ''));
    const matchedFields = schema.filter((f) => activeKeys.has(f.name));
    const displayFields = matchedFields.length > 0 ? matchedFields : schema.slice(0, 8);

    container.innerHTML = displayFields
        .map((field) => {
            const val = values[field.name] ?? '';
            const safeName = escapeHtml(field.name);
            const safeLabel = escapeHtml(field.label);
            const wrapCls = field.type === 'textarea' || field.type === 'checkbox' ? 'sm:col-span-2' : '';

            if (field.type === 'checkbox') {
                const checked = val === true || val === 1 || val === '1' ? 'checked' : '';
                return `<label class="${wrapCls} inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer pt-1">
                    <input type="checkbox" class="resubmit-field-input rounded border-slate-300 text-primary" data-field="${safeName}" value="1" ${checked}>
                    <span>${safeLabel}</span>
                </label>`;
            }

            if (field.type === 'select' && Array.isArray(field.options)) {
                const optsHtml = ['<option value="">-- بدون تغيير --</option>']
                    .concat(
                        field.options.map((opt) => {
                            const selected = String(val) === String(opt.value) ? 'selected' : '';
                            return `<option value="${escapeHtml(opt.value)}" ${selected}>${escapeHtml(opt.label)}</option>`;
                        }),
                    )
                    .join('');
                return `<div class="${wrapCls}">
                    <label class="block font-bold text-slate-700 mb-1">${safeLabel}</label>
                    <select class="resubmit-field-input w-full bg-white border border-slate-300 rounded-md p-2 text-xs font-medium focus:outline-none focus:border-primary" data-field="${safeName}">${optsHtml}</select>
                </div>`;
            }

            if (field.type === 'textarea') {
                return `<div class="${wrapCls}">
                    <label class="block font-bold text-slate-700 mb-1">${safeLabel}</label>
                    <textarea rows="2" class="resubmit-field-input w-full bg-white border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary" data-field="${safeName}">${escapeHtml(val)}</textarea>
                </div>`;
            }

            const inputType = field.type === 'date' || field.type === 'number' ? field.type : 'text';
            const extraCls = inputType === 'date' || inputType === 'number' ? 'font-mono' : '';
            return `<div class="${wrapCls}">
                <label class="block font-bold text-slate-700 mb-1">${safeLabel}</label>
                <input type="${inputType}" value="${escapeHtml(val)}" class="resubmit-field-input w-full bg-white border border-slate-300 rounded-md p-2 text-xs ${extraCls} focus:outline-none focus:border-primary" data-field="${safeName}">
            </div>`;
        })
        .join('');
};

window.prepareResubmitForm = function (event) {
    const container = document.getElementById('resubmitDynamicFields');
    const rawOut = document.getElementById('resubmitProposedRaw');
    if (!container || !rawOut) return true;

    const payload = {};
    container.querySelectorAll('.resubmit-field-input').forEach((el) => {
        const key = el.getAttribute('data-field');
        if (!key) return;
        if (el.type === 'checkbox') {
            payload[key] = el.checked ? 1 : 0;
        } else {
            const v = String(el.value ?? '').trim();
            if (v !== '') {
                payload[key] = v;
            }
        }
    });

    if (Object.keys(payload).length === 0) {
        if (event) event.preventDefault();
        window.showUasToast?.('يرجى إدخال قيمة واحدة على الأقل قبل إعادة الإرسال.', 'error', 4000);
        return false;
    }

    rawOut.value = JSON.stringify(payload);
    return true;
};

window.closeResubmitModal = function () {
    window.closeModal('resubmitModal');
};

window.submitCrBulk = function (action) {
    if (selectedCrIds.size === 0) return;
    const label = action === 'approved' ? 'اعتماد' : 'رفض';
    const message = `تأكيد ${label} (${selectedCrIds.size}) طلب تعديل دفعة واحدة؟`;
    const runSubmit = () => {
        const container = document.getElementById('cr-bulk-inputs');
        if (!container) return;
        container.innerHTML = '';
        selectedCrIds.forEach((id) => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'request_ids[]';
            inp.value = id;
            container.appendChild(inp);
        });
        document.getElementById('cr-bulk-action').value = action;
        const bulkForm = document.getElementById('cr-bulk-form');
        if (typeof bulkForm.requestSubmit === 'function') {
            bulkForm.requestSubmit();
        } else {
            bulkForm.submit();
        }
    };
    if (typeof window.uasConfirm === 'function') {
        window.uasConfirm(message, runSubmit);
    } else if (window.confirm(message)) {
        runSubmit();
    }
};

window.clearCrBulk = function () {
    selectedCrIds.clear();
    syncCrBulkUi();
};

function initChangeRequestsPage() {
    selectedCrIds.clear();
    changeRequestDetailsCache.clear();
    syncCrBulkUi();
}

let lastLocalCrMutationAt = 0;

async function refreshChangeRequestsLive() {
    const workspace = document.getElementById('cr-live-workspace');
    if (!workspace || !window.UasRealtime) return;

    changeRequestDetailsCache.clear();

    await window.UasRealtime.refreshTable({
        key: 'change-requests',
        url: window.location.href,
        tbodyId: 'cr-tbody',
        mobileListId: 'cr-mobile-list',
        onDone: () => {
            syncCrBulkUi();
        },
    });
}

if (!window.__uasChangeRequestsBound) {
    window.__uasChangeRequestsBound = true;
    document.addEventListener('change', (e) => {
        if (!document.getElementById('cr-bulk-form') && !document.querySelector('.cr-bulk-checkbox')) return;
        if (e.target && e.target.id === 'cr-select-all') {
            const checked = e.target.checked;
            document.querySelectorAll('.cr-bulk-checkbox').forEach((cb) => {
                if (checked) selectedCrIds.add(cb.value);
                else selectedCrIds.delete(cb.value);
            });
            syncCrBulkUi();
            return;
        }
        if (e.target && e.target.classList && e.target.classList.contains('cr-bulk-checkbox')) {
            if (e.target.checked) selectedCrIds.add(e.target.value);
            else selectedCrIds.delete(e.target.value);
            syncCrBulkUi();
        }
    });
    document.addEventListener('uas:rt:change-requests', (e) => {
        if (!document.getElementById('cr-live-workspace')) return;
        const detail = e?.detail || {};
        if (!detail.local) return;
        lastLocalCrMutationAt = Date.now();
        window.UasRealtime?.scheduleRefresh('cr-live', 120, refreshChangeRequestsLive, {
            deferWhileHidden: false,
            deferWhileModal: false,
        });
    });
    document.addEventListener('uas:page-load', initChangeRequestsPage);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initChangeRequestsPage);
    } else {
        initChangeRequestsPage();
    }
}
