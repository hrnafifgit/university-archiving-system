<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CustomReportMaskedColumnsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_custom_builder_renders_top_checkbox_bar_and_removes_masking_mechanism(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار صناديق الأعمدة',
        ]);

        $response = $this->get(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
        ]));

        $response->assertOk();
        $html = $response->getContent();

        // جميع الأعمدة الـ 36 متوفرة كصناديق اختيار موزعة على 5 تبويبات حزم مع 9 محددة افتراضياً
        $this->assertStringContainsString('id="custom-columns-selector-bar"', $html);
        $this->assertSame(5, substr_count($html, 'data-custom-col-group-tab="'));
        $this->assertSame(5, substr_count($html, 'data-custom-col-group-panel="'));
        $this->assertStringContainsString('البيانات الشخصية', $html);
        $this->assertStringContainsString('التعيين والموقع', $html);
        $this->assertStringContainsString('المؤهلات والتخصص', $html);
        $this->assertStringContainsString('القرارات والمرفقات', $html);
        $this->assertStringContainsString('العقود', $html);
        $this->assertSame(36, substr_count($html, 'data-custom-col-checkbox="'));
        $this->assertStringContainsString('9 / 36', $html);
        $this->assertStringContainsString('data-custom-cols-select-all', $html);
        $this->assertStringContainsString('data-custom-cols-reset-default', $html);

        // تباين الهيدر الرسمي مطابق لتقرير الكشف
        $this->assertStringContainsString('<thead class="bg-primary text-white font-bold sticky top-0 z-10 select-none">', $html);

        // إزالة آلية التمويه وأيقونات العين القديمة بالكامل
        $this->assertStringNotContainsString('data-col-mask-btn', $html);
        $this->assertStringNotContainsString('is-col-masked', $html);
        $this->assertStringNotContainsString('data-masked-cols', $html);
        $this->assertStringNotContainsString('custom-builder-masked-input', $html);
        $this->assertStringNotContainsString('custom-columns-popover', $html);
        $this->assertStringNotContainsString('custom-masked-cols-bar', $html);
        $this->assertStringNotContainsString('fa-eye-slash', $html);

        // بيئة ورقة A4 أفقية مع التقريب والتبعيد (بدون أزرار التقريب في الهيدر)
        $this->assertStringContainsString('id="report-preview-container"', $html);
        $this->assertStringContainsString('id="a4-zoom-sizer"', $html);
        $this->assertStringContainsString('id="a4-paper"', $html);
        $this->assertStringContainsString('a4-landscape-sheet', $html);
        $this->assertStringNotContainsString('id="report-zoom-controls"', $html);
        $this->assertStringNotContainsString('id="zoom-percentage-badge"', $html);
        $this->assertStringContainsString('data-result-count', $html);
    }

    public function test_custom_builder_shows_checked_columns_and_hides_unchecked_columns(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. موظف اختبار الصناديق',
        ]);

        $response = $this->get(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'columns' => ['serial', 'employee_number', 'full_name_ar', 'phone_number', 'nonexistent_col'],
        ]));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('4 / 36', $html);
        $this->assertStringNotContainsString('nonexistent_col', $html);
        $this->assertStringContainsString($employee->full_name_ar, $html);

        // الأعمدة المحددة ظاهرة بدون صنف hidden
        $this->assertMatchesRegularExpression('/<th[^>]*data-col-key="full_name_ar"[^>]*class="(?![^"]*\bhidden\b)[^"]*"/', $html);
        $this->assertMatchesRegularExpression('/<th[^>]*data-col-key="phone_number"[^>]*class="(?![^"]*\bhidden\b)[^"]*"/', $html);
        $this->assertMatchesRegularExpression('/<td[^>]*data-col-key="phone_number"[^>]*class="(?![^"]*\bhidden\b)[^"]*"/', $html);

        // الأعمدة غير المحددة مخفية بصنف hidden
        $this->assertMatchesRegularExpression('/<th[^>]*data-col-key="national_id"[^>]*class="[^"]*\bhidden\b[^"]*"/', $html);
        $this->assertMatchesRegularExpression('/<td[^>]*data-col-key="national_id"[^>]*class="[^"]*\bhidden\b[^"]*"/', $html);
        $this->assertMatchesRegularExpression('/<th[^>]*data-col-key="faculty"[^>]*class="[^"]*\bhidden\b[^"]*"/', $html);
    }

    public function test_roster_and_matrices_share_unified_zoom_environment_and_ajax_print_preserve_columns(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. موظف التقريب الشامل',
        ]);

        foreach (['roster_19', 'matrices'] as $tab) {
            $tabHtml = $this->get(route('reports.index', ['type' => $tab]))
                ->assertOk()
                ->getContent();
            $this->assertStringContainsString('id="report-preview-container"', $tabHtml, "Missing zoom container on {$tab}");
            $this->assertStringContainsString('id="a4-zoom-sizer"', $tabHtml, "Missing zoom sizer on {$tab}");
            $this->assertStringContainsString('a4-landscape-sheet', $tabHtml, "Missing A4 landscape sheet on {$tab}");
            $this->assertStringNotContainsString('id="report-zoom-controls"', $tabHtml, "Unexpected zoom toolbar on {$tab}");
        }

        // AJAX والطباعة يحافظان على الأعمدة المختارة
        $ajaxResponse = $this->getJson(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'columns' => ['serial', 'full_name_ar', 'faculty'],
            'ajax' => 1,
            'page' => 1,
        ]))->assertOk();

        $ajaxHtml = (string) $ajaxResponse->json('html');
        $this->assertMatchesRegularExpression('/<td[^>]*data-col-key="faculty"[^>]*class="(?![^"]*\bhidden\b)[^"]*"/', $ajaxHtml);
        $this->assertMatchesRegularExpression('/<td[^>]*data-col-key="national_id"[^>]*class="[^"]*\bhidden\b[^"]*"/', $ajaxHtml);
        $this->assertStringContainsString($employee->full_name_ar, $ajaxHtml);

        $printHtml = $this->get(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'columns' => ['serial', 'full_name_ar'],
            'print' => 1,
        ]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<td[^>]*data-col-key="full_name_ar"[^>]*class="(?![^"]*\bhidden\b)[^"]*"/', $printHtml);
        $this->assertMatchesRegularExpression('/<td[^>]*data-col-key="faculty"[^>]*class="[^"]*\bhidden\b[^"]*"/', $printHtml);
    }

    public function test_roster_and_custom_builder_paginate_30_initially_then_20_per_scroll(): void
    {
        $this->actingAsSuperAdmin();

        foreach (['roster_19', 'custom_builder'] as $type) {
            $page1 = $this->getJson(route('reports.index', ['type' => $type, 'ajax' => 1, 'page' => 1]))->assertOk();
            $page1Rows = substr_count((string) $page1->json('html'), '<tr');
            $this->assertSame(30, $page1Rows, "Expected 30 rows on page 1 for {$type}");
            $this->assertSame(30, (int) $page1->json('loadedCount'), "Expected loadedCount=30 on page 1 for {$type}");
            $this->assertSame(2, (int) $page1->json('nextPage'), "Expected nextPage=2 on page 1 for {$type}");
            $this->assertTrue((bool) $page1->json('hasMore'), "Expected hasMore=true on page 1 for {$type}");

            $page2 = $this->getJson(route('reports.index', ['type' => $type, 'ajax' => 1, 'page' => 2]))->assertOk();
            $page2Rows = substr_count((string) $page2->json('html'), '<tr');
            $this->assertSame(20, $page2Rows, "Expected 20 rows on page 2 for {$type}");
            $this->assertSame(50, (int) $page2->json('loadedCount'), "Expected loadedCount=50 on page 2 for {$type}");
            $this->assertSame(3, (int) $page2->json('nextPage'), "Expected nextPage=3 on page 2 for {$type}");

            $page3 = $this->getJson(route('reports.index', ['type' => $type, 'ajax' => 1, 'page' => 3]))->assertOk();
            $page3Rows = substr_count((string) $page3->json('html'), '<tr');
            $this->assertSame(20, $page3Rows, "Expected 20 rows on page 3 for {$type}");
            $this->assertSame(70, (int) $page3->json('loadedCount'), "Expected loadedCount=70 on page 3 for {$type}");
            $this->assertSame(4, (int) $page3->json('nextPage'), "Expected nextPage=4 on page 3 for {$type}");

            // التحقق من استمرارية الترقيم التسلسلي بدون تكرار أو قفز
            $this->assertMatchesRegularExpression('/>\s*30\s*</', (string) $page1->json('html'));
            $this->assertMatchesRegularExpression('/>\s*31\s*</', (string) $page2->json('html'));
            $this->assertMatchesRegularExpression('/>\s*50\s*</', (string) $page2->json('html'));
            $this->assertMatchesRegularExpression('/>\s*51\s*</', (string) $page3->json('html'));
            $this->assertMatchesRegularExpression('/>\s*70\s*</', (string) $page3->json('html'));
        }
    }
}
