<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\Country;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\Specialization;
use App\Models\University;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * محرك كشف التضاربات وأخطاء البيانات الشامل (10 قواعد تدقيق حقيقية متوافقة مع قواعد النظام).
 */
class AiDataQualityService
{
    public function __construct(
        protected CareerProgressionService $careerService,
        protected ArchiveComplianceService $archiveComplianceService,
    ) {}

    /**
     * فحص شامل للسجلات ضمن نطاق المستخدم مع تصنيف الخطورة وتقديم الدليل والتوصية.
     *
     * @return array<string, mixed>
     */
    public function scan(AppUser $user, ?string $severityFilter = null): array
    {
        $version = (int) Cache::get('uas_stats_version', 1);
        $scopeKey = md5(json_encode([
            $user->isSuperAdmin(),
            $user->resolveAnchoredScopeLevel(),
            $user->scope_unit_id,
            $user->employee_id,
            $user->data_domain,
            $user->effectiveStaffTypes(),
            $severityFilter,
        ]));
        $cacheKey = "uas_v{$version}_ai_quality_{$scopeKey}";

        return Cache::remember($cacheKey, 120, fn () => $this->executeSqlScan($user, $severityFilter));
    }

    /**
     * تنفيذ فحص الجودة عبر استعلامات SQL مركّزة محدودة السقف لتفادي تحميل كامل الجداول في الذاكرة.
     *
     * @return array<string, mixed>
     */
    private function executeSqlScan(AppUser $user, ?string $severityFilter = null): array
    {
        $baseScope = fn () => Employee::query()->visibleTo($user)->approvedOnly();
        $scannedCount = $baseScope()->count();
        $isPgsql = DB::getDriverName() === 'pgsql';
        $unitRelations = [
            'currentUnitAssignment.organizationalUnit',
            'latestUnitAssignment.organizationalUnit',
        ];

        $issues = [];
        $addIssue = function (
            Employee $emp,
            string $ruleCode,
            string $severity,
            string $category,
            string $detail,
            string $recommendation
        ) use (&$issues, $severityFilter): void {
            if ($severityFilter && $severity !== $severityFilter) {
                return;
            }
            $issues[] = [
                'employee_id' => (string) $emp->employee_id,
                'employee_number' => $emp->employee_number ?? '-',
                'employee_name' => $emp->full_name_ar,
                'unit' => $emp->current_unit?->unit_name_ar ?? 'غير محدد',
                'rule_code' => $ruleCode,
                'severity' => $severity,
                'category' => $category,
                'detail' => $detail,
                'recommendation' => $recommendation,
            ];
        };

        // 1. تكرار الهوية أو رقم الهاتف (استعلام تجميعي مباشر)
        $dupNatHashes = $baseScope()
            ->whereNotNull('national_id_hash')
            ->select('national_id_hash')
            ->groupBy('national_id_hash')
            ->havingRaw('COUNT(*) > 1')
            ->limit(25)
            ->pluck('national_id_hash');
        if ($dupNatHashes->isNotEmpty()) {
            foreach ($baseScope()->whereIn('national_id_hash', $dupNatHashes)->with($unitRelations)->limit(40)->get() as $emp) {
                $addIssue($emp, 'duplicate_national_id', 'حرج', 'تكرار هوية', 'تطابق بصمة الرقم الوطني مع سجل موظف آخر.', 'مراجعة السجلات المتطابقة ودمج أو تصحيح الرقم الوطني.');
            }
        }

        $dupPhoneHashes = $baseScope()
            ->whereNotNull('phone_number_hash')
            ->select('phone_number_hash')
            ->groupBy('phone_number_hash')
            ->havingRaw('COUNT(*) > 1')
            ->limit(25)
            ->pluck('phone_number_hash');
        if ($dupPhoneHashes->isNotEmpty()) {
            foreach ($baseScope()->whereIn('phone_number_hash', $dupPhoneHashes)->with($unitRelations)->limit(40)->get() as $emp) {
                $addIssue($emp, 'duplicate_phone', 'متوسط', 'تكرار هاتف', 'تطابق بصمة رقم الهاتف مع سجل آخر.', 'التحقق من رقم الهاتف المسجل لكل موظف.');
            }
        }

        // 2. منطقية تاريخ الميلاد وسن التعيين
        foreach ($baseScope()->whereNull('date_of_birth')->with($unitRelations)->limit(40)->get() as $emp) {
            $addIssue($emp, 'missing_dob', 'عالي', 'نقص جوهري', 'تاريخ الميلاد غير مسجل، ما يمنع احتساب العمر والتنبؤ بالتقاعد.', 'استكمال تاريخ الميلاد من الوثيقة الشخصية.');
        }

        $underageQuery = $baseScope()->whereNotNull('date_of_birth')->whereNotNull('first_appointment_date');
        if ($isPgsql) {
            $underageQuery->whereRaw("first_appointment_date < (date_of_birth + interval '18 years')");
        }
        foreach ($underageQuery->with($unitRelations)->limit(40)->get() as $emp) {
            $ageAtApp = $emp->date_of_birth->diffInYears($emp->first_appointment_date, false);
            if ($ageAtApp < 18) {
                $addIssue($emp, 'appointment_before_18', 'حرج', 'تاريخ غير منطقي', "تاريخ أول تعيين ({$emp->first_appointment_date->format('Y-m-d')}) يسبق سن 18 (العمر عند التعيين: {$ageAtApp}).", 'مراجعة قرار التعيين وتصحيح تاريخ الميلاد أو التعيين.');
            }
        }

        foreach ($baseScope()->whereDate('first_appointment_date', '>', now()->toDateString())->with($unitRelations)->limit(40)->get() as $emp) {
            $addIssue($emp, 'future_appointment', 'عالي', 'تاريخ غير منطقي', "تاريخ أول تعيين مستقبلي ({$emp->first_appointment_date->format('Y-m-d')}).", 'تصحيح تاريخ التعيين.');
        }

        // 3. تعارض الدرجة الوظيفية الإدارية مع درجة كشف الراتب
        $gradeConflictEmps = $baseScope()
            ->whereHas('administrativeStaff')
            ->whereHas('payrollRecords')
            ->with([
                ...$unitRelations,
                'administrativeStaff.currentGradeAssignment.jobGrade',
                'administrativeStaff.latestGradeAssignment.jobGrade',
                'latestPayroll.jobGrade',
            ])
            ->limit(200)
            ->get();
        foreach ($gradeConflictEmps as $emp) {
            $adminGrade = $emp->current_job_grade;
            $payrollGrade = $emp->latestPayroll?->jobGrade;
            if ($adminGrade && $payrollGrade && (int) $adminGrade->job_grade_id !== (int) $payrollGrade->job_grade_id) {
                $addIssue($emp, 'payroll_grade_conflict', 'حرج', 'تعارض الدرجة والراتب', "الدرجة الإدارية ({$adminGrade->grade_name_ar}) لا تطابق درجة كشف الراتب ({$payrollGrade->grade_name_ar}).", 'مطابقة درجة كشف الراتب مع أحدث قرار ترقية أو تعديل وضع.');
            }
        }

        // 4. تعارض الرتبة العلمية مع أعلى مؤهل
        $rankCheckEmps = $baseScope()
            ->whereHas('academicStaff.rankHistories')
            ->with([
                ...$unitRelations,
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'qualifications.level',
                'appointmentQualLevel',
            ])
            ->limit(250)
            ->get();
        foreach ($rankCheckEmps as $emp) {
            $highestQual = $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first();
            $effectiveQualLevel = $highestQual?->level ?? $emp->appointmentQualLevel;
            if ($emp->current_academic_rank && $effectiveQualLevel) {
                $rankMsg = $this->careerService->validateRankQualificationCompatibility($emp->current_academic_rank, $effectiveQualLevel);
                if ($rankMsg !== null) {
                    $addIssue($emp, 'rank_qualification_conflict', 'حرج', 'تعارض رتبة ومؤهل', $rankMsg, 'تحديث المؤهلات العلمية أو تصحيح الرتبة الأكاديمية.');
                }
            }
        }

        // 5. تضارب المسار (مزدوج الصفة أو إداري يحمل دكتوراه)
        $dualEmps = $baseScope()
            ->where(function ($q) {
                $q->where(fn ($s) => $s->whereHas('academicStaff')->whereHas('administrativeStaff'))
                    ->orWhere(fn ($s) => $s->whereHas('administrativeStaff')->whereHas('qualifications.level', fn ($l) => $l->whereIn('level_code', ['PHD', 'DOCTORATE', 'PROF_DOCTORATE'])));
            })
            ->with([
                ...$unitRelations,
                'academicStaff',
                'administrativeStaff',
                'qualifications.level',
            ])
            ->limit(40)
            ->get();
        foreach ($dualEmps as $emp) {
            if ($emp->hasDualRoleConflict()) {
                $addIssue($emp, 'dual_role_conflict', 'عالي', 'تضارب مسار وظيفي', (string) $emp->dual_role_conflict_note, 'حسم المسار الوظيفي والمالي للموظف (أكاديمي أم إداري).');
            }
        }

        // 6. التسلسل الزمني للمؤهلات العلمية (مقيد بموظفين لديهم مؤهلان فأكثر)
        $multiQualIds = DB::table('employee_qualifications')
            ->whereIn('employee_id', $baseScope()->select('employee_id'))
            ->select('employee_id')
            ->groupBy('employee_id')
            ->havingRaw('COUNT(*) >= 2')
            ->limit(200)
            ->pluck('employee_id');
        if ($multiQualIds->isNotEmpty()) {
            foreach ($baseScope()->whereIn('employee_id', $multiQualIds)->with([...$unitRelations, 'qualifications.level'])->get() as $emp) {
                $sortedQuals = $emp->qualifications
                    ->filter(fn ($q) => $q->level && $q->graduation_date)
                    ->sortBy(fn ($q) => (int) $q->level->level_order)
                    ->values();
                for ($i = 1; $i < $sortedQuals->count(); $i++) {
                    $prev = $sortedQuals[$i - 1];
                    $curr = $sortedQuals[$i];
                    if ($curr->level->level_order > $prev->level->level_order && $curr->graduation_date->lt($prev->graduation_date)) {
                        $addIssue($emp, 'qual_chronology_conflict', 'عالي', 'تسلسل مؤهلات مختل', "تاريخ تخرج ({$curr->level->level_name_ar}: {$curr->graduation_date->format('Y-m-d')}) يسبق ({$prev->level->level_name_ar}: {$prev->graduation_date->format('Y-m-d')}).", 'تصحيح تواريخ التخرج في جدول المؤهلات.');
                    }
                }
                if ($emp->date_of_birth) {
                    foreach ($sortedQuals as $q) {
                        $ageAtGrad = $emp->date_of_birth->diffInYears($q->graduation_date, false);
                        if ($ageAtGrad < 16) {
                            $addIssue($emp, 'qual_before_16', 'عالي', 'تاريخ غير منطقي', "تاريخ الحصول على ({$q->level->level_name_ar}) كان بعمر {$ageAtGrad} سنة.", 'التحقق من تاريخ الميلاد وتاريخ التخرج.');
                        }
                    }
                }
            }
        }

        // 7. تعارض حالة التقاعد/الخدمة مع السجل النشط
        $statusMismatchEmps = $baseScope()
            ->where('is_active_record', true)
            ->whereHas('employmentRecords.employmentStatus', fn ($q) => $q->where('is_active_status', false))
            ->with([...$unitRelations, 'currentEmployment.employmentStatus', 'latestEmployment.employmentStatus', 'employmentRecords.employmentStatus'])
            ->limit(40)
            ->get();
        foreach ($statusMismatchEmps as $emp) {
            $activeEmpStatus = $emp->active_employment?->employmentStatus;
            if ($emp->isRetired() || ($activeEmpStatus && ! $activeEmpStatus->is_active_status)) {
                $statusLabel = $activeEmpStatus?->status_name_ar ?? 'متقاعد/منتهٍ';
                $addIssue($emp, 'status_active_mismatch', 'حرج', 'تعارض حالة الخدمة', "السجل ما زال معلّماً كنشط رغم أن حالة الخدمة ({$statusLabel}).", 'مراجعة حالة السجل وإغلاق التنسيبات المفتوحة.');
            }
        }

        // 8. تداخل الوحدات الأساسية
        $multiUnitEmpIds = DB::table('employee_organizational_units')
            ->whereIn('employee_id', $baseScope()->select('employee_id'))
            ->where('is_primary_unit', true)
            ->whereNull('end_date')
            ->select('employee_id')
            ->groupBy('employee_id')
            ->havingRaw('COUNT(*) > 1')
            ->limit(40)
            ->pluck('employee_id');
        if ($multiUnitEmpIds->isNotEmpty()) {
            foreach ($baseScope()->whereIn('employee_id', $multiUnitEmpIds)->with([...$unitRelations, 'unitAssignments'])->get() as $emp) {
                $activePrimaryUnits = $emp->unitAssignments->filter(fn ($u) => $u->is_primary_unit && $u->end_date === null)->count();
                if ($activePrimaryUnits > 1) {
                    $addIssue($emp, 'multiple_primary_units', 'متوسط', 'تضارب وحدة أساسية', "الموظف منسب إلى {$activePrimaryUnits} وحدات أساسية نشطة في نفس الوقت.", 'إغلاق التنسيب القديم وتحديد وحدة أساسية واحدة.');
                }
            }
        }

        // 9. نقص البنية الأساسية والوثائق (استعلامات مركّزة بحد أقصى 40)
        foreach ($baseScope()->where('is_active_record', true)->whereDoesntHave('unitAssignments')->limit(40)->get() as $emp) {
            $addIssue($emp, 'missing_unit', 'متوسط', 'نقص تنسيب وحدة', 'موظف نشط دون وحدة تنظيمية مسجلة.', 'تعيين الوحدة التنظيمية الحالية للموظف.');
        }

        foreach ($baseScope()->where('is_active_record', true)->whereNull('exact_specialization_id')->with($unitRelations)->limit(40)->get() as $emp) {
            $addIssue($emp, 'missing_specialization', 'منخفض', 'نقص تخصص', 'التخصص الدقيق غير محدد في بطاقة الموظف.', 'إضافة التخصص الدقيق لتفعيل مطابقة الكفاءات.');
        }

        foreach ($baseScope()->where('is_active_record', true)->whereHas('academicStaff')->whereDoesntHave('qualifications')->with($unitRelations)->limit(40)->get() as $emp) {
            $addIssue($emp, 'academic_missing_quals', 'عالي', 'نقص مؤهلات أكاديمي', 'عضو هيئة تدريس مسجل بدون مؤهلات علمية مضافة.', 'إدخال المؤهلات العلمية (بك/مج/دك).');
        }

        foreach ($baseScope()->where('is_active_record', true)->whereDoesntHave('documents')->with($unitRelations)->limit(40)->get() as $emp) {
            $addIssue($emp, 'empty_archive', 'منخفض', 'فراغ أرشيف وثائق', 'لا توجد أي وثائق مرفوعة في ملف الموظف.', 'أرشفة الهوية والمؤهل وقرار التعيين.');
        }

        // 10. فحص تواريخ القرارات الإدارية ضمن النطاق عبر استعلام فرعي
        $scopedEmpSubquery = $baseScope()->select('employee_id');
        $badDecisions = EmployeeDecision::query()
            ->whereHas('employees', fn ($q) => $q->whereIn('employees.employee_id', $scopedEmpSubquery))
            ->whereNotNull('effective_start_date')
            ->whereNotNull('effective_end_date')
            ->whereColumn('effective_end_date', '<', 'effective_start_date')
            ->with([
                'employees' => fn ($eq) => $eq->visibleTo($user)->approvedOnly()->with([
                    'currentUnitAssignment.organizationalUnit',
                    'latestUnitAssignment.organizationalUnit',
                ]),
                'type',
            ])
            ->limit(15)
            ->get();

        foreach ($badDecisions as $dec) {
            $emp = $dec->employees->firstWhere('pivot.is_primary', true) ?? $dec->employees->first();
            if ($emp && (! $severityFilter || $severityFilter === 'عالي')) {
                $issues[] = [
                    'employee_id' => (string) $emp->employee_id,
                    'employee_number' => $emp->employee_number ?? '-',
                    'employee_name' => $emp->full_name_ar,
                    'unit' => $emp->current_unit?->unit_name_ar ?? 'غير محدد',
                    'rule_code' => 'decision_date_inverted',
                    'severity' => 'عالي',
                    'category' => 'تاريخ قرار معكوس',
                    'detail' => "القرار ({$dec->decision_number}): تاريخ الانتهاء ({$dec->effective_end_date?->format('Y-m-d')}) يسبق تاريخ السريان ({$dec->effective_start_date?->format('Y-m-d')}).",
                    'recommendation' => 'تصحيح تواريخ سريان وانتهاء القرار.',
                ];
            }
        }

        $severityOrder = ['حرج' => 0, 'عالي' => 1, 'متوسط' => 2, 'منخفض' => 3];
        usort($issues, fn ($a, $b) => ($severityOrder[$a['severity']] ?? 9) <=> ($severityOrder[$b['severity']] ?? 9));

        $bySeverity = ['حرج' => 0, 'عالي' => 0, 'متوسط' => 0, 'منخفض' => 0];
        $byCategory = [];
        foreach ($issues as $iss) {
            $bySeverity[$iss['severity']] = ($bySeverity[$iss['severity']] ?? 0) + 1;
            $byCategory[$iss['category']] = ($byCategory[$iss['category']] ?? 0) + 1;
        }
        arsort($byCategory);

        $healthScore = max(0, min(100, round(100 - ($bySeverity['حرج'] * 4) - ($bySeverity['عالي'] * 1.5))));

        return [
            'ok' => true,
            'scanned_employees' => $scannedCount,
            'issues_count' => count($issues),
            'by_severity' => $bySeverity,
            'by_category' => $byCategory,
            'issues' => array_slice($issues, 0, 40),
            'summary' => "فحص {$scannedCount} سجلاً عبر 10 قواعد تدقيق: تم رصد ".count($issues)." تضارباً وملاحظة (حرج: {$bySeverity['حرج']}، عالي: {$bySeverity['عالي']}، متوسط: {$bySeverity['متوسط']}، منخفض: {$bySeverity['منخفض']}).",
            'kpis' => [
                ['label' => 'السجلات المفحوصة', 'value' => $scannedCount, 'tone' => 'slate'],
                ['label' => 'إجمالي الملاحظات', 'value' => count($issues), 'tone' => 'blue'],
                ['label' => 'تضاربات حرجة', 'value' => $bySeverity['حرج'], 'tone' => $bySeverity['حرج'] > 0 ? 'rose' : 'emerald'],
                ['label' => 'مؤشر السلامة', 'value' => "{$healthScore}%", 'tone' => $healthScore >= 80 ? 'emerald' : 'amber'],
            ],
            'charts' => [
                [
                    'type' => 'gauge',
                    'title' => 'مؤشر سلامة السجلات',
                    'value' => $healthScore,
                    'max' => 100,
                    'unit' => '%',
                ],
                [
                    'type' => 'doughnut',
                    'title' => 'توزيع الملاحظات حسب درجة الخطورة',
                    'labels' => array_keys($bySeverity),
                    'values' => array_values($bySeverity),
                ],
                [
                    'type' => 'column',
                    'title' => 'أكثر أنواع التضاربات والأخطاء تكراراً',
                    'labels' => array_keys(array_slice($byCategory, 0, 8, true)),
                    'values' => array_values(array_slice($byCategory, 0, 8, true)),
                ],
            ],
            'table' => [
                'title' => 'تقرير التدقيق وكشف التضاربات (للمراجعة البشرية)',
                'columns' => ['الخطورة', 'الموظف', 'الوحدة', 'التصنيف', 'الدليل التفصيلي', 'الإجراء المقترح'],
                'rows' => array_map(fn ($i) => [
                    $i['severity'],
                    $i['employee_name'],
                    $i['unit'],
                    $i['category'],
                    $i['detail'],
                    $i['recommendation'],
                ], array_slice($issues, 0, 25)),
                'row_urls' => array_map(fn ($i) => ! empty($i['employee_id']) ? route('employees.show', $i['employee_id'], false) : null, array_slice($issues, 0, 25)),
                'link_col' => 1,
            ],
        ];
    }

