<?php

namespace Database\Seeders;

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
            ['country_name_ar' => 'الجمهورية اليمنية', 'country_name_en' => 'Yemen', 'iso_code' => 'YE'],
            ['country_name_ar' => 'جمهورية مصر العربية', 'country_name_en' => 'Egypt', 'iso_code' => 'EG'],
            ['country_name_ar' => 'المملكة العربية السعودية', 'country_name_en' => 'Saudi Arabia', 'iso_code' => 'SA'],
            ['country_name_ar' => 'جمهورية الهند', 'country_name_en' => 'India', 'iso_code' => 'IN'],
            ['country_name_ar' => 'ماليزيا', 'country_name_en' => 'Malaysia', 'iso_code' => 'MY'],
            ['country_name_ar' => 'المملكة الأردنية الهاشمية', 'country_name_en' => 'Jordan', 'iso_code' => 'JO'],
            ['country_name_ar' => 'جمهورية العراق', 'country_name_en' => 'Iraq', 'iso_code' => 'IQ'],
            ['country_name_ar' => 'الجمهورية العربية السورية', 'country_name_en' => 'Syria', 'iso_code' => 'SY'],
            ['country_name_ar' => 'روسيا الاتحادية', 'country_name_en' => 'Russia', 'iso_code' => 'RU'],
            ['country_name_ar' => 'ألمانيا الاتحادية', 'country_name_en' => 'Germany', 'iso_code' => 'DE'],
        ];
        foreach ($countries as $c) {
            DB::table('countries')->insertOrIgnore($c);
        }

        // 2. الحالات الوظيفية (Employment Statuses)
        $statuses = [
            ['status_code' => 'ACTIVE', 'status_name_ar' => 'موجود', 'status_name_en' => 'Active', 'is_active_status' => true],
            ['status_code' => 'SCHOLARSHIP_OUT', 'status_name_ar' => 'موفد بالخارج', 'status_name_en' => 'Scholarship Abroad', 'is_active_status' => true],
            ['status_code' => 'SCHOLARSHIP_IN', 'status_name_ar' => 'موفد بالداخل', 'status_name_en' => 'Scholarship Internal', 'is_active_status' => true],
            ['status_code' => 'SABBATICAL', 'status_name_ar' => 'إجازة تفرغ علمي', 'status_name_en' => 'Sabbatical Leave', 'is_active_status' => true],
            ['status_code' => 'PAID_LEAVE', 'status_name_ar' => 'إجازة تفرغ براتب', 'status_name_en' => 'Paid Leave', 'is_active_status' => true],
            ['status_code' => 'UNPAID_LEAVE', 'status_name_ar' => 'إجازة بدون راتب', 'status_name_en' => 'Unpaid Leave', 'is_active_status' => true],
            ['status_code' => 'SECONDMENT', 'status_name_ar' => 'منتدب', 'status_name_en' => 'Seconded', 'is_active_status' => true],
            ['status_code' => 'NATIONAL_MISSION', 'status_name_ar' => 'مهمة وطنية', 'status_name_en' => 'National Mission', 'is_active_status' => true],
            ['status_code' => 'STUDY_LEAVE', 'status_name_ar' => 'مفرغ للدراسة', 'status_name_en' => 'Study Leave', 'is_active_status' => true],
            ['status_code' => 'RETIRED', 'status_name_ar' => 'بلغ أجل التقاعد', 'status_name_en' => 'Retired', 'is_active_status' => false],
            ['status_code' => 'TRANSFERRED', 'status_name_ar' => 'منقول من الجامعة', 'status_name_en' => 'Transferred', 'is_active_status' => false],
            ['status_code' => 'SICK_LEAVE', 'status_name_ar' => 'مريض', 'status_name_en' => 'Sick Leave', 'is_active_status' => true],
            ['status_code' => 'DISCONTINUED', 'status_name_ar' => 'منقطع', 'status_name_en' => 'Discontinued', 'is_active_status' => false],
        ];
        foreach ($statuses as $st) {
            DB::table('employment_statuses')->insertOrIgnore($st);
        }

        // 3. المواقف الوظيفية (Job Positions — جديد وفق المخطط)
        $positions = [
            ['position_code' => 'PERMANENT', 'position_name_ar' => 'مثبت', 'position_name_en' => 'Permanent', 'is_active' => true],
            ['position_code' => 'UNPAID', 'position_name_ar' => 'بدون راتب', 'position_name_en' => 'Without Salary', 'is_active' => true],
            ['position_code' => 'REDUCE_ADD', 'position_name_ar' => 'خفض واضافة', 'position_name_en' => 'Reduce and Add', 'is_active' => true],
            ['position_code' => 'REPLACEMENT', 'position_name_ar' => 'احلال', 'position_name_en' => 'Replacement', 'is_active' => true],
            ['position_code' => 'SUBSTITUTE', 'position_name_ar' => 'بدل', 'position_name_en' => 'Substitute', 'is_active' => true],
            ['position_code' => 'CONTRACT', 'position_name_ar' => 'متعاقد', 'position_name_en' => 'Contract', 'is_active' => true],
        ];
        foreach ($positions as $pos) {
            DB::table('job_positions')->insertOrIgnore($pos);
        }

        // 4. حالات كشف الراتب (Payroll Statuses — جديد وفق المخطط)
        $payrollStatuses = [
            ['status_code' => 'CONTINUOUS', 'status_name_ar' => 'مستمر', 'scope' => 'all', 'is_active' => true],
            ['status_code' => 'DISCONTINUED', 'status_name_ar' => 'منقطع', 'scope' => 'all', 'is_active' => true],
            ['status_code' => 'SCHOLARSHIP', 'status_name_ar' => 'ايفاد', 'scope' => 'academic', 'is_active' => true],
            ['status_code' => 'SABBATICAL', 'status_name_ar' => 'تفرغ علمي', 'scope' => 'academic', 'is_active' => true],
            ['status_code' => 'UNPAID_LEAVE', 'status_name_ar' => 'اجازه بدون راتب', 'scope' => 'all', 'is_active' => true],
            ['status_code' => 'RETIREMENT_TERM', 'status_name_ar' => 'بالغي احد الاجلين', 'scope' => 'all', 'is_active' => true],
            ['status_code' => 'DECEASED', 'status_name_ar' => 'متوفي', 'scope' => 'all', 'is_active' => true],
            ['status_code' => 'IMBALANCES_2017', 'status_name_ar' => 'اختلالات 2017', 'scope' => 'all', 'is_active' => true],
        ];
        foreach ($payrollStatuses as $pst) {
            DB::table('payroll_statuses')->insertOrIgnore($pst);
        }

        // 5. الرتب العلمية (Academic Ranks)
        $ranks = [
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_code' => 'PROF', 'rank_name_ar' => 'أستاذ', 'rank_name_en' => 'Professor', 'rank_order' => 1],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_code' => 'ASSOC_PROF', 'rank_name_ar' => 'أستاذ مشارك', 'rank_name_en' => 'Associate Professor', 'rank_order' => 2],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_code' => 'ASST_PROF', 'rank_name_ar' => 'أستاذ مساعد', 'rank_name_en' => 'Assistant Professor', 'rank_order' => 3],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_code' => 'LECTURER', 'rank_name_ar' => 'مدرس', 'rank_name_en' => 'Lecturer', 'rank_order' => 4],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_code' => 'TEACHING_ASST', 'rank_name_ar' => 'معيد', 'rank_name_en' => 'Teaching Assistant', 'rank_order' => 5],
            ['academic_rank_id' => Str::uuid()->toString(), 'rank_code' => 'RESEARCHER', 'rank_name_ar' => 'باحث', 'rank_name_en' => 'Researcher', 'rank_order' => 6],
        ];
        foreach ($ranks as $rnk) {
            DB::table('academic_ranks')->insertOrIgnore($rnk);
        }

        // 6. الدرجات الوظيفية (Job Grades — الدرجة الأولى إلى الخامسة عشرة للإداريين فقط)
        $grades = [
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G1', 'grade_name_ar' => 'الدرجة الأولى', 'grade_name_en' => 'Grade 1', 'description' => 'الأمين العام والأمين العام المساعد'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G2', 'grade_name_ar' => 'الدرجة الثانية', 'grade_name_en' => 'Grade 2', 'description' => 'وكيل / نائب مدير عام'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G3', 'grade_name_ar' => 'الدرجة الثالثة', 'grade_name_en' => 'Grade 3', 'description' => 'المدراء العموم (بقرار مجلس الوزراء)'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G4', 'grade_name_ar' => 'الدرجة الرابعة', 'grade_name_en' => 'Grade 4', 'description' => 'مدير إدارة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G5', 'grade_name_ar' => 'الدرجة الخامسة', 'grade_name_en' => 'Grade 5', 'description' => 'رئيس قسم إداري'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G6', 'grade_name_ar' => 'الدرجة السادسة', 'grade_name_en' => 'Grade 6', 'description' => 'أخصائي أول'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G7', 'grade_name_ar' => 'الدرجة السابعة', 'grade_name_en' => 'Grade 7', 'description' => 'أخصائي'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G8', 'grade_name_ar' => 'الدرجة الثامنة', 'grade_name_en' => 'Grade 8', 'description' => 'موظف إداري / فني'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G9', 'grade_name_ar' => 'الدرجة التاسعة', 'grade_name_en' => 'Grade 9', 'description' => 'موظف إداري / مساعد'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G10', 'grade_name_ar' => 'الدرجة العاشرة', 'grade_name_en' => 'Grade 10', 'description' => 'كاتب / فني'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G11', 'grade_name_ar' => 'الدرجة الحادية عشرة', 'grade_name_en' => 'Grade 11', 'description' => 'كاتب / منفذ'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G12', 'grade_name_ar' => 'الدرجة الثانية عشرة', 'grade_name_en' => 'Grade 12', 'description' => 'موظف خدمات إدارية'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G13', 'grade_name_ar' => 'الدرجة الثالثة عشرة', 'grade_name_en' => 'Grade 13', 'description' => 'معاون خدمة'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G14', 'grade_name_ar' => 'الدرجة الرابعة عشرة', 'grade_name_en' => 'Grade 14', 'description' => 'حارس / عامل'],
            ['job_grade_id' => Str::uuid()->toString(), 'grade_code' => 'G15', 'grade_name_ar' => 'الدرجة الخامسة عشرة', 'grade_name_en' => 'Grade 15', 'description' => 'الدرجة الخامسة عشرة'],
        ];
        foreach ($grades as $grd) {
            $existing = DB::table('job_grades')->where('grade_code', $grd['grade_code'])->first();
            if ($existing) {
                DB::table('job_grades')->where('job_grade_id', $existing->job_grade_id)->update([
                    'grade_name_ar' => $grd['grade_name_ar'],
                    'grade_name_en' => $grd['grade_name_en'],
                    'description' => $grd['description'],
                ]);
            } else {
                DB::table('job_grades')->insert($grd);
            }
        }

        // 7. المسميات الوظيفية (Job Titles — تخدم السجل الوظيفي وكشف الراتب)
        $jobTitles = [
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'عضو هيئة تدريس', 'title_name_en' => 'Faculty Member', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'معيد / عضو هيئة تدريس مساعد', 'title_name_en' => 'Teaching Assistant', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'عميد كلية', 'title_name_en' => 'College Dean', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'نائب عميد', 'title_name_en' => 'Vice Dean', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'رئيس قسم علمي', 'title_name_en' => 'Department Chair', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'مدير عام', 'title_name_en' => 'General Director', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'مدير إدارة', 'title_name_en' => 'Department Manager', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'أخصائي شؤون إدارية', 'title_name_en' => 'Administrative Specialist', 'is_active' => true],
            ['job_title_id' => Str::uuid()->toString(), 'title_name_ar' => 'محاضر متعاقد بالساعات', 'title_name_en' => 'Hourly Lecturer', 'is_active' => true],
        ];
        foreach ($jobTitles as $jt) {
            DB::table('job_titles')->insertOrIgnore($jt);
        }

        // 8. أنواع القرارات الإدارية (Decision Types)
        $decisionTypes = [
            ['type_code' => 'APPOINTMENT', 'type_name_ar' => 'قرار تعيين رسمي', 'type_name_en' => 'Official Appointment', 'requires_end_date' => false, 'is_active' => true],
            ['type_code' => 'PROMOTION', 'type_name_ar' => 'قرار ترقية علمية', 'type_name_en' => 'Academic Promotion', 'requires_end_date' => false, 'is_active' => true],
            ['type_code' => 'CONFIRMATION', 'type_name_ar' => 'قرار تثبيت وظيفي', 'type_name_en' => 'Job Confirmation', 'requires_end_date' => false, 'is_active' => true],
            ['type_code' => 'SCHOLARSHIP', 'type_name_ar' => 'قرار إيفاد للدراسة', 'type_name_en' => 'Scholarship Assignment', 'requires_end_date' => true, 'is_active' => true],
            ['type_code' => 'SABBATICAL', 'type_name_ar' => 'قرار تفرغ علمي', 'type_name_en' => 'Sabbatical Leave', 'requires_end_date' => true, 'is_active' => true],
            ['type_code' => 'ASSIGNMENT', 'type_name_ar' => 'قرار تكليف إداري', 'type_name_en' => 'Administrative Assignment', 'requires_end_date' => true, 'is_active' => true],
            ['type_code' => 'SECONDMENT', 'type_name_ar' => 'قرار ندب أو إعارة', 'type_name_en' => 'Secondment Decision', 'requires_end_date' => true, 'is_active' => true],
            ['type_code' => 'TRANSFER', 'type_name_ar' => 'قرار نقل وظيفي', 'type_name_en' => 'Transfer Decision', 'requires_end_date' => false, 'is_active' => true],
            ['type_code' => 'CONTRACT', 'type_name_ar' => 'عقد عمل بالساعات', 'type_name_en' => 'Hourly Contract', 'requires_end_date' => true, 'is_active' => true],
            ['type_code' => 'LEAVE', 'type_name_ar' => 'قرار إجازة بدون راتب', 'type_name_en' => 'Unpaid Leave Decision', 'requires_end_date' => true, 'is_active' => true],
            ['type_code' => 'END_SCHOLARSHIP', 'type_name_ar' => 'قرار إنهاء إيفاد', 'type_name_en' => 'End Scholarship Decision', 'requires_end_date' => false, 'is_active' => true],
            ['type_code' => 'SETTLEMENT', 'type_name_ar' => 'قرار تسوية وظيفية', 'type_name_en' => 'Job Settlement Decision', 'requires_end_date' => false, 'is_active' => true],
            ['type_code' => 'COMMITTEES', 'type_name_ar' => 'قرار تشكيل لجان', 'type_name_en' => 'Committee Formation Decision', 'requires_end_date' => true, 'is_active' => true],
            ['type_code' => 'TERMINATION', 'type_name_ar' => 'قرار فصل / إنهاء خدمة', 'type_name_en' => 'Termination Decision', 'requires_end_date' => false, 'is_active' => true],
            ['type_code' => 'OTHER', 'type_name_ar' => 'أخرى', 'type_name_en' => 'Other Decision', 'requires_end_date' => false, 'is_active' => true],
        ];
        foreach ($decisionTypes as $dt) {
            $existing = DB::table('decision_types')->where('type_code', $dt['type_code'])->first();
            if ($existing) {
                DB::table('decision_types')->where('decision_type_id', $existing->decision_type_id)->update([
                    'type_name_ar' => $dt['type_name_ar'],
                    'type_name_en' => $dt['type_name_en'],
                    'requires_end_date' => $dt['requires_end_date'],
                ]);
            } else {
                DB::table('decision_types')->insert($dt);
            }
        }

        // 9. مستويات المؤهلات (Qualification Levels — تشمل كافة المستويات الإدارية والأكاديمية)
        $qualLevels = [
            ['level_code' => 'NONE', 'level_name_ar' => 'بدون', 'level_name_en' => 'None', 'level_order' => 1],
            ['level_code' => 'LITERATE', 'level_name_ar' => 'يقرأ ويكتب', 'level_name_en' => 'Literate', 'level_order' => 2],
            ['level_code' => 'POST_PREP_DIPLOMA', 'level_name_ar' => 'دبلوم بعد الإعدادية (قبل الثانوية)', 'level_name_en' => 'Post-Preparatory Diploma', 'level_order' => 3],
            ['level_code' => 'HIGH_SCHOOL', 'level_name_ar' => 'ثانوية عامة', 'level_name_en' => 'High School', 'level_order' => 4],
            ['level_code' => 'POST_SEC_DIPLOMA', 'level_name_ar' => 'دبلوم بعد الثانوية', 'level_name_en' => 'Post-Secondary Diploma', 'level_order' => 5],
            ['level_code' => 'BACHELOR', 'level_name_ar' => 'بكالوريوس', 'level_name_en' => 'Bachelor', 'level_order' => 6],
            ['level_code' => 'HIGHER_DIPLOMA', 'level_name_ar' => 'دبلوم عالي', 'level_name_en' => 'Higher Diploma', 'level_order' => 7],
            ['level_code' => 'MASTER', 'level_name_ar' => 'ماجستير', 'level_name_en' => 'Master', 'level_order' => 8],
            ['level_code' => 'DOCTORATE', 'level_name_ar' => 'دكتوراه', 'level_name_en' => 'Doctorate', 'level_order' => 9],
            ['level_code' => 'PROF_DOCTORATE', 'level_name_ar' => 'دكتوراه مهنية', 'level_name_en' => 'Professional Doctorate', 'level_order' => 10],
            ['level_code' => 'BOARD', 'level_name_ar' => 'بورد', 'level_name_en' => 'Board', 'level_order' => 11],
        ];
        foreach ($qualLevels as $ql) {
            $existing = DB::table('qualification_levels')->where('level_code', $ql['level_code'])->first();
            if ($existing) {
                DB::table('qualification_levels')->where('qualification_level_id', $existing->qualification_level_id)->update([
                    'level_name_ar' => $ql['level_name_ar'],
                    'level_name_en' => $ql['level_name_en'],
                    'level_order' => $ql['level_order'],
                ]);
            } else {
                DB::table('qualification_levels')->insert($ql);
            }
        }

        // 10. أنواع الوثائق (Document Types)
        $docTypes = [
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'PERSONAL_ID', 'type_name_ar' => 'البطاقة الشخصية / جواز السفر', 'type_name_en' => 'Personal ID / Passport', 'applies_to' => 'employee', 'is_required_by_default' => true, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'PHOTO', 'type_name_ar' => 'الصورة الشخصية الرسمية', 'type_name_en' => 'Official Photo', 'applies_to' => 'employee', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'CV', 'type_name_ar' => 'السيرة الذاتية (C.V)', 'type_name_en' => 'Curriculum Vitae', 'applies_to' => 'employee', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'BACHELOR_CERT', 'type_name_ar' => 'وثيقة شهادة البكالوريوس مع السجل', 'type_name_en' => 'Bachelor Certificate', 'applies_to' => 'qualification', 'is_required_by_default' => true, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'MASTER_CERT', 'type_name_ar' => 'وثيقة شهادة الماجستير مع المعادلة', 'type_name_en' => 'Master Certificate', 'applies_to' => 'qualification', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'DOCTORATE_CERT', 'type_name_ar' => 'وثيقة شهادة الدكتوراه مع المعادلة', 'type_name_en' => 'Doctorate Certificate', 'applies_to' => 'qualification', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'APPOINTMENT_DECISION', 'type_name_ar' => 'أصل قرار التعيين بالجامعة', 'type_name_en' => 'Appointment Decision Doc', 'applies_to' => 'decision', 'is_required_by_default' => true, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'PROMOTION_DECISION', 'type_name_ar' => 'أصل قرار الترقية العلمية', 'type_name_en' => 'Academic Promotion Doc', 'applies_to' => 'decision', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'SCHOLARSHIP_DECISION', 'type_name_ar' => 'قرار الإيفاد والتفرغ الدراسي', 'type_name_en' => 'Scholarship Decision Doc', 'applies_to' => 'decision', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'SERVICE_STATEMENT', 'type_name_ar' => 'بيان الحالة والخدمة الوظيفية', 'type_name_en' => 'Service Statement Doc', 'applies_to' => 'employment', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'DECISION_DOC', 'type_name_ar' => 'قرار إداري رسمي', 'type_name_en' => 'Official Decision', 'applies_to' => 'decision', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'CIVIL_SERVICE_FATWA', 'type_name_ar' => 'فتوى الخدمة المدنية', 'type_name_en' => 'Civil Service Fatwa', 'applies_to' => 'employee', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'FINANCE_CLEARANCE', 'type_name_ar' => 'التعزيز المالي من وزارة المالية', 'type_name_en' => 'Ministry of Finance Clearance', 'applies_to' => 'employee', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'HEALTH_INSURANCE', 'type_name_ar' => 'وثائق الصحة والتأمين', 'type_name_en' => 'Health and Insurance Docs', 'applies_to' => 'employee', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'INTERNAL_ASSIGNMENT_DECISION', 'type_name_ar' => 'قرار تكليف داخلي بالجامعة', 'type_name_en' => 'Internal University Assignment', 'applies_to' => 'decision', 'is_required_by_default' => false, 'is_active' => true],
            ['document_type_id' => Str::uuid()->toString(), 'type_code' => 'CONTRACTOR_CONTRACT', 'type_name_ar' => 'نموذج عقد متعاقد', 'type_name_en' => 'Contractor Contract Document', 'applies_to' => 'contract', 'is_required_by_default' => false, 'is_active' => true],
        ];
        foreach ($docTypes as $dtp) {
            $existing = DB::table('document_types')->where('type_code', $dtp['type_code'])->first();
            if ($existing) {
                DB::table('document_types')->where('document_type_id', $existing->document_type_id)->update([
                    'type_name_ar' => $dtp['type_name_ar'],
                    'type_name_en' => $dtp['type_name_en'],
                    'applies_to' => $dtp['applies_to'],
                ]);
            } else {
                DB::table('document_types')->insert($dtp);
            }
        }

        // 11. أنواع الوحدات التنظيمية (Unit Types)
        $unitTypes = [
            ['type_code' => 'university', 'type_name_ar' => 'جامعة', 'type_name_en' => 'University', 'is_top_branch' => false, 'scope_level' => 'university', 'is_scope_enabled' => true, 'sort_order' => 1, 'is_active' => true],
            ['type_code' => 'faculty', 'type_name_ar' => 'كلية', 'type_name_en' => 'Faculty', 'is_top_branch' => true, 'scope_level' => 'faculty', 'is_scope_enabled' => true, 'sort_order' => 2, 'is_active' => true],
            ['type_code' => 'college', 'type_name_ar' => 'كلية فرعية', 'type_name_en' => 'College', 'is_top_branch' => true, 'scope_level' => 'faculty', 'is_scope_enabled' => true, 'sort_order' => 3, 'is_active' => true],
            ['type_code' => 'center', 'type_name_ar' => 'مركز', 'type_name_en' => 'Center', 'is_top_branch' => true, 'scope_level' => 'faculty', 'is_scope_enabled' => true, 'sort_order' => 4, 'is_active' => true],
            ['type_code' => 'institute', 'type_name_ar' => 'معهد', 'type_name_en' => 'Institute', 'is_top_branch' => true, 'scope_level' => 'faculty', 'is_scope_enabled' => true, 'sort_order' => 5, 'is_active' => true],
            ['type_code' => 'administration', 'type_name_ar' => 'إدارة عامة', 'type_name_en' => 'Administration', 'is_top_branch' => true, 'scope_level' => 'faculty', 'is_scope_enabled' => true, 'sort_order' => 6, 'is_active' => true],
            ['type_code' => 'department', 'type_name_ar' => 'قسم علمي / إداري', 'type_name_en' => 'Department', 'is_top_branch' => false, 'scope_level' => 'department', 'is_scope_enabled' => false, 'sort_order' => 7, 'is_active' => true],
            ['type_code' => 'office', 'type_name_ar' => 'مكتب', 'type_name_en' => 'Office', 'is_top_branch' => false, 'scope_level' => 'department', 'is_scope_enabled' => false, 'sort_order' => 8, 'is_active' => true],
            ['type_code' => 'unit', 'type_name_ar' => 'وحدة', 'type_name_en' => 'Unit', 'is_top_branch' => false, 'scope_level' => 'unit', 'is_scope_enabled' => false, 'sort_order' => 9, 'is_active' => true],
            ['type_code' => 'other', 'type_name_ar' => 'أخرى', 'type_name_en' => 'Other', 'is_top_branch' => false, 'scope_level' => 'unit', 'is_scope_enabled' => false, 'sort_order' => 99, 'is_active' => true],
        ];
        foreach ($unitTypes as $ut) {
            DB::table('unit_types')->updateOrInsert(['type_code' => $ut['type_code']], $ut);
        }
        $unitTypeIds = DB::table('unit_types')->pluck('unit_type_id', 'type_code');

        // 12. الهيكل التنظيمي الهرمي لجامعة إب (Organizational Units)
        $existingUniv = DB::table('organizational_units')->whereNull('parent_unit_id')->first();
        if ($existingUniv) {
            $univId = $existingUniv->organizational_unit_id;
        } else {
            $univId = Str::uuid()->toString();
            DB::table('organizational_units')->insert([
                'organizational_unit_id' => $univId,
                'parent_unit_id' => null,
                'unit_code' => 'IBB_UNIV',
                'unit_name_ar' => 'جامعة إب',
                'unit_name_en' => 'Ibb University',
                'unit_type_id' => $unitTypeIds['university'],
                'is_active' => true,
                'created_at' => now(),
            ]);
        }

        $collegesAndCenters = [
            ['code' => 'ENG', 'name' => 'كلية الهندسة وتكنولوجيا المعلومات', 'type' => 'faculty', 'depts' => [
                'علوم الحاسوب وتقنية المعلومات', 'هندسة البرمجيات', 'هندسة الشبكات والاتصالات', 'الهندسة المعمارية', 'الهندسة المدنية', 'الهندسة الكهربائية',
            ]],
            ['code' => 'DENT', 'name' => 'كلية طب الأسنان', 'type' => 'college', 'depts' => [
                'جراحة الفم والفكين', 'تقويم الأسنان وطب أسنان الأطفال', 'طب الأسنان التحفظي والاستعاضة', 'علوم طب الأسنان الأساسية',
            ]],
            ['code' => 'MED', 'name' => 'كلية الطب والعلوم الصحية', 'type' => 'faculty', 'depts' => [
                'الطب البشري', 'المختبرات الطبية', 'التمريض والقبالة',
            ]],
            ['code' => 'SCI', 'name' => 'كلية العلوم التطبيقية', 'type' => 'faculty', 'depts' => [
                'الرياضيات والحاسوب', 'الفيزياء', 'الكيمياء', 'علوم الحياة (البيولوجي)', 'الميكروبيولوجي',
            ]],
            ['code' => 'ADMIN_SCI', 'name' => 'كلية العلوم الإدارية', 'type' => 'faculty', 'depts' => [
                'إدارة الأعمال', 'المحاسبة', 'العلوم المالية والمصرفية', 'التسويق ونظم المعلومات الإدارية',
            ]],
            ['code' => 'ARTS', 'name' => 'كلية الآداب', 'type' => 'faculty', 'depts' => [
                'الدراسات الإسلامية', 'اللغة العربية وآدابها', 'اللغة الإنجليزية والترجمة', 'الجغرافيا ونظم المعلومات الجغرافية', 'التاريخ والآثار', 'علم النفس',
            ]],
            ['code' => 'EDU', 'name' => 'كلية التربية - إب', 'type' => 'faculty', 'depts' => [
                'المناهج وطرق التدريس', 'الأصول والإدارة التربوية', 'العلوم التربوية والنفسية',
            ]],
            ['code' => 'AGRI', 'name' => 'كلية الزراعة والطب البيطري', 'type' => 'faculty', 'depts' => [
                'الإنتاج النباتي والوقاية', 'الإنتاج الحيواني والدواجن', 'علوم الأغذية والصناعات الغذائية',
            ]],
            ['code' => 'LAW', 'name' => 'كلية القانون', 'type' => 'faculty', 'depts' => [
                'القانون العام', 'القانون الخاص', 'الفقه المقارن',
            ]],
            ['code' => 'SADDAH', 'name' => 'الكلية النوعية بالسدة', 'type' => 'college', 'depts' => [
                'العلوم الإدارية والمالية', 'العلوم التربوية واللغات',
            ]],
            ['code' => 'COMP_CENTER', 'name' => 'مركز الحاسوب وتقنية المعلومات', 'type' => 'center', 'depts' => [
                'شعبة التدريب والتأهيل التقني', 'شعبة الأنظمة والبرمجيات الأكاديمية',
            ]],
            ['code' => 'CONT_EDU', 'name' => 'مركز التعليم المستمر وخدمة المجتمع', 'type' => 'center', 'depts' => [
                'برامج الدبلومات المهنية', 'وحدة التدريب والاستشارات',
            ]],
            ['code' => 'LANG_CENTER', 'name' => 'مركز اللغات والترجمة', 'type' => 'center', 'depts' => [
                'شعبة اللغة الإنجليزية والترجمة', 'شعبة تدريس اللغات الحية',
            ]],
            ['code' => 'PRESIDENCY', 'name' => 'رئاسة الجامعة والأمانة العامة', 'type' => 'administration', 'depts' => [
                'الإدارة العامة للشؤون الأكاديمية', 'الإدارة العامة للشؤون الإدارية', 'الإدارة العامة للدراسات العليا', 'شؤون هيئة التدريس',
            ]],
        ];

        foreach ($collegesAndCenters as $college) {
            $existingCollege = DB::table('organizational_units')->where('unit_code', $college['code'])->first();
            if ($existingCollege) {
                $collegeId = $existingCollege->organizational_unit_id;
            } else {
                $collegeId = Str::uuid()->toString();
                DB::table('organizational_units')->insert([
                    'organizational_unit_id' => $collegeId,
                    'parent_unit_id' => $univId,
                    'unit_code' => $college['code'],
                    'unit_name_ar' => $college['name'],
                    'unit_name_en' => $college['name'],
                    'unit_type_id' => $unitTypeIds[$college['type']] ?? $unitTypeIds['faculty'],
                    'is_active' => true,
                    'created_at' => now(),
                ]);
            }

            foreach ($college['depts'] as $deptIndex => $deptName) {
                $deptCode = $college['code'].'_D'.($deptIndex + 1);
                $existingDept = DB::table('organizational_units')->where('unit_code', $deptCode)->first();
                if (! $existingDept) {
                    DB::table('organizational_units')->insert([
                        'organizational_unit_id' => Str::uuid()->toString(),
                        'parent_unit_id' => $collegeId,
                        'unit_code' => $deptCode,
                        'unit_name_ar' => 'قسم '.$deptName,
                        'unit_name_en' => 'Department of '.$deptName,
                        'unit_type_id' => $unitTypeIds['department'],
                        'is_active' => true,
                        'created_at' => now(),
                    ]);
                }
            }
        }

        ReferenceCacheService::clearCache();
    }
}
