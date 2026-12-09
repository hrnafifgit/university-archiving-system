<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\ChangeRequest;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\JobGrade;
use App\Models\JobTitle;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\University;
use App\Services\EmployeeImportService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Round3DbAuthorizationFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_change_request_store_and_resubmit_enforce_unit_staff_type_and_approval_status_guards(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'dual');

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        // 1. Cross-unit transfer request via change_requests.store must return 403
        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'unit_data',
            'target_table' => 'employee_organizational_units',
            'requested_values' => [
                'organizational_unit_id' => $org['deptB1']->organizational_unit_id,
            ],
        ])->assertStatus(403);

        // 2. Non-SUPER_ADMIN cannot submit approval_status mutation via modification change request
        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'personal_data',
            'target_table' => 'employees',
            'requested_values' => [
                'approval_status' => 'approved',
            ],
        ])->assertSessionHasErrors(['requested_values']);

        // 3. Staff-type-restricted user cannot submit change request for disallowed staff subtype table
        $academicOnlyAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER', null, null, 'academic');
        $this->actingAsAppUser($academicOnlyAdmin);

        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'hourly_data',
            'target_table' => 'contractor_contracts',
            'requested_values' => [
                'wage_system' => 'hourly',
                'contract_start_date' => now()->toDateString(),
            ],
        ])->assertStatus(403);
    }

    public function test_non_super_admin_cannot_create_confidential_documents(): void
    {
        Storage::fake('local');

        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'PERSONAL_ID'],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'هوية', 'applies_to' => 'employee', 'is_active' => true]
        );

        $archiveOfficer = $this->createScopedUser('university', 'ARCHIVE_OFFICER');
        $this->actingAsAppUser($archiveOfficer);

        $this->post(route('archive.store'), [
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة سرية غير مصرح بها',
            'document_file' => $this->fakePdf('secret1.pdf'),
            'is_confidential' => '1',
        ])->assertStatus(403);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        $this->post(route('employees.documents.store', $empA->employee_id), [
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة سرية من ملف الموظف',
            'document_file' => $this->fakePdf('secret2.pdf'),
            'is_confidential' => '1',
        ])->assertStatus(403);

        $this->assertSame(0, Document::where('employee_id', $empA->employee_id)->where('is_confidential', true)->count());
    }

    public function test_qualifications_and_excel_import_do_not_bypass_master_data_create_and_decision_ownership(): void
    {
        Storage::fake('local');

        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id);
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();

        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'DISPATCH'],
            ['type_name_ar' => 'ابتعاث', 'is_active' => true]
        );
        $decB = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DISP-B-'.Str::upper(Str::random(5)),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
        ]);
        $decB->employees()->attach($empB->employee_id, ['is_primary' => true]);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        // 1. Cannot create new university row without master_data.create
        $newUnivName = 'جامعة غير مصرح بها '.Str::upper(Str::random(5));
        $this->post(route('employees.qualifications.store', $empA->employee_id), [
            'qualification_level_id' => $bachelor->qualification_level_id,
            'degree_title' => 'بكالوريوس حاسوب',
            'university_name' => $newUnivName,
        ])->assertSessionHasErrors(['university_name']);
        $this->assertFalse(University::where('university_name_ar', $newUnivName)->exists());

        // 2. Cannot link dispatch_decision_id belonging to another employee
        $this->post(route('employees.qualifications.store', $empA->employee_id), [
            'qualification_level_id' => $bachelor->qualification_level_id,
            'degree_title' => 'بكالوريوس حاسوب',
            'dispatch_decision_id' => $decB->decision_id,
        ])->assertSessionHasErrors(['dispatch_decision_id']);

        // 3. Non-SUPER_ADMIN cannot force verification_status = verified in workflow payload
        $this->post(route('employees.qualifications.store', $empA->employee_id), [
            'qualification_level_id' => $bachelor->qualification_level_id,
            'degree_title' => 'بكالوريوس حاسوب معتمد مزور',
            'verification_status' => 'verified',
        ])->assertRedirect();

        $cr = ChangeRequest::where('employee_id', $empA->employee_id)
            ->where('target_table', 'employee_qualifications')
            ->latest('submitted_at')
            ->firstOrFail();
        $this->assertSame('pending', $cr->requested_values['verification_status'] ?? null);

        // 4. Excel import by user without master_data.create must not insert new master rows
        $xlsxService = app(XlsxSpreadsheetService::class);
        $suffix = Str::upper(Str::random(5));
        $newSpec = 'تخصص استيراد غير مصرح '.$suffix;
        $newTitle = 'مسمى استيراد غير مصرح '.$suffix;
        $newGrade = 'درجة استيراد غير مصرح '.$suffix;

        $importPath = $xlsxService->generateXlsx(
            ['الرقم الوظيفي', 'الاسم الكامل', 'الرقم الوطني', 'الجنس', 'تصنيف الكادر', 'الكلية / الجهة', 'القسم / الإدارة', 'المسمى الوظيفي', 'الدرجة الوظيفية', 'التخصص الدقيق'],
            [[
                'NO-MD-'.$suffix,
                'أ. مستورد بدون صلاحية مراجع '.$suffix,
                'NAT-NOMD-'.$suffix,
                'ذكر',
                'إداري',
                $org['facultyA']->unit_name_ar,
                $org['deptA1']->unit_name_ar,
                $newTitle,
                $newGrade,
                $newSpec,
            ]],
            'NoMasterDataImport'
        );

        $preview = app(EmployeeImportService::class)->analyze($importPath, 'xlsx', $facultyAdminA, 'skip_existing');
        @unlink($importPath);

        $result = app(EmployeeImportService::class)->commit($preview['token'], $facultyAdminA);
        $this->assertSame(1, $result['created']);
        $this->assertFalse(Specialization::where('specialization_name_ar', $newSpec)->exists());
        $this->assertFalse(JobTitle::where('title_name_ar', $newTitle)->exists());
        $this->assertFalse(JobGrade::where('grade_name_ar', $newGrade)->exists());
    }

    public function test_decisions_and_employee_onboarding_enforce_archive_and_decision_permissions(): void
    {
        Storage::fake('local');

        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'PERSONAL_ID'],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'هوية', 'applies_to' => 'employee', 'is_active' => true]
        );
        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'APPOINTMENT'],
            ['type_name_ar' => 'تعيين', 'is_active' => true]
        );

        $secretDoc = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة سرية أ',
            'is_confidential' => true,
        ]);

        // 1. LEGAL_AFFAIRS has decisions.create without archive.create -> cannot upload decision_file
        $legalUser = $this->createScopedUser('university', 'LEGAL_AFFAIRS');
        $this->actingAsAppUser($legalUser);

        $this->post(route('decisions.store'), [
            'employee_id' => $empA->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-NOARC-'.Str::upper(Str::random(4)),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'decision_file' => $this->fakePdf('dec_no_arc.pdf'),
        ])->assertStatus(403);

        // 2. FACULTY_ADMIN cannot link a confidential existing_document_id to a decision
        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        $this->post(route('decisions.store'), [
            'employee_id' => $empA->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-CONF-'.Str::upper(Str::random(4)),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'existing_document_id' => $secretDoc->document_id,
        ])->assertStatus(403);

        // 3. User with employees.create only cannot create decision or archive documents via employees.store
        $empOnlyUser = $this->createScopedUser('university', 'UNIVERSITY_LEADERSHIP', null, null, 'all', [
            'employees.view',
            'employees.create',
        ]);
        $this->actingAsAppUser($empOnlyUser);

        $this->post(route('employees.store'), [
            'full_name_ar' => 'موظف بقرار غير مصرح',
            'gender' => 'male',
            'staff_type' => 'administrative',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'decision_number' => 'DEC-EMP-BLOCK',
        ])->assertSessionHasErrors(['decision_number']);

        $this->post(route('employees.store'), [
            'full_name_ar' => 'موظف بوثيقة غير مصرحة',
            'gender' => 'male',
            'staff_type' => 'administrative',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'document_file' => $this->fakePdf('emp_no_arc.pdf'),
        ])->assertSessionHasErrors(['document_file']);
    }

    public function test_maintenance_and_master_data_mutations_are_restricted_to_super_admin(): void
    {
        $nonSuperWithAuditAndMasterWrite = $this->createScopedUser('university', 'ARCHIVE_OFFICER', null, null, 'all', [
            'audit_logs.view',
            'audit_logs.create',
            'audit_logs.delete',
            'master_data.view',
            'master_data.create',
        ]);
        $this->actingAsAppUser($nonSuperWithAuditAndMasterWrite);

        $this->postJson(route('maintenance.system.run'), ['task' => 'clear_cache'])->assertStatus(403);
        $this->postJson(route('maintenance.system.flush_failed'))->assertStatus(403);
        $this->postJson(route('maintenance.backups.store'))->assertStatus(403);

        $this->postJson(route('master_data.units.store'), [
            'unit_name_ar' => 'وحدة غير مصرح بها',
            'unit_type' => 'faculty',
        ])->assertStatus(403);

        $this->postJson(route('quick.add.rank'), [
            'rank_name_ar' => 'رتبة غير مصرح بها',
        ])->assertStatus(403);

        // Super admin strips master_data.create from university-scoped user on directPermissions update
        $this->actingAsSuperAdmin();
        $masterCreate = AppPermission::where('permission_code', 'master_data.create')->firstOrFail();
        $masterView = AppPermission::where('permission_code', 'master_data.view')->firstOrFail();
        $targetUniv = $this->createScopedUser('university', 'ARCHIVE_OFFICER');

        $this->post(route('users.direct_permissions.update', $targetUniv->user_id), [
            'permissions' => [$masterView->permission_id, $masterCreate->permission_id],
        ])->assertRedirect();

        $freshDirect = $targetUniv->fresh('directPermissions')->directPermissions;
        $this->assertTrue($freshDirect->contains('permission_id', $masterView->permission_id));
        $this->assertFalse($freshDirect->contains('permission_id', $masterCreate->permission_id));
    }
}
