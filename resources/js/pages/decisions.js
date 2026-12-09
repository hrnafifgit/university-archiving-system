/**
 * Decisions index edit modal handler.
 */
if (!window.__uasDecisionsPageBound) {
    window.__uasDecisionsPageBound = true;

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
}
