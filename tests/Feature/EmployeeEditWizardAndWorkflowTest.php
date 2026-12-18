<?php

namespace Tests\Feature;

use App\Models\AppointingAuthority;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmployeeEditWizardAndWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_edit_page_opens_five_tab_wizard_prepopulated_and_directory_links_to_it(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. أستاذ للتعديل الشامل '.Str::upper(Str::random(4)),
            'date_of_birth' => now()->subYears(32)->toDateString(),
            'address' => 'عنوان قديم قبل التعديل',
        ], 'academic');

        $indexResp = $this->get(route('employees.index', ['search' => $emp->full_name_ar]))->assertOk();
        $indexResp->assertSee('data-edit-url="'.route('employees.edit', $emp->employee_id).'"', false);

        $showResp = $this->get(route('employees.show', $emp->employee_id))->assertOk();
        $showResp->assertSee('href="'.route('employees.edit', $emp->employee_id).'"', false);

        $editResp = $this->get(route('employees.edit', $emp->employee_id))->assertOk();
        $editResp->assertSee('action="'.route('employees.update', $emp->employee_id).'"', false);
        $editResp->assertSee('name="_method" value="PUT"', false);
        $editResp->assertSee('data-is-edit="1"', false);
        $editResp->assertSee('id="create-step-tabs"', false);
        $editResp->assertSee('form="main-staff-form"', false);
        $editResp->assertDontSee('lg:overflow-y-auto [scrollbar-gutter:stable]', false);
        $editResp->assertSee($emp->full_name_ar, false);
        $editResp->assertSee($emp->employee_number, false);
        $editResp->assertSee('عنوان قديم قبل التعديل', false);
        $editResp->assertSee('data-step-pane="personal"', false);
        $editResp->assertSee('data-step-pane="employment"', false);
        $editResp->assertSee('data-step-pane="specialty"', false);
        $editResp->assertSee('data-step-pane="qualifications"', false);
        $editResp->assertSee('data-step-pane="documents"', false);
    }

    public function test_super_admin_update_wizard_saves_changes_directly_and_enforces_validation_rules(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $status = EmploymentStatus::where('is_active_status', true)->firstOrFail();
        $authority = AppointingAuthority::firstOrFail();
        $spec = Specialization::firstOrFail();
        $qual = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. تعديل مباشر '.Str::upper(Str::random(4)),
            'date_of_birth' => now()->subYears(35)->toDateString(),
        ], 'academic');

        // Reject academic under 20 via edit endpoint too
        $this->putJson(route('employees.update', $emp->employee_id), [
            'full_name_ar' => $emp->full_name_ar,
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => $emp->employee_number,
            'date_of_birth' => now()->subYears(19)->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors(['date_of_birth']);

        // Valid full-wizard update by SuperAdmin persists directly across tabs
        $newName = 'د. اسم محدث بالكامل '.Str::upper(Str::random(4));
        $this->put(route('employees.update', $emp->employee_id), [
            'full_name_ar' => $newName,
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => $emp->employee_number,
            'date_of_birth' => now()->subYears(35)->toDateString(),
            'place_of_birth' => 'تعز',
            'address' => 'عنوان محدث بالكامل',
            'first_appointment_date' => now()->subYears(5)->toDateString(),
            'appointing_authority_id' => $authority->appointing_authority_id,
            'exact_specialization_id' => $spec->specialization_id,
            'appointment_qual_level_id' => $qual->qualification_level_id,
            'organizational_unit_id' => $org['deptA2']->organizational_unit_id,
            'unit_start_date' => now()->toDateString(),
            'employment_status_id' => $status->employment_status_id,
            'start_date' => now()->subYears(5)->toDateString(),
            'academic_appointment_date' => now()->subYears(4)->toDateString(),
        ])->assertRedirect(route('employees.show', $emp->employee_id))
            ->assertSessionHasNoErrors();

        $fresh = $emp->fresh();
        $this->assertSame($newName, $fresh->full_name_ar);
        $this->assertSame('تعز', $fresh->place_of_birth);
        $this->assertSame('عنوان محدث بالكامل', $fresh->address);
        $this->assertSame($org['deptA2']->organizational_unit_id, $fresh->current_unit?->organizational_unit_id);

        // Hourly contractor edit still forbids employee_number and employment_records
        $hourly = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'date_of_birth' => now()->subYears(28)->toDateString(),
        ], 'hourly');

        $this->putJson(route('employees.update', $hourly->employee_id), [
            'full_name_ar' => $hourly->full_name_ar,
            'gender' => 'male',
            'staff_type' => 'hourly',
            'employee_number' => 'BAD-H-99',
            'employment_status_id' => $status->employment_status_id,
            'contract_start_date' => now()->toDateString(),
            'contract_end_date' => now()->addMonths(3)->toDateString(),
            'job_classification' => 'academic',
        ])->assertStatus(422)->assertJsonValidationErrors(['employee_number', 'employment_status_id']);
        $this->assertSame(0, EmploymentRecord::where('employee_id', $hourly->employee_id)->count());
    }

    public function test_non_super_admin_update_queues_workflow_change_requests_without_direct_mutation(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['employees.view', 'employees.update']
        );

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. تعديل عبر الاعتماد '.Str::upper(Str::random(4)),
            'date_of_birth' => now()->subYears(34)->toDateString(),
            'place_of_birth' => 'إب',
        ], 'academic');
        $originalName = $emp->full_name_ar;

        $this->actingAsAppUser($facultyAdmin);

        $this->put(route('employees.update', $emp->employee_id), [
            'full_name_ar' => 'د. اسم بانتظار الاعتماد',
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => $emp->employee_number,
            'date_of_birth' => now()->subYears(34)->toDateString(),
            'place_of_birth' => 'عدن',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect(route('employees.show', $emp->employee_id))
            ->assertSessionHas('success');

        // Official employee row stays unchanged until approval
        $this->assertSame($originalName, $emp->fresh()->full_name_ar);
        $this->assertSame('إب', $emp->fresh()->place_of_birth);

        // ChangeRequest was queued
        $this->assertDatabaseHas('change_requests', [
            'employee_id' => $emp->employee_id,
            'requested_by_user_id' => $facultyAdmin->user_id,
            'target_table' => 'employees',
            'status' => 'pending',
        ]);

        // Cross-unit target edit is forbidden
        $outsideEmp = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');
        $this->get(route('employees.edit', $outsideEmp->employee_id))->assertStatus(403);
        $this->put(route('employees.update', $outsideEmp->employee_id), [
            'full_name_ar' => 'تجاوز',
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => $outsideEmp->employee_number,
        ])->assertStatus(403);
    }
}
