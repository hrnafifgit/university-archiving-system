<?php

namespace Tests\Feature;

use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\AiFeedback;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Services\AuditLogService;
use App\Services\BackupIntegrityService;
use App\Services\EncryptionAtRestService;
use App\Services\FileSignatureValidator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class ComprehensiveSecurityAuditFixesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutVite();
    }

    public function test_backup_download_keeps_file_encrypted_and_restore_rejects_unencrypted_zip(): void
    {
        $owner = $this->createPrimaryAdmin();
        $service = app(BackupIntegrityService::class);
        $meta = $service->createBackup(false, 'admin', false, true, false);
        $filename = $meta['filename'];

        try {
            $resp = $this->withSession(['logged_user_id' => $owner->user_id])
                ->get(route('maintenance.backups.download', $filename));
            $resp->assertOk();
            $this->assertStringEndsWith('.enc', (string) $resp->headers->get('Content-Disposition'));
            $rawDiskBytes = (string) file_get_contents($service->resolveSafeBackupPath($filename));
            $this->assertTrue(EncryptionAtRestService::isEncryptedBlob($rawDiskBytes));

            $plainZipPath = storage_path('app/private/tmp/plain_test_'.Str::random(6).'.zip');
            $zip = new ZipArchive;
            $zip->open($plainZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('manifest.json', json_encode(['schema_version' => 2, 'db_dump_method' => 'json_snapshot']));
            $zip->close();

            try {
                $this->expectException(\RuntimeException::class);
                $service->restoreFromArchiveFile($plainZipPath, ['create_safety_backup' => false]);
            } finally {
                @unlink($plainZipPath);
            }
        } finally {
            $service->deleteBackup($filename);
        }
    }

    public function test_secondary_super_admin_cannot_modify_primary_owner_password(): void
    {
        $primary = $this->createPrimaryAdmin();
        $secondary = $this->createUserWithRole('SUPER_ADMIN', 'secondary_sa_'.Str::lower(Str::random(5)));
        $origHash = $primary->password_hash;

        $this->withSession(['logged_user_id' => $secondary->user_id])
            ->put(route('users.update', $primary->user_id), [
                'username' => 'admin',
                'password' => 'PwnedPass123!',
                'role_ids' => [$primary->roles()->first()->role_id],
                'is_active' => 1,
            ])
            ->assertForbidden();

        $this->assertSame($origHash, $primary->fresh()->password_hash);

        $this->withSession(['logged_user_id' => $secondary->user_id])
            ->post(route('users.unlock', $primary->user_id))
            ->assertForbidden();
    }

    public function test_login_lockout_cannot_be_bypassed_by_changing_cookie_and_never_locks_account(): void
    {
        $user = $this->createUserWithRole('EMPLOYEE_SELF', 'locktest_'.Str::lower(Str::random(5)), 'GoodPass123!');

        for ($i = 0; $i < 5; $i++) {
            $this->withCookie('uas_login_client_id', (string) Str::uuid())
                ->from(route('login'))
                ->post(route('login.post'), [
                    'username' => $user->username,
                    'password' => 'WrongPass999!',
                ]);
        }

        // User account itself is NOT locked (prevents DoS on innocent user)
        $this->assertFalse($user->fresh()->isLocked());

        // Same IP + username is now blocked even with a brand-new cookie
        $blockedResp = $this->withCookie('uas_login_client_id', (string) Str::uuid())
            ->from(route('login'))
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'GoodPass123!',
            ]);
        $blockedResp->assertRedirect(route('login'));
        $this->assertNull(session('logged_user_id'));

        // Different legitimate IP can still log in successfully
        $this->withServerVariables(['REMOTE_ADDR' => '10.99.99.55'])
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'GoodPass123!',
            ]);
        $this->assertSame((string) $user->user_id, (string) session('logged_user_id'));
    }

    public function test_ai_bridge_blocks_idor_and_enforces_extended_nonce_ttl(): void
    {
        $secret = 'test-ai-secret-at-least-32-chars-long-0001';
        Config::set('services.ai.secret', $secret);
        Config::set('services.ai.allowed_ips', ['127.0.0.1']);
        Config::set('services.ai.require_hmac', true);
        Config::set('services.ai.hmac_ttl', 120);

        $userA = $this->createAiUser('ai_a_'.Str::lower(Str::random(5)));
        $userB = $this->createAiUser('ai_b_'.Str::lower(Str::random(5)));

        $sessionB = AiChatSession::query()->create([
            'session_id' => (string) Str::uuid(),
            'user_id' => $userB->user_id,
            'title' => 'Private B session',
            'model' => 'mandub-2',
            'last_message_at' => now(),
        ]);
        $msgB = AiChatMessage::query()->create([
            'message_id' => (string) Str::uuid(),
            'session_id' => $sessionB->session_id,
            'role' => 'user',
            'content' => 'Confidential question from B',
            'metadata' => [],
            'created_at' => now(),
        ]);
        AiFeedback::query()->create([
            'feedback_id' => (string) Str::uuid(),
            'user_id' => $userB->user_id,
            'session_id' => $sessionB->session_id,
            'message_id' => $msgB->message_id,
            'rating' => 'down',
            'question' => 'B SECRET QUESTION',
            'reply_excerpt' => 'B excerpt',
            'review_status' => 'open',
        ]);

        // 1. User A feedback summary must NOT include User B's feedback
        $summaryPath = '/api/internal/ai/feedback/summary';
        $sumResp = $this->withHeaders($this->hmacV2Headers($secret, (string) $userA->user_id, 'GET', $summaryPath))
            ->get($summaryPath);
        $sumResp->assertOk();
        $this->assertSame(0, $sumResp->json('total_feedback'));
        $this->assertEmpty($sumResp->json('flagged_for_benchmark'));

        // 2. User A cannot attach feedback to User B's session
        $fbPath = '/api/internal/ai/feedback';
        $fbPayload = [
            'rating' => 'up',
            'session_id' => (string) $sessionB->session_id,
        ];
        $fbBody = (string) json_encode($fbPayload);
        $this->withHeaders($this->hmacV2Headers($secret, (string) $userA->user_id, 'POST', $fbPath, $fbBody))
            ->postJson($fbPath, $fbPayload)
            ->assertStatus(403);

        // 3. Replaying the same nonce is rejected
        $replayHeaders = $this->hmacV2Headers($secret, (string) $userA->user_id, 'GET', $summaryPath);
        $this->withHeaders($replayHeaders)->get($summaryPath)->assertOk();
        $this->withHeaders($replayHeaders)->get($summaryPath)->assertStatus(401);
    }

    public function test_recovery_key_import_rejects_excessive_argon2_limits(): void
    {
        $evilBundle = json_encode([
            'format' => 'uas-recovery-key',
            'version' => 1,
            'kdf' => 'argon2id13',
            'ops_limit' => 999,
            'mem_limit' => 2147483647,
            'salt' => base64_encode(random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES)),
            'nonce' => base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES)),
            'ciphertext' => base64_encode('fake'),
        ]);

        $this->expectException(\RuntimeException::class);
        EncryptionAtRestService::importRecoveryKeyBundle((string) $evilBundle, 'StrongPassphrase123!');
    }

    public function test_non_super_admin_cannot_bypass_workflow_on_upload_new_version(): void
    {
        $user = $this->createUserWithRole('ARCHIVE_OFFICER', 'arch_ver_'.Str::lower(Str::random(5)));
        $emp = Employee::query()->firstOrFail();
        $docType = DocumentType::query()->firstOrFail();
        $doc = Document::query()->create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة اختبار اعتماد الإصدار',
            'document_date' => now()->toDateString(),
            'is_confidential' => false,
        ]);

        $pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $file = UploadedFile::fake()->createWithContent('v2.pdf', $pdfBytes);

        $resp = $this->withSession(['logged_user_id' => $user->user_id])
            ->postJson(route('archive.versions.store', $doc->document_id), [
                'document_file' => $file,
            ]);

        $resp->assertOk()->assertJsonPath('pending_approval', true);
        $this->assertSame(0, $doc->versions()->count());
    }

    public function test_file_signature_validator_scans_entire_pdf_for_js_payload(): void
    {
        $tmpPdf = storage_path('app/private/tmp/js_mid_'.Str::random(6).'.pdf');
        $content = "%PDF-1.4\n".str_repeat('A', 700000)."\n/OpenAction << /S /JavaScript >>\n".str_repeat('B', 200000)."\n%%EOF\n";
        file_put_contents($tmpPdf, $content);

        try {
            $result = FileSignatureValidator::validate($tmpPdf, 'pdf', ['pdf']);
            $this->assertFalse($result['valid']);
        } finally {
            @unlink($tmpPdf);
        }
    }

    public function test_audit_log_persists_action_result_and_redacts_secrets(): void
    {
        $log = AuditLogService::log('LOGIN_FAILED', 'app_users', null, null, [
            'passphrase' => 'SuperSecretPassphrase!',
            'sso_secret' => 'SuperSecretSso!',
        ], 'failure');

        $this->assertNotNull($log);
        $fresh = AuditLog::find($log->audit_log_id);
        $this->assertSame('failure', $fresh->action_result);
        $this->assertSame('فاشلة', $fresh->actionResultLabel());
        $this->assertSame('[REDACTED]', $fresh->new_values['passphrase']);
        $this->assertSame('[REDACTED]', $fresh->new_values['sso_secret']);
    }

    private function createPrimaryAdmin(): AppUser
    {
        $existing = AppUser::whereRaw('LOWER(username) = ?', ['admin'])->first();
        if ($existing) {
            return $existing;
        }
        $user = AppUser::create([
            'username' => 'admin',
            'password_hash' => Hash::make('AdminPass123!'),
            'is_active' => true,
            'scope_level' => 'university',
            'data_domain' => 'all',
        ]);
        $role = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();
        $user->roles()->sync([$role->role_id]);

        return $user;
    }

    private function createUserWithRole(string $roleCode, string $username, string $password = 'TestPass123!'): AppUser
    {
        $user = AppUser::create([
            'username' => $username,
            'password_hash' => Hash::make($password),
            'is_active' => true,
            'scope_level' => $roleCode === 'EMPLOYEE_SELF' ? 'self' : 'university',
            'data_domain' => $roleCode === 'EMPLOYEE_SELF' ? 'self' : 'all',
        ]);
        $role = AppRole::where('role_code', $roleCode)->firstOrFail();
        $user->roles()->sync([$role->role_id]);

        return $user;
    }

    private function createAiUser(string $username): AppUser
    {
        $user = $this->createUserWithRole('EMPLOYEE_SELF', $username);
        $perm = AppPermission::firstOrCreate(
            ['permission_code' => 'ai_assistant.view'],
            ['screen_name' => 'المساعد الذكي', 'operation_name' => 'عرض']
        );
        $user->directPermissions()->syncWithoutDetaching([$perm->permission_id => ['effect' => 'allow']]);
        AppUser::forgetAuthCache((string) $user->user_id);

        return $user->fresh(['directPermissions', 'roles.permissions']);
    }

    /**
     * @return array<string, string>
     */
    private function hmacV2Headers(string $secret, string $userId, string $method, string $path, string $rawBody = ''): array
    {
        $ts = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $bodyHash = hash('sha256', $rawBody);
        $canonical = $ts.'|'.$nonce.'|'.$userId.'|'.strtoupper($method).'|/'.ltrim($path, '/').'||'.$bodyHash;

        return [
            'X-AI-Internal-Secret' => $secret,
            'X-AI-Timestamp' => $ts,
            'X-AI-Nonce' => $nonce,
            'X-AI-Body-Sha256' => $bodyHash,
            'X-AI-User-Id' => $userId,
            'X-AI-Signature' => hash_hmac('sha256', $canonical, $secret),
            'Accept' => 'application/json',
        ];
    }
}
