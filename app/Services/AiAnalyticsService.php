<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * محرك التحليل المعمّق وتقييم المخاطر ونقاط الضعف للموارد البشرية.
 */
class AiAnalyticsService
{
    public function __construct(
        protected ArchiveComplianceService $archiveComplianceService,
        protected AiDataQualityService $qualityService,
    ) {}

    /**
     * بحث متعدد الأبعاد يدعم بلد التخرج والجامعة والرتبة والتخصص والمؤهل والعمر والوحدة.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function advancedSearch(AppUser $user, array $filters): array
    {
        $term = trim((string) ($filters['query'] ?? ''));
        $staffType = trim((string) ($filters['staff_type'] ?? ''));
        $unitName = trim((string) ($filters['unit_name'] ?? ''));
        $qualification = trim((string) ($filters['qualification'] ?? ''));
        $specialization = trim((string) ($filters['specialization'] ?? ''));
        $country = trim((string) ($filters['country'] ?? ''));
        $university = trim((string) ($filters['university'] ?? ''));
        $rank = trim((string) ($filters['rank'] ?? ''));
        $jobTitle = trim((string) ($filters['job_title'] ?? ''));
        $gender = trim((string) ($filters['gender'] ?? ''));
        $minAge = isset($filters['min_age']) && $filters['min_age'] !== '' ? (int) $filters['min_age'] : null;
        $maxAge = isset($filters['max_age']) && $filters['max_age'] !== '' ? (int) $filters['max_age'] : null;
        $limit = min(30, max(1, (int) ($filters['limit'] ?? 15)));

        $query = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'currentEmployment.jobTitle',
                'latestEmployment.jobTitle',
                'exactSpecialization',
                'appointmentQualLevel',
                'qualifications.level',
                'qualifications.specialization',
                'qualifications.university.country',
                'qualifications.university',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'administrativeStaff',
                'hourlyContractor',
            ]);

        if ($term !== '') {
            $query->search($term, false);
        }

        if ($staffType !== '') {
            match ($staffType) {
                'academic' => $query->where(fn ($q) => $q->whereHas('academicStaff')->orWhereHas('hourlyContractor', fn ($hq) => $hq->whereRaw(StaffConstants::hourlyAcademicSqlCondition('hourly_contractors')))),
                'administrative' => $query->where(fn ($q) => $q->whereHas('administrativeStaff')->orWhereHas('hourlyContractor', fn ($hq) => $hq->whereRaw('NOT ('.StaffConstants::hourlyAcademicSqlCondition('hourly_contractors').')'))),
                'dual' => $query->where(fn ($q) => $q->where('notes', 'like', '%مزدوج%')->orWhere(fn ($s) => $s->whereHas('academicStaff')->whereHas('administrativeStaff'))),
                'hourly' => $query->whereHas('hourlyContractor'),
                default => null,
            };
        }

        $resolvedUnit = null;
        $resolvedUnitIds = [];
        if ($unitName !== '') {
            $resolvedUnit = self::resolveUnitForUser($user, $unitName);
            if (! $resolvedUnit) {
                return [
                    'ok' => true,
                    'total_matched' => 0,
                    'employees' => [],
                    'summary' => "لم يتم العثور على وحدة باسم '{$unitName}' ضمن نطاق صلاحيتك.",
                ];
            }
            $resolvedUnitIds = self::collectUnitAndDescendantIds((string) $resolvedUnit->organizational_unit_id);
            $query->where(function ($q) use ($resolvedUnitIds) {
                $q->whereHas('currentUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $resolvedUnitIds))
                    ->orWhereHas('latestUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $resolvedUnitIds));
            });
        }

        if ($qualification !== '') {
            $query->where(function ($q) use ($qualification) {
                $q->whereHas('appointmentQualLevel', fn ($ql) => ArabicSearchService::whereNormalizedMatch($ql, 'level_name_ar', $qualification))
                    ->orWhereHas('qualifications.level', fn ($ql) => ArabicSearchService::whereNormalizedMatch($ql, 'level_name_ar', $qualification));
            });
        }

        if ($specialization !== '') {
            $query->where(function ($q) use ($specialization) {
                $q->whereHas('exactSpecialization', fn ($sp) => ArabicSearchService::whereNormalizedMatch($sp, 'specialization_name_ar', $specialization))
                    ->orWhereHas('qualifications.specialization', fn ($sp) => ArabicSearchService::whereNormalizedMatch($sp, 'specialization_name_ar', $specialization));
            });
        }

        if ($country !== '') {
            $query->whereHas('qualifications.university.country', fn ($c) => ArabicSearchService::whereNormalizedMatch($c, 'country_name_ar', $country));
        }

        if ($university !== '') {
            $query->whereHas('qualifications.university', fn ($u) => ArabicSearchService::whereNormalizedMatch($u, 'university_name_ar', $university));
        }

        if ($rank !== '') {
            $query->whereHas('academicStaff.rankHistories', function ($rh) use ($rank) {
                $rh->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_o WHERE arh_o.employee_id = academic_rank_histories.employee_id AND arh_o.start_date > academic_rank_histories.start_date)')
                    ->whereHas('academicRank', fn ($ar) => ArabicSearchService::whereNormalizedMatch($ar, 'rank_name_ar', $rank));
            });
        }

        if ($jobTitle !== '') {
            $query->where(function ($q) use ($jobTitle) {
                $q->whereHas('currentEmployment.jobTitle', fn ($jt) => ArabicSearchService::whereNormalizedMatch($jt, 'title_name_ar', $jobTitle))
                    ->orWhere(function ($sub) use ($jobTitle) {
                        $sub->whereDoesntHave('currentEmployment')
                            ->whereHas('latestEmployment.jobTitle', fn ($jt) => ArabicSearchService::whereNormalizedMatch($jt, 'title_name_ar', $jobTitle));
                    });
            });
        }

        if ($gender !== '') {
            if (strtoupper($gender) === 'F') {
                $query->whereIn('gender', ['female', 'F', 'f', 'أنثى', 'انثى']);
            } elseif (strtoupper($gender) === 'M') {
                $query->whereIn('gender', ['male', 'M', 'm', 'ذكر']);
            }
        }

        if ($minAge !== null && $minAge > 0 && $minAge < 120) {
            $query->whereNotNull('date_of_birth')->whereDate('date_of_birth', '<=', now()->subYears($minAge)->toDateString());
        }
        if ($maxAge !== null && $maxAge > 0 && $maxAge < 120) {
            $query->whereNotNull('date_of_birth')->whereDate('date_of_birth', '>=', now()->subYears($maxAge)->toDateString());
        }

        $totalMatched = (clone $query)->count();
        $rows = $query->orderBy('full_name_ar')->limit($limit)->get();

        $employees = $rows->map(function (Employee $emp): array {
            $highestQual = $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first();

            return [
                'employee_id' => (string) $emp->employee_id,
                'employee_number' => $emp->employee_number,
                'full_name_ar' => $emp->full_name_ar,
                'staff_type' => $emp->staff_type_label,
                'job_title' => $emp->active_employment?->jobTitle?->title_name_ar ?? 'غير محدد',
                'unit_name' => $emp->current_unit?->unit_name_ar ?? 'غير محدد',
                'specialization' => $emp->exactSpecialization?->specialization_name_ar ?? 'غير محدد',
                'qualification' => $highestQual?->level?->level_name_ar ?? ($emp->appointmentQualLevel?->level_name_ar ?? 'غير محدد'),
                'country' => $highestQual?->country?->country_name_ar ?? '-',
                'rank' => $emp->current_academic_rank?->rank_name_ar ?? '-',
                'age' => $emp->date_of_birth?->age,
            ];
        })->values()->all();

        $tableRows = array_map(fn (array $e) => [
            $e['employee_number'] ?? '-',
            $e['full_name_ar'],
            $e['job_title'],
            $e['staff_type'],
            $e['unit_name'],
            $e['qualification'],
            $e['country'],
            $e['specialization'],
            $e['age'] !== null ? (string) $e['age'] : '-',
        ], $employees);

        $rowUrls = array_map(fn (array $e) => route('employees.show', $e['employee_id'], false), $employees);

        $summary = "نتيجة البحث المعمّق: {$totalMatched} موظفاً مطابقاً (معروض: ".count($employees).').';
        if ($jobTitle !== '') {
            $unitScopeLabel = $resolvedUnit ? " في «{$resolvedUnit->unit_name_ar}»" : '';
            if ($totalMatched > 0) {
                $listed = array_map(
                    fn (array $e) => "{$e['full_name_ar']} ({$e['job_title']} - {$e['unit_name']})",
                    array_slice($employees, 0, 8)
                );
                $summary = "المسجّلون بمسمى «{$jobTitle}»{$unitScopeLabel} ({$totalMatched}): ".implode('، ', $listed).'.';
            } else {
                $summary = "لا يوجد حالياً موظف مسجّل بمسمى «{$jobTitle}»{$unitScopeLabel} في قاعدة البيانات.";
                if ($resolvedUnit && ! empty($resolvedUnitIds)) {
                    $leaders = Employee::query()
                        ->visibleTo($user)
                        ->active()
                        ->where(function ($q) use ($resolvedUnitIds) {
                            $q->whereHas('currentUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $resolvedUnitIds))
                                ->orWhereHas('latestUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $resolvedUnitIds));
                        })
                        ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit', 'currentEmployment.jobTitle', 'latestEmployment.jobTitle'])
                        ->get()
                        ->filter(function (Employee $emp): bool {
                            $title = (string) ($emp->active_employment?->jobTitle?->title_name_ar ?? '');

                            return $title !== '' && (
                                str_contains($title, 'عميد')
                                || str_contains($title, 'رئيس')
                                || str_contains($title, 'مدير')
                            );
                        })
                        ->map(fn (Employee $emp) => "{$emp->full_name_ar} (".($emp->active_employment?->jobTitle?->title_name_ar ?? '-').' - '.($emp->current_unit?->unit_name_ar ?? '-').')')
                        ->values()
                        ->all();

                    if (! empty($leaders)) {
                        $summary .= ' القيادات المسجّلة حالياً في الوحدة: '.implode('، ', $leaders).'.';
                    }
                }
            }
        }

        return [
            'ok' => true,
            'total_matched' => $totalMatched,
            'returned_count' => count($employees),
            'resolved_unit' => $resolvedUnit?->unit_name_ar,
            'employees' => $employees,
            'summary' => $summary,
            'table' => [
                'title' => "نتائج البحث ({$totalMatched})",
                'columns' => ['الرقم الوظيفي', 'الاسم', 'المسمى الوظيفي', 'نوع الكادر', 'الوحدة', 'المؤهل', 'الدولة', 'التخصص', 'العمر'],
                'rows' => $tableRows,
                'row_urls' => $rowUrls,
                'link_col' => 1,
            ],
        ];
    }

    /**
     * تحليل نقدي وتقييم صحة البيانات وهيكلة الكوادر ورصد نقاط الضعف والمخاطر.
     *
     * @return array<string, mixed>
     */
    public function executiveDiagnostic(AppUser $user): array
    {
        $version = (int) Cache::get('uas_stats_version', 1);
        $scopeKey = md5(json_encode([
            $user->isSuperAdmin(),
            $user->resolveAnchoredScopeLevel(),
            $user->scope_unit_id,
            $user->employee_id,
            $user->data_domain,
            $user->effectiveStaffTypes(),
        ]));

        return Cache::remember("uas_v{$version}_ai_diag_{$scopeKey}", 120, function () use ($user) {
            return $this->computeExecutiveDiagnostic($user);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function computeExecutiveDiagnostic(AppUser $user): array
    {
        $scopedEmpIds = Employee::query()
            ->visibleTo($user)
            ->active()
            ->select('employee_id');

        $agg = DB::table('employees as e')
            ->whereIn('e.employee_id', clone $scopedEmpIds)
            ->leftJoin('academic_staff as ac', 'ac.employee_id', '=', 'e.employee_id')
            ->leftJoin('administrative_staff as ad', 'ad.employee_id', '=', 'e.employee_id')
            ->leftJoin('hourly_contractors as hc', 'hc.employee_id', '=', 'e.employee_id')
            ->selectRaw("
                COUNT(*) as total,
                COUNT(ac.employee_id) as academic,
                COUNT(ad.employee_id) as admin,
                COUNT(hc.employee_id) as hourly,
                SUM(CASE WHEN LOWER(COALESCE(e.gender, '')) IN ('female', 'f', 'أنثى', 'انثى') THEN 1 ELSE 0 END) as female,
                SUM(CASE WHEN e.date_of_birth IS NOT NULL AND e.date_of_birth <= ? THEN 1 ELSE 0 END) as near_ret
            ", [now()->subYears(55)->toDateString()])
            ->first();

        $total = (int) ($agg->total ?? 0);
        $academic = (int) ($agg->academic ?? 0);
        $admin = (int) ($agg->admin ?? 0);
        $hourly = (int) ($agg->hourly ?? 0);
        $female = (int) ($agg->female ?? 0);
        $nearRetirement5y = (int) ($agg->near_ret ?? 0);

        $unitAggRows = DB::table('employees as e')
            ->whereIn('e.employee_id', clone $scopedEmpIds)
            ->leftJoin('employee_organizational_units as eou', function ($join) {
                $join->on('eou.employee_id', '=', 'e.employee_id')
                    ->where('eou.is_primary_unit', '=', true)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_n WHERE eou_n.employee_id = e.employee_id AND eou_n.is_primary_unit = true AND eou_n.start_date > eou.start_date)');
            })
            ->leftJoin('organizational_units as ou', 'ou.organizational_unit_id', '=', 'eou.organizational_unit_id')
            ->leftJoin('academic_staff as ac', 'ac.employee_id', '=', 'e.employee_id')
            ->leftJoin('administrative_staff as ad', 'ad.employee_id', '=', 'e.employee_id')
            ->selectRaw("
                COALESCE(ou.unit_name_ar, 'غير منسب') as unit_name,
                COUNT(*) as total,
                COUNT(ac.employee_id) as academic,
                COUNT(ad.employee_id) as admin,
                SUM(CASE WHEN e.date_of_birth IS NOT NULL AND e.date_of_birth <= ? THEN 1 ELSE 0 END) as near_ret
            ", [now()->subYears(55)->toDateString()])
            ->groupByRaw("COALESCE(ou.unit_name_ar, 'غير منسب')")
            ->get();

        $unitStats = [];
        foreach ($unitAggRows as $ur) {
            $unitStats[$ur->unit_name] = [
                'total' => (int) $ur->total,
                'academic' => (int) $ur->academic,
                'admin' => (int) $ur->admin,
                'near_ret' => (int) $ur->near_ret,
            ];
        }

        $specRows = DB::table('employees as e')
            ->whereIn('e.employee_id', clone $scopedEmpIds)
            ->join('specializations as sp', 'sp.specialization_id', '=', 'e.exact_specialization_id')
            ->selectRaw('sp.specialization_name_ar as spec_name, COUNT(*) as total, SUM(CASE WHEN e.date_of_birth IS NOT NULL AND e.date_of_birth <= ? THEN 1 ELSE 0 END) as near_ret', [now()->subYears(55)->toDateString()])
            ->groupBy('sp.specialization_name_ar')
            ->get();

        // Single-point-of-failure specializations (1-2 specialists OR >=50% near retirement)
        $fragileSpecs = [];
        foreach ($specRows as $st) {
            $t = (int) $st->total;
            $nr = (int) $st->near_ret;
            $retRatio = $t > 0 ? round(($nr / $t) * 100) : 0;
            if ($t <= 2 || $retRatio >= 50) {
                $fragileSpecs[] = [$st->spec_name, $t, $nr, "{$retRatio}%"];
            }
        }

        $compliance = $this->archiveComplianceService->analyze($user, [], 25, false);
        $compSummary = $compliance['summary'] ?? [];
        $quality = $this->qualityService->scan($user);

        $critiques = [];
        if ($total > 0) {
            $femalePct = round(($female / $total) * 100, 1);
            if ($femalePct < 20) {
                $critiques[] = "انخفاض تمثيل الإناث في الكادر ({$female} من {$total} بنسبة {$femalePct}%).";
            }
            $retPct = round(($nearRetirement5y / $total) * 100, 1);
            if ($retPct >= 20) {
                $critiques[] = "ضغط تقاعد مرتفع: {$nearRetirement5y} موظفاً ({$retPct}%) أعمارهم 55 فأكثر وقد يتقاعدون خلال 5 سنوات.";
            }
        }
        if (($quality['by_severity']['حرج'] ?? 0) > 0 || ($quality['by_severity']['عالي'] ?? 0) > 0) {
            $critiques[] = "وجود تضاربات بيانات خطيرة (حرج: {$quality['by_severity']['حرج']}، عالي: {$quality['by_severity']['عالي']}) من أصل {$quality['issues_count']} ملاحظة تدقيق.";
        }
        if (($compSummary['avg_completion_pct'] ?? 100) < 75) {
            $critiques[] = 'متوسط اكتمال الأرشيف الرقمي منخفض ('.($compSummary['avg_completion_pct'] ?? 0).'%)؛ هناك '.($compSummary['empty_count'] ?? 0).' ملفاً فارغاً من الوثائق.';
        }
        if (count($fragileSpecs) > 0) {
            $critiques[] = 'رصد '.count($fragileSpecs).' تخصصاً دقيقاً هشاً (نقطة فشل وحيدة: كادر قليل أو معرض للتقاعد).';
        }

        $unitRows = [];
        foreach ($unitStats as $uName => $st) {
            $ratio = $st['admin'] > 0 ? round($st['academic'] / $st['admin'], 2) : ($st['academic'] > 0 ? 'أكاديمي صرف' : '0');
            $unitRows[] = [$uName, $st['total'], $st['academic'], $st['admin'], $st['near_ret'], (string) $ratio];
        }

        $avgArchive = (float) ($compSummary['avg_completion_pct'] ?? 0);
        $criticalCount = (int) ($quality['by_severity']['حرج'] ?? 0);
        $healthScore = max(0, min(100, round(100 - ($criticalCount * 4) - (($quality['by_severity']['عالي'] ?? 0) * 1.5))));

        return [
            'ok' => true,
            'overview' => [
                'active_employees' => $total,
                'academic' => $academic,
                'admin' => $admin,
                'hourly' => $hourly,
                'female' => $female,
                'near_retirement_5y' => $nearRetirement5y,
                'archive_avg_completion_pct' => $avgArchive,
                'data_quality_issues' => $quality['issues_count'] ?? 0,
                'critical_quality_issues' => $criticalCount,
            ],
            'critiques' => $critiques,
            'fragile_specializations' => $fragileSpecs,
            'summary' => "التشخيص التنفيذي لـ {$total} موظفاً نشطاً: رُصدت ".count($critiques)." نقاط نقدية ومخاطر هيكلية، بمعدل اكتمال أرشيف {$avgArchive}% و".($quality['issues_count'] ?? 0).' ملاحظة جودة.',
            'kpis' => [
                ['label' => 'الكادر النشط', 'value' => $total, 'tone' => 'teal'],
                ['label' => 'اكتمال الأرشيف', 'value' => "{$avgArchive}%", 'tone' => $avgArchive >= 75 ? 'emerald' : 'amber'],
                ['label' => 'قريب التقاعد (55+)', 'value' => $nearRetirement5y, 'tone' => $nearRetirement5y > 0 ? 'amber' : 'emerald'],
                ['label' => 'تضاربات حرجة', 'value' => $criticalCount, 'tone' => $criticalCount > 0 ? 'rose' : 'emerald'],
            ],
            'charts' => [
                [
                    'type' => 'gauge',
                    'title' => 'مؤشر سلامة وجودة البيانات',
                    'value' => $healthScore,
                    'max' => 100,
                    'unit' => '%',
                ],
                [
                    'type' => 'doughnut',
                    'title' => 'اكتمال الأرشيف الرقمي (تقييم الأركان الأربعة)',
                    'labels' => ['مكتمل 100%', 'ناقص جزئياً', 'ملف فارغ'],
                    'values' => [
                        (int) ($compSummary['complete_count'] ?? 0),
                        (int) ($compSummary['partial_count'] ?? 0),
                        (int) ($compSummary['empty_count'] ?? 0),
                    ],
                ],
                [
                    'type' => 'column',
                    'title' => 'تضاربات الجودة حسب الخطورة',
                    'labels' => array_keys($quality['by_severity'] ?? []),
                    'values' => array_values($quality['by_severity'] ?? []),
                ],
            ],
            'tables' => [
                [
                    'title' => 'تحليل الكفاءة والمخاطر حسب الوحدة',
                    'columns' => ['الوحدة', 'الإجمالي', 'أكاديمي', 'إداري', 'قريب التقاعد (55+)', 'نسبة أكاديمي/إداري'],
                    'rows' => array_slice($unitRows, 0, 20),
                ],
                [
                    'title' => 'التخصصات الهشة (مخاطر الفجوات)',
                    'columns' => ['التخصص الدقيق', 'العدد الحالي', 'عمر 55+', 'نسبة الخطر'],
                    'rows' => array_slice($fragileSpecs, 0, 15),
                ],
            ],
        ];
    }

    /**
     * تقرير اكتمال الأرشيف المعتمد عبر ArchiveComplianceService.
     *
     * @return array<string, mixed>
     */
    public function archiveComplianceReport(AppUser $user): array
    {
        $analysis = $this->archiveComplianceService->analyze($user, [], 25, false);
        $s = $analysis['summary'] ?? [];
        $units = $analysis['unit_breakdown'] ?? [];

        $avgPct = (float) ($s['avg_completion_pct'] ?? 0);

        return [
            'ok' => true,
            'summary_metrics' => $s,
            'summary' => "اكتمال الأرشيف الرقمي (الأركان الأربعة): متوسط الاكتمال {$avgPct}%، مكتمل: ".($s['complete_count'] ?? 0).'، جزئي: '.($s['partial_count'] ?? 0).'، فارغ: '.($s['empty_count'] ?? 0).'.',
            'kpis' => [
                ['label' => 'متوسط الاكتمال', 'value' => "{$avgPct}%", 'tone' => $avgPct >= 75 ? 'emerald' : 'amber'],
                ['label' => 'ملفات مكتملة', 'value' => (int) ($s['complete_count'] ?? 0), 'tone' => 'emerald'],
                ['label' => 'ناقصة جزئياً', 'value' => (int) ($s['partial_count'] ?? 0), 'tone' => 'amber'],
                ['label' => 'ملفات فارغة', 'value' => (int) ($s['empty_count'] ?? 0), 'tone' => 'rose'],
            ],
            'charts' => [
                [
                    'type' => 'gauge',
                    'title' => 'نسبة الامتثال الأرشيفي',
                    'value' => $avgPct,
                    'max' => 100,
                    'unit' => '%',
                ],
                [
                    'type' => 'doughnut',
                    'title' => 'حالة اكتمال الملفات الأرشيفية',
                    'labels' => ['مكتمل', 'ناقص جزئياً', 'فارغ'],
                    'values' => [
                        (int) ($s['complete_count'] ?? 0),
                        (int) ($s['partial_count'] ?? 0),
                        (int) ($s['empty_count'] ?? 0),
                    ],
                ],
            ],
            'table' => [
                'title' => 'تفصيل اكتمال الأرشيف حسب الوحدة',
                'columns' => ['الوحدة', 'الموظفون', 'مكتمل', 'جزئي', 'فارغ', 'نسبة الاكتمال'],
                'rows' => array_map(fn ($u) => [
                    $u['unit_name'] ?? '-',
                    $u['employees_count'] ?? 0,
                    $u['complete_count'] ?? 0,
                    $u['partial_count'] ?? 0,
                    $u['empty_count'] ?? 0,
                    ($u['avg_completion_pct'] ?? 0).'%',
                ], array_slice($units, 0, 20)),
            ],
        ];
    }

    /**
     * جمع معرف الوحدة التنظيمية ومعرفات جميع وحداتها الفرعية من الذاكرة المرجعية.
     *
     * @return list<string>
     */
    public static function collectUnitAndDescendantIds(string $rootUnitId): array
    {
        $childrenMap = ReferenceCacheService::orgChildrenMap();
        $ids = [$rootUnitId];
        $queue = [$rootUnitId];

        while (! empty($queue)) {
            $curr = array_shift($queue);
            foreach ($childrenMap[$curr] ?? [] as $childId) {
                $childStr = (string) $childId;
                if (! in_array($childStr, $ids, true)) {
                    $ids[] = $childStr;
                    $queue[] = $childStr;
                }
            }
        }

        return $ids;
    }

    /**
     * مطابقة وحدة تنظيمية بالاسم ضمن نطاق صلاحية المستخدم مع تفضيل المطابقة الدقيقة
     * وتجنّب الوحدات الاختبارية عند وجود وحدة حقيقية مطابقة.
     */
    public static function resolveUnitForUser(AppUser $user, string $unitName): ?OrganizationalUnit
    {
        $clean = trim($unitName);
        if ($clean === '') {
            return null;
        }

        $uQuery = OrganizationalUnit::query()
            ->where('is_active', true)
            ->with('unitType');
        $accessible = $user->accessibleUnitIds();
        if ($accessible !== null) {
            if (empty($accessible)) {
                return null;
            }
            $uQuery->whereIn('organizational_unit_id', $accessible);
        }
        ArabicSearchService::whereNormalizedMatch($uQuery, 'unit_name_ar', $clean);
        $candidates = $uQuery->get();
        if ($candidates->isEmpty()) {
            return null;
        }

        $normSearch = ArabicSearchService::normalize($clean);
        $searchWantsTest = str_contains($normSearch, 'اختبار') || str_contains($normSearch, 'test');

        return $candidates->sortBy(function (OrganizationalUnit $u) use ($normSearch, $searchWantsTest): array {
            $normName = ArabicSearchService::normalize((string) $u->unit_name_ar);
            $isExact = $normName === $normSearch ? 0 : 1;
            $isTest = (! $searchWantsTest && (str_contains($normName, 'اختبار') || preg_match('/\btest\b/i', $normName))) ? 1 : 0;
            $isPrefix = str_starts_with($normName, $normSearch) ? 0 : 1;
            $isFaculty = $u->unit_type === 'faculty' ? 0 : ($u->is_top_branch ? 1 : 2);

            return [$isExact, $isTest, $isPrefix, $isFaculty, mb_strlen($normName)];
        })->first();
    }
}
