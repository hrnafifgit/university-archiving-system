/**
 * Shared offline client helpers across authentication, workspace, and report layouts.
 */
window.openModal = window.openModal || function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('hidden');
};

window.closeModal = window.closeModal || function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('hidden');
};

window.togglePasswordVisibility = window.togglePasswordVisibility || function (inputId = 'password', iconId = 'toggle-icon') {
    const pwd = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (!pwd) return;

    const reveal = pwd.type === 'password';
    pwd.type = reveal ? 'text' : 'password';

    if (icon) {
        icon.classList.toggle('fa-eye', !reveal);
        icon.classList.toggle('fa-eye-slash', reveal);
    }
};

window.toggleHeaderAlerts = window.toggleHeaderAlerts || function () {
    const panel = document.getElementById('header-alerts-popover');
    if (panel) panel.classList.toggle('hidden');
};

if (!window.__uasCoreBound) {
    window.__uasCoreBound = true;

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[data-modal-backdrop]:not(.hidden)').forEach(function (modal) {
                modal.classList.add('hidden');
            });
            const alertPanel = document.getElementById('header-alerts-popover');
            if (alertPanel) alertPanel.classList.add('hidden');
        }
    });

    document.addEventListener('click', function (e) {
        const backdropId = e.target && e.target.getAttribute ? e.target.getAttribute('data-modal-backdrop') : null;
        if (backdropId) {
            window.closeModal(backdropId);
        }

        const alertsWrapper = document.getElementById('header-alerts-wrapper');
        const alertsPopover = document.getElementById('header-alerts-popover');
        if (alertsWrapper && alertsPopover && !alertsPopover.classList.contains('hidden') && !alertsWrapper.contains(e.target)) {
            alertsPopover.classList.add('hidden');
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('input[data-auto-filter]').forEach(function (input) {
            let timer = null;
            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    if (input.value !== input.defaultValue && input.form) {
                        input.form.submit();
                    }
                }, 450);
            });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    clearTimeout(timer);
                    if (input.form) input.form.submit();
                }
            });
        });
    });

    function renderAlertTone(severity) {
        if (severity === 'danger') return { dot: 'bg-rose-600', text: 'text-rose-800' };
        if (severity === 'warning') return { dot: 'bg-amber-500', text: 'text-amber-800' };
        return { dot: 'bg-sky-600', text: 'text-slate-800' };
    }

    function renderAlertsState(data) {
        const wrapper = document.getElementById('header-alerts-wrapper');
        const listEl = document.getElementById('header-alerts-list');
        const footerActions = document.getElementById('header-alerts-footer-actions');
        const badgeEl = document.getElementById('header-alerts-badge');
        const countBadgeEl = document.getElementById('header-alerts-count-badge');
        const toggleBtn = document.getElementById('header-alerts-toggle');
        if (!wrapper || !listEl) return;

        const csrf = wrapper.getAttribute('data-csrf') || '';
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
                btn.title = 'إخفاء التنبيه';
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
                const allForm = document.createElement('form');
                allForm.method = 'POST';
                allForm.action = dismissUrl;
                allForm.className = 'inline';
                allForm.setAttribute('data-alert-ajax', '');
                allForm.innerHTML = `<input type="hidden" name="_token" value="${csrf}"><input type="hidden" name="alert_key" value="__all__">`
                    + '<button type="submit" class="text-slate-600 hover:text-primary font-bold cursor-pointer">تجاهل الكل</button>';
                footerActions.appendChild(allForm);
            }
            if (dismissed > 0) {
                const resForm = document.createElement('form');
                resForm.method = 'POST';
                resForm.action = resetUrl;
                resForm.className = 'inline';
                resForm.setAttribute('data-alert-ajax', '');
                const resBtn = document.createElement('button');
                resBtn.type = 'submit';
                resBtn.className = 'text-primary hover:underline font-bold cursor-pointer';
                resBtn.textContent = `إظهار المخفي (${dismissed})`;
                resForm.innerHTML = `<input type="hidden" name="_token" value="${csrf}">`;
                resForm.appendChild(resBtn);
                footerActions.appendChild(resForm);
            }
        }
    }

    document.addEventListener('submit', async function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-alert-ajax')) {
            return;
        }
        e.preventDefault();

        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        try {
            const csrfMeta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfMeta,
                },
                body: new FormData(form),
            });
            if (!res.ok) throw new Error('Alert request failed');
            const payload = await res.json();
            renderAlertsState(payload);
        } catch (err) {
            form.submit();
        } finally {
            if (btn) btn.disabled = false;
        }
    });

    function resetSubmittedFormState(form) {
        if (!(form instanceof HTMLFormElement)) return;
        delete form.dataset.uasSubmitting;
        const lockSelector = 'button[type="submit"], button:not([type]), input[type="submit"]';
        form.querySelectorAll(lockSelector).forEach(function (btn) {
            if (btn.dataset.uasLockedSubmit === '1') {
                btn.disabled = false;
                btn.classList.remove('opacity-70', 'cursor-wait');
                delete btn.dataset.uasLockedSubmit;
            }
        });
        const formId = form.getAttribute('id');
        if (formId) {
            document.querySelectorAll(`[form="${CSS.escape(formId)}"]`).forEach(function (btn) {
                if (btn.dataset.uasLockedSubmit === '1') {
                    btn.disabled = false;
                    btn.classList.remove('opacity-70', 'cursor-wait');
                    delete btn.dataset.uasLockedSubmit;
                }
            });
        }
    }

    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-uas-submitting="1"]').forEach(resetSubmittedFormState);
    });

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (e.defaultPrevented) return;
        if (form.hasAttribute('data-alert-ajax') || form.hasAttribute('data-allow-multi-submit')) return;

        const method = (form.getAttribute('method') || 'get').toLowerCase();
        const target = (form.getAttribute('target') || '').toLowerCase();
        if (method === 'get' || target === '_blank') return;

        if (form.dataset.uasSubmitting === '1') {
            e.preventDefault();
            return;
        }

        form.dataset.uasSubmitting = '1';

        const lockButton = function (btn) {
            if (!btn || btn.disabled) return;
            btn.dataset.uasLockedSubmit = '1';
            btn.disabled = true;
            btn.classList.add('opacity-70', 'cursor-wait');
        };

        window.setTimeout(function () {
            form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(lockButton);
            const formId = form.getAttribute('id');
            if (formId) {
                document.querySelectorAll(`[form="${CSS.escape(formId)}"]`).forEach(lockButton);
            }
        }, 0);
    });
}

