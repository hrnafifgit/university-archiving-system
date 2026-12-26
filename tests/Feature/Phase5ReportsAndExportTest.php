<?php

namespace Tests\Feature;

use App\Models\ContractorContract;
use App\Models\DecisionType;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\QualificationLevel;
use App\Services\OperationalAlertService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase5ReportsAndExportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_staff_report_csv_export_is_available_and_reports_work(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $this->actingAsSuperAdmin();

        // 1. موظف إداري يحمل دكتوراه (تعارض أدوار)
        $conflictEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. فحص التصدير المتعارض',
        ], 'administrative');

        EmployeeQualification::create([
            'employee_id' => $conflictEmp->employee_id,
            'qualification_level_id' => QualificationLevel::where('level_code', 'BACHELOR')->firstOrFail()->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
        ]);
        EmployeeQualification::create([
            'employee_id' => $conflictEmp->employee_id,
            'qualification_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
        ]);

        $this->assertFalse(Route::has('employees.export'));

        // تم إلغاء تصدير CSV بالكامل واستبداله بملفات Excel (.xlsx) للتقارير الثلاثة المعتمدة فقط.
        $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'csv',
            'columns' => ['full_name_ar', 'dual_role_conflict'],
        ]))->assertNotFound();

        // تصدير كشف الكادر بصيغة Excel (.xlsx) الافتراضي (18 عموداً مطابقة للعرض + ترويسات مجمّعة)
        $repXlsxRes = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'xlsx',
        ]));
        $repXlsxRes->assertStatus(200);
        $this->assertStringStartsWith(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $repXlsxRes->headers->get('Content-Type')
        );
        $this->assertStringContainsString('.xlsx', (string) $repXlsxRes->headers->get('Content-Disposition'));
        $xlsxFile = $repXlsxRes->baseResponse->getFile()->getPathname();
        $parsedXlsx = app(XlsxSpreadsheetService::class)->parseSpreadsheetRows($xlsxFile, 'xlsx');
        $this->assertStringContainsString('كشف بيانات الكادر في الجامعة', $parsedXlsx[0][0] ?? '');
        $this->assertContains('البيانات الأساسية والشخصية', $parsedXlsx[2] ?? []);
        $this->assertCount(18, $parsedXlsx[3] ?? []);
        $this->assertContains('المسمى الوظيفي', $parsedXlsx[3] ?? []);
        $this->assertContains('الدرجة الوظيفية', $parsedXlsx[3] ?? []);
        $flatXlsxText = implode(' ', array_map(fn (array $r): string => implode(' ', $r), $parsedXlsx));
        $this->assertStringContainsString('د. فحص التصدير المتعارض', $flatXlsxText);

        // تصدير كشف الكادر بصيغة Excel (.xlsx) بأعمدة مخصصة صريحة
        $repXlsxCustomRes = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'xlsx',
            'columns' => ['full_name_ar', 'dual_role_conflict'],
        ]));
        $repXlsxCustomRes->assertStatus(200);
        $parsedCustomXlsx = app(XlsxSpreadsheetService::class)->parseSpreadsheetRows(
            $repXlsxCustomRes->baseResponse->getFile()->getPathname(),
            'xlsx'
        );
        $this->assertSame(['الاسم الرباعي', 'تعارض الأدوار'], $parsedCustomXlsx[0] ?? []);
        $this->assertStringContainsString(
            'د. فحص التصدير المتعارض',
            implode(' ', array_map(fn (array $r): string => implode(' ', $r), $parsedCustomXlsx))
        );

        $this->get(route('reports.export', [
            'type' => 'custom_builder',
            'format' => 'csv',
        ]))->assertNotFound();

        // 4. تقرير القرارات حسب السنة والنوع + تصدير CSV
        $decType = DecisionType::where('type_code', 'COMMITTEES')->firstOrFail();
        $dec = EmployeeDecision::create([
            'employee_id' => $conflictEmp->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'DEC-RPT-'.Str::random(4),
            'annual_number' => '501',
            'decision_year' => 2026,
            'issue_date' => '2026-11-28',
            'effective_start_date' => '2026-11-28',
            'is_valid' => true,
            'statement' => 'قرار تقرير المرحلة الخامسة',
        ]);

        $this->get(route('reports.decisions', ['decision_year' => 2026]))
            ->assertStatus(200)
            ->assertSee('قرار تقرير المرحلة الخامسة');

        $decCsvRes = $this->get(route('reports.decisions', ['decision_year' => 2026, 'format' => 'csv']));
        $decCsvRes->assertStatus(200);
        $this->assertStringStartsWith('text/html', (string) $decCsvRes->headers->get('Content-Type'));
        $this->assertNull($decCsvRes->headers->get('Content-Disposition'));

        // 5. تقرير المتعاقدين وتنبيهات العقود المنتهية خلال 30 يوماً
        $contractorEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. متعاقد قريب الانتهاء',
        ], 'hourly');

        ContractorContract::create([
            'employee_id' => $contractorEmp->employee_id,
            'contract_number' => 'CON-RPT-'.Str::random(4),
            'wage_system' => 'ساعة',
            'approved_wage' => 2500,
            'weekly_hours' => 12,
            'contract_start_date' => now()->subMonths(2)->toDateString(),
            'contract_end_date' => now()->addDays(10)->toDateString(),
        ]);

        $this->get(route('reports.contractors', ['contract_status' => 'expiring_soon']))
            ->assertStatus(200)
            ->assertSee('أ. متعاقد قريب الانتهاء');

        $conCsvRes = $this->get(route('reports.contractors', ['contract_status' => 'expiring_soon', 'format' => 'csv']));
        $conCsvRes->assertStatus(200);
        $this->assertStringStartsWith('text/html', (string) $conCsvRes->headers->get('Content-Type'));
        $this->assertNull($conCsvRes->headers->get('Content-Disposition'));

        // التحقق من تنبيهات OperationalAlertService للعقود القريبة من الانتهاء
        $alerts = app(OperationalAlertService::class)->scanAndCache(true);
        $found = collect($alerts['items'])->contains(
            fn ($item) => $item['category'] === 'hourly_contract' && $item['employee_id'] === $contractorEmp->employee_id
        );
        $this->assertTrue($found);
    }
}
