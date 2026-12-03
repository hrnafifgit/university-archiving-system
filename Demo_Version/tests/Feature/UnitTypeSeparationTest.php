<?php

namespace Tests\Feature;

use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnitTypeSeparationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_unit_types_table_is_extracted_and_organizational_units_uses_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('unit_types'));
        $this->assertTrue(Schema::hasColumns('unit_types', [
            'unit_type_id',
            'type_code',
            'type_name_ar',
            'type_name_en',
            'is_top_branch',
            'sort_order',
            'is_active',
        ]));

        $this->assertTrue(Schema::hasColumn('organizational_units', 'unit_type_id'));
        $this->assertFalse(Schema::hasColumn('organizational_units', 'unit_type'));

        $viewRow = DB::table('v_employee_current_primary_employment')->first();
        $this->assertTrue($viewRow === null || property_exists($viewRow, 'unit_type'));
    }

    public function test_admin_can_crud_custom_unit_type_and_assign_it_to_new_unit_across_screens_and_api(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $this->actingAsAppUser($admin);

        $suffix = Str::lower(Str::random(4));
        $customCode = 'deanery_'.$suffix;

        // 1. إنشاء نوع وحدة جديد من الواجهة (جهة عليا)
        $this->post(route('master_data.unit_types.store'), [
            'type_code' => $customCode,
            'type_name_ar' => 'عمادة اختبارية '.$suffix,
            'type_name_en' => 'Test Deanery '.$suffix,
            'is_top_branch' => '1',
            'sort_order' => 12,
            'is_active' => '1',
        ])->assertRedirect(route('master_data.index', ['tab' => 'unit_types']))
            ->assertSessionHas('success');

        $unitType = UnitType::where('type_code', $customCode)->firstOrFail();
        $this->assertTrue($unitType->is_top_branch);

        // 2. التحقق من ظهوره في شاشة أنواع الوحدات وقائمة إضافة الوحدة
        $this->get(route('master_data.index', ['tab' => 'unit_types']))
            ->assertStatus(200)
            ->assertSee('عمادة اختبارية '.$suffix)
            ->assertSee($customCode);

        // 3. تعديل اسم نوع الوحدة
        $this->put(route('master_data.unit_types.update', $unitType->unit_type_id), [
            'type_code' => $customCode,
            'type_name_ar' => 'عمادة محدثة '.$suffix,
            'type_name_en' => 'Updated Deanery '.$suffix,
            'is_top_branch' => '1',
            'sort_order' => 13,
            'is_active' => '1',
        ])->assertRedirect(route('master_data.index', ['tab' => 'unit_types']))
            ->assertSessionHas('success');

        // 4. إنشاء وحدة تنظيمية مرتبطة بهذا النوع الجديد عبر unit_type_id
        $unitCode = 'DEAN_'.Str::upper($suffix);
        $this->post(route('master_data.units.store'), [
            'unit_name_ar' => 'عمادة الدراسات العليا '.$suffix,
            'unit_code' => $unitCode,
            'unit_type_id' => $unitType->unit_type_id,
        ])->assertRedirect(route('master_data.index', ['tab' => 'org_units']))
            ->assertSessionHas('success');

        $unit = OrganizationalUnit::with('unitType')->where('unit_code', $unitCode)->firstOrFail();
        $this->assertSame((int) $unitType->unit_type_id, (int) $unit->unit_type_id);
        $this->assertSame($customCode, $unit->unit_type);
        $this->assertSame('عمادة محدثة '.$suffix, $unit->unit_type_name);
        $this->assertTrue($unit->is_top_branch);

        // 5. ظهوره تلقائياً كجهة عليا في شاشة الكادر وفي البحث العام وفي موارد API
        $this->get(route('employees.index'))
            ->assertStatus(200)
            ->assertSee('عمادة الدراسات العليا '.$suffix);

        $search = $this->getJson(route('search.global', ['q' => 'عمادة الدراسات العليا '.$suffix]));
        $search->assertStatus(200)
            ->assertJsonPath('groups.units.0.badge', 'عمادة محدثة '.$suffix);

        // 6. منع حذف نوع الوحدة طالما توجد وحدة مرتبطة به، وإتاحة حذف نوع فارغ غير مرتبط
        $this->delete(route('master_data.unit_types.destroy', $unitType->unit_type_id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('unit_types', ['unit_type_id' => $unitType->unit_type_id]);

        $unusedType = UnitType::create([
            'type_code' => 'unused_'.$suffix,
            'type_name_ar' => 'نوع غير مستخدم '.$suffix,
            'is_top_branch' => false,
            'sort_order' => 50,
            'is_active' => true,
        ]);

        $this->delete(route('master_data.unit_types.destroy', $unusedType->unit_type_id))
            ->assertRedirect(route('master_data.index', ['tab' => 'unit_types']))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('unit_types', ['unit_type_id' => $unusedType->unit_type_id]);
    }
}
