<?php

namespace Tests\Feature;

use App\Models\OrganizationalUnit;
use App\Services\BackupIntegrityService;
use App\Services\EncryptionAtRestService;
use App\Services\OperationalAlertService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;
use ZipArchive;

class FullSystemBackupAndRestoreTest extends TestCase
{
    use DatabaseTransactions;

    public function test_v2_full_backup_contains_pg_dump_all_storage_settings_ai_and_checksums(): void
    {
        $service = app(BackupIntegrityService::class);
        $meta = $service->createBackup(true, 'phpunit', true, true, true);
        $createdFilename = $meta['filename'];

        try {
            $this->assertSame(BackupIntegrityService::BACKUP_SCHEMA_VERSION, $meta['schema_version']);
            $this->assertSame('pg_dump_sql', $meta['db_dump_method']);
            $this->assertTrue($meta['is_complete']);
            $this->assertSame(EncryptionAtRestService::keyFingerprint(), $meta['key_fingerprint']);
            $this->assertGreaterThan(0, $meta['archived_files_count']);
            $this->assertGreaterThan(0, $meta['ai_files_count']);

            $zipPath = $service->resolveSafeBackupPath($createdFilename);
            $tmpZip = EncryptionAtRestService::decryptToTempFile($zipPath, 'backup');
            try {
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($tmpZip) === true);

                // Database + meta
                $this->assertNotFalse($zip->locateName('database/database_backup.sql'));
                $this->assertNotFalse($zip->locateName('database/db_meta.json'));

                // Settings snapshot must NOT leak APP_KEY or secrets
                $sysInfo = (string) $zip->getFromName('settings/system_info.json');
                $cfgSnap = (string) $zip->getFromName('settings/config_snapshot.json');
                $this->assertNotSame('', $sysInfo);
                $this->assertNotSame('', $cfgSnap);
                $appKey = (string) config('app.key');
                $this->assertStringNotContainsString($appKey, $sysInfo);
                $this->assertStringNotContainsString($appKey, $cfgSnap);
                $this->assertStringContainsString(EncryptionAtRestService::keyFingerprint(), $sysInfo);

                // Internal checksums file present
                $checksums = (string) $zip->getFromName('checksums.sha256');
                $this->assertStringContainsString('database/database_backup.sql', $checksums);
                $this->assertStringContainsString('settings/system_info.json', $checksums);

                // Pending workflow docs & alerts included (previously missing!)
                $names = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $names[] = $zip->getNameIndex($i);
                }
                $this->assertTrue(collect($names)->contains(fn ($n) => str_starts_with((string) $n, 'storage/private_archives/')));
                $this->assertTrue(collect($names)->contains(fn ($n) => str_starts_with((string) $n, 'storage/pending_workflow_docs/')));
                $this->assertTrue(collect($names)->contains(fn ($n) => str_starts_with((string) $n, 'storage/private_alerts/')));
                $this->assertTrue(collect($names)->contains(fn ($n) => str_starts_with((string) $n, 'ai/sqlite/')));
                $this->assertTrue(collect($names)->contains(fn ($n) => str_starts_with((string) $n, 'ai/rag/')));
                // No raw WAL/SHM/log files copied from AI/data
                $this->assertFalse(collect($names)->contains(fn ($n) => str_ends_with((string) $n, '-wal') || str_ends_with((string) $n, '-shm') || str_ends_with((string) $n, '.log')));

                $zip->close();
            } finally {
                if (is_file($tmpZip)) {
                    @unlink($tmpZip);
                }
            }

            // Full verification succeeds
            $verify = $service->verifyBackupChecksum($createdFilename);
            $this->assertTrue($verify['valid']);
            $this->assertTrue($verify['checksum_match']);
            $this->assertTrue($verify['hmac_match']);
            $this->assertTrue($verify['zip_intact']);
            $this->assertTrue($verify['inner_checksums_present']);
            $this->assertTrue($verify['inner_checksums_match']);
            $this->assertTrue($verify['key_fingerprint_match']);

