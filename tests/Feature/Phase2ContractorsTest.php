<?php

namespace Tests\Feature;

use App\Models\ContractorContract;
use App\Models\DocumentType;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2ContractorsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_contractor_lifecycle_multiple_contracts_document_link_print_and_api(): void
    {
        Storage::fake('local');

        $org = $this->createOrgHierarchy();
        $admin = $this->actingAsSuperAdmin();

        // 1. إنشاء متعاقد بتفاصيل التعاقد الأول وتصنيف الوظيفة وأول عقد
        $createPayload = [
            'full_name_ar' => 'م. متعاقد المرحلة الثانية '.Str::upper(Str::random(4)),
            'gender' => 'male',
            'staff_type' => 'hourly',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
            'first_contract_date' => '2025-01-01',
            'job_classification' => 'إداري',
            'contract_number' => 'CNT-2026-001',
            'wage_system' => 'monthly',
            'approved_wage' => 150000,
            'weekly_hours' => 35,
            'contract_start_date' => '2025-01-01',
            'contract_end_date' => '2025-12-31',
        ];

        $this->post(route('employees.store'), $createPayload)->assertRedirect();

        $employee = Employee::where('full_name_ar', $createPayload['full_name_ar'])->firstOrFail();
        $this->assertNotNull($employee->hourlyContractor);
        $this->assertSame('administrative', $employee->hourlyContractor->job_classification);
        $this->assertSame('2025-01-01', $employee->hourlyContractor->first_contract_date?->format('Y-m-d'));

        $firstContract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_number', 'CNT-2026-001')
            ->firstOrFail();
        $this->assertSame('monthly', $firstContract->wage_system);
        $this->assertEquals(150000.00, (float) $firstContract->approved_wage);

        // 2. إضافة عقد ثانٍ + تعديله + التحقق من نموذج الطباعة
        $this->post(route('employees.contracts.store', $employee->employee_id), [
            'contract_number' => 'CNT-2026-002',
            'wage_system' => 'hourly',
            'approved_wage' => 5000,
            'weekly_hours' => 12,
            'contract_start_date' => now()->subMonth()->toDateString(),
            'contract_end_date' => now()->addMonths(3)->toDateString(),
            'notes' => 'تدريس ساعات إضافية',
        ])->assertRedirect(route('employees.show', $employee->employee_id));

        $secondContract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_number', 'CNT-2026-002')
            ->firstOrFail();
        $this->assertSame('active', $secondContract->contract_status);

        $this->put(route('employees.contracts.update', [$employee->employee_id, $secondContract->contract_id]), [
            'contract_number' => 'CNT-2026-002-REV',
            'wage_system' => 'hourly',
            'approved_wage' => 6000,
            'weekly_hours' => 14,
            'contract_start_date' => now()->subMonth()->toDateString(),
            'contract_end_date' => now()->addMonths(4)->toDateString(),
        ])->assertRedirect(route('employees.show', $employee->employee_id));

        $this->assertSame('CNT-2026-002-REV', $secondContract->fresh()->contract_number);

        // 3. طباعة نموذج العقد PDF والتحقق من عرض الملف الشخصي
        $this->get(route('employees.contracts.print', [$employee->employee_id, $secondContract->contract_id]))
            ->assertStatus(200)
            ->assertSee('نموذج عقد عمل متعاقد')
            ->assertSee('CNT-2026-002-REV')
            ->assertSee('ساري المفعول');

        // 4. ربط وثيقة بعقد المتعاقد (تثبت عقداً)
        $docType = DocumentType::where('type_code', 'CONTRACTOR_CONTRACT')->firstOrFail();
        $pdfFile = UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
        $this->post(route('employees.documents.store', $employee->employee_id), [
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'نسخة العقد الموقعة',
            'contract_id' => $secondContract->contract_id,
            'document_file' => $pdfFile,
        ])->assertRedirect(route('employees.show', $employee->employee_id));

        $this->get(route('employees.show', $employee->employee_id))
            ->assertStatus(200)
            ->assertSee('تثبت عقداً: CNT-2026-002-REV');
    }
}
