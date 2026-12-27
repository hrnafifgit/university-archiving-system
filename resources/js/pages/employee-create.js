import { initIsoDateInputs } from '../modules/iso-date-input';
import { initStaffOcr } from '../modules/staff-ocr';
import { initEnterKeyNavigation } from '../modules/enter-navigation';

(function () {
    const CREATE_DRAFT_KEY = 'uas:emp_create_draft:v1';
    let isRestoringCreateDraft = false;

    function clearCreateDraft() {
        try {
            sessionStorage.removeItem(CREATE_DRAFT_KEY);
        } catch (_) {}
    }

    function saveCreateDraft() {
        if (isRestoringCreateDraft) return;
        const mainForm = document.getElementById('main-staff-form');
        if (!mainForm || mainForm.dataset.isEdit === '1') return;

        const fields = {};
        Array.from(mainForm.elements).forEach(function (el) {
            if (!el.name || el.name === '_token' || el.type === 'file') return;
            if (el.type === 'radio') {
                if (el.checked) fields[el.name] = el.value;
            } else if (el.type === 'checkbox') {
                fields[el.name] = el.checked ? '1' : '0';
            } else {
                fields[el.name] = el.value;
            }
        });

        const draft = {
            path: window.location.pathname,
            activeTab: window.__activeCreateTabKey || 'personal',
            staffType: getCurrentStaffType(),
            fields: fields,
        };

        try {
            sessionStorage.setItem(CREATE_DRAFT_KEY, JSON.stringify(draft));
        } catch (_) {}
    }

    function ensureRepeaterIndicesForDraft(fields) {
        const groups = [
            { prefix: 'grade_histories', containerId: 'grade-histories-list', templateId: 'tpl-grade-history' },
            { prefix: 'qualifications', containerId: 'qualifications-list', templateId: 'tpl-qualification' },
            { prefix: 'documents', containerId: 'documents-list', templateId: 'tpl-document' },
        ];

        groups.forEach(function (grp) {
            const container = document.getElementById(grp.containerId);
            if (!container) return;
            let maxIdx = 0;
            const re = new RegExp('^' + grp.prefix + '\\[(\\d+)\\]');
            Object.keys(fields).forEach(function (name) {
                const m = re.exec(name);
                if (m) {
                    const idx = parseInt(m[1], 10);
                    if (idx > maxIdx) maxIdx = idx;
                }
            });
            while (container.querySelectorAll('.repeater-row').length <= maxIdx) {
                const prevLen = container.querySelectorAll('.repeater-row').length;
                window.addRepeaterRow(grp.containerId, grp.templateId);
                if (container.querySelectorAll('.repeater-row').length === prevLen) break;
            }
        });
    }

    function restoreCreateDraft() {
        const mainForm = document.getElementById('main-staff-form');
        if (!mainForm || mainForm.dataset.hasValidationErrors === '1' || mainForm.dataset.isEdit === '1') return;

        let draft = null;
        try {
            const raw = sessionStorage.getItem(CREATE_DRAFT_KEY);
            if (!raw) return;
            draft = JSON.parse(raw);
        } catch (_) {
            return;
        }
        if (!draft || draft.path !== window.location.pathname || !draft.fields) return;

        isRestoringCreateDraft = true;
        try {
            if (draft.staffType) {
                const radio = mainForm.querySelector('input[name="staff_type"][value="' + draft.staffType + '"]');
                if (radio) {
                    radio.checked = true;
                    window.handleStaffTypeChange(draft.staffType);
                }
            }

            ensureRepeaterIndicesForDraft(draft.fields);

            if (draft.fields.organizational_unit_id) {
                window.setUnitTreeDropdownValue?.('create_unit_tree', draft.fields.organizational_unit_id, false);
            }

            Array.from(mainForm.elements).forEach(function (el) {
                if (!el.name || el.name === '_token' || el.type === 'file') return;
                if (!Object.prototype.hasOwnProperty.call(draft.fields, el.name)) return;
                const val = draft.fields[el.name];
                if (el.type === 'radio') {
                    el.checked = (el.value === val);
                } else if (el.type === 'checkbox') {
                    el.checked = (val === '1');
                } else {
                    el.value = val;
                }
            });

            window.refreshSearchableSelect?.(mainForm);
            if (draft.activeTab) {
                window.switchCreateTab(draft.activeTab, { skipValidation: true });
            }
        } finally {
            isRestoringCreateDraft = false;
        }
    }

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
            const added = wrapper.firstElementChild;
            container.appendChild(added);
            initIsoDateInputs(added);
            if (typeof window.syncQualificationOptionsByTrack === 'function') {
                window.syncQualificationOptionsByTrack();
            }
        }
        if (typeof window.validateFormBusinessRules === 'function') {
            window.validateFormBusinessRules({ checkRequired: false });
        }
        saveCreateDraft();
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
        saveCreateDraft();
    };

    window.toggleBachelorGpaField = function () {};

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
                delete empNumInput.dataset.duplicateEmployeeNumber;
                const empNumWarn = document.getElementById('employee_number_duplicate_warning');
                if (empNumWarn) {
                    empNumWarn.classList.add('hidden');
                    empNumWarn.classList.remove('flex');
                }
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

        if (typeof window.syncQualificationOptionsByTrack === 'function') {
            window.syncQualificationOptionsByTrack();
        }

        if (typeof window.validateFormBusinessRules === 'function') {
            window.validateFormBusinessRules({ checkRequired: false });
        }
        saveCreateDraft();
    };

    window.syncQualificationOptionsByTrack = function () {
        const staffType = getCurrentStaffType();
        const jobClassVal = (document.getElementById('job_classification')?.value || '').trim();
        const isAcademicOnly = staffType === 'academic'
            || (staffType === 'hourly' && (jobClassVal === 'academic' || jobClassVal === 'أكاديمي'));

        const selects = Array.from(document.querySelectorAll('#appointment_qual_level_id, #qualifications-list .qual-level-select'));
        selects.forEach(function (sel) {
            let needsReset = false;
            Array.from(sel.querySelectorAll('option')).forEach(function (opt) {
                const track = opt.getAttribute('data-track') || '';
                const hide = isAcademicOnly && track === 'administrative';
                opt.hidden = hide;
                opt.disabled = hide;
                if (hide && opt.selected && opt.value !== '') {
                    needsReset = true;
                }
            });
            Array.from(sel.querySelectorAll('optgroup[data-track-group="administrative"]')).forEach(function (og) {
                og.hidden = isAcademicOnly;
            });
            if (needsReset) {
                sel.value = '';
            }
        });
    };

    function getCurrentStaffType() {
        const staffTypeRadio = document.querySelector('input[name="staff_type"]:checked');
        return staffTypeRadio ? staffTypeRadio.value : 'academic';
    }

    function getDynamicPolicies() {
        const mainForm = document.getElementById('main-staff-form');
        try {
            const parsed = JSON.parse(mainForm?.dataset?.policies || '{}');
            return {
                rank_qual_compatibility_mode: parsed.rank_qual_compatibility_mode || 'block',
                rank_progression_strict_mode: parsed.rank_progression_strict_mode || 'block',
                qual_prerequisite_mode: parsed.qual_prerequisite_mode || 'block',
                min_age_academic: Number.isFinite(Number(parsed.min_age_academic)) ? Number(parsed.min_age_academic) : 20,
                min_age_administrative: Number.isFinite(Number(parsed.min_age_administrative)) ? Number(parsed.min_age_administrative) : 18,
                min_graduation_age: Number.isFinite(Number(parsed.min_graduation_age)) ? Number(parsed.min_graduation_age) : 15,
            };
        } catch (_) {
            return {
                rank_qual_compatibility_mode: 'block',
                rank_progression_strict_mode: 'block',
                qual_prerequisite_mode: 'block',
                min_age_academic: 20,
                min_age_administrative: 18,
                min_graduation_age: 15,
            };
        }
    }

    function getMinLegalAge() {
        const policies = getDynamicPolicies();
        const staffType = getCurrentStaffType();
        if (staffType === 'academic' || staffType === 'dual') {
            return policies.min_age_academic;
        }
        if (staffType === 'hourly') {
            const jobClassEl = document.getElementById('job_classification');
            const jobClassVal = (jobClassEl?.value || '').trim();
            return (jobClassVal === 'academic' || jobClassVal === 'أكاديمي') ? policies.min_age_academic : policies.min_age_administrative;
        }
        return policies.min_age_administrative;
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
            el.removeAttribute('title');
            delete el.dataset.clientInvalid;
        });
    }

    function markFieldError(fieldErrors, tabKey, el, message) {
        fieldErrors.push({ tab: tabKey, el: el || null, msg: message });
        if (!el) return;
        el.dataset.clientInvalid = '1';
        el.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
        el.setAttribute('title', message);

        const parent = el.parentElement;
        if (parent && !parent.querySelector('[data-live-client-error]') && !parent.querySelector('[data-duplicate-warning]:not(.hidden)')) {
            parent.classList.add('relative');
            const p = document.createElement('div');
            p.dataset.liveClientError = '1';
            const isActive = (document.activeElement === el);
            p.className = (isActive ? '' : 'hidden ') + 'pointer-events-none absolute top-full right-0 mt-1 z-40 max-w-xs rounded-md bg-rose-600 text-white px-2.5 py-1 text-2xs font-bold leading-snug shadow-md';
            p.textContent = message;
            parent.appendChild(p);
        }
    }

    function validateSingleFileInput(el, allowedMimes, allowedExts, maxBytes, typeLabel) {
        if (!el || el.disabled || !el.files || el.files.length === 0) return null;
        const file = el.files[0];
        if (!file) return null;
        const nameLower = (file.name || '').toLowerCase();
        const extOk = allowedExts.some(function (ext) { return nameLower.endsWith(ext); });
        const mimeOk = !file.type || allowedMimes.includes(file.type.toLowerCase());
        if (!extOk && !mimeOk) {
            return 'صيغة الملف غير مدعومة (' + typeLabel + ').';
        }
        if (file.size > maxBytes) {
            const maxMb = Math.round(maxBytes / (1024 * 1024));
            return 'حجم الملف يتجاوز الحد المسموح (' + maxMb + ' ميجابايت).';
        }
        return null;
    }

    function validateFieldFormats(fieldErrors, includesTab, checkRequired, staffType) {
        const hasArabicChars = function (v) {
            return /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]/.test(v);
        };

        if (includesTab('personal')) {
            const fullNameEl = document.getElementById('full_name_ar');
            if (fullNameEl && !fullNameEl.disabled) {
                const val = (fullNameEl.value || '').trim();
                if (!val) {
                    if (checkRequired || fullNameEl.dataset.uasTouched === '1') {
                        markFieldError(fieldErrors, 'personal', fullNameEl, 'الاسم مطلوب.');
                    }
                } else if (/[0-9\u0660-\u0669\u06F0-\u06F9]/.test(val)) {
                    markFieldError(fieldErrors, 'personal', fullNameEl, 'الاسم لا يجب أن يحتوي على أرقام.');
                } else if (!/^[\u0600-\u06FFA-Za-z\s.\-'ـ]+$/.test(val)) {
                    markFieldError(fieldErrors, 'personal', fullNameEl, 'الاسم يحتوي على رموز غير صالحة.');
                } else if ((val.match(/[\u0600-\u06FFA-Za-z]/g) || []).length < 2) {
                    markFieldError(fieldErrors, 'personal', fullNameEl, 'يرجى إدخال اسم صحيح (حرفان على الأقل).');
                } else if (fullNameEl.dataset.duplicateName === '1') {
                    markFieldError(fieldErrors, 'personal', fullNameEl, 'الاسم مسجل مسبقاً في قاعدة البيانات؛ لا يمكن إضافة أكثر من كادر بنفس الاسم.');
                }
            }

            const empNumEl = document.getElementById('employee_number_input');
            if (empNumEl && !empNumEl.disabled && staffType !== 'hourly') {
                const val = (empNumEl.value || '').trim();
                if (!val) {
                    if (checkRequired || empNumEl.dataset.uasTouched === '1') {
                        markFieldError(fieldErrors, 'personal', empNumEl, 'الرقم الوظيفي إلزامي للكوادر الدائمة.');
                    }
                } else if (!/^[A-Za-z0-9_-]+$/.test(val)) {
                    markFieldError(fieldErrors, 'personal', empNumEl, 'الرقم الوظيفي يجب أن يحتوي على أحرف إنجليزية وأرقام و(- أو _) فقط بدون مسافات أو أحرف عربية.');
                } else if (empNumEl.dataset.duplicateEmployeeNumber === '1') {
                    markFieldError(fieldErrors, 'personal', empNumEl, 'الرقم الوظيفي مسجل مسبقاً لكادر آخر.');
                }
            }

            const natIdEl = document.getElementById('national_id');
            if (natIdEl && !natIdEl.disabled) {
                const val = (natIdEl.value || '').trim();
                if (val) {
                    if (hasArabicChars(val) || !/^[0-9-]+$/.test(val)) {
                        markFieldError(fieldErrors, 'personal', natIdEl, 'الرقم الوطني يجب أن يتكون من أرقام إنجليزية فقط بدون حروف أو مسافات.');
                    } else if (val.replace(/\D/g, '').length < 5) {
                        markFieldError(fieldErrors, 'personal', natIdEl, 'الرقم الوطني قصير جداً (5 أرقام على الأقل).');
                    }
                }
            }

            const pobEl = document.getElementById('place_of_birth');
            if (pobEl && !pobEl.disabled) {
                const val = (pobEl.value || '').trim();
                if (val) {
                    if (/^[0-9\u0660-\u0669\s\-_.,]+$/.test(val)) {
                        markFieldError(fieldErrors, 'personal', pobEl, 'محل الميلاد يجب أن يحتوي على اسم مكان صحيح.');
                    } else if (val.length < 2) {
                        markFieldError(fieldErrors, 'personal', pobEl, 'محل الميلاد قصير جداً.');
                    }
                }
            }

            const phoneEl = document.getElementById('phone_number');
            if (phoneEl && !phoneEl.disabled) {
                const val = (phoneEl.value || '').trim();
                if (val) {
                    if (/[\u0600-\u06FFA-Za-z]/.test(val)) {
                        markFieldError(fieldErrors, 'personal', phoneEl, 'رقم التليفون لا يقبل الحروف؛ يرجى إدخال أرقام فقط.');
                    } else if (!/^\+?[0-9\s\-()]+$/.test(val)) {
                        markFieldError(fieldErrors, 'personal', phoneEl, 'رقم التليفون يحتوي على رموز غير صالحة.');
                    } else {
                        const digitsCount = val.replace(/\D/g, '').length;
                        if (digitsCount < 7 || digitsCount > 15) {
                            markFieldError(fieldErrors, 'personal', phoneEl, 'رقم التليفون يجب أن يتكون من 7 إلى 15 رقماً.');
                        }
                    }
                }
            }

            const emailEl = document.getElementById('email');
            if (emailEl && !emailEl.disabled) {
                const val = (emailEl.value || '').trim();
                if (val) {
                    if (hasArabicChars(val)) {
                        markFieldError(fieldErrors, 'personal', emailEl, 'البريد الإلكتروني لا يقبل الأحرف العربية؛ يرجى الكتابة باللغة الإنجليزية.');
                    } else if (/\s/.test(val)) {
                        markFieldError(fieldErrors, 'personal', emailEl, 'البريد الإلكتروني لا يجب أن يحتوي على مسافات.');
                    } else if (val.includes('..') || !/^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/.test(val)) {
                        markFieldError(fieldErrors, 'personal', emailEl, 'صيغة البريد الإلكتروني غير صحيحة (مثال: name@ibbuniv.edu.ye).');
                    }
                }
            }

            const addrEl = document.getElementById('address');
            if (addrEl && !addrEl.disabled) {
                const val = (addrEl.value || '').trim();
                if (val && val.length < 3) {
                    markFieldError(fieldErrors, 'personal', addrEl, 'العنوان قصير جداً (3 أحرف على الأقل).');
                }
            }

            const photoEl = document.getElementById('photo_file');
            const photoErr = validateSingleFileInput(
                photoEl,
                ['image/jpeg', 'image/png', 'image/webp'],
                ['.jpg', '.jpeg', '.png', '.webp'],
                10 * 1024 * 1024,
                'JPG, PNG, WEBP'
            );
            if (photoErr) {
                markFieldError(fieldErrors, 'personal', photoEl, photoErr);
            }
        }

        if (includesTab('employment')) {
            const decNumEl = document.getElementById('decision_number');
            if (decNumEl && !decNumEl.disabled) {
                const val = (decNumEl.value || '').trim();
                if (val && (/\s/.test(val) || !/^[A-Za-z0-9\u0600-\u06FF\/_.-]+$/.test(val))) {
                    markFieldError(fieldErrors, 'employment', decNumEl, 'رقم قرار التعيين يحتوي على مسافات أو رموز غير صالحة.');
                }
            }
        }

        if (includesTab('specialty') && staffType === 'hourly') {
            const contractNumEl = document.getElementById('contract_number');
            if (contractNumEl && !contractNumEl.disabled) {
                const val = (contractNumEl.value || '').trim();
                if (val && !/^[A-Za-z0-9\/_-]+$/.test(val)) {
                    markFieldError(fieldErrors, 'specialty', contractNumEl, 'رقم العقد يجب أن يحتوي على أحرف إنجليزية وأرقام و(/ أو - أو _) فقط بدون مسافات.');
                }
            }

            const weeklyHoursEl = document.getElementById('weekly_hours');
            if (weeklyHoursEl && !weeklyHoursEl.disabled) {
                const val = (weeklyHoursEl.value || '').trim();
                if (val) {
                    const hrs = Number(val);
                    if (!/^\d+$/.test(val) || hrs < 1 || hrs > 168) {
                        markFieldError(fieldErrors, 'specialty', weeklyHoursEl, 'الساعات الأسبوعية يجب أن تكون رقماً صحيحاً بين 1 و 168.');
                    }
                }
            }

            const cEndEl = document.getElementById('contract_end_date');
            if (cEndEl && !cEndEl.disabled && !(cEndEl.value || '').trim()) {
                if (checkRequired || cEndEl.dataset.uasTouched === '1') {
                    markFieldError(fieldErrors, 'specialty', cEndEl, 'تاريخ انتهاء العقد إلزامي للمتعاقد.');
                }
            }
        }

        if (includesTab('documents')) {
            document.querySelectorAll('#documents-list .repeater-row').forEach(function (row) {
                const docFileEl = row.querySelector('input[name*="[document_file]"]');
                const docErr = validateSingleFileInput(
                    docFileEl,
                    ['application/pdf', 'image/jpeg', 'image/png'],
                    ['.pdf', '.jpg', '.jpeg', '.png'],
                    50 * 1024 * 1024,
                    'PDF, JPG, PNG'
                );
                if (docErr) {
                    markFieldError(fieldErrors, 'documents', docFileEl, docErr);
                }
            });
        }
    }

    function collectCreateValidationIssues(options) {
        const checkRequired = Boolean(options && options.checkRequired);
        const forceToast = Boolean(options && options.forceToast);
        const tabFilter = (options && Array.isArray(options.tabs)) ? options.tabs : null;

        clearClientValidationMarkers();

        const fieldErrors = [];
        const staffType = getCurrentStaffType();
        const minLegalAge = getMinLegalAge();
        const mainFormEl = document.getElementById('main-staff-form');
        const isEditMode = mainFormEl?.dataset?.isEdit === '1';

        const now = new Date();
        const todayUtc = new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()));

        const includesTab = function (tabKey) {
            return !tabFilter || tabFilter.includes(tabKey);
        };

        // 0. التحقق من الحقول أثناء الكتابة + الحقول الإلزامية
        validateFieldFormats(fieldErrors, includesTab, checkRequired, staffType);

        if (checkRequired) {
            const panes = document.querySelectorAll('#main-staff-form [data-step-pane]');
            panes.forEach(function (pane) {
                const paneKey = pane.getAttribute('data-step-pane');
                if (!includesTab(paneKey)) return;

                pane.querySelectorAll('input:not(:disabled), select:not(:disabled), textarea:not(:disabled)').forEach(function (ctrl) {
                    if (ctrl.type === 'hidden') return;
                    if (ctrl.dataset.clientInvalid === '1') return;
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
                    const startEl = row.querySelector('.grade-start-date');
                    const startParsed = parseStrictDateInput(startEl, 1950);

                    if (startParsed.state === 'malformed') {
                        markFieldError(fieldErrors, 'specialty', startEl, 'تاريخ استحقاق الدرجة الوظيفية مكتوب بشكل غير صحيح أو ناقص.');
                    } else if (startParsed.state === 'valid' && dobValidDate) {
                        if (startParsed.date <= dobValidDate) {
                            markFieldError(fieldErrors, 'specialty', startEl, 'تاريخ استحقاق الدرجة الوظيفية لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                        } else if (exactAgeYears(dobValidDate, startParsed.date) < minLegalAge) {
                            markFieldError(fieldErrors, 'specialty', startEl, 'العمر عند استحقاق الدرجة الوظيفية أقل من الحد الأدنى (' + minLegalAge + ' سنة).');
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

        // 3. تواريخ التخرج والتسلسل المرن للمؤهلات المرتبة
        if (includesTab('qualifications')) {
            const qualRows = Array.from(document.querySelectorAll('#qualifications-list .repeater-row'));
            const orderedSelected = [];

            qualRows.forEach(function (row) {
                const gradEl = row.querySelector('.qual-grad-date');
                const parsed = parseStrictDateInput(gradEl, 1950);
                if (parsed.state === 'malformed') {
                    markFieldError(fieldErrors, 'qualifications', gradEl, 'تاريخ التخرج مكتوب بشكل غير صحيح أو ناقص (يجب أن يبدأ من سنة 1950 فصاعداً).');
                } else if (parsed.state === 'valid' && dobValidDate && parsed.date <= dobValidDate) {
                    markFieldError(fieldErrors, 'qualifications', gradEl, 'تاريخ التخرج لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                }

                const sel = row.querySelector('.qual-level-select');
                const opt = sel && sel.selectedIndex > 0 ? sel.options[sel.selectedIndex] : null;
                const rawOrder = opt ? (opt.getAttribute('data-level-order') || '').trim() : '';
                if (opt && opt.value && rawOrder !== '') {
                    orderedSelected.push({
                        sel: sel,
                        gradEl: gradEl,
                        order: parseInt(rawOrder, 10),
                        name: opt.text.replace(/\s*\(يتطلب:.*\)$/, '').trim(),
                        prereqId: (opt.getAttribute('data-prereq-id') || '').trim(),
                        prereqOrder: (opt.getAttribute('data-prereq-order') || '').trim(),
                        prereqName: (opt.getAttribute('data-prereq-name') || '').trim(),
                        gradDate: parsed.state === 'valid' ? parsed.date : null,
                    });
                }
            });

            const policies = getDynamicPolicies();
            const qualPrereqMode = policies.qual_prerequisite_mode;
            orderedSelected.forEach(function (item) {
                if (!isEditMode && qualPrereqMode === 'block' && item.prereqId !== '' && item.prereqOrder !== '') {
                    const preOrd = parseInt(item.prereqOrder, 10);
                    const hasPrereq = orderedSelected.some(function (other) {
                        return other.order >= preOrd && other.order < item.order;
                    });
                    if (!hasPrereq) {
                        markFieldError(
                            fieldErrors,
                            'qualifications',
                            item.sel,
                            'لا يمكن تسجيل مؤهل (' + item.name + ') قبل تسجيل المؤهل المتطلب له (' + (item.prereqName || 'المؤهل السابق') + ' على الأقل).'
                        );
                    }
                } else if (!isEditMode && qualPrereqMode === 'warn' && forceToast && item.prereqId !== '' && item.prereqOrder !== '') {
                    const preOrd = parseInt(item.prereqOrder, 10);
                    const hasPrereq = orderedSelected.some(function (other) {
                        return other.order >= preOrd && other.order < item.order;
                    });
                    if (!hasPrereq) {
                        window.showUasToast?.('تنبيه: مؤهل (' + item.name + ') يفضّل تسجيل (' + (item.prereqName || 'المؤهل السابق') + ') قبله.', 'warning', 4000);
                    }
                }

                if (item.gradDate) {
                    orderedSelected.forEach(function (other) {
                        if (other.gradDate && other.order < item.order && item.gradDate < other.gradDate) {
                            markFieldError(
                                fieldErrors,
                                'qualifications',
                                item.gradEl,
                                'تاريخ تخرج (' + item.name + ') لا يمكن أن يسبق تاريخ تخرج (' + other.name + ').'
                            );
                        }
                    });
                }
            });
        }

        // 4. فحص التوافق الديناميكي بين الرتبة والمؤهل وفق سياسة النظام وأعمدة min/max من قاعدة البيانات فقط (بدون أي نصوص أو أرقام ثابتة)
        const rankCompatMode = getDynamicPolicies().rank_qual_compatibility_mode;
        if (!isEditMode && rankCompatMode !== 'off' && (staffType === 'academic' || staffType === 'dual') && (includesTab('specialty') || includesTab('qualifications'))) {
            let qualOrder = 0;
            let qualName = '';
            let qualSourceTab = 'personal';
            let qualHighlightEl = document.getElementById('appointment_qual_level_id');

            const appQualSel = document.getElementById('appointment_qual_level_id');
            if (appQualSel && appQualSel.selectedIndex > 0) {
                const opt = appQualSel.options[appQualSel.selectedIndex];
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
                            qualOrder = oOrder;
                            qualName = opt.text.trim();
                            qualSourceTab = 'qualifications';
                            qualHighlightEl = qSel;
                        }
                    }
                });
            }

            let rankName = '';
            let minQualOrder = 0;
            let minQualName = '';
            let maxQualOrder = 0;
            let maxQualName = '';
            let firstRankEl = null;
            document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (rSel) {
                if (!firstRankEl && rSel.selectedIndex > 0) {
                    const opt = rSel.options[rSel.selectedIndex];
                    rankName = opt.text.trim();
                    minQualOrder = parseInt(opt.getAttribute('data-min-qual-order') || '0', 10);
                    minQualName = (opt.getAttribute('data-min-qual-name') || '').trim();
                    maxQualOrder = parseInt(opt.getAttribute('data-max-qual-order') || '0', 10);
                    maxQualName = (opt.getAttribute('data-max-qual-name') || '').trim();
                    firstRankEl = rSel;
                }
            });

            let compatError = null;
            if (firstRankEl && qualOrder > 0) {
                if (minQualOrder > 0 && qualOrder < minQualOrder) {
                    compatError = 'رتبة (' + rankName + ') تشترط الحصول على مؤهل (' + (minQualName || 'المطلوب') + ') على الأقل، والمؤهل الحالي هو (' + qualName + ').';
                } else if (maxQualOrder > 0 && qualOrder > maxQualOrder) {
                    compatError = 'رتبة (' + rankName + ') لا تُمنح لحاملي مؤهل أعلى من (' + (maxQualName || 'المسموح') + ')، والمؤهل الحالي هو (' + qualName + ').';
                }
            }

            if (compatError) {
                if (rankCompatMode === 'block') {
                    const errTab = firstRankEl ? (includesTab('specialty') ? 'specialty' : qualSourceTab) : qualSourceTab;
                    const targetEl = firstRankEl || qualHighlightEl;
                    markFieldError(fieldErrors, errTab, targetEl, compatError);
                } else if (rankCompatMode === 'warn' && forceToast) {
                    window.showUasToast?.('تنبيه: ' + compatError, 'warning', 4500);
                }
            }
        }

        removeFloatingValidationToast();
        syncCreateTabErrorIndicators();

        return fieldErrors;
    }

    let lastToastSignature = '';
    let dismissedToastSignature = '';

    function removeFloatingValidationToast() {
        const existing = document.querySelector('#uas-toast-container [data-create-validation-toast="1"]');
        if (existing) {
            existing.remove();
        }
        const container = document.getElementById('uas-toast-container');
        if (container && container.children.length === 0) {
            container.remove();
        }
    }

    function renderFloatingValidationToast(messages, options) {
        const uniqueMsgs = [];
        const seen = new Set();
        (messages || []).forEach(function (msg) {
            const text = String(msg || '').trim();
            if (!text || seen.has(text)) return;
            seen.add(text);
            uniqueMsgs.push(text);
        });

        if (uniqueMsgs.length === 0) {
            lastToastSignature = '';
            dismissedToastSignature = '';
            removeFloatingValidationToast();
            return;
        }

        const signature = uniqueMsgs.join('|');
        const forceShow = Boolean(options && options.forceShow);
        if (!forceShow && dismissedToastSignature === signature) {
            return;
        }
        if (forceShow) {
            dismissedToastSignature = '';
        }
        lastToastSignature = signature;

        let container = document.getElementById('uas-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'uas-toast-container';
            container.className = 'fixed top-14 left-3 sm:left-4 z-[9995] flex flex-col gap-2 w-[calc(100vw-1.5rem)] max-w-sm pointer-events-none print:hidden';
            container.setAttribute('role', 'status');
            container.setAttribute('aria-live', 'polite');
            document.body.appendChild(container);
        }

        let toast = container.querySelector('[data-create-validation-toast="1"]');
        if (!toast) {
            toast = document.createElement('div');
            toast.setAttribute('data-create-validation-toast', '1');
            toast.className = 'pointer-events-auto bg-white border border-rose-200 border-r-4 border-r-rose-600 text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs flex items-start justify-between gap-2.5 transition-[opacity,transform] duration-75';
            container.appendChild(toast);
        }

        toast.textContent = '';

        const body = document.createElement('div');
        body.className = 'flex items-start gap-2 min-w-0';

        const icon = document.createElement('i');
        icon.className = 'fa-solid fa-triangle-exclamation text-rose-600 text-sm mt-0.5 shrink-0';
        body.appendChild(icon);

        const content = document.createElement('div');
        content.className = 'min-w-0 space-y-0.5';

        if (uniqueMsgs.length === 1) {
            const msgEl = document.createElement('span');
            msgEl.className = 'font-bold leading-snug break-words block';
            msgEl.textContent = uniqueMsgs[0];
            content.appendChild(msgEl);
        } else {
            const titleEl = document.createElement('div');
            titleEl.className = 'font-extrabold text-rose-700 leading-snug';
            titleEl.textContent = 'يرجى تصحيح ' + uniqueMsgs.length + ' حقول محددة:';
            content.appendChild(titleEl);

            const firstEl = document.createElement('div');
            firstEl.className = 'font-medium text-slate-700 leading-snug break-words';
            firstEl.textContent = uniqueMsgs[0] + (uniqueMsgs.length > 1 ? ' (+ ' + (uniqueMsgs.length - 1) + ' تنبيهات أخرى)' : '');
            content.appendChild(firstEl);
        }

        body.appendChild(content);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'text-slate-400 hover:text-slate-700 text-xs px-1 shrink-0 cursor-pointer';
        closeBtn.setAttribute('aria-label', 'إغلاق');
        closeBtn.textContent = '✕';
        closeBtn.addEventListener('click', function () {
            dismissedToastSignature = lastToastSignature;
            removeFloatingValidationToast();
        });

        toast.appendChild(body);
        toast.appendChild(closeBtn);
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
        const mainForm = document.getElementById('main-staff-form');
        const isEditMode = Boolean(mainForm && mainForm.dataset && mainForm.dataset.isEdit === '1');
        const skipValidation = Boolean((options && options.skipValidation) || isEditMode);

        if (!skipValidation && currentIdx >= 0 && targetIdx > currentIdx) {
            const tabsToCheck = keys.slice(currentIdx, targetIdx);
            const issues = collectCreateValidationIssues({
                checkRequired: true,
                forceToast: true,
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
            btn.classList.toggle('border-primary', active);
            btn.classList.toggle('shadow-2xs', active);
            btn.classList.toggle('bg-slate-100/80', !active);
            btn.classList.toggle('text-slate-600', !active);
            btn.classList.toggle('border-slate-200', !active);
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
        saveCreateDraft();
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
        const firstInvalid = explicitTarget || document.querySelector('.border-rose-500:not(#main-staff-form)');
        if (firstInvalid) {
            const pane = firstInvalid.closest('[data-step-pane]');
            if (pane) {
                window.switchCreateTab(pane.getAttribute('data-step-pane'), { skipValidation: true });
            }
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            try { (firstInvalid._uasCombo?.input || firstInvalid).focus(); } catch (_) {}
            return true;
        }
        return false;
    }

    function normalizeArabicName(text) {
        return String(text || '')
            .toLowerCase()
            .replace(/[\u0640\u064B-\u065F\u0670]/g, '')
            .replace(/[أإآٱ]/g, 'ا')
            .replace(/ة/g, 'ه')
            .replace(/ى/g, 'ي')
            .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)))
            .replace(/\s+/g, ' ')
            .trim();
    }

    function initFullNameSuggestions(mainForm, liveValidate) {
        const input = document.getElementById('full_name_ar');
        const dropdown = document.getElementById('full_name_suggestions');
        const wrapper = document.getElementById('full_name_field_wrapper');
        if (!input || !dropdown) return;

        const searchUrl = input.dataset.nameSearchUrl || '/employees/search';
        const excludeId = input.dataset.excludeEmployeeId || '';
        let controller = null;
        let lastQuery = '';

        function hideDropdown() {
            dropdown.classList.add('hidden');
        }

        function setDuplicateFlag() {
            // Duplicate flag is managed by initDuplicateChecks against the full database.
        }

        function renderSuggestions(items, rawQuery) {
            const normQuery = normalizeArabicName(rawQuery);
            let hasExactMatch = false;

            dropdown.textContent = '';

            if (!Array.isArray(items) || items.length === 0) {
                setDuplicateFlag(false);
                hideDropdown();
                return;
            }

            const header = document.createElement('div');
            header.className = 'px-3 py-1.5 bg-slate-50 text-2xs font-bold text-slate-500 flex items-center justify-between gap-2';
            const headerLabel = document.createElement('span');
            headerLabel.textContent = 'الأسماء المسجلة في النظام (ضمن صلاحياتك):';
            const countBadge = document.createElement('span');
            countBadge.className = 'font-mono text-slate-400';
            countBadge.textContent = String(items.length);
            header.appendChild(headerLabel);
            header.appendChild(countBadge);
            dropdown.appendChild(header);

            items.forEach(function (emp) {
                const empNorm = emp.normalized_name || normalizeArabicName(emp.full_name_ar);
                const isExact = normQuery !== '' && empNorm === normQuery;
                if (isExact) {
                    hasExactMatch = true;
                }

                const row = document.createElement('div');
                row.className = 'px-3 py-2 flex items-center justify-between gap-2 transition ' + (isExact ? 'bg-rose-50/80' : 'hover:bg-slate-50');
                row.setAttribute('role', 'option');
                row.setAttribute('aria-selected', 'false');

                const info = document.createElement('div');
                info.className = 'min-w-0 flex-1';

                const nameRow = document.createElement('div');
                nameRow.className = 'flex items-center gap-1.5 min-w-0';
                const nameText = document.createElement('span');
                nameText.className = 'font-bold truncate ' + (isExact ? 'text-rose-700' : 'text-slate-800');
                nameText.textContent = emp.full_name_ar || '';
                nameRow.appendChild(nameText);

                if (isExact) {
                    const dupBadge = document.createElement('span');
                    dupBadge.className = 'shrink-0 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-2xs font-bold';
                    dupBadge.textContent = 'مسجل مسبقاً';
                    nameRow.appendChild(dupBadge);
                }

                info.appendChild(nameRow);

                const metaParts = [];
                if (emp.unit_name) metaParts.push(emp.unit_name);
                if (emp.staff_type) metaParts.push(emp.staff_type);
                if (metaParts.length > 0) {
                    const meta = document.createElement('div');
                    meta.className = 'text-2xs text-slate-500 truncate mt-0.5';
                    meta.textContent = metaParts.join(' • ');
                    info.appendChild(meta);
                }

                row.appendChild(info);

                if (emp.employee_number) {
                    const num = document.createElement('span');
                    num.className = 'font-mono text-2xs text-primary bg-primary/5 border border-primary/20 px-1.5 py-0.5 rounded shrink-0';
                    num.textContent = emp.employee_number;
                    row.appendChild(num);
                }

                dropdown.appendChild(row);
            });

            setDuplicateFlag(hasExactMatch);
            dropdown.classList.remove('hidden');
        }

        async function searchExistingEmployees() {
            const q = (input.value || '').trim();

            if (q.length < 2) {
                if (controller) controller.abort();
                lastQuery = '';
                setDuplicateFlag(false);
                hideDropdown();
                return;
            }

            if (controller) controller.abort();
            controller = new AbortController();

            const params = new URLSearchParams({ q: q });
            if (excludeId) params.set('exclude_id', excludeId);

            try {
                const res = await fetch(searchUrl + '?' + params.toString(), {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                });
                if (!res.ok) {
                    hideDropdown();
                    return;
                }
                const items = await res.json();
                lastQuery = q;
                renderSuggestions(Array.isArray(items) ? items : [], q);
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                hideDropdown();
            }
        }

        input.addEventListener('input', function () {
            if (normalizeArabicName(input.value) !== normalizeArabicName(lastQuery)) {
                setDuplicateFlag(false);
                hideDropdown();
            }
        });

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                searchExistingEmployees();
                return;
            }
            if (e.key === 'Escape') {
                hideDropdown();
            }
        });

        input.addEventListener('blur', function () {
            setTimeout(hideDropdown, 150);
        });

        document.addEventListener('click', function (e) {
            if (!wrapper || !wrapper.contains(e.target)) {
                hideDropdown();
            }
        });
    }

    function initDuplicateChecks(liveValidate) {
        const fields = [
            {
                input: document.getElementById('full_name_ar'),
                warning: document.getElementById('full_name_duplicate_warning'),
                param: 'full_name_ar',
                responseKey: 'name_exists',
                flagKey: 'duplicateName',
                normalize: normalizeArabicName,
                canCheck: (val) => val.length >= 2,
            },
            {
                input: document.getElementById('employee_number_input'),
                warning: document.getElementById('employee_number_duplicate_warning'),
                param: 'employee_number',
                responseKey: 'employee_number_exists',
                flagKey: 'duplicateEmployeeNumber',
                normalize: (val) => (val || '').trim().toLowerCase(),
                canCheck: (val) => val !== '' && /^[A-Za-z0-9_-]+$/.test(val),
            },
        ];

        fields.forEach(function (cfg) {
            if (!cfg.input || !cfg.warning) return;
            const checkUrl = cfg.input.dataset.duplicateCheckUrl;
            if (!checkUrl) return;
            const excludeId = cfg.input.dataset.excludeEmployeeId || '';
            let timer = null;
            let controller = null;
            let lastCheckedNorm = '';

            function setWarning(isDup) {
                const prev = cfg.input.dataset[cfg.flagKey] === '1';
                if (isDup) {
                    cfg.input.dataset[cfg.flagKey] = '1';
                    cfg.warning.classList.remove('hidden');
                    cfg.warning.classList.add('flex');
                } else {
                    delete cfg.input.dataset[cfg.flagKey];
                    cfg.warning.classList.add('hidden');
                    cfg.warning.classList.remove('flex');
                }
                if (prev !== isDup && typeof liveValidate === 'function') {
                    liveValidate();
                }
            }

            async function runCheck() {
                if (cfg.input.disabled) {
                    lastCheckedNorm = '';
                    setWarning(false);
                    return;
                }
                const raw = (cfg.input.value || '').trim();
                const norm = cfg.normalize(raw);
                if (!cfg.canCheck(raw)) {
                    if (controller) controller.abort();
                    lastCheckedNorm = '';
                    setWarning(false);
                    return;
                }
                if (norm === lastCheckedNorm) {
                    return;
                }

                if (controller) controller.abort();
                controller = new AbortController();

                const params = new URLSearchParams();
                params.set(cfg.param, raw);
                if (excludeId) params.set('exclude_id', excludeId);

                try {
                    const res = await fetch(checkUrl + '?' + params.toString(), {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        signal: controller.signal,
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (cfg.normalize(cfg.input.value) !== norm) return;
                    lastCheckedNorm = norm;
                    setWarning(Boolean(data && data[cfg.responseKey]));
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                }
            }

            cfg.input.addEventListener('input', function () {
                if (cfg.normalize(cfg.input.value) !== lastCheckedNorm) {
                    lastCheckedNorm = '';
                    setWarning(false);
                }
                if (timer) clearTimeout(timer);
                timer = setTimeout(runCheck, 300);
            });

            cfg.input.addEventListener('blur', function () {
                if (timer) clearTimeout(timer);
                runCheck();
            });
        });
    }

    function initCreateEmployeePage() {
        const mainForm = document.getElementById('main-staff-form');
        if (!mainForm || mainForm.dataset.uasInit === '1') return;
        mainForm.dataset.uasInit = '1';
        mainForm.noValidate = true;

        const initialTab = window.__pendingCreateTabKey || 'personal';
        window.__pendingCreateTabKey = null;
        window.switchCreateTab(initialTab, { skipValidation: true });
        const checked = document.querySelector('input[name="staff_type"]:checked');
        window.handleStaffTypeChange(checked ? checked.value : 'academic');

        restoreCreateDraft();

        const unitTreeInput = document.getElementById('create_unit_tree_input');
        if (unitTreeInput && unitTreeInput.value) {
            window.setUnitTreeDropdownValue?.('create_unit_tree', unitTreeInput.value, false);
        }

        const liveValidate = function () {
            collectCreateValidationIssues({
                checkRequired: false,
                tabs: getVisibleCreateTabKeys(),
            });
            saveCreateDraft();
        };

        mainForm.querySelectorAll('input[type="date"]').forEach(function (dateEl) {
            dateEl.classList.add('cursor-pointer', 'select-none');
        });

        mainForm.addEventListener('click', function (e) {
            const dateInput = e.target && e.target.closest ? e.target.closest('input[type="date"]') : null;
            if (!dateInput || dateInput.disabled || dateInput.readOnly) return;
            if (typeof dateInput.showPicker === 'function') {
                try {
                    dateInput.showPicker();
                } catch (_) {}
            }
        });

        mainForm.addEventListener('keydown', function (e) {
            const dateInput = e.target && e.target.closest ? e.target.closest('input[type="date"]') : null;
            if (!dateInput || dateInput.disabled || dateInput.readOnly) return;
            if (e.key === 'Tab' || e.key === 'Escape' || e.key === 'Enter') return;
            if (e.key === 'Backspace' || e.key === 'Delete') {
                e.preventDefault();
                if (dateInput.value !== '') {
                    dateInput.value = '';
                    dateInput.dispatchEvent(new Event('change', { bubbles: true }));
                }
                return;
            }
            e.preventDefault();
            if (e.key === ' ' && typeof dateInput.showPicker === 'function') {
                try {
                    dateInput.showPicker();
                } catch (_) {}
            }
        });

        mainForm.addEventListener('paste', function (e) {
            if (e.target && e.target.matches && e.target.matches('input[type="date"]')) {
                e.preventDefault();
            }
        });

        mainForm.addEventListener('change', liveValidate);
        mainForm.addEventListener('input', function (e) {
            if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) {
                e.target.dataset.uasTouched = '1';
            }
            liveValidate();
        });
        mainForm.addEventListener('focusin', function (e) {
            const ctrl = e.target && e.target.closest ? e.target.closest('[data-client-invalid="1"]') : null;
            const errEl = ctrl?.parentElement?.querySelector('[data-live-client-error]');
            if (errEl) errEl.classList.remove('hidden');
        });
        mainForm.addEventListener('focusout', function (e) {
            const prevErr = e.target?.parentElement?.querySelector('[data-live-client-error]');
            if (prevErr) prevErr.classList.add('hidden');
            if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT' || e.target.tagName === 'TEXTAREA')) {
                e.target.dataset.uasTouched = '1';
                liveValidate();
            }
        });
        mainForm.addEventListener('mouseover', function (e) {
            const ctrl = e.target && e.target.closest ? e.target.closest('[data-client-invalid="1"]') : null;
            const errEl = ctrl?.parentElement?.querySelector('[data-live-client-error]');
            if (errEl) errEl.classList.remove('hidden');
        });
        mainForm.addEventListener('mouseout', function (e) {
            const ctrl = e.target && e.target.closest ? e.target.closest('[data-client-invalid="1"]') : null;
            if (ctrl && document.activeElement !== ctrl) {
                const errEl = ctrl.parentElement?.querySelector('[data-live-client-error]');
                if (errEl) errEl.classList.add('hidden');
            }
        });

        mainForm.addEventListener('submit', function (e) {
            const issues = collectCreateValidationIssues({
                checkRequired: true,
                forceToast: true,
                tabs: getVisibleCreateTabKeys(),
            });
            if (issues.length > 0) {
                e.preventDefault();
                scrollToFirstInvalidField(issues[0].el);
                return false;
            }
            clearCreateDraft();
        });

        if (mainForm.dataset?.hasValidationErrors === '1') {
            removeFloatingValidationToast();
            setTimeout(() => scrollToFirstInvalidField(), 150);
        }

        document.querySelectorAll('#qualifications-list .qual-level-select').forEach(window.toggleBachelorGpaField);
        document.querySelectorAll('#qualifications-list .qual-univ-select').forEach(window.syncQualRowCountry);
        const jobClassSel = document.getElementById('job_classification');
        if (jobClassSel) {
            jobClassSel.addEventListener('change', () => {
                window.syncQualificationOptionsByTrack();
                window.validateFormBusinessRules({ checkRequired: false });
            });
        }
        window.syncQualificationOptionsByTrack();

        initIsoDateInputs(mainForm);
        initFullNameSuggestions(mainForm, liveValidate);
        initDuplicateChecks(liveValidate);
        initStaffOcr(mainForm);
        initEnterKeyNavigation(mainForm);
    }

    if (!window.__uasEmpCreateBound) {
        window.__uasEmpCreateBound = true;
        document.addEventListener('uas:page-load', () => {
            if (!document.getElementById('main-staff-form')) {
                removeFloatingValidationToast();
                clearCreateDraft();
                return;
            }
            initCreateEmployeePage();
        });
        document.addEventListener('click', (e) => {
            if (!document.getElementById('main-staff-form')) return;
            const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
            if (!link || link.target === '_blank' || link.hasAttribute('download')) return;
            const href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
            try {
                const targetUrl = new URL(link.href, window.location.origin);
                if (targetUrl.origin === window.location.origin && targetUrl.pathname !== window.location.pathname) {
                    clearCreateDraft();
                }
            } catch (_) {}
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCreateEmployeePage, { once: true });
    } else {
        initCreateEmployeePage();
    }
})();
