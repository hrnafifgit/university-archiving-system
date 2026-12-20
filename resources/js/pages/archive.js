/**
 * Archive workspace: scroll indicator, metadata/version modals, employee picker, folder tree & stats panel.
 */
import { highlightSelectedRow, isInteractiveTarget, previewRowDocument } from '../modules/row-selection.js';

let archiveEmpSearchTimer = null;
let archiveEmpSearchAbort = null;
let archiveStatsRequestId = 0;

function getArchivePageConfig() {
    const el = document.getElementById('archive-page-config');
    if (!el) return {};
    try {
        return JSON.parse(el.textContent || '{}');
    } catch (_) {
        return {};
    }
}

window.initArchiveScrollIndicator = function () {
    const scrollContainer = document.getElementById('archive-scroll-container');
    const scrollIndicator = document.getElementById('scroll-down-indicator');
    if (!scrollIndicator || !scrollContainer) return;

    const update = () => {
        const canScroll = scrollContainer.scrollHeight > scrollContainer.clientHeight + 10;
        const isNearBottom = scrollContainer.scrollTop + scrollContainer.clientHeight >= scrollContainer.scrollHeight - 25;
        scrollIndicator.classList.toggle('hidden', !(canScroll && !isNearBottom));
    };

    if (scrollContainer.dataset.scrollBound !== '1') {
        scrollContainer.dataset.scrollBound = '1';
        scrollContainer.addEventListener('scroll', update);
    }
    setTimeout(update, 150);
};

function setArchiveHeaderBtnState(el, enabled) {
    if (!el) return;
    el.classList.toggle('hidden', !enabled);
    el.classList.toggle('md:inline-flex', !enabled);
    el.classList.toggle('inline-flex', enabled);
    el.classList.toggle('opacity-40', !enabled);
    el.classList.toggle('pointer-events-none', !enabled);
    el.classList.toggle('cursor-pointer', enabled);
    if (el.tagName === 'BUTTON') {
        el.disabled = !enabled;
    } else {
        el.setAttribute('aria-disabled', enabled ? 'false' : 'true');
        if (!enabled) el.setAttribute('tabindex', '-1');
        else el.removeAttribute('tabindex');
    }
}

function updateArchiveHeaderDocActions(row) {
    const previewBtn = document.getElementById('archive-hdr-preview');
    const downloadLink = document.getElementById('archive-hdr-download');
    const editBtn = document.getElementById('archive-hdr-edit');
    const upgradeBtn = document.getElementById('archive-hdr-upgrade');
    const versionsBtn = document.getElementById('archive-hdr-versions');
    const deleteForm = document.getElementById('archive-hdr-delete-form');
    const deleteBtn = document.getElementById('archive-hdr-delete');

    const hasRow = Boolean(row);
    const canPreview = hasRow && Boolean(row.dataset.previewUrl || (row.dataset.viewer && row.dataset.viewer !== 'null'));
    const dlUrl = hasRow ? (row.dataset.downloadUrl || '') : '';
    const delUrl = hasRow ? (row.dataset.deleteUrl || '') : '';

    setArchiveHeaderBtnState(previewBtn, canPreview);

    if (downloadLink) {
        downloadLink.href = dlUrl || '#';
        setArchiveHeaderBtnState(downloadLink, Boolean(dlUrl));
    }

    setArchiveHeaderBtnState(editBtn, hasRow);
    setArchiveHeaderBtnState(upgradeBtn, hasRow);
    setArchiveHeaderBtnState(versionsBtn, hasRow);

    const isActive = hasRow ? (row.dataset.isActive !== '0') : true;
    if (deleteForm) {
        deleteForm.action = delUrl;
        deleteForm.setAttribute('data-confirm', isActive
            ? 'تأكيد تعطيل هذه الوثيقة في الأرشيف (نشط = 0)؟'
            : 'تأكيد إعادة تفعيل هذه الوثيقة (نشط = 1)؟');
    }
    setArchiveHeaderBtnState(deleteBtn, Boolean(delUrl));
    if (deleteBtn) {
        const ico = deleteBtn.querySelector('i');
        if (ico) ico.className = isActive ? 'fa-solid fa-ban' : 'fa-solid fa-circle-check text-emerald-600';
        deleteBtn.title = !delUrl ? 'تعطيل الوثيقة' : (isActive ? 'تعطيل الوثيقة (نشط = 0)' : 'تفعيل الوثيقة (نشط = 1)');
    }
}

window.selectArchiveRow = function (row, event) {
    if (!row || isInteractiveTarget(event)) return;

    window.__selectedArchiveRow = row;
    highlightSelectedRow(row, '.archive-doc-row');
    updateArchiveHeaderDocActions(row);
};

window.previewSelectedArchiveRow = function (row, event) {
    if (!row || isInteractiveTarget(event)) return;
    window.selectArchiveRow(row);
    previewRowDocument(row);
};

window.previewSelectedArchiveDoc = function () {
    if (window.__selectedArchiveRow) {
        window.previewSelectedArchiveRow(window.__selectedArchiveRow);
    }
};

window.editSelectedArchiveDoc = function () {
    const row = window.__selectedArchiveRow;
    if (!row) return;
    window.openArchiveEditMetaModal(row);
};

window.upgradeSelectedArchiveDoc = function () {
    const row = window.__selectedArchiveRow;
    if (!row) return;
    window.upgradeDocVersion(row);
};

window.versionsSelectedArchiveDoc = function () {
    const row = window.__selectedArchiveRow;
    if (!row) return;
    window.openVersionsModal(row);
};

window.openArchiveEditMetaModal = function (btn) {
    const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
    document.getElementById('form-archive-edit-meta').action = btn.getAttribute('data-update-url') || '';
    document.getElementById('arch_meta_type_id').value = doc.document_type_id || '';
    document.getElementById('arch_meta_title').value = doc.document_title || '';
    document.getElementById('arch_meta_date').value = doc.document_date ? String(doc.document_date).substring(0, 10) : '';
    document.getElementById('arch_meta_confidential').checked = Boolean(doc.is_confidential);
    window.openModal('archiveEditMetaModal');
};

window.upgradeDocVersion = function (btnOrDoc) {
    const isEl = btnOrDoc instanceof HTMLElement;
    const doc = isEl ? JSON.parse(btnOrDoc.getAttribute('data-doc') || '{}') : btnOrDoc;
    const upgradeUrl = isEl ? btnOrDoc.getAttribute('data-upgrade-url') : '';
    if (upgradeUrl) {
        document.getElementById('form-upgrade-version').action = upgradeUrl;
    }
    document.getElementById('upgrade_doc_title').innerText = doc.document_title || 'وثيقة';
    const empName = doc.employee ? doc.employee.full_name_ar : 'سجل عام';
    document.getElementById('upgrade_doc_meta').innerText =
        'الكادر: ' + empName + ' | عدد الإصدارات المسجلة: ' + (doc.versions ? doc.versions.length : 1);
    window.openModal('upgradeVersionModal');
};

