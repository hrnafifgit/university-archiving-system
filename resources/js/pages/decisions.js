/**
 * Decisions index selection, header action bar, and edit modal handler.
 */
if (!window.__uasDecisionsPageBound) {
    window.__uasDecisionsPageBound = true;

    function setDecisionHeaderBtnState(el, enabled) {
        if (!el) return;
        el.classList.remove('hidden', 'md:inline-flex');
        el.classList.add('inline-flex');
        el.classList.toggle('opacity-40', !enabled);
        el.classList.toggle('pointer-events-none', !enabled);
        el.classList.toggle('cursor-pointer', enabled);
        if (el.tagName === 'BUTTON') {
            el.disabled = !enabled;
        } else {
            el.setAttribute('aria-disabled', enabled ? 'false' : 'true');
            if (!enabled) el.setAttribute('tabindex', '-1');
            else el.removeAttribute('tabindex');
        }
    }

    function updateDecisionsHeaderActions(row) {
        const previewBtn = document.getElementById('dec-hdr-preview');
        const downloadLink = document.getElementById('dec-hdr-download');
        const editBtn = document.getElementById('dec-hdr-edit');
        const deleteForm = document.getElementById('dec-hdr-delete-form');
        const deleteBtn = document.getElementById('dec-hdr-delete');

        const hasRow = Boolean(row);
        const canPreview = hasRow && Boolean(row.dataset.previewUrl || (row.dataset.viewer && row.dataset.viewer !== 'null'));
        const dlUrl = hasRow ? (row.dataset.downloadUrl || '') : '';
        const editUrl = hasRow ? (row.dataset.editUrl || '') : '';
        const updateUrl = hasRow ? (row.dataset.updateUrl || '') : '';
        const delUrl = hasRow ? (row.dataset.deleteUrl || '') : '';

        setDecisionHeaderBtnState(previewBtn, canPreview);

        if (downloadLink) {
            downloadLink.href = dlUrl || '#';
            setDecisionHeaderBtnState(downloadLink, Boolean(dlUrl));
        }

        setDecisionHeaderBtnState(editBtn, Boolean(hasRow && (editUrl || updateUrl)));

        const isActive = hasRow ? (row.dataset.isActive !== '0') : true;
        if (deleteForm) {
            deleteForm.action = delUrl;
            deleteForm.setAttribute('data-confirm', isActive
                ? 'تأكيد تعطيل هذا القرار (نشط = 0) دون حذفه؟'
                : 'تأكيد إعادة تفعيل هذا القرار (نشط = 1)؟');
        }
        setDecisionHeaderBtnState(deleteBtn, Boolean(delUrl));
        if (deleteBtn) {
            const ico = deleteBtn.querySelector('i');
            if (ico) ico.className = isActive ? 'fa-solid fa-ban' : 'fa-solid fa-circle-check text-emerald-600';
            deleteBtn.title = !delUrl ? 'تعطيل القرار' : (isActive ? 'تعطيل القرار (نشط = 0)' : 'تفعيل القرار (نشط = 1)');
        }
    }

    window.selectDecisionRow = function (row, event) {
        if (!row || (event?.target && event.target.closest('a, button, input, select, form'))) return;

        document.querySelectorAll('.decision-row').forEach((item) => {
            item.classList.remove('bg-primary-surface', 'ring-1', 'ring-inset', 'ring-primary/40');
        });
        window.__selectedDecisionRow = row;
        row.classList.add('bg-primary-surface', 'ring-1', 'ring-inset', 'ring-primary/40');
        updateDecisionsHeaderActions(row);
    };

    window.previewSelectedDecisionRow = function (row, event) {
        if (!row || (event?.target && event.target.closest('a, button, input, select, form'))) return;
        window.selectDecisionRow(row);

        const viewerAttr = row.dataset.viewer || '';
        if (viewerAttr && viewerAttr !== 'null' && typeof window.openDocumentViewer === 'function') {
            try {
                window.openDocumentViewer(JSON.parse(viewerAttr));
                return;
            } catch (_) {
                // Fall through to preview URL fallback
            }
        }

        const previewUrl = row.dataset.previewUrl || '';
        if (previewUrl) {
            window.open(previewUrl, '_blank', 'noopener');
        }
    };

    window.previewSelectedDecision = function () {
        if (window.__selectedDecisionRow) {
            window.previewSelectedDecisionRow(window.__selectedDecisionRow);
        }
    };

    window.editSelectedDecision = function () {
        if (window.__selectedDecisionRow) {
            window.editDecision(window.__selectedDecisionRow);
        }
    };

    window.editDecision = function (btnOrDec) {
        const isEl = btnOrDec instanceof HTMLElement;
        const editUrl = isEl ? (btnOrDec.getAttribute('data-edit-url') || '') : '';
        if (editUrl) {
            if (typeof window.pjaxNavigate === 'function') {
                window.pjaxNavigate(editUrl, true);
            } else {
                window.location.assign(editUrl);
            }
        }
    };

    function resetDecisionsSelection() {
        window.__selectedDecisionRow = null;
        updateDecisionsHeaderActions(null);
    }

    let lastLocalDecisionMutationAt = 0;

    function refreshDecisionsLive() {
        const tbody = document.getElementById('decisions-tbody');
        if (!tbody || !window.UasRealtime) return;
        window.UasRealtime.refreshTable({
            key: 'decisions',
            url: window.location.href,
            tbodyId: 'decisions-tbody',
            mobileListId: 'decisions-mobile-list',
            onDone: () => resetDecisionsSelection(),
        });
    }

    document.addEventListener('uas:live-form:decisions', () => {
        if (!document.getElementById('decisions-tbody')) return;
        lastLocalDecisionMutationAt = Date.now();
        window.UasRealtime?.scheduleRefresh('decisions-live', 120, refreshDecisionsLive, {
            deferWhileHidden: false,
            deferWhileModal: false,
        });
    });

    document.addEventListener('uas:page-load', resetDecisionsSelection);
    resetDecisionsSelection();
}
