<div class="relative z-[9950] shrink-0" id="header-alerts-wrapper" style="z-index: 9960;"
     data-csrf="{{ csrf_token() }}"
     data-summary-url="{{ route('alerts.summary') }}"
     data-scan-url="{{ route('alerts.scan') }}"
     data-dismiss-url="{{ route('alerts.dismiss') }}"
     data-reset-url="{{ route('alerts.reset') }}">
    <button type="button"
            onclick="toggleHeaderAlerts()"
            id="header-alerts-toggle"
            class="relative w-8 h-8 rounded-full border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 hover:text-primary flex items-center justify-center transition cursor-pointer"
            title="التنبيهات والإشعارات التشغيلية (0)">
        <i class="fa-regular fa-bell text-sm"></i>
        <span id="header-alerts-badge"
              class="hidden absolute -top-1 -left-1 min-w-[17px] h-4 px-1 rounded-full bg-rose-600 text-white font-mono text-[10px] font-black flex items-center justify-center shadow-xs">
            0
        </span>
    </button>

    {{-- نافذة/نموذج التنبيهات العائمة داخل حدود الشاشة --}}
    <div id="header-alerts-popover"
         style="z-index: 9970;"
         class="hidden fixed bottom-2 right-[70px] left-2 sm:inset-x-auto sm:absolute sm:bottom-full sm:top-auto sm:right-0 sm:left-auto sm:mb-1.5 sm:w-80 max-w-[calc(100vw-1rem)] bg-white border border-slate-200 rounded-lg shadow-xl z-[9960] overflow-hidden text-xs">
        <div class="bg-slate-50 text-slate-800 px-3.5 py-2.5 flex items-center justify-between border-b border-slate-200">
            <div class="flex items-center gap-2">
                <i class="fa-regular fa-bell text-primary text-xs"></i>
                <span class="font-bold text-xs">التنبيهات</span>
                <span id="header-alerts-count-badge" class="bg-slate-200/80 text-slate-700 font-mono text-[10px] px-1.5 py-0.5 rounded font-bold">0</span>
            </div>
            <div class="flex items-center gap-1.5">
                <form method="POST" action="{{ route('alerts.scan') }}" class="inline" data-alert-ajax>
                    @csrf
                    <button type="submit" class="text-[11px] bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-0.5 rounded font-semibold cursor-pointer transition" title="تحديث">
                        <i class="fa-solid fa-rotate text-[10px]"></i>
                    </button>
                </form>
                <button type="button" onclick="toggleHeaderAlerts()" class="text-slate-400 hover:text-slate-700 px-1 font-bold cursor-pointer" aria-label="إغلاق">&times;</button>
            </div>
        </div>

        <div id="header-alerts-list" class="max-h-72 overflow-y-auto divide-y divide-slate-100">
            <div class="p-6 text-center text-slate-400">
                <i class="fa-regular fa-circle-check text-xl text-emerald-500 mb-1 block"></i>
                <p class="font-semibold text-slate-600">لا توجد تنبيهات حالياً</p>
            </div>
        </div>

        <div class="bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex items-center justify-between gap-2 text-[11px] text-slate-500">
            <div id="header-alerts-footer-actions" class="flex items-center gap-2"></div>
        </div>
    </div>
</div>

