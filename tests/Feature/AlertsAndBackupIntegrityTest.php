<?php

namespace Tests\Feature;

use App\Models\ContractorContract;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use App\Services\BackupIntegrityService;
use App\Services\EncryptionAtRestService;
use App\Services\OperationalAlertService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class AlertsAndBackupIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_operational_alerts_scan_scoped_isolation_and_dismiss_reset(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'م. سامي ساعات أ '.$suffix,
        ], 'hourly');
        ContractorContract::create([
            'employee_id' => $empA->employee_id,
            'contract_number' => 'CON-AL-A-'.$suffix,
            'wage_system' => 'ساعة',
            'approved_wage' => 2000,
            'weekly_hours' => 8,
            'contract_start_date' => now()->subMonth()->toDateString(),
            'contract_end_date' => now()->addDays(5)->toDateString(),
        ]);

        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => 'م. عادل ساعات ب '.$suffix,
        ], 'hourly');
        ContractorContract::create([
            'employee_id' => $empB->employee_id,
            'contract_number' => 'CON-AL-B-'.$suffix,
            'wage_system' => 'ساعة',
            'approved_wage' => 2000,
            'weekly_hours' => 8,
            'contract_start_date' => now()->subMonth()->toDateString(),
            'contract_end_date' => now()->addDays(3)->toDateString(),
        ]);

        // قرار إداري سارٍ يقترب تاريخ انتهائه في وحدة الكلية أ
        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'SABBATICAL_TEST'],
            ['type_name_ar' => 'تفرغ علمي', 'requires_end_date' => true, 'is_active' => true]
        );
        $expiringDecision = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-EXP-'.$suffix,
            'issue_date' => now()->subMonths(6)->toDateString(),
            'effective_start_date' => now()->subMonths(6)->toDateString(),
            'effective_end_date' => now()->addDays(10)->toDateString(),
            'is_valid' => true,
            'notes' => 'قرار اختبار انتهاء المدة',
            'created_at' => now(),
        ]);
        $expiringDecision->employees()->sync([$empA->employee_id => ['is_primary' => true]]);

        // 1. اختبار أوامر الكونسول والمهام المجدولة (متزامن + طابور)
        $this->assertEquals(0, Artisan::call('uas:alerts-scan'));
        $this->assertEquals(0, Artisan::call('uas:alerts-scan', ['--queue' => true]));

        // 2. اختبار عزل النطاق على مستوى الكلية في شريط التنبيهات العلوي
        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        try {
            $resp = $this->get(route('dashboard'));
            $resp->assertStatus(200)
                ->assertSee('header-alerts-toggle')
                ->assertSee(route('alerts.index'), false)
                ->assertSee(route('alerts.summary'), false)
                ->assertDontSee($empB->full_name_ar);

            $alertsPageResp = $this->get(route('alerts.index'));
            $alertsPageResp->assertStatus(200)
                ->assertSee('مركز الإشعارات والتنبيهات التشغيلية')
                ->assertSee($empA->full_name_ar)
                ->assertDontSee($empB->full_name_ar);

            $summaryResp = $this->getJson(route('alerts.summary'))
                ->assertStatus(200)
                ->assertJsonStructure(['alerts', 'unread_count', 'dismissed_count', 'scanned_at']);
            $summaryJson = (string) json_encode($summaryResp->json('alerts'), JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString($empA->full_name_ar, $summaryJson);
            $this->assertStringNotContainsString($empB->full_name_ar, $summaryJson);

            $alertService = app(OperationalAlertService::class);
            $userAlerts = $alertService->alertsForUser($facultyAdminA);
            $targetAlert = collect($userAlerts['alerts'])->firstWhere('employee_id', $empA->employee_id);
            $this->assertNotNull($targetAlert);

            $decisionAlert = collect($userAlerts['alerts'])->firstWhere('category', 'decision_expiry');
            $this->assertNotNull($decisionAlert);
            $this->assertStringContainsString($expiringDecision->decision_number, $decisionAlert['title']);
            $this->assertStringNotContainsString('http://localhost', $decisionAlert['url']);

            // 3. تجاهل التنبيه عبر JSON ثم استعادته وفحص المسح الفوري
            $this->postJson(route('alerts.scan'))
                ->assertStatus(200)
                ->assertJsonStructure(['alerts', 'unread_count', 'dismissed_count', 'scanned_at']);

            $this->postJson(route('alerts.dismiss'), [
                'alert_key' => $targetAlert['alert_key'],
            ])->assertStatus(200)->assertJsonStructure(['alerts', 'unread_count', 'dismissed_count']);

            $afterDismiss = $alertService->alertsForUser($facultyAdminA);
            $this->assertNull(collect($afterDismiss['alerts'])->firstWhere('alert_key', $targetAlert['alert_key']));
            $this->assertGreaterThanOrEqual(1, $afterDismiss['dismissed_count']);

            $this->postJson(route('alerts.reset'))
                ->assertStatus(200)
                ->assertJsonPath('dismissed_count', 0);
            $afterReset = $alertService->alertsForUser($facultyAdminA);
            $this->assertNotNull(collect($afterReset['alerts'])->firstWhere('alert_key', $targetAlert['alert_key']));

            // 4. الموظف الذاتي يرى تنبيه عقده الشخصي فقط ولا يرى كشوف الرواتب العامة
            $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $empA);
            $this->actingAsAppUser($selfUser);
            $selfAlerts = $alertService->alertsForUser($selfUser);
            $this->assertNotNull(collect($selfAlerts['alerts'])->firstWhere('employee_id', $empA->employee_id));
            $this->assertNull(collect($selfAlerts['alerts'])->firstWhere('category', 'payroll'));
        } finally {
            app(OperationalAlertService::class)->resetDismissedForUser($facultyAdminA);
            OperationalAlertService::clearSnapshotCache();
        }
    }

    public function test_backup_creation_checksum_verification_and_archive_integrity_scan(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        // 1. غير المخولين بصلاحية manage_users يُمنعون عبر تحويل للرئيسية في المتصفح و403 في JSON
        $this->get(route('maintenance.backups.index'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
        $this->getJson(route('maintenance.backups.index'))->assertStatus(403);
        $this->postJson(route('maintenance.backups.store'))->assertStatus(403);

        $this->actingAsSuperAdmin();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. فحص السلامة '.Str::random(4),
        ]);
        $docType = DocumentType::firstOrFail();

        $this->post(route('archive.store'), [
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة اختبار سلامة البصمة',
            'auto_link_number' => 'INT-'.Str::random(5),
            'document_file' => $this->fakePdf('integrity_test.pdf'),
        ])->assertRedirect(route('archive.index'));

        $doc = Document::where('employee_id', $emp->employee_id)->with('versions')->latest('created_at')->firstOrFail();
        $version = $doc->versions->firstOrFail();

        $createdBackupFilename = null;
        $integrityReportPath = app(BackupIntegrityService::class)->backupDirectory().DIRECTORY_SEPARATOR.'last_integrity_report.json';
        $hadIntegrityBefore = file_exists($integrityReportPath) ? file_get_contents($integrityReportPath) : null;

        try {
            // 2. شاشة النسخ الاحتياطي وسلامة الأرشيف
            $this->get(route('maintenance.backups.index'))->assertStatus(200);

            // 3. فحص سلامة الأرشيف قبل حذف الملف (يُفترض أن النسخة سليمة)
            $this->post(route('maintenance.archive.verify'))->assertRedirect(route('maintenance.backups.index'));
            $report = app(BackupIntegrityService::class)->getLatestIntegrityReport();
            $this->assertNotNull($report);
            $this->assertGreaterThanOrEqual(1, $report['healthy_count']);

            // 4. محاكاة فقد ملف فيزيائي من القرص ورصده عبر أمر الكونسول uas:verify-archive
            Storage::disk('local')->delete($version->storage_key);
            $this->assertEquals(0, Artisan::call('uas:verify-archive'));
            $reportAfterMissing = app(BackupIntegrityService::class)->getLatestIntegrityReport();
            $this->assertGreaterThanOrEqual(1, $reportAfterMissing['missing_count']);
            $missingIds = collect($reportAfterMissing['missing_files'])->pluck('version_id')->all();
            $this->assertContains($version->document_version_id, $missingIds);

            // 5. إنشاء نسخة احتياطية كاملة (قاعدة البيانات فقط هنا لسرعة الاختبار ثم مع الأرشيف) والتحقق منها وتنزيلها ثم حذفها
            $this->post(route('maintenance.backups.store'), [
                'include_archives' => 0,
            ])->assertRedirect(route('maintenance.backups.index'));

            $backups = app(BackupIntegrityService::class)->listBackups();
            $this->assertNotEmpty($backups);
            $createdBackupFilename = $backups[0]['filename'];

            $this->post(route('maintenance.backups.verify', $createdBackupFilename))
                ->assertSessionHas('success');

            $backupPath = app(BackupIntegrityService::class)->resolveSafeBackupPath($createdBackupFilename);
            $this->assertTrue(EncryptionAtRestService::isEncryptedFile($backupPath));
            $tempZip = EncryptionAtRestService::decryptToTempFile($backupPath, 'backup');
            try {
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($tempZip) === true);
                $this->assertNotFalse($zip->getFromName('manifest.json'));
                $zip->close();
            } finally {
                if (file_exists($tempZip)) {
                    @unlink($tempZip);
                }
            }

            $this->get(route('maintenance.backups.download', $createdBackupFilename))
                ->assertStatus(200);

            $this->delete(route('maintenance.backups.destroy', $createdBackupFilename))
                ->assertRedirect(route('maintenance.backups.index'));
            $this->assertFileDoesNotExist($backupPath);
            $createdBackupFilename = null;
        } finally {
            if ($createdBackupFilename) {
                try {
                    app(BackupIntegrityService::class)->deleteBackup($createdBackupFilename);
                } catch (\Throwable) {
                }
            }
            if ($hadIntegrityBefore !== null) {
                file_put_contents($integrityReportPath, $hadIntegrityBefore);
            } elseif (file_exists($integrityReportPath)) {
                @unlink($integrityReportPath);
            }
            OperationalAlertService::clearSnapshotCache();
        }
    }
}
