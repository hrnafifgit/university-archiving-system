<?php

namespace Database\Seeders;

use App\Models\UnitType;
use App\Services\ReferenceCacheService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PersonnelRecordsMasterSeeder extends Seeder
{
    /**
     * Seed reference lookup tables & Ibb University organizational tree matching ERD-MAIN.
     */
    public function run(): void
    {
        // 1. الدول (Countries)
        $countries = [
            ['country_name_ar' => 'الجمهورية اليمنية'],
            ['country_name_ar' => 'جمهورية مصر العربية'],
            ['country_name_ar' => 'المملكة العربية السعودية'],
            ['country_name_ar' => 'جمهورية الهند'],
            ['country_name_ar' => 'ماليزيا'],
            ['country_name_ar' => 'المملكة الأردنية الهاشمية'],
            ['country_name_ar' => 'جمهورية العراق'],
            ['country_name_ar' => 'الجمهورية العربية السورية'],
            ['country_name_ar' => 'روسيا الاتحادية'],
            ['country_name_ar' => 'ألمانيا الاتحادية'],
        ];
        foreach ($countries as $c) {
            DB::table('countries')->insertOrIgnore($c);
        }

        // 2. جهات التعيين (Appointing Authorities)
        $authorities = [
            'رئاسة الجمهورية',
            'رئاسة مجلس الوزراء',
            'وزارة التعليم العالي والبحث العلمي',
            'وزارة الخدمة المدنية والتأمينات',
            'جامعة إب',
            'رئاسة الجامعة',
            'أخرى',
        ];
        foreach ($authorities as $nameAr) {
            DB::table('appointing_authorities')->insertOrIgnore(['name_ar' => $nameAr]);
        }

        // 3. الحالات الوظيفية (Employment Statuses)
        $statuses = [
            ['status_name_ar' => 'موجود'],
            ['status_name_ar' => 'موفد بالخارج'],
            ['status_name_ar' => 'موفد بالداخل'],
            ['status_name_ar' => 'إجازة تفرغ علمي'],
            ['status_name_ar' => 'إجازة تفرغ براتب'],
            ['status_name_ar' => 'إجازة بدون راتب'],
            ['status_name_ar' => 'منتدب'],
            ['status_name_ar' => 'مهمة وطنية'],
            ['status_name_ar' => 'مفرغ للدراسة'],
            ['status_name_ar' => 'بلغ أجل التقاعد'],
            ['status_name_ar' => 'منقول من الجامعة'],
            ['status_name_ar' => 'مريض'],
            ['status_name_ar' => 'منقطع'],
        ];
        foreach ($statuses as $st) {
            DB::table('employment_statuses')->insertOrIgnore($st);
        }

        // 4. المواقف الوظيفية (Job Positions)
        $positions = [
            ['position_name_ar' => 'مثبت'],
            ['position_name_ar' => 'بدون راتب'],
            ['position_name_ar' => 'خفض واضافة'],
            ['position_name_ar' => 'احلال'],
            ['position_name_ar' => 'بدل'],
            ['position_name_ar' => 'متعاقد'],
        ];
        foreach ($positions as $pos) {
            DB::table('job_positions')->insertOrIgnore($pos);
        }

        // 5. الرتب العلمية (Academic Ranks)
        $ranks = [
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_name_ar' => 'أستاذ', 'rank_order' => 1],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_name_ar' => 'أستاذ مشارك', 'rank_order' => 2],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_name_ar' => 'أستاذ مساعد', 'rank_order' => 3],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_name_ar' => 'مدرس', 'rank_order' => 4],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_name_ar' => 'معيد', 'rank_order' => 5],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_name_ar' => 'باحث', 'rank_order' => 6],
        ];
        foreach ($ranks as $rnk) {
            DB::table('academic_ranks')->insertOrIgnore($rnk);
        }

        // 6. الدرجات الوظيفية (Job Grades — الدرجة الأولى إلى الخامسة عشرة للإداريين فقط)
        $grades = [
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G1', 'grade_name_ar' => 'الدرجة الأولى'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G2', 'grade_name_ar' => 'الدرجة الثانية'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G3', 'grade_name_ar' => 'الدرجة الثالثة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G4', 'grade_name_ar' => 'الدرجة الرابعة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G5', 'grade_name_ar' => 'الدرجة الخامسة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G6', 'grade_name_ar' => 'الدرجة السادسة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G7', 'grade_name_ar' => 'الدرجة السابعة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G8', 'grade_name_ar' => 'الدرجة الثامنة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G9', 'grade_name_ar' => 'الدرجة التاسعة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G10', 'grade_name_ar' => 'الدرجة العاشرة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G11', 'grade_name_ar' => 'الدرجة الحادية عشرة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G12', 'grade_name_ar' => 'الدرجة الثانية عشرة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G13', 'grade_name_ar' => 'الدرجة الثالثة عشرة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G14', 'grade_name_ar' => 'الدرجة الرابعة عشرة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G15', 'grade_name_ar' => 'الدرجة الخامسة عشرة'],
        ];
        foreach ($grades as $grd) {
            $existing = DB::table('job_grades')->where('grade_code', $grd['grade_code'])->first();
            if ($existing) {
                DB::table('job_grades')->where('job_grade_id', $existing->job_grade_id)->update([
                    'grade_name_ar' => $grd['grade_name_ar'],
                ]);
            } else {
                DB::table('job_grades')->insert($grd);
            }
        }

        // 7. المسميات الوظيفية (Job Titles)
        $jobTitles = [
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'عضو هيئة تدريس'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'معيد / عضو هيئة تدريس مساعد'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'عميد كلية'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'نائب عميد'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'رئيس قسم علمي'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'مدير عام'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'مدير إدارة'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'أخصائي شؤون إدارية'],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'محاضر متعاقد بالساعات'],
        ];
        foreach ($jobTitles as $jt) {
            DB::table('job_titles')->insertOrIgnore($jt);
        }

        // 8. أنواع القرارات الإدارية (Decision Types)
        $decisionTypes = [
            ['type_name_ar' => 'قرار تعيين رسمي', 'requires_end_date' => false],
            ['type_name_ar' => 'قرار ترقية علمية', 'requires_end_date' => false],
            ['type_name_ar' => 'قرار تثبيت وظيفي', 'requires_end_date' => false],
            ['type_name_ar' => 'قرار إيفاد للدراسة', 'requires_end_date' => true],
            ['type_name_ar' => 'قرار تفرغ علمي', 'requires_end_date' => true],
            ['type_name_ar' => 'قرار تكليف إداري', 'requires_end_date' => true],
            ['type_name_ar' => 'قرار ندب أو إعارة', 'requires_end_date' => true],
            ['type_name_ar' => 'قرار نقل وظيفي', 'requires_end_date' => false],
            ['type_name_ar' => 'عقد عمل بالساعات', 'requires_end_date' => true],
            ['type_name_ar' => 'قرار إجازة بدون راتب', 'requires_end_date' => true],
            ['type_name_ar' => 'قرار إنهاء إيفاد', 'requires_end_date' => false],
            ['type_name_ar' => 'قرار تسوية وظيفية', 'requires_end_date' => false],
            ['type_name_ar' => 'قرار تشكيل لجان', 'requires_end_date' => true],
            ['type_name_ar' => 'قرار فصل / إنهاء خدمة', 'requires_end_date' => false],
            ['type_name_ar' => 'أخرى', 'requires_end_date' => false],
        ];
        foreach ($decisionTypes as $dt) {
            DB::table('decision_types')->updateOrInsert(['type_name_ar' => $dt['type_name_ar']], $dt);
        }

        // 9. مستويات المؤهلات (Qualification Levels):
        // مستويات إدارية غير متسلسلة (level_order = null) + مستويات جامعية/أكاديمية متسلسلة تصاعدياً
        $qualLevels = [
            ['level_name_ar' => 'بدون', 'level_order' => null, 'applicable_track' => 'administrative', 'prereq_name' => null],
            ['level_name_ar' => 'يقرأ ويكتب', 'level_order' => null, 'applicable_track' => 'administrative', 'prereq_name' => null],
            ['level_name_ar' => 'دبلوم بعد الإعدادية (قبل الثانوية)', 'level_order' => null, 'applicable_track' => 'administrative', 'prereq_name' => null],
            ['level_name_ar' => 'ثانوية عامة', 'level_order' => null, 'applicable_track' => 'administrative', 'prereq_name' => null],
            ['level_name_ar' => 'دبلوم بعد الثانوية', 'level_order' => null, 'applicable_track' => 'administrative', 'prereq_name' => null],
            ['level_name_ar' => 'بكالوريوس', 'level_order' => 6, 'applicable_track' => 'both', 'prereq_name' => null],
            ['level_name_ar' => 'دبلوم عالي', 'level_order' => 7, 'applicable_track' => 'both', 'prereq_name' => 'بكالوريوس'],
            ['level_name_ar' => 'ماجستير', 'level_order' => 8, 'applicable_track' => 'both', 'prereq_name' => 'بكالوريوس'],
            ['level_name_ar' => 'دكتوراه', 'level_order' => 9, 'applicable_track' => 'both', 'prereq_name' => 'ماجستير'],
            ['level_name_ar' => 'دكتوراه مهنية', 'level_order' => 10, 'applicable_track' => 'both', 'prereq_name' => 'ماجستير'],
            ['level_name_ar' => 'بورد', 'level_order' => 11, 'applicable_track' => 'both', 'prereq_name' => 'ماجستير'],
        ];
        foreach ($qualLevels as $ql) {
            DB::table('qualification_levels')->updateOrInsert(
                ['level_name_ar' => $ql['level_name_ar']],
                [
                    'level_order' => $ql['level_order'],
                    'applicable_track' => $ql['applicable_track'],
                    'prerequisite_level_id' => null,
                ]
            );
        }
        $qualIdsByName = DB::table('qualification_levels')->pluck('qualification_level_id', 'level_name_ar');
        foreach ($qualLevels as $ql) {
            if (! empty($ql['prereq_name']) && isset($qualIdsByName[$ql['level_name_ar']], $qualIdsByName[$ql['prereq_name']])) {
                DB::table('qualification_levels')
                    ->where('qualification_level_id', $qualIdsByName[$ql['level_name_ar']])
                    ->update(['prerequisite_level_id' => $qualIdsByName[$ql['prereq_name']]]);
            }
        }

        // 9b. تقديرات المؤهلات (Qualification Grades)
        $qualGrades = [
            ['grade_name_ar' => 'ممتاز مع مرتبة الشرف', 'sort_order' => 0],
            ['grade_name_ar' => 'ممتاز', 'sort_order' => 1],
            ['grade_name_ar' => 'جيد جداً', 'sort_order' => 2],
            ['grade_name_ar' => 'جيد', 'sort_order' => 3],
            ['grade_name_ar' => 'مقبول', 'sort_order' => 4],
        ];
        foreach ($qualGrades as $qg) {
            DB::table('qualification_grades')->updateOrInsert(['grade_name_ar' => $qg['grade_name_ar']], $qg);
        }

        // 10. أنواع الوثائق (Document Types)
        $docTypes = [
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'البطاقة الشخصية / جواز السفر', 'applies_to' => 'employee', 'is_required_by_default' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'الصورة الشخصية الرسمية', 'applies_to' => 'employee', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'السيرة الذاتية (C.V)', 'applies_to' => 'employee', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'وثيقة شهادة البكالوريوس مع السجل', 'applies_to' => 'qualification', 'is_required_by_default' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'وثيقة شهادة الماجستير مع المعادلة', 'applies_to' => 'qualification', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'وثيقة شهادة الدكتوراه مع المعادلة', 'applies_to' => 'qualification', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'أصل قرار التعيين بالجامعة', 'applies_to' => 'decision', 'is_required_by_default' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'أصل قرار الترقية العلمية', 'applies_to' => 'decision', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'قرار الإيفاد والتفرغ الدراسي', 'applies_to' => 'decision', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'بيان الحالة والخدمة الوظيفية', 'applies_to' => 'employment', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'قرار إداري رسمي', 'applies_to' => 'decision', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'فتوى الخدمة المدنية', 'applies_to' => 'employee', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'التعزيز المالي من وزارة المالية', 'applies_to' => 'employee', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'وثائق الصحة والتأمين', 'applies_to' => 'employee', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'قرار تكليف داخلي بالجامعة', 'applies_to' => 'decision', 'is_required_by_default' => false],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'نموذج عقد متعاقد', 'applies_to' => 'contract', 'is_required_by_default' => false],
        ];
        foreach ($docTypes as $dtp) {
            $existing = DB::table('document_types')->where('type_name_ar', $dtp['type_name_ar'])->first();
            if ($existing) {
                DB::table('document_types')->where('document_type_id', $existing->document_type_id)->update([
                    'applies_to' => $dtp['applies_to'],
                    'is_required_by_default' => $dtp['is_required_by_default'],
                ]);
            } else {
                DB::table('document_types')->insert($dtp);
            }
        }

        // 11. أنواع الوحدات التنظيمية (Unit Types)
        $unitTypes = [
            ['type_name_ar' => 'جامعة', 'is_top_branch' => false, 'scope_level' => 'university'],
            ['type_name_ar' => 'كلية', 'is_top_branch' => true, 'scope_level' => 'faculty'],
            ['type_name_ar' => 'كلية فرعية', 'is_top_branch' => true, 'scope_level' => 'faculty'],
            ['type_name_ar' => 'مركز', 'is_top_branch' => true, 'scope_level' => 'faculty'],
            ['type_name_ar' => 'معهد', 'is_top_branch' => true, 'scope_level' => 'faculty'],
            ['type_name_ar' => 'إدارة عامة', 'is_top_branch' => true, 'scope_level' => 'faculty'],
            ['type_name_ar' => 'قسم علمي / إداري', 'is_top_branch' => false, 'scope_level' => 'department'],
            ['type_name_ar' => 'مكتب', 'is_top_branch' => false, 'scope_level' => 'department'],
            ['type_name_ar' => 'وحدة', 'is_top_branch' => false, 'scope_level' => 'unit'],
            ['type_name_ar' => 'أخرى', 'is_top_branch' => false, 'scope_level' => 'unit'],
        ];
        foreach ($unitTypes as $ut) {
            DB::table('unit_types')->updateOrInsert(['type_name_ar' => $ut['type_name_ar']], $ut);
        }
        $unitTypeIds = DB::table('unit_types')
            ->get(['unit_type_id', 'type_name_ar'])
            ->mapWithKeys(fn (object $ut): array => [
                UnitType::arabicNameToSemanticKey((string) $ut->type_name_ar) ?? (string) $ut->type_name_ar => $ut->unit_type_id,
            ]);

        // 12. الهيكل التنظيمي الهرمي لجامعة إب (Organizational Units)
        $existingUniv = DB::table('organizational_units')->whereNull('parent_unit_id')->first();
        if ($existingUniv) {
            $univId = $existingUniv->organizational_unit_id;
        } else {
            $univId = Str::uuid()->toString();
            DB::table('organizational_units')->insert([
                'organizational_unit_id' => $univId,
                'parent_unit_id' => null,
                'unit_name_ar' => 'جامعة إب',
                'unit_type_id' => $unitTypeIds['university'],
                'is_active' => true,
            ]);
        }

        $collegesAndCenters = [
            ['code' => 'DENT', 'name' => 'كلية طب الاسنان', 'type' => 'faculty', 'depts' => [
                'قسم تقويم الاسنان',
                'قسم جراحة الفم والفكين',
                'قسم العلوم الاساسية',
                'قسم التقويم',
                'قسم التعويضات الثابتة',
            ]],
            ['code' => 'ARTS', 'name' => 'كلية الاداب', 'type' => 'faculty', 'depts' => [
                'قسم الجغرافيا',
                'قسم اللغة الانجليزية',
                'قسم اللغة العربية',
                'قسم التاريخ',
                'قسم علم الاجتماع',
                'قسم علوم القران والدراسات الاسلامية',
            ]],
            ['code' => 'ENG', 'name' => 'كلية الهندسة', 'type' => 'faculty', 'depts' => [
                'قسم الهندسة الكهربائية',
                'قسم الهندسة المعمارية',
                'قسم الهندسة المدنية',
            ]],
            ['code' => 'SCI', 'name' => 'كلية الحاسبات والعلوم التطبيقية', 'type' => 'faculty', 'depts' => [
                'قسم الكيمياء',
                'قسم الميكروبيولوجي',
                'قسم علوم الحياة',
                'قسم رياضيات حاسوب',
                'قسم الفيزياء',
                'قسم الرياضيات',
                'قسم علوم الحاسوب وتقنية المعلومات',
            ]],
            ['code' => 'RARE_SCI_EDU', 'name' => 'كلية العلوم التطبيقية والتربوية النادرة', 'type' => 'faculty', 'depts' => [
                'قسم العلوم التربوية',
                'قسم معلم حاسوب',
            ]],
            ['code' => 'ADMIN_SCI', 'name' => 'كلية العلوم الادارية', 'type' => 'faculty', 'depts' => [
                'قسم ادارة الاعمال',
                'قسم المحاسبة',
                'قسم العلوم المالية والمصرفية',
                'قسم السياحة وادارة الفنادق',
                'قسم الادارة العامة',
            ]],
            ['code' => 'EDU', 'name' => 'كلية التربية', 'type' => 'faculty', 'depts' => [
                'قسم التربية الفنية',
                'قسم العلوم النفسية والتربوية',
                'قسم الادارة واصول التربية',
                'قسم المناهج وطرق التدريس',
                'قسم التنمية البشرية والتعليم المستمر',
                'قسم تكنولوجيا التعليم',
            ]],
            ['code' => 'AGRI', 'name' => 'كلية الزراعة وعلوم الاغذية', 'type' => 'faculty', 'depts' => [
                'قسم الاقتصاد والارشاد الزراعي',
                'قسم الانتاج النباتي',
                'قسم علوم وتكنولوجيا الاغذية',
                'قسم الانتاج الحيواني',
            ]],
            ['code' => 'MED', 'name' => 'كلية الطب والعلوم الصحية', 'type' => 'faculty', 'depts' => [
                'قسم الطب البشري',
                'قسم المختبرات',
                'قسم التغذية السريرية',
            ]],
            ['code' => 'LAW', 'name' => 'كلية القانون', 'type' => 'faculty', 'depts' => [
                'عام',
            ]],
            ['code' => 'SADDAH', 'name' => 'الكلية النوعية بالسده', 'type' => 'college', 'depts' => [
                'عام',
            ]],
            ['code' => 'COMP_CENTER', 'name' => 'مركز الحاسوب', 'type' => 'center', 'depts' => [
                'عام',
            ]],
            ['code' => 'CONT_EDU', 'name' => 'مركز التعليم المستمر', 'type' => 'center', 'depts' => [
                'عام',
            ]],
            ['code' => 'GUIDANCE_CENTER', 'name' => 'مركز الارشاد', 'type' => 'center', 'depts' => [
                'عام',
            ]],
            ['code' => 'LANG_CENTER', 'name' => 'مركز اللغات', 'type' => 'center', 'depts' => [
                'عام',
            ]],
            ['code' => 'ENV_CENTER', 'name' => 'مركز البيئة', 'type' => 'center', 'depts' => [
                'عام',
            ]],
        ];

        foreach ($collegesAndCenters as $college) {
            $existingCollege = DB::table('organizational_units')
                ->where('parent_unit_id', $univId)
                ->where('unit_name_ar', $college['name'])
                ->first();
            if ($existingCollege) {
                $collegeId = $existingCollege->organizational_unit_id;
            } else {
                $collegeId = Str::uuid()->toString();
                DB::table('organizational_units')->insert([
                    'organizational_unit_id' => $collegeId,
                    'parent_unit_id' => $univId,
                    'unit_name_ar' => $college['name'],
                    'unit_type_id' => $unitTypeIds[$college['type']] ?? $unitTypeIds['faculty'],
                    'is_active' => true,
                ]);
            }

            foreach ($college['depts'] as $deptName) {
                $existingDept = DB::table('organizational_units')
                    ->where('parent_unit_id', $collegeId)
                    ->where('unit_name_ar', $deptName)
                    ->first();
                if (! $existingDept) {
                    DB::table('organizational_units')->insert([
                        'organizational_unit_id' => Str::uuid()->toString(),
                        'parent_unit_id' => $collegeId,
                        'unit_name_ar' => $deptName,
                        'unit_type_id' => $unitTypeIds['department'],
                        'is_active' => true,
                    ]);
                }
            }
        }

        ReferenceCacheService::clearCache();
    }
}