window.openVersionsModal = function (btn) {
    const cfg = getArchivePageConfig();
    const archiveCanManage = Boolean(cfg.canManageArchive);
    const archiveCanDelete = Boolean(cfg.canDeleteArchive);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
    const versions = Array.isArray(doc.versions) ? doc.versions : [];
    const empName = doc.employee ? doc.employee.full_name_ar : 'سجل عام';

    document.getElementById('versions_modal_title').textContent = 'سجل إصدارات: ' + (doc.document_title || 'وثيقة');
    document.getElementById('versions_modal_meta').textContent =
        'الكادر: ' + empName + ' | إجمالي الإصدارات: ' + versions.length;

    const tbody = document.getElementById('versions_modal_tbody');
    tbody.textContent = '';

    versions.forEach((v) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-slate-50';
        const vid = String(v.document_version_id || '');
        const docId = String(doc.document_id || '');
        const sizeKb = v.file_size_bytes ? Math.max(1, Math.round(v.file_size_bytes / 1024)) + ' KB' : '—';
        const uploadedAt = v.uploaded_at ? String(v.uploaded_at).substring(0, 10) : '—';

        const tdVer = document.createElement('td');
        tdVer.className = 'p-2 text-center font-mono font-bold text-primary';
        tdVer.textContent = 'v' + (Number(v.version_number) || 1);

        const tdFile = document.createElement('td');
        tdFile.className = 'p-2 font-mono text-slate-700 max-w-[180px] truncate';
        tdFile.textContent = v.original_file_name || '—';

        const tdSize = document.createElement('td');
        tdSize.className = 'p-2 text-center font-mono text-slate-600';
        tdSize.textContent = sizeKb;

        const tdDate = document.createElement('td');
        tdDate.className = 'p-2 text-center font-mono text-slate-600';
        tdDate.textContent = uploadedAt;

        const tdState = document.createElement('td');
        tdState.className = 'p-2 text-center';
        const stateBadge = document.createElement('span');
        stateBadge.className = v.is_current
            ? 'px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold'
            : 'px-2 py-0.5 rounded bg-slate-100 text-slate-600';
        stateBadge.textContent = v.is_current ? 'الحالي' : 'سابق';
        tdState.appendChild(stateBadge);

        const tdActions = document.createElement('td');
        tdActions.className = 'p-2 text-center whitespace-nowrap';

        const previewLink = document.createElement('a');
        previewLink.href = '/archive/preview/' + encodeURIComponent(vid);
        previewLink.target = '_blank';
        previewLink.className = 'px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 hover:text-primary font-bold ml-1';
        previewLink.title = 'معاينة';
        const eyeIcon = document.createElement('i');
        eyeIcon.className = 'fa-regular fa-eye';
        previewLink.appendChild(eyeIcon);
        tdActions.appendChild(previewLink);

        const downloadLink = document.createElement('a');
        downloadLink.href = '/archive/download/' + encodeURIComponent(vid);
        downloadLink.className = 'px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 hover:text-primary font-bold ml-1';
        downloadLink.title = 'تنزيل';
        const dlIcon = document.createElement('i');
        dlIcon.className = 'fa-solid fa-download';
        downloadLink.appendChild(dlIcon);
        tdActions.appendChild(downloadLink);

        if (archiveCanManage && !v.is_current) {
            const actForm = document.createElement('form');
            actForm.method = 'POST';
            actForm.action = '/archive/' + encodeURIComponent(docId) + '/versions/' + encodeURIComponent(vid) + '/activate';
            actForm.className = 'inline ml-1';

            const csrfIn = document.createElement('input');
            csrfIn.type = 'hidden';
            csrfIn.name = '_token';
            csrfIn.value = csrfToken;
            actForm.appendChild(csrfIn);

            const actBtn = document.createElement('button');
            actBtn.type = 'submit';
            actBtn.className = 'px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100 font-bold cursor-pointer';
            actBtn.textContent = 'اعتماد كحالي';
            actForm.appendChild(actBtn);
            tdActions.appendChild(actForm);
        }

        if (archiveCanDelete && versions.length > 1) {
            const delForm = document.createElement('form');
            delForm.method = 'POST';
            delForm.action = '/archive/' + encodeURIComponent(docId) + '/versions/' + encodeURIComponent(vid);
            delForm.className = 'inline';
            delForm.setAttribute('data-confirm', 'حذف هذا الإصدار نهائياً؟');

            const csrfDel = document.createElement('input');
            csrfDel.type = 'hidden';
            csrfDel.name = '_token';
            csrfDel.value = csrfToken;
            delForm.appendChild(csrfDel);

            const methodDel = document.createElement('input');
            methodDel.type = 'hidden';
            methodDel.name = '_method';
            methodDel.value = 'DELETE';
            delForm.appendChild(methodDel);

            const delBtn = document.createElement('button');
            delBtn.type = 'submit';
            delBtn.className = 'px-1.5 py-0.5 rounded border border-rose-200 text-rose-600 hover:bg-rose-50 cursor-pointer';
            delBtn.title = 'حذف الإصدار';
            const trashIcon = document.createElement('i');
            trashIcon.className = 'fa-solid fa-trash-can';
            delBtn.appendChild(trashIcon);
            delForm.appendChild(delBtn);
            tdActions.appendChild(delForm);
        }

        tr.appendChild(tdVer);
        tr.appendChild(tdFile);
        tr.appendChild(tdSize);
        tr.appendChild(tdDate);
        tr.appendChild(tdState);
        tr.appendChild(tdActions);
        tbody.appendChild(tr);
    });

    window.openModal('manageVersionsModal');
};

window.debouncedArchiveEmpSearch = function (input) {
    const hiddenId = document.getElementById('archive_upload_employee_id');
    if (hiddenId) hiddenId.value = '';
    clearTimeout(archiveEmpSearchTimer);
    const q = (input?.value || '').trim();
    const resultsEl = document.getElementById('archive-emp-search-results');
    if (!resultsEl) return;
    if (q === '') {
        resultsEl.classList.add('hidden');
        resultsEl.innerHTML = '';
        return;
    }
    archiveEmpSearchTimer = setTimeout(async () => {
        if (archiveEmpSearchAbort) archiveEmpSearchAbort.abort();
        archiveEmpSearchAbort = new AbortController();
        try {
            const url = new URL(input.dataset.searchUrl, window.location.origin);
            url.searchParams.set('q', q);
            const res = await fetch(url.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                signal: archiveEmpSearchAbort.signal,
            });
            if (!res.ok) return;
            const items = await res.json();
            resultsEl.innerHTML = '';
            if (!Array.isArray(items) || items.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'px-3 py-2 text-xs text-slate-400 text-center';
                empty.textContent = 'لا توجد نتائج مطابقة';
                resultsEl.appendChild(empty);
            } else {
                items.forEach((emp) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full text-right px-3 py-2 text-xs hover:bg-primary/5 transition flex items-center justify-between gap-2 cursor-pointer';
                    const nameSpan = document.createElement('span');
                    nameSpan.className = 'font-bold text-slate-800';
                    nameSpan.textContent = emp.full_name_ar || '';
                    const numSpan = document.createElement('span');
                    numSpan.className = 'text-2xs-plus font-mono text-slate-400 shrink-0';
                    numSpan.textContent = emp.employee_number || '';
                    btn.appendChild(nameSpan);
                    btn.appendChild(numSpan);
                    btn.addEventListener('click', () => {
                        if (hiddenId) hiddenId.value = emp.employee_id;
                        input.value = emp.full_name_ar + (emp.employee_number ? ' (' + emp.employee_number + ')' : '');
                        document.getElementById('archive-upload-emp-error')?.classList.add('hidden');
                        resultsEl.classList.add('hidden');
                    });
                    resultsEl.appendChild(btn);
                });
            }
            resultsEl.classList.remove('hidden');
        } catch (e) {
            if (e.name !== 'AbortError') resultsEl.classList.add('hidden');
        }
    }, 200);
};

window.selectArchiveEmployee = function (emp, rowEl) {
    if (!emp || !emp.employee_id) return;
    window.__selectedArchiveEmployee = {
        employee_id: String(emp.employee_id),
        full_name_ar: emp.full_name_ar || '',
        employee_number: emp.employee_number || '',
        documents_count: emp.documents_count ?? null,
    };

    document.querySelectorAll('.archive-emp-row').forEach((el) => {
        el.classList.remove('bg-primary/5', 'ring-1', 'ring-inset', 'ring-primary/30');
    });
    if (rowEl) {
        rowEl.classList.add('bg-primary/5', 'ring-1', 'ring-inset', 'ring-primary/30');
    }

    const addBtn = document.getElementById('archive-hdr-add');
    if (addBtn) {
        setArchiveHeaderBtnState(addBtn, true);
        addBtn.title = 'إضافة وثيقة لـ ' + (emp.full_name_ar || 'الكادر المحدد');
    }
};

window.clearArchiveSelectedEmployee = function () {
    window.__selectedArchiveEmployee = null;
    document.querySelectorAll('.archive-emp-row').forEach((el) => {
        el.classList.remove('bg-primary/5', 'ring-1', 'ring-inset', 'ring-primary/30');
    });
    const addBtn = document.getElementById('archive-hdr-add');
    if (addBtn) {
        setArchiveHeaderBtnState(addBtn, false);
        addBtn.title = 'اختر كادراً من الشجرة أولاً لإضافة وثيقة';
    }
};

window.openArchiveUploadForSelectedEmp = function () {
    const emp = window.__selectedArchiveEmployee;
    if (!emp || !emp.employee_id) {
        window.showUasToast?.('اختر كادراً من الشجرة أولاً لإضافة وثيقة.', 'warning', 3000);
        return;
    }

    const form = document.getElementById('form-direct-upload');
    if (form) form.reset();

    const hiddenId = document.getElementById('archive_upload_employee_id');
    const nameEl = document.getElementById('archive_upload_emp_name');
    const metaEl = document.getElementById('archive_upload_emp_meta');
    const dateEl = document.getElementById('archive_upload_doc_date');

    if (hiddenId) hiddenId.value = emp.employee_id;
    if (nameEl) nameEl.textContent = emp.full_name_ar || '—';
    if (metaEl) {
        metaEl.textContent = emp.employee_number ? ('الرقم الوظيفي: ' + emp.employee_number) : '';
        metaEl.classList.toggle('hidden', !emp.employee_number);
    }
    if (dateEl && !dateEl.value) {
        dateEl.value = new Date().toISOString().slice(0, 10);
    }

    window.openModal?.('directUploadModal');
};

