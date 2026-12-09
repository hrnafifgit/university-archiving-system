<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AdministrativeGradeHistory;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\JobGrade;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Models\UnitType;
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
            $dupQuery->where('rank_history_id', '!=', $ignoreHistoryId);
        }
        if ($dupQuery->exists()) {
            return 'الموظف حصل على هذه الرتبة العلمية مسبقاً ولا يمكن منحها له مرة أخرى.';
        }

        if ($ignoreHistoryId !== null) {
            if ($isCurrent) {
                $higherHeld = AcademicRankHistory::query()
                    ->join('academic_ranks', 'academic_rank_histories.academic_rank_id', '=', 'academic_ranks.academic_rank_id')
                    ->where('academic_rank_histories.employee_id', $employee->employee_id)
                    ->where('academic_rank_histories.rank_history_id', '!=', $ignoreHistoryId)
                    ->where('academic_ranks.rank_order', '<', $newRank->rank_order)
                    ->value('academic_ranks.rank_name_ar');

                if ($higherHeld !== null) {
                    return "لا يمكن أن تكون الرتبة الحالية أدنى من رتبة سابقة حصل عليها الموظف ({$higherHeld}).";
                }
            }
        } else {
            $currentHistory = AcademicRankHistory::with('academicRank')
                ->where('employee_id', $employee->employee_id)
                ->where('is_current', true)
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
            } elseif (! $newRank->is_entry_rank && AcademicRank::where('is_entry_rank', true)->exists()) {
                return "لا يمكن منح رتبة ({$newRank->rank_name_ar}) كرتبة أولية مباشرة دون التدرج في الرتب العلمية السابقة.";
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

        $currentHistory = $histories->firstWhere('is_current', true)
            ?? $histories->sortBy(fn ($h) => $h->academicRank?->rank_order ?? 999)->first();

        $currentRank = $currentHistory?->academicRank;
        $nextRank = null;

        if ($currentRank) {
            $nextRank = AcademicRank::where('rank_order', '<', $currentRank->rank_order)
                ->orderByDesc('rank_order')
                ->first();
            $allowedIds = $nextRank ? [(string) $nextRank->academic_rank_id] : [];
        } else {
            $hasEntryRanks = AcademicRank::where('is_entry_rank', true)->exists();
            $allowedIds = AcademicRank::query()
                ->when($hasEntryRanks, fn ($q) => $q->where('is_entry_rank', true))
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

        $rankCode = strtoupper(trim((string) $academicRank->rank_code));
        $levelCode = strtoupper(trim((string) $qualLevel->level_code));
        $levelOrder = (int) $qualLevel->level_order;
        $rankName = $academicRank->rank_name_ar ?: $rankCode;
        $qualName = $qualLevel->level_name_ar ?: $levelCode;

        // القراءة الديناميكية من جدول academic_ranks.min_qualification_level_id
        if ($academicRank->min_qualification_level_id) {
            $minRequired = QualificationLevel::find($academicRank->min_qualification_level_id);
            if ($minRequired && $levelOrder < (int) $minRequired->level_order) {
                return "رتبة ({$rankName}) تشترط الحصول على مؤهل ({$minRequired->level_name_ar}) على الأقل، والمؤهل الحالي هو ({$qualName}).";
            }
        }

        $isDoctorate = in_array($levelCode, ['DOCTORATE', 'PROF_DOCTORATE', 'BOARD', 'PHD'], true) || $levelOrder >= 9;
        $isMaster = in_array($levelCode, ['MASTER', 'MSC'], true) || $levelOrder === 8;
        $isBachelor = $levelCode === 'BACHELOR' || $levelOrder === 6;

        if ($this->isQualificationBelowBachelor($qualLevel)) {
            return "لا يمكن تسجيل الكادر في المسار الأكاديمي بمؤهل أقل من البكالوريوس (المؤهل المحدد: {$qualName}).";
        }

        if ($isDoctorate) {
            if ($rankCode === 'TEACHING_ASST') {
                return "تضارب غير منطقي في البيانات: لا يمكن تعيين حامل مؤهل ({$qualName}) برتبة (معيد)؛ رتبة معيد مخصصة لحملة البكالوريوس، والرتبة المستحقة لحملة الدكتوراه هي (أستاذ مساعد) فما فوق.";
            }
            if ($rankCode === 'LECTURER') {
                return "تضارب في البيانات: لا يمكن تعيين حامل مؤهل ({$qualName}) برتبة (مدرس)؛ الرتبة المستحقة لحملة الدكتوراه هي (أستاذ مساعد) فما فوق.";
            }
        }

        if ($isBachelor) {
            if (in_array($rankCode, ['PROF', 'ASSOC_PROF', 'ASST_PROF'], true)) {
                return "تضارب في المؤهل والرتبة: لا يمكن منح رتبة ({$rankName}) لحامل مؤهل البكالوريوس؛ رتب أعضاء هيئة التدريس تشترط الحصول على درجة الدكتوراه والتدرج العلمي.";
            }
            if ($rankCode === 'LECTURER') {
                return "تضارب في المؤهل والرتبة: رتبة (مدرس) تشترط الحصول على درجة الماجستير على الأقل، والمؤهل الحالي هو ({$qualName}).";
            }
        }

        if ($isMaster) {
            if (in_array($rankCode, ['PROF', 'ASSOC_PROF', 'ASST_PROF'], true)) {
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
        $levelCode = strtoupper(trim((string) $qualLevel->level_code));
        $levelOrder = (int) $qualLevel->level_order;

        if (in_array($levelCode, ['DOCTORATE', 'PROF_DOCTORATE', 'BOARD', 'PHD', 'MASTER', 'MSC', 'HIGHER_DIPLOMA', 'BACHELOR'], true)) {
            return false;
        }

        if (str_starts_with($levelCode, 'MSC-') || str_starts_with($levelCode, 'PHD-')) {
            return false;
        }

        return $levelOrder < 6;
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
            $dup->where('admin_grade_history_id', '!=', $ignoreHistoryId);
        }
        if ($dup->exists()) {
            return 'الدرجة الوظيفية/الإدارية مسجلة للموظف مسبقاً ولا يمكن تكرارها.';
        }

        $current = AdministrativeGradeHistory::with('jobGrade')
            ->where('employee_id', $employee->employee_id)
            ->where('is_current', true)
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
        string $degreeTitle,
        bool $isHighest,
        ?string $ignoreQualId = null,
        ?string $graduationDate = null,
        ?string $awardDate = null
    ): ?string {
        $newLevel = QualificationLevel::findOrFail($levelId);
        $normalizedTitle = mb_strtolower(trim($degreeTitle));

        $existing = EmployeeQualification::with('level')
            ->where('employee_id', $employee->employee_id)
            ->when($ignoreQualId !== null, fn ($q) => $q->where('qualification_id', '!=', $ignoreQualId))
            ->get();

        foreach ($existing as $row) {
            if ((int) $row->qualification_level_id === $levelId
                && mb_strtolower(trim((string) $row->degree_title)) === $normalizedTitle) {
                return 'هذا المؤهل بنفس المستوى العلمي والمسمى مسجل للموظف مسبقاً.';
            }
        }

        if ($awardDate && $graduationDate && $awardDate < $graduationDate) {
            return 'تاريخ منح الشهادة لا يمكن أن يسبق تاريخ التخرج.';
        }

        if ($employee->date_of_birth && $graduationDate) {
            $ageAtGrad = $employee->date_of_birth->diffInYears(Carbon::parse($graduationDate), false);
            $minAge = (int) ($newLevel->min_graduation_age ?? 15);
            if ($ageAtGrad < $minAge) {
                return "عمر الموظف عند التخرج ({$ageAtGrad} سنة) أقل من الحد الأدنى المسموح لمستوى ({$newLevel->level_name_ar}: {$minAge} سنة).";
            }
        }

        // التحقق من المؤهل المتطلب من جدول qualification_levels.prerequisite_level_id (مع السماح بالمسار المباشر)
        if ($newLevel->prerequisite_level_id) {
            $prereqLevel = QualificationLevel::find($newLevel->prerequisite_level_id);
            if ($prereqLevel) {
                $hasPrereq = $existing->contains(function ($row) use ($prereqLevel, $newLevel) {
                    $rowOrder = (int) ($row->level?->level_order ?? 0);

                    return $rowOrder >= (int) $prereqLevel->level_order && $rowOrder < (int) $newLevel->level_order;
                });

                if (! $hasPrereq) {
                    return "لا يمكن منح مؤهل ({$newLevel->level_name_ar}) قبل تسجيل المؤهل المتطلب له ({$prereqLevel->level_name_ar} على الأقل).";
                }
            }
        }

        // التحقق من التسلسل الزمني لتواريخ التخرج
        if ($graduationDate) {
            foreach ($existing as $row) {
                if (! $row->level || ! $row->graduation_date) {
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

        if ($isHighest) {
            $higherExisting = $existing
                ->filter(fn ($row) => (int) ($row->level?->level_order ?? 0) > (int) $newLevel->level_order)
                ->sortByDesc(fn ($row) => (int) ($row->level?->level_order ?? 0))
                ->first();

            if ($higherExisting && $higherExisting->level) {
                return "لا يمكن تعيين ({$newLevel->level_name_ar}) كأعلى مؤهل لأن الموظف يمتلك مؤهلاً أعلى منه ({$higherExisting->level->level_name_ar}).";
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
                ->whereNull('end_date')
                ->value('organizational_unit_id')
            : null);

        if (! $targetUnitId) {
            return null;
        }

        $unit = OrganizationalUnit::find($targetUnitId);
        if (! $unit) {
            return null;
        }

        $allowedTypes = is_string($jobTitle->allowed_unit_type_codes)
            ? json_decode($jobTitle->allowed_unit_type_codes, true)
            : $jobTitle->allowed_unit_type_codes;

        $unitTypeCode = $unit->unit_type_id
            ? UnitType::where('unit_type_id', $unit->unit_type_id)->value('type_code')
            : null;
        if (is_array($allowedTypes) && ! empty($allowedTypes) && $unitTypeCode && ! in_array($unitTypeCode, $allowedTypes, true)) {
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
                ->whereNull('eou.end_date')
                ->value('e.full_name_ar');

            if ($conflictName !== null) {
                return "يوجد حالياً شاغل نشط لمنصب ({$jobTitle->title_name_ar}) في ({$unit->unit_name_ar}) وهو ({$conflictName})؛ يجب إنهاء تكليفه أولاً.";
            }
        }

        return null;
    }

    /**
     * التحقق من قواعد كشف الراتب (عدم الصرف النشط لمتقاعد/منتهي ومطابقة الدرجة الإدارية).
     */
    public function validatePayrollRules(Employee $employee, mixed $payrollStatusId, ?string $jobGradeId): ?string
    {
        if ($employee->isHourly()) {
            return 'لا يمكن تسجيل كشف راتب ثابت لكادر متعاقد؛ تُدار مستحقاته عبر العقود.';
        }

        if ($payrollStatusId) {
            $payStatus = PayrollStatus::find($payrollStatusId);
            if ($payStatus && $payStatus->is_active_disbursement) {
                $activeEmp = EmploymentRecord::with('employmentStatus')
                    ->where('employee_id', $employee->employee_id)
                    ->where('is_primary', true)
                    ->whereNull('end_date')
                    ->first();

                if ($activeEmp && $activeEmp->employmentStatus && ! $activeEmp->employmentStatus->allows_active_payroll) {
                    return "لا يمكن تسجيل صرف راتب مستمر لموظف حالته الوظيفية ({$activeEmp->employmentStatus->status_name_ar}).";
                }
            }
        }

        if ($jobGradeId) {
            $currentGradeId = AdministrativeGradeHistory::where('employee_id', $employee->employee_id)
                ->where('is_current', true)
                ->whereNull('end_date')
                ->value('job_grade_id');

            if ($currentGradeId && (string) $currentGradeId !== (string) $jobGradeId) {
                return 'درجة كشف الراتب لا تطابق الدرجة الإدارية الحالية للموظف.';
            }
        }

        return null;
    }

    /**
     * التحقق من السن القانوني للتعيين (>= 18 سنة).
     */
    public function validateAppointmentAge(?string $dateOfBirth, ?string $firstAppointmentDate): ?string
    {
        if (! $dateOfBirth) {
            return null;
        }
        $dob = Carbon::parse($dateOfBirth);
        if ($dob->isFuture()) {
            return 'تاريخ الميلاد لا يمكن أن يكون في المستقبل.';
        }
        if ($firstAppointmentDate) {
            $appt = Carbon::parse($firstAppointmentDate);
            if ($dob->diffInYears($appt, false) < 18) {
                return 'لا يمكن أن يقل عمر الموظف عند تاريخ أول تعيين عن 18 سنة.';
            }
        }

        return null;
    }

    /**
     * Ensure an employee retains a valid highest qualification flag after deleting one.
     */
    public function syncHighestQualificationOnDelete(Employee $employee): void
    {
        $hasHighest = EmployeeQualification::where('employee_id', $employee->employee_id)
            ->where('is_highest_qualification', true)
            ->exists();

        if ($hasHighest) {
            return;
        }

        $top = EmployeeQualification::query()
            ->join('qualification_levels', 'employee_qualifications.qualification_level_id', '=', 'qualification_levels.qualification_level_id')
            ->where('employee_qualifications.employee_id', $employee->employee_id)
            ->orderByDesc('qualification_levels.level_order')
            ->select('employee_qualifications.*')
            ->first();

        if ($top) {
            $top->update(['is_highest_qualification' => true]);
        }
    }
}