            // Dry-run restore succeeds without altering DB/files
            $exit = Artisan::call('uas:restore', [
                'filename' => $createdFilename,
                '--dry-run' => true,
            ]);
            $this->assertSame(0, $exit);
        } finally {
            try {
                $service->deleteBackup($createdFilename);
            } catch (\Throwable) {
            }
            OperationalAlertService::clearSnapshotCache();
        }
    }

    public function test_recovery_key_bundle_export_and_import_and_primary_owner_restriction(): void
    {
        $owner = $this->actingAsSystemOwner();
        $passphrase = 'VeryStrongBackupPass#2026';

        // Primary owner can export encrypted .uas-key bundle
        $res = $this->post(route('maintenance.backups.recovery_key'), [
            'passphrase' => $passphrase,
            'passphrase_confirmation' => $passphrase,
        ]);
        $res->assertOk();
        $bundleJson = $res->getContent();
        $this->assertStringNotContainsString((string) config('app.key'), $bundleJson);

        // Correct passphrase decrypts cleanly
        $imported = EncryptionAtRestService::importRecoveryKeyBundle($bundleJson, $passphrase);
        $this->assertSame((string) config('app.key'), $imported['app_key']);
        $this->assertSame(EncryptionAtRestService::keyFingerprint(), $imported['key_fingerprint']);

        // Wrong passphrase fails
        try {
            EncryptionAtRestService::importRecoveryKeyBundle($bundleJson, 'WrongPassphrase1234');
            $this->fail('Expected exception for wrong passphrase');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('غير صحيحة', $e->getMessage());
        }

        // Delegated SUPER_ADMIN cannot export recovery key bundle
        $delegated = $this->createScopedUser('university', 'SUPER_ADMIN', OrganizationalUnit::rootUnitId(), null, 'all');
        $this->actingAsAppUser($delegated);
        $this->postJson(route('maintenance.backups.recovery_key'), [
            'passphrase' => $passphrase,
            'passphrase_confirmation' => $passphrase,
        ])->assertForbidden();
    }

    public function test_backups_ui_displays_key_fingerprint_and_seeded_vs_real_separation(): void
    {
        $this->actingAsSystemOwner();
        $res = $this->get(route('maintenance.backups.index'));
        $res->assertOk()
            ->assertSee(EncryptionAtRestService::keyFingerprint())
            ->assertSee('.uas-key')
            ->assertSee('تجريبي')
            ->assertSee('مفقود')
            ->assertSee('حفظ نسخة')
            ->assertSee('استرداد')
            ->assertSee('modal-restore-backup')
            ->assertSee('uasSaveBackupToPath')
            ->assertSee('00:00');
    }

    public function test_standard_backup_filename_format_includes_iso_date_seconds_scope_and_method(): void
    {
        $service = app(BackupIntegrityService::class);
        $ts = Carbon::create(2026, 12, 21, 17, 45, 32, 'Asia/Aden');

        $this->assertSame(
            'uas_backup_2026-12-21_17-45-32_full_sql.zip',
            $service->buildStandardBackupFilename($ts, true, true, 'pg_dump_sql')
        );
        $this->assertSame(
            'uas_backup_2026-12-21_17-45-32_core_sql.zip',
            $service->buildStandardBackupFilename($ts, true, false, 'pg_dump_sql')
        );
        $this->assertSame(
            'uas_backup_2026-12-21_17-45-32_db-ai_sql.zip',
            $service->buildStandardBackupFilename($ts, false, true, 'pg_dump_sql')
        );
        $this->assertSame(
            'uas_backup_2026-12-21_17-45-32_db-only_json.zip',
            $service->buildStandardBackupFilename($ts, false, false, 'json_snapshot')
        );

        $this->assertMatchesRegularExpression(BackupIntegrityService::BACKUP_FILENAME_REGEX, 'uas_backup_2026-12-21_17-45-32_full_sql.zip');
        $this->assertMatchesRegularExpression(BackupIntegrityService::BACKUP_FILENAME_REGEX, 'uas_backup_2026-12-21_17-45-32_full_sql_a1b2.zip');
        // Legacy v1 compatibility
        $this->assertMatchesRegularExpression(BackupIntegrityService::BACKUP_FILENAME_REGEX, 'uas_backup_20261221_171638.zip');
    }

    public function test_manual_store_returns_download_url_with_pg_dump_sql_and_inspect_accepts_decrypted_zip(): void
    {
        $this->actingAsSystemOwner();
        $service = app(BackupIntegrityService::class);
        $createdFilename = null;
        $tmpDecrypted = null;

        try {
            $res = $this->postJson(route('maintenance.backups.store'), [
                'include_archives' => 1,
                'include_ai' => 1,
                'include_settings' => 1,
                'strict_pg_dump' => 1,
            ]);
            $res->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('meta.db_dump_method', 'pg_dump_sql')
                ->assertJsonPath('meta.is_complete', true);

            $createdFilename = (string) $res->json('filename');
            $this->assertNotSame('', $createdFilename);
            $this->assertStringContainsString($createdFilename, (string) $res->json('download_url'));

            // Both encrypted and decrypted ZIP copies must pass inspectArchiveFile()
            $encryptedPath = $service->resolveSafeBackupPath($createdFilename);
            $encInspection = $service->inspectArchiveFile($encryptedPath);
            $this->assertTrue($encInspection['valid']);
            $this->assertTrue($encInspection['is_encrypted']);
            $this->assertSame('pg_dump_sql', $encInspection['db_dump_method']);

            $tmpDecrypted = EncryptionAtRestService::decryptToTempFile($encryptedPath, 'backup');
            $decInspection = $service->inspectArchiveFile($tmpDecrypted);
            $this->assertTrue($decInspection['valid']);
            $this->assertFalse($decInspection['is_encrypted']);
            $this->assertSame('pg_dump_sql', $decInspection['db_dump_method']);
        } finally {
            if ($tmpDecrypted && is_file($tmpDecrypted)) {
                @unlink($tmpDecrypted);
            }
            if ($createdFilename) {
                try {
                    $service->deleteBackup($createdFilename);
                } catch (\Throwable) {
                }
            }
            OperationalAlertService::clearSnapshotCache();
        }
    }

    public function test_restore_upload_endpoint_enforces_owner_only_and_rejects_invalid_archives(): void
    {
        $owner = $this->actingAsSystemOwner();

        // Missing file / confirmation rejected
        $this->postJson(route('maintenance.backups.restore'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['backup_file', 'confirm_restore']);

        // Corrupted ZIP rejected with 422
        $badZip = UploadedFile::fake()->createWithContent('bad_backup.zip', 'not a real zip archive');
        $this->postJson(route('maintenance.backups.restore'), [
            'backup_file' => $badZip,
            'restore_db' => 1,
            'restore_files' => 1,
            'restore_ai' => 0,
            'confirm_restore' => 1,
        ])->assertStatus(422)->assertJsonPath('ok', false);

        // Delegated SUPER_ADMIN cannot restore
        $delegated = $this->createScopedUser('university', 'SUPER_ADMIN', OrganizationalUnit::rootUnitId(), null, 'all');
        $this->actingAsAppUser($delegated);
        $this->postJson(route('maintenance.backups.restore'), [
            'backup_file' => $badZip,
            'confirm_restore' => 1,
        ])->assertForbidden();
    }
}
