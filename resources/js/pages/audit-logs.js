/**
 * Audit logs payload diff modal handlers.
 */
if (!window.__uasAuditLogsPageBound) {
    window.__uasAuditLogsPageBound = true;

    function getFieldLabels() {
        const el = document.getElementById('AUDIT_FIELD_LABELS');
        if (!el) return {};
        try {
            return JSON.parse(el.textContent || '{}');
        } catch {
            return {};
        }
    }

    function formatAuditVal(v) {
        if (v === null || v === undefined || v === '') return '—';
        if (typeof v === 'boolean') return v ? 'نعم (1)' : 'لا (0)';
        if (typeof v === 'object') return JSON.stringify(v, null, 0);
        return String(v);
    }

    window.toggleAuditRawJson = function () {
        const rawWrap = document.getElementById('auditRawJsonWrap');
        const diffWrap = document.getElementById('auditDiffTableWrap');
        const label = document.getElementById('toggleRawJsonLabel');
        if (!rawWrap || !diffWrap || !label) return;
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
    };

    window.openPayloadModalFromBtn = function (btn) {
        const payload = JSON.parse(btn.getAttribute('data-audit-payload') || '{}');
        window.openPayloadModal(
            payload.id,
            payload.actionLabel || payload.action,
            payload.entityLabel || payload.entity,
            payload.old,
            payload.new,
            payload
        );
    };

    window.openPayloadModal = function (id, action, entity, oldVals, newVals, meta = {}) {
        const labels = getFieldLabels();
        const actionText = meta.actionLabel || action;
        const entityText = meta.entityLabel || entity;
        document.getElementById('modalTitle').textContent = `سجل #${id} — ${actionText} [${entityText}]`;
        document.getElementById('auditMetaEntityId').textContent = meta.entityId || '—';
        document.getElementById('auditMetaIp').textContent = meta.ip || '127.0.0.1';
        document.getElementById('auditMetaTime').textContent = meta.occurredAt || '—';

        document.getElementById('oldValuesPre').textContent = oldVals ? JSON.stringify(oldVals, null, 2) : '— لا توجد قيم سابقة —';
        document.getElementById('newValuesPre').textContent = newVals ? JSON.stringify(newVals, null, 2) : '— لا توجد قيم جديدة —';

        const oldObj = oldVals && typeof oldVals === 'object' && !Array.isArray(oldVals) ? oldVals : {};
        const newObj = newVals && typeof newVals === 'object' && !Array.isArray(newVals) ? newVals : {};
        const keys = Array.from(new Set([...Object.keys(oldObj), ...Object.keys(newObj)]));

        const tbody = document.getElementById('auditDiffTbody');
        tbody.innerHTML = '';

        if (keys.length === 0) {
            tbody.innerHTML = '<tr><td colspan="3" class="p-4 text-center text-slate-400">لا توجد حقول مهيكلة للمقارنة — يمكنك عرض JSON الخام.</td></tr>';
        } else {
            keys.forEach((k) => {
                const oStr = formatAuditVal(oldObj[k]);
                const nStr = formatAuditVal(newObj[k]);
                const changed = k in oldObj && k in newObj && oStr !== nStr;
                const label = labels[k] || k;

                const tr = document.createElement('tr');
                tr.className = changed ? 'bg-amber-50/40' : 'hover:bg-slate-50';

                const tdKey = document.createElement('td');
                tdKey.className = 'p-2.5 font-bold text-slate-800 align-top';
                const spanLbl = document.createElement('span');
                spanLbl.textContent = label;
                tdKey.appendChild(spanLbl);
                if (label !== k) {
                    const codeEl = document.createElement('span');
                    codeEl.className = 'block text-2xs font-mono text-slate-400 font-normal';
                    codeEl.textContent = k;
                    tdKey.appendChild(codeEl);
                }

                const tdOld = document.createElement('td');
                tdOld.className = 'p-2.5 font-mono text-compact break-all align-top ' + (changed ? 'bg-rose-50/60 text-rose-900 font-semibold' : 'text-slate-500');
                tdOld.textContent = oStr;

                const tdNew = document.createElement('td');
                tdNew.className = 'p-2.5 font-mono text-compact break-all align-top ' + (changed ? 'bg-emerald-50/60 text-emerald-900 font-bold' : 'text-slate-700');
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
        if (typeof window.openModal === 'function') {
            window.openModal('payloadModal');
        } else {
            document.getElementById('payloadModal')?.classList.remove('hidden');
        }
    };

    window.closePayloadModal = function () {
        if (typeof window.closeModal === 'function') {
            window.closeModal('payloadModal');
        } else {
            document.getElementById('payloadModal')?.classList.add('hidden');
        }
    };

    document.addEventListener('uas:rt:audit-logs', () => {
        const tbody = document.getElementById('audit-logs-tbody');
        if (!tbody || !window.UasRealtime) return;
        window.UasRealtime.scheduleRefresh(
            'audit-logs-live',
            800,
            () => {
                window.UasRealtime.refreshTable({
                    key: 'audit-logs',
                    url: window.location.href,
                    tbodyId: 'audit-logs-tbody',
                    mobileListId: 'audit-logs-mobile-list',
                    onDone: (data) => {
                        const stats = data?.audit_stats;
                        if (!stats || typeof stats !== 'object') return;
                        ['total', 'today', 'mutations', 'critical'].forEach((metric) => {
                            const el = document.querySelector(`[data-audit-stat="${metric}"]`);
                            if (el && stats[metric] !== undefined) {
                                el.textContent = Number(stats[metric]).toLocaleString('en-US');
                            }
                        });
                    },
                });
            },
            {
                deferWhileHidden: true,
                deferWhileModal: true,
            }
        );
    });
}
