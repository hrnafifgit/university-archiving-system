<?php

namespace Tests\Feature;

use App\Models\AppRole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    public function test_security_headers_are_present_on_web_and_api_responses(): void
    {
        $webResp = $this->get(route('login'))->assertStatus(200);
        $webResp->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('X-XSS-Protection', '0');

        $csp = (string) $webResp->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);

        $apiResp = $this->getJson('/api/v1/ping')->assertStatus(200);
        $apiResp->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_magic_bytes_validator_blocks_spoofed_executables_scripts_and_double_extensions(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        // 1. ملف تنفيذي (MZ PE header) مموه كـ .pdf
        $spoofedExePdf = UploadedFile::fake()->createWithContent('malicious.pdf', "MZ\x90\x00\x03\x00\x00\x00\x04\x00");
        $this->post(route('archive.store'), [
            'employee_id'      => $emp->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title'   => 'ملف مشبوه مموه',
            'document_file'    => $spoofedExePdf,
        ])->assertSessionHasErrors('document_file');

        // 2. شيفرة PHP/HTML مموهة كـ .jpg
        $spoofedHtmlJpg = UploadedFile::fake()->createWithContent('avatar.jpg', '<?php system($_GET["c"]); ?><script>alert(1)</script>');
        $this->post(route('employees.documents.store', $emp->employee_id), [
            'document_title' => 'صورة مموهة',
            'document_file'  => $spoofedHtmlJpg,
        ])->assertSessionHasErrors('document_file');

        // 3. امتداد مزدوج خطير shell.php.pdf حتى مع ترويسة PDF
        $doubleExtPdf = UploadedFile::fake()->createWithContent('shell.php.pdf', "%PDF-1.4\n%%EOF\n");
        $this->post(route('decisions.store'), [
            'employee_id'          => $emp->employee_id,
            'decision_type_id'     => $lookups['decType']->decision_type_id,
            'decision_number'      => 'SEC-BAD-01',
            'issue_date'           => '2026-04-01',
            'effective_start_date' => '2026-04-01',
            'decision_file'        => $doubleExtPdf,
        ])->assertSessionHasErrors('decision_file');

        // 4. ملف نصي/HTML مموه كـ .xlsx في مستورد الإكسل
        $spoofedXlsx = UploadedFile::fake()->createWithContent('bad_import.xlsx', '<html><script>alert(1)</script></html>');
        $this->post(route('employees.import.preview'), [
            'excel_file' => $spoofedXlsx,
            'mode'       => 'skip_existing',
        ])->assertSessionHasErrors('excel_file');

        // 5. قبول صورة PNG صالحة فعلياً ببصمتها الثنائية
        $realPng = UploadedFile::fake()->image('valid_scan.png', 40, 40);
        $this->post(route('employees.documents.store', $emp->employee_id), [
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title'   => 'صورة وثيقة سليمة',
            'document_file'    => $realPng,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_password_hygiene_and_login_rate_limiting_are_enforced(): void
    {
        $this->actingAsSuperAdmin();
        $role = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();
        $suffix = Str::lower(Str::random(6));

        // رفض كلمة مرور قصيرة أو أرقام فقط عند إنشاء مستخدم
        $this->post(route('users.store'), [
            'username'    => 'weak_user_' . $suffix,
            'password'    => '12345678',
            'scope_level' => 'self',
            'role_ids'    => [$role->role_id],
        ])->assertSessionHasErrors('password');

        // رفض كلمة مرور ضعيفة عند التسجيل الذاتي
        $this->post(route('register.post'), [
            'full_name_ar'          => 'مستخدم كلمة ضعيفة',
            'username'              => 'weak_reg_' . $suffix,
            'password'              => '123456',
            'password_confirmation' => '123456',
            'gender'                => 'male',
        ])->assertSessionHasErrors('password');

        // تفعيل تقييد المحاولات المتكررة (Rate Limiting) على تسجيل الدخول (6 محاولات/دقيقة)
        $targetUser = 'brute_' . $suffix;
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('login.post'), [
                'username' => $targetUser,
                'password' => 'wrongpass123',
            ])->assertStatus(302);
        }

        $this->post(route('login.post'), [
            'username' => $targetUser,
            'password' => 'wrongpass123',
        ])->assertStatus(429);
    }
}
