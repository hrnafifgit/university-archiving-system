(function () {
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
        const results = document.getElementById(prefix + '_emp_results');
        const term = (rawTerm || '').trim();
        if (!results) return;

        if (term.length < 2) {
            results.innerHTML = '';
            results.classList.add('hidden');
            return;
        }

        (async () => {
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
                    results.innerHTML = '<div class="p-2.5 text-center text-slate-400">لا توجد نتائج مطابقة</div>';
                    return;
                }
                items.forEach((emp) => {
                    const isLinked = !!emp.is_linked;
                    const btn = document.createElement('button');
                    btn.type = 'button';

                    if (isLinked) {
                        btn.disabled = true;
                        btn.setAttribute('aria-disabled', 'true');
                        btn.title = 'لا يمكن ربط هذا الكادر لأنه مربوط بحساب مستخدم آخر';
                        btn.className = 'w-full text-right px-3 py-2 bg-slate-50/80 flex items-center justify-between gap-2 cursor-not-allowed opacity-75';
                    } else {
                        btn.className = 'w-full text-right px-3 py-2 hover:bg-primary/5 flex items-center justify-between gap-2 cursor-pointer transition';
                    }

                    const info = document.createElement('div');
                    info.className = 'min-w-0';
                    const nameEl = document.createElement('div');
                    nameEl.className = isLinked
                        ? 'font-bold text-slate-500 truncate'
                        : 'font-bold text-slate-800 truncate';
                    nameEl.textContent = emp.full_name_ar || '';
                    info.appendChild(nameEl);

                    if (emp.unit_name) {
                        const unitEl = document.createElement('div');
                        unitEl.className = 'text-2xs-plus text-slate-500 truncate';
                        unitEl.textContent = emp.unit_name;
                        info.appendChild(unitEl);
                    }

                    if (isLinked) {
                        const linkedEl = document.createElement('div');
                        linkedEl.className = 'text-2xs-plus text-amber-700 font-semibold mt-0.5 flex items-center gap-1 truncate';
                        const iconEl = document.createElement('i');
                        iconEl.className = 'fa-solid fa-link text-2xs shrink-0';
                        linkedEl.appendChild(iconEl);

                        const statusText = emp.linked_username
                            ? (emp.linked_user_is_active === false
                                ? `مربوط بحساب معطّل: ${emp.linked_username}`
                                : `مربوط بحساب: ${emp.linked_username}`)
                            : 'مربوط بحساب آخر';
                        const textSpan = document.createElement('span');
                        textSpan.className = 'truncate';
                        textSpan.textContent = statusText;
                        linkedEl.appendChild(textSpan);
                        info.appendChild(linkedEl);
                    }

                    const side = document.createElement('div');
                    side.className = 'flex flex-col items-end gap-1 shrink-0';

                    const numEl = document.createElement('span');
                    numEl.className = isLinked
                        ? 'font-mono text-compact text-slate-500 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded'
                        : 'font-mono text-compact text-primary bg-primary/5 border border-primary/20 px-1.5 py-0.5 rounded';
                    numEl.textContent = emp.employee_number || '—';
                    side.appendChild(numEl);

                    if (isLinked) {
                        const badgeEl = document.createElement('span');
                        badgeEl.className = 'text-2xs font-bold text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded';
                        badgeEl.textContent = 'غير متاح للربط';
                        side.appendChild(badgeEl);
                    }

                    btn.appendChild(info);
                    btn.appendChild(side);

                    if (!isLinked) {
                        btn.onclick = () => {
                            window.setEmployeeSelection(prefix, emp.employee_id, `${emp.full_name_ar} (${emp.employee_number || '—'})`);
                            const scopeModeEl = document.getElementById(prefix + '_scope_mode');
                            if (emp.scope_eligible_unit_id && scopeModeEl && scopeModeEl.value === 'unit') {
                                window.selectUsersUnitById(prefix, emp.scope_eligible_unit_id, true);
                            }
                        };
                    }
                    results.appendChild(btn);
                });
            } catch (e) {
                results.innerHTML = '<div class="p-2.5 text-center text-rose-600">تعذر جلب النتائج</div>';
            }
        })();
    };

    window.clearEmployeeSearchResults = function (prefix) {
        document.getElementById(prefix + '_emp_results')?.classList.add('hidden');
    };

    function isUnitScopedLevel(scopeVal) {
        const cfg = getUsersConfig();
        const unitLevels = Array.isArray(cfg.unitScopedLevels) && cfg.unitScopedLevels.length > 0
            ? cfg.unitScopedLevels
            : ['university', 'faculty', 'department', 'unit', 'center', 'administration', 'college', 'institute'];
        return unitLevels.includes(scopeVal);
    }

    function normalizeUiDomain(domainVal) {
        const d = String(domainVal || '').toLowerCase().trim();
        if (d === 'academic' || d === 'academic_and_contractor') return 'academic';
        if (d === 'administrative') return 'administrative';
        return 'all';
    }

    function expandUnitAncestors(pickerEl, itemEl) {
        let cursor = itemEl?.parentElement;
        while (cursor && cursor !== pickerEl) {
            if (cursor.classList.contains('users-tree-children')) {
                cursor.classList.remove('hidden');
                const parentItem = cursor.parentElement;
                const toggleBtn = parentItem?.querySelector(':scope > .users-tree-row .users-tree-toggle');
                if (toggleBtn) toggleBtn.textContent = '−';
            }
            cursor = cursor.parentElement;
        }
    }

    window.toggleUsersUnitBranch = function (btn) {
        const item = btn?.closest('.users-tree-item');
        const children = item?.querySelector(':scope > .users-tree-children');
        if (!children) return;
        const willOpen = children.classList.contains('hidden');
        children.classList.toggle('hidden', !willOpen);
        btn.textContent = willOpen ? '−' : '+';
    };

    window.expandOrCollapseUsersTree = function (prefix, expand) {
        const picker = document.getElementById(prefix + '_unit_tree_picker');
        if (!picker) return;
        picker.querySelectorAll('.users-tree-item').forEach(item => {
            const isRoot = item.getAttribute('data-tree-depth') === '1';
            const children = item.querySelector(':scope > .users-tree-children');
            const toggleBtn = item.querySelector(':scope > .users-tree-row .users-tree-toggle');
            if (!children) return;
            const shouldOpen = expand || isRoot;
            children.classList.toggle('hidden', !shouldOpen);
            if (toggleBtn) toggleBtn.textContent = shouldOpen ? '−' : '+';
        });
    };

    window.filterUsersUnitTree = function (prefix, rawQuery) {
        const picker = document.getElementById(prefix + '_unit_tree_picker');
        if (!picker) return;
        const q = String(rawQuery || '').toLowerCase().trim();
        const items = Array.from(picker.querySelectorAll('.users-tree-item'));

        if (q === '') {
            items.forEach(item => item.classList.remove('hidden'));
            window.expandOrCollapseUsersTree(prefix, false);
            const selectedId = document.getElementById(prefix + '_scope_unit_id')?.value || '';
            if (selectedId) {
                const selectedRow = picker.querySelector(`[data-users-unit-row="${selectedId}"]`);
                if (selectedRow) expandUnitAncestors(picker, selectedRow.closest('.users-tree-item'));
            }
            return;
        }

        items.forEach(item => item.classList.add('hidden'));
        items.forEach(item => {
            const text = (item.getAttribute('data-search-text') || '').toLowerCase();
            if (text.includes(q)) {
                item.classList.remove('hidden');
                // Show all ancestors and expand them
                let ancestor = item.parentElement;
                while (ancestor && ancestor !== picker) {
                    if (ancestor.classList.contains('users-tree-item')) {
                        ancestor.classList.remove('hidden');
                    }
                    if (ancestor.classList.contains('users-tree-children')) {
                        ancestor.classList.remove('hidden');
                        const toggleBtn = ancestor.parentElement?.querySelector(':scope > .users-tree-row .users-tree-toggle');
                        if (toggleBtn) toggleBtn.textContent = '−';
                    }
                    ancestor = ancestor.parentElement;
                }
            }
        });
    };

    window.selectUsersUnitNode = function (prefix, rowEl, autoExpand) {
        const picker = document.getElementById(prefix + '_unit_tree_picker');
        if (!picker || !rowEl) return;

        const unitId = rowEl.getAttribute('data-unit-id') || '';
        const unitName = rowEl.getAttribute('data-unit-name') || '';
        const unitType = rowEl.getAttribute('data-unit-type') || '';
        const unitPath = rowEl.getAttribute('data-unit-path') || unitName;
        const unitScopeLevel = rowEl.getAttribute('data-scope-level') || 'faculty';

        // Clear previous highlight
        picker.querySelectorAll('.users-tree-row').forEach(r => {
            r.classList.remove('bg-primary/10', 'border-primary/35', 'text-primary');
            r.classList.add('border-transparent', 'hover:bg-slate-50', 'text-slate-700');
            r.querySelector('.users-tree-check')?.classList.add('hidden');
        });

        rowEl.classList.remove('border-transparent', 'hover:bg-slate-50', 'text-slate-700');
        rowEl.classList.add('bg-primary/10', 'border-primary/35', 'text-primary');
        rowEl.querySelector('.users-tree-check')?.classList.remove('hidden');

        // Expand ancestors and direct children underneath selected unit
        const item = rowEl.closest('.users-tree-item');
        if (item) {
            expandUnitAncestors(picker, item);
            if (autoExpand) {
                const directChildren = item.querySelector(':scope > .users-tree-children');
                const toggleBtn = rowEl.querySelector('.users-tree-toggle');
                if (directChildren) {
                    directChildren.classList.remove('hidden');
                    if (toggleBtn) toggleBtn.textContent = '−';
                }
            }
        }

        const hiddenUnitInput = document.getElementById(prefix + '_scope_unit_id');
        if (hiddenUnitInput) hiddenUnitInput.value = unitId;

        const labelEl = document.getElementById(prefix + '_unit_selected_label');
        if (labelEl) {
            labelEl.textContent = unitPath + (unitType ? ` (${unitType})` : '');
            labelEl.classList.remove('text-slate-400');
            labelEl.classList.add('text-primary');
        }

        const tierBadge = document.getElementById(prefix + '_unit_tier_badge');
        if (tierBadge) {
            tierBadge.textContent = unitType || unitScopeLevel;
            tierBadge.classList.remove('hidden');
        }

        if (prefix === 'matrix') {
            const scopeHidden = document.getElementById('matrix-scope-level');
            if (scopeHidden) scopeHidden.value = unitScopeLevel;
            const btnLabel = document.getElementById('matrix_unit_btn_label');
            if (btnLabel) btnLabel.textContent = unitName;
            window.applyMatrixMasterDataState(unitScopeLevel);
        } else {
            const scopeHidden = document.getElementById(prefix + '_scope_level');
            if (scopeHidden) scopeHidden.value = unitScopeLevel;
        }
    };

    window.selectUsersUnitById = function (prefix, unitId, autoExpand) {
        const picker = document.getElementById(prefix + '_unit_tree_picker');
        if (!picker) return false;
        if (!unitId) {
            picker.querySelectorAll('.users-tree-row').forEach(r => {
                r.classList.remove('bg-primary/10', 'border-primary/35', 'text-primary');
                r.classList.add('border-transparent', 'hover:bg-slate-50', 'text-slate-700');
                r.querySelector('.users-tree-check')?.classList.add('hidden');
            });
            const hiddenUnitInput = document.getElementById(prefix + '_scope_unit_id');
            if (hiddenUnitInput) hiddenUnitInput.value = '';
            const labelEl = document.getElementById(prefix + '_unit_selected_label');
            if (labelEl) {
                labelEl.textContent = 'اختر وحدة من الشجرة أدناه';
                labelEl.classList.add('text-slate-400');
                labelEl.classList.remove('text-primary');
            }
            const tierBadge = document.getElementById(prefix + '_unit_tier_badge');
            if (tierBadge) tierBadge.classList.add('hidden');
            if (prefix === 'matrix') {
                const btnLabel = document.getElementById('matrix_unit_btn_label');
                if (btnLabel) btnLabel.textContent = 'اختر الوحدة من الشجرة';
            }
            return false;
        }
        const rowEl = picker.querySelector(`[data-users-unit-row="${unitId}"]`);
        if (!rowEl) return false;
        window.selectUsersUnitNode(prefix, rowEl, autoExpand !== false);
        return true;
    };

    window.syncUnitSelectionToScope = function (prefix) {
        const hiddenUnitInput = document.getElementById(prefix + '_scope_unit_id');
        if (hiddenUnitInput && hiddenUnitInput.value) {
            window.selectUsersUnitById(prefix, hiddenUnitInput.value, false);
        }
    };

    window.syncScopeModeField = function (prefix) {
        const modeSel = document.getElementById(prefix + '_scope_mode');
        const scopeHidden = document.getElementById(prefix + '_scope_level');
        const unitWrap = document.getElementById(prefix + '_unit_wrapper');
        const hiddenUnitInput = document.getElementById(prefix + '_scope_unit_id');
        const domainSel = document.getElementById(prefix + '_data_domain');
        if (!modeSel || !unitWrap) return;

        const isUnitMode = modeSel.value === 'unit';
        unitWrap.classList.toggle('hidden', !isUnitMode);
        if (domainSel) {
            domainSel.disabled = !isUnitMode;
            domainSel.classList.toggle('opacity-50', !isUnitMode);
            domainSel.classList.toggle('cursor-not-allowed', !isUnitMode);
            domainSel.closest('div')?.classList.toggle('hidden', !isUnitMode);
        }
        const summaryEl = document.getElementById(prefix + '_role_summary');
        const roleSelectEl = document.getElementById(prefix + '_role_id');
        if (summaryEl && roleSelectEl) {
            const opt = roleSelectEl.options[roleSelectEl.selectedIndex];
            const defaultScope = opt ? (opt.getAttribute('data-scope-level') || '') : '';
            const baseSummary = opt ? (opt.getAttribute('data-summary') || '') : '';
            if (isUnitMode && defaultScope === 'self') {
                summaryEl.textContent = 'تم تخصيص نطاق مكاني على مستوى الوحدة لهذا الحساب (يتجاوز النطاق الافتراضي الشخصي للدور).';
                summaryEl.classList.remove('hidden');
            } else {
                summaryEl.textContent = baseSummary;
                summaryEl.classList.toggle('hidden', baseSummary === '');
            }
        }
        if (!isUnitMode) {
            if (scopeHidden) scopeHidden.value = 'self';
            window.selectUsersUnitById(prefix, '', false);
        } else {
            const currentUnitId = hiddenUnitInput?.value || '';
            if (currentUnitId) {
                window.selectUsersUnitById(prefix, currentUnitId, true);
            } else {
                const rootUnitId = getUsersConfig().rootUnitId || '';
                if (scopeHidden && (scopeHidden.value === 'self' || !scopeHidden.value)) {
                    scopeHidden.value = 'university';
                }
                if (rootUnitId && (scopeHidden?.value === 'university')) {
                    window.selectUsersUnitById(prefix, rootUnitId, true);
                }
            }
        }
    };

    window.syncScopeUnitField = window.syncScopeModeField;

    window.applyMatrixMasterDataState = function (scopeVal) {
        const canManageMasterData = scopeVal === 'university' || scopeVal === 'system';
        document.querySelectorAll('#matrix-permissions-form tr[data-matrix-screen="master_data"]').forEach(row => {
            row.classList.toggle('opacity-55', !canManageMasterData);
            row.classList.toggle('bg-slate-100', !canManageMasterData);
            row.classList.toggle('pointer-events-none', !canManageMasterData);
            row.dataset.masterDataDisabled = canManageMasterData ? '' : '1';
            row.querySelectorAll('.matrix-perm-chk, .matrix-row-toggle').forEach(chk => {
                if (chk.dataset.matrixLocked === '1') {
                    chk.disabled = true;
                    chk.classList.add('opacity-40', 'cursor-not-allowed');
                    chk.classList.remove('cursor-pointer');
                    return;
                }
                chk.disabled = !canManageMasterData;
                if (!canManageMasterData) {
                    chk.checked = false;
                    chk.indeterminate = false;
                    chk.classList.add('opacity-40', 'cursor-not-allowed');
                    chk.classList.remove('cursor-pointer');
                }
            });
        });
        syncMatrixToggles();
    };

    window.closeMatrixUnitPickerPanel = function () {
        document.querySelectorAll('#matrix_unit_wrapper').forEach(wrap => {
            wrap.classList.add('hidden');
            wrap.classList.remove('flex');
        });
    };

    window.toggleMatrixUnitPickerPanel = function () {
        const wrap = document.getElementById('matrix_unit_wrapper');
        if (!wrap) return;
        const willOpen = wrap.classList.contains('hidden');
        if (willOpen && typeof window.teleportModalToPortal === 'function') {
            window.teleportModalToPortal(wrap);
        }
        wrap.classList.toggle('hidden', !willOpen);
        wrap.classList.toggle('flex', willOpen);
        if (willOpen) {
            const selectedId = document.getElementById('matrix_scope_unit_id')?.value || '';
            if (selectedId) {
                const picker = document.getElementById('matrix_unit_tree_picker');
                const rowEl = picker?.querySelector(`[data-users-unit-row="${selectedId}"]`);
                if (rowEl && picker) {
                    expandUnitAncestors(picker, rowEl.closest('.users-tree-item'));
                    const directChildren = rowEl.closest('.users-tree-item')?.querySelector(':scope > .users-tree-children');
                    const toggleBtn = rowEl.querySelector('.users-tree-toggle');
                    if (directChildren) {
                        directChildren.classList.remove('hidden');
                        if (toggleBtn) toggleBtn.textContent = '−';
                    }
                }
            }
        }
    };

    window.toggleMatrixScopeMode = function (modeVal, openPicker = false) {
        const isUnitMode = modeVal === 'unit';
        const scopeHidden = document.getElementById('matrix-scope-level');
        const pickerBtn = document.getElementById('matrix-unit-picker-btn');
        const unitWrap = document.getElementById('matrix_unit_wrapper');
        const domainSel = document.getElementById('matrix-data-domain');

        if (pickerBtn) {
            pickerBtn.classList.toggle('hidden', !isUnitMode);
            pickerBtn.classList.toggle('inline-flex', isUnitMode);
        }
        if (domainSel) {
            domainSel.disabled = !isUnitMode;
            domainSel.classList.toggle('hidden', !isUnitMode);
        }
        if (!isUnitMode) {
            if (scopeHidden) scopeHidden.value = 'self';
            if (unitWrap) {
                unitWrap.classList.add('hidden');
                unitWrap.classList.remove('flex');
            }
            window.selectUsersUnitById('matrix', '', false);
            window.applyMatrixMasterDataState('self');
        } else {
            const selectedUnitId = document.getElementById('matrix_scope_unit_id')?.value || '';
            if (selectedUnitId) {
                window.selectUsersUnitById('matrix', selectedUnitId, false);
            } else {
                const rootUnitId = getUsersConfig().rootUnitId || '';
                if (scopeHidden && (scopeHidden.value === 'self' || !scopeHidden.value)) {
                    scopeHidden.value = 'university';
                }
                if (rootUnitId) {
                    window.applyMatrixMasterDataState('university');
                } else {
                    window.applyMatrixMasterDataState(scopeHidden?.value || 'faculty');
                }
            }
            if (unitWrap && openPicker) {
                unitWrap.classList.remove('hidden');
                unitWrap.classList.add('flex');
            }
        }
    };

    window.toggleMatrixScopeUnit = function (scopeVal, skipAutoSelect, openPicker = false) {
        const isUnitScoped = isUnitScopedLevel(scopeVal);
        const modeSel = document.getElementById('matrix-scope-mode');
        const scopeHidden = document.getElementById('matrix-scope-level');
        if (modeSel) modeSel.value = isUnitScoped ? 'unit' : 'self';
        if (scopeHidden) scopeHidden.value = scopeVal || (isUnitScoped ? 'university' : 'self');
        window.toggleMatrixScopeMode(isUnitScoped ? 'unit' : 'self', openPicker);
        if (!skipAutoSelect && isUnitScoped && scopeVal === 'university') {
            const rootUnitId = getUsersConfig().rootUnitId || '';
            if (rootUnitId) window.selectUsersUnitById('matrix', rootUnitId, true);
        }
        window.applyMatrixMasterDataState(scopeVal);
    };

    window.syncRoleFormFields = function (prefix, preserveExplicit) {
        const selectEl = document.getElementById(prefix + '_role_id');
        const modeSel = document.getElementById(prefix + '_scope_mode');
        const scopeHidden = document.getElementById(prefix + '_scope_level');
        const domainSel = document.getElementById(prefix + '_data_domain');
        const summaryEl = document.getElementById(prefix + '_role_summary');
        const empHint = document.getElementById(prefix + '_emp_hint');
        const empSel = document.getElementById(prefix + '_employee_id');
        if (!selectEl) return;

        const opt = selectEl.options[selectEl.selectedIndex];
        const roleCode = opt ? (opt.getAttribute('data-role-code') || '') : '';
        const summary = opt ? (opt.getAttribute('data-summary') || '') : '';
        const defaultScope = opt ? (opt.getAttribute('data-scope-level') || 'university') : 'university';
        const defaultDomain = normalizeUiDomain(opt ? (opt.getAttribute('data-domain') || 'all') : 'all');
        const requiresEmp = opt && opt.getAttribute('data-requires-emp') === '1';

        if (modeSel) {
            Array.from(modeSel.options).forEach(o => {
                o.disabled = roleCode === 'SUPER_ADMIN' && o.value !== 'unit';
            });
            if (roleCode === 'SUPER_ADMIN') {
                modeSel.value = 'unit';
                if (scopeHidden) scopeHidden.value = 'university';
                const rootUnitId = getUsersConfig().rootUnitId || '';
                if (rootUnitId) window.selectUsersUnitById(prefix, rootUnitId, true);
            }
        }

        if (summaryEl) {
            summaryEl.textContent = summary;
            summaryEl.classList.toggle('hidden', summary === '');
        }
        if (!preserveExplicit && opt && opt.value) {
            if (modeSel) modeSel.value = defaultScope === 'self' ? 'self' : 'unit';
            if (scopeHidden) scopeHidden.value = defaultScope;
            if (domainSel) domainSel.value = defaultDomain;
            if (defaultScope === 'university') {
                const rootUnitId = getUsersConfig().rootUnitId || '';
                if (rootUnitId) window.selectUsersUnitById(prefix, rootUnitId, true);
            } else if (defaultScope === 'self') {
                window.selectUsersUnitById(prefix, '', false);
            }
        }
        window.syncScopeModeField(prefix);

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
        const modeEl = document.getElementById('edit_scope_mode');
        const scopeLevelEl = document.getElementById('edit_scope_level');
        const domainEl = document.getElementById('edit_data_domain');
        if (usernameEl) usernameEl.value = user.username || '';
        const userScopeLevel = user.scope_level || 'university';
        if (scopeLevelEl) scopeLevelEl.value = userScopeLevel;
        if (modeEl) modeEl.value = userScopeLevel === 'self' ? 'self' : 'unit';
        if (domainEl) domainEl.value = normalizeUiDomain(user.data_domain || 'all');
        window.selectUsersUnitById('edit', user.scope_unit_id || '', true);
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

        const primaryRoleId = (user.roles && user.roles.length > 0) ? user.roles[0].role_id : '';
        const editRoleSel = document.getElementById('edit_role_id');
        if (editRoleSel) {
            editRoleSel.value = primaryRoleId;
        }

        const isCoreAdmin = String(user.username || '').toLowerCase() === 'admin';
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
        if (inheritedView) {
            const denyChk = document.querySelector('#matrix-permissions-form input[name="deny_permissions[]"][data-row="' + row + '"][data-col="view"]');
            return !denyChk || !denyChk.checked;
        }
        const viewChk = document.querySelector('#matrix-permissions-form .matrix-perm-chk[data-row="' + row + '"][data-col="view"]');
        if (!viewChk) return true;
        return viewChk.checked;
    }

    function hasAnyOtherViewPermission() {
        const form = document.getElementById('matrix-permissions-form');
        if (!form) return false;
        const rows = Array.from(form.querySelectorAll('tr[data-matrix-row]'));
        return rows.some(rowEl => {
            if (rowEl.dataset.matrixScreen === 'dashboard') return false;
            if (rowEl.dataset.masterDataDisabled === '1') return false;
            const row = rowEl.getAttribute('data-matrix-row');
            const inheritedView = rowEl.querySelector('[data-matrix-inherited="1"][data-col="view"]');
            if (inheritedView) {
                const denyChk = rowEl.querySelector('input[name="deny_permissions[]"][data-col="view"]');
                return !denyChk || !denyChk.checked;
            }
            const viewChk = rowEl.querySelector('.matrix-perm-chk[data-col="view"]');
            return !!(viewChk && viewChk.checked);
        });
    }

    function isMatrixRowLocked(rowEl) {
        if (!rowEl) return false;
        return rowEl.dataset.rowLocked === '1' || rowEl.dataset.masterDataDisabled === '1';
    }

    function isMatrixChkLocked(chk) {
        if (!chk) return true;
        if (chk.dataset.matrixLocked === '1') return true;
        return isMatrixRowLocked(chk.closest('tr'));
    }

    function setCheckboxDisabledVisual(chk, isDisabled) {
        chk.disabled = isDisabled;
        chk.classList.toggle('opacity-40', isDisabled);
        chk.classList.toggle('cursor-not-allowed', isDisabled);
        chk.classList.toggle('cursor-pointer', !isDisabled);
    }

    function syncMatrixToggles() {
        const form = document.getElementById('matrix-permissions-form');
        if (!form) return;

        const allChks = Array.from(form.querySelectorAll('.matrix-perm-chk'));
        if (allChks.length === 0) return;

        const rowMap = new Map();
        const unlockedRowMap = new Map();
        allChks.forEach(c => {
            const row = c.getAttribute('data-row');
            if (!rowMap.has(row)) {
                rowMap.set(row, []);
                unlockedRowMap.set(row, []);
            }
            rowMap.get(row).push(c);
            if (!isMatrixChkLocked(c)) {
                unlockedRowMap.get(row).push(c);
            }
        });

        const hasOtherView = hasAnyOtherViewPermission();

        rowMap.forEach((rowChks, row) => {
            const rowEl = form.querySelector('tr[data-matrix-row="' + row + '"]');
            const isDashboardRow = rowEl?.dataset.matrixScreen === 'dashboard';
            const rowLocked = isMatrixRowLocked(rowEl);
            const hasView = rowHasViewPermission(row);

            rowChks.forEach(chk => {
                const locked = rowLocked || chk.dataset.matrixLocked === '1';
                if (locked) {
                    setCheckboxDisabledVisual(chk, true);
                    return;
                }

                if (chk.getAttribute('data-col') === 'view') {
                    if (isDashboardRow && !hasOtherView) {
                        chk.checked = false;
                        setCheckboxDisabledVisual(chk, true);
                        chk.title = 'يتطلب تفعيل عرض واجهة أخرى على الأقل';
                    } else {
                        setCheckboxDisabledVisual(chk, false);
                        if (chk.dataset.defaultTitle) {
                            chk.title = chk.dataset.defaultTitle;
                        }
                    }
                    return;
                }

                if (!hasView) {
                    chk.checked = false;
                    setCheckboxDisabledVisual(chk, true);
                    chk.title = 'يتطلب تفعيل صلاحية العرض أولاً';
                } else {
                    setCheckboxDisabledVisual(chk, false);
                    if (chk.dataset.defaultTitle) {
                        chk.title = chk.dataset.defaultTitle;
                    }
                }
            });
        });

        form.querySelectorAll('.matrix-row-toggle').forEach(rowToggle => {
            const row = rowToggle.getAttribute('data-row');
            const rowEl = form.querySelector('tr[data-matrix-row="' + row + '"]');
            const rowLocked = isMatrixRowLocked(rowEl) || rowToggle.dataset.matrixLocked === '1';
            const rowChks = unlockedRowMap.get(row) || [];

            if (rowLocked || rowChks.length === 0) {
                const allRowChks = rowMap.get(row) || [];
                rowToggle.checked = allRowChks.length > 0 && allRowChks.every(c => c.checked);
                rowToggle.indeterminate = !rowToggle.checked && allRowChks.some(c => c.checked);
                setCheckboxDisabledVisual(rowToggle, true);
                return;
            }

            const checkedCount = rowChks.filter(c => c.checked).length;
            rowToggle.checked = checkedCount === rowChks.length;
            rowToggle.indeterminate = checkedCount > 0 && checkedCount < rowChks.length;
            setCheckboxDisabledVisual(rowToggle, false);
        });

        form.querySelectorAll('.matrix-col-toggle').forEach(colToggle => {
            const col = colToggle.getAttribute('data-col');
            const eligibleColChks = allChks.filter(
                c => c.getAttribute('data-col') === col && !isMatrixChkLocked(c) && !c.disabled
            );

            if (eligibleColChks.length === 0) {
                colToggle.checked = false;
                colToggle.indeterminate = false;
                setCheckboxDisabledVisual(colToggle, true);
                return;
            }

            const checkedCount = eligibleColChks.filter(c => c.checked).length;
            colToggle.checked = checkedCount === eligibleColChks.length;
            colToggle.indeterminate = checkedCount > 0 && checkedCount < eligibleColChks.length;
            setCheckboxDisabledVisual(colToggle, false);
        });

        const selectAllBtn = document.getElementById('btn-matrix-select-all');
        if (selectAllBtn) {
            const unlockedVisible = allChks.filter(chk => !isMatrixChkLocked(chk) && !chk.closest('tr')?.hidden);
            const allChecked = unlockedVisible.length > 0 && unlockedVisible.every(c => c.checked);
            selectAllBtn.disabled = unlockedVisible.length === 0;
            const labelText = allChecked ? 'إلغاء تحديد الكل' : 'تحديد الكل';
            const textNodes = Array.from(selectAllBtn.childNodes).filter(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim() !== '');
            if (textNodes.length > 0) {
                textNodes[textNodes.length - 1].textContent = ' ' + labelText + ' ';
            }
        }
    }

    window.onMatrixPermChange = function () {
        syncMatrixToggles();
    };

    window.toggleMatrixRow = function (rowIdx, checked) {
        const rowEl = document.querySelector('#matrix-permissions-form tr[data-matrix-row="' + rowIdx + '"]');
        if (!rowEl || isMatrixRowLocked(rowEl)) {
            syncMatrixToggles();
            return;
        }
        if (checked && rowEl.dataset.matrixScreen === 'dashboard' && !hasAnyOtherViewPermission()) {
            syncMatrixToggles();
            return;
        }
        const rowChks = Array.from(rowEl.querySelectorAll('.matrix-perm-chk'))
            .filter(c => !isMatrixChkLocked(c));
        rowChks.forEach(c => {
            if (checked) {
                setCheckboxDisabledVisual(c, false);
                c.checked = true;
            } else {
                c.checked = false;
            }
        });
        syncMatrixToggles();
    };

    window.toggleMatrixCol = function (colKey, checked) {
        const colChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk[data-col="' + colKey + '"]'))
            .filter(c => !isMatrixChkLocked(c));
        // Apply non-dashboard views first so dashboard.view dependency evaluates accurately
        const ordered = colChks.sort((a, b) => {
            const aDash = a.closest('tr')?.dataset.matrixScreen === 'dashboard' ? 1 : 0;
            const bDash = b.closest('tr')?.dataset.matrixScreen === 'dashboard' ? 1 : 0;
            return aDash - bDash;
        });
        ordered.forEach(c => {
            const isDashView = colKey === 'view' && c.closest('tr')?.dataset.matrixScreen === 'dashboard';
            if (isDashView) {
                c.checked = !!checked && hasAnyOtherViewPermission();
            } else if (colKey === 'view' || rowHasViewPermission(c.getAttribute('data-row'))) {
                c.checked = !!checked;
            }
        });
        syncMatrixToggles();
    };

    window.toggleMatrixAll = function () {
        const allChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk'))
            .filter(chk => !isMatrixChkLocked(chk) && !chk.closest('tr')?.hidden);
        if (allChks.length === 0) return;
        const nonDashChks = allChks.filter(c => c.closest('tr')?.dataset.matrixScreen !== 'dashboard');
        const shouldCheck = !allChks.every(c => c.checked);
        nonDashChks.forEach(c => {
            if (shouldCheck) {
                setCheckboxDisabledVisual(c, false);
                c.checked = true;
            } else {
                c.checked = false;
            }
        });
        allChks.filter(c => c.closest('tr')?.dataset.matrixScreen === 'dashboard').forEach(c => {
            if (shouldCheck && hasAnyOtherViewPermission()) {
                setCheckboxDisabledVisual(c, false);
                c.checked = true;
            } else {
                c.checked = false;
            }
        });
        syncMatrixToggles();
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
            modalPortal?.querySelectorAll('#modal-create-role, #modal-edit-role, #matrix_unit_wrapper').forEach(modal => modal.remove());

            ['users-subnav-toolbar', 'panel-matrix'].forEach(id => {
                const nextEl = doc.getElementById(id);
                const currEl = document.getElementById(id);
                if (nextEl && currEl) {
                    currEl.replaceWith(nextEl);
                }
            });

            window.mountPageModalsToPortal?.();
            window.history.replaceState({}, '', url);
            window.switchUsersTab('matrix');
            initUsersMatrixUi();
        } catch (e) {
            window.location.href = url;
        }
    };

    let matrixUserSearchAbort = null;
    let matrixUserSearchIndex = -1;

    window.clearMatrixUserSearch = function () {
        const input = document.getElementById('matrix-user-search-input');
        if (!input) return;
        input.value = '';
        input.dataset.searchedQuery = '';
        document.getElementById('matrix-user-search-results')?.classList.add('hidden');
        input.focus();
    };

    window.handleMatrixUserSearchInput = function () {
        matrixUserSearchIndex = -1;
        document.getElementById('matrix-user-search-results')?.classList.add('hidden');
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
            input.dataset.searchedQuery = query;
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
        const input = document.getElementById('matrix-user-search-input');
        const resultsEl = document.getElementById('matrix-user-search-results');
        if (e.key === 'Enter') {
            e.preventDefault();
            if (!input || !resultsEl) return;
            const query = input.value.trim();
            if (input.dataset.searchedQuery !== query || resultsEl.classList.contains('hidden')) {
                fetchMatrixUserResults(input, query);
                return;
            }
            const firstResult = resultsEl.querySelector('button[data-url]');
            if (matrixUserSearchIndex >= 0) {
                resultsEl.querySelectorAll('button[data-url]')[matrixUserSearchIndex]?.click();
            } else {
                firstResult?.click();
            }
            return;
        }
        if (!resultsEl || resultsEl.classList.contains('hidden')) return;
        const buttons = resultsEl.querySelectorAll('button[data-url]');
        if (!buttons.length) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            matrixUserSearchIndex = (matrixUserSearchIndex + 1) % buttons.length;
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            matrixUserSearchIndex = (matrixUserSearchIndex - 1 + buttons.length) % buttons.length;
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
        const isPrimaryOwner = row?.dataset.isPrimaryOwner === '1' || row?.dataset.isAdmin === '1';
        const isSelf = row?.dataset.isSelf === '1';
        const isProtectedDestructive = isPrimaryOwner || isSelf;
        const isActive = row?.dataset.isActive === '1';
        const isLocked = row?.dataset.isLocked === '1';

        const editBtn = document.getElementById('user-header-edit-btn');
        const permsBtn = document.getElementById('user-header-perms-btn');
        const toggleBtn = document.getElementById('user-header-toggle-btn');
        const lockBtn = document.getElementById('user-header-lock-btn');

        setHeaderBtnState(editBtn, hasRow);
        setHeaderBtnState(permsBtn, hasRow);
        setHeaderBtnState(toggleBtn, hasRow && !isProtectedDestructive);
        setHeaderBtnState(lockBtn, hasRow && !isProtectedDestructive);

        if (toggleBtn) {
            const shouldActivate = hasRow && !isActive;
            const actionTitle = shouldActivate ? 'تفعيل الحساب المحدد' : 'تعطيل الحساب المحدد';
            const actionLabel = shouldActivate ? 'تفعيل' : 'تعطيل';
            const lbl = toggleBtn.querySelector('span');
            const ico = toggleBtn.querySelector('i');
            if (lbl) lbl.textContent = actionLabel;
            if (ico) ico.className = `fa-solid ${shouldActivate ? 'fa-check' : 'fa-ban'} text-xs md:text-sm`;
            toggleBtn.title = actionTitle;
            toggleBtn.setAttribute('aria-label', actionTitle);
            toggleBtn.classList.toggle('bg-rose-50', !shouldActivate);
            toggleBtn.classList.toggle('hover:bg-rose-100', !shouldActivate);
            toggleBtn.classList.toggle('text-rose-600', !shouldActivate);
            toggleBtn.classList.toggle('border-rose-200', !shouldActivate);
            toggleBtn.classList.toggle('bg-primary/10', shouldActivate);
            toggleBtn.classList.toggle('hover:bg-primary/15', shouldActivate);
            toggleBtn.classList.toggle('text-primary', shouldActivate);
            toggleBtn.classList.toggle('border-primary/30', shouldActivate);
        }
        if (lockBtn) {
            const actionTitle = hasRow && isLocked ? 'فك قفل الحساب المحدد' : 'قفل الحساب المحدد';
            const lbl = lockBtn.querySelector('span');
            const ico = lockBtn.querySelector('i');
            if (lbl) lbl.textContent = hasRow && isLocked ? 'فك القفل' : 'قفل';
            if (ico) ico.className = `fa-solid ${hasRow && isLocked ? 'fa-lock-open' : 'fa-lock'} text-xs md:text-sm`;
            lockBtn.title = actionTitle;
            lockBtn.setAttribute('aria-label', actionTitle);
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

        const scopeSel = document.getElementById('matrix-scope-level');
        if (scopeSel) {
            window.toggleMatrixScopeUnit(scopeSel.value, true, false);
        } else {
            syncMatrixToggles();
        }
        syncUserHeaderActions(null);
    }

    if (!window.__uasUsersBound) {
        window.__uasUsersBound = true;

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[id^="modal-"]').forEach(el => el.classList.add('hidden'));
                window.closeMatrixUnitPickerPanel?.();
            }
        });

        document.addEventListener('click', (e) => {
            const row = e.target.closest?.('[data-user-row]');
            if (row && !e.target.closest('a, button, input, form')) {
                document.querySelectorAll('[data-user-row]').forEach((el) => {
                    el.classList.remove('uas-row-selected');
                });
                row.classList.add('uas-row-selected');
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

            if (e.target.closest?.('#user-header-toggle-btn') && selectedUserRow && selectedUserRow.dataset.isPrimaryOwner !== '1' && selectedUserRow.dataset.isAdmin !== '1' && selectedUserRow.dataset.isSelf !== '1') {
                const form = document.getElementById('user-header-toggle-form');
                if (form) {
                    const isActive = selectedUserRow.dataset.isActive === '1';
                    const username = selectedUserRow.dataset.username || '';
                    form.action = selectedUserRow.dataset.toggleUrl || '';
                    form.setAttribute(
                        'data-confirm',
                        isActive
                            ? `تأكيد تعطيل حساب المستخدم [${username}]؟ سيتم إنهاء جلسته فوراً.`
                            : `تأكيد إعادة تفعيل حساب المستخدم [${username}]؟`
                    );
                    form.requestSubmit();
                }
                return;
            }

            if (e.target.closest?.('#user-header-lock-btn') && selectedUserRow && selectedUserRow.dataset.isPrimaryOwner !== '1' && selectedUserRow.dataset.isAdmin !== '1' && selectedUserRow.dataset.isSelf !== '1') {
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
            const modalPortal = document.getElementById('system-modals-portal');
            modalPortal?.querySelectorAll('#modal-create-role, #modal-edit-role, #matrix_unit_wrapper').forEach(modal => modal.remove());
            const data = await window.UasRealtime.refreshContainer('#users-workspace', targetUrl);
            if (!data) return false;

            if (overrideUrl && overrideUrl !== window.location.href && window.history?.replaceState) {
                window.history.replaceState({}, '', overrideUrl);
            }
            ws.setAttribute('data-live-url', window.location.href);
            window.mountPageModalsToPortal?.();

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

        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            const prefix = form.id === 'form-edit-user'
                ? 'edit'
                : (form.id === 'form-create-user' ? 'create' : null);
            if (!prefix) return;
            const modeSel = document.getElementById(prefix + '_scope_mode');
            const scopeHidden = document.getElementById(prefix + '_scope_level');
            const unitInput = document.getElementById(prefix + '_scope_unit_id');
            if (!modeSel || !scopeHidden) return;
            if (modeSel.value === 'unit' && unitInput?.value) {
                window.selectUsersUnitById(prefix, unitInput.value, false);
            } else if (modeSel.value === 'self') {
                scopeHidden.value = 'self';
                if (unitInput) unitInput.value = '';
            }
        }, true);

        document.addEventListener('uas:live-form:users', (e) => {
            const redirectUrl = e?.detail?.redirect_url;
            if (redirectUrl && typeof window.pjaxNavigate === 'function') {
                window.pjaxNavigate(redirectUrl, false);
                return;
            }
            refreshUsersWorkspace(redirectUrl || null);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initUsersMatrixUi, { once: true });
    } else {
        initUsersMatrixUi();
    }
})();
