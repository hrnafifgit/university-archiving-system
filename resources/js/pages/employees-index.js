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

    function setEmpHeaderButtonState(el, enabled) {
        if (!el) return;
        el.disabled = !enabled;
        el.classList.toggle('opacity-40', !enabled);
        el.classList.toggle('pointer-events-none', !enabled);
        el.classList.toggle('cursor-pointer', enabled);
        el.setAttribute('aria-disabled', enabled ? 'false' : 'true');
    }

    function updateEmployeesHeaderRowActions(row) {
        const showUrl = row ? (row.dataset.showUrl || '') : '';
        const editUrl = row ? (row.dataset.editUrl || '') : '';
        const toggleUrl = row ? (row.dataset.toggleUrl || '') : '';
        const isActive = row ? (row.dataset.isActive === '1') : true;

        setEmpHeaderLinkState(document.getElementById('emp-hdr-show'), showUrl);
        setEmpHeaderLinkState(document.getElementById('emp-hdr-edit'), editUrl);

        const toggleForm = document.getElementById('emp-hdr-toggle-form');
        const toggleBtn = document.getElementById('emp-hdr-toggle');
        if (toggleForm) {
            toggleForm.action = toggleUrl || '#';
        }
        if (toggleBtn) {
            setEmpHeaderButtonState(toggleBtn, Boolean(toggleUrl));
            const iconEl = toggleBtn.querySelector('i');
            if (iconEl) {
                iconEl.className = isActive ? 'fa-solid fa-ban' : 'fa-solid fa-circle-check text-emerald-600';
            }
            toggleBtn.title = !toggleUrl
                ? 'تعطيل أو تفعيل الكادر المحدد'
                : (isActive ? 'تعطيل ملف الكادر (نشط = 0)' : 'تفعيل ملف الكادر (نشط = 1)');
            toggleBtn.setAttribute('aria-label', isActive ? 'تعطيل' : 'تفعيل');
        }
        const toggleMsg = isActive
            ? 'هل تريد تعطيل ملف الكادر المحدد (نشط = 0) دون حذف سجلاته؟'
            : 'هل تريد إعادة تفعيل ملف الكادر المحدد (نشط = 1)؟';
        window.__selectedEmpToggleMsg = toggleMsg;
        if (toggleForm) {
            toggleForm.setAttribute('data-confirm', toggleMsg);
        }
    }

    window.selectEmployeeRow = function (row, event) {
        if (!row || (event?.target && event.target.closest('a, button, input, select, form'))) return;

        document.querySelectorAll('.employee-row').forEach((item) => {
            item.classList.remove('uas-row-selected');
        });
        window.__selectedEmployeeRow = row;
        row.classList.add('uas-row-selected');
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

    document.addEventListener('uas:live-form:employees', () => {
        if (!document.getElementById('employees-tbody')) return;
        refreshEmployeesDirectoryLive();
    });
    document.addEventListener('uas:page-load', resetEmployeesSelection);
    resetEmployeesSelection();
}
