<?php

namespace Tests\Feature;

use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContractorsReportsAndWorkflowGapFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_upcoming_contract_status_auto_numbering_and_contractors_report_filters_and_dues(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $empTech = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'م. إداري متعاقد قادم',
            'approval_status' => 'approved',
        ], 'hourly');
        $empTech->hourlyContractor->update([
            'first_contract_date' => '2025-02-01',
            'job_classification' => 'administrative',
        ]);

        // إنشاء عقد مستقبلي بدون إدخال رقم عقد لاختبار الترقيم التلقائي وحالة "قادم"
        $this->post(route('employees.contracts.store', $empTech->employee_id), [
            'wage_system' => 'monthly',
            'approved_wage' => 120000,
            'weekly_hours' => 35,
            'contract_start_date' => now()->addDays(15)->toDateString(),
            'contract_end_date' => now()->addMonths(6)->toDateString(),
        ])->assertRedirect(route('employees.show', $empTech->employee_id));

        $upcoming = ContractorContract::where('employee_id', $empTech->employee_id)
            ->where('approved_wage', 120000)
            ->firstOrFail();

        $this->assertNotEmpty($upcoming->contract_number);
        $this->assertStringStartsWith('CNT-', $upcoming->contract_number);
        $this->assertSame('upcoming', $upcoming->contract_status);
        $this->assertFalse($upcoming->isActive());
        $this->assertEquals(120000.00, $upcoming->estimated_monthly_due);

        // عقد نشط بالساعة لموظف في كلية ب
        $empAcad = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => 'د. متعاقد أكاديمي نشط',
            'approval_status' => 'pending',
        ], 'hourly');
        $empAcad->hourlyContractor->update([
            'first_contract_date' => '2024-09-01',
            'job_classification' => 'academic',
        ]);
        ContractorContract::create([
            'employee_id' => $empAcad->employee_id,
            'contract_number' => 'CNT-TEST-ACT',
            'wage_system' => 'hourly',
            'approved_wage' => 5000,
            'weekly_hours' => 10,
            'contract_start_date' => now()->subDays(10)->toDateString(),
            'contract_end_date' => now()->addDays(60)->toDateString(),
        ]);

        // التحقق من فلتر العقود القادمة في تقرير المتعاقدين
        $this->get(route('reports.contractors', ['contract_status' => 'upcoming']))
            ->assertStatus(200)
            ->assertSee('م. إداري متعاقد قادم')
            ->assertSee('قادم')
            ->assertSee('إداري')
            ->assertDontSee('د. متعاقد أكاديمي نشط');

        // التحقق من فلاتر التصنيف ونظام الأجر والاعتماد والكلية
        $this->get(route('reports.contractors', [
            'faculty_id' => $org['facultyB']->organizational_unit_id,
            'job_classification' => 'academic',
            'wage_system' => 'hourly',
            'approval_status' => 'pending',
        ]))
            ->assertStatus(200)
            ->assertSee('د. متعاقد أكاديمي نشط')
            ->assertSee('200,000.00')
            ->assertDontSee('م. إداري متعاقد قادم');

        // لا يسمح بتصدير CSV من تقرير العقود.
        $contractorReportResponse = $this->get(route('reports.contractors', [
            'job_classification' => 'administrative',
            'format' => 'csv',
        ]))->assertStatus(200);
        $this->assertStringStartsWith('text/html', (string) $contractorReportResponse->headers->get('Content-Type'));
        $this->assertNull($contractorReportResponse->headers->get('Content-Disposition'));
    }

    public function test_reports_include_contractor_columns_filters_individual_view_and_eh9_matrix(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $contractor = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. متعاقد التقرير الشامل',
        ], 'hourly');
        $contractor->hourlyContractor->update([
            'first_contract_date' => '2025-01-15',
            'job_classification' => 'administrative',
        ]);
        ContractorContract::create([
            'employee_id' => $contractor->employee_id,
            'contract_number' => 'CNT-REP-901',
            'wage_system' => 'hourly',
            'approved_wage' => 3000,
            'weekly_hours' => 12,
            'contract_start_date' => now()->subDays(5)->toDateString(),
            'contract_end_date' => now()->addMonths(2)->toDateString(),
        ]);

        // 1. تصدير كشف الكادر CSV بأعمدة المتعاقدين وفلتر فئة الكادر
        $csvRes = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'staff_type' => 'hourly',
            'format' => 'csv',
            'columns' => ['full_name_ar', 'staff_type', 'contractor_classification', 'contract_number', 'wage_system', 'approved_wage', 'contract_status'],
        ]));
        $csvRes->assertStatus(200);
        $csv = $csvRes->streamedContent();
        $this->assertStringContainsString('تصنيف وظيفة المتعاقد', $csv);
        $this->assertStringContainsString('CNT-REP-901', $csv);
        $this->assertStringContainsString('إداري', $csv);
        $this->assertStringContainsString('بالساعة', $csv);

        // 2. بيان الحالة الفردي يعرض كتلة التعاقد للمتعاقد (مع preview فوري)
        $this->get(route('reports.index', ['type' => 'individual', 'employee_id' => $contractor->employee_id, 'print' => 1]))
            ->assertStatus(200)
            ->assertSee('بيانات التعاقد والعقد الحالي')
            ->assertSee('CNT-REP-901');

        // 3. المصفوفة التاسعة eh9 موجودة في الواجهة دون مسار تصدير.
        $this->get(route('reports.index', ['type' => 'matrices', 'matrix' => 'eh9']))
            ->assertStatus(200)
            ->assertSee('تصنيف الوظيفة');

        $this->assertFalse(Route::has('reports.matrix.export'));
    }

    public function test_scoped_faculty_user_routes_non_academic_contractors_to_hr_and_supports_contract_workflow(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));

        // 1. إنشاء متعاقد عبر مستخدم محدد الصلاحيات ضمن الكلية
        $entryUser = $this->createScopedUser(
            'faculty',
            'UNIVERSITY_LEADERSHIP',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['employees.create', 'change_requests.create']
        );

        $this->actingAsAppUser($entryUser);
        $this->post(route('employees.store'), [
            'full_name_ar' => 'م. متعاقد إداري نافذة '.$suffix,
            'gender' => 'male',
            'staff_type' => 'hourly',
            'job_classification' => 'إداري',
            'wage_system' => 'hourly',
            'approved_wage' => 4000,
            'weekly_hours' => 15,
            'contract_start_date' => '2026-01-01',
            'contract_end_date' => '2026-12-01',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect();

        $contractor = Employee::where('full_name_ar', 'م. متعاقد إداري نافذة '.$suffix)->firstOrFail();
        $this->assertSame('pending', $contractor->approval_status);

        $accCr = ChangeRequest::where('employee_id', $contractor->employee_id)
            ->where('request_type', 'accreditation')
            ->firstOrFail();
        $this->assertSame('hr', $accCr->competent_authority);

        // الشؤون الأكاديمية لا تستطيع اعتماد طلب موجّه للموارد البشرية
        $acadManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $this->actingAsAppUser($acadManager);
        $this->post(route('change_requests.process', $accCr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('pending', $accCr->fresh()->status);

        // الموارد البشرية ترى المتعاقد الفني وتوافق عليه لرفعه للاعتماد النهائي
        $hrRole = AppRole::where('role_code', 'HR_MANAGER')->firstOrFail();
        $hrManager = AppUser::create([
            'username' => 'hr_tech_'.Str::lower($suffix),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'university',
            'data_domain' => 'administrative',
        ]);
        $hrManager->roles()->sync([$hrRole->role_id]);

        $this->assertTrue($hrManager->canAccessEmployee($contractor));
        $this->actingAsAppUser($hrManager);
        $this->post(route('change_requests.process', $accCr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'مراجعة وتأكيد الموارد البشرية',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('in_review', $accCr->fresh()->status);
        $this->assertSame('under_review', $contractor->fresh()->approval_status);

        // الاعتماد النهائي الإلزامي من مدير النظام
        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $accCr->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'notes' => 'اعتماد الإدراج الرسمي النهائي من مدير النظام',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('applied', $accCr->fresh()->status);
        $this->assertSame('approved', $contractor->fresh()->approval_status);

        // 2. طلب إضافة/تعديل عقد متعاقد عبر منظومة سير العمل (contractor_contracts)
        $this->actingAsAppUser($entryUser);
        $this->post(route('change_requests.store'), [
            'employee_id' => $contractor->employee_id,
            'change_category' => 'hourly_data',
            'target_table' => 'contractor_contracts',
            'requested_values' => [
                'wage_system' => 'monthly',
                'approved_wage' => 140000,
                'weekly_hours' => 30,
                'contract_start_date' => '2027-01-01',
                'contract_end_date' => '2027-12-31',
            ],
            'notes' => 'طلب عقد جديد يبدأ بعد انتهاء العقد الأول',
        ])->assertRedirect();

        $contractCr = ChangeRequest::where('employee_id', $contractor->employee_id)
            ->where('target_table', 'contractor_contracts')
            ->firstOrFail();
        $this->assertSame('hr', $contractCr->competent_authority);

        // مراجعة الموارد البشرية
        $this->actingAsAppUser($hrManager);
        $this->post(route('change_requests.process', $contractCr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('in_review', $contractCr->fresh()->status);

        // الاعتماد النهائي وتطبيق العقد من مدير النظام
        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $contractCr->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('applied', $contractCr->fresh()->status);
        $this->assertTrue(
            ContractorContract::where('employee_id', $contractor->employee_id)
                ->where('wage_system', 'monthly')
                ->where('approved_wage', 140000)
                ->exists()
        );
    }
}
