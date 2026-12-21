/**
 * وحدة مستقلة لقراءة وثيقة القرار الإداري عبر نموذج OCR وتعبئة حقول واجهة إضافة قرار.
 */

function normalizeDecisionFile(file, detectedMime) {
    const extByMime = {
        'application/pdf': '.pdf',
        'image/jpeg': '.jpg',
        'image/png': '.png',
    };
    const targetExt = extByMime[detectedMime];
    if (!targetExt) return file;

    const currentName = file.name || 'decision';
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

function renderDecisionOcrStatus(box, mode, message, ocrText) {
    const statusEl = box.querySelector('[data-decision-ocr-status]');
    if (!statusEl) return;

    statusEl.innerHTML = '';
    statusEl.classList.remove('hidden', 'text-primary', 'text-emerald-700', 'text-amber-700', 'text-rose-700');
    statusEl.classList.add('inline-flex');

    const oldPre = box.querySelector('[data-decision-ocr-preview]');
    if (oldPre) oldPre.remove();

    if (mode === 'loading') {
        statusEl.classList.add('text-primary');
        statusEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>جارٍ قراءة القرار وتعبئة الحقول...</span>';
        return;
    }

    if (mode === 'fallback') {
        statusEl.classList.add('text-amber-700');
        const icon = document.createElement('i');
        icon.className = 'fa-solid fa-circle-info';
        const span = document.createElement('span');
        span.textContent = message;
        statusEl.append(icon, span);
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
        pre.dataset.decisionOcrPreview = '1';
        pre.className = 'hidden w-full mt-1.5 p-2 bg-white border border-slate-200 rounded-md text-2xs text-slate-700 whitespace-pre-wrap max-h-32 overflow-y-auto font-sans';
        pre.dir = 'auto';
        pre.textContent = ocrText;
        box.appendChild(pre);
        viewBtn.addEventListener('click', () => {
            const isHidden = pre.classList.toggle('hidden');
            viewBtn.textContent = isHidden ? 'عرض النص' : 'إخفاء النص';
        });
        statusEl.appendChild(viewBtn);
    }
}

function updateSelectedFileBadge(box, file) {
    const nameText = box?.querySelector('[data-decision-file-name-text]');
    const nameWrap = box?.querySelector('[data-decision-file-name]');
    const btnLabel = box?.querySelector('[data-decision-file-label]');
    const fileIcon = nameWrap?.querySelector('i');

    if (file) {
        if (nameText) nameText.textContent = file.name || 'ملف مرفق';
        if (nameWrap) {
            nameWrap.classList.remove('text-slate-500', 'border-slate-200');
            nameWrap.classList.add('text-emerald-800', 'border-emerald-200', 'bg-emerald-50/70');
        }
        if (fileIcon) {
            fileIcon.className = 'fa-solid fa-circle-check text-emerald-600 shrink-0';
        }
        if (btnLabel) btnLabel.textContent = 'تغيير وثيقة القرار';
    } else {
        if (nameText) nameText.textContent = 'لم يتم اختيار ملف';
        if (nameWrap) {
            nameWrap.classList.add('text-slate-500', 'border-slate-200');
            nameWrap.classList.remove('text-emerald-800', 'border-emerald-200', 'bg-emerald-50/70');
        }
        if (fileIcon) {
            fileIcon.className = 'fa-regular fa-file text-slate-400 shrink-0';
        }
    }
}

export function initDecisionOcr(onEmployeesMatched) {
    const form = document.getElementById('form-new-decision');
    if (!form || form.dataset.decisionOcrBound === '1') return;
    const ocrUrl = form.dataset.ocrUrl || '';
    form.dataset.decisionOcrBound = '1';

    form.addEventListener('click', (e) => {
        const trigger = e.target?.closest?.('[data-decision-file-trigger], [data-decision-ocr-trigger]');
        if (!trigger) return;
        const box = trigger.closest('[data-decision-ocr-box]');
        const input = box?.querySelector('[data-decision-file-input], [data-decision-ocr-input]');
        if (!input) return;
        input.click();
    });

    form.addEventListener('change', async (e) => {
        const fileInput = e.target?.closest?.('[data-decision-file-input], [data-decision-ocr-input]');
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
            const emptyBox = fileInput?.closest?.('[data-decision-ocr-box]');
            if (emptyBox) updateSelectedFileBadge(emptyBox, null);
            return;
        }

        const file = fileInput.files[0];
        const box = fileInput.closest('[data-decision-ocr-box]');
        const trigger = box?.querySelector('[data-decision-file-trigger], [data-decision-ocr-trigger]');
        if (!box || !file) return;

        // 1. إسناد وعرض الملف المرفق فوراً (يضمن عمل الزر دائماً حتى بدون AI)
        updateSelectedFileBadge(box, file);

        // إذا لم يكن مسار OCR مفعّلاً (مثل وضع التعديل أو غياب الصلاحية) نكتفي بالإرفاق المباشر
        if (!ocrUrl) {
            renderDecisionOcrStatus(box, 'success', 'تم إرفاق الوثيقة بنجاح', '');
            return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || form.querySelector('input[name="_token"]')?.value
            || '';

        const formData = new FormData();
        formData.append('document', file);

        if (trigger) {
            trigger.disabled = true;
            trigger.classList.add('opacity-60', 'pointer-events-none');
        }
        renderDecisionOcrStatus(box, 'loading', '', '');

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
                const isUnavailable = Boolean(data?.ai_unavailable) || [502, 503, 504].includes(resp.status);
                const msg = isUnavailable
                    ? 'تم إرفاق الوثيقة مباشرةً — خدمة الذكاء الاصطناعي غير متاحة حالياً'
                    : 'تم إرفاق الوثيقة مباشرةً (تعذر التحليل التلقائي)';
                renderDecisionOcrStatus(box, 'fallback', msg, '');
                window.showUasToast?.(msg, 'info', 3500);
                return;
            }

            const fields = data.fields || {};
            let filled = 0;

            if (fields.decision_type_id) {
                const sel = document.getElementById('new_dec_type_select');
                if (sel && Array.from(sel.options).some((o) => o.value === String(fields.decision_type_id))) {
                    sel.value = String(fields.decision_type_id);
                    sel.dispatchEvent(new Event('change', { bubbles: true }));
                    filled += 1;
                }
            }
            ['issue_date', 'effective_start_date', 'effective_end_date'].forEach((name) => {
                const inp = form.querySelector(`input[name="${name}"]`);
                if (inp && fields[name]) {
                    inp.value = fields[name];
                    inp.dispatchEvent(new Event('change', { bubbles: true }));
                    filled += 1;
                }
            });
            if (fields.statement) {
                const stmt = form.querySelector('textarea[name="statement"]');
                if (stmt) {
                    stmt.value = fields.statement;
                    filled += 1;
                }
            }

            const emps = Array.isArray(data.employees) ? data.employees : [];
            if (emps.length > 0 && typeof onEmployeesMatched === 'function') {
                onEmployeesMatched(emps);
                filled += emps.length;
            }

            // توحيد امتداد الملف المرفق إذا اختلف عن MIME المكتشف
            const targetFileInp = form.querySelector('input[name="decision_file"]');
            if (targetFileInp && data.detected_mime) {
                const normalized = normalizeDecisionFile(file, data.detected_mime);
                if (normalized !== file) {
                    try {
                        const dt = new DataTransfer();
                        dt.items.add(normalized);
                        targetFileInp.files = dt.files;
                        updateSelectedFileBadge(box, normalized);
                    } catch (_) {}
                }
            }

            const msg = filled > 0
                ? `تم التحليل وتعبئة ${filled} حقل/عنصر وإرفاق الوثيقة`
                : 'تم إرفاق الوثيقة — لم تُطابق حقول تلقائياً';
            renderDecisionOcrStatus(box, 'success', msg, data.ocr_text || '');
            window.showUasToast?.(msg, 'success', 3500);
        } catch (_) {
            const fallbackMsg = 'تم إرفاق الوثيقة مباشرةً — خدمة الذكاء الاصطناعي غير متاحة حالياً';
            renderDecisionOcrStatus(box, 'fallback', fallbackMsg, '');
            window.showUasToast?.(fallbackMsg, 'info', 3500);
        } finally {
            if (trigger) {
                trigger.disabled = false;
                trigger.classList.remove('opacity-60', 'pointer-events-none');
            }
        }
    });
}