window.validateArchiveUploadEmp = function () {
    const hiddenId = document.getElementById('archive_upload_employee_id');
    if (!hiddenId || !hiddenId.value) {
        window.showUasToast?.('يرجى اختيار كادر من الشجرة أولاً.', 'error', 3500);
        return false;
    }
    return true;
};

/* ---- Folder Tree ---- */
window.toggleArchiveUnitNode = function (btn) {
    if (!btn) return;
    const item = btn.closest('li.archive-tree-item');
    const list = item?.querySelector(':scope > ul.archive-children-list');
    if (!list) return;
    const hidden = list.classList.contains('hidden');
    list.classList.toggle('hidden', !hidden);
    btn.textContent = hidden ? '−' : '+';
};

window.toggleAllArchiveNodes = function (expand) {
    document.querySelectorAll('#archive-tree-list .archive-children-list').forEach((l) => l.classList.toggle('hidden', !expand));
    document.querySelectorAll('#archive-tree-list .archive-toggle-btn').forEach((b) => {
        b.textContent = expand ? '−' : '+';
    });
    if (!expand) {
        document.querySelectorAll('#archive-tree-list .archive-dept-employees').forEach((d) => d.classList.add('hidden'));
        document.querySelectorAll('#archive-tree-list .archive-dept-toggle-btn').forEach((b) => {
            b.textContent = '+';
        });
    }
};

window.filterArchiveTree = function (query) {
    const ql = (query || '').trim().toLowerCase();
    const groups = Array.from(document.querySelectorAll('#archive-center-tree-list .archive-center-root-group'));
    const activeRootId = document.getElementById('archive-folder-explorer')?.dataset.activeRootId || '';

    groups.forEach((group) => {
        const gId = String(group.dataset.rootGroupId || '');
        if (ql === '') {
            const visible = activeRootId === '' || gId === activeRootId;
            group.classList.toggle('hidden', !visible);
            group.querySelectorAll('li.archive-tree-item').forEach((item) => item.classList.remove('hidden'));
            return;
        }

        const items = Array.from(group.querySelectorAll('li.archive-tree-item'));
        let anyMatch = false;
        items.forEach((item) => {
            const match = (item.dataset.searchText || '').toLowerCase().includes(ql);
            item.classList.toggle('hidden', !match);
            if (!match) return;
            anyMatch = true;

            let parentList = item.parentElement?.closest('ul.archive-children-list');
            while (parentList) {
                parentList.classList.remove('hidden');
                const parentItem = parentList.closest('li.archive-tree-item');
                if (!parentItem) break;

                parentItem.classList.remove('hidden');
                const toggle = parentItem.querySelector(':scope > div .archive-toggle-btn');
                if (toggle) toggle.textContent = '−';
                parentList = parentItem.parentElement?.closest('ul.archive-children-list');
            }
        });
        group.classList.toggle('hidden', !anyMatch);
    });
};

/* ---- ملف الكادر داخل الشجرة: الاكتمال، المجموعات، الخط الزمني، الوثائق الناقصة ---- */
const ARX_GROUPS = [
    { key: 'decisions', title: 'المسار الوظيفي والقرارات', icon: 'fa-solid fa-stamp', timeline: true },
    { key: 'qualifications', title: 'المؤهلات العلمية', icon: 'fa-solid fa-graduation-cap' },
    { key: 'identity', title: 'الهوية والسيرة', icon: 'fa-regular fa-id-card' },
    { key: 'other', title: 'وثائق أخرى', icon: 'fa-regular fa-folder-open' },
];
const ARX_PILLAR_ICONS = {
    personal_id: 'fa-regular fa-id-card',
    photo: 'fa-regular fa-image',
    qualification_doc: 'fa-solid fa-graduation-cap',
    decision_doc: 'fa-solid fa-stamp',
};
const ARX_PILLAR_TYPE_HINTS = {
    personal_id: ['بطاقة', 'هوية', 'جواز'],
    photo: ['صورة'],
    qualification_doc: ['شهادة', 'مؤهل'],
    decision_doc: ['تعيين', 'قرار'],
};

function arxEl(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
}

function arxIcon(iconClass) {
    const i = document.createElement('i');
    i.className = iconClass;
    i.setAttribute('aria-hidden', 'true');
    return i;
}

function arxTone(pct) {
    if (pct >= 80) return 'arx-tone-ok';
    if (pct >= 50) return 'arx-tone-mid';
    return 'arx-tone-low';
}

function arxMeter(pct, extraClass) {
    const value = Math.max(0, Math.min(100, Number(pct) || 0));
    const meter = arxEl('span', 'arx-meter ' + (extraClass || '') + ' ' + arxTone(value));
    const fill = document.createElement('i');
    fill.style.width = value + '%';
    meter.appendChild(fill);
    return meter;
}

function arxInitial(name) {
    const clean = String(name || '').trim().replace(/^(أ\.\s*د\.|د\.|أ\.|م\.)\s*/u, '');
    return clean.charAt(0) || '؟';
}

function arxIsDesktop() {
    return window.matchMedia('(min-width: 1024px)').matches;
}

function arxSortByDate(docs, ascending) {
    return docs.slice().sort((a, b) => {
        const da = a.document_date || '';
        const db = b.document_date || '';
        if (!da && !db) return 0;
        if (!da) return 1;
        if (!db) return -1;
        return ascending ? da.localeCompare(db) : db.localeCompare(da);
    });
}

window.openArchiveDocRow = function (row) {
    if (!row) return;
    let doc = null;
    try {
        doc = JSON.parse(row.dataset.doc || 'null');
    } catch (_) {
        doc = null;
    }
    if (!doc) return;
    window.selectArchiveRow(row);
    window.openArchiveDocumentInCenter(doc, row);
};

function arxBuildDocRow(d, group) {
    const row = arxEl('div', 'archive-doc-row');
    row.tabIndex = 0;
    row.setAttribute('role', 'button');
    row.dataset.previewUrl = d.preview_url || '';
    row.dataset.downloadUrl = d.download_url || '';
    row.dataset.updateUrl = d.update_url || '';
    row.dataset.upgradeUrl = d.upgrade_url || '';
    row.dataset.deleteUrl = d.delete_url || '';
    row.dataset.doc = JSON.stringify(d);
    row.dataset.viewer = d.viewer ? JSON.stringify(d.viewer) : 'null';

    const title = d.display_title || d.document_title || 'وثيقة بدون عنوان';
    row.title = d.document_title || title;

    row.onclick = (event) => {
        window.selectArchiveRow(row, event);
        if (arxIsDesktop()) window.openArchiveDocRow(row);
    };
    row.ondblclick = (event) => window.previewSelectedArchiveRow(row, event);
    row.onkeydown = (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            window.openArchiveDocRow(row);
        }
    };

    const ic = arxEl('span', 'arx-doc-ic' + (d.has_file ? '' : ' arx-paper'));
    ic.appendChild(arxIcon(group.icon));
    row.appendChild(ic);

    const main = arxEl('span', 'arx-doc-main');
    main.appendChild(arxEl('span', 'arx-doc-title', title));
    const subParts = [];
    if (d.type_name) subParts.push(d.type_name);
    if (!d.has_file) subParts.push('ورقية فقط');
    if ((d.versions_count || 0) > 1) subParts.push(d.versions_count + ' إصدارات');
    if (d.is_confidential) subParts.push('سرية');
    if (subParts.length) main.appendChild(arxEl('span', 'arx-doc-sub', subParts.join(' · ')));
    row.appendChild(main);

    if (d.document_date) {
        const dateText = group.timeline ? d.document_date.slice(0, 4) : d.document_date;
        const dateEl = arxEl('span', 'arx-doc-date', dateText);
        dateEl.title = d.document_date;
        row.appendChild(dateEl);
    }

    const eye = arxEl('button', 'arx-eye');
    eye.type = 'button';
    eye.title = 'معاينة الوثيقة';
    eye.setAttribute('aria-label', 'معاينة الوثيقة');
    eye.appendChild(arxIcon('fa-regular fa-eye'));
    eye.onclick = (event) => {
        event.stopPropagation();
        window.openArchiveDocRow(row);
    };
    row.appendChild(eye);

    return row;
}

function arxOpenUploadForPillar(employee, pillar, rowEl) {
    window.selectArchiveEmployee(employee, rowEl);
    window.openArchiveUploadForSelectedEmp();

    const select = document.getElementById('archive_upload_doc_type');
    const hints = ARX_PILLAR_TYPE_HINTS[pillar.key] || [];
    if (select) {
        const options = Array.from(select.options);
        for (const hint of hints) {
            const match = options.find((opt) => opt.textContent.includes(hint));
            if (match) {
                select.value = match.value;
                break;
            }
        }
    }
    const titleInput = document.getElementById('archive_upload_doc_title');
    if (titleInput && !titleInput.value) titleInput.value = pillar.label;
}

