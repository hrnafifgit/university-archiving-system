<?php

namespace Database\Seeders;

use App\Services\EncryptionAtRestService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * بذر 100 موظف أكاديمي مع حسابات مستخدمين مرتبطة (app_users) وكافة التفاصيل الكاملة:
 * الجامعات والتخصصات، الوحدات التنظيمية، المؤهلات المتسلسلة، الرتب العلمية وتدرجها،
 * القرارات والأعضاء والوثائق وإصداراتها، السجلات الوظيفية والتاريخية، والتنبيهات.
 */
class AcademicStaffHundredSeeder extends Seeder
{
    private const TOTAL_STAFF = 100;

    private const START_SEQUENCE = 1001;

    private const DEFAULT_PASSWORD = 'Academic@2026';

    public function run(): void
    {
        if (app()->isProduction() && ! filter_var(env('ALLOW_DEMO_SEEDER', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException('يُمنع تشغيل بذور البيانات الاختبارية في بيئة الإنتاج.');
        }

        $lookups = $this->prepareAndLoadLookups();
        $passwordHash = Hash::make(self::DEFAULT_PASSWORD);
        $now = now();

        $existingNumbers = DB::table('employees')
            ->where('employee_number', 'like', 'ACAD-%')
            ->pluck('employee_number')
            ->flip()
            ->all();

        $existingUsernames = DB::table('app_users')
            ->where('username', 'like', 'acad_%')
            ->pluck('username')
            ->flip()
            ->all();

        $assignedDeptHeads = [];
        $inserted = 0;

        DB::transaction(function () use (
            $lookups,
            $passwordHash,
            $now,
            $existingNumbers,
            $existingUsernames,
            &$assignedDeptHeads,
            &$inserted
        ): void {
            for ($i = 0; $i < self::TOTAL_STAFF; $i++) {
                $seq = self::START_SEQUENCE + $i;
                $empNumber = 'ACAD-'.$seq;
                $username = 'acad_'.$seq;

                if (isset($existingNumbers[$empNumber]) || isset($existingUsernames[$username])) {
                    continue;
                }

                $empId = (string) Str::uuid();
                $isFemale = ($i % 10) < 3; // ~30% إناث، ~70% ذكور
                $gender = $isFemale ? 'female' : 'male';
                $fullName = $this->generateYemeniName($i, $isFemale);

                // اختيار توزيع الرتبة العلمية الحالية (متنوع وشامل لكل الرتب الـ 6)
                $targetRankName = $this->resolveTargetRankName($i);

                // اختيار الحالة الوظيفية (موزعة على كافة الحالات الـ 13)
                $statusName = $this->resolveStatusName($i, $targetRankName);
                $isRetired = $statusName === 'بلغ أجل التقاعد';
                $isInactive = in_array($statusName, ['بلغ أجل التقاعد', 'منقول من الجامعة', 'منقطع'], true);

                // اختيار القسم العلمي
                $dept = $lookups['departments'][$i % count($lookups['departments'])];
                $deptName = (string) $dept->unit_name_ar;

                // اختيار التخصص الدقيق المتوافق مع القسم
                $exactSpec = $this->resolveSpecializationForDept($deptName, $lookups['specializations']);
                $generalSpec = $lookups['specializations'][($i * 3) % count($lookups['specializations'])];

                // تواريخ واقعية ومتسقة مع القيود (triggers)
                $dates = $this->computeRealisticDates($i, $targetRankName, $isRetired);

                // مؤهل التعيين الأولي
                $apptQualLevelName = $this->resolveAppointmentQualLevel($targetRankName, $i);
                $apptQualLevelId = $lookups['qualLevels'][$apptQualLevelName];

                // جهة التعيين
                $authority = $lookups['authorities'][$i % count($lookups['authorities'])];

                // البيانات الشخصية المشفرة
                $plainNatId = sprintf('01%09d', 10000000 + $seq);
                $plainPhone = sprintf('77%07d', 1000000 + $seq);
                $city = $this->cities()[$i % count($this->cities())];
                $district = $this->districts()[$i % count($this->districts())];

                // 1) إنشاء الموظف
                DB::table('employees')->insert([
                    'employee_id' => $empId,
                    'employee_number' => $empNumber,
                    'national_id' => EncryptionAtRestService::encryptString($plainNatId, 'pii'),
                    'full_name_ar' => $fullName,
                    'gender' => $gender,
                    'date_of_birth' => $dates['dob'],
                    'place_of_birth' => $city,
                    'phone_number' => EncryptionAtRestService::encryptString($plainPhone, 'pii'),
                    'first_appointment_date' => $dates['first_appt'],
                    'appointing_authority_id' => $authority->appointing_authority_id,
                    'exact_specialization_id' => $exactSpec->specialization_id,
                    'appointment_qual_level_id' => $apptQualLevelId,
                    'address' => $city.' - '.$district,
                    'email' => 'acad.'.$seq.'@ibb.edu.ye',
                    'is_active' => ! $isInactive,
                ]);

                // 2) الكيان الفرعي: كادر أكاديمي (Total & Disjoint ISA)
                DB::table('academic_staff')->insert([
                    'employee_id' => $empId,
                    'academic_appointment_date' => $dates['acad_appt'],
                ]);

                // 3) تعيين الوحدة التنظيمية (مع سجل انتقال سابق لبعض الموظفين)
                if ($i % 7 === 0 && count($lookups['departments']) > 1) {
                    $prevDept = $lookups['departments'][($i + 5) % count($lookups['departments'])];
                    if ($prevDept->organizational_unit_id !== $dept->organizational_unit_id) {
                        DB::table('employee_organizational_units')->insert([
                            'employee_id' => $empId,
                            'organizational_unit_id' => $prevDept->organizational_unit_id,
                            'start_date' => $dates['first_appt'],
                            'is_primary_unit' => false,
                        ]);
                    }
                }

                DB::table('employee_organizational_units')->insert([
                    'employee_id' => $empId,
                    'organizational_unit_id' => $dept->organizational_unit_id,
                    'start_date' => $dates['unit_start'],
                    'is_primary_unit' => true,
                ]);

                // 4) المؤهلات العلمية المتسلسلة زمنياً
                $qualifications = $this->buildQualifications($targetRankName, $deptName, $dates, $i);
                foreach ($qualifications as $qIdx => $qual) {
                    $qualId = (string) Str::uuid();
                    $uni = $lookups['universities'][($i + $qIdx * 4) % count($lookups['universities'])];
                    $grade = $lookups['qualGrades'][($i + $qIdx) % count($lookups['qualGrades'])];
                    $specForQual = $qIdx === 0 ? $generalSpec : $exactSpec;
                    $levelId = $lookups['qualLevels'][$qual['level']];

                    DB::table('employee_qualifications')->insert([
                        'qualification_id' => $qualId,
                        'employee_id' => $empId,
                        'qualification_level_id' => $levelId,
                        'specialization_id' => $specForQual->specialization_id,
                        'university_id' => $uni->university_id,
                        'qualification_grade_id' => $grade->qualification_grade_id,
                        'graduation_date' => $qual['grad_date'],
                    ]);

                    // وثيقة شهادة المؤهل
                    $docTypeKey = match ($qual['level']) {
                        'دكتوراه', 'دكتوراه مهنية', 'بورد' => 'وثيقة شهادة الدكتوراه مع المعادلة',
                        'ماجستير', 'دبلوم عالي' => 'وثيقة شهادة الماجستير مع المعادلة',
                        default => 'وثيقة شهادة البكالوريوس مع السجل',
                    };
                    $docTypeId = $lookups['docTypes'][$docTypeKey] ?? $lookups['defaultDocTypeId'];
                    $this->insertDocumentWithVersion(
                        $empId,
                        $docTypeId,
                        'شهادة '.$qual['level'].' - '.$fullName,
                        $qual['grad_date'],
                        false,
                        $empNumber.'_qual_'.($qIdx + 1).'.pdf',
                        $now,
                        qualificationId: $qualId
                    );
                }

                // 5) القرارات + الأعضاء + الوثائق + التدرج بالرتب العلمية
                $rankPath = $this->buildRankPath($targetRankName, $dates);
                foreach ($rankPath as $rIdx => $rankStep) {
                    $isInitial = $rIdx === 0;
                    $decTypeName = $isInitial ? 'قرار تعيين رسمي' : 'قرار ترقية علمية';
                    $decDocTypeName = $isInitial ? 'أصل قرار التعيين بالجامعة' : 'قرار إداري رسمي';
                    $decYear = substr($rankStep['start_date'], 0, 4);
                    $decNumber = sprintf('%s-%04d', $decYear, $seq + ($rIdx * 100));
                    $statement = $isInitial
                        ? "تعيين {$fullName} في {$deptName} بدرجة/رتبة {$rankStep['rank']}."
                        : "ترقية {$fullName} إلى رتبة {$rankStep['rank']} في {$deptName}.";

                    $decisionId = $this->insertDecisionWithMemberAndDocument(
                        $empId,
                        $lookups['decisionTypes'][$decTypeName],
                        $lookups['docTypes'][$decDocTypeName] ?? $lookups['defaultDocTypeId'],
                        $decNumber,
                        $rankStep['start_date'],
                        $rankStep['start_date'],
                        null,
                        true,
                        $statement,
                        $decTypeName.' ('.$rankStep['rank'].') - '.$fullName,
                        $empNumber.'_rank_'.($rIdx + 1).'.pdf',
                        $now
                    );

                    DB::table('academic_rank_histories')->insert([
                        'employee_id' => $empId,
                        'academic_rank_id' => $lookups['ranks'][$rankStep['rank']],
                        'decision_id' => $decisionId,
                        'start_date' => $rankStep['start_date'],
                    ]);
                }

                // 6) قرارات إضافية متنوعة (إيفاد، تفرغ علمي، تكليف، ندب، إجازة، تسوية، لجان)
                $this->seedExtraDecisionAndDocuments(
                    $i,
                    $seq,
                    $empId,
                    $empNumber,
                    $fullName,
                    $deptName,
                    $statusName,
                    $dates,
                    $lookups,
                    $now
                );

                // 7) السجلات الوظيفية (حالي + تاريخي لبعض الموظفين)
                $jobPositionName = $this->resolveJobPositionName($i, $statusName);
                $jobTitleName = $this->resolveJobTitleName(
                    $targetRankName,
                    $dept->organizational_unit_id,
                    $i,
                    $statusName,
                    $assignedDeptHeads
                );

                if (count($rankPath) >= 2 && $dates['first_appt'] < $dates['current_record_start']) {
                    $prevEndDate = date('Y-m-d', strtotime($dates['current_record_start'].' -1 day'));
                    DB::table('employment_records')->insert([
                        'employment_record_id' => (string) Str::uuid(),
                        'employee_id' => $empId,
                        'employment_status_id' => $lookups['statuses']['موجود'],
                        'job_position_id' => $lookups['positions']['مثبت'],
                        'job_title_id' => $lookups['titles']['معيد / عضو هيئة تدريس مساعد'],
                        'start_date' => $dates['first_appt'],
                        'end_date' => $prevEndDate,
                        'is_primary' => false,
                    ]);
                }

                DB::table('employment_records')->insert([
                    'employment_record_id' => (string) Str::uuid(),
                    'employee_id' => $empId,
                    'employment_status_id' => $lookups['statuses'][$statusName],
                    'job_position_id' => $lookups['positions'][$jobPositionName],
                    'job_title_id' => $lookups['titles'][$jobTitleName],
                    'start_date' => $dates['current_record_start'],
                    'end_date' => $isInactive ? $dates['inactive_end_date'] : null,
                    'is_primary' => true,
                ]);

                // 8) حساب المستخدم المرتبط (app_users + user_roles)
                $userId = (string) Str::uuid();
                DB::table('app_users')->insert([
                    'user_id' => $userId,
                    'employee_id' => $empId,
                    'username' => $username,
                    'password_hash' => $passwordHash,
                    'is_active' => ! $isInactive,
                    'scope_level' => 'self',
                    'scope_unit_id' => $dept->organizational_unit_id,
                    'last_login_at' => ($i % 3 === 0 && ! $isInactive) ? $now->copy()->subDays($i % 20)->toDateTimeString() : null,
                    'data_domain' => 'self',
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                    'password_changed_at' => $now->toDateTimeString(),
                    'force_password_change' => false,
                    'two_factor_enabled' => false,
                    'two_factor_secret' => null,
                ]);

                DB::table('user_roles')->insert([
                    'user_id' => $userId,
                    'role_id' => $lookups['employeeRoleId'],
                ]);

                // 9) تنبيهات تشغيلية واقعية لبعض الموظفين
                if ($statusName === 'موفد بالخارج' || $statusName === 'إجازة تفرغ علمي') {
                    DB::table('alerts')->insertOrIgnore([
                        'alert_id' => (string) Str::uuid(),
                        'employee_id' => $empId,
                        'alert_type' => $statusName === 'موفد بالخارج' ? 'scholarship_ending' : 'sabbatical_ending',
                        'source_key' => 'acad_seed_status_'.$empNumber,
                        'title' => "متابعة انتهاء فترة ({$statusName}) للموظف {$fullName}",
                        'due_date' => $now->copy()->addDays(30 + ($i * 3))->toDateString(),
                        'status' => $i % 2 === 0 ? 'open' : 'in_progress',
                        'created_at' => $now->toDateTimeString(),
                    ]);
                } elseif ($i % 14 === 0 && ! $isInactive) {
                    DB::table('alerts')->insertOrIgnore([
                        'alert_id' => (string) Str::uuid(),
                        'employee_id' => $empId,
                        'alert_type' => 'promotion_due',
                        'source_key' => 'acad_seed_promo_'.$empNumber,
                        'title' => "استحقاق مراجعة الترقية العلمية للموظف {$fullName}",
                        'due_date' => $now->copy()->addDays(45 + $i)->toDateString(),
                        'status' => 'open',
                        'created_at' => $now->toDateTimeString(),
                    ]);
                } elseif ($isRetired) {
                    DB::table('alerts')->insertOrIgnore([
                        'alert_id' => (string) Str::uuid(),
                        'employee_id' => $empId,
                        'alert_type' => 'retirement_completed',
                        'source_key' => 'acad_seed_ret_'.$empNumber,
                        'title' => "إغلاق ملف نهاية الخدمة لبلوغ أجل التقاعد - {$fullName}",
                        'due_date' => $dates['inactive_end_date'],
                        'status' => 'resolved',
                        'created_at' => $now->toDateTimeString(),
                        'handled_at' => $now->toDateTimeString(),
                    ]);
                }

                $inserted++;
            }
        });

        $this->command?->info("تم بذر {$inserted} موظفاً أكاديمياً مع حسابات المستخدمين وكافة التفاصيل بنجاح.");
    }

    /**
     * تجهيز الجامعات والتخصصات إذا كانت فارغة وتحميل كافة الجداول المرجعية.
     *
     * @return array<string, mixed>
     */
    private function prepareAndLoadLookups(): array
    {
        $countries = DB::table('countries')->pluck('country_id', 'country_name_ar')->all();
        if (empty($countries)) {
            throw new \RuntimeException('جدول الدول (countries) فارغ. يرجى تشغيل PersonnelRecordsMasterSeeder أولاً.');
        }

        // بذر جامعات واقعية مرتبطة بالدول الموجودة إذا لم تكن موجودة
        if (DB::table('universities')->count() === 0) {
            $seedUniversities = [
                ['جامعة إب', 'الجمهورية اليمنية'],
                ['جامعة صنعاء', 'الجمهورية اليمنية'],
                ['جامعة عدن', 'الجمهورية اليمنية'],
                ['جامعة تعز', 'الجمهورية اليمنية'],
                ['جامعة القاهرة', 'جمهورية مصر العربية'],
                ['جامعة عين شمس', 'جمهورية مصر العربية'],
                ['جامعة الإسكندرية', 'جمهورية مصر العربية'],
                ['جامعة الملك سعود', 'المملكة العربية السعودية'],
                ['جامعة الملك عبدالعزيز', 'المملكة العربية السعودية'],
                ['الجامعة الأردنية', 'المملكة الأردنية الهاشمية'],
                ['جامعة العلوم والتكنولوجيا الأردنية', 'المملكة الأردنية الهاشمية'],
                ['جامعة بغداد', 'جمهورية العراق'],
                ['جامعة دمشق', 'الجمهورية العربية السورية'],
                ['جامعة مالايا (UM)', 'ماليزيا'],
                ['جامعة بوترا ماليزيا (UPM)', 'ماليزيا'],
                ['الجامعة الوطنية الماليزية (UKM)', 'ماليزيا'],
                ['جامعة دلهي', 'جمهورية الهند'],
                ['جامعة حيدر أباد', 'جمهورية الهند'],
                ['جامعة موسكو الحكومية', 'روسيا الاتحادية'],
                ['جامعة ميونخ التقنية', 'ألمانيا الاتحادية'],
            ];

            $rows = [];
            foreach ($seedUniversities as [$name, $countryName]) {
                $rows[] = [
                    'university_id' => (string) Str::uuid(),
                    'university_name_ar' => $name,
                    'country_id' => $countries[$countryName] ?? reset($countries),
                ];
            }
            DB::table('universities')->insert($rows);
        }

        // بذر تخصصات علمية متنوعة إذا لم تكن موجودة
        if (DB::table('specializations')->count() === 0) {
            $seedSpecializations = [
                ['علوم الحاسوب', 'general'],
                ['الذكاء الاصطناعي وتعلم الآلة', 'exact'],
                ['هندسة البرمجيات', 'exact'],
                ['أمن المعلومات والشبكات', 'exact'],
                ['الاتصالات والإلكترونيات', 'exact'],
                ['الهندسة المدنية والإنشائية', 'exact'],
                ['الهندسة المعمارية والتخطيط العمراني', 'exact'],
                ['هندسة القوى الكهربائية', 'exact'],
                ['الطب البشري والجراحة العامة', 'general'],
                ['طب الأطفال وحديثي الولادة', 'exact'],
                ['المختبرات الطبية والتشخيص المخبري', 'exact'],
                ['التمريض السريري والقبالة', 'exact'],
                ['جراحة الفم والوجه والفكين', 'exact'],
                ['تقويم الأسنان وطب أسنان الأطفال', 'exact'],
                ['طب الأسنان التحفظي والاستعاضة', 'exact'],
                ['الرياضيات التطبيقية', 'exact'],
                ['الفيزياء النووية والطبية', 'exact'],
                ['الكيمياء التحليلية والعضوية', 'exact'],
                ['علوم الحياة والميكروبيولوجي', 'exact'],
                ['إدارة الأعمال والاستراتيجية', 'general'],
                ['المحاسبة والمراجعة', 'exact'],
                ['العلوم المالية والمصرفية', 'exact'],
                ['نظم المعلومات الإدارية والتسويق', 'exact'],
                ['الدراسات الإسلامية والفقه المقارن', 'general'],
                ['اللغة العربية وآدابها', 'general'],
                ['اللغة الإنجليزية والترجمة', 'exact'],
                ['المناهج وطرق التدريس', 'exact'],
                ['علوم التربية وعلم النفس التربوي', 'general'],
                ['القانون العام والإداري', 'general'],
                ['الإنتاج النباتي وعلوم التربة', 'exact'],
            ];

            $rows = [];
            foreach ($seedSpecializations as [$name, $type]) {
                $rows[] = [
                    'specialization_id' => (string) Str::uuid(),
                    'specialization_name_ar' => $name,
                    'specialization_type' => $type,
                ];
            }
            DB::table('specializations')->insert($rows);
        }

        $departments = DB::table('organizational_units')
            ->where('unit_type_id', 7) // قسم علمي / إداري
            ->where('unit_name_ar', 'not like', '%الإدارة العامة%')
            ->where('unit_name_ar', 'not like', '%شؤون هيئة التدريس%')
            ->orderBy('unit_name_ar')
            ->get()
            ->all();

        if (empty($departments)) {
            $departments = DB::table('organizational_units')
                ->whereNotNull('parent_unit_id')
                ->orderBy('unit_name_ar')
                ->get()
                ->all();
        }

        $docTypes = DB::table('document_types')->pluck('document_type_id', 'type_name_ar')->all();
        $employeeRoleId = DB::table('app_roles')->where('role_code', 'EMPLOYEE_SELF')->value('role_id');
        if (! $employeeRoleId) {
            throw new \RuntimeException('دور EMPLOYEE_SELF غير موجود في جدول app_roles. يرجى تشغيل SystemAuthSeeder أولاً.');
        }

        return [
            'universities' => DB::table('universities')->get()->all(),
            'specializations' => DB::table('specializations')->get()->all(),
            'departments' => $departments,
            'authorities' => DB::table('appointing_authorities')->get()->all(),
            'qualLevels' => DB::table('qualification_levels')->pluck('qualification_level_id', 'level_name_ar')->all(),
            'qualGrades' => DB::table('qualification_grades')->orderBy('sort_order')->get()->all(),
            'ranks' => DB::table('academic_ranks')->pluck('academic_rank_id', 'rank_name_ar')->all(),
            'statuses' => DB::table('employment_statuses')->pluck('employment_status_id', 'status_name_ar')->all(),
            'positions' => DB::table('job_positions')->pluck('job_position_id', 'position_name_ar')->all(),
            'titles' => DB::table('job_titles')->pluck('job_title_id', 'title_name_ar')->all(),
            'decisionTypes' => DB::table('decision_types')->pluck('decision_type_id', 'type_name_ar')->all(),
            'docTypes' => $docTypes,
            'defaultDocTypeId' => reset($docTypes),
            'employeeRoleId' => $employeeRoleId,
        ];
    }

    private function resolveTargetRankName(int $i): string
    {
        // توزيع واقعي على الرتب الـ 6 (إجمالي 100)
        // أستاذ: 14 | أستاذ مشارك: 18 | أستاذ مساعد: 26 | مدرس: 18 | معيد: 16 | باحث: 8
        return match (true) {
            $i < 14 => 'أستاذ',
            $i < 32 => 'أستاذ مشارك',
            $i < 58 => 'أستاذ مساعد',
            $i < 76 => 'مدرس',
            $i < 92 => 'معيد',
            default => 'باحث',
        };
    }

    private function resolveStatusName(int $i, string $rankName): string
    {
        // ضمان ظهور جميع الحالات الوظيفية الـ 13
        if ($i % 20 === 19) {
            return 'بلغ أجل التقاعد';
        }
        if ($i === 17) {
            return 'منقول من الجامعة';
        }
        if ($i === 67) {
            return 'منقطع';
        }

        // باقي الحالات موزعة بشكل واقعي
        return match ($i % 25) {
            0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13 => 'موجود',
            14, 15 => $rankName === 'معيد' || $rankName === 'مدرس' ? 'موفد بالخارج' : 'إجازة تفرغ علمي',
            16 => 'موفد بالداخل',
            18 => 'إجازة تفرغ براتب',
            20 => 'إجازة بدون راتب',
            21 => 'منتدب',
            22 => 'مهمة وطنية',
            23 => 'مفرغ للدراسة',
            24 => 'مريض',
            default => 'موجود',
        };
    }

    private function resolveJobPositionName(int $i, string $statusName): string
    {
        return match (true) {
            $statusName === 'إجازة بدون راتب' => 'بدون راتب',
            $i % 15 === 4 => 'خفض واضافة',
            $i % 15 === 8 => 'احلال',
            $i % 15 === 11 => 'بدل',
            $i % 15 === 14 => 'متعاقد',
            default => 'مثبت',
        };
    }

    /**
     * @param  array<string, bool>  $assignedDeptHeads
     */
    private function resolveJobTitleName(
        string $rankName,
        string $deptId,
        int $i,
        string $statusName,
        array &$assignedDeptHeads
    ): string {
        if ($rankName === 'معيد' || $rankName === 'باحث') {
            return 'معيد / عضو هيئة تدريس مساعد';
        }

        if ($statusName === 'موجود' && in_array($rankName, ['أستاذ', 'أستاذ مشارك', 'أستاذ مساعد'], true)) {
            if (! isset($assignedDeptHeads[$deptId]) && $i % 3 === 0) {
                $assignedDeptHeads[$deptId] = true;

                return 'رئيس قسم علمي';
            }
            if ($rankName === 'أستاذ' && $i < 4) {
                return 'عميد كلية';
            }
        }

        return 'عضو هيئة تدريس';
    }

    private function resolveAppointmentQualLevel(string $targetRankName, int $i): string
    {
        return match ($targetRankName) {
            'أستاذ', 'أستاذ مشارك' => ($i % 4 === 0) ? 'ماجستير' : 'بكالوريوس',
            'أستاذ مساعد' => ($i % 3 === 0) ? 'ماجستير' : 'بكالوريوس',
            default => 'بكالوريوس',
        };
    }

    /**
     * @return array<string, string>
     */
    private function computeRealisticDates(int $i, string $rankName, bool $isRetired): array
    {
        if ($isRetired) {
            $birthYear = 1954 + ($i % 8); // 1954..1961
            $apptYear = $birthYear + 24;
        } else {
            $birthYear = match ($rankName) {
                'أستاذ' => 1962 + ($i % 10),        // 1962..1971
                'أستاذ مشارك' => 1969 + ($i % 10),  // 1969..1978
                'أستاذ مساعد' => 1975 + ($i % 12),  // 1975..1986
                'مدرس' => 1982 + ($i % 10),         // 1982..1991
                'معيد' => 1988 + ($i % 10),         // 1988..1997
                default => 1986 + ($i % 12),        // باحث
            };

            $minApptYear = $birthYear + 23;
            $apptYear = match ($rankName) {
                'أستاذ' => min(2002, max(1988, $minApptYear + ($i % 3))),
                'أستاذ مشارك' => min(2008, max(1994, $minApptYear + ($i % 3))),
                'أستاذ مساعد' => min(2015, max(2000, $minApptYear + ($i % 3))),
                'مدرس' => min(2020, max(2008, $minApptYear + ($i % 3))),
                'معيد' => min(2024, max(2016, $minApptYear + ($i % 3))),
                default => min(2023, max(2014, $minApptYear + ($i % 3))),
            };
        }

        $bMonth = 1 + ($i % 12);
        $bDay = 1 + ($i % 27);
        $aMonth = 1 + (($i * 3) % 12);
        $aDay = 1 + (($i * 5) % 27);

        $firstAppt = sprintf('%04d-%02d-%02d', $apptYear, $aMonth, $aDay);
        $acadAppt = sprintf('%04d-%02d-%02d', min(2025, $apptYear + ($i % 5 === 0 ? 1 : 0)), $aMonth, $aDay);
        $unitStart = ($i % 7 === 0)
            ? sprintf('%04d-%02d-%02d', min(2025, $apptYear + 2), $aMonth, $aDay)
            : $firstAppt;

        $currentRecordStart = match ($rankName) {
            'أستاذ' => sprintf('%04d-%02d-%02d', min(2025, $apptYear + 18), $aMonth, $aDay),
            'أستاذ مشارك' => sprintf('%04d-%02d-%02d', min(2025, $apptYear + 13), $aMonth, $aDay),
            'أستاذ مساعد' => sprintf('%04d-%02d-%02d', min(2025, $apptYear + 8), $aMonth, $aDay),
            'مدرس' => sprintf('%04d-%02d-%02d', min(2025, $apptYear + 4), $aMonth, $aDay),
            default => $firstAppt,
        };

        return [
            'dob' => sprintf('%04d-%02d-%02d', $birthYear, $bMonth, $bDay),
            'birth_year' => (string) $birthYear,
            'appt_year' => (string) $apptYear,
            'first_appt' => $firstAppt,
            'acad_appt' => $acadAppt,
            'unit_start' => $unitStart,
            'current_record_start' => $currentRecordStart,
            'inactive_end_date' => '2025-12-31',
        ];
    }

    /**
     * @param  array<string, string>  $dates
     * @return array<int, array{level: string, grad_date: string}>
     */
    private function buildQualifications(string $targetRankName, string $deptName, array $dates, int $i): array
    {
        $birthYear = (int) $dates['birth_year'];
        $bachelorYear = min(2023, $birthYear + 22);
        $masterYear = min(2024, $bachelorYear + 4);
        $phdYear = min(2025, $masterYear + 4);

        $isMedical = str_contains($deptName, 'الطب') || str_contains($deptName, 'الأسنان') || str_contains($deptName, 'جراحة') || str_contains($deptName, 'التمريض');
        $topPhdLevel = ($isMedical && $i % 3 === 0) ? 'بورد' : (($i % 9 === 0) ? 'دكتوراه مهنية' : 'دكتوراه');

        $quals = [
            ['level' => 'بكالوريوس', 'grad_date' => sprintf('%04d-07-15', $bachelorYear)],
        ];

        if ($targetRankName === 'معيد' && $i % 4 === 0) {
            $quals[] = ['level' => 'دبلوم عالي', 'grad_date' => sprintf('%04d-09-10', min(2025, $bachelorYear + 2))];
        }

        if (in_array($targetRankName, ['مدرس', 'أستاذ مساعد', 'أستاذ مشارك', 'أستاذ'], true) || ($targetRankName === 'باحث' && $i % 2 === 0)) {
            $quals[] = ['level' => 'ماجستير', 'grad_date' => sprintf('%04d-06-20', $masterYear)];
        }

        if (in_array($targetRankName, ['أستاذ مساعد', 'أستاذ مشارك', 'أستاذ'], true)) {
            $quals[] = ['level' => $topPhdLevel, 'grad_date' => sprintf('%04d-05-25', $phdYear)];
        }

        return $quals;
    }

    /**
     * @param  array<string, string>  $dates
     * @return array<int, array{rank: string, start_date: string}>
     */
    private function buildRankPath(string $targetRankName, array $dates): array
    {
        $apptYear = (int) $dates['appt_year'];
        $monthDay = substr($dates['first_appt'], 4);

        return match ($targetRankName) {
            'باحث' => [
                ['rank' => 'باحث', 'start_date' => $dates['first_appt']],
            ],
            'معيد' => [
                ['rank' => 'معيد', 'start_date' => $dates['first_appt']],
            ],
            'مدرس' => [
                ['rank' => 'معيد', 'start_date' => $dates['first_appt']],
                ['rank' => 'مدرس', 'start_date' => min(2025, $apptYear + 4).$monthDay],
            ],
            'أستاذ مساعد' => [
                ['rank' => 'معيد', 'start_date' => $dates['first_appt']],
                ['rank' => 'مدرس', 'start_date' => min(2022, $apptYear + 4).$monthDay],
                ['rank' => 'أستاذ مساعد', 'start_date' => min(2025, $apptYear + 8).$monthDay],
            ],
            'أستاذ مشارك' => [
                ['rank' => 'معيد', 'start_date' => $dates['first_appt']],
                ['rank' => 'مدرس', 'start_date' => min(2019, $apptYear + 4).$monthDay],
                ['rank' => 'أستاذ مساعد', 'start_date' => min(2022, $apptYear + 8).$monthDay],
                ['rank' => 'أستاذ مشارك', 'start_date' => min(2025, $apptYear + 13).$monthDay],
            ],
            'أستاذ' => [
                ['rank' => 'معيد', 'start_date' => $dates['first_appt']],
                ['rank' => 'مدرس', 'start_date' => min(2016, $apptYear + 4).$monthDay],
                ['rank' => 'أستاذ مساعد', 'start_date' => min(2019, $apptYear + 8).$monthDay],
                ['rank' => 'أستاذ مشارك', 'start_date' => min(2022, $apptYear + 13).$monthDay],
                ['rank' => 'أستاذ', 'start_date' => min(2025, $apptYear + 18).$monthDay],
            ],
            default => [
                ['rank' => 'معيد', 'start_date' => $dates['first_appt']],
            ],
        };
    }

    /**
     * @param  array<string, string>  $dates
     * @param  array<string, mixed>  $lookups
     */
    private function seedExtraDecisionAndDocuments(
        int $i,
        int $seq,
        string $empId,
        string $empNumber,
        string $fullName,
        string $deptName,
        string $statusName,
        array $dates,
        array $lookups,
        Carbon $now
    ): void {
        // بطاقة شخصية + سيرة ذاتية لكل موظف
        $idDocType = $lookups['docTypes']['البطاقة الشخصية / جواز السفر'] ?? $lookups['defaultDocTypeId'];
        $this->insertDocumentWithVersion(
            $empId,
            $idDocType,
            'صورة البطاقة الشخصية - '.$fullName,
            $dates['first_appt'],
            $i % 10 === 0, // بعض الوثائق سرية للاختبار
            $empNumber.'_national_id.pdf',
            $now
        );

        if ($i % 2 === 0) {
            $cvDocType = $lookups['docTypes']['السيرة الذاتية (C.V)'] ?? $lookups['defaultDocTypeId'];
            $this->insertDocumentWithVersion(
                $empId,
                $cvDocType,
                'السيرة الذاتية الأكاديمية - '.$fullName,
                '2025-01-15',
                false,
                $empNumber.'_cv.pdf',
                $now
            );
        }

        // قرار إضافي مرتبط بالحالة أو متنوع
        $extraDecisionType = match ($statusName) {
            'موفد بالخارج', 'موفد بالداخل', 'مفرغ للدراسة' => 'قرار إيفاد للدراسة',
            'إجازة تفرغ علمي', 'إجازة تفرغ براتب' => 'قرار تفرغ علمي',
            'إجازة بدون راتب' => 'قرار إجازة بدون راتب',
            'منتدب', 'مهمة وطنية' => 'قرار ندب أو إعارة',
            default => match ($i % 5) {
                0 => 'قرار تكليف إداري',
                1 => 'قرار تشكيل لجان',
                2 => 'قرار تسوية وظيفية',
                3 => 'قرار تثبيت وظيفي',
                default => null,
            },
        };

        if ($extraDecisionType !== null && isset($lookups['decisionTypes'][$extraDecisionType])) {
            $startDate = '2025-02-01';
            $requiresEnd = in_array($extraDecisionType, ['قرار إيفاد للدراسة', 'قرار تفرغ علمي', 'قرار تكليف إداري', 'قرار ندب أو إعارة', 'قرار إجازة بدون راتب', 'قرار تشكيل لجان'], true);
            $endDate = $requiresEnd ? '2027-02-01' : null;
            $docTypeName = str_contains($extraDecisionType, 'إيفاد') || str_contains($extraDecisionType, 'تفرغ')
                ? 'قرار الإيفاد والتفرغ الدراسي'
                : (str_contains($extraDecisionType, 'تكليف') ? 'قرار تكليف داخلي بالجامعة' : 'قرار إداري رسمي');

            $this->insertDecisionWithMemberAndDocument(
                $empId,
                $lookups['decisionTypes'][$extraDecisionType],
                $lookups['docTypes'][$docTypeName] ?? $lookups['defaultDocTypeId'],
                sprintf('2025-%04d', 8000 + $seq),
                $startDate,
                $startDate,
                $endDate,
                true,
                "{$extraDecisionType} للموظف {$fullName} في {$deptName}.",
                "{$extraDecisionType} - {$fullName}",
                $empNumber.'_extra_dec.pdf',
                $now
            );
        }
    }

    private function insertDecisionWithMemberAndDocument(
        string $empId,
        int $decisionTypeId,
        string $docTypeId,
        string $decisionNumber,
        string $issueDate,
        string $effectiveStartDate,
        ?string $effectiveEndDate,
        bool $isValid,
        string $statement,
        string $documentTitle,
        string $originalFileName,
        Carbon $now
    ): string {
        $decisionId = (string) Str::uuid();

        DB::table('employee_decisions')->insert([
            'decision_id' => $decisionId,
            'decision_type_id' => $decisionTypeId,
            'decision_number' => $decisionNumber,
            'issue_date' => $issueDate,
            'effective_start_date' => $effectiveStartDate,
            'effective_end_date' => $effectiveEndDate,
            'is_valid' => $isValid,
            'statement' => $statement,
        ]);

        DB::table('employee_decision_members')->insert([
            'employee_id' => $empId,
            'decision_id' => $decisionId,
            'is_primary' => true,
        ]);

        $this->insertDocumentWithVersion(
            $empId,
            $docTypeId,
            $documentTitle,
            $issueDate,
            false,
            $originalFileName,
            $now,
            decisionId: $decisionId
        );

        return $decisionId;
    }

    private function insertDocumentWithVersion(
        string $empId,
        string $docTypeId,
        string $title,
        string $docDate,
        bool $isConfidential,
        string $originalFileName,
        Carbon $now,
        ?string $qualificationId = null,
        ?string $decisionId = null
    ): string {
        $docId = (string) Str::uuid();

        DB::table('documents')->insert([
            'document_id' => $docId,
            'employee_id' => $empId,
            'document_type_id' => $docTypeId,
            'qualification_id' => $qualificationId,
            'decision_id' => $decisionId,
            'contract_id' => null,
            'document_title' => $title,
            'document_date' => $docDate,
            'is_confidential' => $isConfidential,
        ]);

        $storageKey = 'seeded/academic/'.$docId.'/v1_'.$originalFileName;
        DB::table('document_versions')->insert([
            'document_version_id' => (string) Str::uuid(),
            'document_id' => $docId,
            'version_number' => 1,
            'storage_key' => $storageKey,
            'original_file_name' => $originalFileName,
            'checksum_sha256' => hash('sha256', $storageKey),
            'uploaded_at' => $now->toDateTimeString(),
        ]);

        return $docId;
    }

    /**
     * @param  array<int, object>  $specializations
     */
    private function resolveSpecializationForDept(string $deptName, array $specializations): object
    {
        $keywordMap = [
            'الحاسوب' => 'علوم الحاسوب',
            'البرمجيات' => 'هندسة البرمجيات',
            'الشبكات' => 'أمن المعلومات',
            'المعمارية' => 'المعمارية',
            'المدنية' => 'المدنية',
            'الكهربائية' => 'الكهربائية',
            'الفم' => 'جراحة الفم',
            'تقويم' => 'تقويم الأسنان',
            'التحفظي' => 'طب الأسنان التحفظي',
            'الطب البشري' => 'الطب البشري',
            'المختبرات' => 'المختبرات',
            'التمريض' => 'التمريض',
            'الرياضيات' => 'الرياضيات',
            'الفيزياء' => 'الفيزياء',
            'الكيمياء' => 'الكيمياء',
            'الحياة' => 'الميكروبيولوجي',
            'الميكروبيولوجي' => 'الميكروبيولوجي',
            'إدارة الأعمال' => 'إدارة الأعمال',
            'المحاسبة' => 'المحاسبة',
            'المالية' => 'المالية',
            'التسويق' => 'نظم المعلومات',
            'الإسلامية' => 'الإسلامية',
            'الإنجليزية' => 'الإنجليزية',
            'العربية' => 'العربية',
            'التربوية' => 'علوم التربية',
            'القانون' => 'القانون',
            'الزراعية' => 'الإنتاج النباتي',
        ];

        foreach ($keywordMap as $deptKeyword => $specKeyword) {
            if (str_contains($deptName, $deptKeyword)) {
                foreach ($specializations as $spec) {
                    if (str_contains((string) $spec->specialization_name_ar, $specKeyword)) {
                        return $spec;
                    }
                }
            }
        }

        return $specializations[abs(crc32($deptName)) % count($specializations)];
    }

    private function generateYemeniName(int $i, bool $isFemale): string
    {
        $maleFirst = [
            'محمد', 'أحمد', 'علي', 'خالد', 'عبدالله', 'إبراهيم', 'صالح', 'يحيى',
            'فؤاد', 'طارق', 'نبيل', 'عمر', 'ياسر', 'ماجد', 'جمال', 'كمال',
            'فيصل', 'هشام', 'سعيد', 'رشيد', 'أنور', 'منصور', 'حميد', 'غالب',
            'بسام', 'حسام', 'وليد', 'رياض', 'عادل', 'فارس',
        ];
        $femaleFirst = [
            'أمل', 'سارة', 'نادية', 'فاطمة', 'مريم', 'خديجة', 'آمنة', 'هدى',
            'سلوى', 'إيمان', 'نسرين', 'سميرة', 'ليلى', 'وفاء', 'منى', 'عبير',
            'بشرى', 'رحمة', 'أروى', 'نجلاء',
        ];
        $fathers = [
            'حسين', 'حسن', 'قاسم', 'ناصر', 'منصور', 'سالم', 'سيف', 'غالب',
            'عبدالرحمن', 'عبدالعزيز', 'عبدالملك', 'عبده', 'مصلح', 'مرشد', 'عائض', 'دحان',
        ];
        $grandfathers = [
            'العزي', 'حمود', 'مقبول', 'ناجي', 'صادق', 'الزبير', 'شرف', 'مسعد',
            'سنان', 'جابر', 'الفقيه', 'المطيع', 'الوصابي', 'الجماعي', 'الصيادي',
        ];
        $families = [
            'المقطري', 'العولقي', 'الحاشدي', 'الشجاع', 'المقالح', 'الإرياني', 'الأكوع',
            'النعمان', 'الأصبحي', 'الشرعبي', 'الحميري', 'العلفي', 'السمعي', 'الباشا',
            'المريسي', 'الجبلي', 'الصنعاني', 'العدني', 'البيتي', 'العزاني',
            'القباطي', 'السالمي', 'المتوكل', 'الغشمي', 'الرفاعي', 'الشامي',
        ];

        $first = $isFemale
            ? $femaleFirst[$i % count($femaleFirst)]
            : $maleFirst[$i % count($maleFirst)];
        $father = $fathers[($i * 3) % count($fathers)];
        $grand = $grandfathers[($i * 7) % count($grandfathers)];
        $family = $families[($i * 5) % count($families)];

        return "{$first} {$father} {$grand} {$family}";
    }

    /**
     * @return array<int, string>
     */
    private function cities(): array
    {
        return ['إب', 'صنعاء', 'تعز', 'عدن', 'الحديدة', 'ذمار', 'حضرموت', 'يريم', 'جبلة', 'عمران'];
    }

    /**
     * @return array<int, string>
     */
    private function districts(): array
    {
        return ['حي الجامعة', 'الظهار', 'المشنة', 'العدين', 'الدائري', 'شارع تعز', 'المدينة القديمة', 'جبل ربي'];
    }
}