// ============================================================================
// Stage 3: عارض الوثائق المدمج (PDF + Zoomable/Rotatable Image + Versions)
// ============================================================================
(function () {
    if (window.__uasDocViewerBound) return;
    window.__uasDocViewerBound = true;

    let currentScale = 1;
    let currentDeg = 0;
    let activeVersions = [];

    function applyImageTransform() {
        const img = document.getElementById('doc-viewer-img');
        if (!img) return;
        img.style.transform = `scale(${currentScale}) rotate(${currentDeg}deg)`;
    }

    function formatSize(bytes) {
        if (!bytes || bytes <= 0) return 'قيد ورقي';
        // LRI…PDI: عزل الرقم ووحدته كي لا يُعاد ترتيبهما داخل النص العربي (Bidi)
        return bytes >= 1048576
            ? '\u2066' + (bytes / 1048576).toFixed(1) + ' MB\u2069'
            : '\u2066' + Math.round(bytes / 1024) + ' KB\u2069';
    }

    function renderVersion(v, fallbackEmployeeUrl) {
        const iframe = document.getElementById('doc-viewer-iframe');
        const imgWrap = document.getElementById('doc-viewer-img-wrap');
        const img = document.getElementById('doc-viewer-img');
        const imgControls = document.getElementById('doc-viewer-image-controls');
        const placeholder = document.getElementById('doc-viewer-placeholder');
        const placeholderLinkWrap = document.getElementById('doc-viewer-placeholder-link-wrap');
        const placeholderEmpLink = document.getElementById('doc-viewer-placeholder-emp-link');
        const shaWrap = document.getElementById('doc-viewer-checksum-wrap');
        const shaText = document.getElementById('doc-viewer-checksum');
        const sizeBadge = document.getElementById('doc-viewer-size');
        const newTabLink = document.getElementById('doc-viewer-newtab');
        const dlLink = document.getElementById('doc-viewer-download');

        if (!iframe || !imgWrap || !img || !placeholder) return;

        currentScale = 1;
        currentDeg = 0;
        applyImageTransform();

        const hasFile = Number(v.file_size_bytes || 0) > 0;
        const mime = String(v.mime_type || '').toLowerCase();
        const name = String(v.original_file_name || '').toLowerCase();
        const isImage = hasFile && (mime.startsWith('image/') || /\.(jpg|jpeg|png|gif|webp|bmp)$/.test(name));

        if (v.checksum_sha256 && shaWrap && shaText) {
            shaWrap.classList.remove('hidden');
            shaWrap.classList.add('inline-flex');
            shaText.textContent = v.checksum_sha256.slice(0, 16) + '...';
            shaWrap.dataset.fullSha = v.checksum_sha256;
        } else if (shaWrap) {
            shaWrap.classList.add('hidden');
            shaWrap.classList.remove('inline-flex');
        }

        if (sizeBadge) {
            sizeBadge.classList.remove('hidden');
            sizeBadge.classList.add('inline-flex');
            sizeBadge.textContent = v.file_size_label || formatSize(v.file_size_bytes);
        }

        if (newTabLink) {
            newTabLink.href = v.preview_url || '#';
        }
        if (dlLink) {
            if (hasFile && v.download_url) {
                dlLink.href = v.download_url;
                dlLink.classList.remove('hidden');
                dlLink.classList.add('inline-flex');
            } else {
                dlLink.classList.add('hidden');
                dlLink.classList.remove('inline-flex');
            }
        }

        iframe.classList.add('hidden');
        iframe.src = 'about:blank';
        imgWrap.classList.add('hidden');
        img.src = '';
        placeholder.classList.add('hidden');
        if (imgControls) {
            imgControls.classList.add('hidden');
            imgControls.classList.remove('flex');
        }

        if (!hasFile) {
            placeholder.classList.remove('hidden');
            if (placeholderLinkWrap && placeholderEmpLink && fallbackEmployeeUrl) {
                placeholderEmpLink.href = fallbackEmployeeUrl;
                placeholderLinkWrap.classList.remove('hidden');
            } else if (placeholderLinkWrap) {
                placeholderLinkWrap.classList.add('hidden');
            }
            return;
        }

        if (isImage) {
            img.src = v.preview_url;
            imgWrap.classList.remove('hidden');
            if (imgControls) {
                imgControls.classList.remove('hidden');
                imgControls.classList.add('flex');
            }
        } else {
            iframe.src = v.preview_url;
            iframe.classList.remove('hidden');
        }
    }

    window.docViewerZoom = function (delta) {
        currentScale = Math.min(3.0, Math.max(0.4, currentScale + delta));
        applyImageTransform();
    };

    window.docViewerRotate = function (deg) {
        currentDeg = (currentDeg + deg) % 360;
        applyImageTransform();
    };

    window.docViewerResetTransform = function () {
        currentScale = 1;
        currentDeg = 0;
        applyImageTransform();
    };

    window.closeDocumentViewer = function () {
        const modal = document.getElementById('globalDocViewerModal');
        const iframe = document.getElementById('doc-viewer-iframe');
        const img = document.getElementById('doc-viewer-img');
        if (!modal || modal.classList.contains('hidden')) return;
        modal.classList.add('hidden');
        if (iframe) iframe.src = 'about:blank';
        if (img) img.src = '';
    };

    window.openDocumentViewer = async function (opts) {
        const modal = document.getElementById('globalDocViewerModal');
        if (!modal) {
            if (opts?.previewUrl) window.open(opts.previewUrl, '_blank', 'noopener');
            return;
        }

        const titleEl = document.getElementById('doc-viewer-title');
        const metaEl = document.getElementById('doc-viewer-meta');
        const versionSelect = document.getElementById('doc-viewer-version-select');

        if (titleEl) titleEl.textContent = opts.title || 'معاينة الوثيقة';
        if (metaEl) {
            metaEl.textContent = '';
            const bits = [];
            if (opts.typeName) bits.push(opts.typeName);
            if (opts.employeeName) bits.push(opts.employeeName);
            if (opts.autoLinkNumber) bits.push('قيد #' + opts.autoLinkNumber);
            metaEl.textContent = bits.join(' • ');
        }

        activeVersions = [];
        if (versionSelect) {
            versionSelect.innerHTML = '';
            versionSelect.classList.add('hidden');
        }

        const initialVersion = {
            version_id: opts.versionId || '',
            version_number: opts.versionNumber || 1,
            mime_type: opts.mimeType || '',
            original_file_name: opts.fileName || '',
            file_size_bytes: opts.fileSizeBytes ?? 0,
            checksum_sha256: opts.sha256 || '',
            preview_url: opts.previewUrl || '#',
            download_url: opts.downloadUrl || '#',
        };

        renderVersion(initialVersion, opts.employeeUrl || null);
        modal.classList.remove('hidden');

        if (opts.versionsUrl) {
            try {
                const res = await fetch(opts.versionsUrl, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!Array.isArray(data.versions) || data.versions.length === 0) return;

                activeVersions = data.versions;
                if (versionSelect) {
                    versionSelect.innerHTML = '';
                    data.versions.forEach(function (ver) {
                        const opt = document.createElement('option');
                        opt.value = ver.version_id;
                        opt.textContent = `إصدار \u2066${ver.version_number}\u2069${ver.is_current ? ' (الحالي)' : ''} — \u2066${ver.file_size_label}\u2069`;
                        if (ver.version_id === opts.versionId || (!opts.versionId && ver.is_current)) {
                            opt.selected = true;
                        }
                        versionSelect.appendChild(opt);
                    });
                    versionSelect.classList.remove('hidden');
                }
            } catch (e) {
                // Keep initial fallback version rendered cleanly
            }
        }
    };

    document.addEventListener('change', function (e) {
        if (e.target && e.target.id === 'doc-viewer-version-select') {
            const chosen = activeVersions.find((v) => v.version_id === e.target.value);
            if (chosen) renderVersion(chosen, null);
        }
    });

    document.addEventListener('click', function (e) {
        const trigger = e.target instanceof Element ? e.target.closest('[data-doc-viewer]') : null;
        if (trigger && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();
            try {
                const opts = JSON.parse(trigger.getAttribute('data-doc-viewer') || '{}');
                window.openDocumentViewer(opts);
            } catch (err) {
                if (trigger.href) window.open(trigger.href, '_blank', 'noopener');
            }
            return;
        }

        const copyBtn = e.target instanceof Element ? e.target.closest('#doc-viewer-copy-sha') : null;
        if (copyBtn) {
            const wrap = document.getElementById('doc-viewer-checksum-wrap');
            const sha = wrap?.dataset.fullSha || '';
            if (sha && navigator.clipboard) {
                navigator.clipboard.writeText(sha);
                copyBtn.innerHTML = '<i class="fa-solid fa-check text-emerald-700"></i>';
                setTimeout(() => {
                    copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i>';
                }, 1500);
            }
            return;
        }

        const modal = document.getElementById('globalDocViewerModal');
        if (modal && e.target === modal) {
            window.closeDocumentViewer();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            window.closeDocumentViewer();
        }
    });
})();

