/**
 * وحدة مستقلة لقراءة الوثائق المرفوعة عبر نموذج OCR وتعبئة حقول القسم المرتبط وإدراج الوثيقة تلقائياً.
 * منفصلة عن نظام المساعد الذكي المركزي.
 */

function setSelectIfValid(selectEl, value) {
    if (!selectEl || selectEl.disabled || !value) return false;
    const target = String(value);
    const opt = Array.from(selectEl.options).find((o) => o.value === target && !o.disabled);
    if (!opt) return false;
    selectEl.value = target;
    return true;
}

function setInputIfValue(el, value) {
    if (!el || el.disabled || value === undefined || value === null || String(value).trim() === '') return false;
    el.value = String(value).trim();
    return true;
}

function applyPersonalFields(mainForm, fields) {
    let count = 0;
    const map = [
        ['full_name_ar', 'full_name_ar'],
        ['employee_number', 'employee_number_input'],
        ['national_id', 'national_id'],
        ['date_of_birth', 'date_of_birth'],
        ['place_of_birth', 'place_of_birth'],
        ['phone_number', 'phone_number'],
        ['email', 'email'],
        ['address', 'address'],
    ];
    map.forEach(([key, domId]) => {
        if (setInputIfValue(document.getElementById(domId), fields[key])) count += 1;
    });
    if (setSelectIfValid(document.getElementById('gender'), fields.gender)) count += 1;
    return count;
}

function applyQualificationRowFields(row, fields) {
    if (!row) return 0;
    let count = 0;

    const levelSel = row.querySelector('select[name*="[qualification_level_id]"]');
    if (setSelectIfValid(levelSel, fields.qualification_level_id)) {
        count += 1;
        window.toggleBachelorGpaField?.(levelSel);
    }

    const specSel = row.querySelector('select[name*="[specialization_id]"]');
    if (setSelectIfValid(specSel, fields.qualification_specialization_id)) count += 1;

    const univSel = row.querySelector('select[name*="[university_id]"]');
    if (setSelectIfValid(univSel, fields.university_id)) {
        count += 1;
        window.syncQualRowCountry?.(univSel);
    }

    const gradInp = row.querySelector('input[name*="[graduation_date]"]');
    if (setInputIfValue(gradInp, fields.graduation_date)) count += 1;

    const gradeSel = row.querySelector('select[name*="[qualification_grade_id]"]');
    if (setSelectIfValid(gradeSel, fields.qualification_grade_id)) count += 1;

    return count;
}

function applyEmploymentFields(mainForm, fields) {
    let count = 0;

    if (fields.staff_type) {
        const radio = mainForm.querySelector(`input[name="staff_type"][value="${fields.staff_type}"]`);
        if (radio && !radio.disabled) {
            radio.checked = true;
            window.handleStaffTypeChange?.(fields.staff_type);
            count += 1;
        }
    }

    const facultySel = document.getElementById('create_faculty_select');
    const deptSel = document.getElementById('create_dept_select');
    if (facultySel && fields.faculty_id && setSelectIfValid(facultySel, fields.faculty_id)) {
        count += 1;
        window.filterCreateDeptSelect?.();
    }
    if (deptSel && fields.organizational_unit_id) {
        if (setSelectIfValid(deptSel, fields.organizational_unit_id)) {
            count += 1;
        } else if (facultySel) {
            facultySel.value = '';
            window.filterCreateDeptSelect?.();
            if (setSelectIfValid(deptSel, fields.organizational_unit_id)) count += 1;
        }
    }

    ['first_appointment_date', 'unit_start_date', 'start_date', 'decision_number', 'academic_appointment_date', 'admin_appointment_date']
        .forEach((id) => {
            if (setInputIfValue(document.getElementById(id), fields[id])) count += 1;
        });

    ['job_title_id', 'job_position_id'].forEach((id) => {
        if (setSelectIfValid(document.getElementById(id), fields[id])) count += 1;
    });

    if (setSelectIfValid(mainForm.querySelector('select[name="rank_histories[0][academic_rank_id]"]'), fields.academic_rank_id)) count += 1;
    if (setInputIfValue(mainForm.querySelector('input[name="rank_histories[0][start_date]"]'), fields.academic_rank_date)) count += 1;
    if (setSelectIfValid(mainForm.querySelector('select[name="grade_histories[0][job_grade_id]"]'), fields.job_grade_id)) count += 1;
    if (setInputIfValue(mainForm.querySelector('input[name="grade_histories[0][start_date]"]'), fields.grade_start_date)) count += 1;

    return count;
}

