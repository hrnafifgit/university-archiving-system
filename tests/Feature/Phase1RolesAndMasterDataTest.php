<?php

namespace Tests\Feature;

use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\JobGrade;
use App\Models\QualificationLevel;
use App\Services\ReferenceCacheService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase1RolesAndMasterDataTest extends TestCase
{
    use DatabaseTransactions;

    public function test_master_data_seeders_include_all_15_grades_and_interview_lookups_in_proper_order(): void
    {
        $grades = ReferenceCacheService::jobGrades();
        $this->assertGreaterThanOrEqual(15, $grades->count());
        $codes = $grades->pluck('grade_code')->values()->all();
        // Ensure G1, G2 ... G10 ... G15 numeric ordering (not G1, G10, G11 ... G2)
        $g2Pos = array_search('G2', $codes, true);
        $g10Pos = array_search('G10', $codes, true);
        $g15Pos = array_search('G15', $codes, true);
        $this->assertNotFalse($g2Pos);
        $this->assertNotFalse($g10Pos);
        $this->assertNotFalse($g15Pos);
        $this->assertLessThan($g10Pos, $g2Pos);
        $this->assertLessThan($g15Pos, $g10Pos);

        $g3 = JobGrade::where('grade_code', 'G3')->firstOrFail();
        $this->assertStringContainsString('المدراء العموم', (string) $g3->description);

        $levels = QualificationLevel::orderBy('level_order')->pluck('level_code')->all();
        foreach (['NONE', 'LITERATE', 'POST_PREP_DIPLOMA', 'HIGH_SCHOOL', 'POST_SEC_DIPLOMA', 'BACHELOR', 'MASTER', 'DOCTORATE'] as $expected) {
            $this->assertContains($expected, $levels);
        }
        $this->assertLessThan(
            array_search('BACHELOR', $levels, true),
            array_search('NONE', $levels, true)
        );

        foreach (['END_SCHOLARSHIP', 'SETTLEMENT', 'COMMITTEES', 'TERMINATION', 'OTHER'] as $decCode) {
            $this->assertTrue(DecisionType::where('type_code', $decCode)->exists());
        }

        foreach (['CIVIL_SERVICE_FATWA', 'FINANCE_CLEARANCE', 'HEALTH_INSURANCE', 'INTERNAL_ASSIGNMENT_DECISION', 'CONTRACTOR_CONTRACT'] as $docCode) {
            $this->assertTrue(DocumentType::where('type_code', $docCode)->exists());
        }
    }

    public function test_university_leadership_is_read_only_and_cannot_mutate_records(): void
    {
        $role = AppRole::where('role_code', 'UNIVERSITY_LEADERSHIP')->firstOrFail();
        $user = AppUser::create([
            'username' => 'pres_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'university',
            'data_domain' => 'all',
        ]);
        $user->roles()->sync([$role->role_id]);
        $this->actingAsAppUser($user);

        // يطلع على لوحة المؤشرات والتقارير
        $this->get(route('dashboard'))->assertStatus(200);
        $this->get(route('reports.index'))->assertStatus(200);

        // يُمنع من الإضافة والتعديل وإدارة المستخدمين والقرارات (تحويل مع رسالة رفض في الويب + 403 في JSON)
        $this->get(route('employees.create'))->assertRedirect(route('dashboard'))->assertSessionHas('error');
        $this->postJson(route('employees.store'), [])->assertStatus(403);
        $this->getJson(route('users.index'))->assertStatus(403);
        $this->postJson(route('decisions.store'), [])->assertStatus(403);
        $this->postJson(route('archive.store'), [])->assertStatus(403);
    }

    public function test_sectoral_data_domains_isolate_employees_documents_and_decisions(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();

        $acadEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أكاديمي قطاعي'], 'academic');
        $adminEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'إداري قطاعي'], 'administrative');
        $hourlyEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'متعاقد قطاعي'], 'hourly');

        $decType = DecisionType::where('type_code', 'SCHOLARSHIP')->firstOrFail();
        $dispatchDec = EmployeeDecision::create([
            'employee_id' => $acadEmp->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DISP-'.Str::random(5),
            'is_valid' => true,
            'created_at' => now(),
        ]);
        $adminDec = EmployeeDecision::create([
            'employee_id' => $adminEmp->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'ADM-'.Str::random(5),
            'is_valid' => true,
            'created_at' => now(),
        ]);

        EmployeeQualification::create([
            'employee_id' => $acadEmp->employee_id,
            'qualification_level_id' => QualificationLevel::where('level_code', 'BACHELOR')->value('qualification_level_id'),
            'specialization_id' => $lookups['spec']->specialization_id,
            'study_mode' => 'internal',
            'is_highest_qualification' => false,
            'verification_status' => 'verified',
        ]);

        EmployeeQualification::create([
            'employee_id' => $acadEmp->employee_id,
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'study_mode' => 'external',
            'dispatch_decision_id' => $dispatchDec->decision_id,
            'is_highest_qualification' => true,
            'verification_status' => 'verified',
        ]);

        $docType = DocumentType::where('type_code', 'PERSONAL_ID')->firstOrFail();
        Document::create([
            'employee_id' => $acadEmp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة أكاديمي',
        ]);
        Document::create([
            'employee_id' => $adminEmp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة إداري',
        ]);

        // 1. مدير عام الشؤون الأكاديمية (نطاق university + domain academic)
        $acadRole = AppRole::where('role_code', 'ACADEMIC_AFFAIRS_MANAGER')->firstOrFail();
        $acadManager = AppUser::create([
            'username' => 'acad_mgr_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'university',
            'data_domain' => 'academic',
        ]);
        $acadManager->roles()->sync([$acadRole->role_id]);

        $visibleEmpIds = Employee::visibleTo($acadManager)->whereIn('employee_id', [
            $acadEmp->employee_id, $adminEmp->employee_id, $hourlyEmp->employee_id,
        ])->pluck('employee_id')->all();
        $this->assertEquals([$acadEmp->employee_id], $visibleEmpIds);

        $visibleDocTitles = Document::visibleTo($acadManager)->whereIn('employee_id', [
            $acadEmp->employee_id, $adminEmp->employee_id,
        ])->pluck('document_title')->all();
        $this->assertEquals(['وثيقة أكاديمي'], $visibleDocTitles);

        $visibleDecIds = EmployeeDecision::visibleTo($acadManager)->whereIn('decision_id', [
            $dispatchDec->decision_id, $adminDec->decision_id,
        ])->pluck('decision_id')->all();
        $this->assertEquals([$dispatchDec->decision_id], $visibleDecIds);

        // 2. تصنيف المتعاقدين يتبع الفئة الإدارية/الأكاديمية (متعاقد إداري يظهر للإداري ولا يظهر للأكاديمي)
        $hrViewer = $this->createScopedUser('university', 'HR_MANAGER', null, null, 'administrative');
        $visibleHrIds = Employee::visibleTo($hrViewer)->whereIn('employee_id', [
            $acadEmp->employee_id, $adminEmp->employee_id, $hourlyEmp->employee_id,
        ])->pluck('employee_id')->all();
        $this->assertEqualsCanonicalizing([$adminEmp->employee_id, $hourlyEmp->employee_id], $visibleHrIds);

        // 3. نطاق البعثات (dispatched)
        $scholarManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER', null, null, 'dispatched');
        $visibleDispatchedIds = Employee::visibleTo($scholarManager)->whereIn('employee_id', [
            $acadEmp->employee_id, $adminEmp->employee_id, $hourlyEmp->employee_id,
        ])->pluck('employee_id')->all();
        $this->assertEquals([$acadEmp->employee_id], $visibleDispatchedIds);
    }
}