// ============================================================================
// Stage 4: البحث الفوري الشامل (Ctrl+K + Header Search Button)
// ============================================================================
(function () {
    if (window.__uasGlobalSearchBound) return;
    window.__uasGlobalSearchBound = true;

    let debounceTimer = null;
    let activeAbort = null;

    const groupMeta = [
        { key: 'employees', label: 'الكوادر والهيئة', icon: 'fa-solid fa-user-tie text-primary' },
        { key: 'decisions', label: 'القرارات الإدارية', icon: 'fa-solid fa-file-signature text-amber-600' },
        { key: 'documents', label: 'الوثائق والأرشيف', icon: 'fa-solid fa-file-shield text-emerald-600' },
        { key: 'units', label: 'الوحدات التنظيمية', icon: 'fa-solid fa-sitemap text-indigo-600' },
    ];

    function renderEmptyPrompt(container, title, subtitle) {
        container.innerHTML = '';
        const box = document.createElement('div');
        box.className = 'text-center py-8 text-slate-400 space-y-1';
        const p1 = document.createElement('p');
        p1.className = 'font-bold text-slate-600';
        p1.textContent = title;
        const p2 = document.createElement('p');
        p2.className = 'text-[11px] text-slate-400';
        p2.textContent = subtitle;
        box.appendChild(p1);
        box.appendChild(p2);
        container.appendChild(box);
    }

    function renderResults(container, data) {
        container.innerHTML = '';
        if (!data || data.total === 0) {
            renderEmptyPrompt(container, 'لا توجد نتائج مطابقة لبحثك.', 'جرب اسماً آخر أو رقماً وظيفياً أو رقم قرار.');
            return;
        }

        groupMeta.forEach(function (meta) {
            const items = data.groups?.[meta.key] || [];
            if (!items.length) return;

            const section = document.createElement('div');
            section.className = 'space-y-1';

            const heading = document.createElement('div');
            heading.className = 'px-2 py-1 text-[11px] font-extrabold text-slate-500 flex items-center gap-1.5 border-b border-slate-100';
            const ico = document.createElement('i');
            ico.className = meta.icon;
            const span = document.createElement('span');
            span.textContent = meta.label + ` (${items.length})`;
            heading.appendChild(ico);
            heading.appendChild(span);
            section.appendChild(heading);

            const list = document.createElement('div');
            list.className = 'divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden bg-white';

            items.forEach(function (item) {
                const row = document.createElement('div');
                row.className = 'flex items-center justify-between gap-2 px-3 py-2 hover:bg-slate-50 transition';

                const link = document.createElement('a');
                link.href = item.url || '#';
                link.className = 'global-search-item min-w-0 flex-1 block';

                const t = document.createElement('div');
                t.className = 'font-bold text-slate-900 truncate';
                t.textContent = item.title || '';

                const sub = document.createElement('div');
                sub.className = 'text-[11px] text-slate-500 truncate mt-0.5';
                sub.textContent = item.subtitle || '';

                link.appendChild(t);
                link.appendChild(sub);
                row.appendChild(link);

                const actions = document.createElement('div');
                actions.className = 'flex items-center gap-1.5 shrink-0';

                if (item.badge) {
                    const badge = document.createElement('span');
                    badge.className = 'px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-600 text-[10px] font-bold';
                    badge.textContent = item.badge;
                    actions.appendChild(badge);
                }

                if (item.viewer && typeof window.openDocumentViewer === 'function') {
                    const viewBtn = document.createElement('button');
                    viewBtn.type = 'button';
                    viewBtn.className = 'px-2 py-1 rounded bg-primary-surface hover:bg-primary text-primary hover:text-white text-[10.5px] font-bold cursor-pointer transition';
                    viewBtn.textContent = 'معاينة';
                    viewBtn.addEventListener('click', function () {
                        window.closeGlobalSearch();
                        window.openDocumentViewer(item.viewer);
                    });
                    actions.appendChild(viewBtn);
                }

                row.appendChild(actions);
                list.appendChild(row);
            });

            section.appendChild(list);
            container.appendChild(section);
        });
    }

    let activeResultIndex = -1;

    function getAllSearchWrappers() {
        return Array.from(document.querySelectorAll('[data-global-search-wrapper]'));
    }

    function getWrapperEls(wrapper) {
        if (!wrapper) return {};
        return {
            wrapper,
            input: wrapper.querySelector('[data-global-search-input]'),
            clearBtn: wrapper.querySelector('[data-global-search-clear]'),
            kbd: wrapper.querySelector('[data-global-search-kbd]'),
            dropdown: wrapper.querySelector('[data-global-search-dropdown]'),
            results: wrapper.querySelector('[data-global-search-results]'),
        };
    }

    function getVisibleSearchWrapper() {
        return getAllSearchWrappers().find((w) => w.offsetParent !== null) || getAllSearchWrappers()[0] || null;
    }

    function openSearchDropdown(wrapper) {
        const { dropdown } = getWrapperEls(wrapper);
        if (!dropdown) return;
        if (wrapper.id === 'header-global-search-wrapper' || wrapper.id === 'mobile-global-search-wrapper') {
            const rect = wrapper.getBoundingClientRect();
            if (window.innerWidth >= 640) {
                const width = Math.min(window.innerWidth - 24, 520);
                const rightSpace = window.innerWidth - rect.right;
                const maxRight = Math.max(8, window.innerWidth - width - 8);
                dropdown.style.width = width + 'px';
                dropdown.style.top = Math.round(rect.bottom + 6) + 'px';
                dropdown.style.right = Math.max(8, Math.min(Math.round(rightSpace), maxRight)) + 'px';
                dropdown.style.left = 'auto';
                dropdown.style.maxHeight = '';
            } else {
                dropdown.style.width = 'auto';
                dropdown.style.top = Math.round(rect.bottom + 6) + 'px';
                dropdown.style.right = '8px';
                dropdown.style.left = '8px';
                dropdown.style.maxHeight = Math.max(180, window.innerHeight - Math.round(rect.bottom + 14)) + 'px';
            }
        }
        dropdown.classList.remove('hidden');
        dropdown.classList.add('flex');
    }

    function closeSearchDropdown(wrapper) {
        const targets = wrapper ? [wrapper] : getAllSearchWrappers();
        targets.forEach((w) => {
            const { dropdown } = getWrapperEls(w);
            if (!dropdown) return;
            dropdown.classList.add('hidden');
            dropdown.classList.remove('flex');
        });
        activeResultIndex = -1;
    }

    function syncClearAndKbd(wrapper) {
        const { input, clearBtn, kbd } = getWrapperEls(wrapper);
        if (!input) return;
        const hasVal = input.value.trim().length > 0;
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', !hasVal);
            clearBtn.classList.toggle('flex', hasVal);
        }
        if (kbd) {
            kbd.classList.toggle('hidden', hasVal);
        }
    }

    function highlightSearchItem(wrapper, nextIndex) {
        const { results } = getWrapperEls(wrapper);
        if (!results) return;
        const rows = Array.from(results.querySelectorAll('.global-search-item')).map((a) => a.closest('div'));
        rows.forEach((r) => r?.classList.remove('bg-primary-surface'));
        if (rows.length === 0) {
            activeResultIndex = -1;
            return;
        }
        if (nextIndex < 0) nextIndex = rows.length - 1;
        if (nextIndex >= rows.length) nextIndex = 0;
        activeResultIndex = nextIndex;
        const activeRow = rows[activeResultIndex];
        if (activeRow) {
            activeRow.classList.add('bg-primary-surface');
            activeRow.scrollIntoView({ block: 'nearest' });
        }
    }

    async function performSearch(term, sourceWrapper) {
        const wrapper = sourceWrapper || getVisibleSearchWrapper();
        const { results: resultsEl } = getWrapperEls(wrapper);
        if (!wrapper || !resultsEl) return;

        const clean = term.trim();
        if (clean.length < 2) {
            closeSearchDropdown(wrapper);
            return;
        }

        openSearchDropdown(wrapper);
        activeResultIndex = -1;

        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        resultsEl.innerHTML = '<div class="text-center py-6 text-slate-400 text-xs"><i class="fa-solid fa-spinner fa-spin text-primary text-base mb-1 block"></i><span>جاري البحث...</span></div>';

        try {
            const url = (wrapper.dataset.searchUrl || '/search/global') + '?q=' + encodeURIComponent(clean);
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeAbort.signal,
            });
            if (!res.ok) throw new Error('Search HTTP ' + res.status);
            const data = await res.json();
            renderResults(resultsEl, data);
        } catch (err) {
            if (err.name === 'AbortError') return;
            renderEmptyPrompt(resultsEl, 'تعذر إتمام البحث الفوري حالياً.', 'حاول مجدداً أو استخدم البحث في الصفحة.');
        }
    }

    window.openGlobalSearch = function () {
        if (window.innerWidth < 1024 && typeof window.openMobileGlobalSearch === 'function') {
            window.openMobileGlobalSearch();
            return;
        }
        const wrapper = getVisibleSearchWrapper();
        const { input } = getWrapperEls(wrapper);
        if (!input) return;
        input.focus();
        input.select();
        syncClearAndKbd(wrapper);
        if (input.value.trim().length >= 2) {
            performSearch(input.value, wrapper);
        }
    };

    window.closeGlobalSearch = function () {
        closeSearchDropdown();
    };

    document.addEventListener('input', function (e) {
        const input = e.target?.closest?.('[data-global-search-input]');
        if (!input) return;
        const wrapper = input.closest('[data-global-search-wrapper]');
        syncClearAndKbd(wrapper);
        clearTimeout(debounceTimer);
        const val = input.value;
        debounceTimer = setTimeout(() => performSearch(val, wrapper), 200);
    });

    document.addEventListener('focusin', function (e) {
        const input = e.target?.closest?.('[data-global-search-input]');
        if (!input) return;
        const wrapper = input.closest('[data-global-search-wrapper]');
        syncClearAndKbd(wrapper);
        if (input.value.trim().length >= 2) {
            openSearchDropdown(wrapper);
        }
    });

    document.addEventListener('click', function (e) {
        const clearBtn = e.target?.closest?.('[data-global-search-clear]');
        if (clearBtn) {
            const wrapper = clearBtn.closest('[data-global-search-wrapper]');
            const { input } = getWrapperEls(wrapper);
            if (input) {
                input.value = '';
                input.focus();
            }
            syncClearAndKbd(wrapper);
            closeSearchDropdown(wrapper);
            return;
        }

        const clickedWrapper = e.target?.closest?.('[data-global-search-wrapper]');
        if (!clickedWrapper) {
            closeSearchDropdown();
        }
    });

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && String(e.key).toLowerCase() === 'k') {
            e.preventDefault();
            window.openGlobalSearch();
            return;
        }

        const activeEl = document.activeElement;
        const activeWrapper = activeEl?.closest?.('[data-global-search-wrapper]');

        if (e.key === 'Escape') {
            closeSearchDropdown();
            if (typeof window.closeMobileGlobalSearch === 'function') {
                window.closeMobileGlobalSearch();
            }
            if (activeWrapper && activeEl === getWrapperEls(activeWrapper).input) {
                activeEl.blur();
            }
            return;
        }

        if (!activeWrapper) return;
        const { dropdown, results } = getWrapperEls(activeWrapper);
        if (!dropdown || dropdown.classList.contains('hidden')) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            highlightSearchItem(activeWrapper, activeResultIndex + 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            highlightSearchItem(activeWrapper, activeResultIndex - 1);
        } else if (e.key === 'Enter') {
            const links = Array.from(results?.querySelectorAll('.global-search-item') || []);
            const target = activeResultIndex >= 0 ? links[activeResultIndex] : links[0];
            if (target && target.getAttribute('href') && target.getAttribute('href') !== '#') {
                e.preventDefault();
                window.location.href = target.getAttribute('href');
            }
        }
    });
})();

