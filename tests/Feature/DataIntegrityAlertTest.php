<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\Alert;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\QualificationLevel;
use App\Models\University;
use App\Services\OperationalAlertService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DataIntegrityAlertTest extends TestCase
{
    use DatabaseTransactions;

    public function test_detects_academic_rank_qualification_and_track_conflicts(): void
    {
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $bachelor = QualificationLevel::where('level_order', 6)->firstOrFail();
        $master = QualificationLevel::where('level_order', 8)->firstOrFail();
        $phd = QualificationLevel::where('level_order', 9)->firstOrFail();

        $profRank = AcademicRank::where('rank_order', 1)->firstOrFail();
        $lecturerRank = AcademicRank::where('rank_order', 4)->firstOrFail();
        $taRank = AcademicRank::where('rank_order', 5)->firstOrFail();

        // 1. أستاذ بدون دكتوراه (بكالوريوس)
        $profNoPhd = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار أستاذ بدون دكتوراه',
            'date_of_birth' => '1980-01-01',
            'first_appointment_date' => '2005-01-01',
            'appointment_qual_level_id' => $bachelor->qualification_level_id,
        ]);
        AcademicRankHistory::where('employee_id', $profNoPhd->employee_id)->update([
            'academic_rank_id' => $profRank->academic_rank_id,
        ]);

        // 2. مدرس بدون ماجستير (بكالوريوس)
        $lecturerNoMaster = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار مدرس بدون ماجستير',
            'date_of_birth' => '1985-01-01',
            'first_appointment_date' => '2010-01-01',
            'appointment_qual_level_id' => $bachelor->qualification_level_id,
        ]);
        AcademicRankHistory::where('employee_id', $lecturerNoMaster->employee_id)->update([
            'academic_rank_id' => $lecturerRank->academic_rank_id,
        ]);

        // 3. معيد يحمل دكتوراه
        $taWithPhd = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار معيد بدكتوراه',
            'date_of_birth' => '1990-01-01',
            'first_appointment_date' => '2015-01-01',
            'appointment_qual_level_id' => $phd->qualification_level_id,
        ]);
        AcademicRankHistory::where('employee_id', $taWithPhd->employee_id)->update([
            'academic_rank_id' => $taRank->academic_rank_id,
        ]);

        // 4. أكاديمي بدون رتبة علمية مسجلة
        $academicNoRank = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار أكاديمي بلا رتبة',
            'date_of_birth' => '1988-01-01',
            'first_appointment_date' => '2014-01-01',
            'appointment_qual_level_id' => $phd->qualification_level_id,
        ]);
        AcademicRankHistory::where('employee_id', $academicNoRank->employee_id)->delete();

        // 5. إداري يحمل دكتوراه (تضارب مسار)
        $adminWithPhd = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار إداري بدكتوراه',
            'date_of_birth' => '1982-01-01',
            'first_appointment_date' => '2008-01-01',
            'appointment_qual_level_id' => $phd->qualification_level_id,
        ], 'administrative');

        // حالة سليمة: مدرس بماجستير لا ينبغي أن يصدر له تنبيه تعارض رتبة
        $validLecturer = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار مدرس سليم',
            'date_of_birth' => '1986-01-01',
            'first_appointment_date' => '2012-01-01',
            'appointment_qual_level_id' => $master->qualification_level_id,
        ]);
        AcademicRankHistory::where('employee_id', $validLecturer->employee_id)->update([
            'academic_rank_id' => $lecturerRank->academic_rank_id,
        ]);

        $scanner = app(OperationalAlertService::class);
        $scanner->scanDailyPersistedAlerts(Carbon::parse('2026-12-27'));

        $this->assertSame(Alert::TYPE_DATA_CONFLICT, Alert::where('source_key', 'conflict:rank_qual:'.$profNoPhd->employee_id)->value('alert_type'));
        $this->assertSame(Alert::TYPE_DATA_CONFLICT, Alert::where('source_key', 'conflict:lecturer_qual:'.$lecturerNoMaster->employee_id)->value('alert_type'));
        $this->assertSame(Alert::TYPE_DATA_CONFLICT, Alert::where('source_key', 'conflict:ta_phd:'.$taWithPhd->employee_id)->value('alert_type'));
        $this->assertSame(Alert::TYPE_DATA_GAP, Alert::where('source_key', 'gap:academic_no_rank:'.$academicNoRank->employee_id)->value('alert_type'));
        $this->assertSame(Alert::TYPE_DATA_CONFLICT, Alert::where('source_key', 'conflict:admin_phd:'.$adminWithPhd->employee_id)->value('alert_type'));

        $this->assertNull(Alert::where('source_key', 'conflict:lecturer_qual:'.$validLecturer->employee_id)->first());
        $this->assertNull(Alert::where('source_key', 'conflict:rank_qual:'.$validLecturer->employee_id)->first());
    }

    public function test_respects_database_rank_qualification_limits_when_configured(): void
    {
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $master = QualificationLevel::where('level_order', 8)->firstOrFail();
        $phd = QualificationLevel::where('level_order', 9)->firstOrFail();
        $lecturerRank = AcademicRank::where('rank_order', 4)->firstOrFail();
        $taRank = AcademicRank::where('rank_order', 5)->firstOrFail();

        // رفع الحد الأدنى لرتبة "مدرس" إلى الدكتوراه وخفض الحد الأعلى للمعيد إلى الدكتوراه (سماح مؤقت)
        $lecturerRank->update(['min_qualification_level_id' => $phd->qualification_level_id]);
        $taRank->update(['max_qualification_level_id' => $phd->qualification_level_id]);

        $lecturerWithMaster = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار مدرس حد قاعدة بيانات',
            'date_of_birth' => '1986-01-01',
            'first_appointment_date' => '2012-01-01',
            'appointment_qual_level_id' => $master->qualification_level_id,
        ]);
        AcademicRankHistory::where('employee_id', $lecturerWithMaster->employee_id)->update([
            'academic_rank_id' => $lecturerRank->academic_rank_id,
        ]);

        $taWithPhdAllowed = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار معيد مسموح من القاعدة',
            'date_of_birth' => '1990-01-01',
            'first_appointment_date' => '2015-01-01',
            'appointment_qual_level_id' => $phd->qualification_level_id,
        ]);
        AcademicRankHistory::where('employee_id', $taWithPhdAllowed->employee_id)->update([
            'academic_rank_id' => $taRank->academic_rank_id,
        ]);

        app(OperationalAlertService::class)->scanDailyPersistedAlerts(Carbon::parse('2026-12-27'));

        $this->assertNotNull(Alert::where('source_key', 'conflict:lecturer_qual:'.$lecturerWithMaster->employee_id)->first());
        $this->assertNull(Alert::where('source_key', 'conflict:ta_phd:'.$taWithPhdAllowed->employee_id)->first());
    }

    public function test_detects_date_chronology_gaps_and_orphan_records(): void
    {
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $unitId = $org['deptA1']->organizational_unit_id;
        $universityId = University::value('university_id');

        $bachelor = QualificationLevel::where('level_order', 6)->firstOrFail();
        $phd = QualificationLevel::where('level_order', 9)->firstOrFail();

        // 10. تعيين بعد بلوغ سن التقاعد (أنثى 55 سنة)
        $appointAfterRet = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار تعيين بعد التقاعد',
            'gender' => 'female',
            'date_of_birth' => '1965-01-01',
            'first_appointment_date' => '2021-01-01',
        ]);

        // 11. مؤهل بتاريخ تخرج أقل من 15 سنة من الميلاد
        $qualConflicts = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار تخرج غير منطقي',
            'date_of_birth' => '1990-01-01',
            'first_appointment_date' => '2015-01-01',
            'appointment_qual_level_id' => $phd->qualification_level_id,
        ]);
        $youngQual = EmployeeQualification::create([
            'employee_id' => $qualConflicts->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'specialization_id' => $lookups['spec']->specialization_id,
            'university_id' => $universityId,
            'graduation_date' => '2004-06-01',
        ]);

        // 16 & 18. نقص تاريخ الميلاد وتاريخ التعيين الأول
        $missingDates = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار نقص تواريخ أساسية',
            'date_of_birth' => null,
            'first_appointment_date' => null,
        ]);

        // 20 & 21. كادر دائم يتيم بدون وحدة تنظيمية أساسية وبدون سجل وظيفي أساسي نشط
        $orphanEmployee = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار سجل يتيم',
            'date_of_birth' => '1988-01-01',
            'first_appointment_date' => '2015-01-01',
        ]);
        EmployeeUnitAssignment::where('employee_id', $orphanEmployee->employee_id)->delete();
        EmploymentRecord::where('employee_id', $orphanEmployee->employee_id)->delete();

        $scanner = app(OperationalAlertService::class);
        $scanner->scanDailyPersistedAlerts(Carbon::parse('2026-12-27'));

        $this->assertNotNull(Alert::where('source_key', 'conflict:appoint_after_ret:'.$appointAfterRet->employee_id)->first());
        $this->assertNotNull(Alert::where('source_key', 'conflict:qual_young:'.$qualConflicts->employee_id.':'.$youngQual->qualification_id)->first());
        $this->assertNotNull(Alert::where('source_key', 'gap:missing_dob:'.$missingDates->employee_id)->first());
        $this->assertNotNull(Alert::where('source_key', 'gap:missing_appoint:'.$missingDates->employee_id)->first());
        $this->assertNotNull(Alert::where('source_key', 'conflict:missing_unit:'.$orphanEmployee->employee_id)->first());
        $this->assertNotNull(Alert::where('source_key', 'conflict:missing_employment:'.$orphanEmployee->employee_id)->first());
    }

    public function test_auto_deletes_resolved_alerts_and_surfaces_in_employee_modal_without_duplicates(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $unitId = $org['deptA1']->organizational_unit_id;

        $employee = $this->createEmployeeInUnit($unitId, [
            'full_name_ar' => 'اختبار حذف تلقائي للتنبيه',
            'date_of_birth' => null,
            'first_appointment_date' => '2015-01-01',
        ]);
        // إزالة سجل الرتبة لتوليد نقص الرتبة كذلك + إزالة الوحدة لإثبات ظهور التعارض بخطورة danger
        AcademicRankHistory::where('employee_id', $employee->employee_id)->delete();
        $unitAssignment = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)->firstOrFail();
        $unitAssignment->delete();

        $response = $this->postJson(route('alerts.scan'));
        $response->assertOk();

        $empAlerts = $this->getJson(route('employees.alerts', $employee->employee_id))
            ->assertOk()
            ->json('items', []);

        $missingDobRows = collect($empAlerts)->where('alert_type', Alert::TYPE_DATA_GAP)
            ->filter(fn (array $item): bool => str_contains((string) ($item['title'] ?? ''), 'نقص تاريخ الميلاد'));
        $this->assertCount(1, $missingDobRows);
        $this->assertSame('warning', $missingDobRows->first()['severity']);

        $missingRankRows = collect($empAlerts)->where('alert_type', Alert::TYPE_DATA_GAP)
            ->filter(fn (array $item): bool => str_contains((string) ($item['title'] ?? ''), 'بدون رتبة علمية'));
        $this->assertCount(1, $missingRankRows);

        $missingUnitRows = collect($empAlerts)->where('alert_type', Alert::TYPE_DATA_CONFLICT)
            ->filter(fn (array $item): bool => str_contains((string) ($item['title'] ?? ''), 'بدون وحدة تنظيمية أساسية'));
        $this->assertCount(1, $missingUnitRows);
        $this->assertSame('danger', $missingUnitRows->first()['severity']);

        // إصلاح النواقص والتعارض (تحديد الميلاد وإضافة الرتبة العلمية والوحدة) ثم إعادة الفحص
        $employee->update(['date_of_birth' => '1985-05-05']);
        $rank = AcademicRank::where('rank_order', 3)->firstOrFail();
        AcademicRankHistory::create([
            'employee_id' => $employee->employee_id,
            'academic_rank_id' => $rank->academic_rank_id,
            'start_date' => '2024-01-01',
        ]);
        EmployeeUnitAssignment::create([
            'employee_id' => $employee->employee_id,
            'organizational_unit_id' => $unitId,
            'start_date' => '2024-01-01',
            'is_primary_unit' => true,
        ]);

        // ضمان عدم توليد conflict:rank_qual بإبقاء المؤهل دكتوراه
        $this->assertTrue(AcademicStaff::where('employee_id', $employee->employee_id)->exists());

        app(OperationalAlertService::class)->scanDailyPersistedAlerts(Carbon::parse('2026-12-27'));

        $this->assertNull(Alert::where('source_key', 'gap:missing_dob:'.$employee->employee_id)->first());
        $this->assertNull(Alert::where('source_key', 'gap:academic_no_rank:'.$employee->employee_id)->first());
        $this->assertNull(Alert::where('source_key', 'conflict:missing_unit:'.$employee->employee_id)->first());
    }
}
