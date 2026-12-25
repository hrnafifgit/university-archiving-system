@extends('layouts.app')

@section('title', 'جامعة إب - النسخ الاحتياطي وسلامة الأرشيف')

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:actions>
            <span class="sr-only">النسخ الاحتياطي وسلامة الأرشيف</span>
            @if(\App\Models\AppUser::canCurrent('audit_logs.create'))
                <form method="POST" action="{{ route('maintenance.archive.verify') }}" data-live-form="maintenance" class="inline m-0 shrink-0">
                    @csrf
                    <x-subnav-action type="submit" icon="fa-solid fa-fingerprint text-primary" label="فحص" title="فحص سلامة ملفات الأرشيف" />
                </form>

                @if(\App\Models\AppUser::current()?->isPrimarySystemOwner())
                    <x-subnav-action type="button" onclick="openModal('modal-export-recovery-key')" icon="fa-solid fa-key text-amber-600" label="المفتاح" title="تصدير مفتاح الاستعادة المشفّر (.uas-key)" />
                    <x-subnav-action type="button" onclick="openModal('modal-restore-backup')" icon="fa-solid fa-upload text-indigo-600" label="استرداد" title="استرداد نسخة احتياطية كاملة من جهازك (.zip)" />
                @endif

                <form id="form-backup-save" method="POST" action="{{ route('maintenance.backups.store') }}" data-allow-multi-submit class="m-0 inline-flex flex-wrap items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-lg pr-2 pl-0.5 py-0.5 max-w-full">
                    @csrf
                    <input type="hidden" name="include_archives" value="0">
                    <input type="hidden" name="include_ai" value="0">
                    <input type="hidden" name="include_settings" value="1">
                    <input type="hidden" name="strict_pg_dump" value="1">
                    <label class="inline-flex items-center gap-1 font-bold text-slate-700 cursor-pointer whitespace-nowrap text-compact" title="يشمل الأرشيف والصور والمرفقات قيد الاعتماد">
                        <input type="checkbox" name="include_archives" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span>الملفات</span>
                    </label>
                    <label class="inline-flex items-center gap-1 font-bold text-slate-700 cursor-pointer whitespace-nowrap text-compact" title="يشمل قواعد بيانات المساعد الذكي وملفات RAG">
                        <input type="checkbox" name="include_ai" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span>AI</span>
                    </label>
                    <x-subnav-action type="button" id="btn-backup-save-as" onclick="window.uasSaveBackupToPath?.()" variant="primary" icon="fa-solid fa-floppy-disk" label="حفظ نسخة" title="إنشاء نسخة متكاملة وحفظها في المسار الذي تحدده على جهازك" />
                </form>
            @endif
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection

@section('content')
<div id="maintenance-backups-workspace" data-live-url="{{ route('maintenance.backups.index') }}" class="flex-1 flex flex-col gap-2 min-h-0 overflow-y-auto no-scrollbar pb-2 lg:pb-4">
    @include('maintenance.partials._backups_workspace')
</div>

@if(\App\Models\AppUser::current()?->isPrimarySystemOwner())
    <x-modal id="modal-restore-backup" title="استرداد نسخة من الجهاز" icon="fa-solid fa-upload" headerClass="bg-indigo-900 text-white" maxWidth="max-w-md">
        <form id="form-backup-restore" method="POST" action="{{ route('maintenance.backups.restore') }}" enctype="multipart/form-data" data-backup-restore-form data-allow-multi-submit class="p-4 space-y-3 text-xs">
            @csrf
            <div class="rounded-lg bg-indigo-50 border border-indigo-200 px-3 py-2 text-indigo-950 font-medium">
                تُؤخذ نسخة أمان تلقائياً قبل استبدال البيانات والملفات.
            </div>

            <div>
                <label for="restore_backup_file" class="block text-compact font-bold text-slate-700 mb-1">
                    اختر ملف النسخة (.zip) <span class="text-rose-600">*</span>
                </label>
                <input type="file"
                       id="restore_backup_file"
                       name="backup_file"
                       accept=".zip,application/zip"
                       required
                       class="block w-full text-xs text-slate-700 bg-white border border-slate-300 rounded-lg p-1.5 cursor-pointer file:ml-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                <p id="restore_file_info" class="mt-1 text-2xs text-slate-500"></p>
            </div>

            <div class="flex flex-wrap items-center gap-4 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2">
                <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
                    <input type="hidden" name="restore_db" value="0">
                    <input type="checkbox" name="restore_db" value="1" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>القاعدة</span>
                </label>
                <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
                    <input type="hidden" name="restore_files" value="0">
                    <input type="checkbox" name="restore_files" value="1" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>الملفات</span>
                </label>
                <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
                    <input type="hidden" name="restore_ai" value="0">
                    <input type="checkbox" name="restore_ai" value="1" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>AI</span>
                </label>
            </div>

            <label class="flex items-center gap-2 rounded-lg bg-amber-50/70 border border-amber-200 px-3 py-2 text-amber-950 cursor-pointer">
                <input type="checkbox" name="confirm_restore" value="1" required class="rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                <span class="font-semibold">أؤكد استبدال البيانات الحالية بهذه النسخة.</span>
            </label>

            <div id="restore_progress_box" class="hidden rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-slate-700 font-semibold flex items-center gap-2">
                <i class="fa-solid fa-spinner fa-spin text-indigo-600"></i>
                <span id="restore_progress_text">جاري الاسترداد وتجهيز النظام...</span>
            </div>

            <div id="restore_error_box" class="hidden rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-rose-800 font-semibold"></div>

            <x-modal-footer closeId="modal-restore-backup" submitLabel="استرداد الآن" submitIcon="fa-solid fa-rotate-left" />
        </form>
    </x-modal>

    <x-modal id="modal-export-recovery-key" title="تصدير مفتاح الاستعادة (.uas-key)" icon="fa-solid fa-key" headerClass="bg-amber-900 text-white" maxWidth="max-w-md">
        <form method="POST" action="{{ route('maintenance.backups.recovery_key') }}" class="p-4 space-y-3 text-xs">
            @csrf
            <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-amber-900 font-medium">
                احفظ الملف منفصلاً عن النسخة الاحتياطية؛ يُلزم فقط عند النقل لخادم جديد.
            </div>
            <div>
                <label class="block text-compact font-bold text-slate-700 mb-1">كلمة المرور (12+ حرفاً) <span class="text-rose-600">*</span></label>
                <input type="password" name="passphrase" required minlength="12" autocomplete="new-password"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-compact font-bold text-slate-700 mb-1">تأكيد كلمة المرور <span class="text-rose-600">*</span></label>
                <input type="password" name="passphrase_confirmation" required minlength="12" autocomplete="new-password"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
            </div>
            <x-modal-footer closeId="modal-export-recovery-key" submitLabel="تنزيل المفتاح" submitIcon="fa-solid fa-download" />
        </form>
    </x-modal>
