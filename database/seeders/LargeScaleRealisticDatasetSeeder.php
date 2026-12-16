<?php

namespace Database\Seeders;

use App\Models\AppointingAuthority;
use App\Services\EncryptionAtRestService;
use App\Services\OperationalAlertService;
use App\Services\ReferenceCacheService;
use App\Support\StaffConstants;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * بذر بيانات واسعة وواقعية (10,000 موظف) تشمل الكادر الأكاديمي والإداري والمتعاقدين والمتقاعدين
 * موزعين على كافة كليات ومراكز وأقسام وتخصصات جامعة إب.
 */
class LargeScaleRealisticDatasetSeeder extends Seeder
{
    private const TOTAL_EMPLOYEES = 10000;

    private const BATCH_SIZE = 500;

    private const START_SEQUENCE = 10001;

    public function run(): void
    {
        if (app()->isProduction() && ! filter_var(env('ALLOW_DEMO_SEEDER', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException('يُمنع تشغيل بذور البيانات الاختبارية في بيئة الإنتاج.');
        }

        $this->call([
            PersonnelRecordsMasterSeeder::class,
        ]);

        $this->seedAdditionalUniversitiesAndSpecializations();
        $lookups = $this->loadLookups();

        $existingNumbers = DB::table('employees')
            ->where('employee_number', 'like', 'EMP-%')
            ->pluck('employee_number')
            ->flip()
            ->all();

        $currMonth = now()->format('Y-m');
        $now = now()->toDateTimeString();

        // توزيع الفئات على 10,000 موظف
        // 0..4499     => أكاديمي (4,500)
        // 4500..8299  => إداري (3,800)
        // 8300..8799  => متعاقد بالساعات (500)
        // 8800..9999  => متقاعدين (1,200: 450 أكاديمي سابق + 750 إداري سابق)
        $deptHeadTitleId = $lookups['titles']['رئيس قسم علمي']->job_title_id ?? null;
        $deptHeadAssigned = $deptHeadTitleId
            ? DB::table('employment_records as er')
                ->join('employee_organizational_units as eou', 'eou.employee_id', '=', 'er.employee_id')
                ->where('er.job_title_id', $deptHeadTitleId)
                ->whereNull('er.end_date')
                ->whereNull('eou.end_date')
                ->where('eou.is_primary_unit', true)
                ->pluck('eou.organizational_unit_id')
                ->flip()
                ->map(fn (): bool => true)
                ->all()
            : [];
        $decisionYearCounters = [];

        $maxAnnualByYear = DB::table('employee_decisions')
            ->selectRaw("decision_year, MAX(CASE WHEN annual_number ~ '^[0-9]+$' THEN annual_number::int ELSE 0 END) as max_num")
            ->whereNotNull('decision_year')
            ->groupBy('decision_year')
            ->pluck('max_num', 'decision_year')
            ->all();
        foreach ($maxAnnualByYear as $yr => $mx) {
            $decisionYearCounters[(int) $yr] = (int) $mx;
        }

        $insertedCount = 0;
        $ibbAuthorityId = AppointingAuthority::firstOrCreate(
            ['name_ar' => 'جامعة إب'],
            ['is_active' => true]
        )->appointing_authority_id;

        for ($offset = 0; $offset < self::TOTAL_EMPLOYEES; $offset += self::BATCH_SIZE) {
            $batchLimit = min(self::BATCH_SIZE, self::TOTAL_EMPLOYEES - $offset);

            $employeesRows = [];
            $academicRows = [];
            $adminRows = [];
            $contractorRows = [];
            $contractRows = [];
            $unitAssignRows = [];
            $rankHistRows = [];
            $gradeHistRows = [];
            $empRecordRows = [];
            $payrollRows = [];
            $qualRows = [];
            $decisionRows = [];
            $decisionMemberRows = [];
            $documentRows = [];

            for ($i = 0; $i < $batchLimit; $i++) {
                $idx = $offset + $i;
                $seqNum = self::START_SEQUENCE + $idx;
                $empNum = 'EMP-'.$seqNum;

                if (isset($existingNumbers[$empNum])) {
                    continue;
                }

                $empId = Str::uuid()->toString();
                $isFemale = ($idx % 10) < 3; // ~30% إناث، 70% ذكور
                $gender = $isFemale ? 'female' : 'male';

                // تصنيف الموظف
                $isRetired = $idx >= 8800;
                $isContractor = ($idx >= 8300 && $idx < 8800);
                $isAcademic = ($idx < 4500) || ($idx >= 8800 && $idx < 9250);
                $isAdmin = ! $isAcademic && ! $isContractor;

                // اختيار الوحدة التنظيمية (القسم) والتخصص المطابق
                if ($isAcademic) {
                    $dept = $lookups['academicDepts'][$idx % count($lookups['academicDepts'])];
                } elseif ($isContractor) {
                    $dept = $lookups['contractorDepts'][$idx % count($lookups['contractorDepts'])];
                } else {
                    $dept = $lookups['allDepts'][$idx % count($lookups['allDepts'])];
                }

                $specId = $this->resolveSpecializationForDept((string) $dept->unit_name_ar, $lookups);
                $fullName = $this->generateYemeniName($idx, $isFemale, $isAcademic, $isRetired);

                // التواريخ الواقعية
                if ($isRetired) {
                    $birthYear = 1952 + ($idx % 12); // 1952..1963
                    $apptYear = $birthYear + 24 + ($idx % 6);
                } elseif ($isAcademic) {
                    $birthYear = 1966 + ($idx % 30); // 1966..1995
                    $apptYear = min(2024, max(1994, $birthYear + 24 + ($idx % 5)));
                } elseif ($isContractor) {
                    $birthYear = 1982 + ($idx % 18); // 1982..1999
                    $apptYear = min(2025, max(2016, $birthYear + 23 + ($idx % 3)));
                } else {
                    $birthYear = 1967 + ($idx % 32); // 1967..1998
                    $apptYear = min(2025, max(1993, $birthYear + 22 + ($idx % 5)));
                }

                $dob = sprintf('%04d-%02d-%02d', $birthYear, 1 + ($idx % 12), 1 + ($idx % 28));
                $apptMonth = 1 + (($idx * 3) % 12);
                $apptDay = 1 + (($idx * 7) % 28);
                $firstApptDate = sprintf('%04d-%02d-%02d', $apptYear, $apptMonth, $apptDay);

                $plainNatId = sprintf('01%08d', $seqNum + 100000);
                $plainPhone = sprintf('77%07d', 1000000 + $seqNum);
                $email = strtolower(($isAcademic ? 'acad.' : ($isContractor ? 'cont.' : 'adm.')).$seqNum.'@ibb.edu.ye');
                $city = $lookups['cities'][$idx % count($lookups['cities'])];

                // مؤهل التعيين الأول
                if ($isAcademic) {
                    $apptQualCode = 'BACHELOR';
                } elseif ($isContractor) {
                    $apptQualCode = ($idx % 3 === 0) ? 'MASTER' : 'BACHELOR';
                } else {
                    $apptQualCode = $lookups['adminQualDistribution'][$idx % count($lookups['adminQualDistribution'])];
                }

                $employeesRows[] = [
                    'employee_id' => $empId,
                    'employee_number' => $empNum,
                    'national_id' => EncryptionAtRestService::encryptString($plainNatId, 'pii'),
                    'national_id_hash' => EncryptionAtRestService::blindIndex($plainNatId, 'pii'),
                    'full_name_ar' => $fullName,
                    'gender' => $gender,
                    'date_of_birth' => $dob,
                    'place_of_birth' => $city,
                    'phone_number' => EncryptionAtRestService::encryptString($plainPhone, 'pii'),
                    'phone_number_hash' => EncryptionAtRestService::blindIndex($plainPhone, 'pii'),
                    'address' => $city.' - حي الجامعة',
                    'email' => $email,
                    'first_appointment_date' => $firstApptDate,
                    'appointing_authority_id' => $ibbAuthorityId,
                    'exact_specialization_id' => $specId,
                    'appointment_qual_level_id' => $lookups['qualLevels'][$apptQualCode]->qualification_level_id,
                    'notes' => $isRetired ? 'كادر متقاعد (بلغ أحد الأجلين)' : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // الربط بالوحدة التنظيمية (القسم)
                $unitAssignRows[] = [
                    'unit_assignment_id' => Str::uuid()->toString(),
                    'employee_id' => $empId,
                    'organizational_unit_id' => $dept->organizational_unit_id,
                    'start_date' => $firstApptDate,
                    'end_date' => $isRetired ? sprintf('%04d-06-30', min(2025, $birthYear + 60)) : null,
                    'is_primary_unit' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // تحديد الحالة الوظيفية وحالة الراتب
                if ($isRetired) {
                    $empStatusCode = 'RETIRED';
                    $payrollStatusCode = 'RETIREMENT_TERM';
                } elseif ($isAcademic) {
                    $empStatusCode = $lookups['academicStatusDist'][$idx % count($lookups['academicStatusDist'])];
                    $payrollStatusCode = match ($empStatusCode) {
                        'SCHOLARSHIP_OUT', 'SCHOLARSHIP_IN', 'STUDY_LEAVE' => 'SCHOLARSHIP',
                        'SABBATICAL' => 'SABBATICAL',
                        default => 'CONTINUOUS',
                    };
                } elseif ($isContractor) {
                    $empStatusCode = 'ACTIVE';
                    $payrollStatusCode = 'CONTINUOUS';
                } else {
                    $empStatusCode = $lookups['adminStatusDist'][$idx % count($lookups['adminStatusDist'])];
                    $payrollStatusCode = match ($empStatusCode) {
                        'UNPAID_LEAVE' => 'UNPAID_LEAVE',
                        'DISCONTINUED' => 'DISCONTINUED',
                        default => 'CONTINUOUS',
                    };
                }

                $jobGradeId = null;
                $jobTitleId = null;

                if ($isAcademic) {
                    $isDeptHead = false;
                    if (! $isRetired && ! isset($deptHeadAssigned[$dept->organizational_unit_id]) && $birthYear <= 1982) {
                        $isDeptHead = true;
                        $deptHeadAssigned[$dept->organizational_unit_id] = true;
                    }

                    $academicRows[] = [
                        'employee_id' => $empId,
                        'academic_appointment_date' => $firstApptDate,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    // الرتبة العلمية وتدرجها
                    $yearsService = max(1, 2026 - $apptYear);
                    if ($isRetired || $yearsService >= 16) {
                        $rankCode = ($idx % 3 === 0) ? 'PROF' : 'ASSOC_PROF';
                    } elseif ($yearsService >= 10) {
                        $rankCode = ($idx % 2 === 0) ? 'ASSOC_PROF' : 'ASST_PROF';
                    } elseif ($yearsService >= 5) {
                        $rankCode = ($idx % 4 === 0) ? 'ASST_PROF' : 'LECTURER';
                    } else {
                        $rankCode = ($idx % 5 === 0) ? 'RESEARCHER' : 'TEACHING_ASST';
                    }

                    // إضافة رتبة سابقة للأستاذ والأستاذ المشارك
                    if (in_array($rankCode, ['PROF', 'ASSOC_PROF'], true)) {
                        $prevDate = sprintf('%04d-%02d-01', min(2020, $apptYear + 4), $apptMonth);
                        $currRankDate = sprintf('%04d-%02d-01', min(2024, $apptYear + 9), $apptMonth);
                        $rankHistRows[] = [
                            'rank_history_id' => Str::uuid()->toString(),
                            'employee_id' => $empId,
                            'academic_rank_id' => $lookups['ranks']['ASST_PROF']->academic_rank_id,
                            'start_date' => $prevDate,
                            'end_date' => $currRankDate,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        $rankHistRows[] = [
                            'rank_history_id' => Str::uuid()->toString(),
                            'employee_id' => $empId,
                            'academic_rank_id' => $lookups['ranks'][$rankCode]->academic_rank_id,
                            'start_date' => $currRankDate,
                            'end_date' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    } else {
                        $rankHistRows[] = [
                            'rank_history_id' => Str::uuid()->toString(),
                            'employee_id' => $empId,
                            'academic_rank_id' => $lookups['ranks'][$rankCode]->academic_rank_id,
                            'start_date' => $firstApptDate,
                            'end_date' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if ($isDeptHead) {
                        $jobTitleId = $lookups['titles']['رئيس قسم علمي']->job_title_id;
                    } elseif (in_array($rankCode, ['TEACHING_ASST', 'RESEARCHER'], true)) {
                        $jobTitleId = $lookups['titles']['معيد / عضو هيئة تدريس مساعد']->job_title_id;
                    } else {
                        $jobTitleId = $lookups['titles']['عضو هيئة تدريس']->job_title_id;
                    }

                    // المؤهل العلمي للأكاديمي
                    $highestQualCode = match ($rankCode) {
                        'PROF', 'ASSOC_PROF', 'ASST_PROF' => 'DOCTORATE',
                        'LECTURER' => 'MASTER',
                        default => 'BACHELOR',
                    };
                    $univ = $lookups['universities'][$idx % count($lookups['universities'])];
                    $chainCodes = match ($highestQualCode) {
                        'DOCTORATE' => ['BACHELOR', 'MASTER', 'DOCTORATE'],
                        'MASTER' => ['BACHELOR', 'MASTER'],
                        default => [$highestQualCode],
                    };
                    foreach ($chainCodes as $chainIdx => $qCode) {
                        $gradYear = match ($qCode) {
                            'BACHELOR' => max(1980, $apptYear - 2),
                            'MASTER' => min(2022, $apptYear + 1),
                            default => min(2024, $apptYear + 3),
                        };
                        $qualRows[] = [
                            'qualification_id' => Str::uuid()->toString(),
                            'employee_id' => $empId,
                            'qualification_level_id' => $lookups['qualLevels'][$qCode]->qualification_level_id,
                            'specialization_id' => $specId,
                            'university_id' => $qCode === 'BACHELOR' ? $lookups['yemenUniv']->university_id : $univ->university_id,
                            'grade_or_gpa' => $lookups['gradesText'][($idx + $chainIdx) % count($lookups['gradesText'])],
                            'graduation_date' => sprintf('%04d-06-15', $gradYear),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                } elseif ($isContractor) {
                    $cStart = sprintf('%04d-09-01', 2023 + ($idx % 3));
                    $cEnd = sprintf('%04d-06-30', 2025 + ($idx % 2));
                    $contractorRows[] = [
                        'employee_id' => $empId,
                        'first_contract_date' => $firstApptDate,
                        'job_classification' => 'academic',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $contractRows[] = [
                        'contract_id' => Str::uuid()->toString(),
                        'employee_id' => $empId,
                        'contract_number' => 'CNT-'.substr($cStart, 0, 4).'-'.str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                        'weekly_hours' => 8 + ($idx % 12),
                        'contract_start_date' => $cStart,
                        'contract_end_date' => $cEnd,
                        'notes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $jobTitleId = $lookups['titles']['محاضر متعاقد بالساعات']->job_title_id;

                    $univ = $lookups['yemenUniv'];
                    $chainCodes = ($apptQualCode === 'MASTER') ? ['BACHELOR', 'MASTER'] : [$apptQualCode];
                    foreach ($chainCodes as $chainIdx => $qCode) {
                        $qualRows[] = [
                            'qualification_id' => Str::uuid()->toString(),
                            'employee_id' => $empId,
                            'qualification_level_id' => $lookups['qualLevels'][$qCode]->qualification_level_id,
                            'specialization_id' => $specId,
                            'university_id' => $univ->university_id,
                            'grade_or_gpa' => $lookups['gradesText'][($idx + $chainIdx) % count($lookups['gradesText'])],
                            'graduation_date' => sprintf('%04d-07-01', $qCode === 'BACHELOR' ? max(2001, $apptYear - 4) : max(2005, $apptYear - 1)),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                } else {
                    // إداري (نشط أو متقاعد)
                    $adminRows[] = [
                        'employee_id' => $empId,
                        'admin_appointment_date' => $firstApptDate,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $gradeNum = $isRetired ? (1 + ($idx % 6)) : (3 + ($idx % 11)); // G1..G13
                    $gradeCode = 'G'.$gradeNum;
                    $jobGradeId = $lookups['grades'][$gradeCode]->job_grade_id;

                    $gradeHistRows[] = [
                        'admin_grade_history_id' => Str::uuid()->toString(),
                        'employee_id' => $empId,
                        'job_grade_id' => $jobGradeId,
                        'start_date' => $firstApptDate,
                        'end_date' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    if ($gradeNum <= 3) {
                        $jobTitleId = $lookups['titles']['مدير عام']->job_title_id;
                    } elseif ($gradeNum <= 5) {
                        $jobTitleId = $lookups['titles']['مدير إدارة']->job_title_id;
                    } else {
                        $jobTitleId = $lookups['titles']['أخصائي شؤون إدارية']->job_title_id;
                    }

                    $univ = $lookups['yemenUniv'];
                    $chainCodes = ($apptQualCode === 'MASTER') ? ['BACHELOR', 'MASTER'] : [$apptQualCode];
                    foreach ($chainCodes as $chainIdx => $qCode) {
                        $qualRows[] = [
                            'qualification_id' => Str::uuid()->toString(),
                            'employee_id' => $empId,
                            'qualification_level_id' => $lookups['qualLevels'][$qCode]->qualification_level_id,
                            'specialization_id' => $specId,
                            'university_id' => $univ->university_id,
                            'grade_or_gpa' => $lookups['gradesText'][($idx + $chainIdx) % count($lookups['gradesText'])],
                            'graduation_date' => sprintf('%04d-07-01', $qCode === 'BACHELOR' ? max(1972, $apptYear - 4) : max(1976, $apptYear - 1)),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if (! $isContractor) {
                    // السجل الوظيفي الأساسي (للكادر الثابت فقط؛ المتعاقد بالساعات لا يملك سجلاً وظيفياً)
                    $posCode = ($empStatusCode === 'UNPAID_LEAVE') ? 'UNPAID' : 'PERMANENT';
                    $empRecordRows[] = [
                        'employment_record_id' => Str::uuid()->toString(),
                        'employee_id' => $empId,
                        'employment_status_id' => $lookups['statuses'][$empStatusCode]->employment_status_id,
                        'job_position_id' => $lookups['positions'][$posCode]->job_position_id,
                        'job_title_id' => $jobTitleId,
                        'start_date' => $isRetired ? sprintf('%04d-07-01', min(2025, $birthYear + 60)) : $firstApptDate,
                        'end_date' => null,
                        'is_primary' => true,
                        'notes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    // كشف الراتب للشهر الحالي
                    $payrollRows[] = [
                        'payroll_id' => Str::uuid()->toString(),
                        'employee_id' => $empId,
                        'payroll_month' => $currMonth,
                        'payroll_status_id' => $lookups['payrollStatuses'][$payrollStatusCode]->payroll_status_id,
                        'job_title_id' => $jobTitleId,
                        'job_grade_id' => $jobGradeId,
                        'notes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // قرار التعيين / التعاقد
                $decYear = (int) substr($firstApptDate, 0, 4);
                $decisionYearCounters[$decYear] = ($decisionYearCounters[$decYear] ?? 0) + 1;
                $annualNo = (string) $decisionYearCounters[$decYear];
                $decId = Str::uuid()->toString();
                $decTypeCode = $isContractor ? 'CONTRACT' : 'APPOINTMENT';

                $decisionRows[] = [
                    'decision_id' => $decId,
                    'decision_type_id' => $lookups['decTypes'][$decTypeCode]->decision_type_id,
                    'decision_number' => "{$decYear}-{$annualNo}",
                    'decision_year' => $decYear,
                    'annual_number' => $annualNo,
                    'issue_date' => $firstApptDate,
                    'effective_start_date' => $firstApptDate,
                    'effective_end_date' => null,
                    'is_valid' => ! $isRetired,
                    'statement' => ($isContractor ? 'عقد عمل بالساعات: ' : 'قرار تعيين رسمي: ').$fullName,
                    'notes' => null,
                    'created_at' => $now,
                ];
                $decisionMemberRows[] = [
                    'decision_id' => $decId,
                    'employee_id' => $empId,
                    'is_primary' => true,
                ];

                // وثيقة قرار التعيين + وثيقة البطاقة الشخصية
                $documentRows[] = [
                    'document_id' => Str::uuid()->toString(),
                    'employee_id' => $empId,
                    'document_type_id' => $lookups['docTypes']['APPOINTMENT_DECISION']->document_type_id,
                    'qualification_id' => null,
                    'decision_id' => $decId,
                    'document_title' => 'أصل قرار التعيين - '.$empNum,
                    'auto_link_number' => "{$decYear}-{$annualNo}",
                    'document_date' => $firstApptDate,
                    'is_confidential' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $documentRows[] = [
                    'document_id' => Str::uuid()->toString(),
                    'employee_id' => $empId,
                    'document_type_id' => $lookups['docTypes']['PERSONAL_ID']->document_type_id,
                    'qualification_id' => null,
                    'decision_id' => null,
                    'document_title' => 'البطاقة الشخصية - '.$empNum,
                    'auto_link_number' => $plainNatId,
                    'document_date' => $firstApptDate,
                    'is_confidential' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $insertedCount++;
            }

            if (empty($employeesRows)) {
                continue;
            }

            DB::transaction(function () use (
                $employeesRows,
                $academicRows,
                $adminRows,
                $contractorRows,
                $contractRows,
                $unitAssignRows,
                $rankHistRows,
                $gradeHistRows,
                $empRecordRows,
                $payrollRows,
                $qualRows,
                $decisionRows,
                $decisionMemberRows,
                $documentRows
            ): void {
                DB::table('employees')->insert($employeesRows);
                if (! empty($academicRows)) {
                    DB::table('academic_staff')->insert($academicRows);
                }
                if (! empty($adminRows)) {
                    DB::table('administrative_staff')->insert($adminRows);
                }
                if (! empty($contractorRows)) {
                    DB::table('hourly_contractors')->insert($contractorRows);
                }
                if (! empty($contractRows)) {
                    DB::table('contractor_contracts')->insert($contractRows);
                }
                if (! empty($unitAssignRows)) {
                    DB::table('employee_organizational_units')->insert($unitAssignRows);
                }
                if (! empty($rankHistRows)) {
                    DB::table('academic_rank_histories')->insert($rankHistRows);
                }
                if (! empty($gradeHistRows)) {
                    DB::table('administrative_grade_histories')->insert($gradeHistRows);
                }
                if (! empty($empRecordRows)) {
                    DB::table('employment_records')->insert($empRecordRows);
                }
                if (! empty($payrollRows)) {
                    DB::table('payroll_records')->insert($payrollRows);
                }
                if (! empty($qualRows)) {
                    DB::table('employee_qualifications')->insert($qualRows);
                }
                if (! empty($decisionRows)) {
                    DB::table('employee_decisions')->insert($decisionRows);
                }
                if (! empty($decisionMemberRows)) {
                    DB::table('employee_decision_members')->insert($decisionMemberRows);
                }
                if (! empty($documentRows)) {
                    DB::table('documents')->insert($documentRows);
                }
            });

            if ($this->command) {
                $this->command->info("Inserted batch ending at {$insertedCount} / ".self::TOTAL_EMPLOYEES.' employees...');
            }
        }

        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();
        app(OperationalAlertService::class)->scanAndCache(true);

        if ($this->command) {
            $this->command->info("Completed seeding {$insertedCount} employees successfully.");
        }
    }

    private function seedAdditionalUniversitiesAndSpecializations(): void
    {
        $countries = DB::table('countries')->pluck('country_id', 'iso_code');

        $extraUniversities = [
            ['university_name_ar' => 'جامعة إب', 'university_name_en' => 'Ibb University', 'country' => 'YE'],
            ['university_name_ar' => 'جامعة صنعاء', 'university_name_en' => 'Sanaa University', 'country' => 'YE'],
            ['university_name_ar' => 'جامعة عدن', 'university_name_en' => 'Aden University', 'country' => 'YE'],
            ['university_name_ar' => 'جامعة تعز', 'university_name_en' => 'Taiz University', 'country' => 'YE'],
            ['university_name_ar' => 'جامعة ذمار', 'university_name_en' => 'Thamar University', 'country' => 'YE'],
            ['university_name_ar' => 'جامعة القاهرة', 'university_name_en' => 'Cairo University', 'country' => 'EG'],
            ['university_name_ar' => 'جامعة عين شمس', 'university_name_en' => 'Ain Shams University', 'country' => 'EG'],
            ['university_name_ar' => 'جامعة الملك سعود', 'university_name_en' => 'King Saud University', 'country' => 'SA'],
            ['university_name_ar' => 'الجامعة الأردنية', 'university_name_en' => 'University of Jordan', 'country' => 'JO'],
            ['university_name_ar' => 'الجامعة التكنولوجية الماليزية (UTM)', 'university_name_en' => 'Universiti Teknologi Malaysia', 'country' => 'MY'],
            ['university_name_ar' => 'جامعة بغداد', 'university_name_en' => 'University of Baghdad', 'country' => 'IQ'],
        ];

        foreach ($extraUniversities as $u) {
            $cid = $countries[$u['country']] ?? $countries['YE'];
            $exists = DB::table('universities')
                ->where('university_name_ar', $u['university_name_ar'])
                ->where('country_id', $cid)
                ->exists();
            if (! $exists) {
                DB::table('universities')->insert([
                    'university_id' => Str::uuid()->toString(),
                    'university_name_ar' => $u['university_name_ar'],
                    'university_name_en' => $u['university_name_en'],
                    'country_id' => $cid,
                    'is_active' => true,
                ]);
            }
        }

        $specs = [
            ['ar' => 'علوم الحاسوب وتكنولوجيا المعلومات', 'en' => 'Computer Science & IT'],
            ['ar' => 'هندسة البرمجيات والنظم', 'en' => 'Software Engineering'],
            ['ar' => 'هندسة الشبكات والأمن السيبراني', 'en' => 'Networks & Cybersecurity'],
            ['ar' => 'الهندسة المعمارية والتخطيط العمراني', 'en' => 'Architecture & Urban Planning'],
            ['ar' => 'الهندسة المدنية والإنشائية', 'en' => 'Civil & Structural Engineering'],
            ['ar' => 'الهندسة الكهربائية والطاقة', 'en' => 'Electrical & Power Engineering'],
            ['ar' => 'جراحة الفم والوجه والفكين', 'en' => 'Oral & Maxillofacial Surgery'],
            ['ar' => 'تقويم الأسنان وطب أسنان الأطفال', 'en' => 'Orthodontics & Pediatric Dentistry'],
            ['ar' => 'طب الأسنان التحفظي والاستعاضة', 'en' => 'Conservative Dentistry'],
            ['ar' => 'الطب البشري والجراحة', 'en' => 'Medicine & Surgery'],
            ['ar' => 'المختبرات الطبية والتشخيصية', 'en' => 'Medical Laboratories'],
            ['ar' => 'التمريض وعلوم الصحة', 'en' => 'Nursing & Health Sciences'],
            ['ar' => 'الرياضيات التطبيقية', 'en' => 'Applied Mathematics'],
            ['ar' => 'الفيزياء النظرية والتطبيقية', 'en' => 'Physics'],
            ['ar' => 'الكيمياء التحليلية والعضوية', 'en' => 'Chemistry'],
            ['ar' => 'علوم الحياة والميكروبيولوجي', 'en' => 'Biology & Microbiology'],
            ['ar' => 'إدارة الأعمال والاستراتيجية', 'en' => 'Business Administration'],
            ['ar' => 'المحاسبة والمراجعة', 'en' => 'Accounting & Auditing'],
            ['ar' => 'العلوم المالية والمصرفية', 'en' => 'Finance & Banking'],
            ['ar' => 'نظم المعلومات الإدارية والتسويق', 'en' => 'MIS & Marketing'],
            ['ar' => 'الدراسات الإسلامية', 'en' => 'Islamic Studies'],
            ['ar' => 'اللغة العربية وآدابها', 'en' => 'Arabic Language & Literature'],
            ['ar' => 'اللغة الإنجليزية والترجمة', 'en' => 'English Language & Translation'],
            ['ar' => 'الجغرافيا ونظم المعلومات الجغرافية', 'en' => 'Geography & GIS'],
            ['ar' => 'التاريخ والآثار والحضارة', 'en' => 'History & Archaeology'],
            ['ar' => 'علم النفس والإرشاد التربوي', 'en' => 'Psychology & Counseling'],
            ['ar' => 'المناهج وطرق التدريس', 'en' => 'Curriculum & Instruction'],
            ['ar' => 'الإدارة التربوية وأصول التربية', 'en' => 'Educational Administration'],
            ['ar' => 'الإنتاج النباتي ووقاية المزروعات', 'en' => 'Plant Production'],
            ['ar' => 'الإنتاج الحيواني والطب البيطري', 'en' => 'Animal Production & Veterinary'],
            ['ar' => 'علوم الأغذية والتغذية', 'en' => 'Food Science & Technology'],
            ['ar' => 'القانون العام والدستوري', 'en' => 'Public & Constitutional Law'],
            ['ar' => 'القانون الخاص والمدني', 'en' => 'Private & Civil Law'],
            ['ar' => 'الشريعة والفقه المقارن', 'en' => 'Comparative Jurisprudence'],
            ['ar' => 'الإدارة العامة والشؤون الإدارية', 'en' => 'Public Administration'],
        ];

        foreach ($specs as $sp) {
            DB::table('specializations')->insertOrIgnore([
                'specialization_id' => Str::uuid()->toString(),
                'specialization_name_ar' => $sp['ar'],
                'specialization_name_en' => $sp['en'],
                'specialization_type' => 'general',
                'is_active' => true,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadLookups(): array
    {
        $depts = DB::table('organizational_units as u')
            ->join('unit_types as ut', 'ut.unit_type_id', '=', 'u.unit_type_id')
            ->leftJoin('organizational_units as p', 'p.organizational_unit_id', '=', 'u.parent_unit_id')
            ->where('ut.scope_level', 'department')
            ->select('u.organizational_unit_id', 'u.unit_name_ar', 'p.unit_name_ar as parent_name_ar')
            ->orderBy('u.unit_name_ar')
            ->get();

        $academicDepts = $depts->filter(fn ($d) => ! str_contains((string) $d->parent_name_ar, 'رئاسة الجامعة'))->values()->all();
        $contractorDepts = $depts->filter(function ($d): bool {
            $parent = (string) $d->parent_name_ar;

            return str_contains($parent, 'الهندسة')
                || str_contains($parent, 'الحاسوب')
                || str_contains($parent, 'اللغات')
                || str_contains($parent, 'العلوم الإدارية')
                || str_contains($parent, 'التربية')
                || str_contains($parent, 'الآداب');
        })->values()->all();

        $specsByName = DB::table('specializations')->pluck('specialization_id', 'specialization_name_ar')->all();
        $specNames = DB::table('specializations')->pluck('specialization_name_ar', 'specialization_id')->all();
        $universities = DB::table('universities')->get()->all();
        $yemenCountryId = (int) DB::table('countries')->where('iso_code', 'YE')->value('country_id');
        $yemenUniv = collect($universities)->firstWhere('country_id', $yemenCountryId) ?? $universities[0];

        return [
            'allDepts' => $depts->values()->all(),
            'academicDepts' => ! empty($academicDepts) ? $academicDepts : $depts->values()->all(),
            'contractorDepts' => ! empty($contractorDepts) ? $contractorDepts : $depts->values()->all(),
            'specsByName' => $specsByName,
            'specNames' => $specNames,
            'defaultSpecId' => reset($specsByName),
            'universities' => $universities,
            'yemenCountryId' => $yemenCountryId,
            'yemenUniv' => $yemenUniv,
            'ranks' => DB::table('academic_ranks')->get()->keyBy('rank_code')->all(),
            'grades' => DB::table('job_grades')->get()->keyBy('grade_code')->all(),
            'titles' => DB::table('job_titles')->get()->keyBy('title_name_ar')->all(),
            'statuses' => DB::table('employment_statuses')->get()->keyBy('status_code')->all(),
            'positions' => DB::table('job_positions')->get()->keyBy('position_code')->all(),
            'payrollStatuses' => DB::table('payroll_statuses')->get()->keyBy('status_code')->all(),
            'qualLevels' => DB::table('qualification_levels')->get()->keyBy('level_code')->all(),
            'docTypes' => DB::table('document_types')->get()->keyBy('type_code')->all(),
            'decTypes' => DB::table('decision_types')->get()->keyBy('type_code')->all(),
            'cities' => [
                'إب - المشنة', 'إب - الظهار', 'إب - جبلة', 'إب - يريم', 'إب - السدة', 'إب - النادرة',
                'إب - العدين', 'إب - القفر', 'تعز', 'صنعاء', 'ذمار', 'عدن', 'الحديدة', 'حضرموت',
            ],
            'gradesText' => ['ممتاز مع مرتبة الشرف', 'ممتاز', 'جيد جداً', 'جيد'],
            'academicStatusDist' => [
                'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE',
                'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE',
                'SCHOLARSHIP_OUT', 'SCHOLARSHIP_IN', 'SABBATICAL', 'SECONDMENT', 'STUDY_LEAVE',
            ],
            'adminStatusDist' => [
                'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE',
                'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE', 'ACTIVE',
                'SECONDMENT', 'UNPAID_LEAVE', 'SICK_LEAVE', 'DISCONTINUED',
            ],
            'adminQualDistribution' => [
                'BACHELOR', 'BACHELOR', 'BACHELOR', 'BACHELOR',
                'POST_SEC_DIPLOMA', 'POST_SEC_DIPLOMA', 'HIGH_SCHOOL', 'MASTER',
            ],
        ];
    }

    private function resolveSpecializationForDept(string $unitNameAr, array $lookups): string
    {
        $keywordMap = [
            'الحاسوب' => 'علوم الحاسوب وتكنولوجيا المعلومات',
            'البرمجيات' => 'هندسة البرمجيات والنظم',
            'الشبكات' => 'هندسة الشبكات والأمن السيبراني',
            'المعمارية' => 'الهندسة المعمارية والتخطيط العمراني',
            'المدنية' => 'الهندسة المدنية والإنشائية',
            'الكهربائية' => 'الهندسة الكهربائية والطاقة',
            'الفم' => 'جراحة الفم والوجه والفكين',
            'تقويم' => 'تقويم الأسنان وطب أسنان الأطفال',
            'التحفظي' => 'طب الأسنان التحفظي والاستعاضة',
            'الطب البشري' => 'الطب البشري والجراحة',
            'المختبرات' => 'المختبرات الطبية والتشخيصية',
            'التمريض' => 'التمريض وعلوم الصحة',
            'الرياضيات' => 'الرياضيات التطبيقية',
            'الفيزياء' => 'الفيزياء النظرية والتطبيقية',
            'الكيمياء' => 'الكيمياء التحليلية والعضوية',
            'الحياة' => 'علوم الحياة والميكروبيولوجي',
            'الميكروبيولوجي' => 'علوم الحياة والميكروبيولوجي',
            'إدارة الأعمال' => 'إدارة الأعمال والاستراتيجية',
            'المحاسبة' => 'المحاسبة والمراجعة',
            'المالية' => 'العلوم المالية والمصرفية',
            'التسويق' => 'نظم المعلومات الإدارية والتسويق',
            'الإسلامية' => 'الدراسات الإسلامية',
            'العربية' => 'اللغة العربية وآدابها',
            'الإنجليزية' => 'اللغة الإنجليزية والترجمة',
            'الجغرافيا' => 'الجغرافيا ونظم المعلومات الجغرافية',
            'التاريخ' => 'التاريخ والآثار والحضارة',
            'علم النفس' => 'علم النفس والإرشاد التربوي',
            'المناهج' => 'المناهج وطرق التدريس',
            'الأصول' => 'الإدارة التربوية وأصول التربية',
            'التربوية' => 'علم النفس والإرشاد التربوي',
            'النباتي' => 'الإنتاج النباتي ووقاية المزروعات',
            'الحيواني' => 'الإنتاج الحيواني والطب البيطري',
            'الأغذية' => 'علوم الأغذية والتغذية',
            'القانون العام' => 'القانون العام والدستوري',
            'القانون الخاص' => 'القانون الخاص والمدني',
            'الفقه' => 'الشريعة والفقه المقارن',
        ];

        $name = 'الإدارة العامة والشؤون الإدارية';
        foreach ($keywordMap as $keyword => $specName) {
            if (str_contains($unitNameAr, $keyword)) {
                $name = $specName;
                break;
            }
        }

        return $lookups['specsByName'][$name] ?? $lookups['defaultSpecId'];
    }

    private function generateYemeniName(int $idx, bool $isFemale, bool $isAcademic, bool $isRetired): string
    {
        $maleFirst = [
            'محمد', 'أحمد', 'عبد الله', 'علي', 'عبد الرحمن', 'صالح', 'إبراهيم', 'يحيى',
            'خالد', 'طارق', 'عبد العزيز', 'فؤاد', 'جمال', 'نبيل', 'عادل', 'سمير',
            'وليد', 'ماجد', 'هشام', 'باسم', 'ياسر', 'عماد', 'أمين', 'حسين',
            'مراد', 'سلمان', 'فيصل', 'نادر', 'رامي', 'زياد', 'أنور', 'منصور',
        ];
        $femaleFirst = [
            'أمل', 'فاطمة', 'سارة', 'عائشة', 'مريم', 'خديجة', 'زينب', 'هدى',
            'نورة', 'ريم', 'سلمى', 'أسماء', 'سمية', 'بلقيس', 'أروى', 'إيمان',
            'نجلاء', 'وفاء', 'منى', 'ابتسام', 'انتصار', 'شيماء', 'رشا', 'ندى',
        ];
        $middleNames = [
            'محمد', 'أحمد', 'علي', 'قاسم', 'ناجي', 'سعيد', 'حمود', 'مصلح',
            'عبد الله', 'محسن', 'عبده', 'غالب', 'مرشد', 'ثابت', 'عوض', 'حسن',
            'ناصر', 'مهدي', 'منصور', 'صادق', 'هزاع', 'سنان', 'عبد الوهاب', 'لطف',
        ];
        $lastNames = [
            'الشامي', 'المقطري', 'الوصابي', 'الجبري', 'الصبري', 'الحداد', 'المخلافي', 'الشرعبي',
            'الأهدل', 'العولقي', 'باوزير', 'السقاف', 'الحميري', 'الخولاني', 'الإرياني', 'العريقي',
            'النعمان', 'الحكيمي', 'الفقيه', 'البعداني', 'القباطي', 'السماوي', 'الظاهري', 'المريسي',
            'العماري', 'الدبعي', 'الرعيني', 'السياغي', 'المتوكل', 'الشجاع', 'الأصبحي', 'الزيلعي',
            'العنسي', 'المسوري', 'الحرازي', 'الحبيشي', 'النهمي', 'الآنسي', 'الهمداني', 'الصلاحي',
        ];

        $first = $isFemale
            ? $femaleFirst[$idx % count($femaleFirst)]
            : $maleFirst[$idx % count($maleFirst)];
        $father = $middleNames[intdiv($idx, 7) % count($middleNames)];
        $grand = $middleNames[intdiv($idx, 19) % count($middleNames)];
        $family = $lastNames[intdiv($idx, 31) % count($lastNames)];

        $prefix = '';
        if ($isAcademic) {
            $prefix = ($isRetired || ($idx % 4 === 0)) ? 'أ.د. ' : (($idx % 3 === 0) ? 'د. ' : 'أ. ');
        } elseif (! $isRetired && ($idx % 5 === 0)) {
            $prefix = 'أ. ';
        }

        return "{$prefix}{$first} {$father} {$grand} {$family}";
    }
}
