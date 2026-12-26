/**
 * Excel export progress indicator using streaming fetch + Blob download.
 * Uses delegated click listening so it works seamlessly across PJAX navigation.
 */

const CARD_ID = 'uas-excel-export-progress';
let activeController = null;
let autoHideTimer = null;
let prepTimer = null;

function formatBytes(bytes) {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 ك.ب';
    if (bytes < 1024) return `${bytes} ب`;
    const kb = bytes / 1024;
    if (kb < 1024) return `${kb.toFixed(1)} ك.ب`;
    return `${(kb / 1024).toFixed(2)} م.ب`;
}

function parseFilename(contentDisposition, fallback) {
    if (!contentDisposition) return fallback;
    const utf8Match = contentDisposition.match(/filename\*\s*=\s*UTF-8''([^;]+)/i);
    if (utf8Match?.[1]) {
        try {
            return decodeURIComponent(utf8Match[1].trim());
        } catch (_) {
            // Fall through to standard filename parsing
        }
    }
    const stdMatch = contentDisposition.match(/filename\s*=\s*"?([^";]+)"?/i);
    if (stdMatch?.[1]) {
        return stdMatch[1].trim();
    }
    return fallback;
}

function clearTimers() {
    if (autoHideTimer !== null) {
        clearTimeout(autoHideTimer);
        autoHideTimer = null;
    }
    if (prepTimer !== null) {
        clearInterval(prepTimer);
        prepTimer = null;
    }
}

function ensureCard() {
    let card = document.getElementById(CARD_ID);
    if (card) return card;

    card = document.createElement('div');
    card.id = CARD_ID;
    card.setAttribute('aria-live', 'polite');
    card.className = 'hidden fixed bottom-4 left-4 z-[9995] w-[min(370px,calc(100vw-2rem))] rounded-xl border border-primary/25 bg-white shadow-xl p-3 space-y-2 text-xs text-slate-800 print:hidden';
    card.innerHTML = `
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0 font-extrabold text-primary">
                <span data-exp-icon class="w-4 h-4 flex items-center justify-center shrink-0">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-primary/25 border-t-primary animate-spin"></span>
                </span>
                <span data-exp-title class="truncate">تصدير ملف Excel</span>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <span data-exp-percent class="font-mono font-extrabold text-slate-900">0%</span>
                <button type="button" data-exp-close title="إغلاق" aria-label="إغلاق"
                        class="w-6 h-6 inline-flex items-center justify-center rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-xs" aria-hidden="true"></i>
                </button>
            </div>
        </div>
        <div class="w-full h-2.5 bg-slate-100 border border-slate-200 rounded-full overflow-hidden"
             role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-exp-track>
            <div data-exp-bar class="h-full bg-primary transition-[width] duration-200 ease-out rounded-full" style="width: 0%;"></div>
        </div>
        <div class="flex items-center justify-between gap-2 text-2xs font-semibold text-slate-600">
            <span data-exp-status class="truncate">جارٍ تجهيز ملف Excel...</span>
            <div class="flex items-center gap-2 shrink-0">
                <span data-exp-meta class="font-mono text-slate-500"></span>
                <button type="button" data-exp-cancel
                        class="hidden px-2 py-0.5 rounded border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 font-bold cursor-pointer">
                    إلغاء
                </button>
            </div>
        </div>
    `;

    card.querySelector('[data-exp-close]')?.addEventListener('click', () => {
        if (activeController) {
            activeController.abort();
            activeController = null;
        }
        clearTimers();
        card.classList.add('hidden');
    });

    card.querySelector('[data-exp-cancel]')?.addEventListener('click', () => {
        if (activeController) {
            activeController.abort();
            activeController = null;
        }
    });

    document.body.appendChild(card);
    return card;
}