function arxBuildMissing(pillars, employee, empRow) {
    const pending = pillars.filter((p) => p.state !== 'scanned');
    const wrap = arxEl('div', 'arx-missing-wrap');
    if (pending.length === 0) {
        const ok = arxEl('div', 'arx-all-good');
        ok.appendChild(arxIcon('fa-solid fa-circle-check'));
        ok.appendChild(document.createTextNode('الوثائق الأساسية مكتملة ومؤرشفة إلكترونياً'));
        wrap.appendChild(ok);
        return wrap;
    }

    const title = arxEl('div', 'arx-group-title arx-warn');
    title.appendChild(arxIcon('fa-solid fa-triangle-exclamation'));
    title.appendChild(document.createTextNode('وثائق أساسية ناقصة'));
    wrap.appendChild(title);

    const list = arxEl('div', 'arx-list');
    const canUpload = !!getArchivePageConfig().canManageArchive;
    pending.forEach((pillar) => {
        const card = arxEl('div', 'arx-missing');
        const ic = arxEl('span', 'arx-doc-ic');
        ic.appendChild(arxIcon(ARX_PILLAR_ICONS[pillar.key] || 'fa-regular fa-file'));
        card.appendChild(ic);
        const main = arxEl('span', 'arx-doc-main');
        main.appendChild(arxEl('span', 'arx-doc-title', pillar.label));
        main.appendChild(arxEl('span', 'arx-doc-sub', pillar.state === 'paper_only' ? 'ورقية فقط — تحتاج نسخة ممسوحة' : 'غير مرفوعة'));
        card.appendChild(main);
        if (canUpload) {
            const btn = arxEl('button', 'arx-upload-btn');
            btn.type = 'button';
            btn.appendChild(arxIcon('fa-solid fa-arrow-up-from-bracket'));
            btn.appendChild(document.createTextNode('رفع'));
            btn.onclick = (event) => {
                event.stopPropagation();
                arxOpenUploadForPillar(employee, pillar, empRow);
            };
            card.appendChild(btn);
        }
        list.appendChild(card);
    });
    wrap.appendChild(list);
    return wrap;
}

function arxRenderEmployeeFile(docsBox, payload, empSummary, empRow) {
    docsBox.innerHTML = '';
    const docs = payload.documents || [];
    const compliance = payload.compliance || null;
    const employee = Object.assign({}, empSummary || {}, payload.employee || {});

    const file = arxEl('div', 'arx-file');

    if (compliance) {
        const head = arxEl('div', 'arx-file-head');
        const progress = arxEl('div', 'arx-progress');
        const label = arxEl('div', 'arx-progress-label');
        label.appendChild(arxEl('span', '', 'اكتمال الوثائق الأساسية'));
        label.appendChild(arxEl('span', '', compliance.scanned_pillars + ' من ' + compliance.total_pillars));
        progress.appendChild(label);
        progress.appendChild(arxMeter(compliance.completion_pct));
        head.appendChild(progress);
        head.appendChild(arxEl('span', 'arx-doc-date', docs.length + ' وثيقة'));
        if (employee.profile_url) {
            const link = arxEl('a', 'text-compact font-bold text-primary hover:underline shrink-0', 'الملف الشخصي');
            link.href = employee.profile_url;
            link.onclick = (event) => event.stopPropagation();
            head.appendChild(link);
        }
        file.appendChild(head);
    }

    const grouped = {};
    docs.forEach((d) => {
        const key = ARX_GROUPS.some((g) => g.key === d.group) ? d.group : 'other';
        (grouped[key] = grouped[key] || []).push(d);
    });

    const buildGroup = (group) => {
        const items = grouped[group.key] || [];
        if (items.length === 0) return null;
        const section = arxEl('div', 'arx-group');
        const title = arxEl('div', 'arx-group-title');
        title.appendChild(arxIcon(group.icon));
        title.appendChild(document.createTextNode(group.title + ' (' + items.length + ')'));
        section.appendChild(title);
        const list = arxEl('div', 'arx-list' + (group.timeline ? ' arx-timeline' : ''));
        arxSortByDate(items, !!group.timeline).forEach((d) => list.appendChild(arxBuildDocRow(d, group)));
        section.appendChild(list);
        return section;
    };

    const primaryCol = arxEl('div', 'arx-col');
    const secondaryCol = arxEl('div', 'arx-col');
    const decisions = buildGroup(ARX_GROUPS[0]);
    if (decisions) primaryCol.appendChild(decisions);
    ARX_GROUPS.slice(1).forEach((g) => {
        const section = buildGroup(g);
        if (section) secondaryCol.appendChild(section);
    });
    if (compliance) primaryCol.appendChild(arxBuildMissing(compliance.pillars || [], employee, empRow));

    if (docs.length === 0) {
        secondaryCol.appendChild(arxEl('div', 'py-1 text-compact text-slate-400 italic', 'لا توجد وثائق مؤرشفة لهذا الكادر.'));
    }

    const cols = [primaryCol, secondaryCol].filter((c) => c.childElementCount > 0);
    const body = arxEl('div', 'arx-file-body' + (cols.length > 1 ? ' arx-two' : ''));
    cols.forEach((c) => body.appendChild(c));
    file.appendChild(body);
    docsBox.appendChild(file);
}

/** هيكل تحميل (Skeleton) بدل نص «جاري التحميل» */
function arxSkeletonHtml(rows, label) {
    const widths = ['uas-skeleton--w1', 'uas-skeleton--w2', 'uas-skeleton--w3'];
    let html = '<div class="uas-skeleton-list" aria-busy="true">';
    for (let i = 0; i < rows; i += 1) {
        html += '<div class="uas-skeleton-row"><span class="uas-skeleton uas-skeleton--dot"></span><span class="uas-skeleton ' + widths[i % widths.length] + '"></span></div>';
    }
    return html + '<span class="sr-only">' + label + '</span></div>';
}

/** رسالة خطأ مع زر «إعادة المحاولة» */
function arxRenderLoadError(container, message, onRetry) {
    container.innerHTML = '';
    const wrap = document.createElement('div');
    wrap.className = 'uas-load-error';
    wrap.setAttribute('role', 'alert');
    const icon = document.createElement('i');
    icon.className = 'fa-solid fa-triangle-exclamation';
    icon.setAttribute('aria-hidden', 'true');
    const msg = document.createElement('span');
    msg.textContent = message;
    const retry = document.createElement('button');
    retry.type = 'button';
    retry.className = 'uas-retry-btn';
    retry.textContent = 'إعادة المحاولة';
    retry.addEventListener('click', (event) => {
        event.stopPropagation();
        onRetry();
    });
    wrap.append(icon, msg, retry);
    container.appendChild(wrap);
}

