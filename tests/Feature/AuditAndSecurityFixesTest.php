<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\ApiToken;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\Document;
use App\Services\DocumentStorageService;
use Database\Seeders\SystemAuthSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditAndSecurityFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_updating_academic_rank_via_update_academic_works_with_uuid_ids(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $emp->academicStaff->rankHistories()->delete();

        // Create two ranks whose UUIDs both start with letters so (int) casts to 0 for both
        $rankOne = AcademicRank::create([
            'academic_rank_id' => 'aaaaaaaa-1111-4111-8111-'.bin2hex(random_bytes(6)),
            'rank_code' => 'TEST_RNK_1_'.Str::upper(Str::random(4)),
            'rank_name_ar' => 'رتبة اختبارية أولى '.Str::random(4),
            'rank_order' => 42,
        ]);
        $rankTwo = AcademicRank::create([
            'academic_rank_id' => 'bbbbbbbb-2222-4222-8222-'.bin2hex(random_bytes(6)),
            'rank_code' => 'TEST_RNK_2_'.Str::upper(Str::random(4)),
            'rank_name_ar' => 'رتبة اختبارية ثانية '.Str::random(4),
            'rank_order' => 41,
        ]);

        $this->put(route('employees.update.academic', $emp->employee_id), [
            'academic_rank_id' => $rankOne->academic_rank_id,
            'rank_start_date' => '2025-01-01',
            'academic_appointment_date' => '2024-01-01',
        ])->assertRedirect();

        $this->assertSame($rankOne->academic_rank_id, $emp->fresh()->current_academic_rank?->academic_rank_id);

        $this->put(route('employees.update.academic', $emp->employee_id), [
            'academic_rank_id' => $rankTwo->academic_rank_id,
            'rank_start_date' => '2026-06-01',
            'academic_appointment_date' => '2024-01-01',
        ])->assertRedirect();

        $this->assertSame($rankTwo->academic_rank_id, $emp->fresh()->current_academic_rank?->academic_rank_id);
    }

    public function test_audit_log_search_works_on_postgresql_including_inet_ip_address(): void
    {
        $admin = $this->actingAsSuperAdmin();

        AuditLog::create([
            'user_id' => $admin->user_id,
            'action_code' => 'TEST_INET_SEARCH',
            'entity_name' => 'employees',
            'occurred_at' => now(),
            'ip_address' => '10.240.55.77',
            'new_values' => ['note' => 'audit test'],
        ]);

        $this->get(route('audit_logs.index', ['search' => '10.240.55']))
            ->assertStatus(200)
            ->assertSee('10.240.55.77')
            ->assertSee('TEST_INET_SEARCH');

        $this->get(route('audit_logs.index', ['search' => 'test_inet_search']))
            ->assertStatus(200)
            ->assertSee('TEST_INET_SEARCH');
    }

    public function test_employee_photo_stored_on_private_local_disk_and_confidential_docs_hidden_in_show(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. فحص الصور والسرية',
        ]);

        $photoDoc = DocumentStorageService::storeEmployeePhoto($emp, UploadedFile::fake()->image('avatar.png', 40, 40));
        $photoKey = $photoDoc->currentVersion->storage_key;

        Storage::disk('local')->assertExists($photoKey);
        Storage::disk('public')->assertMissing($photoKey);

        Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'وثيقة عامة مرئية',
            'is_confidential' => false,
        ]);

        Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'وثيقة سرية محجوبة تماماً',
            'is_confidential' => true,
        ]);

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $this->get(route('employees.show', $emp->employee_id))
            ->assertStatus(200)
            ->assertSee('وثيقة عامة مرئية')
            ->assertDontSee('وثيقة سرية محجوبة تماماً');

        $archiveOfficer = $this->createScopedUser('university', 'ARCHIVE_OFFICER');
        $this->actingAsAppUser($archiveOfficer);

        $this->get(route('employees.show', $emp->employee_id))
            ->assertStatus(200)
            ->assertSee('وثيقة عامة مرئية')
            ->assertDontSee('وثيقة سرية محجوبة تماماً');

        $this->actingAsSuperAdmin();
        $this->get(route('employees.show', $emp->employee_id))
            ->assertStatus(200)
            ->assertSee('وثيقة عامة مرئية')
            ->assertSee('وثيقة سرية محجوبة تماماً');

        $ownerSelf = $this->createScopedUser('self', 'EMPLOYEE_SELF');
        $ownerSelf->employee_id = $emp->employee_id;
        $ownerSelf->save();
        $this->actingAsAppUser($ownerSelf);

        $this->get(route('employees.show', $emp->employee_id))
            ->assertStatus(200)
            ->assertSee('وثيقة عامة مرئية')
            ->assertSee('وثيقة سرية محجوبة تماماً');
    }

    public function test_rbac_hardening_for_roles_change_requests_and_api_query_tokens(): void
    {
        $this->seed(SystemAuthSeeder::class);
        $this->assertNotNull(AppRole::where('role_code', 'HR_MANAGER')->first());
        $this->assertNotNull(AppRole::where('role_code', 'UNIVERSITY_LEADERSHIP')->first());

        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['phone_number' => '770123456']);

        // 1. UNIVERSITY_LEADERSHIP (read-only) cannot submit change requests on web
        $leadership = $this->createScopedUser('university', 'UNIVERSITY_LEADERSHIP');
        $this->actingAsAppUser($leadership);
        $this->postJson(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'personal_data',
            'requested_values' => ['phone_number' => '779888777'],
        ])->assertStatus(403);

        // 2. Self-scoped user with exceptional approve_change_requests cannot escalate approval_level
        $facultySubmitter = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultySubmitter);
        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'personal_data',
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '779888777'],
        ])->assertRedirect();

        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'personal_data',
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '779888778'],
        ])->assertRedirect();

        $latestTwo = ChangeRequest::where('employee_id', $empA->employee_id)
            ->orderByDesc('submitted_at')
            ->limit(2)
            ->get();
        $this->assertCount(2, $latestTwo);
        $this->assertNotSame($latestTwo[0]->reference_code, $latestTwo[1]->reference_code);

        $cr = $latestTwo[0];

        $selfApprover = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $empA);
        $approvePerm = AppPermission::where('permission_code', 'change_requests.approve')->firstOrFail();
        $selfApprover->directPermissions()->sync([$approvePerm->permission_id]);

        $this->actingAsAppUser($selfApprover);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
        ])->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pending', $cr->fresh()->status);

        // API process endpoint also rejects level escalation by self-scoped user
        $approverToken = Str::random(64);
        ApiToken::create([
            'user_id' => $selfApprover->user_id,
            'token_hash' => hash_hmac('sha256', $approverToken, (string) config('app.key')),
            'token_name' => 'Self Approver Escalation Test',
            'abilities' => 'read,write',
            'expires_at' => now()->addDay(),
        ]);
        $this->withHeaders(['Authorization' => 'Bearer '.$approverToken])
            ->postJson("/api/v1/change-requests/{$cr->request_id}/process", [
                'action' => 'approved',
                'approval_level' => 'system',
            ])->assertStatus(403);

        // 3. API rejects ?token= in query string and requires Authorization: Bearer header
        $this->flushHeaders();
        $rawToken = Str::random(64);
        ApiToken::create([
            'user_id' => $facultySubmitter->user_id,
            'token_hash' => hash_hmac('sha256', $rawToken, (string) config('app.key')),
            'token_name' => 'Header Only Test',
            'abilities' => 'read',
            'expires_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/me?token='.$rawToken)->assertStatus(401);
        $this->withHeaders(['Authorization' => 'Bearer '.$rawToken])
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('data.username', $facultySubmitter->username);
    }
}
