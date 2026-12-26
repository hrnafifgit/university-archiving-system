<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\ContractorContract;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\QualificationLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AcademicStatusStatementDesignTest extends TestCase
{
    use DatabaseTransactions;

    public function test_academic_employee_renders_new_two_page_statement_with_all_sections_and_data(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $this->actingAsSuperAdmin();

        $academic = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. أحمد محمد علي الأكاديمي',
            'employee_number' => 'ACAD-'.Str::upper(Str::random(5)),
            'email' => 'ahmed.acad@ibb.edu.ye',
            'address' => 'إب - شارع الجامعة',
        ], 'academic');

        $bachelorLevel = QualificationLevel::where('level_name_ar', 'بكالوريوس')->firstOrFail();
        $masterLevel = QualificationLevel::where('level_name_ar', 'ماجستير')->firstOrFail();
        $phdLevel = $lookups['qualLevelPhd'];

        EmployeeQualification::create([
            'employee_id' => $academic->employee_id,
            'qualification_level_id' => $bachelorLevel->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'graduation_date' => '2008-06-15',
        ]);
        EmployeeQualification::create([
            'employee_id' => $academic->employee_id,
            'qualification_level_id' => $masterLevel->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'graduation_date' => '2012-07-20',
        ]);
        $phdQual = EmployeeQualification::create([
            'employee_id' => $academic->employee_id,
            'qualification_level_id' => $phdLevel->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'graduation_date' => '2017-09-10',
        ]);

        $promoType = DecisionType::where('type_name_ar', 'قرار ترقية علمية')->first() ?? DecisionType::firstOrFail();
        $promoDecision = EmployeeDecision::create([
            'decision_type_id' => $promoType->decision_type_id,
            'decision_number' => 'PROMO-'.Str::upper(Str::random(4)),
            'issue_date' => '2023-05-10',
            'effective_start_date' => '2023-05-15',
            'is_valid' => true,
            'statement' => 'ترقية إلى أستاذ مشارك',
        ]);
        $promoDecision->employees()->attach($academic->employee_id, ['is_primary' => true]);

        $assocRank = AcademicRank::where('rank_name_ar', 'أستاذ مشارك')->first() ?? AcademicRank::firstOrFail();
        AcademicRankHistory::create([
            'employee_id' => $academic->employee_id,
            'academic_rank_id' => $assocRank->academic_rank_id,
            'decision_id' => $promoDecision->decision_id,
            'start_date' => '2023-05-15',
        ]);

        $dispatchType = DecisionType::where('type_name_ar', 'قرار إيفاد للدراسة')->first() ?? DecisionType::firstOrFail();
        $dispatchDecision = EmployeeDecision::create([
            'decision_type_id' => $dispatchType->decision_type_id,
            'decision_number' => 'DISP-'.Str::upper(Str::random(4)),
            'issue_date' => '2013-09-01',
            'effective_start_date' => '2013-10-01',
            'effective_end_date' => '2017-10-01',
            'is_valid' => true,
            'statement' => 'إيفاد لدراسة الدكتوراه',
        ]);
        $dispatchDecision->employees()->attach($academic->employee_id, ['is_primary' => true]);

        $idDocType = DocumentType::where('type_name_ar', 'البطاقة الشخصية / جواز السفر')->first() ?? DocumentType::firstOrFail();
        $idDoc = Document::create([
            'employee_id' => $academic->employee_id,
            'document_type_id' => $idDocType->document_type_id,
            'document_title' => 'البطاقة الشخصية',
            'document_date' => '2020-01-10',
        ]);
        DocumentVersion::create([
            'document_id' => $idDoc->document_id,
            'version_number' => 1,
            'storage_key' => 'test/id-'.Str::random(10).'.pdf',
            'original_file_name' => 'id.pdf',
        ]);

        $qualDocType = DocumentType::where('type_name_ar', 'like', '%شهادة%')->first() ?? DocumentType::firstOrFail();
        Document::create([
            'employee_id' => $academic->employee_id,
            'document_type_id' => $qualDocType->document_type_id,
            'qualification_id' => $phdQual->qualification_id,
            'document_title' => 'شهادة الدكتوراه',
            'document_date' => '2017-09-10',
        ]);

        // Full print view
        $response = $this->get(route('reports.index', [
            'type' => 'individual',
            'employee_id' => $academic->employee_id,
            'print' => 1,
        ]));

        $response->assertOk()
            ->assertSee('academic-statement-root', false)
            ->assertSee('نموذج بيان حالة وظيفية وأكاديمية')
            ->assertSee('نموذج أكاديمي (صفحتان)')
            ->assertSee('أولاً : البيانات الشخصية')
            ->assertSee('ثانياً : البيانات الوظيفية')
            ->assertSee('ثالثاً : المؤهلات العلمية')
            ->assertSee('رابعاً : المسار الأكاديمي والترقيات')
            ->assertSee('خامساً : الإيفاد والإجازات والانتدابات والإعارات')
            ->assertSee('سادساً : النشاط العلمي والأكاديمي')
            ->assertSee('سابعاً : الوثائق والمستندات المرفقة بالملف')
            ->assertSee('ثامناً : نتيجة مراجعة الملف')
            ->assertSee('تاسعاً : الإقرار والاعتماد')
            ->assertSee($academic->full_name_ar)
            ->assertSee($academic->employee_number)
            ->assertSee('ahmed.acad@ibb.edu.ye')
            ->assertSee('إب - شارع الجامعة')
            ->assertSee($promoDecision->decision_number)
            ->assertSee('ترقية إلى أستاذ مشارك')
            ->assertSee($dispatchDecision->decision_number)
            ->assertSee('مؤرشف إلكترونياً (1)')
            ->assertSee('مسجل ورقياً (1)')
            ->assertSee('قيد الاستكمال')
            ->assertSee('acad-single-status', false)
            ->assertSee('acad-doc-status is-present', false)
            ->assertSee('acad-doc-status is-absent', false)
            ->assertSee('acad-file-status is-in_progress', false)
            ->assertDontSee('acad-checkbox', false)
            ->assertDontSee('<header class="acad-header">', false)
            ->assertDontSee('<footer class="acad-footer">', false)
            ->assertSee('نموذج داخلي لأغراض التوثيق وتحديث قاعدة بيانات أعضاء هيئة التدريس – جامعة إب')
            ->assertDontSee('بيان حالة الكادر التدريسي بالجامعة');

        // AJAX partial preview returns the exact same academic design
        $this->get(route('reports.index', [
            'type' => 'individual',
            'partial' => 'preview',
            'employee_id' => $academic->employee_id,
        ]))
            ->assertOk()
            ->assertSee('academic-statement-root', false)
            ->assertSee('نموذج بيان حالة وظيفية وأكاديمية');
    }

    public function test_hourly_academic_contractor_uses_academic_design(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $hourlyAcad = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. متعاقد أكاديمي نموذج',
        ], 'hourly');
        $hourlyAcad->hourlyContractor->update([
            'job_classification' => 'academic',
            'first_contract_date' => '2025-02-01',
        ]);
        $existingContract = $hourlyAcad->hourlyContractor->contracts()->first();
        if ($existingContract) {
            $existingContract->update([
                'contract_number' => 'CNT-ACAD-777',
                'weekly_hours' => 10,
                'contract_start_date' => now()->subDays(10)->toDateString(),
                'contract_end_date' => now()->addMonths(3)->toDateString(),
            ]);
        } else {
            ContractorContract::create([
                'employee_id' => $hourlyAcad->employee_id,
                'contract_number' => 'CNT-ACAD-777',
                'weekly_hours' => 10,
                'contract_start_date' => now()->subDays(10)->toDateString(),
                'contract_end_date' => now()->addMonths(3)->toDateString(),
            ]);
        }

        $this->get(route('reports.index', [
            'type' => 'individual',
            'employee_id' => $hourlyAcad->employee_id,
            'print' => 1,
        ]))
            ->assertOk()
            ->assertSee('academic-statement-root', false)
            ->assertSee('نموذج بيان حالة وظيفية وأكاديمية')
            ->assertSee('CNT-ACAD-777');
    }

    public function test_administrative_employee_keeps_previous_statement_design(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $admin = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. سالم علي الإداري',
            'employee_number' => 'ADM-'.Str::upper(Str::random(5)),
        ], 'administrative');

        $this->get(route('reports.index', [
            'type' => 'individual',
            'employee_id' => $admin->employee_id,
            'print' => 1,
        ]))
            ->assertOk()
            ->assertSee('بيان حالة الكادر التدريسي بالجامعة')
            ->assertSee('نموذج إداري')
            ->assertSee($admin->full_name_ar)
            ->assertDontSee('class="academic-statement-root', false)
            ->assertDontSee('نموذج بيان حالة وظيفية وأكاديمية');

        // AJAX partial preview for administrative staff keeps previous design
        $this->get(route('reports.index', [
            'type' => 'individual',
            'partial' => 'preview',
            'employee_id' => $admin->employee_id,
        ]))
            ->assertOk()
            ->assertSee('بيان حالة الكادر التدريسي بالجامعة')
            ->assertDontSee('academic-statement-root', false);
    }

    public function test_sidebar_partial_displays_staff_category_badges(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $acadName = 'د. شارة أكاديمية '.Str::random(4);
        $admName = 'أ. شارة إدارية '.Str::random(4);

        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => $acadName,
        ], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => $admName,
        ], 'administrative');

        $json = $this->getJson(route('reports.index', [
            'type' => 'individual',
            'partial' => 'sidebar',
            'search_emp' => 'شارة',
        ]))
            ->assertOk()
            ->json();

        $this->assertStringContainsString('أكاديمي', $json['html']);
        $this->assertStringContainsString('إداري', $json['html']);
    }
}