async function toggleInlineEmpDocs(btn, employeeId, empSummary) {
    if (!btn) return;
    const empNode = btn.closest('.archive-emp-node');
    const docsBox = empNode?.querySelector('.archive-emp-docs');
    if (!docsBox) return;

    const isHidden = docsBox.classList.contains('hidden');
    docsBox.classList.toggle('hidden', !isHidden);
    empNode.classList.toggle('arx-open', isHidden);
    btn.textContent = isHidden ? '−' : '+';

    if (isHidden && docsBox.dataset.loaded !== '1') {
        docsBox.innerHTML = arxSkeletonHtml(3, 'جاري تحميل الوثائق...');
        const res = await fetch('/archive/employee/' + encodeURIComponent(employeeId) + '/documents', {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) {
            arxRenderLoadError(docsBox, 'تعذر تحميل الوثائق.', () => {
                docsBox.classList.add('hidden');
                empNode.classList.remove('arx-open');
                toggleInlineEmpDocs(btn, employeeId, empSummary);
            });
            return;
        }
        const payload = await res.json();
        docsBox.dataset.loaded = '1';
        arxRenderEmployeeFile(docsBox, payload, empSummary, empNode.querySelector('.archive-emp-row'));
    }
}

async function loadInlineUnitEmployees(box, unitId, page, append) {
    if (!append) {
        box.innerHTML = arxSkeletonHtml(4, 'جاري تحميل ملفات الكوادر...');
    }
    const url = '/archive/unit/' + encodeURIComponent(unitId) + '/employees?page=' + page;
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!res.ok) {
        arxRenderLoadError(box, 'تعذر تحميل الملفات.', () => loadInlineUnitEmployees(box, unitId, page, append));
        return;
    }
    const payload = await res.json();
    box.dataset.loaded = '1';
    if (!append) box.innerHTML = '';

    box.querySelector('.archive-load-more-emp')?.remove();

    if ((!payload.data || payload.data.length === 0) && !append) {
        box.innerHTML = '<div class="py-1 px-2 text-compact text-slate-400 italic">لا توجد ملفات كوادر مسجلة في هذه الوحدة.</div>';
        return;
    }

    payload.data.forEach((emp) => {
        const empWrap = arxEl('div', 'archive-emp-node');

        const row = arxEl('div', 'archive-emp-row flex min-w-0 items-center gap-2 px-2 py-1.5 rounded-md hover:bg-slate-50 cursor-pointer select-none transition');
        row.dataset.employeeId = emp.employee_id || '';

        const empBtn = arxEl('button', 'archive-emp-toggle-btn w-4 h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-compact font-mono leading-none cursor-pointer shrink-0 rounded-sm', '+');
        empBtn.type = 'button';
        empBtn.onclick = (e) => {
            e.stopPropagation();
            window.selectArchiveEmployee(emp, row);
            toggleInlineEmpDocs(empBtn, emp.employee_id, emp);
        };
        row.onclick = () => {
            window.selectArchiveEmployee(emp, row);
            toggleInlineEmpDocs(empBtn, emp.employee_id, emp);
        };

        const hasCompletion = typeof emp.completion_pct === 'number';
        const avatar = arxEl('span', 'arx-avatar' + (hasCompletion && emp.completion_pct < 50 ? ' arx-muted' : ''), arxInitial(emp.full_name_ar));
        avatar.setAttribute('aria-hidden', 'true');

        const nameSpan = arxEl('span', 'min-w-0 flex-1 font-bold text-slate-800 truncate', emp.full_name_ar);
        nameSpan.title = emp.full_name_ar;

        const metaSpan = arxEl('span', 'text-2xs text-slate-400 font-normal shrink-0 whitespace-nowrap', emp.documents_count + ' وثيقة');
        metaSpan.title = emp.employee_number || '';

        row.appendChild(empBtn);
        row.appendChild(avatar);
        row.appendChild(nameSpan);
        row.appendChild(metaSpan);

        if (hasCompletion) {
            const missing = Number(emp.missing_count) || 0;
            const pill = missing > 0
                ? arxEl('span', 'arx-pill ' + (emp.completion_pct >= 50 ? 'arx-warn' : 'arx-bad'), 'ناقص ' + missing)
                : arxEl('span', 'arx-pill arx-good', 'مكتمل');
            if (missing > 0 && Array.isArray(emp.missing_labels)) pill.title = 'ناقص: ' + emp.missing_labels.join('، ');
            row.appendChild(pill);

            const pct = arxEl('span', 'arx-unit-pct');
            pct.appendChild(arxMeter(emp.completion_pct, 'arx-sm'));
            pct.appendChild(document.createTextNode(emp.completion_pct + '%'));
            row.appendChild(pct);
        }

        const docsBox = arxEl('div', 'archive-emp-docs hidden mr-1 pr-1');
        docsBox.dataset.loaded = '0';

        empWrap.appendChild(row);
        empWrap.appendChild(docsBox);
        box.appendChild(empWrap);
    });

    if (payload.current_page < payload.last_page && payload.has_more !== false) {
        const moreBtn = document.createElement('button');
        moreBtn.type = 'button';
        moreBtn.className = 'archive-load-more-emp text-compact font-bold text-primary hover:underline px-2 py-1 cursor-pointer';
        const capTotal = Math.min(payload.total || 0, payload.browse_cap || 100);
        moreBtn.textContent = 'عرض المزيد (' + Math.max(0, capTotal - payload.current_page * 25) + ' متبقي)...';
        moreBtn.onclick = () => loadInlineUnitEmployees(box, unitId, payload.current_page + 1, true);
        box.appendChild(moreBtn);
    } else if (payload.browse_cap_reached && payload.browse_cap_message) {
        const capNote = document.createElement('div');
        capNote.className = 'text-[11px] leading-tight font-semibold text-rose-700 bg-rose-50/75 border border-rose-200 rounded px-2 py-1 mt-1 cursor-pointer';
        capNote.dataset.focusSearch = '#archive-tree-search';
        capNote.textContent = payload.browse_cap_message;
        box.appendChild(capNote);
        window.uasSetBrowseCapSearchState?.('#archive-tree-search', true, payload.browse_cap_message);
    }
}

window.toggleArchiveDeptEmployees = async function (btn, unitId) {
    if (!btn) return;
    const deptCard = btn.closest('.archive-dept-card');
    const box = Array.from(deptCard?.querySelectorAll('.archive-dept-employees') || [])
        .find((candidate) => candidate.dataset.unitId === String(unitId));
    if (!box) return;

    const isHidden = box.classList.contains('hidden');
    box.classList.toggle('hidden', !isHidden);
    btn.textContent = isHidden ? '−' : '+';

    if (isHidden && box.dataset.loaded !== '1') {
        await loadInlineUnitEmployees(box, unitId, 1, false);
    }
};

function formatArchiveStatCount(value) {
    return new Intl.NumberFormat('en-US').format(Number(value) || 0);
}

function renderArchiveStatsBreakdown(sectionId, itemsId, items, barClass) {
    const section = document.getElementById(sectionId);
    const container = document.getElementById(itemsId);
    if (!section || !container) return;

    container.textContent = '';
    section.classList.toggle('hidden', !items.length);
    const maxTotal = Math.max(1, ...items.map((item) => Number(item.total) || 0));

    items.forEach((item) => {
        const row = document.createElement('div');
        row.className = 'space-y-0.5';

        const labelRow = document.createElement('div');
        labelRow.className = 'flex items-center justify-between gap-1.5 text-compact';
        const label = document.createElement('span');
        label.className = 'text-slate-700 truncate';
        label.textContent = item.label;
        const count = document.createElement('span');
        count.className = 'font-mono font-bold text-slate-900 shrink-0';
        count.textContent = formatArchiveStatCount(item.total);
        labelRow.append(label, count);

        const track = document.createElement('div');
        track.className = 'w-full h-1 bg-slate-100 rounded-full overflow-hidden';
        const bar = document.createElement('div');
        bar.className = `h-full ${barClass} rounded-full`;
        bar.style.width = `${Math.round(((Number(item.total) || 0) / maxTotal) * 100)}%`;
        track.appendChild(bar);
        row.append(labelRow, track);
        container.appendChild(row);
    });
}

function archiveQueryParams(unitId) {
    const params = new URLSearchParams(window.location.search);
    ['page', 'view'].forEach((key) => params.delete(key));
    if (unitId) params.set('unit_id', unitId);
    else params.delete('unit_id');
    return params;
}