function setCardState(card, { percent, title, status, meta = '', tone = 'primary', showCancel = false }) {
    const clamped = Math.max(0, Math.min(100, Math.round(percent)));
    const bar = card.querySelector('[data-exp-bar]');
    const track = card.querySelector('[data-exp-track]');
    const pctEl = card.querySelector('[data-exp-percent]');
    const titleEl = card.querySelector('[data-exp-title]');
    const statusEl = card.querySelector('[data-exp-status]');
    const metaEl = card.querySelector('[data-exp-meta]');
    const iconEl = card.querySelector('[data-exp-icon]');
    const cancelBtn = card.querySelector('[data-exp-cancel]');

    if (bar) {
        bar.style.width = `${clamped}%`;
        bar.className = `h-full transition-[width] duration-200 ease-out rounded-full ${
            tone === 'success' ? 'bg-emerald-600' : tone === 'error' ? 'bg-rose-600' : 'bg-primary'
        }`;
    }
    if (track) track.setAttribute('aria-valuenow', String(clamped));
    if (pctEl) pctEl.textContent = `${clamped}%`;
    if (title && titleEl) {
        titleEl.textContent = title;
        titleEl.parentElement.className = `flex items-center gap-2 min-w-0 font-extrabold ${
            tone === 'success' ? 'text-emerald-700' : tone === 'error' ? 'text-rose-700' : 'text-primary'
        }`;
    }
    if (statusEl && status !== undefined) statusEl.textContent = status;
    if (metaEl && meta !== undefined) metaEl.textContent = meta;
    if (cancelBtn) cancelBtn.classList.toggle('hidden', !showCancel);

    card.classList.remove('border-primary/25', 'border-emerald-300', 'border-rose-300');
    card.classList.add(
        tone === 'success' ? 'border-emerald-300' : tone === 'error' ? 'border-rose-300' : 'border-primary/25'
    );

    if (iconEl) {
        if (tone === 'success') {
            iconEl.innerHTML = '<i class="fa-solid fa-circle-check text-emerald-600 text-sm" aria-hidden="true"></i>';
        } else if (tone === 'error') {
            iconEl.innerHTML = '<i class="fa-solid fa-circle-exclamation text-rose-600 text-sm" aria-hidden="true"></i>';
        } else {
            iconEl.innerHTML = '<span class="w-3.5 h-3.5 rounded-full border-2 border-primary/25 border-t-primary animate-spin"></span>';
        }
    }
}

function buildExportUrl(link) {
    const rawHref = link.getAttribute('href') || '';
    const url = new URL(rawHref, window.location.origin);

    if (link.getAttribute('data-custom-export-sync') === '1') {
        const checkedCols = Array.from(document.querySelectorAll('[data-custom-col-checkbox]:checked'))
            .map((cb) => cb.value)
            .filter(Boolean);
        url.searchParams.delete('masked');
        url.searchParams.delete('columns[]');
        url.searchParams.delete('columns');
        checkedCols.forEach((colKey) => {
            url.searchParams.append('columns[]', colKey);
        });
    }

    return url.toString();
}

function errorMessageForStatus(status) {
    if (status === 403) return 'تم رفض التصدير: لا تملك الصلاحية المطلوبة.';
    if (status === 404) return 'هذا التقرير غير متاح للتصدير بصيغة Excel.';
    if (status === 429) return 'تم تجاوز حد طلبات التصدير، يرجى الانتظار قليلاً.';
    return 'تعذر إنشاء ملف Excel، يرجى المحاولة مجدداً.';
}

