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
    statusEl.classList.remove('hidden', 'text-sky-700', 'text-emerald-700', 'text-rose-700');
    statusEl.classList.add('inline-flex');

    const oldPre = box.querySelector('[data-decision-ocr-preview]');
    if (oldPre) oldPre.remove();

    if (mode === 'loading') {
        statusEl.classList.add('text-sky-700');
        statusEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>جارٍ قراءة القرار وتعبئة الحقول...</span>';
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

export function initDecisionOcr(onEmployeesMatched) {
    const form = document.getElementById('form-new-decision');
    if (!form || form.dataset.decisionOcrBound === '1') return;
    const ocrUrl = form.dataset.ocrUrl || '';
    if (!ocrUrl) return;
    form.dataset.decisionOcrBound = '1';

    form.addEventListener('click', (e) => {
        const trigger = e.target?.closest?.('[data-decision-ocr-trigger]');
        if (!trigger) return;
        const box = trigger.closest('[data-decision-ocr-box]');
        const input = box?.querySelector('[data-decision-ocr-input]');
        if (!input) return;
        input.value = '';
        input.click();
    });

    form.addEventListener('change', async (e) => {
        const fileInput = e.target?.closest?.('[data-decision-ocr-input]');
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) return;

        const file = fileInput.files[0];
        const box = fileInput.closest('[data-decision-ocr-box]');
        const trigger = box?.querySelector('[data-decision-ocr-trigger]');
        if (!box || !file) return;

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
                const err = data?.error || data?.message || 'تعذر قراءة وثيقة القرار عبر نموذج OCR.';
                renderDecisionOcrStatus(box, 'error', err, '');
                window.showUasToast?.(err, 'error', 4000);
                return;
            }

            const fields = data.fields || {};
            let filled = 0;

            if (fields.decision_type_id) {
                const sel = document.getElementById('new_dec_type_select');
                if (sel && Array.from(sel.options).some((o) => o.value === String(fields.decision_type_id))) {
                    sel.value = String(fields.decision_type_id);
                    filled += 1;
                }
            }
            ['issue_date', 'effective_start_date', 'effective_end_date'].forEach((name) => {
                const inp = form.querySelector(`input[name="${name}"]`);
                if (inp && fields[name]) {
                    inp.value = fields[name];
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

            // إرفاق الملف تلقائياً في حقل وثيقة القرار الموقعة
            const targetFileInp = form.querySelector('input[name="decision_file"]');
            if (targetFileInp) {
                try {
                    const dt = new DataTransfer();
                    dt.items.add(normalizeDecisionFile(file, data.detected_mime || file.type || ''));
                    targetFileInp.files = dt.files;
                } catch (_) {}
            }

            const msg = filled > 0
                ? `تمت تعبئة ${filled} حقل/عنصر وإرفاق الوثيقة`
                : 'تم إرفاق الوثيقة — لم تُطابق حقول تلقائياً';
            renderDecisionOcrStatus(box, 'success', msg, data.ocr_text || '');
            window.showUasToast?.(msg, 'success', 3500);
        } catch (_) {
            const netErr = 'تعذر الاتصال بالخادم أثناء تحليل القرار.';
            renderDecisionOcrStatus(box, 'error', netErr, '');
            window.showUasToast?.(netErr, 'error', 4000);
        } finally {
            if (trigger) {
                trigger.disabled = false;
                trigger.classList.remove('opacity-60', 'pointer-events-none');
            }
        }
    });
}
