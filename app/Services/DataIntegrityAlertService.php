<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\Alert;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\QualificationLevel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * خدمة فحص ورصد تعارضات ونواقص بيانات الكادر المعتمدة للبيئة الأكاديمية اليمنية.
 *
 * تعمل دون أي تعديل على مخطط قاعدة البيانات عبر إدراج/حذف تلقائي داخل جدول alerts:
 * - data_conflict: تعارضات الرتبة/المؤهل، تضارب المسار، التواريخ المستحيلة، والسجلات اليتيمة.
 * - data_gap: غياب الرتبة الأكاديمية، أو تاريخ الميلاد، أو تاريخ التعيين الأول (اللازمة لحساب التقاعد).
 */
class DataIntegrityAlertService
{
    private const MIN_APPOINTMENT_AGE = 18;

    private const MIN_GRADUATION_AGE = 15;

    /**
     * حالات إنهاء الخدمة التي لا تُعدّ نشطة لأغراض فحص التعارضات.
     *
     * @var list<string>
     */
    private const INACTIVE_EMPLOYMENT_STATUSES = [
        'بلغ أجل التقاعد',
        'متقاعد',
        'منقول من الجامعة',
        'منقطع',
    ];

    public function __construct(
        private readonly RetirementCalculatorService $retirementCalculator
    ) {}

