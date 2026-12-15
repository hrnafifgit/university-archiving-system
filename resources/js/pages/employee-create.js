(function () {
    window.addRepeaterRow = function (containerId, templateId) {
        const container = document.getElementById(containerId);
        const tpl = document.getElementById(templateId);
        if (!container || !tpl) return;

        const nextIdx = parseInt(container.getAttribute('data-next-index') || '1', 10);
        const html = tpl.innerHTML.replace(/__INDEX__/g, String(nextIdx));
        container.setAttribute('data-next-index', String(nextIdx + 1));

        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        if (wrapper.firstElementChild) {
            container.appendChild(wrapper.firstElementChild);
        }
    };

    window.removeRepeaterRow = function (btn) {
        const row = btn.closest('.repeater-row');
        const container = row ? row.parentElement : null;
        if (!row || !container) return;

        const rows = container.querySelectorAll('.repeater-row');
        if (rows.length <= 1) {
            row.querySelectorAll('input, select, textarea').forEach(function (el) {
                if (el.type === 'checkbox' || el.type === 'radio') {
                    el.checked = false;
                } else {
                    el.value = '';
                }
            });
            return;
        }
        row.remove();
    };

    window.toggleBachelorGpaField = function (selectEl) {
        const row = selectEl?.closest('.repeater-row');
        if (!row) return;
        const gpaWrap = row.querySelector('.qual-gpa-wrap');
        const gpaInp = row.querySelector('.qual-gpa-input');
        if (!gpaWrap) return;
        const opt = selectEl.options[selectEl.selectedIndex];
        const isBachelor = Boolean(
            opt && ((opt.getAttribute('data-level-code') || '').toUpperCase() === 'BACHELOR' || (opt.text || '').includes('بكالوريوس'))
        );
        gpaWrap.classList.toggle('hidden', !isBachelor);
        if (!isBachelor && gpaInp) gpaInp.value = '';
    };

    window.syncQualRowCountry = function (selectEl) {
        const row = selectEl?.closest('.repeater-row');
        if (!row) return;
        const countryInp = row.querySelector('.qual-country-readonly');
        if (!countryInp) return;
        const opt = selectEl.options[selectEl.selectedIndex];
        countryInp.value = (opt && opt.getAttribute('data-country')) ? opt.getAttribute('data-country') : '—';
    };

    window.filterCreateDeptSelect = function () {
        const facultySel = document.getElementById('create_faculty_select');
        const deptSel = document.getElementById('create_dept_select');
        if (!facultySel || !deptSel) return;

        const selectedFaculty = facultySel.value;
        Array.from(deptSel.options).forEach(function (opt) {
            if (!opt.value) {
                opt.hidden = false;
                opt.disabled = false;
                return;
            }
            const parentId = opt.getAttribute('data-parent') || '';
            const visible = !selectedFaculty || parentId === selectedFaculty;
            opt.hidden = !visible;
            opt.disabled = !visible;
        });

        const currentOpt = deptSel.options[deptSel.selectedIndex];
        if (currentOpt && currentOpt.disabled) {
            deptSel.value = '';
        }
    };

    window.handleStaffTypeChange = function (type) {
        document.querySelectorAll('[data-type-card]').forEach(function (card) {
            const active = card.getAttribute('data-type-card') === type;
            card.classList.toggle('bg-white', active);
            card.classList.toggle('text-primary', active);
            card.classList.toggle('border-primary/40', active);
            card.classList.toggle('shadow-2xs', active);
            card.classList.toggle('text-slate-600', !active);
            card.classList.toggle('border-transparent', !active);
            card.classList.toggle('hover:text-slate-900', !active);
        });

        const showEmpNum = (type !== 'hourly');
        const empNumWrap = document.getElementById('employee-number-field-wrapper');
        const empNumInput = document.getElementById('employee_number_input');
        if (empNumWrap) empNumWrap.classList.toggle('hidden', !showEmpNum);
        if (empNumInput) {
            empNumInput.disabled = !showEmpNum;
            if (!showEmpNum) empNumInput.value = '';
        }

        const activePanels = {
            academic: ['academic'],
            administrative: ['administrative'],
            dual: ['academic'],
            hourly: ['hourly'],
        }[type] || ['academic'];

        document.querySelectorAll('.subtype-panel').forEach(function (panel) {
            const panelKey = panel.getAttribute('data-staff-panel');
            const isActive = activePanels.includes(panelKey);
            panel.classList.toggle('hidden', !isActive);
            panel.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                ctrl.disabled = !isActive;
            });
        });

        if (typeof window.validateFormBusinessRules === 'function') {
            window.validateFormBusinessRules();
        }
    };

    window.validateFormBusinessRules = function () {
        const errors = [];
        const dobInput = document.getElementById('date_of_birth');
        const dobVal = dobInput ? dobInput.value : '';

        // 1. فحص التواريخ مقابل تاريخ الميلاد
        if (dobVal) {
            const dob = new Date(dobVal);
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            if (dob >= today) {
                errors.push('تاريخ الميلاد لا يمكن أن يكون في المستقبل أو مساوياً لليوم.');
                dobInput.classList.add('border-rose-500');
            } else {
                dobInput.classList.remove('border-rose-500');
            }

            const dateFields = [
                { id: 'first_appointment_date', label: 'تاريخ التعيين الأول' },
                { id: 'start_date', label: 'تاريخ المباشرة / التعيين' },
                { id: 'academic_appointment_date', label: 'تاريخ التعيين الأكاديمي' },
                { id: 'admin_appointment_date', label: 'تاريخ التعيين الإداري' },
                { id: 'contract_start_date', label: 'تاريخ بدء العقد' },
            ];

            dateFields.forEach(function (f) {
                const el = document.getElementById(f.id);
                if (el && el.value && !el.disabled) {
                    const dt = new Date(el.value);
                    if (dt <= dob) {
                        errors.push(f.label + ' (' + el.value + ') لا يمكن أن يسبق أو يساوي تاريخ الميلاد (' + dobVal + ').');
                        el.classList.add('border-rose-500');
                    } else {
                        const ageYears = (dt - dob) / (1000 * 60 * 60 * 24 * 365.25);
                        if (ageYears < 18) {
                            errors.push('العمر عند ' + f.label + ' غير منطقي (أقل من 18 عاماً)؛ يرجى مراجعة التواريخ.');
                            el.classList.add('border-rose-500');
                        } else {
                            el.classList.remove('border-rose-500');
                        }
                    }
                }
            });

            // تواريخ التخرج للمؤهلات مقابل تاريخ الميلاد
            document.querySelectorAll('.qual-grad-date').forEach(function (el) {
                if (el.value) {
                    const dt = new Date(el.value);
                    if (dt <= dob) {
                        errors.push('تاريخ التخرج لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                        el.classList.add('border-rose-500');
                    } else {
                        const ageAtGrad = (dt - dob) / (1000 * 60 * 60 * 24 * 365.25);
                        if (ageAtGrad < 16) {
                            errors.push('العمر عند التخرج غير منطقي (أقل من 16 عاماً).');
                            el.classList.add('border-rose-500');
                        } else {
                            el.classList.remove('border-rose-500');
                        }
                    }
                }
            });
        }

        // 2. فحص تواريخ البداية والنهاية (يجب أن يكون تاريخ الانتهاء بعد تاريخ البدء)
        document.querySelectorAll('#rank-histories-list .repeater-row').forEach(function (row) {
            const startEl = row.querySelector('.rank-start-date');
            const endEl = row.querySelector('.rank-end-date');
            if (startEl && endEl && startEl.value && endEl.value && !startEl.disabled) {
                if (new Date(endEl.value) < new Date(startEl.value)) {
                    errors.push('تاريخ انتهاء الرتبة العلمية لا يمكن أن يكون قبل تاريخ الحصول عليها.');
                    endEl.classList.add('border-rose-500');
                } else {
                    endEl.classList.remove('border-rose-500');
                }
            }
        });

        document.querySelectorAll('#grade-histories-list .repeater-row').forEach(function (row) {
            const startEl = row.querySelector('.grade-start-date');
            const endEl = row.querySelector('.grade-end-date');
            if (startEl && endEl && startEl.value && endEl.value && !startEl.disabled) {
                if (new Date(endEl.value) < new Date(startEl.value)) {
                    errors.push('تاريخ انتهاء الدرجة الوظيفية لا يمكن أن يكون قبل تاريخ استحقاقها.');
                    endEl.classList.add('border-rose-500');
                } else {
                    endEl.classList.remove('border-rose-500');
                }
            }
        });

        const cStartEl = document.getElementById('contract_start_date');
        const cEndEl = document.getElementById('contract_end_date');
        if (cStartEl && cEndEl && cStartEl.value && cEndEl.value && !cStartEl.disabled) {
            if (new Date(cEndEl.value) < new Date(cStartEl.value)) {
                errors.push('تاريخ انتهاء العقد لا يمكن أن يكون قبل تاريخ بدء العقد.');
                cEndEl.classList.add('border-rose-500');
            } else {
                cEndEl.classList.remove('border-rose-500');
            }
        }

        // 3. فحص التوافق بين الرتبة العلمية والمؤهل العلمي (منع إدخال دكتور كمعيد أو بكالوريوس كأستاذ)
        const staffTypeRadio = document.querySelector('input[name="staff_type"]:checked');
        const staffType = staffTypeRadio ? staffTypeRadio.value : 'academic';

        if (staffType === 'academic' || staffType === 'dual') {
            let qualCode = '';
            let qualOrder = 0;
            let qualName = '';

            const appQualSel = document.getElementById('appointment_qual_level_id');
            if (appQualSel && appQualSel.selectedIndex > 0) {
                const opt = appQualSel.options[appQualSel.selectedIndex];
                qualCode = (opt.getAttribute('data-level-code') || '').toUpperCase();
                qualOrder = parseInt(opt.getAttribute('data-level-order') || '0', 10);
                qualName = opt.text.trim();
            }

            document.querySelectorAll('#qualifications-list .repeater-row').forEach(function (row) {
                const qSel = row.querySelector('.qual-level-select');
                if (qSel && qSel.selectedIndex > 0) {
                    const opt = qSel.options[qSel.selectedIndex];
                    const oOrder = parseInt(opt.getAttribute('data-level-order') || '0', 10);
                    if (oOrder > qualOrder) {
                        qualCode = (opt.getAttribute('data-level-code') || '').toUpperCase();
                        qualOrder = oOrder;
                        qualName = opt.text.trim();
                    }
                }
            });

            let rankCode = '';
            let rankName = '';
            document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (rSel) {
                if (!rankCode && rSel.selectedIndex > 0) {
                    const opt = rSel.options[rSel.selectedIndex];
                    rankCode = (opt.getAttribute('data-rank-code') || '').toUpperCase();
                    rankName = opt.text.trim();
                }
            });

            let compatError = null;
            if (qualOrder > 0 && qualOrder < 6) {
                compatError = 'لا يمكن تسجيل كادر في المسار الأكاديمي بمؤهل أقل من البكالوريوس (المؤهل الحالي: ' + qualName + ').';
            } else if (qualCode && rankCode) {
                const isDoctorate = ['DOCTORATE', 'PROF_DOCTORATE', 'BOARD', 'PHD'].includes(qualCode) || qualOrder >= 9;
                const isMaster = qualCode === 'MASTER' || qualOrder === 8;
                const isBachelor = qualCode === 'BACHELOR' || qualOrder === 6;

                if (isDoctorate) {
                    if (rankCode === 'TEACHING_ASST') {
                        compatError = 'تضارب غير منطقي: لا يمكن تعيين حامل مؤهل (' + qualName + ') برتبة (معيد)؛ رتبة معيد مخصصة لحملة البكالوريوس، والرتبة المستحقة لحملة الدكتوراه هي (أستاذ مساعد) فما فوق.';
                    } else if (rankCode === 'LECTURER') {
                        compatError = 'تضارب في المؤهل والرتبة: حامل مؤهل (' + qualName + ') يستحق رتبة (أستاذ مساعد) فما فوق وليس (مدرس).';
                    }
                } else if (isBachelor) {
                    if (['PROF', 'ASSOC_PROF', 'ASST_PROF'].includes(rankCode)) {
                        compatError = 'تضارب في المؤهل والرتبة: لا يمكن منح رتبة (' + rankName + ') لحامل مؤهل البكالوريوس؛ هذه الرتب تشترط الحصول على درجة الدكتوراه والتدرج العلمي.';
                    } else if (rankCode === 'LECTURER') {
                        compatError = 'تضارب في المؤهل والرتبة: رتبة (مدرس) تشترط الحصول على درجة الماجستير على الأقل.';
                    }
                } else if (isMaster) {
                    if (['PROF', 'ASSOC_PROF', 'ASST_PROF'].includes(rankCode)) {
                        compatError = 'تضارب في المؤهل والرتبة: لا يمكن منح رتبة (' + rankName + ') لحامل مؤهل الماجستير؛ رتب أعضاء هيئة التدريس تشترط الحصول على درجة الدكتوراه.';
                    }
                }
            }

            if (compatError) {
                errors.push(compatError);
                if (appQualSel) appQualSel.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
                document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (el) {
                    el.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
                });
            } else {
                if (appQualSel) appQualSel.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (el) {
                    el.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                });
            }
        }

        const alertBox = document.getElementById('global-validation-alert');
        const listEl = document.getElementById('global-validation-errors-list');

        if (alertBox && listEl) {
            listEl.textContent = '';
            if (errors.length > 0) {
                errors.forEach(function (errMsg) {
                    const li = document.createElement('li');
                    li.textContent = errMsg;
                    listEl.appendChild(li);
                });
                alertBox.classList.remove('hidden');
            } else {
                alertBox.classList.add('hidden');
            }
        }

        syncCreateTabErrorIndicators();

        return errors;
    };

    function syncCreateTabErrorIndicators() {
        document.querySelectorAll('#create-step-tabs [data-step-tab]').forEach(function (btn) {
            const key = btn.getAttribute('data-step-tab');
            const pane = document.querySelector('[data-step-pane="' + key + '"]');
            const hasErr = Boolean(pane && pane.querySelector('.border-rose-500'));
            const isActive = (key === window.__activeCreateTabKey);
            btn.classList.toggle('ring-1', hasErr && !isActive);
            btn.classList.toggle('ring-rose-400', hasErr && !isActive);
            btn.classList.toggle('text-rose-700', hasErr && !isActive);
        });
    }

    window.__activeCreateTabKey = 'personal';

    function getVisibleCreateTabKeys() {
        return Array.from(document.querySelectorAll('#create-step-tabs [data-step-tab]'))
            .filter(function (btn) { return !btn.classList.contains('hidden'); })
            .map(function (btn) { return btn.getAttribute('data-step-tab'); });
    }

    window.updateCreateStepControls = function () {
        const keys = getVisibleCreateTabKeys();
        const idx = Math.max(0, keys.indexOf(window.__activeCreateTabKey));
        const prevBtn = document.getElementById('btn-step-prev');
        const nextBtn = document.getElementById('btn-step-next');
        const submitBtn = document.getElementById('btn-step-submit');
        const progressEl = document.getElementById('create-step-progress');

        if (prevBtn) prevBtn.disabled = (idx <= 0);
        if (nextBtn) nextBtn.classList.toggle('hidden', idx >= keys.length - 1);
        if (submitBtn) submitBtn.classList.toggle('hidden', idx < keys.length - 1);
        if (progressEl && keys.length > 0) {
            progressEl.textContent = 'الخطوة ' + (idx + 1) + ' من ' + keys.length;
        }
        syncCreateTabErrorIndicators();
    };

    window.switchCreateTab = function (tabKey) {
        const keys = getVisibleCreateTabKeys();
        if (!keys.includes(tabKey)) {
            tabKey = keys[0] || 'personal';
        }
        window.__activeCreateTabKey = tabKey;

        document.querySelectorAll('#create-step-tabs [data-step-tab]').forEach(function (btn) {
            const active = btn.getAttribute('data-step-tab') === tabKey;
            btn.classList.toggle('bg-primary', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('shadow-2xs', active);
            btn.classList.toggle('bg-slate-100/80', !active);
            btn.classList.toggle('text-slate-600', !active);
            btn.classList.toggle('hover:bg-slate-200/70', !active);
        });

        document.querySelectorAll('[data-step-pane]').forEach(function (pane) {
            pane.classList.toggle('hidden', pane.getAttribute('data-step-pane') !== tabKey);
        });

        const scrollBody = document.getElementById('create-form-scroll-body');
        if (scrollBody) scrollBody.scrollTop = 0;
        const mainContainer = document.getElementById('system-main-container');
        if (mainContainer) mainContainer.scrollTop = 0;

        window.updateCreateStepControls();
    };

    window.nextCreateTab = function () {
        const currentPane = document.querySelector('[data-step-pane="' + window.__activeCreateTabKey + '"]');
        if (currentPane) {
            const invalidCtrl = Array.from(currentPane.querySelectorAll('input:not(:disabled), select:not(:disabled), textarea:not(:disabled)'))
                .find(function (ctrl) { return !ctrl.checkValidity(); });
            if (invalidCtrl) {
                invalidCtrl.reportValidity();
                return;
            }
        }
        const keys = getVisibleCreateTabKeys();
        const idx = keys.indexOf(window.__activeCreateTabKey);
        if (idx >= 0 && idx < keys.length - 1) {
            window.switchCreateTab(keys[idx + 1]);
        }
    };

    window.prevCreateTab = function () {
        const keys = getVisibleCreateTabKeys();
        const idx = keys.indexOf(window.__activeCreateTabKey);
        if (idx > 0) {
            window.switchCreateTab(keys[idx - 1]);
        }
    };

    function scrollToFirstInvalidField() {
        const firstInvalid = document.querySelector('.border-rose-500:not(#main-staff-form):not(#global-validation-alert)');
        if (firstInvalid) {
            const pane = firstInvalid.closest('[data-step-pane]');
            if (pane) {
                window.switchCreateTab(pane.getAttribute('data-step-pane'));
            }
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            try { firstInvalid.focus(); } catch (_) {}
            return true;
        }
        const alertBox = document.getElementById('global-validation-alert');
        if (alertBox && !alertBox.classList.contains('hidden')) {
            alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return false;
    }

    function initCreateEmployeePage() {
        const mainForm = document.getElementById('main-staff-form');
        if (!mainForm || mainForm.dataset.uasInit === '1') return;
        mainForm.dataset.uasInit = '1';

        window.switchCreateTab('personal');
        const checked = document.querySelector('input[name="staff_type"]:checked');
        window.handleStaffTypeChange(checked ? checked.value : 'academic');

        const facultySel = document.getElementById('create_faculty_select');
        const deptSel = document.getElementById('create_dept_select');
        if (facultySel && deptSel && deptSel.value) {
            const currentOpt = deptSel.options[deptSel.selectedIndex];
            const parentId = currentOpt ? currentOpt.getAttribute('data-parent') : '';
            if (parentId) {
                facultySel.value = parentId;
                window.filterCreateDeptSelect();
            }
        }

        const watchIds = [
            'date_of_birth',
            'first_appointment_date',
            'start_date',
            'academic_appointment_date',
            'admin_appointment_date',
            'contract_start_date',
            'contract_end_date',
            'appointment_qual_level_id'
        ];
        watchIds.forEach(function (id) {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('change', window.validateFormBusinessRules);
                el.addEventListener('input', window.validateFormBusinessRules);
            }
        });

        if (mainForm) {
            mainForm.addEventListener('invalid', function (e) {
                const pane = e.target.closest('[data-step-pane]');
                if (pane && pane.classList.contains('hidden')) {
                    window.switchCreateTab(pane.getAttribute('data-step-pane'));
                }
            }, true);

            mainForm.addEventListener('submit', function (e) {
                const errors = window.validateFormBusinessRules();
                if (errors.length > 0) {
                    e.preventDefault();
                    scrollToFirstInvalidField();
                    return false;
                }
            });
        }

        if (document.getElementById('main-staff-form')?.dataset?.hasValidationErrors === '1') {
            setTimeout(() => scrollToFirstInvalidField(), 150);
        }

        document.querySelectorAll('#qualifications-list .qual-level-select').forEach(window.toggleBachelorGpaField);
        document.querySelectorAll('#qualifications-list .qual-univ-select').forEach(window.syncQualRowCountry);
    }

    if (!window.__uasEmpCreateBound) {
        window.__uasEmpCreateBound = true;
        document.addEventListener('uas:page-load', initCreateEmployeePage);
        document.addEventListener('uas:rt:reference-data', () => {
            if (!document.getElementById('main-staff-form')) return;
            window.showUasToast?.('تم تحديث البيانات المرجعية في النظام بواسطة مستخدم آخر.', 'info', 3000);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCreateEmployeePage, { once: true });
    } else {
        initCreateEmployeePage();
    }
})();