async function updateArchiveStats(unitId, unitName) {
    const explorer = document.getElementById('archive-folder-explorer');
    const title = document.getElementById('archive-stats-title');
    if (!explorer || !title) return;

    const params = archiveQueryParams(unitId);
    const url = new URL(explorer.dataset.summaryUrl, window.location.href);
    url.search = params.toString();
    title.textContent = unitName || 'ملخص الأرشيف';

    const requestId = ++archiveStatsRequestId;
    try {
        const response = await fetch(url.toString(), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error(`تعذر تحميل إحصاءات الأرشيف (${response.status}).`);
        const data = await response.json();
        if (requestId !== archiveStatsRequestId) return;

        const setText = (id, value) => {
            const element = document.getElementById(id);
            if (element) element.textContent = value;
        };
        setText('archive-stats-docs-count', formatArchiveStatCount(data.documentsCount));
        setText('archive-stats-size', data.sizeLabel);
        setText('archive-stats-digital-count', formatArchiveStatCount(data.digitalCount));
        setText('archive-stats-paper-count', formatArchiveStatCount(data.paperCount));
        setText('archive-stats-digital-pct', `${data.digitalPercentage}%`);
        const digitalBar = document.getElementById('archive-stats-digital-bar');
        if (digitalBar) digitalBar.style.width = `${data.digitalPercentage}%`;
        const digitalRing = document.getElementById('archive-stats-digital-ring');
        const paperRing = document.getElementById('archive-stats-paper-ring');
        if (digitalRing && paperRing) {
            const c = 97.4;
            const dArc = ((Number(data.digitalPercentage) || 0) / 100) * c;
            const pArc = Math.max(0, c - dArc);
            digitalRing.setAttribute('stroke-dasharray', `${dArc.toFixed(2)} ${c}`);
            paperRing.setAttribute('stroke-dasharray', `${pArc.toFixed(2)} ${c}`);
            paperRing.setAttribute('stroke-dashoffset', `-${dArc.toFixed(2)}`);
        }
    } catch (error) {
        if (requestId !== archiveStatsRequestId) return;
        console.error('Unable to update archive statistics.', error);
        title.textContent = 'تعذر تحديث إحصاءات الأرشيف';
    }
}

let archiveDocsRequestId = 0;
let archiveSearchDebounceTimer = null;

function selectArchiveTreeUnit(unitId) {
    window.clearArchiveSelectedEmployee();
    const normalized = String(unitId || '');
    const centerRow = normalized
        ? document.querySelector(`#archive-center-tree-list [data-archive-center-row][data-unit-id="${CSS.escape(normalized)}"]`)
        : null;
    const activeRootGroup = centerRow?.closest('.archive-center-root-group');
    const rootId = activeRootGroup ? String(activeRootGroup.dataset.rootGroupId || '') : normalized;

    // 1. تحديث القائمة اليمنى (الوحدات الرئيسية فقط)
    document.querySelectorAll('#archive-tree-list [data-archive-unit-row]').forEach((row) => {
        const rowId = String(row.dataset.unitId || '');
        const selected = normalized === '' ? rowId === '' : rowId === rootId;
        row.classList.toggle('bg-primary', selected);
        row.classList.toggle('text-white', selected);
        row.classList.toggle('text-slate-700', !selected);
        row.classList.toggle('hover:bg-slate-50', !selected);

        const badge = row.querySelector('.archive-unit-count');
        if (badge) {
            badge.classList.toggle('bg-white/20', selected);
            badge.classList.toggle('text-white', selected);
            badge.classList.toggle('bg-slate-100', !selected);
            badge.classList.toggle('text-slate-500', !selected);
        }
    });

    // 2. تحديث شجرة الوحدات الفرعية في الوسط
    const explorer = document.getElementById('archive-folder-explorer');
    if (explorer) explorer.dataset.activeRootId = rootId;

    const rootGroups = document.querySelectorAll('#archive-center-tree-list .archive-center-root-group');

    rootGroups.forEach((group) => {
        const gId = String(group.dataset.rootGroupId || '');
        const visible = rootId === '' || gId === rootId;
        group.classList.toggle('lg:hidden', !visible);
        group.classList.remove('hidden');

        if (visible && rootId !== '' && gId === rootId) {
            const rootChildren = group.querySelector('ul.archive-children-list');
            if (rootChildren) {
                rootChildren.classList.remove('hidden');
                const rootToggle = group.querySelector(':scope > li > div .archive-toggle-btn');
                if (rootToggle) rootToggle.textContent = '−';
            }
        }
    });

    document.querySelectorAll('#archive-center-tree-list [data-archive-center-row]').forEach((row) => {
        const selected = normalized !== '' && String(row.dataset.unitId || '') === normalized;
        row.classList.toggle('bg-primary/10', selected);
        row.classList.toggle('border-primary/30', selected);
        row.classList.toggle('text-primary', selected);
        row.classList.toggle('border-transparent', !selected);
        row.classList.toggle('hover:bg-slate-50', !selected);
        row.classList.toggle('text-slate-800', !selected);
    });

    if (centerRow) {
        let parentList = centerRow.closest('ul.archive-children-list');
        while (parentList) {
            parentList.classList.remove('hidden');
            const parentLi = parentList.closest('li.archive-tree-item');
            const toggleBtn = parentLi?.querySelector(':scope > div .archive-toggle-btn');
            if (toggleBtn) toggleBtn.textContent = '−';
            parentList = parentLi?.parentElement?.closest('ul.archive-children-list') || null;
        }
    }

    // 3. إظهار أو إخفاء لوحة الإحصائيات الجانبية عند الضغط على وحدة
    const statsPanel = document.getElementById('archive-stats-panel');
    if (statsPanel) {
        const showStats = normalized !== '';
        statsPanel.classList.toggle('lg:flex', showStats);
        statsPanel.classList.toggle('lg:hidden', !showStats);
        if (!showStats) {
            statsPanel.classList.add('hidden');
            statsPanel.classList.remove('flex');
        }
    }

    const mobileSelect = document.getElementById('archive-mobile-unit-select');
    if (mobileSelect && mobileSelect.value !== normalized) {
        mobileSelect.value = normalized;
    }
}

async function loadArchiveDocumentsList() {
    const scrollContainer = document.getElementById('archive-scroll-container');
    const tbody = document.getElementById('archive-tbody');
    const mobileList = document.getElementById('archive-mobile-list');
    if (!scrollContainer || !tbody) return;

    const url = new URL(scrollContainer.dataset.url || window.location.pathname, window.location.href);
    const params = new URLSearchParams(window.location.search);
    params.set('page', '1');
    params.set('ajax', '1');
    url.search = params.toString();

    const requestId = ++archiveDocsRequestId;
    try {
        const res = await fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        });
        if (!res.ok) return;
        const data = await res.json();
        if (requestId !== archiveDocsRequestId) return;

        tbody.innerHTML = data.html || '';
        if (mobileList) mobileList.innerHTML = data.mobile_html || '';

        window.__selectedArchiveRow = null;
        updateArchiveHeaderDocActions(null);

        scrollContainer.dataset.hasMore = data.hasMore ? '1' : '0';
        scrollContainer.dispatchEvent(new CustomEvent('uas:infinite-reset', {
            detail: { hasMore: Boolean(data.hasMore), browseCapReached: Boolean(data.browseCapReached) },
        }));
    } catch (err) {
        if (requestId === archiveDocsRequestId) {
            console.error('Unable to refresh archive documents.', err);
        }
    }
}

window.handleArchiveHeaderSearch = function (query) {
    const desktopSearch = document.getElementById('archive-tree-search');
    const mobileSearch = document.getElementById('archive-mobile-search');
    if (desktopSearch && desktopSearch.value !== query) desktopSearch.value = query;
    if (mobileSearch && mobileSearch.value !== query) mobileSearch.value = query;

    window.filterArchiveTree(query);

    clearTimeout(archiveSearchDebounceTimer);
    archiveSearchDebounceTimer = setTimeout(() => {
        const nextUrl = new URL(window.location.href);
        const trimmed = (query || '').trim();
        if (trimmed) nextUrl.searchParams.set('search', trimmed);
        else nextUrl.searchParams.delete('search');
        nextUrl.searchParams.delete('page');

        if (nextUrl.href !== window.location.href) {
            window.history.replaceState(window.history.state || {}, '', nextUrl);
        }
        const activeUnitId = nextUrl.searchParams.get('unit_id');
        const activeLink = activeUnitId
            ? document.querySelector(`#archive-tree-list a[data-archive-unit-id="${CSS.escape(activeUnitId)}"]`)
            : null;
        updateArchiveStats(activeUnitId, activeLink?.dataset.archiveUnitName || '');
    }, 300);
};

window.navigateArchiveUnitFromSelect = function (selectEl) {
    if (!selectEl) return;
    const unitId = selectEl.value || null;
    const selectedOption = selectEl.options[selectEl.selectedIndex];
    const unitName = unitId ? (selectedOption?.dataset.unitName || selectedOption?.textContent || '') : '';
    window.navigateArchiveUnit({ dataset: { archiveUnitId: unitId || '', archiveUnitName: unitName } }, true, unitId);
};

window.toggleArchiveStatsPanel = function (forceShow) {
    const stats = document.getElementById('archive-stats-panel');
    const btn = document.getElementById('archive-hdr-stats-btn');
    if (!stats) return;

    const isDesktop = window.matchMedia('(min-width: 1024px)').matches;
    const isCurrentlyVisible = isDesktop
        ? !stats.classList.contains('lg:hidden')
        : !stats.classList.contains('hidden');
    const show = typeof forceShow === 'boolean' ? forceShow : !isCurrentlyVisible;

    if (isDesktop) {
        if (stats._origParent && stats.parentElement === document.body) {
            stats._origParent.appendChild(stats);
        }
        stats.style.display = '';
        stats.classList.toggle('lg:hidden', !show);
        stats.classList.toggle('lg:flex', show);
    } else {
        if (show) {
            if (!stats._origParent) stats._origParent = stats.parentElement;
            if (stats.parentElement !== document.body) {
                document.body.appendChild(stats);
            }
            stats.classList.remove('hidden');
            stats.classList.add('flex');
            stats.style.display = 'flex';
        } else {
            stats.classList.add('hidden');
            stats.classList.remove('flex');
            stats.style.display = '';
            if (stats._origParent && stats.parentElement === document.body) {
                stats._origParent.appendChild(stats);
            }
        }
    }

    if (btn) {
        btn.classList.toggle('bg-primary/10', show);
        btn.classList.toggle('text-primary', show);
        btn.classList.toggle('border-primary/30', show);
        btn.classList.toggle('bg-slate-100', !show);
        btn.classList.toggle('text-slate-700', !show);
        btn.classList.toggle('border-slate-200', !show);
    }
};

window.toggleArchiveMobileStats = function (forceShow) {
    window.toggleArchiveStatsPanel(forceShow);
};

window.openArchiveUnitMobileStats = async function (unitId, unitName) {
    selectArchiveTreeUnit(unitId);
    window.toggleArchiveMobileStats(true);
    await updateArchiveStats(unitId, unitName || '');
};

