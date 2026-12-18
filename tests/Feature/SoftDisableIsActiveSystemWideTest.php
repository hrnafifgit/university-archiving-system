<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\QualificationLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SoftDisableIsActiveSystemWideTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_updated_tables_have_is_active_column(): void
    {
        foreach ([
            'employees',
            'academic_ranks',
            'job_grades',
            'qualification_levels',
            'countries',
            'app_roles',
            'employment_statuses',
            'documents',
            'employee_decisions',
        ] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'is_active'), "Missing is_active column on {$table}");
        }
    }

    public function test_employees_index_renders_edit_and_toggle_active_toolbar_controls_and_soft_disables(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $indexResp = $this->get(route('employees.index', ['search' => $emp->full_name_ar]))->assertOk();
        $indexResp->assertSee('id="emp-hdr-edit"', false);
        $indexResp->assertSee('id="emp-hdr-toggle"', false);
        $indexResp->assertSee('name="is_active"', false);
        $indexResp->assertSee('data-edit-url="'.route('employees.edit', $emp->employee_id).'"', false);
        $indexResp->assertSee('data-toggle-url="'.route('employees.toggle_active', $emp->employee_id).'"', false);

        // Toggle via destroy/toggle-active sets is_active = false without removing row
        $this->postJson(route('employees.toggle_active', $emp->employee_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);

        $this->assertDatabaseHas('employees', [
            'employee_id' => $emp->employee_id,
            'is_active' => false,
        ]);

        // Toggle again re-enables is_active = true
        $this->postJson(route('employees.toggle_active', $emp->employee_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => true]);

        $this->assertDatabaseHas('employees', [
            'employee_id' => $emp->employee_id,
            'is_active' => true,
        ]);
    }

    public function test_decisions_documents_users_roles_and_master_data_disable_via_is_active_instead_of_deleting(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        // 1. User soft disable
        $user = AppUser::create([
            'username' => 'soft_user_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('Secret@12345'),
            'scope_level' => 'university',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $this->deleteJson(route('users.destroy', $user->user_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('app_users', ['user_id' => $user->user_id, 'is_active' => false]);

        // 2. Role soft disable & re-enable
        $role = AppRole::create([
            'role_code' => 'TMP_ROLE_'.Str::upper(Str::random(5)),
            'role_name' => 'دور اختبار تعطيل',
            'data_domain' => 'all',
            'default_scope_level' => 'university',
            'is_active' => true,
        ]);
        $this->deleteJson(route('users.roles.destroy', $role->role_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('app_roles', ['role_id' => $role->role_id, 'is_active' => false]);

        // 3. Decision soft disable & re-enable
        $decType = DecisionType::firstOrFail();
        $decision = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-SOFT-'.random_int(1000, 9999),
            'issue_date' => now()->toDateString(),
            'is_valid' => true,
            'is_active' => true,
        ]);
        $decision->employees()->attach($emp->employee_id, ['is_primary' => true]);

        $this->deleteJson(route('decisions.destroy', $decision->decision_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('employee_decisions', ['decision_id' => $decision->decision_id, 'is_active' => false]);

        // 4. Document soft disable
        $docType = DocumentType::firstOrFail();
        $doc = Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة تعطيل اختبارية',
            'is_active' => true,
        ]);
        $this->deleteJson(route('archive.destroy', $doc->document_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('documents', ['document_id' => $doc->document_id, 'is_active' => false]);

        // 5. Master data soft disable (AcademicRank, JobGrade, QualificationLevel, Country, EmploymentStatus)
        $rank = AcademicRank::create([
            'rank_code' => 'TMP_RNK_'.Str::upper(Str::random(4)),
            'rank_name_ar' => 'رتبة تعطيل مؤقتة',
            'rank_order' => 99,
            'is_entry_rank' => false,
            'is_active' => true,
        ]);
        $this->deleteJson(route('master_data.ranks.destroy', $rank->academic_rank_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('academic_ranks', ['academic_rank_id' => $rank->academic_rank_id, 'is_active' => false]);

        $grade = JobGrade::create([
            'grade_code' => 'G-TMP-'.Str::upper(Str::random(4)),
            'grade_name_ar' => 'درجة تعطيل مؤقتة',
            'is_active' => true,
        ]);
        $this->deleteJson(route('master_data.grades.destroy', $grade->job_grade_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('job_grades', ['job_grade_id' => $grade->job_grade_id, 'is_active' => false]);

        $country = Country::create([
            'country_name_ar' => 'دولة اختبار تعطيل '.Str::random(4),
            'is_active' => true,
        ]);
        $this->deleteJson(route('master_data.countries.destroy', $country->country_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('countries', ['country_id' => $country->country_id, 'is_active' => false]);

        $qualLevel = QualificationLevel::create([
            'level_code' => 'TMP_Q_'.Str::upper(Str::random(4)),
            'level_name_ar' => 'مؤهل تعطيل مؤقت',
            'level_order' => 50,
            'min_graduation_age' => 18,
            'is_active' => true,
        ]);
        $this->deleteJson(route('master_data.quallevels.destroy', $qualLevel->qualification_level_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('qualification_levels', ['qualification_level_id' => $qualLevel->qualification_level_id, 'is_active' => false]);

        $empStatus = EmploymentStatus::create([
            'status_code' => 'TMP_ST_'.Str::upper(Str::random(4)),
            'status_name_ar' => 'حالة تعطيل مؤقتة',
            'is_active_status' => false,
            'is_active' => true,
        ]);
        $this->deleteJson(route('master_data.statuses.destroy', $empStatus->employment_status_id))
            ->assertOk()
            ->assertJson(['ok' => true, 'is_active' => false]);
        $this->assertDatabaseHas('employment_statuses', ['employment_status_id' => $empStatus->employment_status_id, 'is_active' => false]);
    }
}