    /**
     * رصد التسميات غير الموحدة في المراجع (التخصصات، الجامعات، الدول).
     *
     * @return array<string, mixed>
     */
    public function findNamingInconsistencies(): array
    {
        $rows = [];

        $checkList = function (array $items, string $kind) use (&$rows): void {
            $normGroups = [];
            foreach ($items as $name) {
                $clean = trim((string) $name);
                if ($clean === '') {
                    continue;
                }
                $norm = ArabicSearchService::normalize($clean);
                $stripped = preg_replace('/\bال/u', '', $norm) ?? $norm;
                $normGroups[$stripped][] = $clean;
            }
            foreach ($normGroups as $variants) {
                $unique = array_values(array_unique($variants));
                if (count($unique) > 1) {
                    $rows[] = [$kind, implode(' ⟷ ', $unique), 'توحيد الصيغة المرجعية'];
                }
            }
        };

        $checkList(Specialization::query()->pluck('specialization_name_ar')->all(), 'تخصص');
        $checkList(University::query()->pluck('university_name_ar')->all(), 'جامعة');
        $checkList(Country::query()->pluck('country_name_ar')->all(), 'دولة');

        return [
            'ok' => true,
            'count' => count($rows),
            'summary' => 'فحص المراجع (التخصصات والجامعات والدول): تم رصد '.count($rows).' حالة اختلاف في الصياغة تحتاج لتوحيد.',
            'table' => [
                'title' => 'اختلافات التسمية المرشحة للتوحيد',
                'columns' => ['المرجع', 'الصيغ المتقاربة', 'التوصية'],
                'rows' => array_slice($rows, 0, 25),
            ],
        ];
    }
}
