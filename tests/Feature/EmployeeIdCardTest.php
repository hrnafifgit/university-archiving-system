<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Support\Code128Svg;
use App\Support\Pdf417Svg;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmployeeIdCardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_employee_show_page_links_id_card_into_status_statement_tab(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. فهد سالم البطاقة',
        ], 'academic');

        $expectedUrl = route('reports.index', [
            'type' => 'individual',
            'employee_id' => $emp->employee_id,
            'view' => 'id_card',
        ]);

        $this->get(route('employees.show', $emp->employee_id))
            ->assertOk()
            ->assertSee($expectedUrl)
            ->assertSee('البطاقة');
    }

    public function test_id_card_renders_inside_individual_reports_tab_with_yemeni_layout_and_barcode(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $empNumber = 'IBB-'.Str::upper(Str::random(6));
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'ياسر صالح علي قاسم',
            'employee_number' => $empNumber,
        ], 'administrative');

        $photoType = DocumentType::where('type_name_ar', 'الصورة الشخصية الرسمية')->firstOrFail();
        $photoDoc = Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $photoType->document_type_id,
            'document_title' => 'الصورة الشخصية',
            'document_date' => now()->toDateString(),
        ]);
        $photoVer = DocumentVersion::create([
            'document_id' => $photoDoc->document_id,
            'version_number' => 1,
            'storage_key' => 'test/photo-'.Str::random(8).'.jpg',
            'original_file_name' => 'photo.jpg',
        ]);

        $response = $this->get(route('reports.index', [
            'type' => 'individual',
            'employee_id' => $emp->employee_id,
            'view' => 'id_card',
            'print' => 1,
        ]));

        $response->assertOk()
            ->assertSee('id-card-sheet-root', false)
            ->assertSee('mod-card mod-card-front', false)
            ->assertSee('mod-card mod-card-back', false)
            ->assertSee('mod-card-wave', false)
            ->assertSee('mod-photo-box', false)
            ->assertSee('mod-qr-box', false)
            ->assertSee('aria-label="QR Code"', false)
            ->assertSee('data-ind-mode-btn="id_card"', false)
            ->assertSee('data-ind-mode-btn="statement"', false)
            ->assertSee('بطاقة وظيفية')
            ->assertDontSee('Staff Card')
            ->assertSee('ياسر صالح علي قاسم')
            ->assertSee('الاسم')
            ->assertSee('الرقم الوظيفي')
            ->assertDontSee('الرقم الوطني')
            ->assertDontSee('mod-lbl-en', false)
            ->assertSee('الوظيفة')
            ->assertSee('جهة العمل')
            ->assertSee($empNumber)
            ->assertSee('images/logo.png', false)
            ->assertSee('تنبيه')
            ->assertSee('هذه البطاقة وثيقة رسمية خاصة بكوادر جامعة إب')
            ->assertSee('mod-front-signs', false)
            ->assertSee('مدير عام الموارد البشرية')
            ->assertSee('رئيس جامعة إب')
            ->assertSee('الإدارة العامة للموارد البشرية')
            ->assertSee(route('archive.preview', $photoVer->document_version_id), false)
            ->assertSee('85.6mm', false)
            ->assertSee('53.98mm', false)
            ->assertSee('shape-rendering="crispEdges"', false)
            ->assertDontSee('PDF417', false)
            ->assertDontSee('id-card-print-hint', false);

        // AJAX partial preview returns the exact same ID card inside the same tab
        $this->get(route('reports.index', [
            'type' => 'individual',
            'partial' => 'preview',
            'employee_id' => $emp->employee_id,
            'view' => 'id_card',
        ]))
            ->assertOk()
            ->assertSee('id-card-sheet-root', false)
            ->assertSee('بطاقة وظيفية');

        // Direct /employees/{id}/id-card redirects report viewers right into the same tab
        $this->get(route('employees.id_card', $emp->employee_id))
            ->assertRedirect(route('reports.index', [
                'type' => 'individual',
                'employee_id' => $emp->employee_id,
                'view' => 'id_card',
            ]));
    }

    public function test_id_card_enforces_scope_and_allows_employee_self_standalone_access(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. موظف أ للبطاقة',
        ], 'academic');
        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => 'أ. موظف ب للبطاقة',
        ], 'administrative');

        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empA, 'self');
        $this->actingAsAppUser($selfUser);

        $this->get(route('employees.id_card', $empA->employee_id))
            ->assertOk()
            ->assertSee('مدير عام الشؤون الأكاديمية')
            ->assertSee('رئيس جامعة إب')
            ->assertSee('الإدارة العامة للشؤون الأكاديمية')
            ->assertSee($empA->full_name_ar);

        $this->get(route('employees.id_card', $empB->employee_id))
            ->assertForbidden();
    }

    public function test_academic_status_statement_displays_center_emblem_and_university_header(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $academic = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار الشعار الرسمي',
        ], 'academic');

        $this->get(route('reports.index', [
            'type' => 'individual',
            'employee_id' => $academic->employee_id,
            'print' => 1,
        ]))
            ->assertOk()
            ->assertSee('images/logo.png', false)
            ->assertSee('images/yemen-emblem.png', false)
            ->assertSee('acad-emblem-img', false)
            ->assertSee('جامعة إب')
            ->assertSee('IBB UNIVERSITY')
            ->assertSee('acad-header-rule', false);
    }

    public function test_pdf417_encrypts_decrypts_and_rejects_tampering(): void
    {
        $payload = [
            'v' => 1,
            'org' => 'IBB-UNIV',
            'id' => 'IBB-10042',
            'name' => 'ياسر صالح علي قاسم',
        ];

        $token = Pdf417Svg::encryptPayload($payload);
        $this->assertStringStartsWith('IBB1.', $token);
        $this->assertSame($payload, Pdf417Svg::decryptPayload($token));

        $tampered = substr($token, 0, -2).(str_ends_with($token, 'AA') ? 'BB' : 'AA');
        $this->assertNull(Pdf417Svg::decryptPayload($tampered));

        $svg = Pdf417Svg::renderSvg($token, 3.6, 2);
        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('aria-label="PDF417 Encrypted Barcode"', $svg);
        $this->assertStringContainsString('viewBox="', $svg);
        $this->assertStringContainsString('<path d="M', $svg);
    }

    public function test_code128_svg_sanitizes_and_renders_valid_svg(): void
    {
        $svg = Code128Svg::renderSvg('EMP-2026-01');
        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('<rect ', $svg);
        $this->assertStringContainsString('aria-label="Barcode EMP-2026-01"', $svg);

        $fallbackSvg = Code128Svg::renderSvg('غير لاتيني');
        $this->assertStringContainsString('aria-label="Barcode IBB-UNIV"', $fallbackSvg);
    }

    public function test_id_card_shows_gender_specific_fallback_icon_when_photo_is_missing(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSuperAdmin();

        $male = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'محمد علي عبد الله',
            'gender' => 'male',
        ], 'academic');

        $female = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'فاطمة أحمد سالم',
            'gender' => 'female',
        ], 'administrative');

        $this->get(route('reports.index', [
            'type' => 'individual',
            'partial' => 'preview',
            'employee_id' => $male->employee_id,
            'view' => 'id_card',
        ]))
            ->assertOk()
            ->assertSee('data-avatar-gender="male"', false)
            ->assertDontSee('data-avatar-gender="female"', false)
            ->assertDontSee('images/avatar-female.png', false);

        $this->get(route('reports.index', [
            'type' => 'individual',
            'partial' => 'preview',
            'employee_id' => $female->employee_id,
            'view' => 'id_card',
        ]))
            ->assertOk()
            ->assertSee('data-avatar-gender="female"', false)
            ->assertSee('images/avatar-female.png', false)
            ->assertDontSee('data-avatar-gender="male"', false);
    }
}
