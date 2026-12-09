<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\Employee;

/**
 * محرك الاستعلام الديناميكي المتقاطع (Cross-Tab) لتغطية الأسئلة المركبة دون الحاجة لكتابة SQL حر غير آمن.
 */
class AiDynamicQueryService
{
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function executeCrossTab(AppUser $user, array $params): array
    {
        $groupBy = trim((string) ($params['group_by'] ?? 'unit'));
        $unitName = trim((string) ($params['unit_name'] ?? ''));
        $staffType = trim((string) ($params['staff_type'] ?? ''));
        $gender = trim((string) ($params['gender'] ?? ''));
        $qualification = trim((string) ($params['qualification'] ?? ''));
        $country = trim((string) ($params['country'] ?? ''));
        $specialization = trim((string) ($params['specialization'] ?? ''));
        $yearFrom = isset($params['year_from']) && $params['year_from'] !== '' ? (int) $params['year_from'] : null;
        $yearTo = isset($params['year_to']) && $params['year_to'] !== '' ? (int) $params['year_to'] : null;
        $ageMin = isset($params['age_min']) && $params['age_min'] !== '' ? (int) $params['age_min'] : null;
        $ageMax = isset($params['age_max']) && $params['age_max'] !== '' ? (int) $params['age_max'] : null;
        $chartType = trim((string) ($params['chart_type'] ?? 'column'));

        $query = Employee::query()
            ->visibleTo($user)
            ->approvedOnly()
            ->where('is_active_record', true)
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'exactSpecialization',
                'appointmentQualLevel',
                'qualifications.level',
                'qualifications.country',
                'qualifications.university',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'administrativeStaff.currentGradeAssignment.jobGrade',
                'administrativeStaff.latestGradeAssignment.jobGrade',
                'hourlyContractor',
                'currentEmployment.employmentStatus',
                'latestEmployment.employmentStatus',
            ]);

        if ($staffType !== '') {
            $query->ofStaffTypeFilter($staffType);
        }

        if ($unitName !== '') {
            $unit = AiAnalyticsService::resolveUnitForUser($user, $unitName);
            if (! $unit) {
                return [
                    'ok' => true,
                    'total' => 0,
                    'summary' => "لم يتم العثور على وحدة باسم '{$unitName}' ضمن نطاق صلاحيتك.",
                ];
            }
            $ids = AiAnalyticsService::collectUnitAndDescendantIds((string) $unit->organizational_unit_id);
            $query->where(function ($q) use ($ids) {
                $q->whereHas('currentUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids))
                    ->orWhereHas('latestUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids));
            });
        }

        if ($gender !== '') {
            if (strtoupper($gender) === 'F') {
                $query->whereIn('gender', ['female', 'F', 'f', 'أنثى', 'انثى']);
            } elseif (strtoupper($gender) === 'M') {
                $query->whereIn('gender', ['male', 'M', 'm', 'ذكر']);
            }
        }

        if ($qualification !== '') {
            $query->where(function ($q) use ($qualification) {
                $q->whereHas('appointmentQualLevel', fn ($ql) => ArabicSearchService::whereNormalizedMatch($ql, 'level_name_ar', $qualification))
                    ->orWhereHas('qualifications.level', fn ($ql) => ArabicSearchService::whereNormalizedMatch($ql, 'level_name_ar', $qualification));
            });
        }

        if ($country !== '') {
            $query->whereHas('qualifications.country', fn ($c) => ArabicSearchService::whereNormalizedMatch($c, 'country_name_ar', $country));
        }

        if ($specialization !== '') {
            $query->where(function ($q) use ($specialization) {
                $q->whereHas('exactSpecialization', fn ($sp) => ArabicSearchService::whereNormalizedMatch($sp, 'specialization_name_ar', $specialization))
                    ->orWhereHas('qualifications.specialization', fn ($sp) => ArabicSearchService::whereNormalizedMatch($sp, 'specialization_name_ar', $specialization));
            });
        }

        if ($yearFrom !== null) {
            $query->whereNotNull('first_appointment_date')->whereYear('first_appointment_date', '>=', $yearFrom);
        }
        if ($yearTo !== null) {
            $query->whereNotNull('first_appointment_date')->whereYear('first_appointment_date', '<=', $yearTo);
        }
        if ($ageMin !== null) {
            $query->whereNotNull('date_of_birth')->whereDate('date_of_birth', '<=', now()->subYears($ageMin)->toDateString());
        }
        if ($ageMax !== null) {
            $query->whereNotNull('date_of_birth')->whereDate('date_of_birth', '>=', now()->subYears($ageMax)->toDateString());
        }

        $employees = $query->get();
        $buckets = [];

        foreach ($employees as $emp) {
            $key = match ($groupBy) {
                'staff_type' => $emp->staff_type_label,
                'gender' => $emp->gender_label,
                'qualification' => $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first()?->level?->level_name_ar
                    ?? ($emp->appointmentQualLevel?->level_name_ar ?? 'غير محدد'),
                'rank' => $emp->current_academic_rank?->rank_name_ar ?? 'غير محدد',
                'grade' => $emp->current_job_grade?->grade_name_ar ?? 'غير محدد',
                'country' => $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first()?->country?->country_name_ar ?? 'غير محدد',
                'university' => $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first()?->university?->university_name_ar ?? 'غير محدد',
                'specialization' => $emp->exactSpecialization?->specialization_name_ar ?? 'غير محدد',
                'employment_status' => $emp->active_employment?->employmentStatus?->status_name_ar ?? 'غير محدد',
                'appointment_year' => $emp->first_appointment_date ? (string) $emp->first_appointment_date->year : 'غير محدد',
                default => $emp->current_unit?->unit_name_ar ?? 'غير منسب',
            };
            $buckets[$key] = ($buckets[$key] ?? 0) + 1;
        }

        if ($groupBy === 'appointment_year') {
            ksort($buckets);
        } else {
            arsort($buckets);
        }

        $dimLabel = match ($groupBy) {
            'staff_type' => 'نوع الكادر',
            'gender' => 'الجنس',
            'qualification' => 'المؤهل العلمي',
            'rank' => 'الرتبة العلمية',
            'grade' => 'الدرجة الإدارية',
            'country' => 'بلد التخرج',
            'university' => 'الجامعة',
            'specialization' => 'التخصص الدقيق',
            'employment_status' => 'الحالة الوظيفية',
            'appointment_year' => 'سنة التعيين',
            default => 'الوحدة التنظيمية',
        };

        $allowedCharts = ['column', 'bar', 'doughnut', 'line'];
        $safeChart = in_array($chartType, $allowedCharts, true) ? $chartType : 'column';
        $topBuckets = array_slice($buckets, 0, 12, true);
        $total = $employees->count();

        return [
            'ok' => true,
            'total' => $total,
            'groups_count' => count($buckets),
            'dimension' => $dimLabel,
            'summary' => "تحليل متقاطع حسب «{$dimLabel}»: إجمالي السجلات المطابقة {$total} موزعة على ".count($buckets).' فئة.',
            'kpis' => [
                ['label' => 'السجلات المطابقة', 'value' => $total, 'tone' => 'teal'],
                ['label' => 'عدد الفئات', 'value' => count($buckets), 'tone' => 'blue'],
                ['label' => 'الفئة الأعلى', 'value' => (string) (array_key_first($buckets) ?? '-'), 'tone' => 'amber'],
            ],
            'chart' => [
                'type' => $safeChart,
                'title' => "توزيع الكادر حسب {$dimLabel}",
                'labels' => array_keys($topBuckets),
                'values' => array_values($topBuckets),
            ],
            'table' => [
                'title' => "جدول التوزيع حسب {$dimLabel}",
                'columns' => [$dimLabel, 'العدد', 'النسبة'],
                'rows' => array_map(function ($k, $v) use ($total): array {
                    $pct = $total > 0 ? round(($v / $total) * 100, 1).'%' : '0%';

                    return [$k, $v, $pct];
                }, array_keys($buckets), array_values($buckets)),
            ],
        ];
    }
}
