<?php

namespace Tests\Feature;

use App\Models\EmployeeQualification;
use App\Models\QualificationLevel;
use App\Services\CareerProgressionService;
use App\Services\ReferenceCacheService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QualificationHierarchyAndTrackTest extends TestCase
{
    use DatabaseTransactions;

    private CareerProgressionService $career;

    protected function setUp(): void
    {
        parent::setUp();
        $this->career = app(CareerProgressionService::class);
    }

    public function test_seeded_qualification_levels_separate_unordered_admin_and_ordered_shared(): void
    {
        $levels = QualificationLevel::all()->keyBy('level_name_ar');

        foreach (['بدون', 'يقرأ ويكتب', 'دبلوم بعد الإعدادية (قبل الثانوية)', 'ثانوية عامة', 'دبلوم بعد الثانوية'] as $adminName) {
            $lvl = $levels->get($adminName);
            $this->assertNotNull($lvl, "Missing admin level: {$adminName}");
            $this->assertSame('administrative', $lvl->applicable_track);
            $this->assertNull($lvl->level_order);
            $this->assertNull($lvl->prerequisite_level_id);
        }

        $bachelor = $levels->get('بكالوريوس');
        $higherDip = $levels->get('دبلوم عالي');
        $master = $levels->get('ماجستير');
        $phd = $levels->get('دكتوراه');
        $profPhd = $levels->get('دكتوراه مهنية');
        $board = $levels->get('بورد');

        $this->assertSame('both', $bachelor->applicable_track);
        $this->assertSame(6, $bachelor->level_order);
        $this->assertNull($bachelor->prerequisite_level_id);

        $this->assertSame(7, $higherDip->level_order);
        $this->assertSame($bachelor->qualification_level_id, $higherDip->prerequisite_level_id);

        $this->assertSame(8, $master->level_order);
        $this->assertSame($bachelor->qualification_level_id, $master->prerequisite_level_id);

        $this->assertSame(9, $phd->level_order);
        $this->assertSame($master->qualification_level_id, $phd->prerequisite_level_id);

        $this->assertSame(10, $profPhd->level_order);
        $this->assertSame($master->qualification_level_id, $profPhd->prerequisite_level_id);

        $this->assertSame(11, $board->level_order);
        $this->assertSame($master->qualification_level_id, $board->prerequisite_level_id);
    }

    public function test_flexible_prerequisite_progression_and_delete_update_protection(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'date_of_birth' => '1980-01-01',
            'first_appointment_date' => '2005-09-01',
        ], 'academic');

        $bachelor = QualificationLevel::where('level_name_ar', 'بكالوريوس')->firstOrFail();
        $higherDip = QualificationLevel::where('level_name_ar', 'دبلوم عالي')->firstOrFail();
        $master = QualificationLevel::where('level_name_ar', 'ماجستير')->firstOrFail();
        $phd = QualificationLevel::where('level_name_ar', 'دكتوراه')->firstOrFail();

        // 1. دكتوراه دون ماجستير/بكالوريوس مرفوضة من الخدمة ومن مشغل قاعدة البيانات
        $this->assertNotNull($this->career->validateQualificationRules($emp, $phd->qualification_level_id, null, null, null, '2015-06-01'));
        try {
            DB::transaction(function () use ($emp, $phd) {
                EmployeeQualification::create([
                    'employee_id' => $emp->employee_id,
                    'qualification_level_id' => $phd->qualification_level_id,
                    'graduation_date' => '2015-06-01',
                ]);
            });
            $this->fail('Expected DB trigger to reject Doctorate without prerequisite.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('المؤهل المتطلب', $e->getMessage());
        }

        // 2. إضافة بكالوريوس ثم دبلوم عالي ثم ماجستير ثم دكتوراه بنجاح
        $qBach = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $bachelor->qualification_level_id,
            'graduation_date' => '2002-06-01',
        ]);
        $qHDip = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $higherDip->qualification_level_id,
            'graduation_date' => '2004-06-01',
        ]);

        // مع وجود دبلوم عالي (7) إلى جانب البكالوريوس (6): الماجستير (8) مسموح
        $this->assertNull($this->career->validateQualificationRules($emp, $master->qualification_level_id, null, null, null, '2007-06-01'));
        $qMaster = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $master->qualification_level_id,
            'graduation_date' => '2007-06-01',
        ]);

        // تاريخ دكتوراه قبل ماجستير مرفوض
        $this->assertNotNull($this->career->validateQualificationRules($emp, $phd->qualification_level_id, null, null, null, '2006-01-01'));

        // دكتوراه بعد ماجستير تنجح
        $this->assertNull($this->career->validateQualificationRules($emp, $phd->qualification_level_id, null, null, null, '2012-06-01'));
        $qPhd = EmployeeQualification::create([
            'employee_id' => $emp->employee_id,
            'qualification_level_id' => $phd->qualification_level_id,
            'graduation_date' => '2012-06-01',
        ]);

        // 3. حذف بكالوريوس (6) مرفوض لأن دبلوم عالي (7) يعتمد عليه مباشرة
        $this->assertNotNull($this->career->validateQualificationDeletion($emp, $qBach));
        $this->assertStringContainsString('دبلوم عالي', (string) $this->career->validateQualificationDeletion($emp, $qBach));

        // وحذف ماجستير (8) مع وجود دكتوراه (9) مرفوض من الخدمة ومن مشغل DB
        $this->assertNotNull($this->career->validateQualificationDeletion($emp, $qMaster));
        try {
            DB::transaction(fn () => $qMaster->delete());
            $this->fail('Expected DB trigger to prevent deleting Master when Doctorate depends on it.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('لا يمكن حذف مؤهل', $e->getMessage());
        }

        // 4. حذف دبلوم عالي (7) مسموح لأن بكالوريوس (6) يكفي لماجستير (8)، وبعدها يظل حذف بكالوريوس مرفوضاً بسبب ماجستير
        $this->assertNull($this->career->validateQualificationDeletion($emp, $qHDip));
        $qHDip->delete();
        $this->assertNotNull($this->career->validateQualificationDeletion($emp, $qBach));
        $this->assertStringContainsString('ماجستير', (string) $this->career->validateQualificationDeletion($emp, $qBach));

        // 5. حذف الدكتوراه (الأعلى) ينجح
        $this->assertNull($this->career->validateQualificationDeletion($emp, $qPhd));
        $qPhd->delete();
    }

    public function test_track_separation_for_academic_and_administrative_staff(): void
    {
        $org = $this->createOrgHierarchy();
        $this->actingAsSystemOwner();

        $academicEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'date_of_birth' => '1985-01-01',
            'first_appointment_date' => '2010-09-01',
        ], 'academic');
        $adminEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'date_of_birth' => '1985-01-01',
            'first_appointment_date' => '2010-09-01',
        ], 'administrative');

        $highSchool = QualificationLevel::where('level_name_ar', 'ثانوية عامة')->firstOrFail();
        $literate = QualificationLevel::where('level_name_ar', 'يقرأ ويكتب')->firstOrFail();
        $bachelor = QualificationLevel::where('level_name_ar', 'بكالوريوس')->firstOrFail();

        // إداري يقبل مؤهلات غير متسلسلة بدون أي متطلب سابق أو تعارض زمني
        $this->assertNull($this->career->validateQualificationRules($adminEmp, $highSchool->qualification_level_id, null, null, null, '2003-06-01'));
        $this->assertNull($this->career->validateQualificationRules($adminEmp, $literate->qualification_level_id, null, null, null, '2020-06-01'));
        EmployeeQualification::create([
            'employee_id' => $adminEmp->employee_id,
            'qualification_level_id' => $highSchool->qualification_level_id,
            'graduation_date' => '2003-06-01',
        ]);
        EmployeeQualification::create([
            'employee_id' => $adminEmp->employee_id,
            'qualification_level_id' => $literate->qualification_level_id,
            'graduation_date' => '2020-06-01',
        ]);
        // وإداري يقبل أيضاً المؤهلات الجامعية المشتركة
        $this->assertNull($this->career->validateQualificationRules($adminEmp, $bachelor->qualification_level_id, null, null, null, '2008-06-01'));

        // أكاديمي يُرفض عند محاولة إسناد مستوى إداري صرف له
        $this->assertNotNull($this->career->validateQualificationRules($academicEmp, $highSchool->qualification_level_id, null, null, null, '2003-06-01'));

        // واجهة ملف الكادر: الأكاديمي لا يرى المستويات الإدارية الصرفة، والإداري يرى الكل
        $acadHtml = $this->get(route('employees.show', $academicEmp->employee_id))->assertOk()->getContent();
        $this->assertStringContainsString('بكالوريوس', $acadHtml);
        $this->assertStringNotContainsString('data-track="administrative"', $acadHtml);

        $adminHtml = $this->get(route('employees.show', $adminEmp->employee_id))->assertOk()->getContent();
        $this->assertStringContainsString('بكالوريوس', $adminHtml);
        $this->assertStringContainsString('data-track="administrative"', $adminHtml);
        $this->assertStringContainsString('يقرأ ويكتب', $adminHtml);
    }

    public function test_batch_validation_and_master_data_nullable_order_management(): void
    {
        $this->actingAsSystemOwner();

        $phd = QualificationLevel::where('level_name_ar', 'دكتوراه')->firstOrFail();
        $bachelor = QualificationLevel::where('level_name_ar', 'بكالوريوس')->firstOrFail();
        $master = QualificationLevel::where('level_name_ar', 'ماجستير')->firstOrFail();
        $highSchool = QualificationLevel::where('level_name_ar', 'ثانوية عامة')->firstOrFail();

        // دفعة تحتوي دكتوراه فقط مرفوضة
        $errors = $this->career->validateQualificationBatch([
            ['qualification_level_id' => $phd->qualification_level_id, 'graduation_date' => '2015-06-01'],
        ], 'academic');
        $this->assertArrayHasKey('qualifications.0.qualification_level_id', $errors);

        // دفعة تحتوي التسلسل الكامل تنجح حتى لو أُرسلت بترتيب عشوائي
        $okErrors = $this->career->validateQualificationBatch([
            ['qualification_level_id' => $phd->qualification_level_id, 'graduation_date' => '2015-06-01'],
            ['qualification_level_id' => $bachelor->qualification_level_id, 'graduation_date' => '2004-06-01'],
            ['qualification_level_id' => $master->qualification_level_id, 'graduation_date' => '2009-06-01'],
        ], 'academic');
        $this->assertSame([], $okErrors);

        // إدارة البيانات المرجعية: إضافة مستوى إداري بدون ترتيب (level_order = null) تنجح
        $uniqueName = 'شهادة تدريب مهني اختبارية '.uniqid();
        $this->postJson(route('master_data.quallevels.store'), [
            'level_name_ar' => $uniqueName,
            'applicable_track' => 'administrative',
            'level_order' => null,
            'prerequisite_level_id' => null,
        ])->assertOk();
        $created = QualificationLevel::where('level_name_ar', $uniqueName)->firstOrFail();
        $this->assertNull($created->level_order);
        $this->assertSame('administrative', $created->applicable_track);

        // رفض تعيين متطلب سابق لمستوى غير مرتب
        $this->postJson(route('master_data.quallevels.store'), [
            'level_name_ar' => 'مستوى مخالف '.uniqid(),
            'applicable_track' => 'administrative',
            'level_order' => null,
            'prerequisite_level_id' => $bachelor->qualification_level_id,
        ])->assertStatus(422);

        // رفض ترتيب مكرر بين المستويات المرتبة
        $this->postJson(route('master_data.quallevels.store'), [
            'level_name_ar' => 'مستوى مكرر الترتيب '.uniqid(),
            'applicable_track' => 'both',
            'level_order' => $bachelor->level_order,
            'prerequisite_level_id' => null,
        ])->assertStatus(422);

        // رفض متطلب ترتيبه أكبر من أو يساوي المستوى الجديد
        $this->postJson(route('master_data.quallevels.store'), [
            'level_name_ar' => 'مستوى ترتيب مقلوب '.uniqid(),
            'applicable_track' => 'both',
            'level_order' => 12,
            'prerequisite_level_id' => $highSchool->qualification_level_id,
        ])->assertStatus(422);

        ReferenceCacheService::clearCache(false);
    }
}