    /**
     * جمع تنبيهات التعارضات والنواقص لجميع الكوادر النشطة (الممكَّنة وغير المنتهية خدماتها).
     *
     * @return array{
     *     candidates: array<int, array{source_key: string, employee_id: string, alert_type: string, due_date: string, title: string, summary: string}>,
     *     by_type: array<string, int>
     * }
     */
    public function collectCandidates(Carbon $today): array
    {
        $todayStr = $today->toDateString();
        $candidates = [];
        $byType = [
            Alert::TYPE_DATA_CONFLICT => 0,
            Alert::TYPE_DATA_GAP => 0,
        ];

        $levelsById = QualificationLevel::query()->get()->keyBy('qualification_level_id');
        $ranksById = AcademicRank::query()->get()->keyBy('academic_rank_id');

        $employees = Employee::query()
            ->where('employees.is_active', true)
            ->with([
                'academicStaff.rankHistories',
                'administrativeStaff',
                'hourlyContractor',
                'qualifications.level',
                'appointmentQualLevel',
                'unitAssignments' => fn ($q) => $q->where('is_primary_unit', true),
                'employmentRecords.employmentStatus',
            ])
            ->get([
                'employee_id',
                'employee_number',
                'full_name_ar',
                'gender',
                'date_of_birth',
                'first_appointment_date',
                'appointment_qual_level_id',
                'is_active',
            ]);

        foreach ($employees as $emp) {
            if ($this->hasEndedServiceStatus($emp)) {
                continue;
            }

            $empId = (string) $emp->employee_id;
            $name = (string) $emp->full_name_ar;
            $isAcademic = $emp->academicStaff !== null;
            $isAdmin = $emp->administrativeStaff !== null;
            $isHourly = $emp->hourlyContractor !== null;

            $dob = $emp->date_of_birth?->copy()->startOfDay();
            $appointDate = $emp->first_appointment_date?->copy()->startOfDay();

            $highestQual = $this->resolveHighestQualification($emp, $levelsById);
            $highestOrder = $highestQual !== null ? (int) $highestQual['order'] : null;
            $highestName = $highestQual['name'] ?? null;

            // 16 & 18: نواقص البيانات الحرجة للتقاعد القانوني
            if ($dob === null) {
                $this->push($candidates, $byType, Alert::TYPE_DATA_GAP, "gap:missing_dob:{$empId}", $empId, $todayStr,
                    "نقص تاريخ الميلاد (خارج فحص التقاعد بالسن): {$name}",
                    'غياب تاريخ الميلاد يمنع حساب حد سن التقاعد القانوني (60 ذكر / 55 أنثى).'
                );
            }

            if ($appointDate === null) {
                $this->push($candidates, $byType, Alert::TYPE_DATA_GAP, "gap:missing_appoint:{$empId}", $empId, $todayStr,
                    "نقص تاريخ التعيين الأول (خارج فحص 35 سنة خدمة): {$name}",
                    'غياب تاريخ التعيين الأول يمنع حساب مدة الخدمة الفعلية وحد 35 سنة خدمة.'
                );
            }

            // 8, 9, 10: التعارضات الزمنية بين الميلاد والتعيين وسن التقاعد
            if ($dob !== null && $appointDate !== null) {
                if ($dob->gte($appointDate)) {
                    $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:dob_appoint:{$empId}", $empId, $todayStr,
                        "تعارض تاريخ الميلاد مع التعيين: {$name}",
                        "تاريخ الميلاد ({$dob->toDateString()}) يساوي أو يلي تاريخ التعيين ({$appointDate->toDateString()})."
                    );
                } elseif ($appointDate->lt($this->retirementCalculator->addYearsLikeEdate($dob, self::MIN_APPOINTMENT_AGE))) {
                    $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:dob_appoint:{$empId}", $empId, $todayStr,
                        'تعيين دون السن القانوني ('.self::MIN_APPOINTMENT_AGE." سنة): {$name}",
                        "تاريخ التعيين ({$appointDate->toDateString()}) يسبق بلوغ عمر 18 سنة من الميلاد ({$dob->toDateString()})."
                    );
                } else {
                    $retAge = $this->retirementCalculator->retirementAgeForGender($emp->gender);
                    if ($retAge !== null) {
                        $ageRetDate = $this->retirementCalculator->addYearsLikeEdate($dob, $retAge);
                        if ($appointDate->gte($ageRetDate)) {
                            $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:appoint_after_ret:{$empId}", $empId, $todayStr,
                                "تاريخ التعيين بعد بلوغ سن التقاعد ({$retAge}): {$name}",
                                "تاريخ التعيين ({$appointDate->toDateString()}) يقع بعد أو في تاريخ بلوغ سن {$retAge} ({$ageRetDate->toDateString()})."
                            );
                        }
                    }
                }
            }

            // 1, 2, 3, 4: تعارضات ونواقص الرتبة العلمية مع المؤهل للأكاديميين
            if ($isAcademic) {
                $currentRankHistory = $emp->academicStaff->rankHistories
                    ->sortByDesc(fn ($h) => $h->start_date?->toDateString() ?? '')
                    ->first();

                if (! $currentRankHistory) {
                    $this->push($candidates, $byType, Alert::TYPE_DATA_GAP, "gap:academic_no_rank:{$empId}", $empId, $todayStr,
                        "كادر أكاديمي بدون رتبة علمية مسجّلة: {$name}",
                        'يرجى تسجيل الرتبة العلمية الحالية في سجل التدرج الأكاديمي.'
                    );
                } else {
                    /** @var AcademicRank|null $rank */
                    $rank = $ranksById->get($currentRankHistory->academic_rank_id);
                    if ($rank !== null) {
                        $this->checkAcademicRankVsQualification($candidates, $byType, $empId, $name, $todayStr, $rank, $highestOrder, $highestName, $levelsById);
                    }
                }
            }

            // 5: تضارب مسار إداري يحمل دكتوراه / بورد
            if (! $isAcademic && $isAdmin && $highestOrder !== null && $highestOrder >= 9) {
                $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:admin_phd:{$empId}", $empId, $todayStr,
                    "إداري يحمل مؤهل ({$highestName}) - تضارب مسار: {$name}",
                    'كادر مسجل في المسار الإداري ويحمل مؤهل دكتوراه/بورد؛ يلزم مراجعة وضعه الإداري والمالي.'
                );
            }

            // 11: مؤهل علمي بتاريخ تخرج غير منطقي (< 15 سنة من الميلاد أو قبل الميلاد)
            if ($dob !== null) {
                $minGradDate = $this->retirementCalculator->addYearsLikeEdate($dob, self::MIN_GRADUATION_AGE);
                foreach ($emp->qualifications as $qual) {
                    $gradDate = $qual->graduation_date?->copy()->startOfDay();
                    if ($gradDate !== null && $gradDate->lt($minGradDate)) {
                        $lvlLabel = $qual->level?->level_name_ar ?? 'مؤهل علمي';
                        $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:qual_young:{$empId}:{$qual->qualification_id}", $empId, $todayStr,
                            "تاريخ تخرج غير منطقي ({$lvlLabel}): {$name}",
                            "تاريخ التخرج ({$gradDate->toDateString()}) يسبق بلوغ عمر 15 سنة من الميلاد ({$dob->toDateString()})."
                        );
                    }
                }
            }

            // 13: مؤهل أعلى بتاريخ تخرج أسبق من مؤهل أدنى في السلم الجامعي الأساسي (بكالوريوس 6 → ماجستير 8 → دكتوراه/بورد 9+)
            $this->checkQualificationChronology($candidates, $byType, $empId, $name, $todayStr, $emp->qualifications);

            // 20: كادر نشط بدون وحدة تنظيمية أساسية
            if ($emp->unitAssignments->isEmpty()) {
                $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:missing_unit:{$empId}", $empId, $todayStr,
                    "كادر بدون وحدة تنظيمية أساسية: {$name}",
                    'الموظف غير مرتبط بأي كلية أو قسم أو إدارة أساسية.'
                );
            }

            // 21: كادر دائم بدون سجل وظيفي أساسي نشط
            if (! $isHourly) {
                $hasActivePrimary = $emp->employmentRecords->contains(
                    fn ($rec): bool => (bool) $rec->is_primary && $rec->end_date === null
                );
                if (! $hasActivePrimary) {
                    $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:missing_employment:{$empId}", $empId, $todayStr,
                        "كادر دائم بدون سجل وظيفي أساسي نشط: {$name}",
                        'لا يوجد سجل وظيفي أساسي مفتوح يحدد الحالة والمسمى الوظيفي الحالي.'
                    );
                }
            }
        }

        return [
            'candidates' => $candidates,
            'by_type' => $byType,
        ];
    }

    /**
     * @param  array<int, array{source_key: string, employee_id: string, alert_type: string, due_date: string, title: string, summary: string}>  $candidates
     * @param  array<string, int>  $byType
     * @param  Collection<int, QualificationLevel>  $levelsById
     */
    private function checkAcademicRankVsQualification(
        array &$candidates,
        array &$byType,
        string $empId,
        string $name,
        string $todayStr,
        AcademicRank $rank,
        ?int $highestOrder,
        ?string $highestName,
        Collection $levelsById,
    ): void {
        $rankOrder = (int) $rank->rank_order;
        $rankName = (string) $rank->rank_name_ar;

        $dbMinOrder = $rank->min_qualification_level_id
            ? $levelsById->get($rank->min_qualification_level_id)?->level_order
            : null;
        $dbMaxOrder = $rank->max_qualification_level_id
            ? $levelsById->get($rank->max_qualification_level_id)?->level_order
            : null;

        $effectiveMinOrder = $dbMinOrder !== null
            ? (int) $dbMinOrder
            : match ($rankOrder) {
                1, 2, 3 => 9,
                4 => 8,
                default => null,
            };

        $effectiveMaxOrder = $dbMaxOrder !== null
            ? (int) $dbMaxOrder
            : ($rankOrder === 5 ? 8 : null);

        if ($effectiveMinOrder !== null && ($highestOrder === null || $highestOrder < $effectiveMinOrder)) {
            $requiredLabel = $effectiveMinOrder >= 9 ? 'دكتوراه / بورد' : 'ماجستير';
            $keySuffix = $rankOrder === 4 ? 'lecturer_qual' : 'rank_qual';
            $qualDisplay = $highestName ?? 'لا يوجد مؤهل مسجّل';
            $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:{$keySuffix}:{$empId}", $empId, $todayStr,
                "تعارض رتبة ({$rankName}) مع المؤهل ({$qualDisplay}): {$name}",
                "الرتبة تشترط مؤهل {$requiredLabel} على الأقل وفق الضوابط الأكاديمية."
            );
        }

        if ($effectiveMaxOrder !== null && $highestOrder !== null && $highestOrder > $effectiveMaxOrder) {
            $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:ta_phd:{$empId}", $empId, $todayStr,
                "تعارض رتبة ({$rankName}) مع حمل مؤهل ({$highestName}): {$name}",
                'معيد يحمل مؤهل دكتوراه/بورد؛ يُرجى مراجعة قرار تعديل وضعه الأكاديمي.'
            );
        }
    }

    /**
     * @param  array<int, array{source_key: string, employee_id: string, alert_type: string, due_date: string, title: string, summary: string}>  $candidates
     * @param  array<string, int>  $byType
     * @param  Collection<int, EmployeeQualification>  $qualifications
     */
    private function checkQualificationChronology(
        array &$candidates,
        array &$byType,
        string $empId,
        string $name,
        string $todayStr,
        Collection $qualifications,
    ): void {
        $coreQuals = $qualifications
            ->filter(function (EmployeeQualification $q): bool {
                $order = $q->level?->level_order;

                return $order !== null && $q->graduation_date !== null && in_array((int) $order, [6, 8, 9, 10, 11], true);
            })
            ->map(function (EmployeeQualification $q): array {
                $order = (int) $q->level->level_order;

                return [
                    'stage' => $order >= 9 ? 3 : ($order === 8 ? 2 : 1),
                    'name' => (string) $q->level->level_name_ar,
                    'date' => $q->graduation_date->copy()->startOfDay(),
                ];
            })
            ->values();

        foreach ($coreQuals as $lower) {
            foreach ($coreQuals as $higher) {
                if ($higher['stage'] > $lower['stage'] && $higher['date']->lt($lower['date'])) {
                    $this->push($candidates, $byType, Alert::TYPE_DATA_CONFLICT, "conflict:qual_order:{$empId}", $empId, $todayStr,
                        "تعارض تسلسل تواريخ المؤهلات ({$higher['name']} قبل {$lower['name']}): {$name}",
                        "تاريخ ({$higher['name']}): {$higher['date']->toDateString()} أسبق من تاريخ ({$lower['name']}): {$lower['date']->toDateString()}."
                    );

                    return;
                }
            }
        }
    }

    /**
     * @param  Collection<int, QualificationLevel>  $levelsById
     * @return array{order: int, name: string}|null
     */
    private function resolveHighestQualification(Employee $emp, Collection $levelsById): ?array
    {
        $best = null;

        foreach ($emp->qualifications as $qual) {
            $order = $qual->level?->level_order;
            if ($order === null) {
                continue;
            }
            $orderInt = (int) $order;
            if ($best === null || $orderInt > $best['order']) {
                $best = ['order' => $orderInt, 'name' => (string) $qual->level->level_name_ar];
            }
        }

        if ($emp->appointment_qual_level_id !== null) {
            $appLevel = $levelsById->get($emp->appointment_qual_level_id);
            if ($appLevel !== null && $appLevel->level_order !== null) {
                $appOrder = (int) $appLevel->level_order;
                if ($best === null || $appOrder > $best['order']) {
                    $best = ['order' => $appOrder, 'name' => (string) $appLevel->level_name_ar];
                }
            }
        }

        return $best;
    }

    private function hasEndedServiceStatus(Employee $emp): bool
    {
        if ($emp->hourlyContractor !== null) {
            return false;
        }

        $latestPrimary = $emp->employmentRecords
            ->where('is_primary', true)
            ->sortByDesc(fn ($r) => $r->start_date?->toDateString() ?? '')
            ->first();

        if ($latestPrimary === null) {
            return false;
        }

        $statusName = (string) ($latestPrimary->employmentStatus?->status_name_ar ?? '');

        return in_array($statusName, self::INACTIVE_EMPLOYMENT_STATUSES, true);
    }

    /**
     * @param  array<int, array{source_key: string, employee_id: string, alert_type: string, due_date: string, title: string, summary: string}>  $candidates
     * @param  array<string, int>  $byType
     */
    private function push(
        array &$candidates,
        array &$byType,
        string $alertType,
        string $sourceKey,
        string $empId,
        string $dueDate,
        string $title,
        string $summary,
    ): void {
        $candidates[] = [
            'source_key' => $sourceKey,
            'employee_id' => $empId,
            'alert_type' => $alertType,
            'due_date' => $dueDate,
            'title' => Str::limit($title, 250, '…'),
            'summary' => $summary,
        ];
        $byType[$alertType] = ($byType[$alertType] ?? 0) + 1;
    }
}
