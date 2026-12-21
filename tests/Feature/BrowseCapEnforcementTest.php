<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\University;
use App\Services\BrowseLimitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class BrowseCapEnforcementTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * إدراج سريع لمجموعة موظفين معتمدين مرتبطين بوحدة معينة لاختبار سقف الـ 100 سجل.
     *
     * @return list<string>
     */
    private function seedBulkApprovedEmployees(string $unitId, int $count, string $prefix = 'موظف سقف'): array
    {
        $now = now();
        $empRows = [];
        $unitRows = [];
        $empIds = [];

        for ($i = 1; $i <= $count; $i++) {
            $id = (string) Str::uuid();
            $empIds[] = $id;
            $empRows[] = [
                'employee_id' => $id,
                'employee_number' => 'CAP-'.Str::upper(Str::random(4)).'-'.$i,
                'full_name_ar' => sprintf('%s %03d', $prefix, $i),
                'gender' => 'male',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $unitRows[] = [
                'unit_assignment_id' => (string) Str::uuid(),
                'employee_id' => $id,
                'organizational_unit_id' => $unitId,
                'is_primary_unit' => true,
                'start_date' => '2024-01-01',
                'end_date' => null,
            ];
        }

        foreach (array_chunk($empRows, 50) as $chunk) {
            DB::table('employees')->insert($chunk);
        }
        foreach (array_chunk($unitRows, 50) as $chunk) {
            DB::table('employee_organizational_units')->insert($chunk);
        }

        $lookups = $this->ensureLookupFixtures();
        $empRecordRows = [];
        foreach ($empIds as $eid) {
            $empRecordRows[] = [
                'employment_record_id' => (string) Str::uuid(),
                'employee_id' => $eid,
                'employment_status_id' => $lookups['status']->employment_status_id,
                'job_position_id' => $lookups['jobPosition']->job_position_id,
                'job_title_id' => $lookups['jobTitle']->job_title_id,
                'start_date' => '2024-01-01',
                'end_date' => null,
                'is_primary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($empRecordRows, 50) as $chunk) {
            DB::table('employment_records')->insert($chunk);
        }

        return $empIds;
    }

    public function test_browse_limit_service_clamps_last_page_and_blocks_excess_pages(): void
    {
        $org = $this->createOrgHierarchy();
        $this->seedBulkApprovedEmployees($org['deptA1']->organizational_unit_id, 112);

        $query = Employee::query()->orderBy('full_name_ar');

        $page6 = BrowseLimitService::paginate($query, Request::create('/employees', 'GET', ['page' => 6]), 15);
        $this->assertSame(15, $page6['paginator']->count());
        $this->assertSame(90, $page6['loadedCount']);
        $this->assertTrue($page6['hasMore']);
        $this->assertFalse($page6['capReached']);

        // الصفحة 7 (perPage=15): تقتصر على 10 سجلات فقط ليصبح التراكمي 100 كحد أقصى
        $page7 = BrowseLimitService::paginate($query, Request::create('/employees', 'GET', ['page' => 7]), 15);
        $this->assertSame(10, $page7['paginator']->count());
        $this->assertSame(100, $page7['loadedCount']);
        $this->assertFalse($page7['hasMore']);
        $this->assertTrue($page7['capReached']);
        $this->assertGreaterThanOrEqual(112, $page7['actualTotal']);

        // الصفحة 8 أو الصفحة 50 لا ترجع أي سجلات
        $page8 = BrowseLimitService::paginate($query, Request::create('/employees', 'GET', ['page' => 8]), 15);
        $this->assertSame(0, $page8['paginator']->count());
        $this->assertFalse($page8['hasMore']);
        $this->assertTrue($page8['capReached']);
    }

    public function test_employee_directory_and_reports_enforce_100_record_cap_while_preserving_search(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $marker = 'BROWSEUNIQ'.Str::upper(Str::random(4));
        $this->seedBulkApprovedEmployees($org['deptA1']->organizational_unit_id, 108, 'كادر '.$marker);

        // 1. دليل الكادر (page 7 => 10 صفوف، page 8 => فارغ)
        $p7 = $this->getJson(route('employees.index', ['page' => 7, 'ajax' => 1]))->assertOk();
        $p7->assertJsonPath('hasMore', false)
            ->assertJsonPath('browseCapReached', true)
            ->assertJsonPath('browseCap', 100);
        $this->assertSame(10, substr_count((string) $p7->json('html'), '<tr'));

        $p8 = $this->getJson(route('employees.index', ['page' => 8, 'ajax' => 1]))->assertOk();
        $p8->assertJsonPath('hasMore', false)
            ->assertJsonPath('browseCapReached', true);
        $this->assertSame('', trim((string) $p8->json('html')));

        // شريط البحث يعثر مباشرة على الموظف رقم 105 بالاسم المحدد
        $found = $this->get(route('employees.index', ['search' => $marker.' 105']))->assertOk();
        $found->assertSee($marker.' 105');

        // 2. التقارير (roster_19 perPage=10 => page 10 stop، page 11 empty)
        $r10 = $this->getJson(route('reports.index', ['type' => 'roster_19', 'page' => 10, 'ajax' => 1]))->assertOk();
        $r10->assertJsonPath('hasMore', false)
            ->assertJsonPath('browseCapReached', true);

        $r11 = $this->getJson(route('reports.index', ['type' => 'roster_19', 'page' => 11, 'ajax' => 1]))->assertOk();
        $r11->assertJsonPath('hasMore', false)
            ->assertJsonPath('browseCapReached', true);
        $this->assertSame('', trim((string) $r11->json('html')));

        // 3. الشريط الجانبي للتقارير الفردية (perPage=30 => page 4 يرجع 10 فقط، page 5 فارغ)
        $sb4 = $this->getJson(route('reports.index', ['type' => 'individual', 'partial' => 'sidebar', 'sidebar_page' => 4]))->assertOk();
        $sb4->assertJsonPath('has_more', false)
            ->assertJsonPath('browse_cap_reached', true);
        $this->assertSame(10, substr_count((string) $sb4->json('html'), 'data-emp-link'));

        $sb5 = $this->getJson(route('reports.index', ['type' => 'individual', 'partial' => 'sidebar', 'sidebar_page' => 5]))->assertOk();
        $sb5->assertJsonPath('has_more', false)
            ->assertJsonPath('browse_cap_reached', true);
        $this->assertSame(0, substr_count((string) $sb5->json('html'), 'data-emp-link'));
    }

    public function test_decisions_audit_logs_archive_change_requests_and_users_enforce_100_record_cap(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $empIds = $this->seedBulkApprovedEmployees($org['deptA1']->organizational_unit_id, 105, 'أرشيف سقف');
        $firstEmpId = $empIds[0];
        $now = now();

        // 1. القرارات (105 قرار => page 5 يرجع فارغاً)
        $decType = DecisionType::first() ?? DecisionType::create([
            'type_code' => 'CAP_DEC_'.Str::upper(Str::random(4)),
            'type_name_ar' => 'قرار اختبار السقف',
            'is_active' => true,
        ]);
        $decRows = [];
        $memberRows = [];
        for ($i = 1; $i <= 105; $i++) {
            $did = (string) Str::uuid();
            $decRows[] = [
                'decision_id' => $did,
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => 'DEC-CAP-'.Str::upper(Str::random(4)).'-'.$i,
                'issue_date' => '2025-05-01',
                'effective_start_date' => '2025-05-01',
                'is_valid' => true,
                'created_at' => $now,
            ];
            $memberRows[] = [
                'decision_id' => $did,
                'employee_id' => $firstEmpId,
                'is_primary' => true,
            ];
        }
        foreach (array_chunk($decRows, 50) as $chunk) {
            DB::table('employee_decisions')->insert($chunk);
        }
        foreach (array_chunk($memberRows, 50) as $chunk) {
            DB::table('employee_decision_members')->insert($chunk);
        }

        $d5 = $this->getJson(route('decisions.index', ['page' => 5, 'ajax' => 1]))->assertOk();
        $d5->assertJsonPath('hasMore', false)->assertJsonPath('browseCapReached', true);
        $this->assertSame('', trim((string) $d5->json('html')));

        $this->get(route('reports.decisions', ['page' => 5]))
            ->assertOk()
            ->assertSee('عرض أول 100')
            ->assertDontSee('يرجى استخدام صندوق البحث من أجل البحث عن المطلوب')
            ->assertSee('data-cap-reached="1"', false);

        // 2. سجل التدقيق (105 صف => page 5 فارغ)
        $auditRows = [];
        for ($i = 1; $i <= 105; $i++) {
            $auditRows[] = [
                'user_id' => $admin->user_id,
                'action_code' => 'CAP_TEST_LOG',
                'entity_name' => 'employees',
                'entity_id' => $firstEmpId,
                'occurred_at' => $now,
                'ip_address' => '127.0.0.1',
            ];
        }
        foreach (array_chunk($auditRows, 50) as $chunk) {
            DB::table('audit_logs')->insert($chunk);
        }
        $a5 = $this->getJson(route('audit_logs.index', ['page' => 5, 'ajax' => 1]))->assertOk();
        $a5->assertJsonPath('hasMore', false)->assertJsonPath('browseCapReached', true);
        $this->assertSame('', trim((string) $a5->json('html')));

        // 3. الأرشيف + كوادر الوحدة في الأرشيف
        $docType = DocumentType::first() ?? DocumentType::create([
            'type_code' => 'CAP_DOC_'.Str::upper(Str::random(4)),
            'type_name_ar' => 'وثيقة سقف',
            'applies_to' => 'employee',
            'is_active' => true,
        ]);
        $docRows = [];
        for ($i = 1; $i <= 105; $i++) {
            $docRows[] = [
                'document_id' => (string) Str::uuid(),
                'employee_id' => $firstEmpId,
                'document_type_id' => $docType->document_type_id,
                'document_title' => 'وثيقة السقف '.$i,
                'document_date' => '2025-05-01',
                'is_confidential' => false,
                'created_at' => $now,
            ];
        }
        foreach (array_chunk($docRows, 50) as $chunk) {
            DB::table('documents')->insert($chunk);
        }
        $this->get(route('archive.index', ['page' => 5]))
            ->assertOk()
            ->assertSee('عرض أول 100')
            ->assertDontSee('يرجى استخدام صندوق البحث من أجل البحث عن المطلوب')
            ->assertSee('data-cap-reached="1"', false);

        $uEmp5 = $this->getJson(route('archive.unit_employees', ['unitId' => $org['deptA1']->organizational_unit_id, 'page' => 5]))->assertOk();
        $uEmp5->assertJsonPath('has_more', false)
            ->assertJsonPath('browse_cap_reached', true)
            ->assertJsonCount(0, 'data');

        // 4. طلبات التعديل (perPage=15 => page 8 يعرض لافتة السقف ولا يعيد صفوفاً)
        $crRows = [];
        for ($i = 1; $i <= 105; $i++) {
            $crRows[] = [
                'request_id' => (string) Str::uuid(),
                'employee_id' => $firstEmpId,
                'requested_by_user_id' => $admin->user_id,
                'request_type' => 'modification',
                'target_table' => 'employees',
                'requested_values' => json_encode(['address' => 'A'.$i]),
                'status' => 'pending',
                'submitted_at' => $now,
            ];
        }
        foreach (array_chunk($crRows, 50) as $chunk) {
            DB::table('change_requests')->insert($chunk);
        }
        $this->get(route('change_requests.index', ['page' => 8]))
            ->assertOk()
            ->assertSee('عرض أول 100')
            ->assertDontSee('يرجى استخدام صندوق البحث من أجل البحث عن المطلوب')
            ->assertSee('data-cap-reached="1"', false);

        // 5. المستخدمين (perPage=20 => page 6 يعرض لافتة السقف)
        $userRows = [];
        $hash = Hash::make('StrongPass123');
        for ($i = 1; $i <= 105; $i++) {
            $userRows[] = [
                'user_id' => (string) Str::uuid(),
                'username' => 'cap_usr_'.Str::lower(Str::random(6)).'_'.$i,
                'password_hash' => $hash,
                'is_active' => true,
                'scope_level' => 'self',
                'data_domain' => 'self',
                'allowed_staff_types' => json_encode(['all']),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($userRows, 50) as $chunk) {
            DB::table('app_users')->insert($chunk);
        }
        $this->get(route('users.index', ['page' => 6]))
            ->assertOk()
            ->assertSee('عرض أول 100')
            ->assertDontSee('يرجى استخدام صندوق البحث من أجل البحث عن المطلوب')
            ->assertSee('data-cap-reached="1"', false);
    }

    public function test_master_data_tree_nodes_enforces_100_record_offset_cap(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $empIds = $this->seedBulkApprovedEmployees($org['deptA1']->organizational_unit_id, 105, 'شجرة سقف');

        $country = Country::first() ?? Country::create(['country_name_ar' => 'اليمن']);
        $university = University::create([
            'university_name_ar' => 'جامعة اختبار السقف '.Str::random(4),
            'country_id' => $country->country_id,
            'is_active' => true,
        ]);
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();
        $spec = Specialization::first() ?? Specialization::create([
            'specialization_name_ar' => 'هندسة برمجيات',
            'specialization_type' => 'sub',
            'is_active' => true,
        ]);

        $qualRows = [];
        foreach ($empIds as $eid) {
            $qualRows[] = [
                'qualification_id' => (string) Str::uuid(),
                'employee_id' => $eid,
                'qualification_level_id' => $bachelor->qualification_level_id,
                'specialization_id' => $spec->specialization_id,
                'university_id' => $university->university_id,
            ];
        }
        foreach (array_chunk($qualRows, 50) as $chunk) {
            DB::table('employee_qualifications')->insert($chunk);
        }

        // offset=90, limit=20 => يقتصر على 10 عناصر فقط ويوقف has_more
        $res90 = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'employees',
            'parent_id' => $bachelor->qualification_level_id,
            'university_id' => $university->university_id,
            'offset' => 90,
            'limit' => 20,
        ]))->assertOk();

        $res90->assertJsonCount(10, 'items')
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('browse_cap_reached', true);

        // offset=100 => 0 عناصر
        $res100 = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'employees',
            'parent_id' => $bachelor->qualification_level_id,
            'university_id' => $university->university_id,
            'offset' => 100,
            'limit' => 10,
        ]))->assertOk();

        $res100->assertJsonCount(0, 'items')
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('browse_cap_reached', true);
    }

    public function test_browse_search_rate_limiter_triggers_429_above_60_requests(): void
    {
        $user = $this->createScopedUser('university', 'FACULTY_ADMIN');
        $this->actingAsAppUser($user);

        for ($i = 0; $i < 60; $i++) {
            $this->getJson(route('search.global', ['q' => 'اختبار']))->assertOk();
        }

        $this->getJson(route('search.global', ['q' => 'اختبار']))->assertStatus(429);
    }
}