async function runExcelExport(link) {
    if (activeController) {
        activeController.abort();
        activeController = null;
    }
    clearTimers();

    const exportLabel = link.getAttribute('data-export-label') || 'تصدير ملف Excel';
    const exportUrl = buildExportUrl(link);
    const card = ensureCard();
    card.classList.remove('hidden');

    const prevAriaBusy = link.getAttribute('aria-busy');
    link.setAttribute('aria-busy', 'true');
    link.classList.add('opacity-70', 'pointer-events-none');

    const controller = new AbortController();
    activeController = controller;

    let currentPct = 8;
    setCardState(card, {
        percent: currentPct,
        title: exportLabel,
        status: 'جارٍ تجهيز البيانات وبناء ملف Excel...',
        meta: '',
        tone: 'primary',
        showCancel: true,
    });

    prepTimer = setInterval(() => {
        if (currentPct < 36) {
            currentPct = Math.min(36, currentPct + Math.max(1, (38 - currentPct) * 0.14));
            setCardState(card, {
                percent: currentPct,
                status: 'جارٍ تجهيز البيانات وبناء ملف Excel...',
                showCancel: true,
            });
        }
    }, 180);

    try {
        const response = await fetch(exportUrl, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        });

        clearInterval(prepTimer);
        prepTimer = null;

        if (!response.ok) {
            throw new Error(errorMessageForStatus(response.status));
        }

        const totalBytes = parseInt(response.headers.get('Content-Length') || '0', 10);
        const rowCountHeader = response.headers.get('X-Export-Row-Count');
        const rowCountText = rowCountHeader !== null ? `${Number(rowCountHeader).toLocaleString('en-US')} سجل` : '';
        const filename = parseFilename(response.headers.get('Content-Disposition'), 'uas_report.xlsx');

        currentPct = Math.max(currentPct, 40);
        setCardState(card, {
            percent: currentPct,
            status: 'جارٍ تنزيل ملف Excel...',
            meta: rowCountText,
            showCancel: true,
        });

        let blob;
        if (response.body && typeof response.body.getReader === 'function') {
            const reader = response.body.getReader();
            const chunks = [];
            let received = 0;

            while (true) {
                const { done, value } = await reader.read();
                if (done) break;
                if (value) {
                    chunks.push(value);
                    received += value.byteLength;
                    const pct = totalBytes > 0
                        ? 40 + ((received / totalBytes) * 58)
                        : Math.min(92, currentPct + 8);
                    currentPct = Math.max(currentPct, pct);
                    const sizeMeta = totalBytes > 0
                        ? `${formatBytes(received)} / ${formatBytes(totalBytes)}`
                        : formatBytes(received);
                    setCardState(card, {
                        percent: currentPct,
                        status: rowCountText ? `جارٍ تنزيل الملف (${rowCountText})...` : 'جارٍ تنزيل الملف...',
                        meta: sizeMeta,
                        showCancel: true,
                    });
                }
            }

            blob = new Blob(chunks, {
                type: response.headers.get('Content-Type')
                    || 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            });
        } else {
            blob = await response.blob();
        }

        const downloadUrl = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = downloadUrl;
        anchor.download = filename;
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        setTimeout(() => URL.revokeObjectURL(downloadUrl), 4000);

        setCardState(card, {
            percent: 100,
            title: 'اكتمل تصدير Excel بنجاح',
            status: filename,
            meta: rowCountText ? `${rowCountText} • ${formatBytes(blob.size)}` : formatBytes(blob.size),
            tone: 'success',
            showCancel: false,
        });

        autoHideTimer = setTimeout(() => {
            card.classList.add('hidden');
        }, 4200);
    } catch (error) {
        clearTimers();
        if (error?.name === 'AbortError') {
            setCardState(card, {
                percent: 0,
                title: 'تم إلغاء التصدير',
                status: 'أُلغيت العملية بناءً على طلبك.',
                meta: '',
                tone: 'error',
                showCancel: false,
            });
            autoHideTimer = setTimeout(() => card.classList.add('hidden'), 2200);
        } else {
            setCardState(card, {
                percent: 100,
                title: 'فشل تصدير ملف Excel',
                status: error?.message || 'حدث خطأ غير متوقع أثناء التصدير.',
                meta: '',
                tone: 'error',
                showCancel: false,
            });
        }
    } finally {
        if (activeController === controller) {
            activeController = null;
        }
        if (prevAriaBusy === null) {
            link.removeAttribute('aria-busy');
        } else {
            link.setAttribute('aria-busy', prevAriaBusy);
        }
        link.classList.remove('opacity-70', 'pointer-events-none');
    }
}

document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }
    const link = event.target instanceof Element ? event.target.closest('a[data-excel-export]') : null;
    if (!link) return;
    event.preventDefault();
    void runExcelExport(link);
});
