<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AppPermission;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PayrollRecord;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ErdMainAlignmentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_total_overlapping_isa_database_trigger_rejects_employee_without_subtype(): void
    {
        $this->actingAsSuperAdmin();

        $threwIsaError = false;
        DB::beginTransaction();
        try {
            DB::statement('SET CONSTRAINTS trg_employees_total_isa IMMEDIATE');
            Employee::create([
                'full_name_ar' => 'كادر بدون تصنيف',
                'gender' => 'male',
            ]);
            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            $threwIsaError = str_contains($e->getMessage(), 'Total ISA');
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->assertTrue($threwIsaError, 'Expected PostgreSQL Total ISA trigger to reject an employee with no subtype.');
    }

    public function test_cannot_remove_last_subtype_via_controller_but_allows_when_overlapping(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        // 1. محاولة إزالة التصنيف الأكاديمي الوحيد -> يُرفض لحماية Total ISA
        $this->put(route('employees.update.academic', $emp->employee_id), [
            'remove_subtype' => 1,
        ])->assertSessionHasErrors('staff_type');
        $this->assertTrue($emp->fresh()->isAcademic());

        // 2. إضافة التصنيف الإداري ليصبح مزدوج (Overlapping ISA) ثم إزالة الأكاديمي بنجاح
        $this->put(route('employees.update.administrative', $emp->employee_id), [
            'admin_appointment_date' => '2026-01-01',
        ])->assertRedirect();

        $this->put(route('employees.update.academic', $emp->employee_id), [
            'remove_subtype' => 1,
        ])->assertRedirect();

        $emp->refresh();
        $this->assertFalse($emp->isAcademic());
        $this->assertTrue($emp->isAdministrative());
    }

    public function test_historical_many_to_many_unit_and_rank_transfers(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');

        // 1. نقل الوحدة التنظيمية مرتين مع الحفاظ على التاريخ في جدول يعمل_في
        $this->post(route('employees.units.store', $emp->employee_id), [
            'organizational_unit_id' => $org['deptA2']->organizational_unit_id,
            'start_date' => '2025-06-01',
            'is_primary_unit' => 1,
        ])->assertRedirect();

        $this->post(route('employees.units.store', $emp->employee_id), [
            'organizational_unit_id' => $org['deptB1']->organizational_unit_id,
            'start_date' => '2026-01-15',
            'is_primary_unit' => 1,
        ])->assertRedirect();

        $emp->load('unitAssignments', 'currentUnitAssignment');
        $this->assertCount(3, $emp->unitAssignments);
        $this->assertEquals($org['deptB1']->organizational_unit_id, $emp->currentUnitAssignment->organizational_unit_id);

        // 2. ترقية رتبة علمية مع بقاء التاريخ الكامل في جدول يتدرج_برتبة
        $newRank = AcademicRank::where('rank_code', 'ASSOC_PROF')->first()
            ?? AcademicRank::create([
                'rank_code' => 'ASSOC_PROF_'.Str::upper(Str::random(4)),
                'rank_name_ar' => 'أستاذ مشارك '.Str::random(3),
                'rank_order' => 2,
            ]);

        $this->post(route('employees.ranks.store', $emp->employee_id), [
            'academic_rank_id' => $newRank->academic_rank_id,
            'start_date' => '2026-02-01',
        ])->assertRedirect();

        $emp->load('academicStaff.rankHistories', 'academicStaff.currentRankAssignment');
        $this->assertCount(2, $emp->academicStaff->rankHistories);
        $this->assertEquals($newRank->academic_rank_id, $emp->academicStaff->currentRankAssignment->academic_rank_id);
    }

    public function test_payroll_routes_and_ui_are_disabled_as_deferred(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $this->assertFalse(\Illuminate\Support\Facades\Route::has('employees.payrolls.store'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('employees.payrolls.update'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('employees.payrolls.destroy'));

        $this->get(route('employees.create'))
            ->assertOk()
            ->assertDontSee('panel-payroll')
            ->assertDontSee('payroll_status_id');

        $this->get(route('employees.show', $emp->employee_id))
            ->assertOk()
            ->assertDontSee('modal-payroll-record');
    }

    public function test_exceptional_user_permissions_grant_only_override(): void
    {
        $deptA = $this->createScopedUser('university', 'HR_MANAGER');
        $deptB = $this->createScopedUser('university', 'HR_MANAGER');

        // مدير الموارد البشرية لا يملك master_data.view عبر دوره
        $this->actingAsAppUser($deptA);
        $this->getJson(route('master_data.index'))->assertStatus(403);
        $this->get(route('master_data.index'))->assertRedirect(route('dashboard'))->assertSessionHas('error');

        // مدير النظام يمنح المستخدم الأول فقط صلاحية استثنائية مباشرة (صلاحية_استثنائية — منح إضافي فقط)
        $this->actingAsSuperAdmin();
        $perm = AppPermission::where('permission_code', 'master_data.view')->firstOrFail();
        $this->post(route('users.direct_permissions.update', $deptA->user_id), [
            'permissions' => [$perm->permission_id],
        ])->assertRedirect();

        // deptA يحصل الآن على 200 عند تحديث الجلسة، بينما deptB لا يزال مرفوضاً بـ 403
        $this->actingAsAppUser($deptA->fresh());
        $this->get(route('master_data.index'))->assertStatus(200);

        $this->actingAsAppUser($deptB->fresh());
        $this->getJson(route('master_data.index'))->assertStatus(403);
    }

    public function test_postgresql_audit_triggers_log_direct_dml_with_actor_context(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        DB::statement("SELECT set_config('app.current_user_id', ?, true)", [$admin->user_id]);
        DB::table('employees')
            ->where('employee_id', $emp->employee_id)
            ->update(['notes' => 'تحديث عبر SQL لاختبار المشغل']);

        $triggerLog = AuditLog::where('action_code', 'DB_UPDATE')
            ->where('entity_name', 'employees')
            ->where('entity_id', $emp->employee_id)
            ->latest('occurred_at')
            ->first();

        $this->assertNotNull($triggerLog);
        $this->assertEquals($admin->user_id, $triggerLog->user_id);
        $this->assertEquals('تحديث عبر SQL لاختبار المشغل', $triggerLog->new_values['notes'] ?? null);
    }
}
