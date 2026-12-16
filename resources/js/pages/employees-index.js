/**
 * Employees directory row selection and header preview handler.
 */
if (!window.__uasEmployeesBound) {
    window.__uasEmployeesBound = true;

    function setEmpHeaderLinkState(el, url) {
        if (!el) return;
        const enabled = Boolean(url);
        el.href = url || '#';
        el.classList.remove('hidden', 'md:inline-flex');
        el.classList.add('inline-flex');
        el.classList.toggle('opacity-40', !enabled);
        el.classList.toggle('pointer-events-none', !enabled);
        el.classList.toggle('cursor-pointer', enabled);
        el.setAttribute('aria-disabled', enabled ? 'false' : 'true');
        if (!enabled) el.setAttribute('tabindex', '-1');
        else el.removeAttribute('tabindex');
    }

    function updateEmployeesHeaderRowActions(row) {
        const showUrl = row ? (row.dataset.showUrl || '') : '';
        setEmpHeaderLinkState(document.getElementById('emp-hdr-show'), showUrl);
    }

    window.selectEmployeeRow = function (row, event) {
        if (!row || (event?.target && event.target.closest('a, button, input, select, form'))) return;

        document.querySelectorAll('.employee-row').forEach((item) => {
            item.classList.remove('bg-primary-surface', 'ring-1', 'ring-inset', 'ring-primary/40');
        });
        window.__selectedEmployeeRow = row;
        row.classList.add('bg-primary-surface', 'ring-1', 'ring-inset', 'ring-primary/40');
        updateEmployeesHeaderRowActions(row);
    };

    window.openSelectedEmployeeRow = function (row, event) {
        if (!row || (event?.target && event.target.closest('a, button, input, select, form'))) return;
        window.selectEmployeeRow(row);
        const showUrl = row.dataset.showUrl || '';
        if (showUrl) {
            window.location = showUrl;
        }
    };

    function resetEmployeesSelection() {
        window.__selectedEmployeeRow = null;
        updateEmployeesHeaderRowActions(null);
    }

    function refreshEmployeesDirectoryLive() {
        const tbody = document.getElementById('employees-tbody');
        if (!tbody || !window.UasRealtime) return;

        window.UasRealtime.refreshTable({
            key: 'employees-index',
            url: window.location.href,
            tbodyId: 'employees-tbody',
            mobileListId: 'employees-mobile-list',
            onDone: () => {
                resetEmployeesSelection();
            },
        });
    }

    document.addEventListener('uas:rt:employees', () => {
        if (!document.getElementById('employees-tbody')) return;
        window.UasRealtime?.scheduleRefresh('employees-index', 450, refreshEmployeesDirectoryLive, {
            deferWhileHidden: true,
            deferWhileModal: true,
            deferWhileTyping: true,
        });
    });

    document.addEventListener('uas:page-load', resetEmployeesSelection);
    resetEmployeesSelection();
}
