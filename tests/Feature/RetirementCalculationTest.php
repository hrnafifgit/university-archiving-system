<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Services\OperationalAlertService;
use App\Services\RetirementCalculatorService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RetirementCalculationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_calculates_earliest_retirement_date_for_male_and_female_matching_excel(): void
    {
        $service = app(RetirementCalculatorService::class);
        $ref = Carbon::parse('2026-12-31');

        // ذكر: حد السن (60) أسبق من حد الخدمة (35 سنة)
        $maleAgeFirst = $service->calculate(
            gender: 'ذكر',
            dateOfBirth: Carbon::parse('1966-05-10'),
            serviceStartDate: Carbon::parse('2000-01-01'),
            referenceDate: $ref,
        );
        $this->assertSame(60, $maleAgeFirst['retirement_age']);
        $this->assertSame('2026-05-10', $maleAgeFirst['age_retirement_date']?->toDateString());
        $this->assertSame('2035-01-01', $maleAgeFirst['service_retirement_date']?->toDateString());
        $this->assertSame('2026-05-10', $maleAgeFirst['earliest_retirement_date']?->toDateString());
        $this->assertSame('age', $maleAgeFirst['trigger']);
        $this->assertSame(60, $maleAgeFirst['age_years']);
        $this->assertSame(26, $maleAgeFirst['service_years']);
        $this->assertTrue($maleAgeFirst['is_due']);
        $this->assertSame(RetirementCalculatorService::STATUS_DUE_AUDIT, $maleAgeFirst['check_status']);

        // أنثى: سن التقاعد 55 (أسبق من الذكر بنفس التواريخ بـ 5 سنوات)
        $femaleAgeFirst = $service->calculate(
            gender: 'أنثى',
            dateOfBirth: Carbon::parse('1971-06-15'),
            serviceStartDate: Carbon::parse('2000-01-01'),
            referenceDate: $ref,
        );
        $this->assertSame(55, $femaleAgeFirst['retirement_age']);
        $this->assertSame('2026-06-15', $femaleAgeFirst['age_retirement_date']?->toDateString());
        $this->assertSame('2026-06-15', $femaleAgeFirst['earliest_retirement_date']?->toDateString());
        $this->assertSame('age', $femaleAgeFirst['trigger']);
        $this->assertSame(55, $femaleAgeFirst['age_years']);
        $this->assertSame(RetirementCalculatorService::STATUS_DUE_AUDIT, $femaleAgeFirst['check_status']);

        // حد 35 سنة خدمة أسبق من حد السن
        $serviceFirst = $service->calculate(
            gender: 'male',
            dateOfBirth: Carbon::parse('1975-01-01'),
            serviceStartDate: Carbon::parse('1992-03-01'),
            referenceDate: $ref,
        );
        $this->assertSame('2035-01-01', $serviceFirst['age_retirement_date']?->toDateString());
        $this->assertSame('2027-03-01', $serviceFirst['service_retirement_date']?->toDateString());
        $this->assertSame('2027-03-01', $serviceFirst['earliest_retirement_date']?->toDateString());
        $this->assertSame('service', $serviceFirst['trigger']);
        $this->assertFalse($serviceFirst['is_due']);
        $this->assertSame(RetirementCalculatorService::STATUS_NOT_DUE, $serviceFirst['check_status']);

        // تساوي التاريخين
        $both = $service->calculate(
            gender: 'male',
            dateOfBirth: Carbon::parse('1970-01-01'),
            serviceStartDate: Carbon::parse('1995-01-01'),
            referenceDate: $ref,
        );
        $this->assertSame('2030-01-01', $both['earliest_retirement_date']?->toDateString());
        $this->assertSame('both', $both['trigger']);
    }

    public function test_handles_leap_day_edate_whole_years_datedif_and_missing_inputs(): void
    {
        $service = app(RetirementCalculatorService::class);

        // Feb 29 + 55 years matches Excel EDATE => 2023-02-28; + 60 years => 2028-02-29
        $leapFemale = $service->calculate(
            gender: 'female',
            dateOfBirth: Carbon::parse('1968-02-29'),
            serviceStartDate: Carbon::parse('2000-01-01'),
            referenceDate: Carbon::parse('2023-02-28'),
        );
        $this->assertSame('2023-02-28', $leapFemale['age_retirement_date']?->toDateString());
        $this->assertTrue($leapFemale['is_due']);

        $leapMale = $service->calculate(
            gender: 'male',
            dateOfBirth: Carbon::parse('1968-02-29'),
            serviceStartDate: Carbon::parse('2000-01-01'),
            referenceDate: Carbon::parse('2028-02-28'),
        );
        $this->assertSame('2028-02-29', $leapMale['age_retirement_date']?->toDateString());
        $this->assertFalse($leapMale['is_due']);

        // Complete years only (DATEDIF "Y"): one day shy of 1 year => 0
        $partialYear = $service->calculate(
            gender: 'male',
            dateOfBirth: Carbon::parse('1990-01-01'),
            serviceStartDate: Carbon::parse('2025-12-28'),
            referenceDate: Carbon::parse('2026-12-27'),
        );
        $this->assertSame(0, $partialYear['service_years']);
        $this->assertSame(36, $partialYear['age_years']);

        // Missing service date still computes age date and flags missing data
        $missingService = $service->calculate(
            gender: 'female',
            dateOfBirth: Carbon::parse('1970-01-01'),
            serviceStartDate: null,
            referenceDate: Carbon::parse('2026-12-31'),
        );
        $this->assertSame('2025-01-01', $missingService['earliest_retirement_date']?->toDateString());
        $this->assertTrue($missingService['has_missing_inputs']);
        $this->assertSame(RetirementCalculatorService::STATUS_MISSING_DATA, $missingService['check_status']);

        // Missing reference date
        $missingRef = $service->calculate(
            gender: 'male',
            dateOfBirth: Carbon::parse('1980-01-01'),
            serviceStartDate: Carbon::parse('2005-01-01'),
            referenceDate: null,
        );
        $this->assertSame(RetirementCalculatorService::STATUS_MISSING_REFERENCE, $missingRef['check_status']);
    }

    public function test_employee_accessors_use_unified_retirement_formula(): void
    {
        $org = $this->createOrgHierarchy();
        $female = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'gender' => 'female',
            'date_of_birth' => now()->subYears(56)->toDateString(),
            'first_appointment_date' => now()->subYears(10)->toDateString(),
        ]);

        $expectedDate = $female->date_of_birth->copy()->addMonthsNoOverflow(55 * 12)->toDateString();
        $this->assertSame($expectedDate, $female->retirement_date?->toDateString());
        $this->assertSame(10, $female->service_years);
    }

    public function test_alert_scan_triggers_on_age_limit_for_male_and_female_and_removes_when_corrected(): void
    {
        $org = $this->createOrgHierarchy();
        $ref = Carbon::parse('2026-12-27');

        // أنثى ستبلغ 55 خلال 30 يوماً (خدمة 10 سنوات فقط) => يجب رصد تنبيه
        $femaleApproaching = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار تقاعد أنثى بالسن',
            'gender' => 'female',
            'date_of_birth' => $ref->copy()->addDays(30)->subYears(55)->toDateString(),
            'first_appointment_date' => $ref->copy()->subYears(10)->toDateString(),
        ]);

        // ذكر عمره 55 (لم يبلغ 60 وخدمته 15 سنة) => لا يجب رصد تنبيه
        $maleNotDue = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار ذكر غير مستحق',
            'gender' => 'male',
            'date_of_birth' => $ref->copy()->subYears(55)->toDateString(),
            'first_appointment_date' => $ref->copy()->subYears(15)->toDateString(),
        ]);

        // أنثى بتاريخ ميلاد كبيس (1968-02-29) => بلوغ 55 سنة في 2023-02-28
        $leapFemale = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار سنة كبيسة أنثى',
            'gender' => 'female',
            'date_of_birth' => '1968-02-29',
            'first_appointment_date' => '2000-01-01',
        ]);

        $scanner = app(OperationalAlertService::class);
        $scanner->scanDailyPersistedAlerts($ref);

        $femaleAlert = Alert::where('source_key', 'retirement_35y:'.$femaleApproaching->employee_id)->first();
        $this->assertNotNull($femaleAlert);
        $this->assertSame($ref->copy()->addDays(30)->toDateString(), $femaleAlert->due_date?->toDateString());
        $this->assertStringContainsString('55 سنة', $femaleAlert->title);

        $this->assertNull(Alert::where('source_key', 'retirement_35y:'.$maleNotDue->employee_id)->first());

        $leapAlert = Alert::where('source_key', 'retirement_35y:'.$leapFemale->employee_id)->first();
        $this->assertNotNull($leapAlert);
        $this->assertSame('2023-02-28', $leapAlert->due_date?->toDateString());

        // عند تصحيح تاريخ الميلاد إلى سن أصغر يُحذف التنبيه تلقائياً في الفحص التالي
        $femaleApproaching->update([
            'date_of_birth' => $ref->copy()->subYears(40)->toDateString(),
        ]);
        $scanner->scanDailyPersistedAlerts($ref);

        $this->assertNull(Alert::where('source_key', 'retirement_35y:'.$femaleApproaching->employee_id)->first());
    }

    public function test_manual_alerts_scan_endpoint_refreshes_and_returns_retirement_alert_in_header_bell(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();

        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار جرس النظام 1961',
            'gender' => 'male',
            'date_of_birth' => '1961-01-01',
            'first_appointment_date' => '2005-01-01',
        ]);

        $response = $this->postJson(route('alerts.scan'));
        $response->assertOk();

        $alertKeys = collect($response->json('alerts', []))->pluck('alert_key')->all();
        $this->assertContains('retirement_35y:'.$employee->employee_id, $alertKeys);

        // التأكد من عدم تكرار تنبيهات جدول alerts داخل نافذة تنبيهات الكادر
        $empAlerts = $this->getJson(route('employees.alerts', $employee->employee_id))
            ->assertOk()
            ->json('items', []);
        $retirementRows = collect($empAlerts)->where('alert_type', Alert::TYPE_RETIREMENT_35Y);
        $this->assertCount(1, $retirementRows);
        $this->assertStringContainsString('السبب: بلوغ سن 60 سنة', (string) ($retirementRows->first()['summary'] ?? ''));
    }
}