@endif

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    function buildSuggestedName(form) {
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        let scope = 'full';
        if (form) {
            const hasArchives = Array.from(form.querySelectorAll('input[type="checkbox"][name="include_archives"]')).some((el) => el.checked);
            const hasAi = Array.from(form.querySelectorAll('input[type="checkbox"][name="include_ai"]')).some((el) => el.checked);
            if (hasArchives && hasAi) scope = 'full';
            else if (hasArchives && !hasAi) scope = 'core';
            else if (!hasArchives && hasAi) scope = 'db-ai';
            else scope = 'db-only';
        }
        return `uas_backup_${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}-${pad(now.getSeconds())}_${scope}_sql.zip`;
    }

    async function refreshBackupsWorkspace() {
        const el = document.querySelector('#maintenance-backups-workspace');
        if (!el || !window.UasRealtime) return;
        await window.UasRealtime.refreshContainer('#maintenance-backups-workspace', el.getAttribute('data-live-url') || window.location.href);
    }

    async function saveUrlToFileHandle(url, fileHandle) {
        const dlRes = await fetch(url, { credentials: 'same-origin' });
        if (!dlRes.ok) throw new Error('download_failed');
        const writable = await fileHandle.createWritable();
        if (dlRes.body && typeof dlRes.body.pipeTo === 'function') {
            await dlRes.body.pipeTo(writable);
        } else {
            await writable.write(await dlRes.blob());
            await writable.close();
        }
    }

    function triggerFallbackDownload(url, filename) {
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    window.uasSaveBackupToPath = async function () {
        const form = document.getElementById('form-backup-save');
        const btn = document.getElementById('btn-backup-save-as');
        if (!form || (btn && btn.disabled)) return;

        const suggestedName = buildSuggestedName(form);
        let fileHandle = null;

        if (typeof window.showSaveFilePicker === 'function') {
            try {
                fileHandle = await window.showSaveFilePicker({
                    suggestedName,
                    types: [{
                        description: 'ZIP Backup',
                        accept: { 'application/zip': ['.zip'] },
                    }],
                });
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                fileHandle = null;
            }
        }

        if (btn) btn.disabled = true;
        window.showUasToast?.('جاري إنشاء النسخة الاحتياطية...', 'info', 8000);

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                },
                credentials: 'same-origin',
            });
            const data = (res.headers.get('content-type') || '').includes('application/json') ? await res.json() : null;
            if (!res.ok || !data || data.ok === false) {
                window.showUasToast?.(data?.message || 'تعذر إنشاء النسخة.', 'error', 6000);
                return;
            }

            if (data.download_url) {
                if (fileHandle) {
                    await saveUrlToFileHandle(data.download_url, fileHandle);
                    window.showUasToast?.(`تم الحفظ: ${fileHandle.name || data.filename}`, data.warning ? 'warning' : 'success', 5000);
                } else {
                    triggerFallbackDownload(data.download_url, data.filename || suggestedName);
                    window.showUasToast?.(`تم إنشاء النسخة وبدأ التنزيل: ${data.filename}`, data.warning ? 'warning' : 'success', 5000);
                }
            }
            await refreshBackupsWorkspace();
        } catch (err) {
            console.error('Backup save error:', err);
            window.showUasToast?.('حدث خطأ أثناء حفظ النسخة.', 'error', 5500);
        } finally {
            if (btn) btn.disabled = false;
        }
    };

    window.uasDownloadBackupToPath = async function (event, link) {
        const url = link?.getAttribute('href');
        const filename = link?.getAttribute('data-filename') || buildSuggestedName(null);
        if (!url || typeof window.showSaveFilePicker !== 'function') return true;

        event.preventDefault();
        let fileHandle = null;
        try {
            fileHandle = await window.showSaveFilePicker({
                suggestedName: filename,
                types: [{
                    description: 'ZIP Backup',
                    accept: { 'application/zip': ['.zip'] },
                }],
            });
        } catch (err) {
            if (err && err.name === 'AbortError') return false;
            window.location.href = url;
            return false;
        }

        window.showUasToast?.('جاري حفظ النسخة في المسار المحدد...', 'info', 6000);
        try {
            await saveUrlToFileHandle(url, fileHandle);
            window.showUasToast?.(`تم الحفظ: ${fileHandle.name || filename}`, 'success', 4500);
        } catch (err) {
            console.error('Download save error:', err);
            window.showUasToast?.('تعذر حفظ النسخة في المسار المحدد.', 'error', 5000);
        }
        return false;
    };
})();
</script>
@endsection
