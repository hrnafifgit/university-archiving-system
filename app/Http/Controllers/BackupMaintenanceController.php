<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Services\AuditLogService;
use App\Services\BackupIntegrityService;
use App\Services\EncryptionAtRestService;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BackupMaintenanceController extends Controller
{
    public function __construct(
        private readonly BackupIntegrityService $backupService
    ) {}

    public function index(Request $request)
    {
        $this->authorizeSystemOwner();
        $backups = $this->backupService->listBackups();
        $integrityReport = $this->backupService->getLatestIntegrityReport();
        $keyFingerprint = EncryptionAtRestService::keyFingerprint();

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            return response()->json([
                'ok' => true,
                'html' => view('maintenance.partials._backups_workspace', compact('backups', 'integrityReport', 'keyFingerprint'))->render(),
            ]);
        }

        return view('maintenance.backups', compact('backups', 'integrityReport', 'keyFingerprint'));
    }

    public function store(Request $request)
    {
        $user = $this->authorizeSystemOwner();
        $includeArchives = $request->boolean('include_archives', true);
        $includeAi = $request->boolean('include_ai', true);
        $includeSettings = $request->boolean('include_settings', true);
        $strictPgDump = $request->boolean('strict_pg_dump', false);

        try {
            $meta = $this->backupService->createBackup(
                $includeArchives,
                $user->username ?? 'admin',
                $includeAi,
                $includeSettings,
                $strictPgDump
            );
            $keepCount = max(1, (int) config('services.backup.keep_count', 30));
            $this->backupService->pruneOldBackups($keepCount);
        } catch (\Throwable $e) {
            Log::error('Manual backup creation failed', ['exception' => $e->getMessage()]);
            $safeDetail = ($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException || ! app()->environment('production'))
                ? $e->getMessage()
                : 'حدث خطأ داخلي أثناء إنشاء النسخة الاحتياطية؛ يرجى مراجعة سجلات الخادم.';
            $errMessage = 'تعذر إنشاء النسخة الاحتياطية: '.$safeDetail;
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $errMessage], 500);
            }

            return redirect()->route('maintenance.backups.index')->with('error', $errMessage);
        }

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        $warnings = is_array($meta['warnings'] ?? null) ? $meta['warnings'] : [];
        $downloadUrl = route('maintenance.backups.download', $meta['filename']);
        if (! empty($warnings) || ($meta['db_dump_method'] ?? '') !== 'pg_dump_sql' && config('database.default') === 'pgsql') {
            $warnMsg = "تم إنشاء النسخة ({$meta['filename']}) ولكن مع تحذير ({$meta['db_dump_method']}): ".implode(' | ', $warnings);
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'warning' => true,
                    'message' => $warnMsg,
                    'meta' => $meta,
                    'download_url' => $downloadUrl,
                    'filename' => $meta['filename'],
                ]);
            }

            return redirect()->route('maintenance.backups.index')->with('error', $warnMsg);
        }

        $message = "تم إنشاء النسخة الاحتياطية الكاملة ({$meta['filename']}) بنجاح (أرشيف: {$meta['archived_files_count']}، AI: {$meta['ai_files_count']}) وبصمة SHA-256 وHMAC معتمدة.";
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'meta' => $meta,
                'download_url' => $downloadUrl,
                'filename' => $meta['filename'],
            ]);
        }

        return redirect()->route('maintenance.backups.index')
            ->with('success', $message);
    }

    public function restoreFromUpload(Request $request)
    {
        $user = $this->authorizeSystemOwner();
        if (! $user->isPrimarySystemOwner()) {
            abort(403, 'استعادة النظام من نسخة احتياطية محصورة بحساب مالك النظام الرئيسي (admin) فقط.');
        }

        $request->validate([
            'backup_file' => 'required|file|max:524288',
            'restore_db' => 'nullable|boolean',
            'restore_files' => 'nullable|boolean',
            'restore_ai' => 'nullable|boolean',
            'confirm_restore' => 'accepted',
        ], [
            'backup_file.required' => 'يرجى اختيار ملف النسخة الاحتياطية المشفّرة (.zip.enc أو .zip).',
            'confirm_restore.accepted' => 'يرجى تأكيد الموافقة على استبدال البيانات الحالية مع أخذ نسخة أمان تلقائية أولاً.',
        ]);

        $uploaded = $request->file('backup_file');
        $originalName = $uploaded->getClientOriginalName();
        $lowerOriginal = strtolower($originalName);
        if (! str_ends_with($lowerOriginal, '.zip.enc') && ! str_ends_with($lowerOriginal, '.zip') && ! str_ends_with($lowerOriginal, '.enc')) {
            $msg = 'يجب أن يكون ملف النسخة الاحتياطية المشفّرة بامتداد .zip.enc أو .zip أو .enc.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $restoreDb = $request->boolean('restore_db', true);
        $restoreFiles = $request->boolean('restore_files', true);
        $restoreAi = $request->boolean('restore_ai', true);

        if (! $restoreDb && ! $restoreFiles && ! $restoreAi) {
            $msg = 'يرجى تحديد عنصر واحد على الأقل للاستعادة (قاعدة البيانات أو الملفات أو AI).';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $tmpUploadDir = storage_path('app/private/tmp');
        if (! is_dir($tmpUploadDir)) {
            mkdir($tmpUploadDir, 0700, true);
        }
        $tmpPath = $tmpUploadDir.DIRECTORY_SEPARATOR.'upload_restore_'.bin2hex(random_bytes(8)).'.enc';
        $uploaded->move($tmpUploadDir, basename($tmpPath));

        if (! EncryptionAtRestService::isEncryptedFile($tmpPath)) {
            @unlink($tmpPath);
            $msg = 'تم رفض الملف: لا يُقبل استرداد إلا النسخ الاحتياطية المشفّرة بالكامل بتشفير النظام المعتمد (XChaCha20-Poly1305).';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        try {
            $result = $this->backupService->restoreFromArchiveFile($tmpPath, [
                'restore_db' => $restoreDb,
                'restore_files' => $restoreFiles,
                'restore_ai' => $restoreAi,
                'require_encrypted' => true,
                'ignore_key_mismatch' => false,
                'actor' => $user->username ?? 'admin',
                'source_name' => $originalName,
                'create_safety_backup' => true,
                'use_maintenance_mode' => false,
            ]);

            $summary = "تم استرداد النظام بنجاح من ({$originalName}) — الجداول: {$result['tables_restored']} | الملفات: {$result['files_restored']} | AI: {$result['ai_files_restored']}. تم حفظ نسخة أمان تلقائية باسم: {$result['safety_backup']}.";
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $summary,
                    'result' => $result,
                ]);
            }

            return redirect()->route('maintenance.backups.index')->with('success', $summary);
        } catch (\Throwable $e) {
            Log::error('UI backup restore failed', [
                'source' => $originalName,
                'exception' => $e->getMessage(),
            ]);
            $safeDetail = ($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException || ! app()->environment('production'))
                ? $e->getMessage()
                : 'حدث خطأ داخلي أثناء استرداد النسخة الاحتياطية؛ يرجى مراجعة سجلات الخادم.';
            $errMsg = 'تعذر استرداد النسخة الاحتياطية: '.$safeDetail;
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $errMsg], 422);
            }

            return redirect()->route('maintenance.backups.index')->with('error', $errMsg);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public function download(string $filename)
    {
        $user = $this->authorizeSystemOwner();
        $path = $this->backupService->resolveSafeBackupPath($filename);

        if (! EncryptionAtRestService::isEncryptedFile($path)) {
            abort(422, 'النسخة الاحتياطية غير مشفّرة بالتشفير المعتمد ولا يُسمح بتنزيل نسخ غير مشفّرة.');
        }

        $safeBase = basename($path);
        $downloadName = str_ends_with(strtolower($safeBase), '.enc') ? $safeBase : $safeBase.'.enc';

        AuditLogService::log('SYSTEM_BACKUP_DOWNLOAD', 'system_backups', null, null, [
            'filename' => $safeBase,
            'download_name' => $downloadName,
            'encrypted' => true,
            'cipher' => EncryptionAtRestService::CIPHER_NAME,
            'actor' => $user->username ?? 'admin',
        ]);

        return response()->download($path, $downloadName, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportRecoveryKey(Request $request)
    {
        $user = $this->authorizeSystemOwner();
        if (! $user->isPrimarySystemOwner()) {
            abort(403, 'تصدير حزمة مفتاح الاستعادة محصور بحساب مالك النظام الرئيسي (admin) فقط.');
        }

        $validated = $request->validate([
            'passphrase' => 'required|string|min:12|max:200|confirmed',
        ], [
            'passphrase.min' => 'يجب ألا تقل كلمة مرور حزمة مفتاح الاستعادة عن 12 حرفاً.',
            'passphrase.confirmed' => 'تأكيد كلمة مرور حزمة مفتاح الاستعادة غير متطابق.',
        ]);

        $bundleJson = EncryptionAtRestService::exportRecoveryKeyBundle((string) $validated['passphrase']);
        $filename = 'uas_recovery_key_'.now()->format('Ymd_His').'.uas-key';

        AuditLogService::log('SYSTEM_RECOVERY_KEY_EXPORT', 'system_backups', null, null, [
            'filename' => $filename,
            'key_fingerprint' => EncryptionAtRestService::keyFingerprint(),
        ]);

        return response($bundleJson, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(string $filename)
    {
        $user = $this->authorizeSystemOwner();
        $result = $this->backupService->verifyBackupChecksum($filename);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        if ($result['valid']) {
            $details = [
                'ZIP: سليم',
                'SHA-256: مطابق',
                'HMAC: مطابق',
            ];
            if (! empty($result['inner_checksums_present'])) {
                $details[] = 'بصمات الملفات الداخلية: مطابقة';
            }
            if (($result['key_fingerprint_match'] ?? null) === true) {
                $details[] = 'مفتاح التشفير: متوافق';
            } elseif (($result['key_fingerprint_match'] ?? null) === false) {
                $details[] = 'تحذير: بصمة APP_KEY غير مطابقة للخادم الحالي!';
            }
            $message = "النسخة ({$result['filename']}) سليمة ({$result['db_dump_method']}) — ".implode(' | ', $details);
            $hasKeyMismatch = ($result['key_fingerprint_match'] ?? null) === false;
            if (request()->expectsJson()) {
                return response()->json(['ok' => true, 'warning' => $hasKeyMismatch, 'message' => $message, 'result' => $result]);
            }

            return back()->with($hasKeyMismatch ? 'error' : 'success', $message);
        }

        $message = "فشل التحقق من سلامة النسخة ({$result['filename']})!";
        if (request()->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message, 'result' => $result], 422);
        }

        return back()->with('error', $message);
    }

    public function destroy(string $filename)
    {
        $user = $this->authorizeSystemOwner();
        $this->backupService->deleteBackup($filename);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        $message = 'تم حذف النسخة الاحتياطية بنجاح.';
        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()->route('maintenance.backups.index')
            ->with('success', $message);
    }

    public function verifyArchive()
    {
        $user = $this->authorizeSystemOwner();
        $report = $this->backupService->verifyArchiveIntegrity();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'maintenance',
            $user?->user_id ? (string) $user->user_id : null
        ));

        $realIssues = (int) ($report['real_issues_count'] ?? $report['issues_count']);
        $seededMissing = (int) ($report['seeded_missing_count'] ?? 0);
        $msg = "اكتمل فحص سلامة الأرشيف: {$report['healthy_count']} سليم من أصل {$report['total_versions']}";
        if ($realIssues > 0) {
            $errMsg = $msg." (تم رصد {$realIssues} ملف فعلي يحتاج مراجعة"
                .($seededMissing > 0 ? " + {$seededMissing} سجل بذور تجريبية" : '').').';
            if (request()->expectsJson()) {
                return response()->json(['ok' => true, 'warning' => true, 'message' => $errMsg]);
            }

            return redirect()->route('maintenance.backups.index')
                ->with('error', $errMsg);
        }

        $okMsg = $msg.($seededMissing > 0
            ? " دون أي أخطاء في الملفات الفعلية ({$seededMissing} سجل بذور تجريبية seeded/ غير مادية)."
            : ' دون أي أخطاء أو ملفات مفقودة.');
        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $okMsg]);
        }

        return redirect()->route('maintenance.backups.index')
            ->with('success', $okMsg);
    }
}
