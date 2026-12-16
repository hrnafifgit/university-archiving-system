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
        if (typeof window.validateFormBusinessRules === 'function') {
            window.validateFormBusinessRules({ checkRequired: false });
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
            if (typeof window.validateFormBusinessRules === 'function') {
                window.validateFormBusinessRules({ checkRequired: false });
            }
            return;
        }
        row.remove();
        if (typeof window.validateFormBusinessRules === 'function') {
            window.validateFormBusinessRules({ checkRequired: false });
        }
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

        const isHourly = (type === 'hourly');
        const showEmpNum = !isHourly;
        const empNumWrap = document.getElementById('employee-number-field-wrapper');
        const empNumInput = document.getElementById('employee_number_input');
        if (empNumWrap) empNumWrap.classList.toggle('hidden', !showEmpNum);
        if (empNumInput) {
            empNumInput.disabled = !showEmpNum;
            empNumInput.required = showEmpNum;
            if (!showEmpNum) {
                empNumInput.value = '';
                empNumInput.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                delete empNumInput.dataset.clientInvalid;
            }
        }

        const empRecWrap = document.getElementById('employment-record-fields-wrap');
        const hourlyNotice = document.getElementById('hourly-no-employment-record-notice');
        if (empRecWrap) {
            empRecWrap.classList.toggle('hidden', isHourly);
            empRecWrap.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                ctrl.disabled = isHourly;
                if (isHourly) {
                    ctrl.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                    delete ctrl.dataset.clientInvalid;
                    const errEl = ctrl.parentElement?.querySelector('[data-live-client-error]');
                    if (errEl) errEl.remove();
                }
            });
        }
        if (hourlyNotice) {
            hourlyNotice.classList.toggle('hidden', !isHourly);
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
                if (!isActive) {
                    ctrl.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                    delete ctrl.dataset.clientInvalid;
                }
            });
        });

        const contractEndEl = document.getElementById('contract_end_date');
        if (contractEndEl) {
            contractEndEl.required = isHourly;
        }

        if (typeof window.validateFormBusinessRules === 'function') {
            window.validateFormBusinessRules({ checkRequired: false });
        }
    };

    function getCurrentStaffType() {
        const staffTypeRadio = document.querySelector('input[name="staff_type"]:checked');
        return staffTypeRadio ? staffTypeRadio.value : 'academic';
    }

    function getMinLegalAge() {
        const staffType = getCurrentStaffType();
        if (staffType === 'academic' || staffType === 'dual') {
            return 20;
        }
        if (staffType === 'hourly') {
            const jobClassEl = document.getElementById('job_classification');
            const jobClassVal = (jobClassEl?.value || '').trim();
            return (jobClassVal === 'academic' || jobClassVal === 'أكاديمي') ? 20 : 18;
        }
        return 18;
    }

    function parseStrictDateInput(el, minYear) {
        if (!el || el.disabled) return { state: 'empty' };
        if (el.validity && el.validity.badInput) {
            return { state: 'malformed' };
        }
        const raw = (el.value || '').trim();
        if (!raw) return { state: 'empty' };

        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(raw);
        if (!match) {
            return { state: 'malformed', value: raw };
        }
        const y = parseInt(match[1], 10);
        const m = parseInt(match[2], 10);
        const d = parseInt(match[3], 10);
        if (y < minYear || y > 2100 || m < 1 || m > 12 || d < 1 || d > 31) {
            return { state: 'malformed', value: raw };
        }
        const dt = new Date(Date.UTC(y, m - 1, d));
        if (dt.getUTCFullYear() !== y || dt.getUTCMonth() !== (m - 1) || dt.getUTCDate() !== d) {
            return { state: 'malformed', value: raw };
        }
        return { state: 'valid', value: raw, date: dt, year: y, month: m, day: d };
    }

    function exactAgeYears(dobDate, targetDate) {
        let years = targetDate.getUTCFullYear() - dobDate.getUTCFullYear();
        const mDiff = targetDate.getUTCMonth() - dobDate.getUTCMonth();
        if (mDiff < 0 || (mDiff === 0 && targetDate.getUTCDate() < dobDate.getUTCDate())) {
            years -= 1;
        }
        return years;
    }

    function clearClientValidationMarkers() {
        document.querySelectorAll('#main-staff-form [data-live-client-error]').forEach(function (el) {
            el.remove();
        });
        document.querySelectorAll('#main-staff-form [data-client-invalid="1"]').forEach(function (el) {
            el.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
            delete el.dataset.clientInvalid;
        });
    }

    function markFieldError(fieldErrors, tabKey, el, message) {
        fieldErrors.push({ tab: tabKey, el: el || null, msg: message });
        if (!el) return;
        el.dataset.clientInvalid = '1';
        el.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');

        const parent = el.parentElement;
        if (parent && !parent.querySelector('[data-live-client-error]')) {
            const p = document.createElement('p');
            p.dataset.liveClientError = '1';
            p.className = 'mt-1 text-2xs font-bold text-rose-600 leading-tight';
            p.textContent = message;
            parent.appendChild(p);
        }
    }

    function collectCreateValidationIssues(options) {
        const checkRequired = Boolean(options && options.checkRequired);
        const tabFilter = (options && Array.isArray(options.tabs)) ? options.tabs : null;

        clearClientValidationMarkers();

        const fieldErrors = [];
        const staffType = getCurrentStaffType();
        const minLegalAge = getMinLegalAge();

        const now = new Date();
        const todayUtc = new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()));

        const includesTab = function (tabKey) {
            return !tabFilter || tabFilter.includes(tabKey);
        };

        // 0. التحقق من الحقول الإلزامية داخل التبويبات المطلوبة
        if (checkRequired) {
            const panes = document.querySelectorAll('#main-staff-form [data-step-pane]');
            panes.forEach(function (pane) {
                const paneKey = pane.getAttribute('data-step-pane');
                if (!includesTab(paneKey)) return;

                pane.querySelectorAll('input:not(:disabled), select:not(:disabled), textarea:not(:disabled)').forEach(function (ctrl) {
                    if (ctrl.type === 'hidden') return;
                    if (ctrl.id === 'employee_number_input' && staffType !== 'hourly' && ctrl.value.trim() === '') {
                        markFieldError(fieldErrors, paneKey, ctrl, 'الرقم الوظيفي إلزامي للكوادر الدائمة.');
                        return;
                    }
                    if (!ctrl.checkValidity() && !(ctrl.validity && ctrl.validity.badInput)) {
                        markFieldError(fieldErrors, paneKey, ctrl, ctrl.validationMessage || 'يرجى استكمال هذا الحقل المطلوب.');
                    }
                });
            });
        }

        // 1. فحص تاريخ الميلاد والتواريخ التعاقدية/التعيينية
        const dobInput = document.getElementById('date_of_birth');
        const dobParsed = parseStrictDateInput(dobInput, 1925);

        if (includesTab('personal')) {
            if (dobParsed.state === 'malformed') {
                markFieldError(fieldErrors, 'personal', dobInput, 'تاريخ الميلاد مكتوب بشكل غير صحيح أو ناقص (يجب أن يكون سنة من 1925 فصاعداً وبصيغة كاملة).');
            } else if (dobParsed.state === 'valid') {
                if (dobParsed.date >= todayUtc) {
                    markFieldError(fieldErrors, 'personal', dobInput, 'تاريخ الميلاد لا يمكن أن يكون في المستقبل أو مساوياً لليوم.');
                } else if (exactAgeYears(dobParsed.date, todayUtc) < minLegalAge) {
                    markFieldError(fieldErrors, 'personal', dobInput, 'العمر الحالي للكادر أقل من الحد الأدنى المسموح (' + minLegalAge + ' سنة لهذا النوع).');
                }
            }
        }

        const dobValidDate = (dobParsed.state === 'valid' && dobParsed.date < todayUtc) ? dobParsed.date : null;

        const appointmentDates = [
            { id: 'first_appointment_date', label: 'تاريخ التعيين الأول', tab: 'personal', checkAge: true },
            { id: 'unit_start_date', label: 'تاريخ التسكين بالوحدة', tab: 'employment', checkAge: false },
            { id: 'start_date', label: 'تاريخ المباشرة / التعيين', tab: 'employment', checkAge: true },
            { id: 'academic_appointment_date', label: 'تاريخ التعيين الأكاديمي', tab: 'specialty', checkAge: true },
            { id: 'admin_appointment_date', label: 'تاريخ التعيين الإداري', tab: 'specialty', checkAge: true },
            { id: 'first_contract_date', label: 'تاريخ التعاقد الأول', tab: 'specialty', checkAge: true },
            { id: 'contract_start_date', label: 'تاريخ بدء العقد', tab: 'specialty', checkAge: true },
            { id: 'contract_end_date', label: 'تاريخ انتهاء العقد', tab: 'specialty', checkAge: false },
        ];

        appointmentDates.forEach(function (f) {
            if (!includesTab(f.tab)) return;
            const el = document.getElementById(f.id);
            const parsed = parseStrictDateInput(el, 1950);
            if (parsed.state === 'malformed') {
                markFieldError(fieldErrors, f.tab, el, f.label + ' غير صحيح أو ناقص (يجب أن يبدأ من سنة 1950 فصاعداً).');
                return;
            }
            if (parsed.state !== 'valid' || !dobValidDate) return;

            if (parsed.date <= dobValidDate) {
                markFieldError(fieldErrors, f.tab, el, f.label + ' (' + parsed.value + ') لا يمكن أن يسبق أو يساوي تاريخ الميلاد (' + dobParsed.value + ').');
            } else if (f.checkAge && exactAgeYears(dobValidDate, parsed.date) < minLegalAge) {
                markFieldError(fieldErrors, f.tab, el, 'العمر عند ' + f.label + ' أقل من الحد القانوني المسموح (' + minLegalAge + ' سنة).');
            }
        });

        // 2. فحص تواريخ المسار التخصصي (الرتب، الدرجات، العقود)
        if (includesTab('specialty')) {
            let openRankCount = 0;
            const rankPanel = document.getElementById('panel-academic');
            if (rankPanel && !rankPanel.classList.contains('hidden')) {
                document.querySelectorAll('#rank-histories-list .repeater-row').forEach(function (row) {
                    const rankSel = row.querySelector('.rank-select');
                    const startEl = row.querySelector('.rank-start-date');
                    const endEl = row.querySelector('.rank-end-date');

                    const startParsed = parseStrictDateInput(startEl, 1950);
                    const endParsed = parseStrictDateInput(endEl, 1950);

                    if (startParsed.state === 'malformed') {
                        markFieldError(fieldErrors, 'specialty', startEl, 'تاريخ الحصول على الرتبة العلمية مكتوب بشكل غير صحيح أو ناقص.');
                    } else if (startParsed.state === 'valid' && dobValidDate) {
                        if (startParsed.date <= dobValidDate) {
                            markFieldError(fieldErrors, 'specialty', startEl, 'تاريخ الحصول على الرتبة العلمية لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                        } else if (exactAgeYears(dobValidDate, startParsed.date) < minLegalAge) {
                            markFieldError(fieldErrors, 'specialty', startEl, 'العمر عند الحصول على الرتبة العلمية أقل من الحد الأدنى (' + minLegalAge + ' سنة).');
                        }
                    }

                    if (endParsed.state === 'malformed') {
                        markFieldError(fieldErrors, 'specialty', endEl, 'تاريخ انتهاء الرتبة العلمية مكتوب بشكل غير صحيح أو ناقص.');
                    } else if (startParsed.state === 'valid' && endParsed.state === 'valid' && endParsed.date < startParsed.date) {
                        markFieldError(fieldErrors, 'specialty', endEl, 'تاريخ انتهاء الرتبة العلمية لا يمكن أن يكون قبل تاريخ الحصول عليها.');
                    }

                    const hasRankData = Boolean((rankSel && rankSel.value) || startParsed.state === 'valid');
                    if (hasRankData && endParsed.state === 'empty') {
                        openRankCount += 1;
                        if (openRankCount > 1) {
                            markFieldError(fieldErrors, 'specialty', endEl || rankSel, 'لا يمكن ترك أكثر من رتبة علمية واحدة بدون تاريخ انتهاء (رتبة حالية واحدة فقط).');
                        }
                    }
                });
            }

            let openGradeCount = 0;
            const adminPanel = document.getElementById('panel-administrative');
            if (adminPanel && !adminPanel.classList.contains('hidden')) {
                document.querySelectorAll('#grade-histories-list .repeater-row').forEach(function (row) {
                    const gradeSel = row.querySelector('select[name*="[job_grade_id]"]');
                    const startEl = row.querySelector('.grade-start-date');
                    const endEl = row.querySelector('.grade-end-date');

                    const startParsed = parseStrictDateInput(startEl, 1950);
                    const endParsed = parseStrictDateInput(endEl, 1950);

                    if (startParsed.state === 'malformed') {
                        markFieldError(fieldErrors, 'specialty', startEl, 'تاريخ استحقاق الدرجة الوظيفية مكتوب بشكل غير صحيح أو ناقص.');
                    } else if (startParsed.state === 'valid' && dobValidDate) {
                        if (startParsed.date <= dobValidDate) {
                            markFieldError(fieldErrors, 'specialty', startEl, 'تاريخ استحقاق الدرجة الوظيفية لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                        } else if (exactAgeYears(dobValidDate, startParsed.date) < minLegalAge) {
                            markFieldError(fieldErrors, 'specialty', startEl, 'العمر عند استحقاق الدرجة الوظيفية أقل من الحد الأدنى (' + minLegalAge + ' سنة).');
                        }
                    }

                    if (endParsed.state === 'malformed') {
                        markFieldError(fieldErrors, 'specialty', endEl, 'تاريخ انتهاء الدرجة الوظيفية مكتوب بشكل غير صحيح أو ناقص.');
                    } else if (startParsed.state === 'valid' && endParsed.state === 'valid' && endParsed.date < startParsed.date) {
                        markFieldError(fieldErrors, 'specialty', endEl, 'تاريخ انتهاء الدرجة الوظيفية لا يمكن أن يكون قبل تاريخ استحقاقها.');
                    }

                    const hasGradeData = Boolean((gradeSel && gradeSel.value) || startParsed.state === 'valid');
                    if (hasGradeData && endParsed.state === 'empty') {
                        openGradeCount += 1;
                        if (openGradeCount > 1) {
                            markFieldError(fieldErrors, 'specialty', endEl || gradeSel, 'لا يمكن ترك أكثر من درجة وظيفية واحدة بدون تاريخ انتهاء (درجة حالية واحدة فقط).');
                        }
                    }
                });
            }

            const hourlyPanel = document.getElementById('panel-hourly');
            if (hourlyPanel && !hourlyPanel.classList.contains('hidden')) {
                const cStartParsed = parseStrictDateInput(document.getElementById('contract_start_date'), 1950);
                const cEndEl = document.getElementById('contract_end_date');
                const cEndParsed = parseStrictDateInput(cEndEl, 1950);
                if (cStartParsed.state === 'valid' && cEndParsed.state === 'valid' && cEndParsed.date < cStartParsed.date) {
                    markFieldError(fieldErrors, 'specialty', cEndEl, 'تاريخ انتهاء العقد لا يمكن أن يكون قبل تاريخ بدء العقد.');
                }
            }
        }

        // 3. تواريخ التخرج للمؤهلات
        if (includesTab('qualifications')) {
            document.querySelectorAll('#qualifications-list .repeater-row').forEach(function (row) {
                const gradEl = row.querySelector('.qual-grad-date');
                const levelSel = row.querySelector('.qual-level-select');
                const parsed = parseStrictDateInput(gradEl, 1950);
                if (parsed.state === 'malformed') {
                    markFieldError(fieldErrors, 'qualifications', gradEl, 'تاريخ التخرج مكتوب بشكل غير صحيح أو ناقص (يجب أن يبدأ من سنة 1950 فصاعداً).');
                    return;
                }
                if (parsed.state !== 'valid' || !dobValidDate) return;

                if (parsed.date <= dobValidDate) {
                    markFieldError(fieldErrors, 'qualifications', gradEl, 'تاريخ التخرج لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                } else {
                    const opt = (levelSel && levelSel.selectedIndex > 0) ? levelSel.options[levelSel.selectedIndex] : null;
                    const minGradAge = opt ? parseInt(opt.getAttribute('data-min-grad-age') || '16', 10) : 16;
                    const ageAtGrad = exactAgeYears(dobValidDate, parsed.date);
                    if (ageAtGrad < minGradAge) {
                        markFieldError(fieldErrors, 'qualifications', gradEl, 'العمر عند التخرج (' + ageAtGrad + ' سنة) أقل من الحد الأدنى المنطقي لهذا المؤهل (' + minGradAge + ' سنة).');
                    }
                }
            });
        }

        // 4. فحص التوافق بين الرتبة العلمية والمؤهل العلمي للأكاديمي
        if ((staffType === 'academic' || staffType === 'dual') && (includesTab('specialty') || includesTab('qualifications'))) {
            let qualCode = '';
            let qualOrder = 0;
            let qualName = '';
            let qualSourceTab = 'personal';
            let qualHighlightEl = document.getElementById('appointment_qual_level_id');

            const appQualSel = document.getElementById('appointment_qual_level_id');
            if (appQualSel && appQualSel.selectedIndex > 0) {
                const opt = appQualSel.options[appQualSel.selectedIndex];
                qualCode = (opt.getAttribute('data-level-code') || '').toUpperCase();
                qualOrder = parseInt(opt.getAttribute('data-level-order') || '0', 10);
                qualName = opt.text.trim();
            }

            if (includesTab('qualifications')) {
                document.querySelectorAll('#qualifications-list .repeater-row').forEach(function (row) {
                    const qSel = row.querySelector('.qual-level-select');
                    if (qSel && qSel.selectedIndex > 0) {
                        const opt = qSel.options[qSel.selectedIndex];
                        const oOrder = parseInt(opt.getAttribute('data-level-order') || '0', 10);
                        if (oOrder > qualOrder) {
                            qualCode = (opt.getAttribute('data-level-code') || '').toUpperCase();
                            qualOrder = oOrder;
                            qualName = opt.text.trim();
                            qualSourceTab = 'qualifications';
                            qualHighlightEl = qSel;
                        }
                    }
                });
            }

            let rankCode = '';
            let rankName = '';
            let firstRankEl = null;
            document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (rSel) {
                if (!rankCode && rSel.selectedIndex > 0) {
                    const opt = rSel.options[rSel.selectedIndex];
                    rankCode = (opt.getAttribute('data-rank-code') || '').toUpperCase();
                    rankName = opt.text.trim();
                    firstRankEl = rSel;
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
                const errTab = firstRankEl ? (includesTab('specialty') ? 'specialty' : qualSourceTab) : qualSourceTab;
                const targetEl = firstRankEl || qualHighlightEl;
                markFieldError(fieldErrors, errTab, targetEl, compatError);
            }
        }

        renderGlobalValidationAlert(fieldErrors);
        syncCreateTabErrorIndicators();

        return fieldErrors;
    }

    function renderGlobalValidationAlert(fieldErrors) {
        const alertBox = document.getElementById('global-validation-alert');
        const listEl = document.getElementById('global-validation-errors-list');

        if (!alertBox || !listEl) return;

        listEl.textContent = '';
        if (fieldErrors.length > 0) {
            const seen = new Set();
            fieldErrors.forEach(function (err) {
                if (seen.has(err.msg)) return;
                seen.add(err.msg);
                const li = document.createElement('li');
                li.textContent = err.msg;
                listEl.appendChild(li);
            });
            alertBox.classList.remove('hidden');
        } else {
            alertBox.classList.add('hidden');
        }
    }

    window.validateCreateTab = function (tabKey, options) {
        const checkRequired = (options && options.checkRequired !== undefined) ? Boolean(options.checkRequired) : true;
        return collectCreateValidationIssues({
            checkRequired: checkRequired,
            tabs: [tabKey],
        });
    };

    window.validateFormBusinessRules = function (options) {
        const checkRequired = Boolean(options && options.checkRequired);
        const issues = collectCreateValidationIssues({
            checkRequired: checkRequired,
            tabs: getVisibleCreateTabKeys(),
        });
        return issues.map(function (item) { return item.msg; });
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

    window.switchCreateTab = function (tabKey, options) {
        const keys = getVisibleCreateTabKeys();
        if (!keys.includes(tabKey)) {
            tabKey = keys[0] || 'personal';
        }

        const currentIdx = keys.indexOf(window.__activeCreateTabKey);
        const targetIdx = keys.indexOf(tabKey);
        const skipValidation = Boolean(options && options.skipValidation);

        if (!skipValidation && currentIdx >= 0 && targetIdx > currentIdx) {
            const tabsToCheck = keys.slice(currentIdx, targetIdx);
            const issues = collectCreateValidationIssues({
                checkRequired: true,
                tabs: tabsToCheck,
            });
            if (issues.length > 0) {
                const firstIssue = issues[0];
                if (firstIssue.tab && firstIssue.tab !== window.__activeCreateTabKey) {
                    window.switchCreateTab(firstIssue.tab, { skipValidation: true });
                }
                scrollToFirstInvalidField(firstIssue.el);
                return false;
            }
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
        return true;
    };

    window.nextCreateTab = function () {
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
            window.switchCreateTab(keys[idx - 1], { skipValidation: true });
        }
    };

    function scrollToFirstInvalidField(explicitTarget) {
        const firstInvalid = explicitTarget || document.querySelector('.border-rose-500:not(#main-staff-form):not(#global-validation-alert)');
        if (firstInvalid) {
            const pane = firstInvalid.closest('[data-step-pane]');
            if (pane) {
                window.switchCreateTab(pane.getAttribute('data-step-pane'), { skipValidation: true });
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
        mainForm.noValidate = true;

        window.switchCreateTab('personal', { skipValidation: true });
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

        const liveValidate = function () {
            collectCreateValidationIssues({
                checkRequired: false,
                tabs: getVisibleCreateTabKeys(),
            });
        };

        mainForm.addEventListener('change', liveValidate);
        mainForm.addEventListener('input', liveValidate);

        mainForm.addEventListener('submit', function (e) {
            const issues = collectCreateValidationIssues({
                checkRequired: true,
                tabs: getVisibleCreateTabKeys(),
            });
            if (issues.length > 0) {
                e.preventDefault();
                scrollToFirstInvalidField(issues[0].el);
                return false;
            }
        });

        if (mainForm.dataset?.hasValidationErrors === '1') {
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
