<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Services\EncryptionAtRestService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RosterExcelExportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_roster_19_exports_organized_18_column_xlsx_and_shows_excel_button_only(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار تصدير الكشف',
            'national_id' => '0123456789',
            'employee_number' => 'EMP-XLSX-01',
        ], 'academic');

        $this->get(route('reports.index', ['type' => 'roster_19']))
            ->assertOk()
            ->assertSee('Excel')
            ->assertSee('data-excel-export', false)
            ->assertSee('format=xlsx', false)
            ->assertDontSee('fa-file-csv', false)
            ->assertDontSee('format=csv', false);

        $response = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'xlsx',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
        ]));

        $response->assertOk();
        $response->assertHeader('Pragma', 'no-cache');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Export-Row-Count', '1');
        $this->assertStringStartsWith(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString('uas_roster_', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));

        $xlsxPath = $response->baseResponse->getFile()->getPathname();
        $parsedRows = app(XlsxSpreadsheetService::class)->parseSpreadsheetRows($xlsxPath, 'xlsx');

        $this->assertStringContainsString('كشف بيانات الكادر في الجامعة', $parsedRows[0][0] ?? '');
        $this->assertStringContainsString('الجهة: '.$org['facultyA']->unit_name_ar, $parsedRows[1][0] ?? '');
        $this->assertContains('البيانات الأساسية والشخصية', $parsedRows[2] ?? []);
        $this->assertContains('بيانات الوظيفة والتعيين', $parsedRows[2] ?? []);
        $this->assertContains('الوضع التنظيمي والحالي', $parsedRows[2] ?? []);
        $this->assertCount(18, $parsedRows[3] ?? []);
        $this->assertContains('المسمى الوظيفي', $parsedRows[3] ?? []);
        $this->assertContains('الدرجة الوظيفية', $parsedRows[3] ?? []);

        $flatContent = implode(' ', array_map(static fn (array $r): string => implode(' ', $r), $parsedRows));
        $this->assertStringContainsString('د. اختبار تصدير الكشف', $flatContent);
        $this->assertStringContainsString('0123456789', $flatContent);
        $this->assertStringContainsString('EMP-XLSX-01', $flatContent);

        $auditExists = DB::table('audit_logs')
            ->where('action_code', 'REPORT_EXPORT')
            ->where('entity_name', 'reports')
            ->orderByDesc('occurred_at')
            ->value('new_values');
        $this->assertNotNull($auditExists);
        $auditPayload = json_decode((string) $auditExists, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('xlsx', $auditPayload['format'] ?? null);
        $this->assertSame('roster_19', $auditPayload['report_type'] ?? null);
        $this->assertSame(1, $auditPayload['row_count'] ?? null);
        $this->assertCount(18, $auditPayload['columns'] ?? []);
    }

    public function test_custom_builder_exports_selected_and_masked_columns_as_xlsx(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار التقرير المخصص',
            'national_id' => '5544332211',
            'employee_number' => 'EMP-CUST-09',
        ], 'academic');

        $this->get(route('reports.index', ['type' => 'custom_builder']))
            ->assertOk()
            ->assertSee('data-excel-export', false)
            ->assertSee('data-custom-export-sync="1"', false)
            ->assertDontSee('fa-file-csv', false);

        $response = $this->get(route('reports.export', [
            'type' => 'custom_builder',
            'format' => 'xlsx',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'columns' => ['full_name_ar', 'national_id', 'employee_number'],
            'masked' => 'national_id',
        ]));

        $response->assertOk();
        $response->assertHeader('X-Export-Row-Count', '1');
        $this->assertStringContainsString('uas_custom_report_', (string) $response->headers->get('Content-Disposition'));

        $parsedRows = app(XlsxSpreadsheetService::class)->parseSpreadsheetRows(
            $response->baseResponse->getFile()->getPathname(),
            'xlsx'
        );

        $this->assertStringContainsString('تقرير بيانات كادر الجامعة', $parsedRows[0][0] ?? '');
        $this->assertSame(['الرقم الوظيفي', 'الرقم الوطني', 'الاسم الرباعي'], $parsedRows[2] ?? []);
        $this->assertSame(['EMP-CUST-09', '••••', 'د. اختبار التقرير المخصص'], $parsedRows[3] ?? []);
    }

    public function test_contractors_report_exports_xlsx_and_respects_decisions_export_permission(): void
    {
        $org = $this->createOrgHierarchy();
        $contractorEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. متعاقد تصدير الإكسل',
        ], 'hourly');

        $existingContract = ContractorContract::where('employee_id', $contractorEmp->employee_id)->first();
        if ($existingContract) {
            $existingContract->update([
                'contract_number' => 'CON-XLSX-777',
                'weekly_hours' => 14,
                'contract_start_date' => now()->subMonth()->toDateString(),
                'contract_end_date' => now()->addMonths(2)->toDateString(),
            ]);
        } else {
            ContractorContract::create([
                'employee_id' => $contractorEmp->employee_id,
                'contract_number' => 'CON-XLSX-777',
                'weekly_hours' => 14,
                'contract_start_date' => now()->subMonth()->toDateString(),
                'contract_end_date' => now()->addMonths(2)->toDateString(),
            ]);
        }

        $decisionsExportRole = AppRole::create([
            'role_code' => 'DEC_EXP_'.Str::upper(Str::random(4)),
            'role_name' => 'تصدير قرارات فقط',
            'default_scope_level' => 'faculty',
            'default_scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $permIds = AppPermission::whereIn('permission_code', ['reports.view', 'decisions.export'])
            ->pluck('permission_id')
            ->all();
        $decisionsExportRole->permissions()->sync($permIds);

        $user = AppUser::create([
            'username' => 'dec_exp_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $user->roles()->sync([$decisionsExportRole->role_id]);
        $this->actingAsAppUser($user->fresh(['roles.permissions']));

        $this->get(route('reports.contractors'))
            ->assertOk()
            ->assertSee('data-excel-export', false)
            ->assertDontSee('fa-file-csv', false);

        // صلاحية decisions.export تسمح بتصدير المتعاقدين فقط، لا الكشف ولا التقرير المخصص
        $this->get(route('reports.export', ['type' => 'roster_19', 'format' => 'xlsx']))->assertForbidden();
        $this->get(route('reports.export', ['type' => 'custom_builder', 'format' => 'xlsx']))->assertForbidden();

        $response = $this->get(route('reports.export', [
            'type' => 'contractors',
            'format' => 'xlsx',
            'contract_status' => 'active',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
        ]));

        $response->assertOk();
        $response->assertHeader('X-Export-Row-Count', '1');
        $this->assertStringContainsString('uas_contractors_', (string) $response->headers->get('Content-Disposition'));

        $parsedRows = app(XlsxSpreadsheetService::class)->parseSpreadsheetRows(
            $response->baseResponse->getFile()->getPathname(),
            'xlsx'
        );

        $this->assertStringContainsString('تقرير عقود المتعاقدين', $parsedRows[0][0] ?? '');
        $this->assertStringContainsString('حالة العقد: نشط', $parsedRows[1][0] ?? '');
        $this->assertCount(9, $parsedRows[2] ?? []);
        $flatContent = implode(' ', array_map(static fn (array $r): string => implode(' ', $r), $parsedRows));
        $this->assertStringContainsString('CON-XLSX-777', $flatContent);
        $this->assertStringContainsString('أ. متعاقد تصدير الإكسل', $flatContent);
    }

    public function test_roster_19_xlsx_supports_explicit_columns_and_masks_pii_without_employees_view(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. كادر محمي في الإكسل',
            'national_id' => '9876543210',
        ], 'academic');

        $role = AppRole::create([
            'role_code' => 'RPT_XLSX_'.Str::upper(Str::random(4)),
            'role_name' => 'تصدير تقارير فقط',
            'default_scope_level' => 'faculty',
            'default_scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'allowed_staff_types' => ['all'],
        ]);
        $permIds = AppPermission::whereIn('permission_code', ['reports.view', 'reports.export'])
            ->pluck('permission_id')
            ->all();
        $role->permissions()->sync($permIds);

        $user = AppUser::create([
            'username' => 'rpt_xlsx_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $user->roles()->sync([$role->role_id]);
        $this->actingAsAppUser($user->fresh(['roles.permissions']));

        $response = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'xlsx',
            'columns' => ['full_name_ar', 'national_id'],
        ]));

        $response->assertOk();
        $parsedRows = app(XlsxSpreadsheetService::class)->parseSpreadsheetRows(
            $response->baseResponse->getFile()->getPathname(),
            'xlsx'
        );

        $this->assertSame(['الرقم الوطني', 'الاسم الرباعي'], $parsedRows[0] ?? []);
        $flatContent = implode(' ', array_map(static fn (array $r): string => implode(' ', $r), $parsedRows));
        $this->assertStringContainsString('أ. كادر محمي في الإكسل', $flatContent);
        $this->assertStringNotContainsString('9876543210', $flatContent);
        $this->assertStringContainsString((string) EncryptionAtRestService::maskIdentifier('9876543210'), $flatContent);
    }

    public function test_csv_export_is_completely_removed_and_only_three_reports_export_xlsx(): void
    {
        $this->actingAsSuperAdmin();

        foreach (['roster_19', 'custom_builder', 'contractors'] as $type) {
            $this->get(route('reports.export', [
                'type' => $type,
                'format' => 'csv',
            ]))->assertNotFound();
        }

        foreach (['matrices', 'decisions', 'individual'] as $blockedType) {
            $this->get(route('reports.export', [
                'type' => $blockedType,
                'format' => 'xlsx',
            ]))->assertNotFound();
        }

        $this->get(route('reports.export', [
            'type' => 'roster_19',
            'format' => 'pdf',
        ]))->assertNotFound();

        $this->get(route('reports.index', ['type' => 'matrices']))
            ->assertOk()
            ->assertDontSee('data-excel-export', false)
            ->assertDontSee('fa-file-csv', false);
    }
}