/**
 * مؤشرات التمرير للجداول العريضة + بدائل الصور الشخصية التالفة.
 * لا يعتمد على أي قالب بعينه: يعمل على كل حاوية .overflow-x-auto تحتوي جدولاً،
 * وعلى عناصر img[data-avatar-img] داخل مكوّن <x-avatar>.
 */
(function () {
    if (window.__uasUiHelpersBound) return;
    window.__uasUiHelpersBound = true;

    /* ---------- 1) مؤشرات التمرير ---------- */
    const SCROLL_SELECTOR = '.overflow-x-auto, .overflow-auto, [data-scroll-hint]';
    const VERTICAL_HINT_SELECTOR = '#create-form-scroll-body, [data-scroll-hint~="y"]';
    const tracked = new WeakSet();

    function updateScrollHint(el) {
        const parts = [];
        const maxX = el.scrollWidth - el.clientWidth;
        if (maxX > 4) {
            const offset = Math.abs(el.scrollLeft);
            const rtl = getComputedStyle(el).direction === 'rtl';
            const hiddenStart = offset > 2;
            const hiddenEnd = offset < maxX - 2;
            // في الاتجاه RTL يقع «البداية» يميناً.
            if (rtl) {
                if (hiddenStart) parts.push('right');
                if (hiddenEnd) parts.push('left');
            } else {
                if (hiddenStart) parts.push('left');
                if (hiddenEnd) parts.push('right');
            }
        }
        if (el.matches(VERTICAL_HINT_SELECTOR)) {
            const maxY = el.scrollHeight - el.clientHeight;
            if (maxY > 4 && el.scrollTop < maxY - 4) parts.push('down');
            if (el.scrollTop > 4) parts.push('up');
        }
        if (parts.length) {
            el.setAttribute('data-scroll-more', parts.join(' '));
        } else {
            el.removeAttribute('data-scroll-more');
        }
    }

    function track(el) {
        if (tracked.has(el)) { updateScrollHint(el); return; }
        const hasTable = el.querySelector('table') !== null;
        if (!hasTable && !el.matches(VERTICAL_HINT_SELECTOR) && !el.hasAttribute('data-scroll-hint')) return;
        tracked.add(el);
        el.addEventListener('scroll', function () { updateScrollHint(el); }, { passive: true });
        if (window.ResizeObserver) {
            const ro = new ResizeObserver(function () { updateScrollHint(el); });
            ro.observe(el);
            if (el.firstElementChild) ro.observe(el.firstElementChild);
        }
        updateScrollHint(el);
    }

    function scanScrollers(root) {
        (root || document).querySelectorAll(SCROLL_SELECTOR + ', ' + VERTICAL_HINT_SELECTOR).forEach(track);
    }

    /* ---------- 2) الصور الشخصية ---------- */
    function failAvatar(img) {
        const wrap = img.closest('[data-avatar]');
        img.remove();
        if (wrap) {
            const fb = wrap.querySelector('[data-avatar-fallback]');
            if (fb) fb.classList.remove('hidden');
        }
    }

    function checkAvatar(img) {
        if (!img.complete) return;
        // صورة تجريبية 1×1 بكسل أو تالفة: تُستبدل بالأحرف الأولى
        if (img.naturalWidth <= 2 || img.naturalHeight <= 2) failAvatar(img);
    }

    document.addEventListener('error', function (e) {
        const t = e.target;
        if (t && t.matches && t.matches('img[data-avatar-img]')) failAvatar(t);
    }, true);
    document.addEventListener('load', function (e) {
        const t = e.target;
        if (t && t.matches && t.matches('img[data-avatar-img]')) checkAvatar(t);
    }, true);

    function scanAvatars(root) {
        (root || document).querySelectorAll('img[data-avatar-img]').forEach(checkAvatar);
    }

    /* ---------- 3) حقول رفع الملفات: نص عربي بدل «Choose File / No file chosen» ----------
       نص الحقل الأصلي يحدده المتصفح ولا يمكن تعريبه بـ CSS، لذلك يُغلَّف الحقل بشريط عربي
       ويبقى الحقل الأصلي (شفافاً) فوقه فتعمل النماذج والتحقق وrequired كما هي. */
    const NO_FILE_TEXT = 'لم يتم اختيار ملف';

    function describeFiles(input) {
        const files = input.files;
        if (!files || files.length === 0) return NO_FILE_TEXT;
        return files.length === 1 ? files[0].name : files.length + ' ملفات محددة';
    }

    function enhanceFileInput(input) {
        if (input.dataset.fileEnhanced === '1' || input.hasAttribute('data-native-file')) return;
        if (input.classList.contains('sr-only') || input.closest('label') || !input.parentNode) return;
        if (getComputedStyle(input).display === 'none') return;
        input.dataset.fileEnhanced = '1';

        const wrap = document.createElement('div');
        wrap.className = 'file-picker';
        const btn = document.createElement('span');
        btn.className = 'file-picker-btn';
        btn.textContent = input.multiple ? 'اختيار ملفات' : 'اختيار ملف';
        const name = document.createElement('span');
        name.className = 'file-picker-name';
        name.textContent = describeFiles(input);

        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(btn);
        wrap.appendChild(name);
        wrap.appendChild(input);

        const refresh = function () {
            name.textContent = describeFiles(input);
            name.title = name.textContent;
            wrap.classList.toggle('has-file', !!(input.files && input.files.length));
        };
        input.addEventListener('change', refresh);
        if (input.form) input.form.addEventListener('reset', function () { setTimeout(refresh, 0); });
    }

    function scanFileInputs(root) {
        (root || document).querySelectorAll('input[type="file"]:not([data-file-enhanced])').forEach(enhanceFileInput);
    }

    /* ---------- 4) تلميحات فورية للأزرار المكوّنة من أيقونة فقط ----------
       title الأصلي يتأخر ظهوره ثانية تقريباً؛ نحوله إلى data-tip يظهر فوراً مع aria-label لقارئات الشاشة. */
    const ICON_LABELS = {
        'fa-pen-to-square': 'تعديل', 'fa-pen': 'تعديل', 'fa-pencil': 'تعديل',
        'fa-trash-can': 'حذف', 'fa-trash': 'حذف', 'fa-xmark': 'إغلاق',
        'fa-key': 'إعادة تعيين كلمة المرور', 'fa-user-lock': 'تغيير الصلاحيات',
        'fa-ban': 'تعطيل', 'fa-toggle-on': 'تعطيل', 'fa-toggle-off': 'تفعيل', 'fa-power-off': 'تسجيل الخروج',
        'fa-right-from-bracket': 'تسجيل الخروج', 'fa-arrow-right-from-bracket': 'تسجيل الخروج',
        'fa-print': 'طباعة', 'fa-eye': 'عرض', 'fa-download': 'تنزيل', 'fa-copy': 'نسخ',
        'fa-file-excel': 'تصدير Excel', 'fa-rotate-left': 'إعادة ضبط', 'fa-plus': 'إضافة'
    };

    function labelFromIcon(el) {
        const icon = el.querySelector('i[class*="fa-"]');
        if (!icon) return '';
        for (const cls of icon.classList) {
            if (ICON_LABELS[cls]) return ICON_LABELS[cls];
        }
        return '';
    }

    function enhanceTip(el) {
        if (el.dataset.tipDone === '1') return;
        // أزرار الأيقونة فقط: لا نص مرئي (تجاهل المسافات)
        if ((el.textContent || '').replace(/\s+/g, '') !== '') return;
        const label = el.getAttribute('title') || el.getAttribute('aria-label') || labelFromIcon(el);
        if (!label) return;
        el.dataset.tipDone = '1';
        el.setAttribute('data-tip', label);
        if (!el.hasAttribute('aria-label')) el.setAttribute('aria-label', label);
        el.removeAttribute('title');
    }

    function scanTips(root) {
        (root || document).querySelectorAll('button:not([data-tip-done]), a:not([data-tip-done])').forEach(enhanceTip);
    }

    /* ---------- التشغيل (مع دعم التنقل PJAX) ---------- */
    let queued = false;
    function scanAll() {
        queued = false;
        scanTips(document);
        scanScrollers(document);
        scanAvatars(document);
        scanFileInputs(document);
    }
    function queueScan() {
        if (queued) return;
        queued = true;
        (window.requestAnimationFrame || setTimeout)(scanAll);
    }

    function start() {
        scanAll();
        if (window.MutationObserver) {
            new MutationObserver(queueScan).observe(document.body, { childList: true, subtree: true });
        }
        window.addEventListener('resize', queueScan, { passive: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
