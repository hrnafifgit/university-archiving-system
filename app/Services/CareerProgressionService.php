<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AdministrativeGradeHistory;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\JobGrade;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\QualificationLevel;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Service handling career progression validation for academic ranks, administrative grades, and qualifications.
 */
class CareerProgressionService
{
    /**
     * Validate assigning or updating an academic rank in an employee's career progression.
     */
    public function validateAcademicRankAssignment(
        Employee $employee,
        string $newRankId,
        string $startDate,
        bool $isCurrent = true,
        ?string $ignoreHistoryId = null
    ): ?string {
        $newRank = AcademicRank::findOrFail($newRankId);

        $dupQuery = AcademicRankHistory::where('employee_id', $employee->employee_id)
            ->where('academic_rank_id', $newRankId);
        if ($ignoreHistoryId !== null) {
            $ignoreParts = explode('|', $ignoreHistoryId, 2);
            $dupQuery->where(function ($q) use ($ignoreParts) {
                $q->where('academic_rank_id', '!=', $ignoreParts[0]);
                if (! empty($ignoreParts[1])) {
                    $q->orWhereDate('start_date', '!=', $ignoreParts[1]);
                }
            });
        }
        if ($dupQuery->exists()) {
            return 'الموظف حصل على هذه الرتبة العلمية مسبقاً ولا يمكن منحها له مرة أخرى.';
        }

        if ($ignoreHistoryId !== null) {
            if ($isCurrent) {
                $ignoreParts = explode('|', $ignoreHistoryId, 2);
                $higherHeld = AcademicRankHistory::query()
                    ->join('academic_ranks', 'academic_rank_histories.academic_rank_id', '=', 'academic_ranks.academic_rank_id')
                    ->where('academic_rank_histories.employee_id', $employee->employee_id)
                    ->where(function ($q) use ($ignoreParts) {
                        $q->where('academic_rank_histories.academic_rank_id', '!=', $ignoreParts[0]);
                        if (! empty($ignoreParts[1])) {
                            $q->orWhereDate('academic_rank_histories.start_date', '!=', $ignoreParts[1]);
                        }
                    })
                    ->where('academic_ranks.rank_order', '<', $newRank->rank_order)
                    ->value('academic_ranks.rank_name_ar');

                if ($higherHeld !== null) {
                    return "لا يمكن أن تكون الرتبة الحالية أدنى من رتبة سابقة حصل عليها الموظف ({$higherHeld}).";
                }
            }
        } else {
            $currentHistory = AcademicRankHistory::with('academicRank')
                ->where('employee_id', $employee->employee_id)
                ->orderByDesc('start_date')
                ->first();

            $highestHistory = $currentHistory
                ?? AcademicRankHistory::query()
                    ->join('academic_ranks', 'academic_rank_histories.academic_rank_id', '=', 'academic_ranks.academic_rank_id')
                    ->where('academic_rank_histories.employee_id', $employee->employee_id)
                    ->orderBy('academic_ranks.rank_order')
                    ->select('academic_rank_histories.*')
                    ->with('academicRank')
                    ->first();

            if ($highestHistory && $highestHistory->academicRank) {
                $currentRank = $highestHistory->academicRank;
                $currentOrder = (int) $currentRank->rank_order;
                $newOrder = (int) $newRank->rank_order;

                if ($newOrder >= $currentOrder) {
                    return "لا يمكن خفض الرتبة العلمية أو إعادتها؛ الرتبة الحالية هي ({$currentRank->rank_name_ar}).";
                }

                $nextRank = AcademicRank::where('rank_order', '<', $currentOrder)
                    ->orderByDesc('rank_order')
                    ->first();

                if ($nextRank && $newOrder !== (int) $nextRank->rank_order) {
                    return "لا يمكن تخطي الرتب العلمية؛ الترقية التالية المتاحة بعد ({$currentRank->rank_name_ar}) هي ({$nextRank->rank_name_ar}).";
                }

                if ($isCurrent && $highestHistory->start_date && $startDate < $highestHistory->start_date->toDateString()) {
                    return "تاريخ بدء الرتبة الجديدة ({$startDate}) لا يمكن أن يسبق تاريخ بدء الرتبة الحالية ({$highestHistory->start_date->toDateString()}).";
                }
            }
        }

        // التحقق من توافق الرتبة مع أعلى مؤهل علمي للموظف (مقروء من academic_ranks.min_qualification_level_id)
        $highestQual = EmployeeQualification::with('level')
            ->where('employee_id', $employee->employee_id)
            ->get()
            ->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))
            ->first();
        $effectiveLevel = $highestQual?->level ?? $employee->appointmentQualLevel;
        if ($effectiveLevel) {
            $compatError = $this->validateRankQualificationCompatibility($newRank, $effectiveLevel);
            if ($compatError !== null) {
                return $compatError;
            }
        }

        return null;
    }

    /**
     * Describe allowed and held academic ranks for UI selection hints.
     *
     * @return array{held_ids: array<int, string>, allowed_ids: array<int, string>, current_rank: ?AcademicRank, next_rank: ?AcademicRank}
     */
    public function rankSelectionMetaFor(Employee $employee): array
    {
        $histories = AcademicRankHistory::with('academicRank')
            ->where('employee_id', $employee->employee_id)
            ->get();

        $heldIds = $histories->pluck('academic_rank_id')->map(fn ($id) => (string) $id)->all();

        $currentHistory = $histories->sortByDesc('start_date')->first()
            ?? $histories->sortBy(fn ($h) => $h->academicRank?->rank_order ?? 999)->first();

        $currentRank = $currentHistory?->academicRank;
        $nextRank = null;

        if ($currentRank) {
            $nextRank = AcademicRank::where('rank_order', '<', $currentRank->rank_order)
                ->orderByDesc('rank_order')
                ->first();
            $allowedIds = $nextRank ? [(string) $nextRank->academic_rank_id] : [];
        } else {
            $allowedIds = AcademicRank::query()
                ->orderBy('rank_order')
                ->pluck('academic_rank_id')
                ->map(fn ($id) => (string) $id)
                ->all();
        }

        return [
            'held_ids' => $heldIds,
            'allowed_ids' => $allowedIds,
            'current_rank' => $currentRank,
            'next_rank' => $nextRank,
        ];
    }

    /**
     * Validate compatibility between academic rank and qualification level.
     * Prevents illogical combinations such as Doctorate holders appointed as Teaching Assistants (معيد)
     * or Bachelor holders appointed as Assistant Professors/Professors.
     *
     * @return string|null Error message if incompatible, null if valid.
     */
    public function validateRankQualificationCompatibility(
        AcademicRank|string $rank,
        QualificationLevel|int|string|null $qualificationLevel
    ): ?string {
        if (! $qualificationLevel) {
            return null;
        }

        $academicRank = $rank instanceof AcademicRank
            ? $rank
            : AcademicRank::find($rank);

        if (! $academicRank) {
            return null;
        }

        $qualLevel = $qualificationLevel instanceof QualificationLevel
            ? $qualificationLevel
            : QualificationLevel::find($qualificationLevel);

        if (! $qualLevel) {
            return null;
        }

        $rankOrder = (int) $academicRank->rank_order;
        $levelOrder = (int) $qualLevel->level_order;
        $rankName = $academicRank->rank_name_ar;
        $qualName = $qualLevel->level_name_ar;

        // القراءة الديناميكية من جدول academic_ranks.min_qualification_level_id
        if ($academicRank->min_qualification_level_id) {
            $minRequired = QualificationLevel::find($academicRank->min_qualification_level_id);
            if ($minRequired && $levelOrder < (int) $minRequired->level_order) {
                return "رتبة ({$rankName}) تشترط الحصول على مؤهل ({$minRequired->level_name_ar}) على الأقل، والمؤهل الحالي هو ({$qualName}).";
            }
        }

        $isDoctorate = $levelOrder >= 9;
        $isMaster = $levelOrder === 8;
        $isBachelor = $levelOrder === 6;

        if ($this->isQualificationBelowBachelor($qualLevel)) {
            return "لا يمكن تسجيل الكادر في المسار الأكاديمي بمؤهل أقل من البكالوريوس (المؤهل المحدد: {$qualName}).";
        }

        if ($isDoctorate) {
            if ($rankOrder === 5 || str_contains($rankName, 'معيد')) {
                return "تضارب غير منطقي في البيانات: لا يمكن تعيين حامل مؤهل ({$qualName}) برتبة (معيد)؛ رتبة معيد مخصصة لحملة البكالوريوس، والرتبة المستحقة لحملة الدكتوراه هي (أستاذ مساعد) فما فوق.";
            }
            if ($rankOrder === 4 || $rankName === 'مدرس') {
                return "تضارب في البيانات: لا يمكن تعيين حامل مؤهل ({$qualName}) برتبة (مدرس)؛ الرتبة المستحقة لحملة الدكتوراه هي (أستاذ مساعد) فما فوق.";
            }
        }

        if ($isBachelor) {
            if ($rankOrder > 0 && $rankOrder <= 3) {
                return "تضارب في المؤهل والرتبة: لا يمكن منح رتبة ({$rankName}) لحامل مؤهل البكالوريوس؛ رتب أعضاء هيئة التدريس تشترط الحصول على درجة الدكتوراه والتدرج العلمي.";
            }
            if ($rankOrder === 4 || $rankName === 'مدرس') {
                return "تضارب في المؤهل والرتبة: رتبة (مدرس) تشترط الحصول على درجة الماجستير على الأقل، والمؤهل الحالي هو ({$qualName}).";
            }
        }

        if ($isMaster) {
            if ($rankOrder > 0 && $rankOrder <= 3) {
                return "تضارب في المؤهل والرتبة: لا يمكن منح رتبة ({$rankName}) لحامل مؤهل الماجستير؛ رتب أعضاء هيئة التدريس تشترط الحصول على درجة الدكتوراه.";
            }
        }

        return null;
    }

    /**
     * Check whether a qualification level represents a degree below Bachelor's.
     */
    public function isQualificationBelowBachelor(QualificationLevel $qualLevel): bool
    {
        return $qualLevel->level_order === null || (int) $qualLevel->level_order < 6;
    }

    /**
     * التحقق من ملاءمة مسار المستوى العلمي (أكاديمي / إداري / مشترك) لتصنيف الكادر.
     */
    public function validateQualificationTrackForStaff(
        QualificationLevel $level,
        ?string $staffType,
        ?string $jobClassification = null
    ): ?string {
        if (! $level->isAllowedForStaff($staffType, $jobClassification)) {
            return "المستوى العلمي ({$level->level_name_ar}) مخصص للكادر الإداري فقط ولا يمكن إسناده لكادر في المسار الأكاديمي.";
        }

        return null;
    }

    /**
     * التحقق من إمكانية إسناد أو تعديل مؤهل لموظف مع بقاء جميع متطلبات المؤهلات الأعلى مستوفاة.
     *
     * @param  iterable<EmployeeQualification>  $otherQualifications
     */
    private function findBrokenDependentQualification(
        iterable $otherQualifications,
        QualificationLevel $oldLevel,
        ?QualificationLevel $replacementLevel = null
    ): ?string {
        if ($oldLevel->level_order === null) {
            return null;
        }

        $prereqIds = collect($otherQualifications)
            ->map(fn ($row) => $row->level?->prerequisite_level_id)
            ->filter()
            ->unique()
            ->values()
            ->all();
        if ($prereqIds === []) {
            return null;
        }

        $prereqLevels = QualificationLevel::whereIn('qualification_level_id', $prereqIds)
            ->get()
            ->keyBy('qualification_level_id');

        foreach ($otherQualifications as $dep) {
            $depLevel = $dep->level;
            if (! $depLevel || $depLevel->level_order === null || ! $depLevel->prerequisite_level_id) {
                continue;
            }
            $preLevel = $prereqLevels->get($depLevel->prerequisite_level_id);
            if (! $preLevel || $preLevel->level_order === null) {
                continue;
            }

            $oldSatisfied = $oldLevel->level_order >= $preLevel->level_order && $oldLevel->level_order < $depLevel->level_order;
            if (! $oldSatisfied) {
                continue;
            }

            $replacementSatisfies = $replacementLevel !== null
                && $replacementLevel->level_order !== null
                && $replacementLevel->level_order >= $preLevel->level_order
                && $replacementLevel->level_order < $depLevel->level_order;
            if ($replacementSatisfies) {
                continue;
            }

            $hasAlternative = false;
            foreach ($otherQualifications as $alt) {
                if ($alt->qualification_id === $dep->qualification_id) {
                    continue;
                }
                $altOrder = $alt->level?->level_order;
                if ($altOrder !== null && $altOrder >= $preLevel->level_order && $altOrder < $depLevel->level_order) {
                    $hasAlternative = true;
                    break;
                }
            }

            if (! $hasAlternative) {
                return $depLevel->level_name_ar;
            }
        }

        return null;
    }

    /**
     * التحقق من إمكانية حذف مؤهل قائم دون كسر متطلب مؤهل أعلى لنفس الموظف.
     */
    public function validateQualificationDeletion(Employee $employee, EmployeeQualification $qualification): ?string
    {
        $qualification->loadMissing('level');
        $oldLevel = $qualification->level;
        if (! $oldLevel || $oldLevel->level_order === null) {
            return null;
        }

        $others = EmployeeQualification::with('level')
            ->where('employee_id', $employee->employee_id)
            ->where('qualification_id', '!=', $qualification->qualification_id)
            ->get();

        $dependentName = $this->findBrokenDependentQualification($others, $oldLevel, null);
        if ($dependentName !== null) {
            return "لا يمكن حذف مؤهل ({$oldLevel->level_name_ar}) لوجود مؤهل أعلى يعتمد عليه ({$dependentName}).";
        }

        return null;
    }

    /**
     * التحقق من حزمة مؤهلات مدخلة دفعة واحدة في نموذج إضافة/تعديل الكادر.
     *
     * @param  array<int|string, array<string, mixed>>  $qualifications
     * @return array<string, string>
     */
    public function validateQualificationBatch(
        array $qualifications,
        ?string $staffType,
        ?string $jobClassification = null,
        ?Employee $existingEmployee = null
    ): array {
        $errors = [];
        $rows = [];
        foreach ($qualifications as $idx => $q) {
            if (! is_array($q) || empty($q['qualification_level_id'])) {
                continue;
            }
            $rows[$idx] = [
                'level_id' => (int) $q['qualification_level_id'],
                'graduation_date' => ! empty($q['graduation_date']) ? trim((string) $q['graduation_date']) : null,
            ];
        }

        if ($rows === []) {
            return [];
        }

        $levelIds = collect($rows)->pluck('level_id')->unique()->values()->all();
        $levels = QualificationLevel::whereIn('qualification_level_id', $levelIds)->get()->keyBy('qualification_level_id');

        $prereqIds = $levels->pluck('prerequisite_level_id')->filter()->unique()->values()->all();
        if ($prereqIds !== []) {
            $missingPrereqs = QualificationLevel::whereIn('qualification_level_id', $prereqIds)->get()->keyBy('qualification_level_id');
            foreach ($missingPrereqs as $pid => $plvl) {
                $levels->put($pid, $plvl);
            }
        }

        // الاحتفاظ بالمؤهلات القائمة التي لم تُحذف? عند التعديل نتحقق من القائمة المرسلة كاملة + أي مؤهل حالي غير مرسل
        $orderedSubmittedOrders = collect($rows)
            ->map(fn ($r) => $levels->get($r['level_id'])?->level_order)
            ->filter(fn ($order) => $order !== null)
            ->map(fn ($order) => (int) $order)
            ->all();

        foreach ($rows as $idx => $row) {
            $level = $levels->get($row['level_id']);
            if (! $level) {
                continue;
            }

            // 1. توافق المسار (أكاديمي لا يقبل مؤهلاً إدارياً صرفاً)
            $trackError = $this->validateQualificationTrackForStaff($level, $staffType, $jobClassification);
            if ($trackError !== null) {
                $errors["qualifications.{$idx}.qualification_level_id"] = $trackError;

                continue;
            }

            // 2. المتطلب السابق المرن (>=) فقط للمستويات المرتبة (level_order IS NOT NULL)
            if ($level->level_order !== null && $level->prerequisite_level_id !== null) {
                $preLevel = $levels->get($level->prerequisite_level_id);
                if ($preLevel && $preLevel->level_order !== null) {
                    $satisfied = false;
                    foreach ($orderedSubmittedOrders as $order) {
                        if ($order >= $preLevel->level_order && $order < $level->level_order) {
                            $satisfied = true;
                            break;
                        }
                    }
                    if (! $satisfied) {
                        $errors["qualifications.{$idx}.qualification_level_id"] = "لا يمكن تسجيل مؤهل ({$level->level_name_ar}) قبل تسجيل المؤهل المتطلب له ({$preLevel->level_name_ar} على الأقل).";

                        continue;
                    }
                }
            }

            // 3. التسلسل الزمني لتواريخ التخرج فقط بين المستويات المرتبة
            if ($level->level_order !== null && $row['graduation_date'] !== null) {
                foreach ($rows as $otherIdx => $otherRow) {
                    if ($otherIdx === $idx || $otherRow['graduation_date'] === null) {
                        continue;
                    }
                    $otherLevel = $levels->get($otherRow['level_id']);
                    if (! $otherLevel || $otherLevel->level_order === null) {
                        continue;
                    }
                    if ($otherLevel->level_order < $level->level_order && $row['graduation_date'] < $otherRow['graduation_date']) {
                        $errors["qualifications.{$idx}.graduation_date"] = "تاريخ تخرج ({$level->level_name_ar}: {$row['graduation_date']}) لا يمكن أن يسبق تاريخ تخرج ({$otherLevel->level_name_ar}: {$otherRow['graduation_date']}).";
                        break;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Validate administrative grade assignment (no duplicate, no demotion for G-codes, chronological start).
     */
    public function validateAdminGradeAssignment(
        Employee $employee,
        string $newGradeId,
        string $startDate,
        bool $isCurrent = true,
        ?string $ignoreHistoryId = null
    ): ?string {
        $newGrade = JobGrade::findOrFail($newGradeId);

        $dup = AdministrativeGradeHistory::where('employee_id', $employee->employee_id)
            ->where('job_grade_id', $newGradeId);
        if ($ignoreHistoryId !== null) {
            $ignoreParts = explode('|', $ignoreHistoryId, 2);
            $dup->where(function ($q) use ($ignoreParts) {
                $q->where('job_grade_id', '!=', $ignoreParts[0]);
                if (! empty($ignoreParts[1])) {
                    $q->orWhereDate('start_date', '!=', $ignoreParts[1]);
                }
            });
        }
        if ($dup->exists()) {
            return 'الدرجة الوظيفية/الإدارية مسجلة للموظف مسبقاً ولا يمكن تكرارها.';
        }

        $current = AdministrativeGradeHistory::with('jobGrade')
            ->where('employee_id', $employee->employee_id)
            ->orderByDesc('start_date')
            ->first();

        if ($current && $current->jobGrade) {
            if (
                preg_match('/^G(\d+)$/i', (string) $newGrade->grade_code, $mNew)
                && preg_match('/^G(\d+)$/i', (string) $current->jobGrade->grade_code, $mCurr)
            ) {
                $newNum = (int) $mNew[1];
                $currNum = (int) $mCurr[1];
                if ($newNum >= $currNum) {
                    return "لا يمكن خفض الدرجة الإدارية من ({$current->jobGrade->grade_name_ar}) إلى ({$newGrade->grade_name_ar}).";
                }
            }

            if ($isCurrent && $current->start_date && $startDate < $current->start_date->toDateString()) {
                return "تاريخ بدء الدرجة الجديدة ({$startDate}) لا يمكن أن يسبق تاريخ بدء الدرجة الحالية ({$current->start_date->toDateString()}).";
            }
        }

        return null;
    }

    /**
     * Validate qualification addition or update (prerequisite degree, chronology, min graduation age, no duplicates).
     */
    public function validateQualificationRules(
        Employee $employee,
        int $levelId,
        ?string $specializationId = null,
        ?string $universityId = null,
        ?string $ignoreQualId = null,
        ?string $graduationDate = null,
    ): ?string {
        $newLevel = QualificationLevel::findOrFail($levelId);

        $existing = EmployeeQualification::with('level')
            ->where('employee_id', $employee->employee_id)
            ->when($ignoreQualId !== null, fn ($q) => $q->where('qualification_id', '!=', $ignoreQualId))
            ->get();

        foreach ($existing as $row) {
            if ((int) $row->qualification_level_id === $levelId
                && (string) ($row->specialization_id ?? '') === (string) ($specializationId ?? '')
                && (string) ($row->university_id ?? '') === (string) ($universityId ?? '')) {
                return 'هذا المؤهل بنفس المستوى العلمي والتخصص والجامعة مسجل للموظف مسبقاً.';
            }
        }

        if ($employee->date_of_birth && $graduationDate) {
            $ageAtGrad = $employee->date_of_birth->diffInYears(Carbon::parse($graduationDate), false);
            $minAge = 15;
            if ($ageAtGrad < $minAge) {
                return "عمر الموظف عند التخرج ({$ageAtGrad} سنة) أقل من الحد الأدنى المسموح ({$minAge} سنة).";
            }
        }

        // التحقق من توافق مسار المستوى العلمي مع مسار الموظف (منع إسناد مستوى إداري صرف لكادر أكاديمي)
        $empStaffType = $employee->isAcademic() && ! $employee->isAdministrative()
            ? 'academic'
            : ($employee->isHourly() ? 'hourly' : ($employee->isAdministrative() ? 'administrative' : 'dual'));
        $empJobClass = $employee->isHourly() ? $employee->hourlyContractor?->job_classification : null;
        $trackError = $this->validateQualificationTrackForStaff($newLevel, $empStaffType, $empJobClass);
        if ($trackError !== null) {
            return $trackError;
        }

        // التحقق المرن (>=) من المؤهل المتطلب فقط للمستويات المرتبة (level_order IS NOT NULL)
        if ($newLevel->level_order !== null && $newLevel->prerequisite_level_id !== null) {
            $prereqLevel = QualificationLevel::find($newLevel->prerequisite_level_id);
            if ($prereqLevel && $prereqLevel->level_order !== null) {
                $hasPrereq = $existing->contains(function ($row) use ($prereqLevel, $newLevel) {
                    $rowOrder = $row->level?->level_order;

                    return $rowOrder !== null
                        && (int) $rowOrder >= (int) $prereqLevel->level_order
                        && (int) $rowOrder < (int) $newLevel->level_order;
                });

                if (! $hasPrereq) {
                    return "لا يمكن منح مؤهل ({$newLevel->level_name_ar}) قبل تسجيل المؤهل المتطلب له ({$prereqLevel->level_name_ar} على الأقل).";
                }
            }
        }

        // عند تعديل مؤهل قائم: التحقق من عدم كسر متطلب مؤهل أعلى لنفس الموظف
        if ($ignoreQualId !== null) {
            $oldQual = EmployeeQualification::with('level')->where('qualification_id', $ignoreQualId)->first();
            if ($oldQual && $oldQual->level && (int) $oldQual->qualification_level_id !== $levelId) {
                $dependentName = $this->findBrokenDependentQualification($existing, $oldQual->level, $newLevel);
                if ($dependentName !== null) {
                    return "لا يمكن تغيير مؤهل ({$oldQual->level->level_name_ar}) لأن مؤهل ({$dependentName}) للموظف يعتمد عليه كمتطلب سابق.";
                }
            }
        }

        // التحقق من التسلسل الزمني لتواريخ التخرج فقط بين المستويات المرتبة
        if ($graduationDate && $newLevel->level_order !== null) {
            foreach ($existing as $row) {
                if (! $row->level || $row->level->level_order === null || ! $row->graduation_date) {
                    continue;
                }
                $rowGrad = $row->graduation_date->toDateString();
                if ((int) $row->level->level_order < (int) $newLevel->level_order && $graduationDate < $rowGrad) {
                    return "تاريخ تخرج ({$newLevel->level_name_ar}: {$graduationDate}) لا يمكن أن يسبق تاريخ تخرج ({$row->level->level_name_ar}: {$rowGrad}).";
                }
                if ((int) $row->level->level_order > (int) $newLevel->level_order && $graduationDate > $rowGrad) {
                    return "تاريخ تخرج ({$newLevel->level_name_ar}: {$graduationDate}) لا يمكن أن يتأخر عن تاريخ تخرج ({$row->level->level_name_ar}: {$rowGrad}).";
                }
            }
        }

        return null;
    }

    /**
     * التحقق من تفرد المناصب القيادية وملاءمتها لنوع الوحدة من جدول job_titles (الخيار الأول: منع صريح).
     */
    public function validateLeadershipTitleAssignment(
        ?Employee $employee,
        ?string $jobTitleId,
        ?string $unitId = null,
        bool $isPrimary = true,
        ?string $endDate = null
    ): ?string {
        if (! $jobTitleId || ! $isPrimary || ! empty($endDate)) {
            return null;
        }

        $jobTitle = JobTitle::find($jobTitleId);
        if (! $jobTitle) {
            return null;
        }

        $targetUnitId = $unitId ?: ($employee
            ? EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                ->where('is_primary_unit', true)
                ->orderByDesc('start_date')
                ->value('organizational_unit_id')
            : null);

        if (! $targetUnitId) {
            return null;
        }

        $unit = OrganizationalUnit::find($targetUnitId);
        if (! $unit) {
            return null;
        }

        $allowedUnitTypeIds = is_string($jobTitle->allowed_unit_type_ids)
            ? json_decode($jobTitle->allowed_unit_type_ids, true)
            : $jobTitle->allowed_unit_type_ids;
        $allowedIds = is_array($allowedUnitTypeIds)
            ? array_values(array_map('intval', array_filter($allowedUnitTypeIds, fn ($v): bool => is_numeric($v))))
            : [];

        if (! empty($allowedIds) && $unit->unit_type_id && ! in_array((int) $unit->unit_type_id, $allowedIds, true)) {
            return "المسمى الوظيفي ({$jobTitle->title_name_ar}) لا يتوافق مع مستوى الوحدة التنظيمية ({$unit->unit_name_ar}).";
        }

        if ($jobTitle->is_unique_per_unit) {
            $conflictName = DB::table('employment_records as er')
                ->join('employees as e', 'e.employee_id', '=', 'er.employee_id')
                ->join('employee_organizational_units as eou', 'eou.employee_id', '=', 'er.employee_id')
                ->where('er.job_title_id', $jobTitleId)
                ->where('er.is_primary', true)
                ->whereNull('er.end_date')
                ->when($employee !== null, fn ($q) => $q->where('er.employee_id', '!=', $employee->employee_id))
                ->where('eou.organizational_unit_id', $targetUnitId)
                ->where('eou.is_primary_unit', true)
                ->value('e.full_name_ar');

            if ($conflictName !== null) {
                return "يوجد حالياً شاغل نشط لمنصب ({$jobTitle->title_name_ar}) في ({$unit->unit_name_ar}) وهو ({$conflictName})؛ يجب إنهاء تكليفه أولاً.";
            }
        }

        return null;
    }

    /**
     * الحد الأدنى للعمر القانوني بحسب التصنيف الوظيفي (20 سنة للأكاديمي، 18 للإداري).
     */
    public function minLegalAgeForStaff(?string $staffType, ?string $jobClassification = null): int
    {
        if (in_array($staffType, ['academic', 'dual'], true)) {
            return 20;
        }

        if ($staffType === 'hourly' && StaffConstants::normalizeHourlyClassification($jobClassification) === 'academic') {
            return 20;
        }

        return 18;
    }

    /**
     * التحقق من السن القانوني الحالي وعند التعيين (>= 18 للإداري، >= 20 للأكاديمي) وسلامة تاريخ الميلاد.
     */
    public function validateAppointmentAge(?string $dateOfBirth, ?string $firstAppointmentDate, int $minAge = 18): ?string
    {
        if (! $dateOfBirth) {
            return null;
        }

        try {
            $dob = Carbon::createFromFormat('Y-m-d', trim($dateOfBirth));
        } catch (\Throwable) {
            return 'صيغة تاريخ الميلاد غير صالحة أو ناقصة؛ يرجى إدخال تاريخ كامل بصيغة سنة-شهر-يوم.';
        }

        if ($dob === false) {
            return 'صيغة تاريخ الميلاد غير صالحة أو ناقصة.';
        }

        $dob->startOfDay();
        if ($dob->lt(Carbon::create(1925, 1, 1))) {
            return 'تاريخ الميلاد غير منطقي (يجب أن يكون من عام 1925 فما بعد).';
        }
        if ($dob->isToday() || $dob->isFuture()) {
            return 'تاريخ الميلاد لا يمكن أن يكون اليوم أو في المستقبل.';
        }

        $currentAge = $dob->diffInYears(now()->startOfDay(), false);
        if ($currentAge < $minAge) {
            return "العمر الحالي للكادر ({$currentAge} سنة) أقل من الحد الأدنى المسموح ({$minAge} سنة).";
        }

        if ($firstAppointmentDate) {
            try {
                $appt = Carbon::createFromFormat('Y-m-d', trim($firstAppointmentDate));
            } catch (\Throwable) {
                return 'صيغة تاريخ التعيين غير صالحة أو ناقصة.';
            }
            if ($appt === false || $appt->lt(Carbon::create(1950, 1, 1))) {
                return 'تاريخ التعيين غير منطقي (يجب أن يكون بصيغة صحيحة ومن عام 1950 فما بعد).';
            }
            $appt->startOfDay();
            if ($appt->lte($dob)) {
                return 'تاريخ التعيين لا يمكن أن يسبق أو يساوي تاريخ الميلاد.';
            }
            if ($dob->diffInYears($appt, false) < $minAge) {
                return "لا يمكن أن يقل عمر الموظف عند تاريخ التعيين عن {$minAge} سنة.";
            }
        }

        return null;
    }

    /**
     * Ensure an employee retains a valid highest qualification flag after deleting one.
     */
    public function syncHighestQualificationOnDelete(Employee $employee): void
    {
        // Derived dynamically via EmployeeQualification::scopeHighest() and is_highest_qualification accessor.
    }
}
