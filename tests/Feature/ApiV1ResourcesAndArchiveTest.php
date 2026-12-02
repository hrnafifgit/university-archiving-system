<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiV1ResourcesAndArchiveTest extends TestCase
{
    use DatabaseTransactions;

    public function test_api_employee_detail_documents_download_and_matrices(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $suffix = Str::upper(Str::random(5));

        // كادر يجمع بين التصنيف الأكاديمي والإداري (Total Overlapping ISA)
        $dualEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ.د. كادر مزدوج الاختباري '.$suffix,
            'gender' => 'female',
        ], 'dual');

        $publicDoc = DocumentStorageService::storeEmployeeDocument(
            $dualEmp,
            $this->fakePdf('appointment_decree.pdf', 'public decree'),
            [
                'document_type_id' => $lookups['docType']->document_type_id,
                'document_title' => 'وثيقة تعيين رسمية '.$suffix,
                'is_confidential' => false,
            ]
        );

        $secretDoc = DocumentStorageService::storeEmployeeDocument(
            $dualEmp,
            $this->fakePdf('confidential_eval.pdf', 'secret eval'),
            [
                'document_type_id' => $lookups['docType']->document_type_id,
                'document_title' => 'تقييم سري '.$suffix,
                'is_confidential' => true,
            ]
        );

        $superAdmin = $this->actingAsSuperAdmin();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        $superToken = $this->postJson('/api/v1/auth/token', [
            'username' => $superAdmin->username,
            'password' => 'admin123',
        ]);
        // In case test admin password was custom in existing DB, mint directly when login differs
        $rawSuperToken = $superToken->status() === 201
            ? $superToken->json('token')
            : tap(Str::random(64), function ($raw) use ($superAdmin) {
                ApiToken::create([
                    'user_id' => $superAdmin->user_id,
                    'token_hash' => hash_hmac('sha256', $raw, (string) config('app.key')),
                    'token_name' => 'Super Test Token',
                    'abilities' => 'read,write',
                    'expires_at' => now()->addDay(),
                ]);
            });

        $facultyToken = $this->postJson('/api/v1/auth/token', [
            'username' => $facultyAdmin->username,
            'password' => 'secret123',
        ])->assertStatus(201)->json('token');

        // 1. تفاصيل 360° تشمل التصنيفين + الجنس + الوحدة + الرتبة + السجل الوظيفي + كشف الراتب
        $detail = $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/employees/'.$dualEmp->employee_id)
            ->assertStatus(200)
            ->assertJsonPath('data.gender_label', 'أنثى')
            ->assertJsonPath('data.staff_type', 'أكاديمي وإداري')
            ->assertJsonPath('data.staff_types', ['academic', 'administrative'])
            ->assertJsonStructure([
                'success',
                'data' => [
                    'employee_id',
                    'subtypes' => ['academic' => ['rank_histories'], 'administrative'],
                    'unit_assignments',
                    'employment_records',
                    'payroll_records',
                    'qualifications',
                    'documents',
                ],
            ]);

        // السرية مخفية عن مسؤول الكلية في تفاصيل الموظف وفي قائمة الوثائق، وظاهرة للمشرف العام
        $facultyDocIds = collect($detail->json('data.documents'))->pluck('document_id')->all();
        $this->assertContains($publicDoc->document_id, $facultyDocIds);
        $this->assertNotContains($secretDoc->document_id, $facultyDocIds);

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/employees/'.$dualEmp->employee_id.'/documents')
            ->assertStatus(200)
            ->assertJsonFragment(['document_id' => $publicDoc->document_id])
            ->assertJsonMissing(['document_id' => $secretDoc->document_id]);

        $this->withHeaders(['Authorization' => 'Bearer '.$rawSuperToken])
            ->getJson('/api/v1/employees/'.$dualEmp->employee_id.'/documents')
            ->assertStatus(200)
            ->assertJsonFragment(['document_id' => $secretDoc->document_id]);

        // 2. تفاصيل نسخ الوثيقة والتنزيل المباشر وحماية السرية (403 لمسؤول الكلية على السرية)
        $publicVer = $publicDoc->currentVersion()->firstOrFail();
        $secretVer = $secretDoc->currentVersion()->firstOrFail();

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/documents/'.$publicDoc->document_id.'/versions')
            ->assertStatus(200)
            ->assertJsonPath('versions.0.version_id', $publicVer->document_version_id);

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/documents/versions/'.$publicVer->document_version_id)
            ->assertStatus(200)
            ->assertJsonPath('data.sha256_hash', $publicVer->checksum_sha256);

        $downloadResp = $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->get('/api/v1/documents/versions/'.$publicVer->document_version_id.'/download')
            ->assertStatus(200);
        $downloadedBytes = $downloadResp->streamedContent();
        $this->assertStringStartsWith('%PDF-', $downloadedBytes);
        $this->assertStringContainsString('public decree', $downloadedBytes);
        $this->assertFalse(EncryptionAtRestService::isEncryptedBlob($downloadedBytes));

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/documents/versions/'.$secretVer->document_version_id)
            ->assertStatus(403);

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->get('/api/v1/documents/versions/'.$secretVer->document_version_id.'/download')
            ->assertStatus(403);

        // 3. المصفوفات الإحصائية الرسمية وحماية معرف UUID غير الصالح من أخطاء 500
        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/stats/matrices/eh2')
            ->assertStatus(200)
            ->assertJsonPath('matrix', 'eh2');

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/stats/matrices/official')
            ->assertStatus(200)
            ->assertJsonPath('matrix', 'official');

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/stats/matrices/unknown_code')
            ->assertStatus(404);

        $this->withHeaders(['Authorization' => 'Bearer '.$facultyToken])
            ->getJson('/api/v1/employees/not-a-uuid')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }
}