function expandArchiveUnitForDocuments(link, unitId) {
    if (link.dataset.archiveUnitTarget === 'employees') {
        const row = link.closest('li.archive-dept-card');
        const button = row?.querySelector(':scope > div .archive-dept-toggle-btn');
        const box = row?.querySelector(':scope > .archive-dept-employees');
        if (button && box?.classList.contains('hidden')) {
            window.toggleArchiveDeptEmployees(button, unitId);
        }
        return;
    }

    const item = link.closest('li.archive-tree-item');
    const children = item?.querySelector(':scope > ul.archive-children-list');
    if (children) {
        if (children.classList.contains('hidden')) {
            const button = item.querySelector(':scope > div .archive-toggle-btn');
            if (button) window.toggleArchiveUnitNode(button);
        }
        if (!children.querySelector(':scope > li.archive-tree-item')) {
            const staffRow = children.querySelector(':scope > li.archive-dept-card');
            const button = staffRow?.querySelector(':scope > div .archive-dept-toggle-btn');
            const box = staffRow?.querySelector(':scope > .archive-dept-employees');
            if (button && box?.classList.contains('hidden')) {
                window.toggleArchiveDeptEmployees(button, unitId);
            }
        }
        return;
    }

    const button = item?.querySelector(':scope > div .archive-dept-toggle-btn');
    const box = item?.querySelector(':scope > .archive-dept-employees');
    if (button && box?.classList.contains('hidden')) {
        window.toggleArchiveDeptEmployees(button, unitId);
    }
}

window.navigateArchiveUnit = async function (link, pushHistory = true, unitIdOverride = undefined) {
    const unitId = unitIdOverride === undefined
        ? (link?.dataset.archiveUnitId || null)
        : unitIdOverride;
    const unitName = link?.dataset.archiveUnitName || '';
    const params = archiveQueryParams(unitId);
    const nextUrl = new URL(window.location.href);
    nextUrl.search = params.toString();

    if (pushHistory && nextUrl.href !== window.location.href) {
        const currentState = window.history.state && typeof window.history.state === 'object'
            ? window.history.state
            : {};
        window.history.pushState({ ...currentState, archiveUnitNavigation: true, archiveUnitId: unitId }, '', nextUrl);
    }

    selectArchiveTreeUnit(unitId);
    window.closeArchiveDocumentInCenter();
    await Promise.all([
        loadArchiveDocumentsList(),
        updateArchiveStats(unitId, unitName),
    ]);
};

function arxPreviewSiblings(row) {
    if (!row || !row.isConnected) return [];
    const scope = row.closest('.archive-emp-docs');
    return scope ? Array.from(scope.querySelectorAll('.archive-doc-row')) : [row];
}

function arxUpdatePreviewHeader(doc, row) {
    const viewer = doc.viewer || {};
    const titleEl = document.getElementById('archive-inline-preview-title');
    const metaEl = document.getElementById('archive-inline-preview-meta');
    const navEl = document.getElementById('archive-inline-preview-nav');
    const posEl = document.getElementById('archive-inline-preview-pos');
    const headerDownload = document.getElementById('archive-inline-preview-header-download');

    if (titleEl) {
        const title = doc.display_title || viewer.title || doc.document_title || 'معاينة الوثيقة';
        titleEl.textContent = title;
        titleEl.title = doc.document_title || title;
    }

    if (metaEl) {
        metaEl.innerHTML = '';
        const parts = [
            ['النوع', viewer.typeName || doc.type_name],
            ['التاريخ', doc.document_date],
            ['الإصدار', viewer.versionNumber ? String(viewer.versionNumber) : ''],
            ['الكادر', viewer.employeeName || doc.employee?.full_name_ar],
        ].filter(([, value]) => value);
        parts.forEach(([label, value]) => {
            const item = document.createElement('span');
            item.appendChild(document.createTextNode(label + ': '));
            const strong = document.createElement('b');
            strong.dir = 'auto';
            strong.textContent = value;
            item.appendChild(strong);
            metaEl.appendChild(item);
        });
        metaEl.classList.toggle('hidden', parts.length === 0);
    }

    const downloadUrl = viewer.downloadUrl || doc.download_url || '';
    if (headerDownload) {
        headerDownload.href = downloadUrl || '#';
        headerDownload.classList.toggle('hidden', !downloadUrl);
        headerDownload.classList.toggle('inline-flex', !!downloadUrl);
    }

    document.querySelectorAll('.archive-doc-row.arx-current').forEach((el) => el.classList.remove('arx-current'));
    window.__arxPreviewRow = row && row.isConnected ? row : null;
    const siblings = arxPreviewSiblings(window.__arxPreviewRow);
    if (navEl) {
        if (window.__arxPreviewRow && siblings.length > 1) {
            const index = siblings.indexOf(window.__arxPreviewRow);
            if (posEl) posEl.textContent = (index + 1) + ' من ' + siblings.length;
            navEl.querySelector('[data-arx-step="-1"]').disabled = index <= 0;
            navEl.querySelector('[data-arx-step="1"]').disabled = index >= siblings.length - 1;
            navEl.classList.remove('hidden');
        } else {
            navEl.classList.add('hidden');
        }
    }
    if (window.__arxPreviewRow) {
        window.__arxPreviewRow.classList.add('arx-current');
        window.__arxPreviewRow.scrollIntoView({ block: 'nearest' });
    }
}

window.stepArchivePreview = function (step) {
    const current = window.__arxPreviewRow;
    const siblings = arxPreviewSiblings(current);
    const index = siblings.indexOf(current);
    const next = siblings[index + step];
    if (index < 0 || !next) return;
    window.openArchiveDocRow(next);
    next.focus({ preventScroll: true });
};

window.openArchiveDocumentInCenter = function (doc, row) {
    const preview = document.getElementById('archive-inline-preview');
    const treeContainer = document.getElementById('archive-tree-container');
    const centerPanel = document.getElementById('archive-center-panel');
    const iframe = document.getElementById('archive-inline-preview-iframe');
    const imageWrap = document.getElementById('archive-inline-preview-image-wrap');
    const image = document.getElementById('archive-inline-preview-image');
    const placeholder = document.getElementById('archive-inline-preview-placeholder');
    const message = document.getElementById('archive-inline-preview-message');
    const download = document.getElementById('archive-inline-preview-download');
    if (!preview || !treeContainer || !iframe || !imageWrap || !image || !placeholder || !message) return;

    const viewer = doc.viewer || {};
    const previewUrl = viewer.previewUrl || doc.preview_url || '';
    const downloadUrl = viewer.downloadUrl || doc.download_url || '';
    const mimeType = String(viewer.mimeType || '').toLowerCase();
    const hasFile = Number(viewer.fileSizeBytes ?? (doc.has_file ? 1 : 0)) > 0;
    const supportedImage = ['image/jpeg', 'image/png'].includes(mimeType);
    const supportedPdf = mimeType === 'application/pdf';

    iframe.classList.add('hidden');
    iframe.src = 'about:blank';
    imageWrap.classList.add('hidden');
    imageWrap.classList.remove('flex');
    image.removeAttribute('src');
    placeholder.classList.remove('hidden');
    message.textContent = '';

    if (download) {
        download.href = downloadUrl || '#';
        download.classList.add('hidden');
        download.classList.remove('inline-flex');
    }

    // على الحاسوب: تبقى الشجرة ظاهرة والمعاينة بجانبها؛ على الجوال: تحل المعاينة محل القائمة
    if (centerPanel && arxIsDesktop()) {
        centerPanel.classList.add('arx-split');
    } else {
        treeContainer.classList.add('hidden');
    }
    preview.classList.remove('hidden');
    preview.classList.add('flex');
    const listToggleLabel = document.getElementById('archive-document-list-toggle-label');
    if (listToggleLabel) listToggleLabel.textContent = 'قائمة الوثائق';

    arxUpdatePreviewHeader(doc, row);

    if (!hasFile || !previewUrl) {
        message.textContent = 'هذه الوثيقة مقيدة في الأرشيف بدون نسخة إلكترونية مرفقة حالياً.';
    } else if (supportedPdf) {
        placeholder.classList.add('hidden');
        iframe.src = previewUrl;
        iframe.classList.remove('hidden');
    } else if (supportedImage) {
        placeholder.classList.add('hidden');
        image.src = previewUrl;
        imageWrap.classList.remove('hidden');
        imageWrap.classList.add('flex');
    } else {
        message.textContent = 'نوع هذا الملف لا يدعم المعاينة داخل الصفحة. يمكنك تنزيله من الزر أعلاه.';
        if (download && downloadUrl) {
            download.classList.remove('hidden');
            download.classList.add('inline-flex');
        }
    }
};

