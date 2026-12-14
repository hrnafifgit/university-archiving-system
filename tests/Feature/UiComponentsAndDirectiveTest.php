<?php

namespace Tests\Feature;

use App\Models\AppUser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class UiComponentsAndDirectiveTest extends TestCase
{
    use DatabaseTransactions;

    public function test_perm_blade_directive_and_can_current_respect_permissions(): void
    {
        $this->actingAsSuperAdmin();
        $this->assertTrue(AppUser::canCurrent('employees.view'));
        $this->assertTrue(AppUser::canCurrent('archive.create|archive.update'));

        $renderedAdmin = Blade::render("@perm('employees.update')\nALLOWED\n@else\nDENIED\n@endperm");
        $this->assertSame('ALLOWED', trim($renderedAdmin));

        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $selfUser = $this->actingAsAppUser(
            $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $emp)
        );
        request()->attributes->set('auth_user', $selfUser);

        $this->assertFalse(AppUser::canCurrent('employees.delete'));
        $renderedSelf = Blade::render("@perm('employees.delete')\nALLOWED\n@else\nDENIED\n@endperm");
        $this->assertSame('DENIED', trim($renderedSelf));
    }

    public function test_unified_button_and_form_components_render_correctly(): void
    {
        $btnHtml = Blade::render('<x-button variant="primary" size="sm" icon="fa-solid fa-check">حفظ</x-button>');
        $this->assertStringContainsString('<button type="button"', $btnHtml);
        $this->assertStringContainsString('bg-primary', $btnHtml);
        $this->assertStringContainsString('fa-solid fa-check', $btnHtml);
        $this->assertStringContainsString('حفظ', $btnHtml);

        $payload = '{"id":"doc-1","title":"A & B"}';
        $jsonButtonHtml = Blade::render(
            '<x-button :data-payload="$payload">تعديل</x-button>',
            ['payload' => $payload]
        );
        $this->assertStringContainsString('data-payload="{&quot;id&quot;:&quot;doc-1&quot;,&quot;title&quot;:&quot;A &amp; B&quot;}"', $jsonButtonHtml);

        $linkBtnHtml = Blade::render('<x-button href="/employees" variant="secondary" size="xs">عرض</x-button>');
        $this->assertStringContainsString('<a href="/employees"', $linkBtnHtml);
        $this->assertStringContainsString('border-slate-300', $linkBtnHtml);

        $inputHtml = Blade::render('<x-form.input name="full_name_ar" label="الاسم" required value="أحمد" />');
        $this->assertStringContainsString('for="full_name_ar"', $inputHtml);
        $this->assertStringContainsString('name="full_name_ar"', $inputHtml);
        $this->assertStringContainsString('value="أحمد"', $inputHtml);
        $this->assertStringContainsString('*', $inputHtml);

        $selectHtml = Blade::render('<x-form.select name="status" label="الحالة" placeholder="-- اختر --" :options="[\'1\' => \'نشط\']" selected="1" />');
        $this->assertStringContainsString('<select', $selectHtml);
        $this->assertStringContainsString('نشط', $selectHtml);
        $this->assertStringContainsString('selected', $selectHtml);
    }

    public function test_authenticated_screens_render_confirm_modal_and_data_table_without_inline_confirm(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        $screens = [
            route('employees.index'),
            route('employees.show', $emp->employee_id),
            route('employees.import.index'),
            route('decisions.index'),
            route('decisions.create'),
            route('archive.index'),
            route('change_requests.index'),
            route('audit_logs.index'),
            route('users.index'),
            route('alerts.index'),
            route('master_data.index'),
            route('maintenance.system.index'),
            route('maintenance.backups.index'),
            route('account.show'),
        ];

        foreach ($screens as $url) {
            $html = $this->get($url)->assertStatus(200)->getContent();
            $this->assertStringContainsString('id="systemConfirmModal"', $html, "Missing systemConfirmModal on {$url}");
        }

        $employeesHtml = $this->get(route('employees.index'))->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('id="top-bulk-transfer-btn"', $employeesHtml);
        $this->assertStringNotContainsString('id="bulkTransferModal"', $employeesHtml);
        $this->assertStringNotContainsString('id="top-bulk-status-btn"', $employeesHtml);
        $this->assertStringNotContainsString('id="employees-bulk-bar"', $employeesHtml);

        $usersHtml = $this->get(route('users.index'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('id="tab-btn-users"', $usersHtml);
        $this->assertStringContainsString('id="tab-btn-matrix"', $usersHtml);
        $this->assertStringContainsString('>الصلاحيات</span>', $usersHtml);
        $this->assertStringNotContainsString('placeholder="بحث بالاسم أو الكادر..."', $usersHtml);
        $this->assertStringNotContainsString('grid-cols-2 sm:inline-flex', $usersHtml);
        $this->assertStringContainsString('data-user="', $usersHtml);
        $this->assertStringNotContainsString('@json($projectUserPayload($u))', $usersHtml);

        $decisionsHtml = $this->get(route('decisions.index'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('id="decisions-scroll-container"', $decisionsHtml);
        $this->assertStringContainsString('data-infinite-scroll', $decisionsHtml);
        $this->assertStringNotContainsString('onsubmit="return confirm(', $decisionsHtml);
    }

    public function test_account_and_alert_controls_use_the_shared_reference_header(): void
    {
        $this->actingAsSuperAdmin();

        $html = $this->get(route('dashboard'))->assertStatus(200)->getContent();

        $this->assertSame(1, substr_count($html, 'id="header-alerts-popover"'));
        $this->assertStringContainsString('data-summary-url="'.route('alerts.summary').'"', $html);
        $this->assertStringContainsString('aria-controls="header-alerts-popover"', $html);
        $this->assertStringContainsString('الملف الشخصي', $html);
        $this->assertStringContainsString('ضبط الحساب', $html);
        $this->assertStringContainsString('عرض الكل', $html);
        $this->assertStringContainsString('تسجيل الخروج', $html);
        $this->assertStringContainsString('يتم تحميل التنبيهات عند فتح القائمة', $html);

        $restrictedHeader = Blade::render('<x-header-alerts :showOperationalAlerts="false" />');
        $this->assertStringContainsString('id="header-alerts-popover"', $restrictedHeader);
        $this->assertStringNotContainsString('id="header-alerts-list"', $restrictedHeader);
    }

    public function test_university_logo_renders_origin_relative_path_without_host_poisoning(): void
    {
        Cache::forget('uas_university_logo_path_v2');
        Cache::forget('uas_university_logo_url_v1');

        $logoHtml = Blade::render('<x-university-logo />');
        $this->assertStringContainsString('src="/images/logo.png"', $logoHtml);
        $this->assertStringNotContainsString('http://', $logoHtml);
        $this->assertStringNotContainsString('https://', $logoHtml);

        $loginHtml = $this->get(route('login'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('src="/images/logo.png"', $loginHtml);
    }
}
