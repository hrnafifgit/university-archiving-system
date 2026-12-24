<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use Database\Seeders\SystemAuthSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonalProfileRbacDecouplingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_employee_self_role_has_profile_view_and_no_directory_permissions(): void
    {
        $this->seed(SystemAuthSeeder::class);
        $selfRole = AppRole::with('permissions')->where('role_code', 'EMPLOYEE_SELF')->firstOrFail();
        $codes = $selfRole->permissions->pluck('permission_code')->all();

        $this->assertContains('profile.view', $codes);
        $this->assertContains('profile.update', $codes);
        $this->assertNotContains('employees.view', $codes);
        $this->assertNotContains('archive.view', $codes);
        $this->assertNotContains('change_requests.view', $codes);
        $this->assertNotContains('change_requests.create', $codes);
    }

    public function test_employee_without_directory_permissions_can_access_own_profile_documents_and_contract_only(): void
    {
        Storage::fake('local');
        config(['filesystems.documents_disk' => 'local']);

        $org = $this->createOrgHierarchy();
        $ownEmployee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف اختبار الفصل',
        ], 'hourly');
        $otherEmployee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف آخر معزول',
        ], 'academic');

        $docTypeId = DocumentType::query()->value('document_type_id');
        $ownDoc = Document::create([
            'employee_id' => $ownEmployee->employee_id,
            'document_type_id' => $docTypeId,
            'document_title' => 'شهادة شخصية خاصة',
            'document_date' => now()->toDateString(),
            'is_active' => true,
        ]);
        $ownKey = 'test/own_'.Str::random(8).'.pdf';
        $pdfBytes = "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n";
        Storage::disk('local')->put($ownKey, $pdfBytes);
        $ownVersion = DocumentVersion::create([
            'document_id' => $ownDoc->document_id,
            'version_number' => 1,
            'storage_key' => $ownKey,
            'original_file_name' => 'own.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => strlen($pdfBytes),
            'checksum_sha256' => hash('sha256', $pdfBytes),
            'is_current' => true,
            'uploaded_at' => now(),
        ]);

        $otherDoc = Document::create([
            'employee_id' => $otherEmployee->employee_id,
            'document_type_id' => $docTypeId,
            'document_title' => 'وثيقة موظف آخر',
            'document_date' => now()->toDateString(),
            'is_active' => true,
        ]);
        $otherKey = 'test/other_'.Str::random(8).'.pdf';
        Storage::disk('local')->put($otherKey, $pdfBytes);
        $otherVersion = DocumentVersion::create([
            'document_id' => $otherDoc->document_id,
            'version_number' => 1,
            'storage_key' => $otherKey,
            'original_file_name' => 'other.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => strlen($pdfBytes),
            'checksum_sha256' => hash('sha256', $pdfBytes),
            'is_current' => true,
            'uploaded_at' => now(),
        ]);

        $contract = ContractorContract::query()
            ->where('employee_id', $ownEmployee->employee_id)
            ->first()
            ?? ContractorContract::create([
                'employee_id' => $ownEmployee->employee_id,
                'contract_number' => 'CNT-SELF-'.Str::upper(Str::random(4)),
                'contract_start_date' => now()->addYears(2)->toDateString(),
                'contract_end_date' => now()->addYears(2)->addMonths(6)->toDateString(),
                'weekly_hours' => 10,
                'is_active' => true,
            ]);

        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $ownEmployee, 'self');
        $this->assertFalse($selfUser->hasPermission('employees.view'));
        $this->assertFalse($selfUser->hasPermission('archive.view'));
        $this->assertTrue($selfUser->canViewOwnProfile());
        $this->actingAsAppUser($selfUser);

        // الوصول المباشر للملف الشخصي والتحويل من الرئيسية
        $this->get(route('dashboard'))->assertRedirect(route('profile.self'));
        $this->get(route('profile.self'))
            ->assertOk()
            ->assertSee('موظف اختبار الفصل')
            ->assertSee('data-nav-tab="profile"', false)
            ->assertDontSee('href="'.route('employees.index').'"', false)
            ->assertDontSee('href="'.route('archive.index').'"', false);

        // تحديث الأجزاء الحيّة، معاينة وتنزيل الوثائق الخاصة، ZIP، وطباعة العقد
        $this->getJson(route('employees.live_sections', $ownEmployee->employee_id))->assertOk();
        $this->getJson(route('archive.viewer_meta', $ownDoc->document_id))->assertOk();
        $this->get(route('archive.preview', $ownVersion->document_version_id))->assertOk();
        $this->get(route('archive.download', $ownVersion->document_version_id))->assertOk();
        $this->get(route('employees.documents.zip', $ownEmployee->employee_id))->assertOk();
        $this->get(route('employees.contracts.print', [$ownEmployee->employee_id, $contract->contract_id]))->assertOk();

        // المنع التام لملفات ووثائق الآخرين والدلائل المؤسسية
        $this->getJson(route('employees.show', $otherEmployee->employee_id))->assertForbidden();
        $this->getJson(route('employees.live_sections', $otherEmployee->employee_id))->assertForbidden();
        $this->getJson(route('archive.viewer_meta', $otherDoc->document_id))->assertForbidden();
        $this->get(route('archive.preview', $otherVersion->document_version_id))->assertForbidden();
        $this->get(route('archive.download', $otherVersion->document_version_id))->assertForbidden();
        $this->getJson(route('employees.documents.zip', $otherEmployee->employee_id))->assertForbidden();
        $this->getJson(route('employees.index'))->assertForbidden();
        $this->getJson(route('archive.index'))->assertForbidden();
    }

    public function test_granting_reports_view_to_employee_self_does_not_leak_employees_or_archive_tabs(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp, 'self', [
            'reports.view',
            'decisions.view',
        ]);

        $this->assertFalse($selfUser->canAccessEmployeesDirectory());
        $this->assertFalse($selfUser->canAccessArchiveDirectory());

        $this->actingAsAppUser($selfUser);
        $this->get(route('profile.self'))
            ->assertOk()
            ->assertSee('data-nav-tab="profile"', false)
            ->assertDontSee('href="'.route('employees.index').'"', false)
            ->assertDontSee('href="'.route('archive.index').'"', false);
    }

    public function test_manager_linked_to_employee_sees_profile_tab_directly_and_separately_from_employees(): void
    {
        $org = $this->createOrgHierarchy();
        $managerEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. عميد كلية مرتبط بسجل',
        ]);
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, $managerEmp);

        $this->actingAsAppUser($facultyAdmin);

        $dashboard = $this->get(route('dashboard'))->assertOk();
        $dashboard->assertSee('data-nav-tab="profile"', false);
        $dashboard->assertSee('data-nav-tab="employees"', false);

        $profile = $this->get(route('profile.self'))->assertOk();
        $profile->assertSee('د. عميد كلية مرتبط بسجل');
        $this->assertMatchesRegularExpression('/data-nav-tab="profile"[^>]*data-nav-active="1"/', $profile->getContent());
        $this->assertDoesNotMatchRegularExpression('/data-nav-tab="employees"[^>]*data-nav-active="1"/', $profile->getContent());
    }

    public function test_explicit_deny_on_profile_view_blocks_my_profile_without_affecting_account_page(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp, 'self');

        $profilePerm = AppPermission::where('permission_code', 'profile.view')->firstOrFail();
        $selfUser->directPermissions()->sync([
            $profilePerm->permission_id => ['effect' => 'deny'],
        ]);
        $selfUser->unsetRelation('directPermissions');

        $this->actingAsAppUser($selfUser);
        $this->get(route('profile.self'))
            ->assertRedirect(route('account.show'))
            ->assertSessionHas('error');
        $this->get(route('account.show'))->assertOk();
        $this->get(route('dashboard'))->assertRedirect(route('account.show'));
    }

    public function test_profile_update_allows_submitting_and_tracking_own_change_request_without_change_requests_screen(): void
    {
        $org = $this->createOrgHierarchy();
        $ownEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف تعديل الملف الشخصي',
            'phone_number' => '777100200',
        ], 'academic');
        $otherEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف آخر محمي',
            'phone_number' => '777300400',
        ], 'academic');

        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $ownEmp, 'self');
        $this->assertFalse($selfUser->hasPermission('change_requests.view'));
        $this->assertFalse($selfUser->hasPermission('change_requests.create'));
        $this->assertTrue($selfUser->canRequestOwnProfileUpdate());

        $this->actingAsAppUser($selfUser);

        // يرى زر طلب تعديل في ملفه، ولا يرى تبويب الاعتمادات
        $this->get(route('profile.self'))
            ->assertOk()
            ->assertSee('طلب تعديل')
            ->assertDontSee('href="'.route('change_requests.index').'"', false);

        // محاولة دخول شاشة الاعتمادات مرفوضة لأنها مستقلة
        $this->getJson(route('change_requests.index'))->assertForbidden();

        // يستطيع معاينة مسار طلبه ورفع طلب تعديل على ملفه الشخصي (لا يُطبَّق مباشرة)
        $this->getJson(route('change_requests.preview_route', [
            'employee_id' => $ownEmp->employee_id,
            'target_table' => 'employees',
        ]))->assertOk()->assertJsonPath('ok', true);

        $this->postJson(route('change_requests.store'), [
            'employee_id' => $ownEmp->employee_id,
            'target_table' => 'employees',
            'target_record_id' => $ownEmp->employee_id,
            'change_category' => 'personal_data',
            'requested_values' => ['phone_number' => '777999000'],
            'notes' => 'تحديث رقم الهاتف',
        ])->assertOk();

        $this->assertSame('777100200', $ownEmp->fresh()->phone_number);

        $cr = ChangeRequest::where('employee_id', $ownEmp->employee_id)
            ->where('requested_by_user_id', $selfUser->user_id)
            ->latest('submitted_at')
            ->firstOrFail();
        $this->assertSame('pending', $cr->status);

        // يستطيع متابعة تفاصيل وطباعة طلبه الشخصي من ملفه
        $this->getJson(route('change_requests.details', $cr->request_id))->assertOk();
        $this->get(route('change_requests.print', $cr->request_id))->assertOk();

        // لا يستطيع رفع طلب تعديل لملف موظف آخر
        $this->postJson(route('change_requests.store'), [
            'employee_id' => $otherEmp->employee_id,
            'target_table' => 'employees',
            'target_record_id' => $otherEmp->employee_id,
            'change_category' => 'personal_data',
            'requested_values' => ['phone_number' => '777000111'],
        ])->assertForbidden();

        // عند منع profile.update يُخفى الزر ويُرفض الطلب بـ 403
        $profileUpdatePerm = AppPermission::where('permission_code', 'profile.update')->firstOrFail();
        $selfUser->directPermissions()->sync([
            $profileUpdatePerm->permission_id => ['effect' => 'deny'],
        ]);
        AppUser::forgetAuthCache((string) $selfUser->user_id);
        $selfUser = $selfUser->fresh(['roles.permissions', 'directPermissions']);
        $this->actingAsAppUser($selfUser);

        $this->get(route('profile.self'))->assertOk()->assertDontSee('modal-new-change-request');
        $this->postJson(route('change_requests.store'), [
            'employee_id' => $ownEmp->employee_id,
            'target_table' => 'employees',
            'target_record_id' => $ownEmp->employee_id,
            'change_category' => 'personal_data',
            'requested_values' => ['phone_number' => '777888999'],
        ])->assertForbidden();
    }
}