function normalizeFileForArchive(file, detectedMime) {
    const extByMime = {
        'application/pdf': '.pdf',
        'image/jpeg': '.jpg',
        'image/png': '.png',
    };
    const targetExt = extByMime[detectedMime];
    if (!targetExt) return null;

    const currentName = file.name || 'document';
    if (currentName.toLowerCase().endsWith(targetExt) || (targetExt === '.jpg' && currentName.toLowerCase().endsWith('.jpeg'))) {
        return file;
    }
    const base = currentName.replace(/\.[^.]+$/, '');
    try {
        return new File([file], `${base}${targetExt}`, { type: detectedMime });
    } catch (_) {
        return file;
    }
}

function attachAutoDocument(mainForm, box, file, fields, scope, detectedMime) {
    const container = document.getElementById('ocr-auto-documents-container');
    if (!container || !file) return null;

    const normalizedFile = normalizeFileForArchive(file, detectedMime || file.type || '');
    if (!normalizedFile) return null;

    // استبدال الوثيقة السابقة المرتبطة بنفس الصندوق إن وُجدت
    if (box.dataset.ocrDocSlotId) {
        const prev = container.querySelector(`[data-ocr-doc-slot="${box.dataset.ocrDocSlotId}"]`);
        if (prev) prev.remove();
    }

    const nextIdx = parseInt(container.dataset.nextDocIndex || '100', 10);
    container.dataset.nextDocIndex = String(nextIdx + 1);
    const slotId = `slot_${nextIdx}`;
    box.dataset.ocrDocSlotId = slotId;

    const slot = document.createElement('div');
    slot.dataset.ocrDocSlot = slotId;

    const defaultTitle = scope === 'personal'
        ? 'البطاقة الشخصية / الهوية'
        : (scope === 'qualification' ? 'وثيقة المؤهل العلمي' : 'قرار التعيين / المباشرة');

    const typeInput = document.createElement('input');
    typeInput.type = 'hidden';
    typeInput.name = `documents[${nextIdx}][document_type_id]`;
    typeInput.value = fields.document_type_id || '';

    const titleInput = document.createElement('input');
    titleInput.type = 'hidden';
    titleInput.name = `documents[${nextIdx}][document_title]`;
    titleInput.value = fields.document_title || defaultTitle;

    const fileInput = document.createElement('input');
    fileInput.type = 'file';
    fileInput.name = `documents[${nextIdx}][document_file]`;
    try {
        const dt = new DataTransfer();
        dt.items.add(normalizedFile);
        fileInput.files = dt.files;
    } catch (_) {
        return null;
    }

    slot.append(typeInput, titleInput, fileInput);
    container.appendChild(slot);
    return slotId;
}

function renderStatus(box, mode, message, slotId, ocrText) {
    const statusEl = box.querySelector('[data-ocr-status]');
    if (!statusEl) return;

    statusEl.innerHTML = '';
    statusEl.classList.remove('hidden', 'text-sky-700', 'text-emerald-700', 'text-rose-700');
    statusEl.classList.add('inline-flex');

    const oldPreview = box.querySelector('[data-ocr-text-preview]');
    if (oldPreview) oldPreview.remove();

    if (mode === 'loading') {
        statusEl.classList.add('text-sky-700');
        statusEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>جارٍ قراءة الوثيقة وتعبئة الحقول...</span>';
        return;
    }

    if (mode === 'error') {
        statusEl.classList.add('text-rose-700');
        const icon = document.createElement('i');
        icon.className = 'fa-solid fa-triangle-exclamation';
        const span = document.createElement('span');
        span.textContent = message;
        statusEl.append(icon, span);
        return;
    }

    statusEl.classList.add('text-emerald-700');
    const icon = document.createElement('i');
    icon.className = 'fa-solid fa-circle-check';
    const span = document.createElement('span');
    span.textContent = message;
    statusEl.append(icon, span);

    if (ocrText && ocrText.trim() !== '') {
        const viewBtn = document.createElement('button');
        viewBtn.type = 'button';
        viewBtn.className = 'text-primary hover:underline mr-1 cursor-pointer';
        viewBtn.textContent = 'عرض النص';
        const pre = document.createElement('pre');
        pre.dataset.ocrTextPreview = '1';
        pre.className = 'hidden w-full mt-2 p-2 bg-white border border-slate-200 rounded-lg text-2xs text-slate-700 whitespace-pre-wrap max-h-36 overflow-y-auto font-sans';
        pre.dir = 'auto';
        pre.textContent = ocrText;
        box.appendChild(pre);
        viewBtn.addEventListener('click', () => {
            const isHidden = pre.classList.toggle('hidden');
            viewBtn.textContent = isHidden ? 'عرض النص' : 'إخفاء النص';
        });
        statusEl.appendChild(viewBtn);
    }

    if (slotId) {
        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'text-rose-600 hover:underline mr-1 cursor-pointer';
        removeBtn.textContent = 'إزالة';
        removeBtn.addEventListener('click', () => {
            const container = document.getElementById('ocr-auto-documents-container');
            const slotEl = container?.querySelector(`[data-ocr-doc-slot="${slotId}"]`);
            if (slotEl) slotEl.remove();
            delete box.dataset.ocrDocSlotId;
            statusEl.classList.add('hidden');
            statusEl.classList.remove('inline-flex');
            statusEl.innerHTML = '';
        });
        statusEl.appendChild(removeBtn);
    }
}

