<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Services\BackupIntegrityService;
use App\Services\EncryptionAtRestService;
use Illuminate\Http\Request;

class BackupMaintenanceController extends Controller
{
    public function __construct(
        private readonly BackupIntegrityService $backupService
    ) {}

    public function index()
    {
        $backups = $this->backupService->listBackups();
        $integrityReport = $this->backupService->getLatestIntegrityReport();

        return view('maintenance.backups', compact('backups', 'integrityReport'));
    }

    public function store(Request $request)
    {
        $user = AppUser::current($request);
        $includeArchives = $request->boolean('include_archives', true);

        $meta = $this->backupService->createBackup($includeArchives, $user?->username ?? 'admin');
        $this->backupService->pruneOldBackups(14);

        return redirect()->route('maintenance.backups.index')
            ->with('success', "تم إنشاء النسخة الاحتياطية ({$meta['filename']}) بنجاح وبصمة SHA-256 معتمدة.");
    }

    public function download(string $filename)
    {
        $path = $this->backupService->resolveSafeBackupPath($filename);
        if (EncryptionAtRestService::isEncryptedFile($path)) {
            $tmpZip = EncryptionAtRestService::decryptToTempFile($path, 'backup');

            return response()->download($tmpZip, basename($path))->deleteFileAfterSend(true);
        }

        return response()->download($path, basename($path));
    }

    public function verify(string $filename)
    {
        $result = $this->backupService->verifyBackupChecksum($filename);

        if ($result['valid']) {
            return back()->with('success', "النسخة ({$result['filename']}) سليمة 100% ومطابقة لبصمة SHA-256.");
        }

        return back()->with('error', "فشل التحقق من سلامة النسخة ({$result['filename']})!");
    }

    public function destroy(string $filename)
    {
        $this->backupService->deleteBackup($filename);

        return redirect()->route('maintenance.backups.index')
            ->with('success', 'تم حذف النسخة الاحتياطية بنجاح.');
    }

    public function verifyArchive()
    {
        $report = $this->backupService->verifyArchiveIntegrity();

        $msg = "اكتمل فحص سلامة الأرشيف: {$report['healthy_count']} سليم من أصل {$report['total_versions']}";
        if ($report['issues_count'] > 0) {
            return redirect()->route('maintenance.backups.index')
                ->with('error', $msg." (تم رصد {$report['issues_count']} ملاحظة تحتاج للمراجعة).");
        }

        return redirect()->route('maintenance.backups.index')
            ->with('success', $msg.' دون أي أخطاء أو ملفات مفقودة.');
    }
}
