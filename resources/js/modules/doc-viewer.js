// ============================================================================
// Stage 3: عارض الوثائق المدمج (PDF + Zoomable/Rotatable Image + Versions)
// ============================================================================
if (!window.__uasDocViewerBound) {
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
        return bytes >= 1048576
            ? (bytes / 1048576).toFixed(1) + ' MB'
            : Math.round(bytes / 1024) + ' KB';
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

        const hasFile = Boolean(v.has_file) || Number(v.file_size_bytes || 0) > 0 || Boolean(v.original_file_name);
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
                        opt.textContent = `v${ver.version_number}${ver.is_current ? ' (الحالي)' : ''} — ${ver.file_size_label}`;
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
}
