<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLogLabelsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_audit_log_labels_are_humanized_in_arabic(): void
    {
        $this->assertSame('مراجعة/اعتماد طلب تعديل', AuditLog::actionLabelFor('CHANGE_REQUEST_APPROVAL'));
        $this->assertSame('تسجيل خروج', AuditLog::actionLabelFor('LOGOUT'));
        $this->assertSame('تحديث بيانات كادر', AuditLog::actionLabelFor('EMPLOYEE_UPDATE'));
        $this->assertSame('رفع وثيقة جديدة', AuditLog::actionLabelFor('DOCUMENT_UPLOAD'));

        $this->assertSame('وثائق الأرشيف', AuditLog::entityLabelFor('documents'));
        $this->assertSame('ملفات الكادر الوظيفي', AuditLog::entityLabelFor('employees'));
        $this->assertSame('طلبات التعديل والاعتماد', AuditLog::entityLabelFor('change_requests'));
        $this->assertSame('الأدوار الوظيفية', AuditLog::entityLabelFor('app_roles'));
    }

    public function test_audit_log_index_renders_arabic_labels_in_dropdowns_and_rows(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $testUuid = (string) Str::uuid();

        $log = AuditLog::create([
            'user_id' => $admin->user_id,
            'action_code' => 'CHANGE_REQUEST_APPROVAL',
            'entity_name' => 'change_requests',
            'entity_id' => $testUuid,
            'occurred_at' => now(),
            'ip_address' => '127.0.0.1',
            'old_values' => ['status' => 'pending'],
            'new_values' => ['status' => 'approved'],
        ]);

        $resp = $this->get(route('audit_logs.index'));
        $resp->assertStatus(200);

        // Dropdown option text
        $resp->assertSee('مراجعة/اعتماد طلب تعديل');
        $resp->assertSee('طلبات التعديل والاعتماد');

        // Table row badge text
        $resp->assertSee($log->actionLabel());
        $resp->assertSee($log->entityLabel());

        // Test filtering by code works
        $filterResp = $this->get(route('audit_logs.index', [
            'action_code' => 'CHANGE_REQUEST_APPROVAL',
            'entity_name' => 'change_requests',
        ]));
        $filterResp->assertStatus(200);
        $filterResp->assertSee(Str::limit($testUuid, 12));

        // Test search by Arabic text works
        $searchResp = $this->get(route('audit_logs.index', [
            'search' => 'اعتماد',
        ]));
        $searchResp->assertStatus(200);
        $searchResp->assertSee(Str::limit($testUuid, 12));
    }
}
