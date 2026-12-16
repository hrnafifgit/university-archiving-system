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
        const updateUrl = hasRow ? (row.dataset.updateUrl || '') : '';
        const delUrl = hasRow ? (row.dataset.deleteUrl || '') : '';

        setDecisionHeaderBtnState(previewBtn, canPreview);

        if (downloadLink) {
            downloadLink.href = dlUrl || '#';
            setDecisionHeaderBtnState(downloadLink, Boolean(dlUrl));
        }

        setDecisionHeaderBtnState(editBtn, Boolean(hasRow && updateUrl));

        if (deleteForm) {
            deleteForm.action = delUrl;
        }
        setDecisionHeaderBtnState(deleteBtn, Boolean(delUrl));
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
        const dec = isEl ? JSON.parse(btnOrDec.getAttribute('data-dec') || '{}') : btnOrDec;
        const updateUrl = isEl ? btnOrDec.getAttribute('data-update-url') : '';
        if (updateUrl) {
            const form = document.getElementById('form-edit-decision');
            if (form) form.action = updateUrl;
        }
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.value = val;
        };
        setVal('edit_dec_type_id', dec.decision_type_id || '');
        setVal('edit_dec_number', dec.decision_number || '');
        setVal('edit_dec_annual_number', dec.annual_number || '');
        setVal('edit_dec_year', dec.decision_year || '');
        setVal('edit_dec_issue_date', dec.issue_date ? dec.issue_date.substring(0, 10) : '');
        setVal('edit_dec_effective_start_date', dec.effective_start_date ? dec.effective_start_date.substring(0, 10) : '');
        setVal('edit_dec_effective_end_date', dec.effective_end_date ? dec.effective_end_date.substring(0, 10) : '');
        setVal('edit_dec_is_valid', dec.is_valid ? '1' : '0');
        setVal('edit_dec_notes', dec.notes || '');
        setVal('edit_dec_statement', dec.statement || '');

        if (typeof window.openModal === 'function') {
            window.openModal('editDecisionModal');
        } else {
            document.getElementById('editDecisionModal')?.classList.remove('hidden');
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

    document.addEventListener('uas:rt:decisions', (e) => {
        if (!document.getElementById('decisions-tbody')) return;
        if (window.UasRealtime?.isSelfEvent?.(e?.detail) && Date.now() - lastLocalDecisionMutationAt < 2500) {
            return;
        }
        window.UasRealtime?.scheduleRefresh('decisions-live', 450, refreshDecisionsLive, {
            deferWhileHidden: true,
            deferWhileModal: true,
            deferWhileTyping: true,
        });
    });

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
