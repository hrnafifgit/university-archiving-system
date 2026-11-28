<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\EmployeeDecision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiV1AuthAndScopeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_api_ping_and_authentication_token_lifecycle(): void
    {
        // 1. المسار العام متاح بدون توثيق
        $this->getJson('/api/v1/ping')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'service' => 'UAS API',
                'version' => 'v1',
            ]);

        // 2. رفض الطلبات المحمية بدون Bearer Token
        $this->getJson('/api/v1/employees')->assertStatus(401)->assertJson(['success' => false]);
        $this->getJson('/api/v1/me')->assertStatus(401)->assertJson(['success' => false]);

        $org = $this->createOrgHierarchy();
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        // 3. فشل إنشاء الرمز عند كلمة مرور خاطئة
        $this->postJson('/api/v1/auth/token', [
            'username' => $facultyAdmin->username,
            'password' => 'wrong-pass',
        ])->assertStatus(401)->assertJson(['success' => false]);

        // 4. إنشاء رمز صحيح والتحقق من تخزين البصمة مشفرة SHA-256 وتسجيلها بالتدقيق
        $tokenResp = $this->postJson('/api/v1/auth/token', [
            'username'     => $facultyAdmin->username,
            'password'     => 'secret123',
            'token_name'   => 'Client Integration',
            'expires_days' => 30,
        ])->assertStatus(201)
          ->assertJsonStructure(['success', 'token', 'token_id', 'token_name', 'abilities', 'expires_at']);

        $rawToken = $tokenResp->json('token');
        $tokenId  = $tokenResp->json('token_id');
        $this->assertNotEmpty($rawToken);
        $this->assertDatabaseHas('api_tokens', [
            'token_id'   => $tokenId,
            'user_id'    => $facultyAdmin->user_id,
            'token_hash' => hash('sha256', $rawToken),
        ]);
        $this->assertDatabaseMissing('api_tokens', [
            'token_hash' => $rawToken,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action_code' => 'API_TOKEN_CREATED',
            'entity_name' => 'api_tokens',
            'entity_id'   => $tokenId,
        ]);

        // 5. استخدام الرمز للوصول إلى /me و /auth/tokens
        $headers = ['Authorization' => 'Bearer ' . $rawToken];

        $this->withHeaders($headers)
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('data.username', $facultyAdmin->username)
            ->assertJsonPath('data.scope_level', 'faculty')
            ->assertJsonPath('data.token_name', 'Client Integration');

        $this->withHeaders($headers)
            ->getJson('/api/v1/auth/tokens')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // 6. رفض الرمز منتهي الصلاحية
        $expiredRaw = Str::random(64);
        ApiToken::create([
            'user_id'    => $facultyAdmin->user_id,
            'token_hash' => hash('sha256', $expiredRaw),
            'token_name' => 'Expired Token',
            'abilities'  => 'read',
            'expires_at' => now()->subMinute(),
        ]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $expiredRaw])
            ->getJson('/api/v1/me')
            ->assertStatus(401);

        // 7. إلغاء الرمز الحالي وإثبات رفض الطلبات التالية به
        $this->withHeaders($headers)
            ->deleteJson('/api/v1/auth/token')
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('api_tokens', ['token_id' => $tokenId]);
        $this->withHeaders($headers)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_api_scoped_visibility_permissions_and_change_request_abilities(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar'    => 'د. كادر نطاق أ ' . $suffix,
            'employee_number' => 'API_A_' . $suffix,
        ], 'academic');

        $empB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar'    => 'د. كادر نطاق ب ' . $suffix,
            'employee_number' => 'API_B_' . $suffix,
        ], 'administrative');

        $decA = EmployeeDecision::createForAssignment($empA, 'DEC-A-' . $suffix);
        $decB = EmployeeDecision::createForAssignment($empB, 'DEC-B-' . $suffix);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $selfUserA     = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $empA);

        $adminToken = $this->postJson('/api/v1/auth/token', [
            'username' => $facultyAdminA->username,
            'password' => 'secret123',
        ])->assertStatus(201)->json('token');

        $readOnlyAdminToken = $this->postJson('/api/v1/auth/token', [
            'username'  => $facultyAdminA->username,
            'password'  => 'secret123',
            'abilities' => 'read',
        ])->assertStatus(201)->json('token');

        $selfToken = $this->postJson('/api/v1/auth/token', [
            'username' => $selfUserA->username,
            'password' => 'secret123',
        ])->assertStatus(201)->json('token');

        // 1. عزل النطاق في قائمة الكادر والبحث والتفاصيل
        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/employees')
            ->assertStatus(200)
            ->assertJsonFragment(['employee_id' => $empA->employee_id])
            ->assertJsonMissing(['employee_id' => $empB->employee_id]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/employees/search?q=' . urlencode($suffix))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_id', $empA->employee_id);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/employees/' . $empB->employee_id)
            ->assertStatus(404);

        // 2. عزل النطاق في القرارات والإحصاءات
        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/decisions')
            ->assertStatus(200)
            ->assertJsonFragment(['decision_id' => $decA->decision_id])
            ->assertJsonMissing(['decision_id' => $decB->decision_id]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/decisions/' . $decB->decision_id)
            ->assertStatus(404);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/stats/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.total_employees', 1)
            ->assertJsonPath('data.academic_count', 1)
            ->assertJsonPath('data.admin_count', 0);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/stats/staff-by-type')
            ->assertStatus(200)
            ->assertJsonFragment(['type' => 'academic', 'count' => 1])
            ->assertJsonFragment(['type' => 'total', 'count' => 1]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/stats/staff-by-rank')
            ->assertStatus(200)
            ->assertJsonFragment(['employee_count' => 1]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/stats/staff-by-unit')
            ->assertStatus(200)
            ->assertJsonFragment(['organizational_unit_id' => $org['deptA1']->organizational_unit_id, 'employee_count' => 1]);

        // 3. منع الموظف الذاتي من الإحصاءات والقرارات (403 JSON)
        $this->withHeaders(['Authorization' => 'Bearer ' . $selfToken])
            ->getJson('/api/v1/stats/dashboard')
            ->assertStatus(403);

        $this->withHeaders(['Authorization' => 'Bearer ' . $selfToken])
            ->getJson('/api/v1/decisions')
            ->assertStatus(403);

        // 4. منع رمز القراءة فقط من الكتابة حتى مع وجود الصلاحية، والسماح لرمز الكتابة
        $this->withHeaders(['Authorization' => 'Bearer ' . $readOnlyAdminToken])
            ->postJson('/api/v1/change-requests', [
                'employee_id'      => $empA->employee_id,
                'change_category'  => 'personal_data',
                'target_table'     => 'employees',
                'requested_values' => ['phone_number' => '777999888'],
                'notes'            => 'تجربة صلاحية القراءة فقط',
            ])->assertStatus(403);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->postJson('/api/v1/change-requests', [
                'employee_id'      => $empA->employee_id,
                'change_category'  => 'personal_data',
                'target_table'     => 'employees',
                'requested_values' => ['phone_number' => '777999888'],
                'notes'            => 'تحديث رقم الهاتف عبر API',
            ])->assertStatus(201)
              ->assertJsonPath('data.status', 'pending')
              ->assertJsonPath('data.employee_id', $empA->employee_id);

        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/change-requests')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // 5. 404 نظيف لمسار غير موجود ومصطلح بحث قصير (422)
        $this->withHeaders(['Authorization' => 'Bearer ' . $adminToken])
            ->getJson('/api/v1/employees/search?q=أ')
            ->assertStatus(422);

        $this->getJson('/api/v1/nonexistent-endpoint')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }
}
