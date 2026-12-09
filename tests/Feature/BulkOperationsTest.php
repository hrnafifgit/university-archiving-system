<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class BulkOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_bulk_transfer_is_removed_individual_transfer_requires_super_admin_approval_and_bulk_status_is_super_admin_only(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));

        $empA1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'كادر أول '.$suffix]);
        $empA2 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'كادر ثان '.$suffix]);

        $this->assertFalse(Route::has('employees.bulk_transfer'));
        $this->assertFalse(Route::has('employees.bulk_export'));

        // 1. النقل الفردي من غير مدير النظام يمر عبر مسار الاعتماد ولا يطبق مباشرة
        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        $this->post(route('employees.units.store', $empA1->employee_id), [
            'organizational_unit_id' => $org['facultyA']->organizational_unit_id,
            'start_date' => now()->toDateString(),
            'is_primary_unit' => '1',
        ])->assertRedirect(route('employees.show', $empA1->employee_id))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('employee_organizational_units', [
            'employee_id' => $empA1->employee_id,
            'organizational_unit_id' => $org['facultyA']->organizational_unit_id,
        ]);

        $changeRequest = ChangeRequest::where('employee_id', $empA1->employee_id)
            ->where('target_table', 'employee_organizational_units')
            ->latest('submitted_at')
            ->firstOrFail();

        // 2. منع الأرشفة الجماعية والفردية المباشرة لغير مدير النظام
        $univAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $this->actingAsAppUser($univAdmin);

        $this->post(route('employees.bulk_status'), [
            'employee_ids' => [$empA1->employee_id, $empA2->employee_id],
            'action' => 'archive',
        ])->assertStatus(403);

        $this->delete(route('employees.destroy', $empA1->employee_id))->assertStatus(403);

        // تمرير مرحلة الجامعة إذا كانت مطلوبة في السلسلة
        Cache::forget('uas_active_approver_candidate_ids_v2');
        $stage = WorkflowService::currentStage($changeRequest->fresh());
        if ($stage === 'university') {
            $this->actingAsAppUser($univAdmin);
            $this->post(route('change_requests.process', $changeRequest->request_id), [
                'action' => 'approved',
            ])->assertRedirect();
        }

        // 3. مدير النظام يعتمد طلب النقل الفردي وينفذ الأرشفة/التنشيط الجماعي
        $this->actingAsSuperAdmin();

        $this->post(route('change_requests.process', $changeRequest->request_id), [
            'action' => 'approved',
        ])->assertRedirect();

        $this->assertDatabaseHas('employee_organizational_units', [
            'employee_id' => $empA1->employee_id,
            'organizational_unit_id' => $org['facultyA']->organizational_unit_id,
            'is_primary_unit' => true,
        ]);

        $this->post(route('employees.bulk_status'), [
            'employee_ids' => [$empA1->employee_id, $empA2->employee_id],
            'action' => 'archive',
        ])->assertRedirect();

        $this->assertFalse($empA1->fresh()->is_active_record);
        $this->assertFalse($empA2->fresh()->is_active_record);

        $this->post(route('employees.bulk_status'), [
            'employee_ids' => [$empA1->employee_id],
            'action' => 'restore',
        ])->assertRedirect();

        $this->assertTrue($empA1->fresh()->is_active_record);
    }

    public function test_non_super_admin_cannot_access_matrix_search_or_edit_user_with_higher_direct_permissions(): void
    {
        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $deptUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empA);
        $elevatedPerm = AppPermission::where('permission_code', 'decisions.delete')->first();
        if ($elevatedPerm) {
            $deptUser->directPermissions()->sync([$elevatedPerm->permission_id]);
        }

        $userPerms = AppPermission::whereIn('permission_code', ['users.view', 'users.update'])->pluck('permission_id')->all();
        if (! empty($userPerms)) {
            $facultyAdmin->directPermissions()->sync($userPerms);
            AppUser::forgetAuthCache((string) $facultyAdmin->user_id);
        }

        $this->actingAsAppUser($facultyAdmin->fresh());

        $this->get(route('users.matrix_search', ['q' => 'admin']))->assertStatus(403);

        if ($elevatedPerm && ! $facultyAdmin->hasPermission('decisions.delete')) {
            $this->put(route('users.update', $deptUser->user_id), [
                'username' => $deptUser->username,
                'role_ids' => $deptUser->roles->pluck('role_id')->all(),
                'password' => 'NewPass1234',
            ])->assertStatus(403);
        }
    }

    public function test_decision_can_link_existing_employee_archive_document(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'DECISION_DOC'],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'قرار رسمي', 'applies_to' => 'decision', 'is_active' => true]
        );
        $doc = Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'مسودة قرار تعيين للربط',
        ]);

        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'APPOINTMENT'],
            ['type_name_ar' => 'تعيين', 'is_active' => true]
        );

        $num = 'LNK-'.Str::upper(Str::random(5));
        $this->post(route('decisions.store'), [
            'employee_id' => $emp->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $num,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => '1',
            'existing_document_id' => $doc->document_id,
        ])->assertRedirect(route('decisions.index'));

        $dec = EmployeeDecision::where('decision_number', $num)->firstOrFail();
        $this->assertSame($dec->decision_id, $doc->fresh()->decision_id);
        $this->assertSame($num, $doc->fresh()->auto_link_number);
    }
}
