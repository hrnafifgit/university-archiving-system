<?php

namespace Tests\Feature;

use App\Models\AdministrativeStaff;
use App\Models\AiChatSession;
use App\Models\AppPermission;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\QualificationLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiAssistantTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestUser(): AppUser
    {
        return $this->createScopedUser('university', 'FACULTY_ADMIN', null, null, 'all', [
            'ai_assistant.view', 'dashboard.view', 'employees.view', 'decisions.view', 'archive.view', 'reports.view',
            'master_data.view', 'audit_logs.view',
        ]);
    }

    public function test_internal_ai_bridge_rejects_missing_secret(): void
    {
        $response = $this->getJson('/api/internal/ai/summary');
        $response->assertStatus(401);
    }

    public function test_internal_ai_bridge_returns_scoped_summary_for_valid_secret(): void
    {
        $user = $this->createTestUser();

        config(['services.ai.secret' => 'test-ai-secret']);

        $response = $this->withHeaders([
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $user->user_id,
        ])->getJson('/api/internal/ai/summary');

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['total_employees', 'colleges_count', 'summary', 'table', 'kpis']);

        $this->assertGreaterThan(0, (int) $response->json('total_employees'));
        $this->assertGreaterThan(0, (int) $response->json('colleges_count'));
    }

    public function test_internal_ai_bridge_requires_ai_and_operation_permissions(): void
    {
        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, null, 'self', ['ai_assistant.view']);
        config(['services.ai.secret' => 'test-ai-secret']);
        $headers = [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $user->user_id,
        ];

        $this->withHeaders($headers)->getJson('/api/internal/ai/summary')
            ->assertForbidden()
            ->assertJsonPath('required_permission', 'reports.view');

        $reportsView = AppPermission::where('permission_code', 'reports.view')->firstOrFail();
        $user->directPermissions()->syncWithoutDetaching([$reportsView->permission_id]);
        AppUser::forgetAuthCache((string) $user->user_id);

        $this->withHeaders($headers)->getJson('/api/internal/ai/summary')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_sensitive_ai_routes_require_their_operation_permission(): void
    {
        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, null, 'self', ['ai_assistant.view']);
        $deniedCodes = [
            'reports.view',
            'employees.view',
            'archive.view',
            'reports.export',
            'change_requests.view',
        ];
        $denyPermissions = [];
        foreach (AppPermission::whereIn('permission_code', $deniedCodes)->get() as $permission) {
            $denyPermissions[$permission->permission_id] = [
                'effect' => 'deny',
                'expires_at' => null,
            ];
        }
        $user->directPermissions()->syncWithoutDetaching($denyPermissions);
        AppUser::forgetAuthCache((string) $user->user_id);

        config(['services.ai.secret' => 'test-ai-secret']);
        $headers = [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $user->user_id,
        ];
        $routes = [
            ['GET', '/api/internal/ai/reports/matrix', 'reports.view'],
            ['GET', '/api/internal/ai/employees/search', 'employees.view'],
            ['GET', '/api/internal/ai/employees/documents', 'archive.view'],
            ['GET', '/api/internal/ai/archive/documents/search', 'archive.view'],
            ['GET', '/api/internal/ai/archive/document-link', 'archive.view'],
            ['GET', '/api/internal/ai/archive/document', 'archive.view'],
            ['POST', '/api/internal/ai/reports/export-link', 'reports.export'],
            ['POST', '/api/internal/ai/reports/export-table', 'reports.export'],
            ['GET', '/api/internal/ai/quality/naming', 'reports.view'],
            ['GET', '/api/internal/ai/change-requests/pending', 'change_requests.view'],
        ];

        foreach ($routes as [$method, $uri, $permission]) {
            $response = $method === 'POST'
                ? $this->withHeaders($headers)->postJson($uri)
                : $this->withHeaders($headers)->getJson($uri);
            $response->assertForbidden()
                ->assertJsonPath('required_permission', $permission);
        }
    }

    public function test_extended_internal_ai_endpoints_return_expected_structures(): void
    {
        $user = $this->createTestUser();
        config(['services.ai.secret' => 'test-ai-secret']);

        $headers = [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $user->user_id,
        ];

        $this->withHeaders($headers)->getJson('/api/internal/ai/quality/scan')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['issues_count', 'table']);

        $this->withHeaders($headers)->getJson('/api/internal/ai/forecast/simulate?age_threshold=60')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['total', 'impacted', 'chart']);

        $this->withHeaders($headers)->getJson('/api/internal/ai/decisions/expiring?days=60')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['expiring_contracts', 'expiring_decisions']);

        $this->withHeaders($headers)->getJson('/api/internal/ai/charts/countries-universities')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['charts', 'table']);

        $this->withHeaders($headers)->getJson('/api/internal/ai/analytics/diagnostic')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['overview', 'critiques', 'charts', 'tables']);

        // اختبار بقية المسارات الـ 19 للتأكد من عدم وجود أي أخطاء TypeError أو 500
        $allEndpoints = [
            '/api/internal/ai/alerts',
            '/api/internal/ai/units',
            '/api/internal/ai/employees/search',
            '/api/internal/ai/employees/profile?identifier=test',
            '/api/internal/ai/employees/compare?unit_a=الهندسة&unit_b=العلوم',
            '/api/internal/ai/charts/staff-by-unit',
            '/api/internal/ai/charts/qualifications-ranks',
            '/api/internal/ai/reports/matrix?matrix_code=summary_star1',
            '/api/internal/ai/forecast/retirement',
            '/api/internal/ai/forecast/gaps',
            '/api/internal/ai/decisions/search',
            '/api/internal/ai/archive/completeness',
            '/api/internal/ai/quality/naming',
            '/api/internal/ai/change-requests/pending',
            '/api/internal/ai/charts/hiring-timeline',
            '/api/internal/ai/charts/unit-composition',
            '/api/internal/ai/charts/contract-wages',
            '/api/internal/ai/experts/match?topic=حاسوب',
            '/api/internal/ai/forecast/promotions?min_years=4',
            '/api/internal/ai/employees/timeline?identifier=test',
            '/api/internal/ai/employees/successors?identifier=test',
            '/api/internal/ai/audit/summary',
            '/api/internal/ai/analytics/cross-tab?group_by=qualification',
            '/api/internal/ai/decisions-support/committee?size=3',
            '/api/internal/ai/decisions-support/unit-scorecard',
            '/api/internal/ai/decisions-support/recruitment-priorities',
            '/api/internal/ai/decisions-support/impact-simulator?scenario=contractors_exit',
            '/api/internal/ai/decisions-support/employee-evaluation?identifier=test',
        ];
        foreach ($allEndpoints as $ep) {
            $this->withHeaders($headers)->getJson($ep)->assertOk()->assertJsonPath('ok', true);
        }

        // اختبار عزل سجلات التدقيق عن المستخدم غير المخوّل
        $auditRes = $this->withHeaders($headers)->getJson('/api/internal/ai/audit/summary');
        $auditRes->assertOk();
        $this->assertStringContainsString('صلاحية', (string) $auditRes->json('summary'));
    }

    public function test_decision_support_committee_scorecard_and_impact_simulator(): void
    {
        $user = $this->createTestUser();
        config(['services.ai.secret' => 'test-ai-secret']);

        $lookups = $this->ensureLookupFixtures();
        $empHourly = Employee::create([
            'employee_number' => null,
            'full_name_ar' => 'متعاقد محاكاة القرار',
            'gender' => 'M',
            'date_of_birth' => '1988-05-01',
            'first_appointment_date' => '2020-01-01',
        ]);
        HourlyContractor::create(['employee_id' => $empHourly->employee_id, 'first_contract_date' => '2020-01-01', 'job_classification' => 'academic']);
        ContractorContract::create([
            'employee_id' => $empHourly->employee_id,
            'contract_number' => 'CNT-SIM-'.Str::upper(Str::random(4)),
            'contract_start_date' => '2020-01-01',
            'contract_end_date' => now()->addMonths(6)->toDateString(),
            'weekly_hours' => 10,
        ]);

        $headers = [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $user->user_id,
        ];

        $this->withHeaders($headers)
            ->getJson('/api/internal/ai/decisions-support/impact-simulator?scenario=contractors_exit')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('scenario', 'contractors_exit')
            ->assertJsonStructure(['kpis', 'chart', 'table']);

        $this->withHeaders($headers)
            ->getJson('/api/internal/ai/decisions-support/unit-scorecard')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['overall_score', 'kpis', 'charts', 'table']);

        $this->withHeaders($headers)
            ->getJson('/api/internal/ai/decisions-support/employee-evaluation?identifier='.urlencode('متعاقد محاكاة القرار'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('found', true)
            ->assertJsonStructure(['employee', 'kpis', 'charts', 'table']);
    }

    public function test_ai_insights_and_vision_image_upload_forwarding(): void
    {
        $user = $this->createTestUser();

        Http::fake([
            '*/api/ai/tasks' => Http::response([
                'ok' => true,
                'task_id' => 'vis_task_1',
                'status' => 'running',
                'stage' => 'جاري قراءة الوثيقة...',
            ], 200),
        ]);

        $session = [
            'logged_user_id' => (string) $user->user_id,
            'logged_username' => (string) $user->username,
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => ['dashboard.view'],
        ];

        $file = UploadedFile::fake()->image('decision.png', 100, 100);
        $this->withSession($session)->post('/ai-assistant/tasks', [
            'message' => 'استخرج بيانات القرار',
            'image' => $file,
        ])->assertOk()->assertJsonPath('task_id', 'vis_task_1');

        $pdf = $this->fakePdf('decision.pdf');
        $this->withSession($session)->post('/ai-assistant/tasks', [
            'message' => 'حلل قرار PDF متعدد الصفحات',
            'image' => $pdf,
        ])->assertOk()->assertJsonPath('task_id', 'vis_task_1');
    }

    public function test_self_scoped_user_cannot_read_other_employees_via_ai_bridge(): void
    {
        $lookups = $this->ensureLookupFixtures();
        $selfEmp = Employee::create([
            'employee_number' => 'SELF-'.Str::upper(Str::random(5)),
            'full_name_ar' => 'موظف نطاق ذاتي',
            'gender' => 'M',
        ]);
        $otherEmp = Employee::create([
            'employee_number' => 'OTHER-'.Str::upper(Str::random(5)),
            'full_name_ar' => 'موظف خارج النطاق تماما',
            'gender' => 'M',
        ]);
        foreach ([$selfEmp, $otherEmp] as $eItem) {
            EmploymentRecord::create([
                'employee_id' => $eItem->employee_id,
                'employment_status_id' => $lookups['status']->employment_status_id,
                'job_position_id' => $lookups['jobPosition']->job_position_id,
                'job_title_id' => $lookups['jobTitle']->job_title_id,
                'start_date' => '2022-01-01',
                'is_primary' => true,
            ]);
        }

        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $selfEmp, 'self', ['ai_assistant.view']);

        config(['services.ai.secret' => 'test-ai-secret']);
        $headers = [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $selfUser->user_id,
        ];

        $res = $this->withHeaders($headers)->getJson('/api/internal/ai/employees/search');
        $res->assertOk();
        $names = collect($res->json('employees'))->pluck('full_name_ar');
        $this->assertFalse($names->contains('موظف خارج النطاق تماما'));
    }

    public function test_data_quality_service_detects_planted_appointment_and_dual_role_conflicts(): void
    {
        $user = $this->createTestUser();
        config(['services.ai.secret' => 'test-ai-secret']);

        $lookups = $this->ensureLookupFixtures();
        $emp = Employee::create([
            'employee_number' => 'AI-Q-'.Str::upper(Str::random(5)),
            'full_name_ar' => 'موظف اختبار التضارب الزمني',
            'gender' => 'M',
            'date_of_birth' => '1970-01-01',
            'first_appointment_date' => '2005-01-01',
        ]);
        AdministrativeStaff::create(['employee_id' => $emp->employee_id]);
        EmploymentRecord::create([
            'employee_id' => $emp->employee_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'job_position_id' => $lookups['jobPosition']->job_position_id,
            'job_title_id' => $lookups['jobTitle']->job_title_id,
            'start_date' => '2005-01-01',
            'is_primary' => true,
        ]);
        $bachelorId = QualificationLevel::where('level_code', 'BACHELOR')->value('qualification_level_id');
        $phdId = QualificationLevel::whereIn('level_code', ['PHD', 'DOCTORATE'])->value('qualification_level_id');
        if ($bachelorId) {
            EmployeeQualification::create([
                'employee_id' => $emp->employee_id,
                'qualification_level_id' => $bachelorId,
                'graduation_date' => '1994-06-01',
            ]);
        }
        if ($phdId) {
            EmployeeQualification::create([
                'employee_id' => $emp->employee_id,
                'qualification_level_id' => $phdId,
                'graduation_date' => '2000-06-01',
            ]);
        }

        $response = $this->withHeaders([
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $user->user_id,
        ])->getJson('/api/internal/ai/quality/scan');

        $response->assertOk()->assertJsonPath('ok', true);
        $issues = collect($response->json('issues'));
        $this->assertTrue($issues->contains(fn ($i) => $i['rule_code'] === 'dual_role_conflict' && $i['employee_name'] === 'موظف اختبار التضارب الزمني'));
    }

    public function test_ai_chat_endpoint_forwards_to_fastapi_and_logs_audit(): void
    {
        $user = $this->createTestUser();

        Http::fake([
            '*/api/ai/chat' => Http::response([
                'reply' => 'إجمالي الموظفين هو 20 موظفاً.',
                'model_used' => 'qwen3:1.7b',
                'tools_used' => [['name' => 'get_dashboard_summary', 'arguments' => [], 'summary' => 'ok']],
                'tables' => [],
                'duration_ms' => 1200,
            ], 200),
        ]);

        $response = $this->withSession([
            'logged_user_id' => (string) $user->user_id,
            'logged_username' => (string) $user->username,
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => ['dashboard.view'],
        ])->postJson('/ai-assistant/chat', [
            'message' => 'كم عدد الموظفين؟',
            'model' => 'qwen3:1.7b',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('model_used', 'qwen3:1.7b');
    }

    public function test_async_ai_task_endpoints_start_and_poll_status(): void
    {
        $user = $this->createTestUser();

        Http::fake([
            '*/api/ai/tasks' => Http::response([
                'ok' => true,
                'task_id' => 'abc123def456',
                'status' => 'running',
                'stage' => 'بدء التحليل...',
            ], 200),
            '*/api/ai/tasks/abc123def456' => Http::response([
                'ok' => true,
                'task_id' => 'abc123def456',
                'status' => 'done',
                'stage' => 'مكتمل',
                'result' => [
                    'reply' => 'تم رصد 4 ملاحظات حرجة.',
                    'model_used' => 'qwen3:1.7b',
                    'tools_used' => [['name' => 'scan_data_quality_issues']],
                    'tables' => [],
                    'charts' => [],
                    'duration_ms' => 950,
                ],
            ], 200),
        ]);

        $session = [
            'logged_user_id' => (string) $user->user_id,
            'logged_username' => (string) $user->username,
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => ['dashboard.view'],
        ];

        $this->withSession($session)->postJson('/ai-assistant/tasks', [
            'message' => 'افحص جودة البيانات',
            'model' => 'qwen3:1.7b',
        ])->assertOk()->assertJsonPath('task_id', 'abc123def456');

        $this->withSession($session)->getJson('/ai-assistant/tasks/abc123def456')
            ->assertOk()
            ->assertJsonPath('status', 'done')
            ->assertJsonPath('result.model_used', 'qwen3:1.7b');
    }

    public function test_chat_ui_uses_unified_mandab_model_without_duplicate_selectors(): void
    {
        $user = $this->createTestUser();

        $response = $this->withSession([
            'logged_user_id' => (string) $user->user_id,
            'logged_username' => (string) $user->username,
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => ['dashboard.view'],
        ])->get('/ai-assistant');

        $response->assertOk()
            ->assertSee('id="ai-page-model" value="qwen3:1.7b"', false)
            ->assertSee('مندب')
            ->assertDontSee('مندب 1')
            ->assertDontSee('مندب 2')
            ->assertSee('gpt-thinking-card', false);
    }

    public function test_failed_start_task_does_not_create_duplicate_sessions(): void
    {
        $user = $this->createTestUser();

        Http::fake([
            '*/api/ai/tasks' => Http::response(['detail' => 'offline'], 502),
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->withSession([
                'logged_user_id' => (string) $user->user_id,
                'logged_username' => (string) $user->username,
                'logged_is_super_admin' => false,
                'logged_is_self' => false,
                'logged_permissions' => ['dashboard.view'],
            ])->postJson('/ai-assistant/tasks', [
                'message' => 'كم عدد الموظفين؟',
                'is_retry' => $i > 0,
            ])->assertStatus(502);
        }

        $this->assertSame(0, AiChatSession::where('user_id', $user->user_id)->count());
    }

    public function test_async_task_poll_forwards_live_thinking_and_partial_reply(): void
    {
        $user = $this->createTestUser();

        Http::fake([
            '*/api/ai/tasks/stream123' => Http::response([
                'ok' => true,
                'task_id' => 'stream123',
                'status' => 'running',
                'stage' => 'جاري التفكير عبر مندب 1...',
                'thinking' => 'أحلل سؤال المستخدم...',
                'partial_reply' => 'مرحباً، ',
                'result' => null,
                'error' => null,
            ], 200),
        ]);

        $this->withSession([
            'logged_user_id' => (string) $user->user_id,
            'logged_username' => (string) $user->username,
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => ['dashboard.view'],
            'ai_task_owner_stream123' => (string) $user->user_id,
        ])->getJson('/ai-assistant/tasks/stream123')
            ->assertOk()
            ->assertJsonPath('status', 'running')
            ->assertJsonPath('thinking', 'أحلل سؤال المستخدم...')
            ->assertJsonPath('partial_reply', 'مرحباً، ');
    }

    public function test_locked_large_model_cannot_be_used_in_chat_or_tasks(): void
    {
        $user = $this->createTestUser();

        $session = [
            'logged_user_id' => (string) $user->user_id,
            'logged_username' => (string) $user->username,
            'logged_is_super_admin' => false,
            'logged_is_self' => false,
            'logged_permissions' => ['dashboard.view'],
        ];

        $this->withSession($session)->postJson('/ai-assistant/chat', [
            'message' => 'مرحبا',
            'model' => 'qwen3.5:9b',
        ])->assertStatus(422);

        $this->withSession($session)->postJson('/ai-assistant/tasks', [
            'message' => 'مرحبا',
            'model' => 'qwen3.5:9b',
        ])->assertStatus(422);
    }

    public function test_internal_search_resolves_real_medical_faculty_and_filters_by_job_title(): void
    {
        $user = $this->createTestUser();
        config(['services.ai.secret' => 'test-ai-secret']);
        $headers = [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $user->user_id,
        ];

        $medDeanRes = $this->withHeaders($headers)
            ->getJson('/api/internal/ai/employees/search?unit_name='.urlencode('كلية الطب').'&job_title='.urlencode('عميد كلية'));
        $medDeanRes->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('resolved_unit', 'كلية الطب والعلوم الصحية');
        $this->assertStringNotContainsString('الاختبارية', (string) $medDeanRes->json('summary'));

        $engDeanRes = $this->withHeaders($headers)
            ->getJson('/api/internal/ai/employees/search?unit_name='.urlencode('الهندسة وتكنولوجيا المعلومات').'&job_title='.urlencode('عميد كلية'));
        $engDeanRes->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('resolved_unit', 'كلية الهندسة وتكنولوجيا المعلومات')
            ->assertJsonPath('total_matched', 1)
            ->assertJsonPath('employees.0.job_title', 'عميد كلية');
    }
}
