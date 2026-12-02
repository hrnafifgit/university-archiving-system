<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class EndToEndScreensAndRtlTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_core_screens_render_rtl_without_external_cdn_links_and_support_print(): void
    {
        // 1. فحص تضمين أصول Vite الفعلية (بدون CDN خارجي) على شاشات الزوار
        if (file_exists(public_path('build/manifest.json'))) {
            $this->withVite();
        }

        foreach (['login', 'register'] as $guestRoute) {
            $resp = $this->get(route($guestRoute))->assertStatus(200);
            $html = $resp->getContent();

            $this->assertStringContainsString('lang="ar"', $html);
            $this->assertStringContainsString('dir="rtl"', $html);
            $this->assertStringNotContainsString('fonts.googleapis.com', $html);
            $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html);
            $this->assertStringNotContainsString('fonts.bunny.net', $html);

            if (file_exists(public_path('build/manifest.json'))) {
                $this->assertStringContainsString('build/assets/app-', $html);
            }
        }

        // 2. فحص جميع شاشات النظام المصادق عليها والتقارير الرسمية والطباعة RTL
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ.د. اختبار الواجهات '.Str::upper(Str::random(4)),
        ], 'academic');

        $screens = [
            route('dashboard'),
            route('employees.index'),
            route('employees.create'),
            route('employees.show', $emp->employee_id),
            route('employees.import.index'),
            route('decisions.index'),
            route('archive.index'),
            route('change_requests.index'),
            route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]),
            route('reports.index', ['type' => 'roster_19']),
            route('reports.index', ['type' => 'custom_builder']),
            route('reports.index', ['type' => 'matrices', 'matrix' => 'eh2']),
            route('master_data.index'),
            route('users.index'),
            route('audit_logs.index'),
            route('maintenance.backups.index'),
        ];

        foreach ($screens as $url) {
            $resp = $this->get($url)->assertStatus(200);
            $html = $resp->getContent();

            $this->assertStringContainsString('lang="ar"', $html, "Missing lang=ar on {$url}");
            $this->assertStringContainsString('dir="rtl"', $html, "Missing dir=rtl on {$url}");
            $this->assertStringContainsString('header-alerts-popover', $html, "Missing alert popover on {$url}");
            $this->assertStringNotContainsString('fonts.googleapis.com', $html, "Unexpected external Google Fonts on {$url}");
            $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html, "Unexpected external CDN on {$url}");
        }

        // 3. التحقق من خصائص الطباعة RTL في تقارير الحالة والكشف الـ 19
        $rosterHtml = $this->get(route('reports.index', ['type' => 'roster_19']))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('print:hidden', $rosterHtml);
        $this->assertStringContainsString('كشف بيانات الكادر التدريسي في الجامعة', $rosterHtml);
        $this->assertStringContainsString($emp->full_name_ar, $rosterHtml);

        $individualHtml = $this->get(route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('جامعة إب', $individualHtml);
        $this->assertStringContainsString('individual-mobile-summary', $individualHtml);

        $dashboardHtml = $this->get(route('dashboard'))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('system-role-footer', $dashboardHtml);
        $this->assertStringContainsString('pjaxNavigate', $dashboardHtml);
        $this->assertStringContainsString('pjax-page-scripts', $dashboardHtml);
        $this->assertStringContainsString('مدير النظام', $dashboardHtml);
        $this->assertStringContainsString('contain: layout style', $dashboardHtml);
        $this->assertStringContainsString('data-summary-url', $dashboardHtml);
        $this->assertStringNotContainsString('thead:not([class*="text-white"])', $dashboardHtml);
        foreach (['bg-[#244c6b] text-white', 'bg-[#1c6b82] text-white', 'bg-[#5c467d] text-white', 'bg-[#4d6637] text-white', 'bg-[#6b582b] text-white', 'bg-[#783636] text-white'] as $starHeaderCls) {
            $this->assertStringContainsString($starHeaderCls, $dashboardHtml);
        }

        $star1Html = $this->get(route('reports.index', ['type' => 'matrices', 'matrix' => 'star1']))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('الموقف الوظيفي', $star1Html);
        $this->assertStringContainsString('الحالة بكشف الراتب', $star1Html);

        $matrixHtml = $this->get(route('reports.index', ['type' => 'matrices', 'matrix' => 'eh2']))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('submenu-reports-matrices', $matrixHtml);
        $this->assertStringNotContainsString('btn-view-both', $matrixHtml);
        $this->assertStringContainsString('matrix-table-container', $matrixHtml);
        $this->assertStringContainsString('matrix-chart-container', $matrixHtml);

        $empShowHtml = $this->get(route('employees.show', $emp->employee_id))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringNotContainsString('min-w-[500px]', $empShowHtml);
        $this->assertStringContainsString('cards-all-documents', $empShowHtml);

        $masterHtml = $this->get(route('master_data.index'))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('md-mobile-tab-select', $masterHtml);

        // 4. فحص الاستجابة الثنائية للأجاكس (ديسكتوب + بطاقات الهاتف)
        $this->getJson(route('employees.index', ['ajax' => 1]))
            ->assertStatus(200)
            ->assertJsonStructure(['html', 'mobile_html', 'nextPage', 'hasMore', 'loadedCount', 'total']);
        $this->getJson(route('audit_logs.index', ['ajax' => 1]))
            ->assertStatus(200)
            ->assertJsonStructure(['html', 'mobile_html', 'nextPage', 'hasMore', 'loadedCount', 'total']);

        // 4.5. فحص استجابة PJAX الجزئية السريعة ومنع تكرار نافذة التنبيهات
        $this->assertSame(1, substr_count($dashboardHtml, 'id="header-alerts-popover"'));
        foreach ([route('employees.index'), route('audit_logs.index'), route('reports.index')] as $pjaxUrl) {
            $pjaxResp = $this->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-Pjax-Partial' => '1',
            ])->get($pjaxUrl)->assertStatus(200);
            $pjaxHtml = $pjaxResp->getContent();
            $this->assertStringContainsString('id="system-main-container"', $pjaxHtml);
            $this->assertStringContainsString('id="system-sidebar-nav"', $pjaxHtml);
            $this->assertStringNotContainsString('id="header-alerts-popover"', $pjaxHtml);
        }

        // 5. فحص دورة تسجيل الخروج الكاملة (إلغاء الجلسة وإعادة التوجيه للدخول)
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