@once
<script nonce="{{ $cspNonce ?? '' }}">
    (function () {
        if (window.__uasHeaderAlertsAsyncBound) return;
        window.__uasHeaderAlertsAsyncBound = true;

        let lastFetchedAt = 0;
        let inflightPromise = null;

        function renderAlertTone(severity) {
            if (severity === 'danger') return { dot: 'bg-rose-600' };
            if (severity === 'warning') return { dot: 'bg-amber-500' };
            return { dot: 'bg-sky-600' };
        }

        function renderHeaderAlertsSummary(data) {
            const wrapper = document.getElementById('header-alerts-wrapper');
            const listEl = document.getElementById('header-alerts-list');
            const footerActions = document.getElementById('header-alerts-footer-actions');
            const badgeEl = document.getElementById('header-alerts-badge');
            const countBadgeEl = document.getElementById('header-alerts-count-badge');
            const toggleBtn = document.getElementById('header-alerts-toggle');
            if (!wrapper || !listEl || !data || typeof data !== 'object') return;

            const csrf = wrapper.getAttribute('data-csrf') || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const dismissUrl = wrapper.getAttribute('data-dismiss-url') || '/alerts/dismiss';
            const resetUrl = wrapper.getAttribute('data-reset-url') || '/alerts/reset';
            const unread = Number(data.unread_count || 0);
            const dismissed = Number(data.dismissed_count || 0);

            if (badgeEl) {
                badgeEl.textContent = unread > 99 ? '99+' : String(unread);
                badgeEl.classList.toggle('hidden', unread <= 0);
            }
            if (countBadgeEl) countBadgeEl.textContent = String(unread);
            if (toggleBtn) toggleBtn.title = `التنبيهات والإشعارات التشغيلية (${unread})`;

            listEl.innerHTML = '';
            const alerts = Array.isArray(data.alerts) ? data.alerts : [];
            if (alerts.length === 0) {
                const emptyBox = document.createElement('div');
                emptyBox.className = 'p-6 text-center text-slate-400';
                emptyBox.innerHTML = '<i class="fa-regular fa-circle-check text-xl text-emerald-500 mb-1 block"></i>'
                    + '<p class="font-semibold text-slate-600">لا توجد تنبيهات حالياً</p>';
                listEl.appendChild(emptyBox);
            } else {
                alerts.forEach(function (alert) {
                    const tone = renderAlertTone(alert.severity);
                    const row = document.createElement('div');
                    row.className = 'px-3.5 py-2.5 hover:bg-slate-50 transition flex items-start justify-between gap-2';

                    const body = document.createElement('div');
                    body.className = 'flex items-start gap-2 min-w-0 flex-1';

                    const dot = document.createElement('span');
                    dot.className = `w-1.5 h-1.5 rounded-full ${tone.dot} mt-1.5 shrink-0`;

                    const textWrap = document.createElement('div');
                    textWrap.className = 'min-w-0 flex-1';

                    const link = document.createElement('a');
                    link.href = alert.url || '#';
                    link.className = 'font-semibold text-slate-800 hover:text-primary hover:underline block truncate leading-snug';
                    link.title = alert.title || '';
                    link.textContent = alert.title || '';

                    const summary = document.createElement('p');
                    summary.className = 'text-[11px] text-slate-500 mt-0.5 truncate leading-snug';
                    summary.title = alert.summary || '';
                    summary.textContent = alert.summary || '';

                    textWrap.appendChild(link);
                    textWrap.appendChild(summary);
                    body.appendChild(dot);
                    body.appendChild(textWrap);

                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = dismissUrl;
                    form.className = 'shrink-0';
                    form.setAttribute('data-alert-ajax', '');

                    const tok = document.createElement('input');
                    tok.type = 'hidden';
                    tok.name = '_token';
                    tok.value = csrf;

                    const keyIn = document.createElement('input');
                    keyIn.type = 'hidden';
                    keyIn.name = 'alert_key';
                    keyIn.value = alert.alert_key || '';

                    const btn = document.createElement('button');
                    btn.type = 'submit';
                    btn.className = 'text-slate-400 hover:text-slate-700 px-1 py-0.5 text-[11px] cursor-pointer';
                    btn.title = 'إخفاء';
                    btn.innerHTML = '<i class="fa-solid fa-xmark"></i>';

                    form.appendChild(tok);
                    form.appendChild(keyIn);
                    form.appendChild(btn);

                    row.appendChild(body);
                    row.appendChild(form);
                    listEl.appendChild(row);
                });
            }

            if (footerActions) {
                footerActions.innerHTML = '';
                if (unread > 0) {
                    const fAll = document.createElement('form');
                    fAll.method = 'POST';
                    fAll.action = dismissUrl;
                    fAll.className = 'inline';
                    fAll.setAttribute('data-alert-ajax', '');
                    fAll.innerHTML = `<input type="hidden" name="_token" value="${csrf}"><input type="hidden" name="alert_key" value="__all__">`
                        + '<button type="submit" class="text-slate-600 hover:text-primary font-semibold cursor-pointer">تجاهل الكل</button>';
                    footerActions.appendChild(fAll);
                }
                if (dismissed > 0) {
                    const fReset = document.createElement('form');
                    fReset.method = 'POST';
                    fReset.action = resetUrl;
                    fReset.className = 'inline';
                    fReset.setAttribute('data-alert-ajax', '');
                    fReset.innerHTML = `<input type="hidden" name="_token" value="${csrf}">`
                        + `<button type="submit" class="text-primary hover:underline font-semibold cursor-pointer">إظهار المخفي (${dismissed})</button>`;
                    footerActions.appendChild(fReset);
                }
            }
        }

        function fetchHeaderAlertsSummary(force) {
            const wrapper = document.getElementById('header-alerts-wrapper');
            const summaryUrl = wrapper?.getAttribute('data-summary-url');
            if (!wrapper || !summaryUrl) return;

            const now = Date.now();
            if (!force && lastFetchedAt && (now - lastFetchedAt) < 15000) {
                return;
            }
            if (inflightPromise) return;

            inflightPromise = fetch(summaryUrl, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            })
                .then(function (res) {
                    if (!res.ok) return null;
                    return res.json();
                })
                .then(function (data) {
                    if (data) {
                        lastFetchedAt = Date.now();
                        renderHeaderAlertsSummary(data);
                    }
                })
                .catch(function () {})
                .finally(function () {
                    inflightPromise = null;
                });
        }

        function scheduleHeaderAlertsFetch(force) {
            if (typeof window.requestIdleCallback === 'function') {
                window.requestIdleCallback(function () {
                    fetchHeaderAlertsSummary(force);
                }, { timeout: 1200 });
            } else {
                setTimeout(function () {
                    fetchHeaderAlertsSummary(force);
                }, 150);
            }
        }

        document.addEventListener('uas:page-load', function (e) {
            scheduleHeaderAlertsFetch(Boolean(e?.detail?.pjax));
        });

        if (document.readyState !== 'loading') {
            scheduleHeaderAlertsFetch(false);
        }
    })();
</script>
@endonce
