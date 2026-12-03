<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkflowSlaAndBatchTest extends TestCase
{
    use DatabaseTransactions;

    public function test_change_request_sla_overdue_filter_print_dossier_and_batch_approval(): void
    {
        $org = $this->createOrgHierarchy();
        $empA1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['phone_number' => '777000111']);
        $empA2 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['phone_number' => '777000222']);
        $empB1 = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, ['phone_number' => '777000333']);

        $requester = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        $crOverdue = WorkflowService::submitChangeRequest(
            $requester,
            $empA1,
            'personal_data',
            ['phone_number' => '777999111'],
            'employees',
            $empA1->employee_id,
            ['phone_number' => '777000111'],
            'طلب قديم متأخر'
        );
        // محاكاة تجاوز SLA (> 48 ساعة، وأحدث من أي سجلات قديمة لتظهر في الصفحة الأولى)
        ChangeRequest::where('request_id', $crOverdue->request_id)
            ->update(['submitted_at' => now()->subHours(49)]);
        $crOverdue->refresh();

        $crFresh = WorkflowService::submitChangeRequest(
            $requester,
            $empA2,
            'personal_data',
            ['phone_number' => '777999222'],
            'employees',
            $empA2->employee_id,
            ['phone_number' => '777000222'],
            'طلب حديث'
        );

        $crB = WorkflowService::submitChangeRequest(
            $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id),
            $empB1,
            'personal_data',
            ['phone_number' => '777999333'],
            'employees',
            $empB1->employee_id,
            ['phone_number' => '777000333'],
            'طلب كلية ب'
        );

        // 1. مدير الشؤون الأكاديمية يرى المتأخرات (>48 ساعة) ويعمل فلتر ?sla=overdue + شاشة الطباعة
        $univAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $this->actingAsAppUser($univAdmin);

        $this->get(route('change_requests.index', ['sla' => 'overdue']))
            ->assertStatus(200)
            ->assertSee($crOverdue->reference_code)
            ->assertSee('777999111')
            ->assertDontSee('777999222')
            ->assertViewHas('requests', function ($reqs) use ($crOverdue, $crFresh) {
                return $reqs->contains('request_id', $crOverdue->request_id)
                    && ! $reqs->contains('request_id', $crFresh->request_id);
            });

        $this->get(route('change_requests.print', $crOverdue->request_id))
            ->assertStatus(200)
            ->assertSee($crOverdue->reference_code)
            ->assertSee('777999111');

        // 2. مسؤول الكلية B ممنوع من طباعة أو اعتماد طلب الكلية A (403)
        $facultyAdminB = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminB);
        $this->get(route('change_requests.print', $crOverdue->request_id))->assertStatus(403);

        $this->post(route('change_requests.bulk_process'), [
            'request_ids' => [$crOverdue->request_id, $crB->request_id],
            'action' => 'approved',
            'approval_level' => 'faculty',
        ])->assertStatus(403);

        // 3. مدير الشؤون الأكاديمية يوافق ويرفع الطلبات في مسارها
        $this->actingAsAppUser($univAdmin);
        $this->post(route('change_requests.bulk_process'), [
            'request_ids' => [$crOverdue->request_id, $crFresh->request_id],
            'action' => 'approved',
            'approval_level' => 'university',
            'digital_signature' => 'UnivApproverBatch',
        ])->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('in_review', $crOverdue->fresh()->status);
        $this->assertSame('in_review', $crFresh->fresh()->status);

        // 4. الاعتماد النهائي وتطبيق التعديلات الحية يقتصر حصراً على مدير النظام (system / admin)
        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.bulk_process'), [
            'request_ids' => [$crOverdue->request_id, $crFresh->request_id],
            'action' => 'approved',
            'approval_level' => 'system',
            'digital_signature' => 'SuperAdminBatchFinal',
        ])->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('applied', $crOverdue->fresh()->status);
        $this->assertSame('applied', $crFresh->fresh()->status);
        $this->assertSame('777999111', $empA1->fresh()->phone_number);
        $this->assertSame('777999222', $empA2->fresh()->phone_number);
    }
}
