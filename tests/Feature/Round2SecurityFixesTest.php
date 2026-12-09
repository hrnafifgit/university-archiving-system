<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppUser;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\University;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class Round2SecurityFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_scoped_faculty_admin_cannot_delete_empty_members_decision_and_decisions_report_works(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف قرار أ',
        ]);

        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'APPOINTMENT'],
            ['type_name_ar' => 'تعيين', 'is_active' => true]
        );

        $emptyDecision = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-EMPTY-'.Str::upper(Str::random(5)),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
        ]);

        $attachedDecision = EmployeeDecision::create([
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-ATT-'.Str::upper(Str::random(5)),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => true,
        ]);
        $attachedDecision->employees()->attach($empA->employee_id, ['is_primary' => true]);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $permIds = AppPermission::whereIn('permission_code', [
            'decisions.view',
            'decisions.delete',
            'decisions.export',
            'reports.view',
        ])->pluck('permission_id')->all();
        $facultyAdminA->directPermissions()->syncWithoutDetaching($permIds);
        AppUser::forgetAuthCache((string) $facultyAdminA->user_id);

        $this->actingAsAppUser($facultyAdminA->fresh());

        $this->delete(route('decisions.destroy', $emptyDecision->decision_id))
            ->assertStatus(403);

        $this->assertTrue(EmployeeDecision::whereKey($emptyDecision->decision_id)->exists());

        $this->get(route('reports.decisions'))
            ->assertStatus(200)
            ->assertSee($attachedDecision->decision_number)
            ->assertSee('موظف قرار أ');
    }

    public function test_direct_permissions_strips_master_data_permissions_for_scoped_users(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();

        $facultyUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $masterDataPerm = AppPermission::where('permission_code', 'master_data.view')->firstOrFail();
        $employeesViewPerm = AppPermission::where('permission_code', 'employees.view')->firstOrFail();

        $this->post(route('users.direct_permissions.update', $facultyUser->user_id), [
            'permissions' => [
                $masterDataPerm->permission_id,
                $employeesViewPerm->permission_id,
            ],
        ])->assertRedirect();

        $freshDirectPerms = $facultyUser->fresh('directPermissions')->directPermissions;
        $this->assertFalse($freshDirectPerms->contains('permission_id', $masterDataPerm->permission_id));
        $this->assertTrue($freshDirectPerms->contains('permission_id', $employeesViewPerm->permission_id));
    }

    public function test_master_data_tree_nodes_scopes_employees_and_handles_invalid_ids_and_decision_types(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف أكاديمي '.$suffix,
            'approval_status' => 'approved',
        ], 'academic');
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => 'موظف إداري '.$suffix,
            'approval_status' => 'approved',
        ], 'administrative');

        $country = Country::create([
            'country_code' => 'T'.Str::upper(Str::random(2)),
            'country_name_ar' => 'دولة اختبار '.$suffix,
            'is_active' => true,
        ]);
        $university = University::create([
            'country_id' => $country->country_id,
            'university_name_ar' => 'جامعة اختبار '.$suffix,
            'is_active' => true,
        ]);
        $spec = Specialization::create([
            'specialization_name_ar' => 'تخصص اختبار '.$suffix,
            'specialization_type' => 'general',
            'is_active' => true,
        ]);
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();

        EmployeeQualification::create([
            'employee_id' => $empA->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'specialization_id' => $spec->specialization_id,
            'university_id' => $university->university_id,
            'country_id' => $country->country_id,
            'study_mode' => 'internal',
        ]);
        EmployeeQualification::create([
            'employee_id' => $empB->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'specialization_id' => $spec->specialization_id,
            'university_id' => $university->university_id,
            'country_id' => $country->country_id,
            'study_mode' => 'internal',
        ]);

        // University-level user restricted to academic staff only: sees empA, not empB
        $academicUnivUser = $this->createScopedUser('university', 'ARCHIVE_OFFICER', null, null, 'academic', ['master_data.view']);
        $academicUnivUser->forceFill(['allowed_staff_types' => ['academic']])->save();
        AppUser::forgetAuthCache((string) $academicUnivUser->user_id);

        $this->actingAsAppUser($academicUnivUser->fresh());

        $res = $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'employees',
            'parent_id' => $bachelor->qualification_level_id,
            'university_id' => $university->university_id,
        ]))->assertOk();

        $itemIds = collect($res->json('items'))->pluck('id')->all();
        $this->assertContains($empA->employee_id, $itemIds);
        $this->assertNotContains($empB->employee_id, $itemIds);

        // Invalid UUID must not cause SQL 22P02 500 error
        $this->getJson(route('master_data.tree.nodes', [
            'tab' => 'countries',
            'level' => 'employees',
            'parent_id' => $bachelor->qualification_level_id,
            'university_id' => 'not-a-valid-uuid',
        ]))->assertOk()->assertJsonCount(0, 'items');

        // decision_types statistics must work after employee_decisions normalization
        $this->actingAsSuperAdmin();
        $this->get(route('master_data.index', ['tab' => 'decision_types']))
            ->assertOk();
    }

    public function test_archive_store_direct_rejects_non_uuid_employee_id_and_confidentiality_restricted_to_super_admin(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف أرشيف أ',
        ]);

        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'PERSONAL_ID'],
            [
                'document_type_id' => Str::uuid()->toString(),
                'type_name_ar' => 'هوية',
                'applies_to' => 'employee',
                'is_required_by_default' => true,
                'is_active' => true,
            ]
        );

        $publicDoc = Document::create([
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة عامة للاختبار',
            'is_confidential' => false,
        ]);

        $archiveOfficer = $this->createScopedUser('university', 'ARCHIVE_OFFICER');
        $this->actingAsAppUser($archiveOfficer);

        // 1. Non-UUID employee_id paired with valid UUID qualification_id must return validation error (302), not 500
        $this->post(route('archive.store'), [
            'employee_id' => 'invalid-non-uuid',
            'qualification_id' => Str::uuid()->toString(),
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة غير صالحة',
            'file' => UploadedFile::fake()->create('test.pdf', 50, 'application/pdf'),
        ])
            ->assertStatus(302)
            ->assertSessionHasErrors(['employee_id']);

        // 2. Non-SUPER_ADMIN cannot mark a document as confidential via updateMetadata
        $this->putJson(route('archive.update_metadata', $publicDoc->document_id), [
            'document_title' => 'محاولة تغيير السرية',
            'document_type_id' => $docType->document_type_id,
            'is_confidential' => true,
        ])->assertStatus(403);

        $this->assertFalse((bool) $publicDoc->fresh()->is_confidential);
    }
}
