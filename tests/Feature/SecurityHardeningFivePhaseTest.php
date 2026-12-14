<?php

namespace Tests\Feature;

use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\DocumentType;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityHardeningFivePhaseTest extends TestCase
{
    use DatabaseTransactions;

    public function test_erd_diagram_requires_super_admin_authentication(): void
    {
        $this->get(route('erd.diagram'))->assertRedirect(route('login'));

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN');
        $this->actingAsAppUser($facultyAdmin);
        $this->get(route('erd.diagram'))->assertStatus(403);

        $this->actingAsSuperAdmin();
        $res = $this->get(route('erd.diagram'));
        $expectedStatus = is_file(base_path('docs/erd_chen_synced.html')) ? 200 : 404;
        $res->assertStatus($expectedStatus);
    }

    public function test_report_export_masks_pii_without_employees_view_restricts_pending_and_sets_no_store(): void
    {
        $org = $this->createOrgHierarchy();
        $approved = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'كادر معتمد للتقرير',
            'national_id' => '0987654321',
            'phone_number' => '777888999',
        ]);
        $pending = ChangeRequest::create([
            'employee_id' => null,
            'requested_by_user_id' => $this->actingAsSuperAdmin()->user_id,
            'request_type' => 'accreditation',
            'target_table' => 'employees',
            'requested_values' => [
                'full_name_ar' => 'موظف غير معتمد للتقرير',
                'staff_type' => 'academic',
                'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            ],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        // مستخدم يملك reports.view و reports.export فقط دون employees.view ودون صلاحية الاطلاع على غير المعتمدين
        $reportsOnlyRole = AppRole::create([
            'role_code' => 'RPT_ONLY_'.Str::upper(Str::random(4)),
            'role_name' => 'تقارير فقط',
            'default_scope_level' => 'faculty',
            'default_scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $reportPermIds = AppPermission::whereIn('permission_code', ['reports.view', 'reports.export'])
            ->pluck('permission_id')
            ->all();
        $reportsOnlyRole->permissions()->sync($reportPermIds);

        $reportsOnlyUser = AppUser::create([
            'username' => 'rpt_only_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $reportsOnlyUser->roles()->sync([$reportsOnlyRole->role_id]);
        $this->actingAsAppUser($reportsOnlyUser->fresh(['roles.permissions']));

        $res = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'csv',
            'columns' => ['full_name_ar', 'national_id', 'phone_number'],
        ]));

        $res->assertOk();
        $res->assertHeader('Pragma', 'no-cache');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('كادر معتمد للتقرير', $csv);
        $this->assertStringNotContainsString('موظف غير معتمد للتقرير', $csv);
        $this->assertStringNotContainsString('0987654321', $csv);
        $this->assertStringNotContainsString('777888999', $csv);
        $this->assertStringContainsString((string) EncryptionAtRestService::maskIdentifier('0987654321'), $csv);

        // التأكد من إخفاء الحقول عند التحويل التلقائي لمصفوفة/JSON
        $empArr = $approved->fresh()->toArray();
        $this->assertArrayNotHasKey('national_id', $empArr);
        $this->assertArrayNotHasKey('phone_number', $empArr);
    }

    public function test_ensure_ai_internal_secret_enforces_hmac_and_ip_allowlist_in_production(): void
    {
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', [
            'ai_assistant.view', 'dashboard.view',
        ]);

        config([
            'services.ai.secret' => 'prod-strong-secret-123456',
            'services.ai.require_hmac' => false,
            'services.ai.allowed_ips' => [],
        ]);

        $originalEnv = app()['env'];
        app()['env'] = 'production';

        try {
            // في الإنتاج: قائمة IPs الفارغة تُرفض بـ 403
            $this->withHeaders([
                'X-AI-Internal-Secret' => 'prod-strong-secret-123456',
                'X-AI-User-Id' => (string) $user->user_id,
            ])->getJson('/api/internal/ai/summary')->assertStatus(403);

            // في الإنتاج: HMAC إجباري حتى لو كانت AI_REQUIRE_HMAC=false
            config(['services.ai.allowed_ips' => ['127.0.0.1']]);
            $this->withHeaders([
                'X-AI-Internal-Secret' => 'prod-strong-secret-123456',
                'X-AI-User-Id' => (string) $user->user_id,
            ])->getJson('/api/internal/ai/summary')->assertStatus(401);
        } finally {
            app()['env'] = $originalEnv;
        }
    }

    public function test_streaming_aead_encryption_roundtrip_and_ai_chat_message_encryption(): void
    {
        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0700, true);
        }

        $plainPath = $tmpDir.DIRECTORY_SEPARATOR.'stream_src_'.Str::random(6).'.bin';
        $encPath = $tmpDir.DIRECTORY_SEPARATOR.'stream_enc_'.Str::random(6).'.bin';
        $decPath = $tmpDir.DIRECTORY_SEPARATOR.'stream_dec_'.Str::random(6).'.bin';

        // ملف بحجم 220 KB يُشفَّر بدفق UASENC2 ويفحص عدم التطابق عند العبث ببايت واحد
        $payload = random_bytes(220 * 1024 + 137);
        file_put_contents($plainPath, $payload);

        try {
            EncryptionAtRestService::encryptFileStream($plainPath, $encPath, 'document');
            $this->assertTrue(EncryptionAtRestService::isEncryptedFile($encPath));
            $this->assertTrue(EncryptionAtRestService::isStreamEncryptedFile($encPath));
            $this->assertSame(
                hash('sha256', $payload),
                EncryptionAtRestService::computePlaintextSha256($encPath, 'document')
            );

            EncryptionAtRestService::decryptStreamToFile($encPath, $decPath, 'document');
            $this->assertSame($payload, file_get_contents($decPath));

            // العبث بآخر بايت في الملف المشفر يجب أن يفشل في التحقق AEAD
            $tampered = file_get_contents($encPath);
            $this->assertIsString($tampered);
            $tampered[strlen($tampered) - 5] = chr(ord($tampered[strlen($tampered) - 5]) ^ 0xFF);
            file_put_contents($encPath, $tampered);

            $this->expectException(\RuntimeException::class);
            EncryptionAtRestService::decryptStreamToFile($encPath, $decPath, 'document');
        } finally {
            @unlink($plainPath);
            @unlink($encPath);
            @unlink($decPath);
        }
    }

    public function test_ai_chat_messages_are_encrypted_at_rest_and_reencrypt_command_handles_legacy_rows(): void
    {
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['ai_assistant.view']);
        $session = AiChatSession::create([
            'user_id' => $user->user_id,
            'title' => 'جلسة اختبار التشفير',
            'model' => 'qwen3:1.7b',
            'last_message_at' => now(),
        ]);

        $secretText = 'الراتب التفصيلي للموظف يساوي 485000';
        $message = AiChatMessage::create([
            'session_id' => $session->session_id,
            'role' => 'user',
            'content' => $secretText,
            'created_at' => now(),
        ]);

        $rawContent = DB::table('ai_chat_messages')
            ->where('message_id', $message->message_id)
            ->value('content');

        $this->assertIsString($rawContent);
        $this->assertStringStartsWith(EncryptionAtRestService::STRING_PREFIX, $rawContent);
        $this->assertStringNotContainsString('485000', $rawContent);
        $this->assertSame($secretText, $message->fresh()->content);

        // محاكاة صف تاريخي غير مشفر وتشغيل أمر التشفير
        DB::table('ai_chat_messages')
            ->where('message_id', $message->message_id)
            ->update(['content' => 'نص تاريخي قديم غير مشفر']);

        $this->artisan('security:reencrypt-at-rest')->assertSuccessful();

        $upgradedRaw = DB::table('ai_chat_messages')
            ->where('message_id', $message->message_id)
            ->value('content');
        $this->assertStringStartsWith(EncryptionAtRestService::STRING_PREFIX, (string) $upgradedRaw);
        $this->assertSame('نص تاريخي قديم غير مشفر', $message->fresh()->content);
    }

    public function test_archive_preview_and_download_always_disable_caching_and_enforce_csp(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $docType = DocumentType::first() ?? DocumentType::create([
            'type_code' => 'HDR_TEST_'.Str::upper(Str::random(4)),
            'type_name_ar' => 'وثيقة غير سرية',
            'applies_to' => 'employee',
            'is_active' => true,
        ]);

        $png = UploadedFile::fake()->image('scan_doc.png', 20, 20);
        $doc = DocumentStorageService::storeEmployeeDocument($emp, $png, [
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة عامة للاختبار',
            'is_confidential' => false,
        ]);
        $version = $doc->versions()->firstOrFail();

        $previewRes = $this->get(route('archive.preview', $version->document_version_id));
        $previewRes->assertOk();
        $previewRes->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', (string) $previewRes->headers->get('Cache-Control'));
        $this->assertStringContainsString("script-src 'none'", (string) $previewRes->headers->get('Content-Security-Policy'));

        $downloadRes = $this->get(route('archive.download', $version->document_version_id));
        $downloadRes->assertOk();
        $downloadRes->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', (string) $downloadRes->headers->get('Cache-Control'));
    }

    public function test_csv_row_limit_rate_limiting_and_audit_logs_immutability(): void
    {
        // 1. فحص حد صفوف CSV (50,000 صف)
        $tmpCsv = tempnam(sys_get_temp_dir(), 'csv_limit_');
        $fh = fopen($tmpCsv, 'wb');
        fwrite($fh, "employee_number,full_name_ar\n");
        for ($i = 0; $i < 50002; $i++) {
            fwrite($fh, "E{$i},Name {$i}\n");
        }
        fclose($fh);

        try {
            $spreadsheet = app(XlsxSpreadsheetService::class);
            $caughtLimitError = false;
            try {
                $spreadsheet->parseSpreadsheet($tmpCsv, 'csv');
            } catch (\RuntimeException $e) {
                $caughtLimitError = true;
            }
            $this->assertTrue($caughtLimitError);
        } finally {
            @unlink($tmpCsv);
        }

        // 2. فحص تقييد المعدل على المساعد الذكي (20/دقيقة -> 21 يرجع 429)
        $aiUser = $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', ['ai_assistant.view']);
        $this->actingAsAppUser($aiUser);
        for ($i = 0; $i < 20; $i++) {
            $resp = $this->postJson(route('ai_assistant.chat'), ['message' => '']);
            $this->assertSame(422, $resp->status());
        }
        $this->postJson(route('ai_assistant.chat'), ['message' => ''])->assertStatus(429);

        // 3. فحص منع تعديل أو حذف سجل التدقيق في PostgreSQL مع السماح بتصفير user_id عند حذف مستخدم
        $log = AuditLog::create([
            'user_id' => $aiUser->user_id,
            'action_code' => 'IMMUTABILITY_TEST',
            'entity_name' => 'app_users',
            'entity_id' => $aiUser->user_id,
            'occurred_at' => now(),
            'ip_address' => '127.0.0.1',
            'new_values' => ['status' => 'ok'],
        ]);

        // السماح فقط بتصفير user_id
        $affected = DB::table('audit_logs')
            ->where('audit_log_id', $log->audit_log_id)
            ->update(['user_id' => null]);
        $this->assertSame(1, $affected);

        // منع تعديل الحقول التدقيقية
        $updateBlocked = false;
        try {
            DB::transaction(function () use ($log): void {
                DB::table('audit_logs')
                    ->where('audit_log_id', $log->audit_log_id)
                    ->update(['action_code' => 'TAMPERED']);
            });
        } catch (QueryException) {
            $updateBlocked = true;
        }
        $this->assertTrue($updateBlocked);

        // منع حذف صفوف audit_logs
        $deleteBlocked = false;
        try {
            DB::transaction(function () use ($log): void {
                DB::table('audit_logs')
                    ->where('audit_log_id', $log->audit_log_id)
                    ->delete();
            });
        } catch (QueryException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);
    }
}
