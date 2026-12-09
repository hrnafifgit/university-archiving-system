/**
 * Employees directory bulk selection and action handlers.
 */
if (!window.__uasEmployeesBound) {
    window.__uasEmployeesBound = true;

    const selectedEmpIds = new Set();

    function syncBulkUi() {
        const selectAll = document.getElementById('bulk-select-all');
        const checkboxes = Array.from(document.querySelectorAll('.emp-bulk-checkbox'));
        const hasSelection = selectedEmpIds.size > 0;

        checkboxes.forEach((cb) => {
            cb.checked = selectedEmpIds.has(cb.value);
        });

        ['top-bulk-status-btn'].forEach((id) => {
            const button = document.getElementById(id);
            if (!button) return;

            button.disabled = !hasSelection;
            button.classList.toggle('opacity-40', !hasSelection);
            button.classList.toggle('cursor-not-allowed', !hasSelection);
            button.classList.toggle('bg-white', !hasSelection);
            button.classList.toggle('text-slate-400', !hasSelection);
            button.classList.toggle('border-slate-200', !hasSelection);
            button.classList.toggle('bg-primary', hasSelection);
            button.classList.toggle('text-white', hasSelection);
            button.classList.toggle('border-primary', hasSelection);
            button.classList.toggle('shadow-sm', hasSelection);
            button.classList.toggle('ring-2', hasSelection);
            button.classList.toggle('ring-primary/25', hasSelection);
            button.classList.toggle('cursor-pointer', hasSelection);
            button.classList.toggle('hover:bg-primary-dark', hasSelection);
        });

        if (selectAll && checkboxes.length > 0) {
            const visibleIds = Array.from(new Set(checkboxes.map((cb) => cb.value)));
            selectAll.checked = visibleIds.length > 0 && visibleIds.every((id) => selectedEmpIds.has(id));
        }
    }

    function appendBulkInputs(containerId) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';
        selectedEmpIds.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'employee_ids[]';
            input.value = id;
            container.appendChild(input);
        });
    }

    window.submitBulkStatus = function (action) {
        if (selectedEmpIds.size === 0) return;
        const msg = action === 'restore'
            ? `تأكيد إعادة تنشيط (${selectedEmpIds.size}) ملف كادر؟`
            : `تأكيد تصنيف (${selectedEmpIds.size}) ملف كادر كمتقاعدين؟`;
        const run = () => {
            document.getElementById('bulk-status-action').value = action;
            appendBulkInputs('bulk-status-inputs');
            document.getElementById('bulk-status-form').submit();
        };
        if (typeof window.uasConfirm === 'function') {
            window.uasConfirm(msg, run);
        } else if (window.confirm(msg)) {
            run();
        }
    };

    document.addEventListener('change', function (e) {
        if (!document.getElementById('table-scroll-container')) return;
        if (e.target && e.target.id === 'bulk-select-all') {
            const checked = e.target.checked;
            document.querySelectorAll('.emp-bulk-checkbox').forEach((cb) => {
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

    document.addEventListener('uas:page-load', function () {
        selectedEmpIds.clear();
        syncBulkUi();
    });
    document.addEventListener('uas:infinite-appended', syncBulkUi);
}
