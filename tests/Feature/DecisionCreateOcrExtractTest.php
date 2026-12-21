<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\DecisionType;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DecisionCreateOcrExtractTest extends TestCase
{
    use DatabaseTransactions;

    private function createDecisionUser(): AppUser
    {
        return $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', [
            'decisions.view', 'decisions.create', 'employees.view',
        ]);
    }

    public function test_decision_create_view_includes_ocr_controls(): void
    {
        config(['services.ai_system.enabled' => true, 'services.ai_system.service_url' => 'http://127.0.0.1:8100']);
        $user = $this->createDecisionUser();
        $this->actingAsAppUser($user);

        $this->get(route('decisions.create'))
            ->assertOk()
            ->assertSee('data-decision-file-trigger', false)
            ->assertSee('data-decision-file-input', false)
            ->assertSee(route('decisions.ocr_extract'), false);
    }

    public function test_decision_ocr_extract_requires_decisions_create_permission(): void
    {
        $viewer = $this->createScopedUser('university', 'EMPLOYEE_SELF', null, null, 'all', [
            'decisions.view',
        ]);
        $file = UploadedFile::fake()->image('dec.png', 100, 100);

        $this->actingAsAppUser($viewer);

        $this->postJson(route('decisions.ocr_extract'), ['document' => $file])
            ->assertStatus(403);
    }

    public function test_decision_ocr_extract_maps_type_dates_statement_and_employees(): void
    {
        $user = $this->createDecisionUser();
        config([
            'services.ai_system.enabled' => true,
            'services.ai_system.service_url' => 'http://127.0.0.1:8100',
            'services.ai_system.sso_secret' => 'test-ocr-secret',
        ]);

        $decType = DecisionType::first();
        $emp = Employee::visibleTo($user)->whereNotNull('employee_number')->first();

        Http::fake([
            'http://127.0.0.1:8100/api/ai/ocr/extract-decision' => Http::response([
                'ok' => true,
                'ocr_text' => 'قرار إداري رقم 2026/55 بتاريخ 2026-04-01',
                'source_type' => 'image',
                'cache_hit' => false,
                'fields' => [
                    'decision_type_name' => $decType?->type_name_ar ?? 'قرار إداري',
                    'decision_number' => '2026/55',
                    'issue_date' => '2026-04-01',
                    'effective_start_date' => '2026-04-05',
                    'statement' => 'تقرر تكليف الكادر المذكور أعلاه بمهام القسم.',
                ],
                'employee_names' => [],
                'employee_numbers' => $emp ? [(string) $emp->employee_number] : [],
            ], 200),
        ]);

        $file = UploadedFile::fake()->image('decision.png', 150, 150);
        $this->actingAsAppUser($user);

        $response = $this->postJson(route('decisions.ocr_extract'), ['document' => $file]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('fields.issue_date', '2026-04-01')
            ->assertJsonPath('fields.effective_start_date', '2026-04-05')
            ->assertJsonPath('fields.statement', 'تقرر تكليف الكادر المذكور أعلاه بمهام القسم.');

        if ($decType) {
            $response->assertJsonPath('fields.decision_type_id', (string) $decType->decision_type_id);
        }
        if ($emp) {
            $response->assertJsonPath('employees.0.employee_id', (string) $emp->employee_id);
        }

        Http::assertSent(function ($request) use ($user) {
            $ts = $request->header('X-AI-Timestamp')[0] ?? '';
            $sig = $request->header('X-AI-Signature')[0] ?? '';
            $expected = hash_hmac('sha256', "{$ts}|{$user->user_id}|POST|/api/ai/ocr/extract-decision", 'test-ocr-secret');

            return $request->url() === 'http://127.0.0.1:8100/api/ai/ocr/extract-decision'
                && $request->hasHeader('X-AI-Internal-Secret', 'test-ocr-secret')
                && hash_equals($expected, $sig)
                && ! empty($request['file_base64']);
        });
    }
}
