<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AppUser;
use App\Models\OrganizationalUnit;
use App\Models\QualificationLevel;
use App\Models\University;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmployeeCreateOcrExtractTest extends TestCase
{
    use DatabaseTransactions;

    private function createCreatorUser(): AppUser
    {
        return $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', [
            'employees.view', 'employees.create', 'dashboard.view',
        ]);
    }

    public function test_employee_create_view_includes_contextual_ocr_controls(): void
    {
        config(['services.ai_system.enabled' => true, 'services.ai_system.service_url' => 'http://127.0.0.1:8100']);
        $user = $this->createCreatorUser();

        $this->actingAsAppUser($user);

        $response = $this->get(route('employees.create'));

        $response->assertOk()
            ->assertSee('data-ocr-trigger="personal"', false)
            ->assertSee('data-ocr-trigger="employment"', false)
            ->assertSee('data-ocr-trigger="qualification"', false)
            ->assertSee('id="ocr-auto-documents-container"', false)
            ->assertSee(route('employees.ocr_extract'), false);
    }

    public function test_employee_create_hides_ocr_controls_when_ai_disabled(): void
    {
        config(['services.ai_system.enabled' => false]);
        $user = $this->createCreatorUser();
        $this->actingAsAppUser($user);

        $this->get(route('employees.create'))
            ->assertOk()
            ->assertDontSee('data-ocr-url=', false)
            ->assertDontSee('data-ocr-trigger="personal"', false);

        $file = UploadedFile::fake()->image('doc.png', 100, 100);
        $this->postJson(route('employees.ocr_extract'), ['document' => $file])
            ->assertStatus(503)
            ->assertJsonPath('ai_unavailable', true);
    }

    public function test_ocr_extract_requires_employees_create_permission_only(): void
    {
        $viewer = $this->createScopedUser('university', 'EMPLOYEE_SELF', null, null, 'all', [
            'employees.view',
        ]);

        $file = UploadedFile::fake()->image('doc.png', 100, 100);

        $this->actingAsAppUser($viewer);

        $this->postJson(route('employees.ocr_extract'), ['document' => $file])
            ->assertStatus(403);
    }

    public function test_ocr_extract_validates_uploaded_file_and_scope(): void
    {
        $user = $this->createCreatorUser();
        $this->actingAsAppUser($user);

        $this->postJson(route('employees.ocr_extract'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);

        $file = UploadedFile::fake()->image('doc.png', 100, 100);
        $this->postJson(route('employees.ocr_extract'), [
            'document' => $file,
            'scope' => 'invalid_scope',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['scope']);
    }

    public function test_ocr_extract_calls_ai_api_with_hmac_signature_and_maps_ids(): void
    {
        $user = $this->createCreatorUser();
        config([
            'services.ai_system.enabled' => true,
            'services.ai_system.service_url' => 'http://127.0.0.1:8100',
            'services.ai_system.sso_secret' => 'test-ocr-secret',
        ]);

        $unit = OrganizationalUnit::where('is_active', true)->whereNotNull('parent_unit_id')->first();
        $qualLevel = QualificationLevel::where('is_active', true)->first();
        $rank = AcademicRank::where('is_active', true)->first();
        $university = University::first();

        Http::fake([
            'http://127.0.0.1:8100/api/ai/ocr/extract-staff' => Http::response([
                'ok' => true,
                'ocr_text' => 'شهادة دكتوراه في علوم الحاسوب جامعة إب 2022-06-15',
                'source_type' => 'image',
                'cache_hit' => false,
                'scope' => 'qualification',
                'fields' => [
                    'full_name_ar' => 'محمد أحمد علي',
                    'gender' => 'male',
                    'employee_number' => 'EMP-9981',
                    'national_id' => '01010123456',
                    'date_of_birth' => '1985-04-12',
                    'decision_number' => '2026/145',
                    'staff_type' => 'academic',
                    'department_name' => $unit?->unit_name_ar ?? '',
                    'qualification_level_name' => $qualLevel?->level_name_ar ?? '',
                    'academic_rank_name' => $rank?->rank_name_ar ?? '',
                    'university_name' => $university?->university_name_ar ?? '',
                ],
            ], 200),
        ]);

        $file = UploadedFile::fake()->image('certificate.png', 200, 200);

        $this->actingAsAppUser($user);

        $response = $this->postJson(route('employees.ocr_extract'), [
            'document' => $file,
            'scope' => 'qualification',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('scope', 'qualification')
            ->assertJsonPath('fields.full_name_ar', 'محمد أحمد علي')
            ->assertJsonPath('fields.staff_type', 'academic');

        if ($unit) {
            $response->assertJsonPath('fields.organizational_unit_id', (string) $unit->organizational_unit_id);
        }
        if ($qualLevel) {
            $response->assertJsonPath('fields.qualification_level_id', (string) $qualLevel->qualification_level_id);
        }
        if ($rank) {
            $response->assertJsonPath('fields.academic_rank_id', (string) $rank->academic_rank_id);
        }
        if ($university) {
            $response->assertJsonPath('fields.university_id', (string) $university->university_id);
        }

        Http::assertSent(function ($request) use ($user) {
            $ts = $request->header('X-AI-Timestamp')[0] ?? '';
            $sig = $request->header('X-AI-Signature')[0] ?? '';
            $expected = hash_hmac('sha256', "{$ts}|{$user->user_id}|POST|/api/ai/ocr/extract-staff", 'test-ocr-secret');

            return $request->url() === 'http://127.0.0.1:8100/api/ai/ocr/extract-staff'
                && $request->hasHeader('X-AI-Internal-Secret', 'test-ocr-secret')
                && hash_equals($expected, $sig)
                && ($request['scope'] ?? null) === 'qualification'
                && ! empty($request['file_base64']);
        });
    }
}