window.toggleArchiveDocumentList = function () {
    const preview = document.getElementById('archive-inline-preview');
    const treeContainer = document.getElementById('archive-tree-container');
    const label = document.getElementById('archive-document-list-toggle-label');
    if (!preview || !treeContainer) return;

    const showList = treeContainer.classList.contains('hidden');
    treeContainer.classList.toggle('hidden', !showList);
    preview.classList.toggle('hidden', showList);
    preview.classList.toggle('flex', !showList);
    if (label) label.textContent = showList ? 'معاينة الوثائق' : 'قائمة الوثائق';
};

window.closeArchiveDocumentInCenter = function () {
    const preview = document.getElementById('archive-inline-preview');
    const treeContainer = document.getElementById('archive-tree-container');
    const centerPanel = document.getElementById('archive-center-panel');
    const iframe = document.getElementById('archive-inline-preview-iframe');
    const image = document.getElementById('archive-inline-preview-image');
    const placeholder = document.getElementById('archive-inline-preview-placeholder');
    const message = document.getElementById('archive-inline-preview-message');
    const download = document.getElementById('archive-inline-preview-download');
    if (!preview || !treeContainer) return;
    centerPanel?.classList.remove('arx-split');
    preview.classList.add('hidden');
    preview.classList.remove('flex');
    treeContainer.classList.remove('hidden');
    treeContainer.classList.add('flex');
    if (iframe) iframe.src = 'about:blank';
    if (image) image.removeAttribute('src');
    if (placeholder) placeholder.classList.remove('hidden');
    if (message) message.textContent = 'اختر وثيقة من القائمة الجانبية لعرضها هنا.';
    if (download) {
        download.classList.add('hidden');
        download.classList.remove('inline-flex');
    }
    document.querySelectorAll('.archive-doc-row.arx-current').forEach((el) => el.classList.remove('arx-current'));
    window.__arxPreviewRow = null;
    document.getElementById('archive-inline-preview-nav')?.classList.add('hidden');
    document.getElementById('archive-inline-preview-meta')?.classList.add('hidden');
    const headerDownload = document.getElementById('archive-inline-preview-header-download');
    headerDownload?.classList.add('hidden');
    headerDownload?.classList.remove('inline-flex');
    const titleEl = document.getElementById('archive-inline-preview-title');
    if (titleEl) titleEl.textContent = 'معاينة الوثيقة';
    const listToggleLabel = document.getElementById('archive-document-list-toggle-label');
    if (listToggleLabel) listToggleLabel.textContent = 'قائمة الوثائق';
};

function bindArchivePreviewKeys() {
    if (window.__arxPreviewKeysBound) return;
    window.__arxPreviewKeysBound = true;

    document.addEventListener('click', (event) => {
        const stepBtn = event.target.closest?.('#archive-inline-preview-nav [data-arx-step]');
        if (stepBtn && !stepBtn.disabled) window.stepArchivePreview(Number(stepBtn.dataset.arxStep));
    });

    document.addEventListener('keydown', (event) => {
        const preview = document.getElementById('archive-inline-preview');
        if (!preview || preview.classList.contains('hidden')) return;
        const target = event.target;
        if (target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName))) return;
        if (document.querySelector('[data-modal-backdrop]:not(.hidden), dialog[open]')) return;
        // الاتجاه من اليمين لليسار: السهم الأيسر = التالي، الأيمن = السابق
        if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
            if (!window.__arxPreviewRow) return;
            event.preventDefault();
            window.stepArchivePreview(1);
        } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
            if (!window.__arxPreviewRow) return;
            event.preventDefault();
            window.stepArchivePreview(-1);
        } else if (event.key === 'Escape' && preview.closest('#archive-center-panel')?.classList.contains('arx-split')) {
            window.closeArchiveDocumentInCenter();
        }
    });
}

/* ---- Stats Panel & Workspace ---- */
function bindArchiveAutoFilter(scope) {
    (scope || document).querySelectorAll('input[data-auto-filter]').forEach((input) => {
        if (input.dataset.archiveFilterBound === '1') return;
        input.dataset.archiveFilterBound = '1';
        let timer = null;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                if (input.value !== input.defaultValue && input.form) {
                    input.form.requestSubmit();
                }
            }, 350);
        });
    });
}

function initArchivePage() {
    bindArchivePreviewKeys();
    bindArchiveAutoFilter(document.getElementById('archive-workspace') || document);
    window.__selectedArchiveRow = null;
    updateArchiveHeaderDocActions(null);
    window.initArchiveScrollIndicator();
}

if (!window.__archiveEventsBound) {
    window.__archiveEventsBound = true;
    window.addEventListener('resize', () => window.initArchiveScrollIndicator());
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0) return;
        const target = event.target instanceof Element ? event.target : null;
        const statsBtn = target?.closest('[data-archive-mobile-stats-btn]');
        if (statsBtn) {
            event.preventDefault();
            event.stopPropagation();
            window.openArchiveUnitMobileStats(statsBtn.dataset.unitId || '', statsBtn.dataset.unitName || '');
            return;
        }
        const unitLink = target?.closest('a[data-archive-unit-link], a[data-archive-all-units]');
        if (!unitLink) return;
        event.preventDefault();
        if (unitLink.closest('#archive-center-tree-list')) {
            const row = unitLink.closest('[data-archive-center-row]');
            const unitToggle = row?.querySelector('.archive-toggle-btn');
            const deptToggle = row?.querySelector('.archive-dept-toggle-btn');
            const unitId = unitLink.dataset.archiveUnitId || '';
            const unitName = unitLink.dataset.archiveUnitName || '';
            if (unitToggle) window.toggleArchiveUnitNode(unitToggle);
            else if (deptToggle) window.toggleArchiveDeptEmployees(deptToggle, unitId);

            if (unitId) {
                const nextUrl = new URL(window.location.href);
                nextUrl.search = archiveQueryParams(unitId).toString();
                if (nextUrl.href !== window.location.href) {
                    const currentState = window.history.state && typeof window.history.state === 'object'
                        ? window.history.state
                        : {};
                    window.history.pushState({ ...currentState, archiveUnitNavigation: true, archiveUnitId: unitId }, '', nextUrl);
                }
                selectArchiveTreeUnit(unitId);
                updateArchiveStats(unitId, unitName);
            }
            return;
        }
        window.navigateArchiveUnit(unitLink);
    }, true);
    window.addEventListener('popstate', (event) => {
        const explorer = document.getElementById('archive-folder-explorer');
        if (!explorer || new URL(explorer.dataset.indexUrl, window.location.href).pathname !== window.location.pathname) return;
        event.stopImmediatePropagation();
        const unitId = new URLSearchParams(window.location.search).get('unit_id');
        const link = unitId
            ? Array.from(explorer.querySelectorAll('a[data-archive-unit-link]')).find((item) => item.dataset.archiveUnitId === unitId) || null
            : null;
        window.navigateArchiveUnit(link, false, unitId);
    }, true);
    document.addEventListener('click', (e) => {
        const picker = document.getElementById('archive-upload-emp-picker');
        const resultsEl = document.getElementById('archive-emp-search-results');
        if (picker && resultsEl && !picker.contains(e.target)) {
            resultsEl.classList.add('hidden');
        }
    });
    let lastLocalArchiveMutationAt = 0;

    function refreshArchiveLive() {
        const workspace = document.getElementById('archive-workspace');
        if (!workspace || !window.UasRealtime) return;

        const statsPanel = document.getElementById('archive-stats-panel');
        if (
            statsPanel &&
            !statsPanel.classList.contains('hidden') &&
            typeof window.refreshArchiveStatsSummary === 'function'
        ) {
            window.refreshArchiveStatsSummary();
        }

        const treeContainer = document.getElementById('archive-tree-container');
        if (treeContainer && !treeContainer.classList.contains('hidden')) {
            window.UasRealtime.refreshContainer('#archive-tree-container');
        }

        const tbody = document.getElementById('archive-tbody');
        const mobileList = document.getElementById('archive-mobile-list');
        if (tbody || mobileList) {
            window.UasRealtime.refreshTable({
                key: 'archive',
                url: window.location.href,
                tbodyId: 'archive-tbody',
                mobileListId: 'archive-mobile-list',
                onDone: () => {
                    window.__selectedArchiveRow = null;
                    updateArchiveHeaderDocActions(null);
                },
            });
        }
    }

    document.addEventListener('uas:live-form:archive', () => {
        if (!document.getElementById('archive-workspace')) return;
        lastLocalArchiveMutationAt = Date.now();
        window.UasRealtime?.scheduleRefresh('archive-live', 120, refreshArchiveLive, {
            deferWhileHidden: false,
            deferWhileModal: false,
        });
    });
    document.addEventListener('uas:page-load', initArchivePage);
}

initArchivePage();
