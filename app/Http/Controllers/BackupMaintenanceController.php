<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SystemMaintenanceUpdated;
use App\Services\BackupIntegrityService;
use App\Services\EncryptionAtRestService;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Http\Request;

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

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            return response()->json([
                'ok' => true,
                'html' => view('maintenance.partials._backups_workspace', compact('backups', 'integrityReport'))->render(),
            ]);
        }

        return view('maintenance.backups', compact('backups', 'integrityReport'));
    }

    public function store(Request $request)
    {
        $user = $this->authorizeSystemOwner();
        $includeArchives = $request->boolean('include_archives', true);

        $meta = $this->backupService->createBackup($includeArchives, $user->username ?? 'admin');
        $this->backupService->pruneOldBackups(14);

        RealtimeDispatcher::dispatch(new SystemMaintenanceUpdated(
            'backups',
            'backup_created',
            $meta['filename'] ?? null,
            $user?->user_id ? (string) $user->user_id : null
        ));

        $message = "تم إنشاء النسخة الاحتياطية ({$meta['filename']}) بنجاح وبصمة SHA-256 معتمدة.";
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()->route('maintenance.backups.index')
            ->with('success', $message);
    }

    public function download(string $filename)
    {
        $this->authorizeSystemOwner();
        $path = $this->backupService->resolveSafeBackupPath($filename);
        $headers = [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (EncryptionAtRestService::isEncryptedFile($path)) {
            $tmpZip = EncryptionAtRestService::decryptToTempFile($path, 'backup');
            register_shutdown_function(static function () use ($tmpZip): void {
                if (is_file($tmpZip)) {
                    @unlink($tmpZip);
                }
            });

            return response()->download($tmpZip, basename($path), $headers)->deleteFileAfterSend(true);
        }

        return response()->download($path, basename($path), $headers);
    }

    public function verify(string $filename)
    {
        $user = $this->authorizeSystemOwner();
        $result = $this->backupService->verifyBackupChecksum($filename);

        RealtimeDispatcher::dispatch(new SystemMaintenanceUpdated(
            'backups',
            'backup_verified',
            $filename,
            $user?->user_id ? (string) $user->user_id : null
        ));

        if ($result['valid']) {
            $message = "النسخة ({$result['filename']}) سليمة 100% ومطابقة لبصمة SHA-256.";
            if (request()->expectsJson()) {
                return response()->json(['ok' => true, 'message' => $message]);
            }

            return back()->with('success', $message);
        }

        $message = "فشل التحقق من سلامة النسخة ({$result['filename']})!";
        if (request()->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        return back()->with('error', $message);
    }

    public function destroy(string $filename)
    {
        $user = $this->authorizeSystemOwner();
        $this->backupService->deleteBackup($filename);

        RealtimeDispatcher::dispatch(new SystemMaintenanceUpdated(
            'backups',
            'backup_deleted',
            $filename,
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

        RealtimeDispatcher::dispatch(new SystemMaintenanceUpdated(
            'backups',
            'archive_verified',
            null,
            $user?->user_id ? (string) $user->user_id : null
        ));

        $msg = "اكتمل فحص سلامة الأرشيف: {$report['healthy_count']} سليم من أصل {$report['total_versions']}";
        if ($report['issues_count'] > 0) {
            $errMsg = $msg." (تم رصد {$report['issues_count']} ملاحظة تحتاج للمراجعة).";
            if (request()->expectsJson()) {
                return response()->json(['ok' => true, 'warning' => true, 'message' => $errMsg]);
            }

            return redirect()->route('maintenance.backups.index')
                ->with('error', $errMsg);
        }

        $okMsg = $msg.' دون أي أخطاء أو ملفات مفقودة.';
        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $okMsg]);
        }

        return redirect()->route('maintenance.backups.index')
            ->with('success', $okMsg);
    }
}
