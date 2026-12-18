<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Services\Concerns\BuildsScopedEmployeeQueries;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatisticsService
{
    use BuildsScopedEmployeeQueries;

    public const EMPLOYEE_POPULATION_CACHE_VERSION = 2;

    public static function clearCache(): void
    {
        StaffConstants::clearStatsCache();
    }

    public function getDashboardMetrics(array $filters = [], bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            self::clearCache();
        }

        $version = (int) Cache::get('uas_stats_version', 1);
        $normalizedCacheFilters = $filters;
        if (array_key_exists('allowed_staff_types', $normalizedCacheFilters)) {
            $normalizedCacheFilters['allowed_staff_types'] = StaffConstants::normalizeStaffTypes(
                $normalizedCacheFilters['allowed_staff_types'],
                $normalizedCacheFilters['data_domain'] ?? 'all'
            );
        }
        $hasCustomFilters = ! empty(array_filter(
            $normalizedCacheFilters,
            fn ($v, $k) => $k !== 'scope_unit_ids' && ! empty($v) && $v !== 'all',
            ARRAY_FILTER_USE_BOTH
        ));

        $cacheKey = 'uas_v'.$version.'_dashboard_population'.self::EMPLOYEE_POPULATION_CACHE_VERSION.'_'.($hasCustomFilters || array_key_exists('scope_unit_ids', $normalizedCacheFilters)
            ? md5(json_encode($normalizedCacheFilters))
            : 'core');

        try {
            $cached = Cache::get($cacheKey);
            if ($cached && is_array($cached) && ! empty($cached)) {
                foreach ($cached as $item) {
                    if ($item instanceof \__PHP_Incomplete_Class) {
                        $cached = null;
                        break;
                    }
                }
                if ($cached) {
                    return $cached;
                }
            }
        } catch (\Throwable $e) {
            // ignore cache read failures
        }

        $metrics = $this->computeMetrics($filters);

        try {
            Cache::put($cacheKey, $metrics, 600);
        } catch (\Throwable $e) {
            // ignore cache write failures
        }

        return $metrics;
    }

    protected function computeMetrics(array $filters): array
    {
        $collegeId = ! empty($filters['college_id']) && $filters['college_id'] !== 'all' ? $filters['college_id'] : null;
        $rankId = ! empty($filters['rank_id']) && $filters['rank_id'] !== 'all' ? $filters['rank_id'] : null;
        $period = $filters['period'] ?? 'all';
        $scopeUnitIds = array_key_exists('scope_unit_ids', $filters) ? $filters['scope_unit_ids'] : null;
        $dataDomain = $filters['data_domain'] ?? 'all';
        $allowedStaffTypes = ! empty($filters['allowed_staff_types'])
            ? StaffConstants::normalizeStaffTypes($filters['allowed_staff_types'])
            : StaffConstants::normalizeStaffTypes(null, $dataDomain);

        $unitIds = $this->resolveUnitFilter($collegeId, $scopeUnitIds);
        $periodStart = match ($period) {
            'today' => now()->startOfDay(),
            'week' => now()->subDays(7),
            'month' => now()->subMonth(),
            'year' => now()->startOfYear(),
            default => null,
        };

        // 1. ط§ظ„ظ…ط­ظˆط± ط§ظ„ط£ظˆظ„: ط§ظ„ظƒط§ط¯ط± ط§ظ„ط¨ط´ط±ظٹ ظˆط§ظ„ط£ظƒط§ط¯ظٹظ…ظٹ ظˆظپظ‚ ط¹ظ„ط§ظ‚ط© ظٹط¹ظ…ظ„_ظپظٹ ظˆط§ظ„طھط¯ط±ط¬ ط§ظ„ط¹ظ„ظ…ظٹ
        $selfEmployeeId = ! empty($filters['employee_id']) ? (string) $filters['employee_id'] : null;
        $empQuery = $this->buildScopedEmployeeQuery($unitIds, $allowedStaffTypes, $dataDomain, $rankId, true, $selfEmployeeId);
        $canAcademic = in_array('all', $allowedStaffTypes, true) || in_array('academic', $allowedStaffTypes, true);
        $canAdmin = in_array('all', $allowedStaffTypes, true) || in_array('administrative', $allowedStaffTypes, true);
        $academicSql = $canAcademic ? 'acs.employee_id IS NOT NULL' : '1 = 0';
        $adminSql = $canAdmin ? 'adm.employee_id IS NOT NULL' : '1 = 0';

        $empStats = (clone $empQuery)->selectRaw("
            COUNT(DISTINCT e.employee_id) as total_employees,
            COUNT(DISTINCT CASE WHEN {$academicSql} THEN e.employee_id END) as academic_count,
            COUNT(DISTINCT CASE WHEN {$adminSql} THEN e.employee_id END) as admin_count,
            COUNT(DISTINCT CASE WHEN hrc.employee_id IS NOT NULL THEN e.employee_id END) as contract_count
        ")->first();

        $totalEmployees = (int) ($empStats->total_employees ?? 0);
        $academicCount = (int) ($empStats->academic_count ?? 0);
        $adminCount = (int) ($empStats->admin_count ?? 0);
        $contractCount = (int) ($empStats->contract_count ?? 0);
        $inactiveDutyCount = (clone $empQuery)
            ->whereRaw($this->inactiveOrRetiredCondition())
            ->distinct()
            ->count('e.employee_id');
        $activeDutyCount = max(0, $totalEmployees - $inactiveDutyCount);
        $staffCategories = $this->getExclusiveStaffCategoryCounts(
            $unitIds,
            $allowedStaffTypes,
            $dataDomain,
            $rankId,
            ! empty($filters['employee_id']) ? (string) $filters['employee_id'] : null
        );

        $genderCounts = (clone $empQuery)->selectRaw("
            COUNT(DISTINCT CASE WHEN LOWER(TRIM(e.gender)) IN ('m', 'male', 'ذكر') THEN e.employee_id END) as male_count,
            COUNT(DISTINCT CASE WHEN LOWER(TRIM(e.gender)) IN ('f', 'female', 'أنثى', 'انثى') THEN e.employee_id END) as female_count,
            COUNT(DISTINCT CASE
                WHEN COALESCE(LOWER(TRIM(e.gender)), '') NOT IN ('m', 'male', 'ذكر', 'f', 'female', 'أنثى', 'انثى')
                THEN e.employee_id END
            ) as unspecified_gender_count
        ")->first();
        $maleCount = (int) ($genderCounts->male_count ?? 0);
        $femaleCount = (int) ($genderCounts->female_count ?? 0);
        $unspecifiedGenderCount = (int) ($genderCounts->unspecified_gender_count ?? 0);

        $scopedEmpIdsSub = (clone $empQuery)->select('e.employee_id');

        // طھظˆط²ظٹط¹ ط§ظ„ط±طھط¨ ط§ظ„ط¹ظ„ظ…ظٹط© ط¹ط¨ط± ظٹطھط¯ط±ط¬_ط¨ط±طھط¨ط© (ظ…ظ‚ظٹط¯ ط¨ط§ظ„ظ†ط·ط§ظ‚ ط§ظ„ظ…ظƒط§ظ†ظٹ ظˆط§ظ„ظ†ظˆط¹ظٹ)
        $ranksDistribution = DB::table('academic_ranks as ar')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('ar.academic_rank_id', '=', 'arh.academic_rank_id')
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_n WHERE arh_n.employee_id = arh.employee_id AND arh_n.start_date > arh.start_date)');
            })
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'arh.employee_id', '=', 'se.employee_id')
            ->select(
                'ar.academic_rank_id',
                'ar.rank_name_ar',
                'ar.rank_order',
                DB::raw('COUNT(DISTINCT se.employee_id) as total')
            )
            ->groupBy('ar.academic_rank_id', 'ar.rank_name_ar', 'ar.rank_order')
            ->orderBy('ar.rank_order')
            ->get();

        // طھظˆط²ظٹط¹ ط§ظ„ظ…ط¤ظ‡ظ„ط§طھ ط§ظ„ط¹ظ„ظ…ظٹط© (ظ…ظ‚ظٹط¯ ط¨ط§ظ„ظ†ط·ط§ظ‚ ط§ظ„ظ…ظƒط§ظ†ظٹ ظˆط§ظ„ظ†ظˆط¹ظٹ)
        $qualificationsDistribution = DB::table('qualification_levels as ql')
            ->leftJoin('employee_qualifications as eq', 'ql.qualification_level_id', '=', 'eq.qualification_level_id')
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'eq.employee_id', '=', 'se.employee_id')
            ->select(
                'ql.qualification_level_id',
                'ql.level_name_ar',
                'ql.level_order',
                DB::raw('COUNT(DISTINCT se.employee_id) as total')
            )
            ->groupBy('ql.qualification_level_id', 'ql.level_name_ar', 'ql.level_order')
            ->orderBy('ql.level_order')
            ->get();

        // 2. ط§ظ„ظ…ط­ظˆط± ط§ظ„ط«ط§ظ†ظٹ: ط§ظ„ط£ط±ط´ظٹظپ ظˆط§ظ„ظ…ط³طھظˆط¯ط¹ ط§ظ„ط±ظ‚ظ…ظٹ
        $hasCategoryRestriction = $this->hasCategoryRestriction($allowedStaffTypes, $dataDomain);

        $canViewConfidential = (bool) ($filters['can_view_confidential'] ?? false);
        $viewerEmployeeId = ! empty($filters['viewer_employee_id']) && \Illuminate\Support\Str::isUuid((string) $filters['viewer_employee_id'])
            ? (string) $filters['viewer_employee_id']
            : null;

        $applyConfFilter = function ($q, string $alias = 'd') use ($canViewConfidential, $viewerEmployeeId): void {
            if ($canViewConfidential) {
                return;
            }
            $q->where(function ($sub) use ($alias, $viewerEmployeeId): void {
                $sub->where("{$alias}.is_confidential", false);
                if (! empty($viewerEmployeeId)) {
                    $sub->orWhere("{$alias}.employee_id", $viewerEmployeeId);
                }
            });
        };

        $docQuery = DB::table('documents as d')
            ->whereIn('d.employee_id', clone $scopedEmpIdsSub);
        $applyConfFilter($docQuery, 'd');
        if ($periodStart) {
            $docQuery->where('d.created_at', '>=', $periodStart);
        }

        $totalDocuments = (clone $docQuery)->count();

        $documentsByType = DB::table('document_types as dt')
            ->leftJoin('documents as d', function ($j) use ($scopedEmpIdsSub, $periodStart, $applyConfFilter) {
                $j->on('dt.document_type_id', '=', 'd.document_type_id');
                $j->whereIn('d.employee_id', clone $scopedEmpIdsSub);
                $applyConfFilter($j, 'd');
                if ($periodStart) {
                    $j->where('d.created_at', '>=', $periodStart);
                }
            })
            ->select(
                'dt.document_type_id',
                'dt.type_name_ar',
                DB::raw('COUNT(d.document_id) as total')
            )
            ->groupBy('dt.document_type_id', 'dt.type_name_ar')
            ->orderByDesc('total')
            ->get();

        $versionQuery = DB::table('document_versions as dv')
            ->join('documents as d', 'dv.document_id', '=', 'd.document_id')
            ->whereIn('d.employee_id', clone $scopedEmpIdsSub);
        $applyConfFilter($versionQuery, 'd');
        if ($periodStart) {
            $versionQuery->where('d.created_at', '>=', $periodStart);
        }

        $totalVersions = (clone $versionQuery)->count('dv.document_version_id');
        $totalBytes = 0.0;
        $totalStorageMB = 0.0;
        $totalStorageGB = 0.0;
        $avgFileSizeKB = 0.0;

        $mimeBuckets = [];
        foreach ((clone $versionQuery)->get(['dv.original_file_name', 'dv.storage_key']) as $vRow) {
            $ext = strtolower(pathinfo((string) ($vRow->original_file_name ?? ''), PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'pdf' => 'application/pdf',
                'jpg', 'jpeg', 'png', 'gif', 'webp' => 'image/'.$ext,
                default => 'application/octet-stream',
            };
            $mimeBuckets[$mime] = ($mimeBuckets[$mime] ?? 0) + 1;
        }
        arsort($mimeBuckets);

        $storageByMime = collect($mimeBuckets)->map(function ($count, $mime) {
            $label = str_contains($mime, 'pdf')
                ? 'ملفات PDF'
                : (str_contains($mime, 'image') ? 'صور رقمية' : 'مستندات أخرى');

            return (object) [
                'mime' => $mime,
                'count' => (int) $count,
                'total_bytes' => 0,
                'size_mb' => 0.0,
                'label' => $label,
            ];
        })->values();

        $expiredDocumentsCount = 0;

        $documentsWithoutFilesQuery = DB::table('documents as d')
            ->leftJoin('document_versions as dv', 'd.document_id', '=', 'dv.document_id')
            ->whereNull('dv.document_version_id')
            ->whereIn('d.employee_id', clone $scopedEmpIdsSub);
        $applyConfFilter($documentsWithoutFilesQuery, 'd');
        $documentsWithoutFilesCount = $documentsWithoutFilesQuery->count();

        $employeesWithDocsCount = (clone $empQuery)
            ->whereExists(function ($q) use ($applyConfFilter) {
                $q->select(DB::raw(1))
                    ->from('documents as d')
                    ->whereColumn('d.employee_id', 'e.employee_id');
                $applyConfFilter($q, 'd');
            })
            ->distinct()
            ->count('e.employee_id');

        $archiveCompletenessRate = $totalEmployees > 0
            ? round(($employeesWithDocsCount / $totalEmployees) * 100, 1)
            : 0;

        // 3. ط§ظ„ظ…ط­ظˆط± ط§ظ„ط«ط§ظ„ط«: ط¬ظˆط¯ط© ط§ظ„ط¨ظٹط§ظ†ط§طھ ظˆط§ظƒطھظ…ط§ظ„ ط§ظ„ط³ط¬ظ„ط§طھ
        $employeesWithoutDocsCount = max(0, $totalEmployees - $employeesWithDocsCount);

        $employeesWithoutQualCount = (clone $empQuery)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('employee_qualifications as eq')
                    ->whereColumn('eq.employee_id', 'e.employee_id');
            })
            ->distinct()
            ->count('e.employee_id');

        $missingNationalIdCount = (clone $empQuery)
            ->where(function ($q) {
                $q->whereNull('e.national_id')->orWhere('e.national_id', '');
            })
            ->distinct()
            ->count('e.employee_id');

        $missingPhoneCount = (clone $empQuery)
            ->where(function ($q) {
                $q->whereNull('e.phone_number')->orWhere('e.phone_number', '');
            })
            ->distinct()
            ->count('e.employee_id');

        $qualityScore = 100;
        if ($totalEmployees > 0) {
            $penalties = 0;
            $penalties += ($employeesWithoutDocsCount / $totalEmployees) * 35;
            $penalties += ($employeesWithoutQualCount / $totalEmployees) * 25;
            $penalties += ($missingNationalIdCount / $totalEmployees) * 25;
            $penalties += ($missingPhoneCount / $totalEmployees) * 15;
            $qualityScore = max(0, round(100 - $penalties, 1));
        }

        $incompleteQuery = DB::table('employees as e')
            ->leftJoin('employee_organizational_units as eou', function ($j) {
                $j->on('e.employee_id', '=', 'eou.employee_id')
                    ->where('eou.is_primary_unit', true)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_latest WHERE eou_latest.employee_id = e.employee_id AND eou_latest.is_primary_unit = true AND eou_latest.start_date > eou.start_date)');
            })
            ->leftJoin('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('e.employee_id', '=', 'arh.employee_id')
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_n WHERE arh_n.employee_id = arh.employee_id AND arh_n.start_date > arh.start_date)');
            })
            ->leftJoin('academic_ranks as ar', 'arh.academic_rank_id', '=', 'ar.academic_rank_id')
            ->whereIn('e.employee_id', clone $scopedEmpIdsSub)
            ->where(function ($q) {
                $q->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))->from('documents')->whereColumn('documents.employee_id', 'e.employee_id');
                })->orWhereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))->from('employee_qualifications')->whereColumn('employee_qualifications.employee_id', 'e.employee_id');
                })->orWhereNull('e.national_id')->orWhere('e.national_id', '');
            });

        $incompleteEmployees = $incompleteQuery
            ->select(
                'e.employee_id',
                'e.employee_number',
                'e.full_name_ar',
                'ou.unit_name_ar as college_name',
                'ar.rank_name_ar',
                'e.national_id',
                'e.phone_number',
                $canViewConfidential
                    ? DB::raw('(SELECT COUNT(*) FROM documents WHERE documents.employee_id = e.employee_id) as doc_count')
                    : DB::raw('(SELECT COUNT(*) FROM documents WHERE documents.employee_id = e.employee_id AND (documents.is_confidential = FALSE'.($viewerEmployeeId ? " OR documents.employee_id = '{$viewerEmployeeId}'" : '').')) as doc_count'),
                DB::raw('(SELECT COUNT(*) FROM employee_qualifications WHERE employee_qualifications.employee_id = e.employee_id) as qual_count')
            )
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $row->has_national_id = ! empty($row->national_id);
                $row->has_phone_number = ! empty($row->phone_number);
                unset($row->national_id, $row->phone_number);

                return $row;
            });

        // 4. ط§ظ„ظ…ط­ظˆط± ط§ظ„ط±ط§ط¨ط¹: ط§ظ„ظƒظ„ظٹط§طھ ظˆط³ط¹ط© ط§ظ„ظ‡ظٹظƒظ„ ط§ظ„طھظ†ط¸ظٹظ…ظٹ (ط¯ط¹ظ… ظƒط§ظپط© ظ…ط³طھظˆظٹط§طھ ط§ظ„ط¹ظ…ظ‚ ظˆظ…ظ†ط¹ طھظƒط±ط§ط± ط§ظ„طھظ†ط³ظٹط¨ ط§ظ„ظ…ط؛ظ„ظ‚)
        $latestPrimaryUnits = DB::table('employee_organizational_units as eou')
            ->joinSub(clone $scopedEmpIdsSub, 'se', 'eou.employee_id', '=', 'se.employee_id')
            ->where('eou.is_primary_unit', true)
            ->orderBy('eou.employee_id')
            ->orderByDesc('eou.start_date');

        if (DB::getDriverName() === 'pgsql') {
            $empUnitRows = DB::table('employee_organizational_units as eou')
                ->joinSub(clone $scopedEmpIdsSub, 'se', 'eou.employee_id', '=', 'se.employee_id')
                ->where('eou.is_primary_unit', true)
                ->selectRaw('DISTINCT ON (eou.employee_id) eou.employee_id, eou.organizational_unit_id')
                ->orderBy('eou.employee_id')
                ->orderByDesc('eou.start_date')
                ->get();
        } else {
            $empUnitRows = $latestPrimaryUnits
                ->select('eou.employee_id', 'eou.organizational_unit_id')
                ->get()
                ->unique('employee_id');
        }

        $unitEmpCounts = [];
        foreach ($empUnitRows as $euRow) {
            $uid = (string) $euRow->organizational_unit_id;
            $unitEmpCounts[$uid] = ($unitEmpCounts[$uid] ?? 0) + 1;
        }

        $collegesStats = OrganizationalUnit::accessibleTopBranches($unitIds)
            ->filter(function (OrganizationalUnit $u): bool {
                $code = strtolower((string) $u->unit_type);

                return in_array($code, ['faculty', 'college', 'center', 'institute'], true)
                    || ($u->is_top_branch && ! in_array($code, ['university', 'administration', 'department', 'office', 'unit', 'other'], true));
            })
            ->map(function (OrganizationalUnit $branch) use ($unitEmpCounts): object {
                $descendants = OrganizationalUnit::selfAndDescendantIds($branch->organizational_unit_id);
                $staffSum = 0;
                foreach ($descendants as $dId) {
                    $staffSum += $unitEmpCounts[$dId] ?? 0;
                }

                return (object) [
                    'organizational_unit_id' => $branch->organizational_unit_id,
                    'unit_name_ar' => $branch->unit_name_ar,
                    'departments_count' => max(0, count($descendants) - 1),
                    'staff_count' => $staffSum,
                ];
            })
            ->sortByDesc('staff_count')
            ->values();

        // 5. ط§ظ„ظ…ط­ظˆط± ط§ظ„ط®ط§ظ…ط³: ط§ظ„ظ‚ط±ط§ط±ط§طھ ط§ظ„ط¥ط¯ط§ط±ظٹط© (ط­ط§ظ„ط© ط³ط§ط±ظٹ 0/1)
        $decisionScopeQuery = DB::table('employee_decisions as ed');
        $applyDecisionPopulation = function ($query) use ($scopedEmpIdsSub): void {
            $query->whereExists(function ($sub) use ($scopedEmpIdsSub) {
                $sub->select(DB::raw(1))
                    ->from('employee_decision_members as edm')
                    ->whereColumn('edm.decision_id', 'ed.decision_id')
                    ->whereIn('edm.employee_id', clone $scopedEmpIdsSub);
            });
        };
        if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
            $applyDecisionPopulation($decisionScopeQuery);
        }
        if ($periodStart) {
            $decisionScopeQuery->where('ed.issue_date', '>=', $periodStart->toDateString());
        }
        $totalDecisions = (clone $decisionScopeQuery)->count();

        $decisionsByStatus = (clone $decisionScopeQuery)
            ->select(
                DB::raw("CASE WHEN ed.is_valid THEN 'ط³ط§ط±ظچ ظˆظ†ط§ظپط°' ELSE 'ط؛ظٹط± ط³ط§ط±ظچ / ظ…ظ†طھظ‡ظچ' END as status_name_ar"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('ed.is_valid')
            ->get();

        $decisionsByType = DB::table('decision_types as dt')
            ->leftJoin('employee_decisions as ed', function ($j) use ($unitIds, $hasCategoryRestriction, $rankId, $periodStart, $applyDecisionPopulation) {
                $j->on('dt.decision_type_id', '=', 'ed.decision_type_id');
                if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
                    $applyDecisionPopulation($j);
                }
                if ($periodStart) {
                    $j->where('ed.issue_date', '>=', $periodStart->toDateString());
                }
            })
            ->select('dt.decision_type_id', 'dt.type_name_ar', DB::raw('COUNT(ed.decision_id) as total'))
            ->groupBy('dt.decision_type_id', 'dt.type_name_ar')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        // 6. ط§ظ„ظ…ط­ظˆط± ط§ظ„ط³ط§ط¯ط³: ط³ط¬ظ„ ط§ظ„ط£ظ†ط´ط·ط© ظˆط§ظ„ط±ظ‚ط§ط¨ط© (ظ…ط¹ط·ظ„ ط§ظپطھط±ط§ط¶ظٹط§ظ‹ ط¹ظ† ظƒط§ط´ ط§ظ„ظ„ظˆط­ط© ط§ظ„ط¥ط­طµط§ط¦ظٹط© ظ„ط¹ط¯ظ… ظƒط´ظپ ط­ط±ظƒط§طھ ظˆط¹ظ†ط§ظˆظٹظ† IP ظ„ط؛ظٹط± ط§ظ„ظ…ط®ظˆظ„ظٹظ†)
        $includeAuditSummary = (bool) ($filters['include_audit_summary'] ?? false);
        $totalAuditLogs = 0;
        $successfulLogins = 0;
        $failedLogins = 0;
        $documentsUploadedLogs = 0;
        $recentAuditLogs = [];

        if ($includeAuditSummary && $unitIds === null && ! $hasCategoryRestriction) {
            $auditBase = DB::table('audit_logs');
            if ($periodStart) {
                $auditBase->where('occurred_at', '>=', $periodStart);
            }
            $totalAuditLogs = (clone $auditBase)->count();
            $successfulLogins = (clone $auditBase)->where('action_code', 'LOGIN')->count();
            $failedLogins = (clone $auditBase)->where('action_code', 'LOGIN_FAILED')->count();
            $documentsUploadedLogs = (clone $auditBase)->where('action_code', 'DOCUMENT_UPLOAD')->count();

            $recentAuditLogs = DB::table('audit_logs as al')
                ->leftJoin('app_users as u', 'al.user_id', '=', 'u.user_id')
                ->leftJoin('employees as e', 'u.employee_id', '=', 'e.employee_id')
                ->when($periodStart, fn ($q) => $q->where('al.occurred_at', '>=', $periodStart))
                ->select(
                    'al.audit_log_id',
                    'al.action_code',
                    'al.entity_name',
                    'al.occurred_at',
                    'al.ip_address',
                    'u.username',
                    DB::raw("COALESCE(e.full_name_ar, u.username, 'ظ…ط³طھط®ط¯ظ… ط§ظ„ظ†ط¸ط§ظ…') as user_full_name")
                )
                ->orderByDesc('al.occurred_at')
                ->limit(10)
                ->get()
                ->map(function ($log) {
                    $log->action_label = match ($log->action_code) {
                        'DOCUMENT_UPLOAD' => 'ط±ظپط¹ ظˆط«ظٹظ‚ط© ط¬ط¯ظٹط¯ط©',
                        'DOCUMENT_DELETE' => 'ط­ط°ظپ ظˆط«ظٹظ‚ط©',
                        'DOCUMENT_VERSION_UPGRADE' => 'طھط­ط¯ظٹط« ط¥طµط¯ط§ط± ظˆط«ظٹظ‚ط©',
                        'LOGIN' => 'طھط³ط¬ظٹظ„ ط¯ط®ظˆظ„ ظ†ط§ط¬ط­',
                        'LOGIN_FAILED' => 'ظ…ط­ط§ظˆظ„ط© ط¯ط®ظˆظ„ ظپط§ط´ظ„ط©',
                        'EMPLOYEE_CREATE' => 'ط¥ط¯ط±ط§ط¬ ظƒط§ط¯ط± ط¬ط¯ظٹط¯',
                        'EMPLOYEE_UPDATE' => 'طھط­ط¯ظٹط« ط¨ظٹط§ظ†ط§طھ ظƒط§ط¯ط±',
                        'DECISION_CREATE' => 'ط¥طµط¯ط§ط± ظ‚ط±ط§ط± ط¥ط¯ط§ط±ظٹ',
                        'DB_INSERT' => 'ط¥ط¯ط±ط§ط¬ ط³ط¬ظ„ (Trigger)',
                        'DB_UPDATE' => 'طھط¹ط¯ظٹظ„ ط³ط¬ظ„ (Trigger)',
                        'DB_DELETE' => 'ط­ط°ظپ ط³ط¬ظ„ (Trigger)',
                        default => $log->action_code,
                    };

                    return (array) $log;
                })->toArray();
        }

        // 7. ط£ط­ط¯ط« ط§ظ„ط³ط¬ظ„ط§طھ ط§ظ„ظ…ط¶ط§ظپط© ط¶ظ…ظ† ط§ظ„ظ†ط·ط§ظ‚ ط§ظ„ظ…ظƒط§ظ†ظٹ ظˆط§ظ„ظ†ظˆط¹ظٹ
        $recentEmployeesQuery = Employee::with([
            'currentUnitAssignment.organizationalUnit',
            'academicStaff.currentRankAssignment.academicRank',
            'currentEmployment.jobTitle',
            'currentEmployment.employmentStatus',
        ])
            ->approvedOnly()
            ->ofStaffCategories($allowedStaffTypes)
            ->orderByDesc('first_appointment_date')
            ->limit(8);

        if ($unitIds !== null) {
            if (empty($unitIds)) {
                $recentEmployeesQuery->whereRaw('1 = 0');
            } else {
                $recentEmployeesQuery->whereHas('unitAssignments', function ($rec) use ($unitIds) {
                    $rec->whereIn('organizational_unit_id', $unitIds)
                        ->where('is_primary_unit', true);
                });
            }
        }
        $recentEmployees = $recentEmployeesQuery->get();

        // 8. ط§ظ„ظ…طµظپظˆظپط§طھ ط§ظ„ط¥ط­طµط§ط¦ظٹط© ط§ظ„ط³طھط© (ظ…ظ‚ظٹط¯ط© ط¨ط§ظ„ظ†ط·ط§ظ‚ ط§ظ„ظ…ظƒط§ظ†ظٹ ظˆط§ظ„ظ†ظˆط¹ظٹ)
        $excelMatrices = $this->computeOfficialMatrices($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain);

        $allCollegesQuery = OrganizationalUnit::whereHas('unitType', function ($q) {
            $q->where('is_top_branch', true)
                ->where('scope_level', '!=', 'university');
        });
        if ($scopeUnitIds !== null) {
            if (empty($scopeUnitIds)) {
                $allCollegesQuery->whereRaw('1 = 0');
            } else {
                $allCollegesQuery->where(function ($q) use ($scopeUnitIds) {
                    $q->whereIn('organizational_unit_id', $scopeUnitIds)
                        ->orWhereHas('children', fn ($c) => $c->whereIn('organizational_unit_id', $scopeUnitIds));
                });
            }
        }
        $allColleges = $allCollegesQuery->orderBy('unit_name_ar')->get(['organizational_unit_id', 'unit_name_ar']);
        $allRanks = AcademicRank::orderBy('rank_order')->get(['academic_rank_id', 'rank_name_ar']);
        $collegesDistribution = $collegesStats;

        return compact(
            'filters',
            'totalEmployees',
            'academicCount',
            'adminCount',
            'contractCount',
            'activeDutyCount',
            'inactiveDutyCount',
            'staffCategories',
            'maleCount',
            'femaleCount',
            'unspecifiedGenderCount',
            'ranksDistribution',
            'qualificationsDistribution',
            'totalDocuments',
            'documentsByType',
            'totalBytes',
            'totalStorageMB',
            'totalStorageGB',
            'avgFileSizeKB',
            'storageByMime',
            'expiredDocumentsCount',
            'documentsWithoutFilesCount',
            'employeesWithDocsCount',
            'archiveCompletenessRate',
            'employeesWithoutDocsCount',
            'employeesWithoutQualCount',
            'missingNationalIdCount',
            'missingPhoneCount',
            'qualityScore',
            'incompleteEmployees',
            'collegesStats',
            'collegesDistribution',
            'totalDecisions',
            'decisionsByStatus',
            'decisionsByType',
            'totalAuditLogs',
            'successfulLogins',
            'failedLogins',
            'documentsUploadedLogs',
            'recentAuditLogs',
            'recentEmployees',
            'excelMatrices',
            'allColleges',
            'allRanks'
        );
    }

    public function computeOfficialMatrices(?string $collegeId = null, ?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all', ?string $employeeId = null): array
    {
        $normalizedTypes = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);
        $version = (int) Cache::get('uas_stats_version', 1);
        $cacheKey = 'uas_v'.$version.'_official_matrices_population'.self::EMPLOYEE_POPULATION_CACHE_VERSION.'_'.md5(json_encode([$collegeId, $scopeUnitIds, $normalizedTypes, $dataDomain, $employeeId]));

        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        } catch (\Throwable) {
            // ignore cache failure
        }

        $unitIds = $this->resolveUnitFilter($collegeId, $scopeUnitIds);

        $baseQuery = $this->buildScopedEmployeeQuery($unitIds, $normalizedTypes, $dataDomain, null, true, $employeeId);
        $scopedEmpIdsSub = (clone $baseQuery)->select('e.employee_id');

        // 1. ط§ظ„ط¬ظ†ط³
        $genderRows = (clone $baseQuery)
            ->select(
                DB::raw("CASE
                    WHEN LOWER(TRIM(e.gender)) IN ('m', 'male', 'ذكر') THEN 'ذكر'
                    WHEN LOWER(TRIM(e.gender)) IN ('f', 'female', 'أنثى', 'انثى') THEN 'أنثى'
                    ELSE 'غير محدد'
                END as name"),
                DB::raw('COUNT(DISTINCT e.employee_id) as count')
            )
            ->groupBy('name')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($g) => ['name' => $g->name, 'count' => (int) $g->count])
            ->toArray();

        $matrixGender = [
            'chart_title' => 'إحصائية عدد الذكور والإناث',
            'col_label' => 'الجنس',
            'header_label' => 'الجنس',
            'header_bg' => 'bg-[#244c6b]',
            'chart_id' => 'chartGender',
            'rows' => $genderRows,
            'total' => array_sum(array_column($genderRows, 'count')),
            'labels' => array_column($genderRows, 'name'),
            'data' => array_column($genderRows, 'count'),
            'colors' => ['#4682b4', '#d9534f', '#a0aec0'],
        ];

        // 2. ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط© ط§ظ„ط­ط§ظ„ظٹط© ط¹ط¨ط± ظٹطھط¯ط±ط¬_ط¨ط±طھط¨ط© â€” ط¯ظٹظ†ط§ظ…ظٹظƒظٹ ظ…ظ† ط¬ط¯ظˆظ„ academic_ranks ظˆظ…ظ‚ظٹط¯ ط¨ط§ظ„ظ†ط·ط§ظ‚
        $rankQuery = DB::table('academic_ranks as ar')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('ar.academic_rank_id', '=', 'arh.academic_rank_id')
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_n WHERE arh_n.employee_id = arh.employee_id AND arh_n.start_date > arh.start_date)');
            })
            ->leftJoin('academic_staff as acs', 'arh.employee_id', '=', 'acs.employee_id')
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'acs.employee_id', '=', 'se.employee_id')
            ->select(
                'ar.rank_name_ar as name',
                DB::raw('COUNT(DISTINCT se.employee_id) as count')
            )
            ->groupBy('ar.academic_rank_id', 'ar.rank_name_ar', 'ar.rank_order')
            ->orderBy('ar.rank_order')
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->count])
            ->toArray();

        $unrankedAcademicCount = DB::table('academic_staff as acs')
            ->joinSub(clone $scopedEmpIdsSub, 'se', 'acs.employee_id', '=', 'se.employee_id')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('acs.employee_id', '=', 'arh.employee_id')
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_n WHERE arh_n.employee_id = arh.employee_id AND arh_n.start_date > arh.start_date)');
            })
            ->whereNull('arh.academic_rank_id')
            ->count(DB::raw('DISTINCT acs.employee_id'));
        if ($unrankedAcademicCount > 0) {
            $rankQuery[] = ['name' => 'ط؛ظٹط± ظ…ط­ط¯ط¯', 'count' => (int) $unrankedAcademicCount];
        }

        $matrixRanks = [
            'chart_title' => 'ط¥ط­طµط§ط¦ظٹط© ط¨ط­ط³ط¨ ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©',
            'col_label' => 'ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©',
            'header_label' => 'ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©',
            'header_bg' => 'bg-[#1c6b82]',
            'chart_id' => 'chartRanks',
            'rows' => $rankQuery,
            'total' => array_sum(array_column($rankQuery, 'count')),
            'labels' => array_column($rankQuery, 'name'),
            'data' => array_column($rankQuery, 'count'),
            'color' => '#d0533f',
        ];

        // 3. ط§ظ„ظ…ظˆظ‚ظپ ط§ظ„ظˆط¸ظٹظپظٹ â€” ط¯ظٹظ†ط§ظ…ظٹظƒظٹ ظ…ظ† ط¬ط¯ظˆظ„ job_positions
        $posQuery = DB::table('job_positions as jp')
            ->leftJoin('employment_records as er', function ($j) {
                $j->on('jp.job_position_id', '=', 'er.job_position_id')
                    ->where('er.is_primary', true)
                    ->whereNull('er.end_date');
            })
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'er.employee_id', '=', 'se.employee_id')
            ->select(
                'jp.position_name_ar as name',
                DB::raw('COUNT(DISTINCT se.employee_id) as count')
            )
            ->groupBy('jp.job_position_id', 'jp.position_name_ar')
            ->orderByDesc('count')
            ->orderBy('jp.position_name_ar')
            ->get()
            ->map(fn ($p) => ['name' => $p->name, 'count' => (int) $p->count])
            ->toArray();

        $unassignedPosCount = (clone $baseQuery)
            ->whereNull('jp.job_position_id')
            ->count(DB::raw('DISTINCT e.employee_id'));
        if ($unassignedPosCount > 0) {
            $posQuery[] = ['name' => 'ط؛ظٹط± ظ…ط­ط¯ط¯', 'count' => (int) $unassignedPosCount];
        }

        $matrixPosition = [
            'chart_title' => 'ط§ط­طµط§ط¦ظٹط© ط¨ط­ط³ط¨ ط§ظ„ظ…ظˆظ‚ظپ ط§ظ„ظˆط¸ظٹظپظٹ',
            'col_label' => 'ط§ظ„ظ…ظˆظ‚ظپ ط§ظ„ظˆط¸ظٹظپظٹ',
            'header_label' => 'ط§ظ„ظ…ظˆظ‚ظپ ط§ظ„ظˆط¸ظٹظپظٹ',
            'header_bg' => 'bg-[#5c467d]',
            'chart_id' => 'chartPosition',
            'rows' => $posQuery,
            'total' => array_sum(array_column($posQuery, 'count')),
            'labels' => array_column($posQuery, 'name'),
            'data' => array_column($posQuery, 'count'),
            'color' => '#8770a9',
        ];

        // 4. ط§ظ„ط¯ط±ط¬ط© ط§ظ„ط¥ط¯ط§ط±ظٹط© ط§ظ„ط­ط§ظ„ظٹط© â€” ط¯ظٹظ†ط§ظ…ظٹظƒظٹ ظ…ظ† ط¬ط¯ظˆظ„ job_grades
        $latestGradeSub = DB::table('administrative_grade_histories as agh')
            ->whereRaw('NOT EXISTS (SELECT 1 FROM administrative_grade_histories agh_n WHERE agh_n.employee_id = agh.employee_id AND agh_n.start_date > agh.start_date)')
            ->select('agh.employee_id', 'agh.job_grade_id');

        $payQuery = DB::table('job_grades as jg')
            ->leftJoinSub($latestGradeSub, 'lg', 'jg.job_grade_id', '=', 'lg.job_grade_id')
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'lg.employee_id', '=', 'se.employee_id')
            ->select(
                'jg.grade_name_ar as name',
                DB::raw('COUNT(DISTINCT se.employee_id) as count')
            )
            ->groupBy('jg.job_grade_id', 'jg.grade_name_ar')
            ->orderByDesc('count')
            ->orderBy('jg.grade_name_ar')
            ->get()
            ->map(fn ($p) => ['name' => $p->name, 'count' => (int) $p->count])
            ->toArray();

        $unassignedPayCount = (clone $baseQuery)
            ->leftJoinSub($latestGradeSub, 'lg', 'e.employee_id', '=', 'lg.employee_id')
            ->whereNull('lg.job_grade_id')
            ->count(DB::raw('DISTINCT e.employee_id'));
        if ($unassignedPayCount > 0) {
            $payQuery[] = ['name' => 'ط؛ظٹط± ظ…ط­ط¯ط¯', 'count' => (int) $unassignedPayCount];
        }

        $matrixPayroll = [
            'chart_title' => 'ط¥ط­طµط§ط¦ظٹط© ط¨ط­ط³ط¨ ط§ظ„ط¯ط±ط¬ط© ط§ظ„ظˆط¸ظٹظپظٹط©',
            'col_label' => 'ط§ظ„ط¯ط±ط¬ط© ط§ظ„ظˆط¸ظٹظپظٹط©',
            'header_label' => 'ط§ظ„ط¯ط±ط¬ط© ط§ظ„ظˆط¸ظٹظپظٹط©',
            'header_bg' => 'bg-[#4d6637]',
            'chart_id' => 'chartPayroll',
            'rows' => $payQuery,
            'total' => array_sum(array_column($payQuery, 'count')),
            'labels' => array_column($payQuery, 'name'),
            'data' => array_column($payQuery, 'count'),
            'color' => '#cc4c39',
        ];

        // 5. ط§ظ„ظ…ط¤ظ‡ظ„ ط§ظ„ط¹ظ„ظ…ظٹ (ظ…ظ‚ظٹط¯ ط¨ط§ظ„ظ†ط·ط§ظ‚ ط§ظ„ظ…ظƒط§ظ†ظٹ ظˆط§ظ„ظ†ظˆط¹ظٹ)
        $highestQualifications = DB::table('employee_qualifications as eq')
            ->join('qualification_levels as ql_h', 'ql_h.qualification_level_id', '=', 'eq.qualification_level_id')
            ->selectRaw('DISTINCT ON (eq.employee_id) eq.employee_id, eq.qualification_level_id')
            ->orderBy('eq.employee_id')
            ->orderByDesc('ql_h.level_order')
            ->orderByDesc('eq.graduation_date');

        $qualQuery = DB::table('qualification_levels as ql')
            ->leftJoinSub($highestQualifications, 'highest_qual', 'ql.qualification_level_id', '=', 'highest_qual.qualification_level_id')
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'highest_qual.employee_id', '=', 'se.employee_id')
            ->select(
                'ql.level_name_ar as name',
                DB::raw('COUNT(DISTINCT se.employee_id) as count')
            )
            ->groupBy('ql.qualification_level_id', 'ql.level_name_ar', 'ql.level_order')
            ->orderBy('ql.level_order')
            ->get()
            ->map(fn ($q) => ['name' => $q->name, 'count' => (int) $q->count])
            ->toArray();

        $matrixQualifications = [
            'chart_title' => 'ط§ط­طµط§ط¦ظٹط© ط¨ط­ط³ط¨ ط§ظ„ظ…ط¤ظ‡ظ„ ط§ظ„ط¹ظ„ظ…ظٹ',
            'col_label' => 'ط§ظ„ظ…ط¤ظ‡ظ„ ط§ظ„ط¹ظ„ظ…ظٹ',
            'header_label' => 'ط§ظ„ظ…ط¤ظ‡ظ„ ط§ظ„ط¹ظ„ظ…ظٹ',
            'header_bg' => 'bg-[#6b582b]',
            'chart_id' => 'chartQualifications',
            'rows' => $qualQuery,
            'total' => array_sum(array_column($qualQuery, 'count')),
            'labels' => array_column($qualQuery, 'name'),
            'data' => array_column($qualQuery, 'count'),
            'color' => '#b82e24',
        ];

        // 6. ط§ظ„ط­ط§ظ„ط© ط§ظ„ظˆط¸ظٹظپظٹط© â€” ط¯ظٹظ†ط§ظ…ظٹظƒظٹ ظ…ظ† ط¬ط¯ظˆظ„ employment_statuses
        $acadQuery = DB::table('employment_statuses as es')
            ->leftJoin('employment_records as er', function ($j) {
                $j->on('es.employment_status_id', '=', 'er.employment_status_id')
                    ->where('er.is_primary', true)
                    ->whereNull('er.end_date');
            })
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'er.employee_id', '=', 'se.employee_id')
            ->select(
                'es.status_name_ar as name',
                DB::raw('COUNT(DISTINCT se.employee_id) as count')
            )
            ->groupBy('es.employment_status_id', 'es.status_name_ar')
            ->orderByDesc('count')
            ->orderBy('es.status_name_ar')
            ->get()
            ->map(fn ($s) => ['name' => $s->name, 'count' => (int) $s->count])
            ->toArray();

        $unassignedStatusCount = (clone $baseQuery)
            ->whereNull('es.employment_status_id')
            ->count(DB::raw('DISTINCT e.employee_id'));
        if ($unassignedStatusCount > 0) {
            $acadQuery[] = ['name' => 'ط؛ظٹط± ظ…ط­ط¯ط¯', 'count' => (int) $unassignedStatusCount];
        }

        $matrixAcademicStatus = [
            'chart_title' => 'ط¥ط­طµط§ط¦ظٹط© ط§ظ„ظƒط§ط¯ط± ط­ط³ط¨ ط§ظ„ط­ط§ظ„ط© ط§ظ„ظˆط¸ظٹظپظٹط©',
            'col_label' => 'ط§ظ„ط­ط§ظ„ط© ط§ظ„ظˆط¸ظٹظپظٹط©',
            'header_label' => 'ط§ظ„ط­ط§ظ„ط© ط§ظ„ظˆط¸ظٹظپظٹط©',
            'header_bg' => 'bg-[#783636]',
            'chart_id' => 'chartAcademicStatus',
            'rows' => $acadQuery,
            'total' => array_sum(array_column($acadQuery, 'count')),
            'labels' => array_column($acadQuery, 'name'),
            'data' => array_column($acadQuery, 'count'),
            'color' => '#d0533f',
        ];

        $result = [
            'gender' => $matrixGender,
            'ranks' => $matrixRanks,
            'position' => $matrixPosition,
            'payroll' => $matrixPayroll,
            'qualifications' => $matrixQualifications,
            'academicStatus' => $matrixAcademicStatus,
        ];

        try {
            $version = (int) Cache::get('uas_stats_version', 1);
            $cacheKey = 'uas_v'.$version.'_official_matrices_population'.self::EMPLOYEE_POPULATION_CACHE_VERSION.'_'.md5(json_encode([$collegeId, $scopeUnitIds, $normalizedTypes, $dataDomain, $employeeId]));
            Cache::put($cacheKey, $result, 180);
        } catch (\Throwable) {
            // ignore cache write failure
        }

        return $result;
    }
}