export function initStaffOcr(mainForm) {
    if (!mainForm || mainForm.dataset.staffOcrBound === '1') return;
    const ocrUrl = mainForm.dataset.ocrUrl || '';
    if (!ocrUrl) return;
    mainForm.dataset.staffOcrBound = '1';

    mainForm.addEventListener('click', (e) => {
        const trigger = e.target?.closest?.('[data-ocr-trigger]');
        if (!trigger) return;
        const box = trigger.closest('[data-ocr-box]');
        const fileInput = box?.querySelector('[data-ocr-file-input]');
        if (!fileInput) return;
        fileInput.value = '';
        fileInput.click();
    });

    mainForm.addEventListener('change', async (e) => {
        const fileInput = e.target?.closest?.('[data-ocr-file-input]');
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) return;

        const file = fileInput.files[0];
        const box = fileInput.closest('[data-ocr-box]');
        const trigger = box?.querySelector('[data-ocr-trigger]');
        const scope = fileInput.getAttribute('data-ocr-file-input') || 'all';
        if (!box || !file) return;

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || mainForm.querySelector('input[name="_token"]')?.value
            || '';

        const formData = new FormData();
        formData.append('document', file);
        formData.append('scope', scope);

        if (trigger) {
            trigger.disabled = true;
            trigger.classList.add('opacity-60', 'pointer-events-none');
        }
        renderStatus(box, 'loading', '', null);

        try {
            const resp = await fetch(ocrUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: formData,
            });
            const data = await resp.json().catch(() => ({}));
            if (!resp.ok || !data.ok) {
                const slotId = attachAutoDocument(mainForm, box, file, {}, scope, file.type || '');
                const isUnavailable = Boolean(data?.ai_unavailable) || [502, 503, 504].includes(resp.status);
                const msg = isUnavailable
                    ? `تم إرفاق الوثيقة مباشرةً (${file.name}) — خدمة الذكاء الاصطناعي غير متاحة حالياً`
                    : `تم إرفاق الوثيقة مباشرةً (${file.name}) — تعذر التحليل التلقائي`;
                renderStatus(box, 'success', msg, slotId, '');
                window.showUasToast?.(msg, 'info', 3500);
                return;
            }

            const fields = data.fields || {};
            let filled = 0;
            if (scope === 'personal') {
                filled = applyPersonalFields(mainForm, fields);
            } else if (scope === 'qualification') {
                filled = applyQualificationRowFields(box.closest('.repeater-row'), fields);
            } else if (scope === 'employment') {
                filled = applyEmploymentFields(mainForm, fields);
            }

            const slotId = attachAutoDocument(mainForm, box, file, fields, scope, data.detected_mime);
            window.validateFormBusinessRules?.({ checkRequired: false });

            const summary = filled > 0
                ? `تمت تعبئة ${filled} حقل وإدراج: ${file.name}`
                : `تمت قراءة الوثيقة وإدراجها (${file.name}) — لم يُطابق حقل تلقائياً`;
            renderStatus(box, 'success', summary, slotId, data.ocr_text || '');
            window.showUasToast?.(summary, 'success', 3500);
        } catch (_) {
            const slotId = attachAutoDocument(mainForm, box, file, {}, scope, file.type || '');
            const msg = `تم إرفاق الوثيقة مباشرةً (${file.name}) — خدمة الذكاء الاصطناعي غير متاحة حالياً`;
            renderStatus(box, 'success', msg, slotId, '');
            window.showUasToast?.(msg, 'info', 3500);
        } finally {
            if (trigger) {
                trigger.disabled = false;
                trigger.classList.remove('opacity-60', 'pointer-events-none');
            }
        }
    });
}
