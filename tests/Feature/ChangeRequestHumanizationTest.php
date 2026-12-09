<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Models\Specialization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ChangeRequestHumanizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_change_request_humanizes_reference_ids_to_readable_arabic(): void
    {
        $admin = $this->actingAsSuperAdmin();

        $emp = Employee::firstOrFail();
        $specOld = Specialization::firstOrFail();
        $specNew = Specialization::where('specialization_id', '!=', $specOld->specialization_id)->firstOrFail();

        $cr = ChangeRequest::create([
            'employee_id' => $emp->employee_id,
            'requested_by_user_id' => $admin->user_id,
            'request_type' => 'modification',
            'change_category' => 'academic',
            'request_channel' => 'manual',
            'target_table' => 'employees',
            'target_record_id' => $emp->employee_id,
            'old_values' => [
                'exact_specialization_id' => $specOld->specialization_id,
                'gender' => 'male',
            ],
            'requested_values' => [
                'exact_specialization_id' => $specNew->specialization_id,
                'gender' => 'female',
            ],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $formatted = $cr->formatted_changes;
        $this->assertCount(2, $formatted);

        $specChange = collect($formatted)->firstWhere('field', 'exact_specialization_id');
        $this->assertNotNull($specChange);
        $this->assertEquals('التخصص الدقيق', $specChange['label']);
        $this->assertEquals($specOld->specialization_name_ar, $specChange['old']);
        $this->assertEquals($specNew->specialization_name_ar, $specChange['new']);

        $genderChange = collect($formatted)->firstWhere('field', 'gender');
        $this->assertNotNull($genderChange);
        $this->assertEquals('ذكر', $genderChange['old']);
        $this->assertEquals('أنثى', $genderChange['new']);

        // Check index page renders human-readable arabic name and not raw UUID
        $resp = $this->get(route('change_requests.index'));
        $resp->assertOk();
        $resp->assertSee($specNew->specialization_name_ar);
        $resp->assertDontSee($specNew->specialization_id);

        $details = $this->getJson(route('change_requests.details', $cr->request_id));
        $details->assertOk();
        $details->assertJsonPath('ok', true);
        $details->assertJsonPath('data.reference', $cr->reference_code);
        $details->assertJsonPath('data.employee_name', $emp->full_name_ar);
    }
}
