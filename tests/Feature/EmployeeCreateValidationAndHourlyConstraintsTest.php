<?php

namespace Tests\Feature;

use App\Models\AppointingAuthority;
use App\Models\Employee;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\QualificationLevel;
use App\Services\WorkflowService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmployeeCreateValidationAndHourlyConstraintsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_create_view_renders_required_employee_number_default_dates_and_hourly_wrappers(): void
    {
        $this->actingAsSuperAdmin();
        $today = now()->toDateString();

        $response = $this->get(route('employees.create'))->assertOk();

        $response->assertDontSee('يُولّد تلقائياً', false);
        $response->assertSee('أدخل الرقم الوظيفي الرسمي', false);
        $response->assertSee('id="employment-record-fields-wrap"', false);
        $response->assertSee('id="hourly-no-employment-record-notice"', false);
        $response->assertSee('name="first_appointment_date" min="1950-01-01" value="'.$today.'"', false);
        $response->assertSee('name="unit_start_date" min="1950-01-01" value="'.$today.'"', false);
        $response->assertSee('name="start_date" min="1950-01-01" value="'.$today.'"', false);
        $response->assertSee('name="academic_appointment_date" min="1950-01-01" value="'.$today.'"', false);
        $response->assertSee('name="admin_appointment_date" min="1950-01-01" value="'.$today.'"', false);
        $response->assertSee('name="first_contract_date" min="1950-01-01" value="'.$today.'"', false);
        $response->assertSee('name="contract_start_date" min="1950-01-01" value="'.$today.'"', false);
    }

    public function test_hourly_contractor_create_forbids_employee_number_and_employment_record_fields(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $activeStatus = EmploymentStatus::where('status_code', 'ACTIVE')->firstOrFail();
        $jobTitle = JobTitle::firstOrFail();
        $jobPosition = JobPosition::firstOrFail();
        $authority = AppointingAuthority::firstOrFail();

        $badPayload = [
            'full_name_ar' => 'م. متعاقد مرفوض '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'hourly',
            'employee_number' => 'H-BAD-101',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'employment_status_id' => $activeStatus->employment_status_id,
            'job_title_id' => $jobTitle->job_title_id,
            'job_position_id' => $jobPosition->job_position_id,
            'start_date' => now()->toDateString(),
            'contract_start_date' => now()->toDateString(),
            'contract_end_date' => now()->addMonths(6)->toDateString(),
            'job_classification' => 'academic',
        ];

        $this->postJson(route('employees.store'), $badPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'employee_number',
                'employment_status_id',
                'job_title_id',
                'job_position_id',
                'start_date',
            ]);

        $validHourlyPayload = [
            'full_name_ar' => 'د. متعاقد سليم '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'hourly',
            'date_of_birth' => now()->subYears(26)->toDateString(),
            'first_appointment_date' => now()->subYear()->toDateString(),
            'appointing_authority_id' => $authority->appointing_authority_id,
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'unit_start_date' => now()->toDateString(),
            'first_contract_date' => now()->toDateString(),
            'job_classification' => 'academic',
            'contract_start_date' => now()->toDateString(),
            'contract_end_date' => now()->addMonths(6)->toDateString(),
            'weekly_hours' => 10,
        ];

        $this->post(route('employees.store'), $validHourlyPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $hourlyEmployee = Employee::where('full_name_ar', $validHourlyPayload['full_name_ar'])->firstOrFail();
        $this->assertNull($hourlyEmployee->employee_number);
        $this->assertTrue($hourlyEmployee->isHourly());
        $this->assertSame(0, EmploymentRecord::where('employee_id', $hourlyEmployee->employee_id)->count());
        $this->assertSame($authority->appointing_authority_id, (int) $hourlyEmployee->appointing_authority_id);
        $this->assertSame($validHourlyPayload['first_appointment_date'], $hourlyEmployee->first_appointment_date?->toDateString());

        $showResponse = $this->get(route('employees.show', $hourlyEmployee->employee_id))->assertOk();
        $showResponse->assertDontSee('+ حركة وظيفية', false);
    }

    public function test_hourly_contractor_rejects_employment_records_across_endpoints_workflow_and_postgres_trigger(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $hourly = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'hourly');
        $activeStatus = EmploymentStatus::where('status_code', 'ACTIVE')->firstOrFail();

        $this->postJson(route('employees.assignments.store', $hourly->employee_id), [
            'employment_status_id' => $activeStatus->employment_status_id,
            'start_date' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors(['employment_status_id']);

        $wfErrors = WorkflowService::validateChangeRequestPayload(
            $hourly,
            'employment_records',
            null,
            [
                'employment_status_id' => $activeStatus->employment_status_id,
                'start_date' => now()->toDateString(),
                'is_primary' => true,
            ],
            'employment_data'
        );
        $this->assertNotEmpty($wfErrors);

        $this->expectException(QueryException::class);
        DB::table('employment_records')->insert([
            'employment_record_id' => (string) Str::uuid(),
            'employee_id' => $hourly->employee_id,
            'employment_status_id' => $activeStatus->employment_status_id,
            'start_date' => now()->toDateString(),
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_permanent_staff_require_unique_manual_employee_number_and_forbid_duplicate_case_insensitive(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $this->postJson(route('employees.store'), [
            'full_name_ar' => 'د. بدون رقم وظيفي '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => '   ',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['employee_number']);

        $manualCode = 'MAN-'.Str::upper(Str::random(6));
        $firstName = 'د. برقم يدوي أول '.Str::upper(Str::random(4));
        $this->post(route('employees.store'), [
            'full_name_ar' => $firstName,
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => $manualCode,
            'date_of_birth' => now()->subYears(25)->toDateString(),
            'first_appointment_date' => now()->toDateString(),
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $firstEmployee = Employee::where('full_name_ar', $firstName)->firstOrFail();
        $this->assertSame($manualCode, $firstEmployee->employee_number);

        $this->postJson(route('employees.store'), [
            'full_name_ar' => 'د. برقم مكرر '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => '  '.strtolower($manualCode).'  ',
            'date_of_birth' => now()->subYears(26)->toDateString(),
            'first_appointment_date' => now()->toDateString(),
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['employee_number']);

        $this->putJson(route('employees.update.basic', $firstEmployee->employee_id), [
            'full_name_ar' => $firstEmployee->full_name_ar,
            'gender' => 'male',
            'employee_number' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['employee_number']);
    }

    public function test_age_and_malformed_date_rules_enforce_academic_20_admin_18_and_allow_future_appointment_dates(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $bachelor = QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail();

        // 1. أكاديمي عمره الحالي 19 عاماً -> يُرفض (الحد الأدنى 20)
        $this->postJson(route('employees.store'), [
            'full_name_ar' => 'د. عمر أقل من 20 '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => 'AGE-20-'.Str::upper(Str::random(5)),
            'date_of_birth' => now()->subYears(19)->toDateString(),
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['date_of_birth']);

        // 2. إداري عمره 19 عاماً عند التعيين -> مقبول (الحد الأدنى 18)
        $admin19Name = 'م. إداري 19 سنة '.Str::upper(Str::random(4));
        $this->post(route('employees.store'), [
            'full_name_ar' => $admin19Name,
            'gender' => 'male',
            'staff_type' => 'administrative',
            'employee_number' => 'ADM-19-'.Str::upper(Str::random(5)),
            'date_of_birth' => now()->subYears(19)->toDateString(),
            'first_appointment_date' => now()->subMonths(2)->toDateString(),
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull(Employee::where('full_name_ar', $admin19Name)->first());

        // 3. إداري عمره 17 عاماً -> يُرفض (أقل من 18)
        $this->postJson(route('employees.store'), [
            'full_name_ar' => 'م. إداري قاصر '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'administrative',
            'employee_number' => 'ADM-17-'.Str::upper(Str::random(5)),
            'date_of_birth' => now()->subYears(17)->toDateString(),
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['date_of_birth']);

        // 4. تواريخ غير مكتملة أو قبل 1925/1950 -> تُرفض بـ 422
        $this->postJson(route('employees.store'), [
            'full_name_ar' => 'د. تاريخ خاطئ '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => 'BAD-DT-'.Str::upper(Str::random(5)),
            'date_of_birth' => '0025-05-05',
            'first_appointment_date' => '2026-02',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['date_of_birth', 'first_appointment_date']);

        // 5. تاريخ التعيين الأول أو التخرج بعد اليوم (غير محظور مستقبلاً بناءً على طلب المستخدم)
        $futureDate = now()->addMonth()->toDateString();
        $futureName = 'د. تاريخ مستقبلي مسموح '.Str::upper(Str::random(4));
        $this->post(route('employees.store'), [
            'full_name_ar' => $futureName,
            'gender' => 'male',
            'staff_type' => 'academic',
            'employee_number' => 'FUT-OK-'.Str::upper(Str::random(5)),
            'date_of_birth' => now()->subYears(30)->toDateString(),
            'first_appointment_date' => $futureDate,
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'qualifications' => [
                [
                    'qualification_level_id' => $bachelor->qualification_level_id,
                    'graduation_date' => $futureDate,
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull(Employee::where('full_name_ar', $futureName)->first());
    }
}
