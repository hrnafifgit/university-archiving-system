<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\ChangeRequest;
use App\Models\Document;
use Database\Seeders\SystemAuthSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkflowAutoRoutingAndFormsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SystemAuthSeeder::class);
    }

    public function test_auto_routing_routes_documents_to_archive_promotes_on_final_approval_and_cleans_on_reject(): void
    {
        Storage::fake('local');

        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'approval_status' => 'approved',
        ], 'academic');
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp, 'all', ['change_requests.create', 'change_requests.view']);

        $archiveOfficer = $this->createScopedUser('university', 'ARCHIVE_OFFICER', $org['root']->organizational_unit_id);
        $hrManager = $this->createScopedUser('university', 'HR_MANAGER', $org['root']->organizational_unit_id, null, 'all');
        Cache::forget('uas_active_approver_candidate_ids_v3');
        request()->attributes->remove('_uas_active_approvers');

        $this->actingAsAppUser($selfUser);
        $pdf = UploadedFile::fake()->createWithContent('cert.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");

        $storeResp = $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'target_table' => 'documents',
            'change_category' => 'document_upload',
            'requested_values' => [
                'document_type_id' => $lookups['docType']->document_type_id,
                'document_title' => 'شهادة خبرة مؤرشفة عبر الطلب',
                'document_date' => '2026-01-10',
            ],
            'document_file' => $pdf,
            'notes' => 'طلب أرشفة وثيقة جديدة',
        ]);
        $storeResp->assertRedirect()->assertSessionHas('success');

        $cr = ChangeRequest::where('employee_id', $emp->employee_id)
            ->where('target_table', 'documents')
            ->latest('submitted_at')
            ->firstOrFail();

        $this->assertSame('archive', $cr->competent_authority);
        $this->assertSame('document_attachment', $cr->request_type);
        $stagedKey = $cr->requested_values['_staged_file']['storage_key'] ?? '';
        $this->assertStringStartsWith('pending_workflow_docs/', $stagedKey);
        Storage::disk('local')->assertExists($stagedKey);

        // HR Manager must NOT be allowed to approve archive requests.
        $this->actingAsAppUser($hrManager);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
        ])->assertRedirect()->assertSessionHas('error');

        // Archive Officer can preview both concise details metadata and the staged PDF attachment before approving.
        $this->actingAsAppUser($archiveOfficer);
        $crDetailsResp = $this->getJson(route('change_requests.details', $cr->request_id))->assertOk();
        $this->assertTrue((bool) $crDetailsResp->json('data.attachment.available'));
        $this->assertNotEmpty($crDetailsResp->json('data.requester_info.role'));

        $attResp = $this->get(route('change_requests.attachment', $cr->request_id));
        $attResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $attResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-1.4', $attResp->getContent());

        // Archive Officer CAN view & approve the archive request.
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'notes' => 'تم تدقيق المرفق من مسؤول الأرشيف',
        ])->assertRedirect()->assertSessionHas('success');

        // Super Admin final approval promotes staged encrypted file into permanent archive.
        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'notes' => 'اعتماد نهائي للأرشفة',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('applied', $cr->fresh()->status);
        $doc = Document::where('employee_id', $emp->employee_id)
            ->where('document_title', 'شهادة خبرة مؤرشفة عبر الطلب')
            ->with('currentVersion')
            ->first();
        $this->assertNotNull($doc);
        $this->assertNotNull($doc->currentVersion);
        Storage::disk('local')->assertMissing($stagedKey);
        Storage::disk('local')->assertExists($doc->currentVersion->storage_key);

        // Rejection of a staged document cleans up the temporary file on disk.
        $this->actingAsAppUser($selfUser);
        $pdfTwo = UploadedFile::fake()->createWithContent('reject.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'target_table' => 'documents',
            'change_category' => 'document_upload',
            'requested_values' => [
                'document_type_id' => $lookups['docType']->document_type_id,
                'document_title' => 'مرفق مرفوض',
                'document_date' => '2026-01-12',
            ],
            'document_file' => $pdfTwo,
            'notes' => 'تجربة رفض وتنظيف الملف',
        ])->assertRedirect()->assertSessionHas('success');

        $crRej = ChangeRequest::where('employee_id', $emp->employee_id)
            ->where('request_id', '!=', $cr->request_id)
            ->latest('submitted_at')
            ->firstOrFail();
        $stagedKeyRej = $crRej->requested_values['_staged_file']['storage_key'] ?? '';
        Storage::disk('local')->assertExists($stagedKeyRej);

        $this->actingAsAppUser($archiveOfficer);
        $this->post(route('change_requests.process', $crRej->request_id), [
            'action' => 'rejected',
            'notes' => 'مستند غير واضح',
        ])->assertRedirect()->assertSessionHas('success');

        Storage::disk('local')->assertMissing($stagedKeyRej);
    }

    public function test_custom_dynamic_university_academic_approver_and_route_preview_and_resubmit_schema(): void
    {
        $org = $this->createOrgHierarchy();
        $permIds = AppPermission::whereIn('permission_code', ['change_requests.view', 'change_requests.approve', 'employees.view'])
            ->pluck('permission_id')
            ->all();

        $customAcadRole = AppRole::create([
            'role_code' => 'CUSTOM_ACAD_DEAN_'.Str::upper(Str::random(4)),
            'role_name' => 'مفوض الشؤون الأكاديمية المخصص',
            'default_scope_level' => 'university',
            'default_scope_unit_id' => $org['root']->organizational_unit_id,
            'allowed_staff_types' => ['academic'],
        ]);
        $customAcadRole->permissions()->sync($permIds);

        $customUnivApprover = $this->createScopedUser('university', $customAcadRole->role_code, $org['root']->organizational_unit_id, null, 'academic');
        $customUnivApprover->update(['allowed_staff_types' => ['academic']]);

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'approval_status' => 'approved',
        ], 'academic');
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp, 'all', ['change_requests.create', 'change_requests.view', 'employees.view']);

        Cache::forget('uas_active_approver_candidate_ids_v3');
        request()->attributes->remove('_uas_active_approvers');

        $this->actingAsAppUser($selfUser);

        // Route preview automatically selects academic_affairs and lists the custom approver + super admin.
        $previewResp = $this->getJson(route('change_requests.preview_route', [
            'employee_id' => $emp->employee_id,
            'target_table' => 'employees',
        ]));
        $previewResp->assertOk();
        $this->assertSame('academic_affairs', $previewResp->json('data.competent_authority'));
        $stages = collect($previewResp->json('data.stages'));
        $this->assertTrue($stages->contains('level', 'university'));
        $this->assertTrue($stages->contains('level', 'system'));

        // Employee Show modal does not render manual competent_authority dropdown.
        $showHtml = $this->get(route('employees.show', $emp->employee_id))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="cr-auto-route-preview"', $showHtml);
        $this->assertStringNotContainsString('name="competent_authority"', $showHtml);

        // Submit modification -> custom university academic approver sends revision_requested -> self resubmits via schema.
        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'target_table' => 'employees',
            'requested_values' => [
                'phone_number' => '777555444',
                'address' => 'صنعاء - شارع تعز',
            ],
            'notes' => 'تحديث بيانات التواصل',
        ])->assertRedirect()->assertSessionHas('success');

        $cr = ChangeRequest::where('employee_id', $emp->employee_id)->latest('submitted_at')->firstOrFail();

        $this->actingAsAppUser($customUnivApprover->fresh(['roles.permissions', 'directPermissions']));
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'revision_requested',
            'notes' => 'يرجى توضيح العنوان بالتفصيل',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAsAppUser($selfUser);
        $detailsResp = $this->getJson(route('change_requests.details', $cr->request_id));
        $detailsResp->assertOk();
        $this->assertSame('employees', $detailsResp->json('data.target_table'));
        $this->assertNotEmpty($detailsResp->json('data.fields_schema'));
        $this->assertSame('777555444', $detailsResp->json('data.editable_values.phone_number'));

        $this->put(route('change_requests.resubmit', $cr->request_id), [
            'proposed_changes_raw' => json_encode([
                'phone_number' => '777555999',
                'address' => 'إب - شارع الجامعة',
            ], JSON_UNESCAPED_UNICODE),
            'notes' => 'تم تصحيح البيانات وإعادة الإرسال',
        ])->assertRedirect()->assertSessionHas('success');

        // Custom university academic approver approves and Super Admin applies changes to DB.
        $this->actingAsAppUser($customUnivApprover->fresh(['roles.permissions', 'directPermissions']));
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
        ])->assertRedirect()->assertSessionHas('success');

        $emp->refresh();
        $this->assertSame('applied', $cr->fresh()->status);
        $this->assertSame('777555999', $emp->phone_number);
        $this->assertSame('إب - شارع الجامعة', $emp->address);
    }
}
