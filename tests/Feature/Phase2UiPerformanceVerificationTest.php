<?php

namespace Tests\Feature;

use App\Models\AcademicStaff;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2UiPerformanceVerificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_alerts_summary_endpoint_enforces_auth_scope_and_is_non_blocking_on_shell(): void
    {
        $this->getJson(route('alerts.summary'))->assertStatus(401);

        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'م. تنبيه كلية أ '.$suffix,
        ], 'hourly');
        ContractorContract::create([
            'employee_id' => $empA->employee_id,
            'contract_number' => 'CON-UI-A-'.$suffix,
            'weekly_hours' => 8,
            'contract_start_date' => now()->subMonth()->toDateString(),
            'contract_end_date' => now()->addDays(4)->toDateString(),
        ]);

        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => 'م. تنبيه كلية ب '.$suffix,
        ], 'hourly');
        ContractorContract::create([
            'employee_id' => $empB->employee_id,
            'contract_number' => 'CON-UI-B-'.$suffix,
            'weekly_hours' => 8,
            'contract_start_date' => now()->subMonth()->toDateString(),
            'contract_end_date' => now()->addDays(4)->toDateString(),
        ]);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        $dashResp = $this->get(route('dashboard'))->assertStatus(200);
        $dashHtml = $dashResp->getContent();
        $this->assertStringContainsString('data-summary-url="'.route('alerts.summary').'"', $dashHtml);
        $this->assertStringNotContainsString($empA->full_name_ar, $dashHtml);
        $this->assertStringNotContainsString($empB->full_name_ar, $dashHtml);

        $summaryResp = $this->getJson(route('alerts.summary'))
            ->assertStatus(200)
            ->assertJsonStructure(['alerts', 'unread_count', 'dismissed_count', 'scanned_at']);

        $alertsJson = (string) json_encode($summaryResp->json('alerts'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($empA->full_name_ar, $alertsJson);
        $this->assertStringNotContainsString($empB->full_name_ar, $alertsJson);

        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $empA);
        $this->actingAsAppUser($selfUser);

        $selfSummary = $this->getJson(route('alerts.summary'))
            ->assertStatus(200)
            ->assertJsonStructure(['alerts', 'unread_count', 'dismissed_count', 'scanned_at']);
        $selfAlerts = collect($selfSummary->json('alerts'));
        $this->assertNotNull($selfAlerts->firstWhere('employee_id', $empA->employee_id));
        $this->assertNull($selfAlerts->firstWhere('category', 'payroll'));
        $this->assertNull($selfAlerts->firstWhere('employee_id', $empB->employee_id));
    }

    public function test_roster_19_and_custom_builder_paginate_at_50_and_only_staff_csv_exports(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));
        $activeStatusId = EmploymentStatus::where('is_active_status', true)->value('employment_status_id');

        for ($i = 1; $i <= 55; $i++) {
            $padded = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $emp = Employee::create([
                'employee_number' => "PAG-{$suffix}-{$padded}",
                'full_name_ar' => "د. فحص الترقيم {$padded} {$suffix}",
                'gender' => 'male',
                'first_appointment_date' => '2022-01-01',
            ]);

            AcademicStaff::create([
                'employee_id' => $emp->employee_id,
                'academic_appointment_date' => '2022-01-01',
            ]);

            EmploymentRecord::create([
                'employee_id' => $emp->employee_id,
                'employment_status_id' => $activeStatusId,
                'start_date' => '2022-01-01',
            ]);

            EmployeeUnitAssignment::create([
                'employee_id' => $emp->employee_id,
                'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
                'start_date' => '2022-01-01',
                'is_primary_unit' => true,
            ]);
        }

        $facultyId = $org['facultyA']->organizational_unit_id;
        $firstName = "د. فحص الترقيم 001 {$suffix}";
        $eleventhName = "د. فحص الترقيم 011 {$suffix}";
        $fiftyFirstName = "د. فحص الترقيم 051 {$suffix}";
        $fiftyFifthName = "د. فحص الترقيم 055 {$suffix}";

        // 1. roster_19 على الشاشة يستخدم تمرير 10 سجلات لكل دفعة
        $rosterPage1 = $this->get(route('reports.index', [
            'type' => 'roster_19',
            'faculty_id' => $facultyId,
        ]))->assertStatus(200)->getContent();

        $this->assertStringContainsString('data-has-more="1"', $rosterPage1);
        $this->assertStringContainsString('print=1&amp;autoprint=1', $rosterPage1);
        $this->assertStringContainsString($firstName, $rosterPage1);
        $this->assertStringNotContainsString($eleventhName, $rosterPage1);
        $this->assertStringNotContainsString($fiftyFifthName, $rosterPage1);

        $rosterAjax2 = $this->getJson(route('reports.index', [
            'type' => 'roster_19',
            'faculty_id' => $facultyId,
            'ajax' => 1,
            'page' => 2,
        ]))->assertStatus(200);

        $rosterAjax2->assertJsonPath('hasMore', true)->assertJsonPath('total', 55);
        $rosterPage2Html = (string) $rosterAjax2->json('html');
        $this->assertStringContainsString('>11</td>', $rosterPage2Html);
        $this->assertStringContainsString($eleventhName, $rosterPage2Html);
        $this->assertStringNotContainsString($firstName, $rosterPage2Html);

        // وضع الطباعة يعرض كافة الـ 55 سجلاً دون ترقيم
        $rosterPrint = $this->get(route('reports.index', [
            'type' => 'roster_19',
            'faculty_id' => $facultyId,
            'print' => 1,
        ]))->assertStatus(200)->getContent();

        $this->assertStringContainsString($firstName, $rosterPrint);
        $this->assertStringContainsString($fiftyFirstName, $rosterPrint);
        $this->assertStringContainsString($fiftyFifthName, $rosterPrint);
        $this->assertStringContainsString('data-has-more="0"', $rosterPrint);
        $this->assertStringContainsString('data-print-url=""', $rosterPrint);

        // 2. custom_builder على الشاشة يستخدم تمرير 10 سجلات مع إجمالي 55
        $customPage1 = $this->get(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $facultyId,
        ]))->assertStatus(200)->getContent();

        $this->assertStringContainsString('data-has-more="1"', $customPage1);
        $this->assertStringContainsString('print=1&amp;autoprint=1', $customPage1);
        $this->assertStringContainsString($firstName, $customPage1);
        $this->assertStringNotContainsString($fiftyFifthName, $customPage1);

        $customAjax6 = $this->getJson(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $facultyId,
            'ajax' => 1,
            'page' => 6,
        ]))->assertStatus(200);

        $customAjax6->assertJsonPath('hasMore', false)->assertJsonPath('total', 55);
        $this->assertStringContainsString($fiftyFifthName, (string) $customAjax6->json('html'));

        $customPrint = $this->get(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $facultyId,
            'print' => 1,
        ]))->assertStatus(200)->getContent();

        $this->assertStringContainsString($firstName, $customPrint);
        $this->assertStringContainsString($fiftyFifthName, $customPrint);

        $this->get(route('reports.export', [
            'type' => 'custom_builder',
            'faculty_id' => $facultyId,
            'format' => 'csv',
        ]))->assertNotFound();

        $exportResp = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'faculty_id' => $facultyId,
            'format' => 'csv',
        ]))->assertStatus(200);
        $csvContent = $exportResp->streamedContent();
        $this->assertStringContainsString($firstName, $csvContent);
        $this->assertStringContainsString($fiftyFifthName, $csvContent);
    }

    public function test_phase2_screens_retain_csp_nonces_and_optimized_shell_invariants(): void
    {
        $this->actingAsSuperAdmin();

        $chartFreeScreens = [
            route('employees.index'),
            route('archive.index'),
            route('master_data.index'),
            route('users.index'),
            route('change_requests.index'),
            route('decisions.create'),
            route('reports.index', ['type' => 'roster_19']),
        ];

        $allScreens = array_merge([
            route('dashboard'),
            route('reports.index', ['type' => 'matrices', 'matrix' => 'star1']),
        ], $chartFreeScreens);

        foreach ($allScreens as $url) {
            $resp = $this->get($url)->assertStatus(200);
            $csp = (string) $resp->headers->get('Content-Security-Policy');
            preg_match("/'nonce-([^']+)'/", $csp, $match);
            $nonce = $match[1] ?? '';
            $this->assertNotSame('', $nonce, "Missing CSP nonce on {$url}");

            $html = $resp->getContent();
            $this->assertStringContainsString('<meta name="csp-nonce" content="'.$nonce.'">', $html);

            preg_match_all('/<script\b([^>]*)>/i', $html, $scriptTags);
            foreach ($scriptTags[1] as $attrs) {
                if (preg_match('/type\s*=\s*["\']application\/json["\']/i', $attrs)) {
                    continue;
                }
                $this->assertStringContainsString('nonce="'.$nonce.'"', $attrs, "Script tag missing CSP nonce on {$url}: <script{$attrs}>");
            }

            $this->assertStringNotContainsString('*::-webkit-scrollbar', $html, "Unexpected global scrollbar rule on {$url}");
            $this->assertStringNotContainsString('body.sidebar-is-collapsed', $html, "Unexpected body.sidebar-is-collapsed selector on {$url}");
            $this->assertStringNotContainsString("document.body.classList.toggle('sidebar-is-collapsed')", $html, "Sidebar toggle must target #system-sidebar-slot on {$url}");
            $this->assertStringContainsString("localStorage.getItem('uas_mobile_sidebar_hidden') !== 'false'", $html, "Mobile sidebar should default to hidden on {$url}");
            $this->assertStringContainsString('contain: layout style;', (string) file_get_contents(resource_path('css/layout.css')), 'Missing layout/style containment rule in resources/css/layout.css');

            if ($url === route('decisions.create')) {
                $this->assertStringContainsString('window.__uasDecisionCreateBound', (string) file_get_contents(resource_path('js/pages/decision-create.js')));
            }

            if (! in_array($url, [route('employees.index'), route('users.index')], true)) {
                $this->assertStringNotContainsString('backdrop-blur-xs', $html, "Unexpected backdrop-blur-xs on {$url}");
            }

            if (in_array($url, $chartFreeScreens, true)) {
                $this->assertStringNotContainsString('chart.umd.min.js', $html, "Chart.js should not load on non-chart screen {$url}");
            }
        }
    }
}
