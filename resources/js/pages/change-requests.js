/**
 * Change Requests queue: approval modal hydrator and live refresh.
 */
import { escapeHtml } from '../modules/dom-utils.js';

const changeRequestDetailsCache = new Map();

window.toggleCrDetailsRow = function (btn) {
    const targetId = btn?.getAttribute('data-cr-details-toggle');
    if (!targetId) return;
    const row = document.getElementById(targetId);
    if (!row) return;
    const isHidden = row.classList.contains('hidden');
    row.classList.toggle('hidden', !isHidden);
    btn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
    const chevron = btn.querySelector('[data-cr-chevron]');
    if (chevron) {
        chevron.classList.toggle('rotate-180', isHidden);
    }
};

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
    const isAccountReg = Boolean(details.is_account_registration);
    const reqName = reqInfo.name || details.requester || '—';
    const reqRole = reqInfo.role || 'مستخدم';
    const reqUnit = reqInfo.unit || '—';
    const empName = tgtInfo.name || details.employee_name || '—';

    const headlineEl = document.getElementById('modalHeadlineText');
    if (headlineEl) {
        if (isAccountReg) {
            const regUsername = tgtInfo.username || '—';
            headlineEl.innerHTML = `يقدّم <span class="text-primary">${escapeHtml(reqName)}</span> (<span class="font-mono text-slate-700">${escapeHtml(regUsername)}</span>) <span>طلب إنشاء حساب جديد</span> بانتظار المراجعة والاعتماد لتفعيل الدخول`;
        } else if (isOnBehalf) {
            headlineEl.innerHTML = `يرفع <span class="text-primary">${escapeHtml(reqName)}</span> (${escapeHtml(reqRole)} — ${escapeHtml(reqUnit)}) <span>${escapeHtml(details.request_type || 'طلب')}</span> لتعديل بيانات الكادر <span class="text-slate-950 underline decoration-slate-300">${escapeHtml(empName)}</span>`;
        } else {
            headlineEl.innerHTML = `يرفع الكادر <span class="text-primary">${escapeHtml(empName)}</span> (${escapeHtml(tgtInfo.staff_type || '—')} — ${escapeHtml(tgtInfo.unit || '—')}) <span>${escapeHtml(details.request_type || 'طلب تعديل')}</span> لملفه الشخصي`;
        }
    }

    const changesTitleEl = document.getElementById('modalChangesTitle');
    if (changesTitleEl) {
        changesTitleEl.textContent = isAccountReg ? 'بيانات الحساب المطلوب اعتماده' : 'المطلوب تعديله';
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

function initChangeRequestsPage() {
    changeRequestDetailsCache.clear();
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
    });
}

if (!window.__uasChangeRequestsBound) {
    window.__uasChangeRequestsBound = true;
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
