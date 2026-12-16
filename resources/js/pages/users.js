(function () {
    const __empSearchTimers = {};
    function getUsersConfig() { try { return JSON.parse(document.getElementById('users-page-config')?.textContent || '{}'); } catch { return {}; } }

    window.setEmployeeSelection = function (prefix, empId, label) {
        const hidden = document.getElementById(prefix + '_employee_id');
        const box = document.getElementById(prefix + '_emp_selected');
        const lbl = document.getElementById(prefix + '_emp_selected_label');
        const search = document.getElementById(prefix + '_emp_search');
        const results = document.getElementById(prefix + '_emp_results');
        if (hidden) hidden.value = empId || '';
        if (box && lbl) {
            if (empId) {
                lbl.textContent = label || empId;
                box.classList.remove('hidden');
            } else {
                lbl.textContent = '';
                box.classList.add('hidden');
            }
        }
        if (search) search.value = '';
        if (results) {
            results.innerHTML = '';
            results.classList.add('hidden');
        }
    };

    window.clearEmployeeSelection = function (prefix) {
        window.setEmployeeSelection(prefix, '', '');
    };

    window.handleEmployeeSearchInput = function (prefix, rawTerm) {
        clearTimeout(__empSearchTimers[prefix]);
        const results = document.getElementById(prefix + '_emp_results');
        const term = (rawTerm || '').trim();
        if (!results) return;

        if (term.length < 2) {
            results.innerHTML = '';
            results.classList.add('hidden');
            return;
        }

        __empSearchTimers[prefix] = setTimeout(async () => {
            const wrapper = document.getElementById(prefix + '_emp_wrapper');
            const excludeUserId = wrapper ? (wrapper.getAttribute('data-exclude-user-id') || '') : '';
            const params = new URLSearchParams({ q: term });
            if (excludeUserId) params.set('exclude_user_id', excludeUserId);

            results.innerHTML = '<div class="p-2.5 text-center text-slate-400">جاري البحث...</div>';
            results.classList.remove('hidden');

            try {
                const empSearchUrl = getUsersConfig().empSearchUrl || '/users/employees-search';
                const res = await fetch(empSearchUrl + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const items = res.ok ? await res.json() : [];
                results.innerHTML = '';
                if (!Array.isArray(items) || items.length === 0) {
                    results.innerHTML = '<div class="p-2.5 text-center text-slate-400">لا توجد نتائج مطابقة متاحة للربط</div>';
                    return;
                }
                items.forEach((emp) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full text-right px-3 py-2 hover:bg-primary/5 flex items-center justify-between gap-2 cursor-pointer transition';

                    const info = document.createElement('div');
                    info.className = 'min-w-0';
                    const nameEl = document.createElement('div');
                    nameEl.className = 'font-bold text-slate-800 truncate';
                    nameEl.textContent = emp.full_name_ar || '';
                    info.appendChild(nameEl);

                    if (emp.unit_name) {
                        const unitEl = document.createElement('div');
                        unitEl.className = 'text-2xs-plus text-slate-500 truncate';
                        unitEl.textContent = emp.unit_name;
                        info.appendChild(unitEl);
                    }

                    const numEl = document.createElement('span');
                    numEl.className = 'font-mono text-compact text-primary bg-primary/5 border border-primary/20 px-1.5 py-0.5 rounded shrink-0';
                    numEl.textContent = emp.employee_number || '—';

                    btn.appendChild(info);
                    btn.appendChild(numEl);
                    btn.onclick = () => {
                        window.setEmployeeSelection(prefix, emp.employee_id, `${emp.full_name_ar} (${emp.employee_number || '—'})`);
                        const scopeSel = document.getElementById(prefix + '_scope_level');
                        const unitSel = document.getElementById(prefix + '_scope_unit_id');
                        if (unitSel && emp.scope_eligible_unit_id && scopeSel && scopeSel.value !== 'self') {
                            const hasOpt = Array.from(unitSel.options).some(o => o.value === emp.scope_eligible_unit_id);
                            if (hasOpt) {
                                unitSel.value = emp.scope_eligible_unit_id;
                                window.syncUnitSelectionToScope(prefix);
                            }
                        }
                    };
                    results.appendChild(btn);
                });
            } catch (e) {
                results.innerHTML = '<div class="p-2.5 text-center text-rose-600">تعذر جلب النتائج</div>';
            }
        }, 280);
    };

    function isUnitScopedLevel(scopeVal) {
        const cfg = getUsersConfig();
        const unitLevels = Array.isArray(cfg.unitScopedLevels) && cfg.unitScopedLevels.length > 0
            ? cfg.unitScopedLevels
            : ['university', 'faculty', 'department', 'unit', 'center', 'administration', 'college', 'institute'];
        return unitLevels.includes(scopeVal);
    }

    window.syncUnitSelectionToScope = function (prefix) {
        const scopeSel = document.getElementById(prefix + '_scope_level');
        const unitSel = document.getElementById(prefix + '_scope_unit_id');
        if (scopeSel && unitSel && unitSel.value) {
            const opt = unitSel.options[unitSel.selectedIndex];
            const unitScopeLevel = opt ? (opt.getAttribute('data-scope-level') || '') : '';
            if (unitScopeLevel && Array.from(scopeSel.options).some(o => o.value === unitScopeLevel && !o.disabled)) {
                scopeSel.value = unitScopeLevel;
            }
        }
        window.syncUnitManagerNotice(prefix);
    };

    window.syncUnitManagerNotice = function (prefix) {
        const unitSel = document.getElementById(prefix + '_scope_unit_id');
        const mgrChk = document.getElementById(prefix + '_is_unit_manager');
        const noticeEl = document.getElementById(prefix + '_unit_manager_notice');
        const empWrap = document.getElementById(prefix + '_emp_wrapper');
        if (!unitSel || !mgrChk || !noticeEl) return;

        const opt = unitSel.options[unitSel.selectedIndex];
        const existingMgrId = opt ? (opt.getAttribute('data-manager-user-id') || '') : '';
        const existingMgrUsername = opt ? (opt.getAttribute('data-manager-username') || '') : '';
        const currentEditUserId = empWrap ? (empWrap.getAttribute('data-exclude-user-id') || '') : '';

        if (!unitSel.value) {
            noticeEl.textContent = '';
            noticeEl.className = 'text-2xs font-semibold text-slate-500';
            return;
        }

        if (existingMgrUsername && existingMgrId !== currentEditUserId) {
            if (mgrChk.checked) {
                noticeEl.textContent = `تنبيه: الوحدة لديها مدير حالي (${existingMgrUsername})؛ الحفظ سيفشل حتى يتم تغيير مديرها أو تعطيل الخيار.`;
                noticeEl.className = 'text-2xs font-bold text-rose-600';
            } else {
                noticeEl.textContent = `المدير النشط الحالي للوحدة: ${existingMgrUsername} (يمكن ربط أكثر من مستخدم بنفس الوحدة بدون تفعيل صفة المدير)`;
                noticeEl.className = 'text-2xs font-semibold text-amber-700';
            }
        } else if (mgrChk.checked) {
            noticeEl.textContent = 'سيُعتمد كمدير الوحدة الوحيد لهذه الوحدة.';
            noticeEl.className = 'text-2xs font-bold text-primary';
        } else {
            noticeEl.textContent = 'مرتبط بالوحدة (علاقة 1:N) دون تعيين كمدير وحدة.';
            noticeEl.className = 'text-2xs font-semibold text-slate-500';
        }
    };

    window.syncScopeUnitField = function (prefix) {
        const scopeSel = document.getElementById(prefix + '_scope_level');
        const unitWrap = document.getElementById(prefix + '_unit_wrapper');
        const unitSel = document.getElementById(prefix + '_scope_unit_id');
        const mgrChk = document.getElementById(prefix + '_is_unit_manager');
        if (!scopeSel || !unitWrap || !unitSel) return;

        const requiresUnit = isUnitScopedLevel(scopeSel.value);
        unitWrap.classList.toggle('hidden', !requiresUnit);
        unitSel.required = requiresUnit;
        if (!requiresUnit) {
            unitSel.value = '';
            if (mgrChk) mgrChk.checked = false;
        } else if (scopeSel.value === 'university') {
            const rootUnitId = getUsersConfig().rootUnitId || '';
            const curOpt = unitSel.options[unitSel.selectedIndex];
            const isRootSelected = curOpt && curOpt.getAttribute('data-is-root') === '1';
            if (!isRootSelected && rootUnitId && Array.from(unitSel.options).some(o => o.value === rootUnitId)) {
                unitSel.value = rootUnitId;
            }
        }
        window.syncUnitManagerNotice(prefix);
    };

    window.syncMatrixUnitToScope = function (unitSel) {
        const scopeSel = document.getElementById('matrix-scope-level');
        if (!unitSel || !scopeSel || !unitSel.value) return;
        const opt = unitSel.options[unitSel.selectedIndex];
        const unitScopeLevel = opt ? (opt.getAttribute('data-scope-level') || '') : '';
        if (unitScopeLevel && Array.from(scopeSel.options).some(o => o.value === unitScopeLevel)) {
            scopeSel.value = unitScopeLevel;
            window.toggleMatrixScopeUnit(unitScopeLevel, true);
        }
    };

    window.toggleMatrixScopeUnit = function (scopeVal, skipAutoSelect) {
        const isUnitScoped = isUnitScopedLevel(scopeVal);
        const unitSel = document.getElementById('matrix-scope-unit-id');
        const mgrWrap = document.getElementById('matrix-unit-manager-wrap');
        const mgrChk = document.getElementById('matrix-is-unit-manager');
        if (unitSel) {
            unitSel.classList.toggle('hidden', !isUnitScoped);
            if (!isUnitScoped) {
                unitSel.value = '';
            } else if (!skipAutoSelect && scopeVal === 'university') {
                const rootUnitId = getUsersConfig().rootUnitId || '';
                const curOpt = unitSel.options[unitSel.selectedIndex];
                const isRootSelected = curOpt && curOpt.getAttribute('data-is-root') === '1';
                if (!isRootSelected && rootUnitId && Array.from(unitSel.options).some(o => o.value === rootUnitId)) {
                    unitSel.value = rootUnitId;
                }
            }
        }
        const isMatrixSuperAdmin = mgrWrap && mgrWrap.getAttribute('data-is-super-admin') === '1';
        const showMatrixMgr = isUnitScoped && !isMatrixSuperAdmin;
        if (mgrWrap) {
            mgrWrap.classList.toggle('hidden', !showMatrixMgr);
            mgrWrap.classList.toggle('inline-flex', showMatrixMgr);
        }
        if (!showMatrixMgr && mgrChk) {
            mgrChk.checked = false;
        }

        const canManageMasterData = scopeVal === 'university' || scopeVal === 'system';
        document.querySelectorAll('#matrix-permissions-form tr[data-matrix-screen="master_data"]').forEach(row => {
            row.classList.toggle('opacity-55', !canManageMasterData);
            row.classList.toggle('bg-slate-100', !canManageMasterData);
            row.classList.toggle('pointer-events-none', !canManageMasterData);
            row.dataset.masterDataDisabled = canManageMasterData ? '' : '1';
            row.querySelectorAll('.matrix-perm-chk, .matrix-row-toggle').forEach(chk => {
                chk.disabled = !canManageMasterData;
                if (!canManageMasterData) chk.checked = false;
            });
        });

        const staffChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-staff-type-chk'));
        if (staffChks.length === 0) return;

        if (scopeVal === 'self') {
            staffChks.forEach(chk => {
                chk.checked = false;
                chk.closest('label')?.classList.add('opacity-50');
            });
            return;
        }

        const anyChecked = staffChks.some(chk => chk.checked);
        staffChks.forEach(chk => {
            chk.closest('label')?.classList.remove('opacity-50');
            if (!anyChecked) {
                chk.checked = true;
            }
        });
    };

    window.applyStaffTypeCheckboxes = function (prefix, types) {
        const list = Array.isArray(types) ? types : [];
        const isAll = list.includes('all');
        document.querySelectorAll('.' + prefix + '-staff-type-chk').forEach(chk => {
            chk.checked = isAll || list.includes(chk.value);
        });
    };

    window.syncRoleFormFields = function (prefix, preserveExplicit) {
        const selectEl = document.getElementById(prefix + '_role_id');
        const scopeSel = document.getElementById(prefix + '_scope_level');
        const unitSel = document.getElementById(prefix + '_scope_unit_id');
        const summaryEl = document.getElementById(prefix + '_role_summary');
        const empHint = document.getElementById(prefix + '_emp_hint');
        const empSel = document.getElementById(prefix + '_employee_id');
        if (!selectEl) return;

        const opt = selectEl.options[selectEl.selectedIndex];
        const roleCode = opt ? (opt.getAttribute('data-role-code') || '') : '';
        const summary = opt ? (opt.getAttribute('data-summary') || '') : '';
        const defaultScope = opt ? (opt.getAttribute('data-scope-level') || 'university') : 'university';
        const defaultUnitId = opt ? (opt.getAttribute('data-default-unit-id') || '') : '';
        const defaultTypes = opt ? JSON.parse(opt.getAttribute('data-staff-types') || '["all"]') : ['all'];
        const requiresEmp = opt && opt.getAttribute('data-requires-emp') === '1';

        if (scopeSel) {
            Array.from(scopeSel.options).forEach(o => {
                o.disabled = roleCode === 'SUPER_ADMIN' && o.value !== 'university';
            });
            if (roleCode === 'SUPER_ADMIN') {
                scopeSel.value = 'university';
            }
        }

        const mgrRow = document.getElementById(prefix + '_unit_manager_row');
        const mgrChk = document.getElementById(prefix + '_is_unit_manager');
        const isSuperAdminRole = roleCode === 'SUPER_ADMIN';
        if (mgrRow) {
            mgrRow.classList.toggle('hidden', isSuperAdminRole);
        }
        if (isSuperAdminRole && mgrChk) {
            mgrChk.checked = false;
        }

        if (summaryEl) {
            summaryEl.textContent = summary;
            summaryEl.classList.toggle('hidden', summary === '');
        }
        if (!preserveExplicit && scopeSel && opt && opt.value) {
            scopeSel.value = defaultScope;
            if (unitSel && defaultUnitId && Array.from(unitSel.options).some(o => o.value === defaultUnitId)) {
                unitSel.value = defaultUnitId;
            }
            window.applyStaffTypeCheckboxes(prefix, defaultTypes);
        }
        window.syncScopeUnitField(prefix);

        if (empHint && empSel) {
            empHint.textContent = requiresEmp
                ? '(مطلوب لهذا الدور ليعرض الموظف ملفه الشخصي)'
                : '(اختياري — لربط الحساب بملف كادر في النظام)';
            empHint.classList.toggle('text-amber-700', !!requiresEmp);
            empHint.classList.toggle('font-bold', !!requiresEmp);
        }
    };

    window.openEditUserModal = function (btnOrUser) {
        const isEl = btnOrUser instanceof HTMLElement;
        let user = btnOrUser;
        if (isEl) {
            try {
                user = JSON.parse(btnOrUser.getAttribute('data-user') || '{}');
            } catch (error) {
                console.error('Could not read the selected user details.', error);
                return;
            }
        }
        if (!user || typeof user !== 'object') return;

        const updateUrl = isEl ? btnOrUser.getAttribute('data-update-url') : '';
        const form = document.getElementById('form-edit-user');
        const modal = document.getElementById('modal-edit-user');
        if (!form || !modal) return;
        if (updateUrl) form.action = updateUrl;
        const usernameEl = document.getElementById('edit_username');
        const scopeLevelEl = document.getElementById('edit_scope_level');
        const scopeUnitEl = document.getElementById('edit_scope_unit_id');
        const isUnitMgrEl = document.getElementById('edit_is_unit_manager');
        if (usernameEl) usernameEl.value = user.username || '';
        if (scopeLevelEl) scopeLevelEl.value = user.scope_level || 'university';
        if (scopeUnitEl) scopeUnitEl.value = user.scope_unit_id || '';
        if (isUnitMgrEl) isUnitMgrEl.checked = !!user.is_unit_manager;
        const editEmpWrapper = document.getElementById('edit_emp_wrapper');
        if (editEmpWrapper) {
            editEmpWrapper.setAttribute('data-exclude-user-id', user.user_id || '');
        }
        const editEmpLabel = user.employee
            ? `${user.employee.full_name_ar} (${user.employee.employee_number || '—'})`
            : '';
        window.setEmployeeSelection('edit', user.employee_id || '', editEmpLabel);
        const activeEl = document.getElementById('edit_is_active');
        if (activeEl) activeEl.checked = !!user.is_active;
        const forcePwdEl = document.getElementById('edit_force_password_change');
        if (forcePwdEl) forcePwdEl.checked = !!user.force_password_change;
        const timeoutEl = document.getElementById('edit_session_timeout_minutes');
        if (timeoutEl) timeoutEl.value = user.session_timeout_minutes ?? '';

        const primaryRoleId = (user.roles && user.roles.length > 0) ? user.roles[0].role_id : '';
        const editRoleSel = document.getElementById('edit_role_id');
        if (editRoleSel) {
            editRoleSel.value = primaryRoleId;
        }

        const userTypes = Array.isArray(user.allowed_staff_types) && user.allowed_staff_types.length > 0
            ? user.allowed_staff_types
            : (['academic', 'academic_and_contractor', 'dispatched'].includes(user.data_domain)
                ? ['academic']
                : (['administrative', 'contractor'].includes(user.data_domain) ? ['administrative'] : ['all']));
        window.applyStaffTypeCheckboxes('edit', userTypes);

        const isCoreAdmin = user.username === 'admin';
        const activeChk = document.getElementById('edit_is_active');
        if (activeChk) {
            activeChk.disabled = isCoreAdmin;
        }
        if (editRoleSel) {
            Array.from(editRoleSel.options).forEach(o => {
                o.disabled = isCoreAdmin && o.getAttribute('data-role-code') !== 'SUPER_ADMIN';
            });
        }

        window.syncRoleFormFields('edit', true);

        openModal('modal-edit-user');
    };

    function rowHasViewPermission(row) {
        const inheritedView = document.querySelector('#matrix-permissions-form [data-matrix-inherited="1"][data-row="' + row + '"][data-col="view"]');
        if (inheritedView) return true;
        const viewChk = document.querySelector('#matrix-permissions-form .matrix-perm-chk[data-row="' + row + '"][data-col="view"]');
        if (!viewChk) return true;
        return viewChk.checked;
    }

    function syncMatrixToggles() {
        const allChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk'));
        if (allChks.length === 0) return;

        const rowMap = new Map();
        allChks.forEach(c => {
            const row = c.getAttribute('data-row');
            if (!rowMap.has(row)) rowMap.set(row, []);
            rowMap.get(row).push(c);
        });

        rowMap.forEach((rowChks, row) => {
            const hasView = rowHasViewPermission(row);
            rowChks.forEach(chk => {
                if (chk.getAttribute('data-col') === 'view') return;
                if (!hasView) {
                    chk.checked = false;
                    chk.disabled = true;
                    chk.classList.add('opacity-40', 'cursor-not-allowed');
                    chk.classList.remove('cursor-pointer');
                    chk.title = 'يتطلب تفعيل صلاحية العرض أولاً';
                } else {
                    chk.disabled = false;
                    chk.classList.remove('opacity-40', 'cursor-not-allowed');
                    chk.classList.add('cursor-pointer');
                    if (chk.dataset.defaultTitle) {
                        chk.title = chk.dataset.defaultTitle;
                    }
                }
            });
        });

        document.querySelectorAll('#matrix-permissions-form .matrix-row-toggle').forEach(rowToggle => {
            const row = rowToggle.getAttribute('data-row');
            const rowChks = rowMap.get(row) || [];
            rowToggle.disabled = rowChks.length === 0;
            rowToggle.checked = rowChks.length > 0 && rowChks.every(c => c.checked);
        });

        document.querySelectorAll('#matrix-permissions-form .matrix-col-toggle').forEach(colToggle => {
            const col = colToggle.getAttribute('data-col');
            const enabledColChks = allChks.filter(c => c.getAttribute('data-col') === col && !c.disabled);
            colToggle.disabled = enabledColChks.length === 0;
            colToggle.checked = enabledColChks.length > 0 && enabledColChks.every(c => c.checked);
        });

    }

    function maybeUpgradeSelfScopeFromSelection(chks) {
        const scopeSel = document.getElementById('matrix-scope-level');
        if (!scopeSel || scopeSel.value !== 'self') return;
        const selfPerms = getUsersConfig().selfPermissions || [];
        const list = Array.isArray(chks) ? chks : [chks];
        const hasElevated = list.some(c => c && c.checked && !selfPerms.includes(c.dataset.permCode || ''));
        if (hasElevated) {
            scopeSel.value = 'university';
            toggleMatrixScopeUnit('university');
        }
    }

    window.onMatrixPermChange = function (chk) {
        syncMatrixToggles();
        if (chk && chk.checked) {
            maybeUpgradeSelfScopeFromSelection([chk]);
        }
    };

    window.toggleMatrixRow = function (rowIdx, checked) {
        const rowChks = document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk[data-row="' + rowIdx + '"]');
        if (checked) {
            rowChks.forEach(c => {
                c.disabled = false;
                c.checked = true;
            });
        } else {
            rowChks.forEach(c => { c.checked = false; });
        }
        syncMatrixToggles();
        if (checked) {
            maybeUpgradeSelfScopeFromSelection(Array.from(rowChks));
        }
    };

    window.toggleMatrixCol = function (colKey, checked) {
        const colChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk[data-col="' + colKey + '"]'));
        colChks.forEach(c => {
            if (colKey === 'view' || !c.disabled) {
                c.checked = !!checked;
            }
        });
        syncMatrixToggles();
        if (checked) {
            maybeUpgradeSelfScopeFromSelection(colChks);
        }
    };

    window.toggleMatrixAll = function () {
        const allChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk'))
            .filter(chk => !chk.disabled && !chk.closest('tr')?.hidden);
        if (allChks.length === 0) return;
        const shouldCheck = !allChks.every(c => c.checked);
        if (shouldCheck) {
            allChks.forEach(c => {
                c.disabled = false;
                c.checked = true;
            });
        } else {
            allChks.forEach(c => { c.checked = false; });
        }
        syncMatrixToggles();
        if (shouldCheck) {
            maybeUpgradeSelfScopeFromSelection(allChks);
        }
    };

    window.toggleUsersFilters = function (button) {
        const panel = document.getElementById('users-adv-filters');
        const icon = document.getElementById('users-filter-float-icon');
        if (!panel) return;
        panel.classList.toggle('hidden');
        const expanded = !panel.classList.contains('hidden');
        button?.setAttribute('aria-expanded', String(expanded));
        if (icon) {
            icon.classList.toggle('fa-chevron-down', !expanded);
            icon.classList.toggle('fa-chevron-up', expanded);
        }
    };

    window.switchUsersTab = function (tab) {
        const url = new URL(window.location.href);
        if ((url.searchParams.get('tab') || 'users') === tab) return;
        url.searchParams.set('tab', tab);
        window.location.assign(url.toString());
    };

    window.loadMatrixSection = async function (url) {
        const panelMatrix = document.getElementById('panel-matrix');
        if (panelMatrix) {
            panelMatrix.classList.add('transition-opacity', 'duration-150', 'opacity-60', 'pointer-events-none');
        }
        try {
            const res = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Pjax-Partial': '1'
                }
            });
            if (!res.ok) {
                window.location.href = url;
                return;
            }
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');

            // Modals are teleported outside the panel. Remove the previous role modals
            // before inserting and teleporting the fresh copies, otherwise duplicate IDs
            // make open/close actions target stale dialogs after the first PJAX update.
            const modalPortal = document.getElementById('system-modals-portal');
            modalPortal?.querySelectorAll('#modal-create-role, #modal-edit-role').forEach(modal => modal.remove());

            ['toolbar-matrix-controls', 'subnav-core-actions', 'panel-matrix'].forEach(id => {
                const nextEl = doc.getElementById(id);
                const currEl = document.getElementById(id);
                if (nextEl && currEl) {
                    currEl.replaceWith(nextEl);
                }
            });

            window.mountPageModalsToPortal?.();
            window.history.replaceState({}, '', url);
            window.switchUsersTab('matrix');
        } catch (e) {
            window.location.href = url;
        }
    };

    let matrixUserSearchTimer = null;
    let matrixUserSearchAbort = null;
    let matrixUserSearchIndex = -1;

    window.openMatrixUserSearch = function (input) {
        if (!input) return;
        fetchMatrixUserResults(input, input.value.trim());
    };

    window.debouncedMatrixUserSearch = function (input) {
        clearTimeout(matrixUserSearchTimer);
        matrixUserSearchTimer = setTimeout(() => {
            fetchMatrixUserResults(input, input.value.trim());
        }, 200);
    };

    window.clearMatrixUserSearch = function () {
        const input = document.getElementById('matrix-user-search-input');
        if (!input) return;
        input.value = '';
        input.focus();
        fetchMatrixUserResults(input, '');
    };

    async function fetchMatrixUserResults(input, query) {
        const resultsEl = document.getElementById('matrix-user-search-results');
        const searchUrl = input?.dataset.searchUrl;
        if (!resultsEl || !searchUrl) return;

        if (matrixUserSearchAbort) matrixUserSearchAbort.abort();
        matrixUserSearchAbort = new AbortController();

        try {
            const reqUrl = new URL(searchUrl, window.location.origin);
            if (query !== '') reqUrl.searchParams.set('q', query);
            const res = await fetch(reqUrl.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                signal: matrixUserSearchAbort.signal,
            });
            if (!res.ok) return;
            const items = await res.json();
            renderMatrixUserResults(resultsEl, items);
        } catch (e) {
            if (e.name !== 'AbortError') {
                resultsEl.classList.add('hidden');
            }
        }
    }

    function renderMatrixUserResults(resultsEl, items) {
        matrixUserSearchIndex = -1;
        resultsEl.innerHTML = '';

        if (!Array.isArray(items) || items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'px-3 py-2.5 text-xs text-slate-400 text-center font-medium';
            empty.textContent = 'لا توجد نتائج مطابقة';
            resultsEl.appendChild(empty);
            resultsEl.classList.remove('hidden');
            return;
        }

        items.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.url = item.url;
            btn.className = 'w-full text-right px-3 py-2 text-xs hover:bg-primary/5 focus:bg-primary/10 transition flex items-baseline justify-between gap-2 cursor-pointer';

            const textWrap = document.createElement('div');
            textWrap.className = 'flex flex-wrap items-baseline gap-1.5 min-w-0';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'font-bold text-slate-800 leading-snug';
            nameSpan.textContent = item.name || item.label;
            textWrap.appendChild(nameSpan);

            if (item.meta) {
                const metaSpan = document.createElement('span');
                metaSpan.className = 'text-2xs-plus font-normal text-slate-500';
                metaSpan.textContent = item.meta;
                textWrap.appendChild(metaSpan);
            }

            btn.appendChild(textWrap);

            if (item.employee_number) {
                const numSpan = document.createElement('span');
                numSpan.className = 'text-2xs-plus font-mono text-slate-400 shrink-0';
                numSpan.textContent = item.employee_number;
                btn.appendChild(numSpan);
            }

            btn.addEventListener('click', () => {
                resultsEl.classList.add('hidden');
                loadMatrixSection(item.url);
            });
            resultsEl.appendChild(btn);
        });

        resultsEl.classList.remove('hidden');
    }

    window.handleMatrixUserSearchKey = function (e) {
        const resultsEl = document.getElementById('matrix-user-search-results');
        if (!resultsEl || resultsEl.classList.contains('hidden')) return;
        const buttons = resultsEl.querySelectorAll('button[data-url]');
        if (!buttons.length) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            matrixUserSearchIndex = (matrixUserSearchIndex + 1) % buttons.length;
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            matrixUserSearchIndex = (matrixUserSearchIndex - 1 + buttons.length) % buttons.length;
        } else if (e.key === 'Enter' && matrixUserSearchIndex >= 0) {
            e.preventDefault();
            buttons[matrixUserSearchIndex].click();
            return;
        } else if (e.key === 'Escape') {
            resultsEl.classList.add('hidden');
            return;
        } else {
            return;
        }

        buttons.forEach((b, idx) => {
            b.classList.toggle('bg-primary/10', idx === matrixUserSearchIndex);
        });
        buttons[matrixUserSearchIndex].scrollIntoView({ block: 'nearest' });
    };

    let selectedUserRow = null;

    function setHeaderBtnState(btn, enabled) {
        if (!btn) return;
        btn.disabled = !enabled;
        btn.classList.remove('hidden', 'md:inline-flex');
        btn.classList.add('inline-flex');
        btn.classList.toggle('opacity-40', !enabled);
        btn.classList.toggle('pointer-events-none', !enabled);
        btn.classList.toggle('cursor-not-allowed', !enabled);
        btn.classList.toggle('cursor-pointer', enabled);
    }

    function syncUserHeaderActions(row) {
        selectedUserRow = row || null;
        const hasRow = !!row;
        const isAdmin = row?.dataset.isAdmin === '1';
        const isActive = row?.dataset.isActive === '1';
        const isLocked = row?.dataset.isLocked === '1';

        const editBtn = document.getElementById('user-header-edit-btn');
        const permsBtn = document.getElementById('user-header-perms-btn');
        const deleteBtn = document.getElementById('user-header-delete-btn');
        const toggleBtn = document.getElementById('user-header-toggle-btn');
        const lockBtn = document.getElementById('user-header-lock-btn');

        setHeaderBtnState(editBtn, hasRow);
        setHeaderBtnState(permsBtn, hasRow);
        setHeaderBtnState(deleteBtn, hasRow && !isAdmin);
        setHeaderBtnState(toggleBtn, hasRow && !isAdmin);
        setHeaderBtnState(lockBtn, hasRow && !isAdmin);

        if (toggleBtn) {
            const lbl = toggleBtn.querySelector('span');
            const ico = toggleBtn.querySelector('i');
            if (lbl) lbl.textContent = hasRow && !isActive ? 'تفعيل' : 'تعطيل';
            if (ico) ico.className = `fa-solid ${hasRow && !isActive ? 'fa-check' : 'fa-ban'} text-xs md:text-sm`;
        }
        if (lockBtn) {
            const lbl = lockBtn.querySelector('span');
            const ico = lockBtn.querySelector('i');
            if (lbl) lbl.textContent = hasRow && isLocked ? 'فك القفل' : 'قفل';
            if (ico) ico.className = `fa-solid ${hasRow && isLocked ? 'fa-lock-open' : 'fa-lock'} text-xs md:text-sm`;
        }
    }

    function initUsersMatrixUi() {
        document.querySelectorAll('[id^="modal-"]').forEach(modal => {
            if (modal.dataset.uasBackdropBound === '1') return;
            modal.dataset.uasBackdropBound = '1';
            modal.addEventListener('click', function (e) {
                if (e.target === this) window.closeModal(this.id);
            });
        });

        syncMatrixToggles();
        const scopeSel = document.getElementById('matrix-scope-level');
        if (scopeSel) {
            window.toggleMatrixScopeUnit(scopeSel.value);
        }
        syncUserHeaderActions(null);
    }

    if (!window.__uasUsersBound) {
        window.__uasUsersBound = true;

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[id^="modal-"]').forEach(el => el.classList.add('hidden'));
            }
        });

        document.addEventListener('click', (e) => {
            const row = e.target.closest?.('[data-user-row]');
            if (row && !e.target.closest('a, button, input, form')) {
                document.querySelectorAll('[data-user-row]').forEach((el) => {
                    el.classList.remove('bg-primary/5', 'ring-1', 'ring-inset', 'ring-primary/30');
                });
                row.classList.add('bg-primary/5', 'ring-1', 'ring-inset', 'ring-primary/30');
                syncUserHeaderActions(row);
                return;
            }

            if (e.target.closest?.('#user-header-edit-btn') && selectedUserRow) {
                const editBtn = document.getElementById('user-header-edit-btn');
                if (editBtn) {
                    editBtn.setAttribute('data-user', selectedUserRow.dataset.user || '{}');
                    editBtn.setAttribute('data-update-url', selectedUserRow.dataset.updateUrl || '');
                    window.openModal?.('modal-edit-user');
                    window.openEditUserModal?.(editBtn);
                }
                return;
            }

            if (e.target.closest?.('#user-header-perms-btn') && selectedUserRow?.dataset.permsUrl) {
                window.location.href = selectedUserRow.dataset.permsUrl;
                return;
            }

            if (e.target.closest?.('#user-header-delete-btn') && selectedUserRow && selectedUserRow.dataset.isAdmin !== '1') {
                const form = document.getElementById('user-header-delete-form');
                if (form) {
                    form.action = selectedUserRow.dataset.deleteUrl || '';
                    form.setAttribute('data-confirm', `تأكيد حذف حساب المستخدم [${selectedUserRow.dataset.username || ''}] نهائياً؟`);
                    form.requestSubmit();
                }
                return;
            }

            if (e.target.closest?.('#user-header-toggle-btn') && selectedUserRow && selectedUserRow.dataset.isAdmin !== '1') {
                const form = document.getElementById('user-header-toggle-form');
                if (form) {
                    form.action = selectedUserRow.dataset.toggleUrl || '';
                    form.requestSubmit();
                }
                return;
            }

            if (e.target.closest?.('#user-header-lock-btn') && selectedUserRow && selectedUserRow.dataset.isAdmin !== '1') {
                const form = document.getElementById('user-header-lock-form');
                if (form) {
                    const isLocked = selectedUserRow.dataset.isLocked === '1';
                    form.action = (isLocked ? selectedUserRow.dataset.unlockUrl : selectedUserRow.dataset.lockUrl) || '';
                    form.requestSubmit();
                }
                return;
            }

            const box = document.getElementById('matrix-user-search-box');
            const resultsEl = document.getElementById('matrix-user-search-results');
            if (!box || !resultsEl) return;
            if (!box.contains(e.target)) {
                resultsEl.classList.add('hidden');
            }
        });

        document.addEventListener('uas:modal-open', function (e) {
            if (e.detail && e.detail.id === 'modal-create-user') {
                window.setEmployeeSelection('create', '', '');
            }
        });

        document.addEventListener('uas:page-load', initUsersMatrixUi);

        async function refreshUsersWorkspace(overrideUrl = null) {
            const ws = document.getElementById('users-workspace');
            if (!ws || !window.UasRealtime) return false;
            const prevUsername = selectedUserRow?.dataset?.username || null;
            const targetUrl = overrideUrl || window.location.href;
            const data = await window.UasRealtime.refreshContainer('#users-workspace', targetUrl);
            if (!data) return false;

            if (overrideUrl && overrideUrl !== window.location.href && window.history?.replaceState) {
                window.history.replaceState({}, '', overrideUrl);
            }
            ws.setAttribute('data-live-url', window.location.href);

            if (typeof data.total === 'number') {
                document.querySelectorAll('[data-users-result-count]').forEach((badge) => {
                    badge.textContent = `${data.total.toLocaleString('en-US')} نتيجة`;
                });
            }

            initUsersMatrixUi();
            if (prevUsername) {
                const rows = Array.from(document.querySelectorAll('[data-user-row]'));
                const restored = rows.find((el) => el.dataset.username === prevUsername);
                if (restored) {
                    restored.classList.add('bg-primary/5', 'ring-1', 'ring-inset', 'ring-primary/30');
                    syncUserHeaderActions(restored);
                }
            }
            return true;
        }

        document.addEventListener('uas:live-form:users', (e) => {
            const redirectUrl = e?.detail?.data?.redirect_url;
            if (redirectUrl && window.UasPjax && typeof window.UasPjax.navigate === 'function') {
                window.UasPjax.navigate(redirectUrl);
                return;
            }
            refreshUsersWorkspace(redirectUrl || null);
        });

        document.addEventListener('uas:rt:users', () => {
            const ws = document.getElementById('users-workspace');
            if (!ws || !window.UasRealtime || window.UasRealtime.hasOpenModal() || window.UasRealtime.isUserActivelyTyping()) {
                return;
            }
            window.UasRealtime.debounce('users-live', 500, () => {
                refreshUsersWorkspace();
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initUsersMatrixUi, { once: true });
    } else {
        initUsersMatrixUi();
    }
})();
