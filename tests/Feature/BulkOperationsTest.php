<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class BulkOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_bulk_transfer_status_and_export_enforce_scope_and_create_linked_decisions(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));

        $empA1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'كادر أول '.$suffix]);
        $empA2 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'كادر ثان '.$suffix]);
        $empB1 = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, ['full_name_ar' => 'كادر ب '.$suffix]);

        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdminA);

        // 1. النقل الجماعي ينقل كوادر الكلية A ويصدر قرارات مرتبطة
        $this->post(route('employees.bulk_transfer'), [
            'employee_ids' => [$empA1->employee_id, $empA2->employee_id],
            'organizational_unit_id' => $org['facultyA']->organizational_unit_id,
            'start_date' => now()->toDateString(),
            'decision_number' => 'BLK-'.$suffix,
        ])->assertRedirect(route('employees.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('employee_organizational_units', [
            'employee_id' => $empA1->employee_id,
            'organizational_unit_id' => $org['facultyA']->organizational_unit_id,
            'is_primary_unit' => true,
        ]);
        $this->assertDatabaseHas('employee_decisions', [
            'employee_id' => $empA2->employee_id,
            'decision_number' => 'BLK-'.$suffix,
        ]);

        // 2. منع النقل الجماعي إذا شمل موظفاً من كلية أخرى أو وجهة خارج النطاق
        $this->post(route('employees.bulk_transfer'), [
            'employee_ids' => [$empA1->employee_id, $empB1->employee_id],
            'organizational_unit_id' => $org['facultyA']->organizational_unit_id,
            'start_date' => now()->toDateString(),
        ])->assertStatus(403);

        $this->post(route('employees.bulk_transfer'), [
            'employee_ids' => [$empA1->employee_id],
            'organizational_unit_id' => $org['deptB1']->organizational_unit_id,
            'start_date' => now()->toDateString(),
        ])->assertStatus(403);

        // 3. تصدير المحددين بصيغة CSV يعمل بنجاح
        $this->post(route('employees.bulk_export'), [
            'employee_ids' => [$empA1->employee_id, $empA2->employee_id],
            'format' => 'csv',
        ])->assertStatus(200)
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        // 4. الأرشفة وإعادة التنشيط الجماعية (تتطلب delete_employees)
        $univAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $this->actingAsAppUser($univAdmin);

        $this->post(route('employees.bulk_status'), [
            'employee_ids' => [$empA1->employee_id, $empA2->employee_id],
            'action' => 'archive',
        ])->assertRedirect();

        $this->assertFalse($empA1->fresh()->is_active_record);
        $this->assertFalse($empA2->fresh()->is_active_record);

        $this->post(route('employees.bulk_status'), [
            'employee_ids' => [$empA1->employee_id],
            'action' => 'restore',
        ])->assertRedirect();

        $this->assertTrue($empA1->fresh()->is_active_record);
    }

    public function test_decision_can_link_existing_employee_archive_document(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'DECISION_DOC'],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'قرار رسمي', 'applies_to' => 'decision', 'is_active' => true]
        );
        $doc = Document::create([
            'employee_id' => $emp->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'مسودة قرار تعيين للربط',
        ]);

        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'APPOINTMENT'],
            ['type_name_ar' => 'تعيين', 'is_active' => true]
        );

        $num = 'LNK-'.Str::upper(Str::random(5));
        $this->post(route('decisions.store'), [
            'employee_id' => $emp->employee_id,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $num,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'is_valid' => '1',
            'existing_document_id' => $doc->document_id,
        ])->assertRedirect(route('decisions.index'));

        $dec = EmployeeDecision::where('decision_number', $num)->firstOrFail();
        $this->assertSame($dec->decision_id, $doc->fresh()->decision_id);
        $this->assertSame($num, $doc->fresh()->auto_link_number);
    }
}
