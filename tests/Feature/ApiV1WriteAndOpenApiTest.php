<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiV1WriteAndOpenApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_openapi_spec_and_developer_docs_explorer_are_available(): void
    {
        $this->getJson(route('api.v1.openapi'))
            ->assertStatus(200)
            ->assertJsonPath('openapi', '3.1.0')
            ->assertJsonStructure(['openapi', 'info', 'paths', 'components']);

        $this->actingAsSuperAdmin();
        $this->get(route('developer.api_docs'))
            ->assertStatus(200)
            ->assertSee('مستكشف وتوثيق واجهة التكامل البرمجي')
            ->assertSee('/api/v1/decisions')
            ->assertSee('/api/v1/change-requests/{id}/process');
    }

    public function test_api_v1_write_endpoints_enforce_abilities_permissions_and_scope(): void
    {
        Storage::fake('local');
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));

        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['phone_number' => '777100100']);
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, ['phone_number' => '777200200']);

        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'APPOINTMENT'],
            ['type_name_ar' => 'تعيين', 'is_active' => true]
        );
        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'PERSONAL_ID'],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'هوية', 'applies_to' => 'employee', 'is_required_by_default' => true, 'is_active' => true]
        );
        $docA = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة API '.$suffix,
        ]);

        // مستخدم الكلية أ برمز قراءة فقط (read) ثم برمز قراءة وكتابة (read,write)
        $facUserA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        $readToken = $this->postJson('/api/v1/auth/token', [
            'username' => $facUserA->username,
            'password' => 'secret123',
            'token_name' => 'ReadOnly',
            'abilities' => 'read',
        ])->assertStatus(201)->json('token');

        $writeToken = $this->postJson('/api/v1/auth/token', [
            'username' => $facUserA->username,
            'password' => 'secret123',
            'token_name' => 'ReadWrite',
            'abilities' => 'read,write',
        ])->assertStatus(201)->json('token');

        // 1. رمز القراءة فقط مرفوض في POST /decisions (403)
        $this->withHeaders(['Authorization' => 'Bearer '.$readToken])
            ->postJson('/api/v1/decisions', [
                'employee_id' => $empA->employee_id,
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => 'API-NO-'.$suffix,
                'issue_date' => now()->toDateString(),
                'effective_start_date' => now()->toDateString(),
            ])->assertStatus(403);

        // 2. رمز الكتابة ينجح في إصدار قرار + رفض النطاق الخارجي
        $this->withHeaders(['Authorization' => 'Bearer '.$writeToken])
            ->postJson('/api/v1/decisions', [
                'employee_id' => $empA->employee_id,
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => 'API-OK-'.$suffix,
                'issue_date' => now()->toDateString(),
                'effective_start_date' => now()->toDateString(),
            ])->assertStatus(201)
            ->assertJsonPath('data.decision_number', 'API-OK-'.$suffix);

        $this->assertTrue(EmployeeDecision::where('decision_number', 'API-OK-'.$suffix)->exists());

        $this->withHeaders(['Authorization' => 'Bearer '.$writeToken])
            ->postJson('/api/v1/decisions', [
                'employee_id' => $empB->employee_id,
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => 'API-B-'.$suffix,
                'issue_date' => now()->toDateString(),
                'effective_start_date' => now()->toDateString(),
            ])->assertStatus(403);

        // 3. رفع نسخة وثيقة حقيقية موثقة التوقيع عبر API
        $pdfHeader = "%PDF-1.4\n%API Test Document\n";
        $fakePdf = UploadedFile::fake()->createWithContent('api-v2.pdf', $pdfHeader.str_repeat('X', 200));

        $this->withHeaders(['Authorization' => 'Bearer '.$writeToken, 'Accept' => 'application/json'])
            ->post("/api/v1/documents/{$docA->document_id}/versions", [
                'document_file' => $fakePdf,
            ])->assertStatus(201)
            ->assertJsonPath('data.version_number', 1)
            ->assertJsonPath('data.is_current', true);

        // 4. معالجة وتمرير طلب تعديل عبر API من مدير الجامعة، ثم الاعتماد النهائي من مدير النظام
        $cr = WorkflowService::submitChangeRequest(
            $facUserA,
            $empA,
            'personal_data',
            ['phone_number' => '777888999'],
            'employees',
            $empA->employee_id
        );

        $univAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $univToken = $this->postJson('/api/v1/auth/token', [
            'username' => $univAdmin->username,
            'password' => 'secret123',
            'token_name' => 'UnivWrite',
            'abilities' => 'read,write',
        ])->assertStatus(201)->json('token');

        $this->withHeaders(['Authorization' => 'Bearer '.$univToken])
            ->postJson("/api/v1/change-requests/{$cr->request_id}/process", [
                'action' => 'approved',
                'approval_level' => 'university',
                'digital_signature' => 'ApiApprover1',
            ])->assertStatus(200)
            ->assertJsonPath('data.status', 'in_review');

        $this->assertSame('777100100', $empA->fresh()->phone_number);

        // الاعتماد النهائي عبر API من مدير النظام (admin)
        $adminUser = $this->createScopedUser('system', 'SUPER_ADMIN');
        $adminToken = $this->postJson('/api/v1/auth/token', [
            'username' => $adminUser->username,
            'password' => 'secret123',
            'token_name' => 'AdminWrite',
            'abilities' => 'read,write',
        ])->assertStatus(201)->json('token');

        $this->withHeaders(['Authorization' => 'Bearer '.$adminToken])
            ->postJson("/api/v1/change-requests/{$cr->request_id}/process", [
                'action' => 'approved',
                'approval_level' => 'system',
                'digital_signature' => 'AdminFinalApi',
            ])->assertStatus(200)
            ->assertJsonPath('data.status', 'applied');

        $this->assertSame('777888999', $empA->fresh()->phone_number);
    }
}
