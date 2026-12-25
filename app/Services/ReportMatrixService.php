<?php

namespace App\Services;

use App\Models\EmployeeUnitAssignment;
use App\Models\OrganizationalUnit;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReportMatrixService
{
    /** @var array<string, list<string>> */
    private array $facultiesMemo = [];

    /** @var array<string, string> */
    private array $normalizedFacultyMemo = [];

    private function rememberMatrix(
        string $matrixCode,
        ?array $scopeUnitIds,
        callable $resolver,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        array $extraCacheContext = []
    ): array {
        $normalizedTypes = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);
        $version = (int) Cache::get('uas_stats_version', 1);
        $isDefaultFilter = $normalizedTypes === ['all'] && $dataDomain === 'all' && empty($extraCacheContext);
        $cacheKey = 'uas_v'.$version.'_population'.StatisticsService::EMPLOYEE_POPULATION_CACHE_VERSION.'_matrix_'.$matrixCode.'_'.md5(
            $isDefaultFilter
                ? json_encode($scopeUnitIds)
                : json_encode([$scopeUnitIds, $normalizedTypes, $dataDomain, $extraCacheContext])
        );

        try {
            return Cache::remember($cacheKey, 600, $resolver);
        } catch (\Throwable) {
            return $resolver();
        }
    }

    public function getFaculties(?array $scopeUnitIds = null): array
    {
        $memoKey = $scopeUnitIds === null ? '__all__' : md5(json_encode($scopeUnitIds));
        if (isset($this->facultiesMemo[$memoKey])) {
            return $this->facultiesMemo[$memoKey];
        }

        $dbFaculties = OrganizationalUnit::accessibleTopBranches($scopeUnitIds)
            ->filter(fn (OrganizationalUnit $u) => in_array(strtolower((string) $u->unit_type), ['faculty', 'college', 'center'], true))
            ->pluck('unit_name_ar')
            ->values()
            ->toArray();

        if ($scopeUnitIds !== null && empty($dbFaculties)) {
            return $this->facultiesMemo[$memoKey] = ['غير محدد'];
        }

        $ordered = [];
        foreach ($dbFaculties as $dbf) {
            $trimmed = trim((string) $dbf);
            if ($trimmed !== '' && ! in_array($trimmed, $ordered, true)) {
                $ordered[] = $trimmed;
            }
        }

        if (! in_array('غير محدد', $ordered, true)) {
            $ordered[] = 'غير محدد';
        }

        return $this->facultiesMemo[$memoKey] = $ordered;
    }

    public function normalizeFacultyName(?string $name): string
    {
        if (empty($name)) {
            return 'غير محدد';
        }

        $name = trim($name);
        if (isset($this->normalizedFacultyMemo[$name])) {
            return $this->normalizedFacultyMemo[$name];
        }

        $faculties = $this->getFaculties();

        foreach ($faculties as $fac) {
            if ($this->isSameFaculty($name, $fac)) {
                return $this->normalizedFacultyMemo[$name] = $fac;
            }
        }

        $this->normalizedFacultyMemo[$name] = 'غير محدد';

        $dbUnit = OrganizationalUnit::where('unit_name_ar', $name)->first();
        if ($dbUnit) {
            $branch = $dbUnit->rootBranchUnit();
            if ($branch && $branch->is_top_branch) {
                $branchName = trim((string) $branch->unit_name_ar);
                if ($branchName === '' || $branchName === $name) {
                    return $this->normalizedFacultyMemo[$name] = $name;
                }

                return $this->normalizedFacultyMemo[$name] = $this->normalizeFacultyName($branchName);
            }
            if ($dbUnit->parent && ! $dbUnit->parent->isRootUniversity()) {
                $parentName = trim((string) $dbUnit->parent->unit_name_ar);
                if ($parentName !== '' && $parentName !== $name) {
                    return $this->normalizedFacultyMemo[$name] = $this->normalizeFacultyName($parentName);
                }
            }
            if (in_array($dbUnit->unit_type, ['faculty', 'college', 'center'], true)) {
                return $this->normalizedFacultyMemo[$name] = $dbUnit->unit_name_ar;
            }
        }

        return $this->normalizedFacultyMemo[$name] = 'غير محدد';
    }

    private function cleanArabic(string $str): string
    {
        return ArabicSearchService::normalize($str);
    }

    private function isSameFaculty(string $a, string $b): bool
    {
        $ca = $this->cleanArabic($a);
        $cb = $this->cleanArabic($b);
        if ($ca === '' || $cb === '') {
            return false;
        }

        return $ca === $cb;
    }

    /**
     * بناء أعمدة المصفوفة ديناميكياً من المرجع الفعلي في قاعدة البيانات مع إدراج أي قيم إضافية في النتائج.
     *
     * @param  iterable<mixed>  $referenceNames
     * @param  iterable<object>  $records
     * @return list<string>
     */
    private function buildDynamicMatrixColumns(iterable $referenceNames, iterable $records, string $colProp = 'col_val'): array
    {
        $columns = [];
        $normalizedSeen = [];

        foreach ($referenceNames as $refName) {
            $label = trim((string) $refName);
            if ($label === '' || $label === 'غير محدد') {
                continue;
            }
            $norm = $this->cleanArabic($label);
            if (! isset($normalizedSeen[$norm])) {
                $columns[] = $label;
                $normalizedSeen[$norm] = true;
            }
        }

        foreach ($records as $row) {
            $val = trim((string) ($row->{$colProp} ?? ''));
            if ($val === '' || $val === 'غير محدد') {
                continue;
            }
            $norm = $this->cleanArabic($val);
            if (! isset($normalizedSeen[$norm])) {
                $columns[] = $val;
                $normalizedSeen[$norm] = true;
            }
        }

        $columns[] = 'غير محدد';

        return $columns;
    }

    /**
     * الاستعلام الأساسي الموحد لبناء المصفوفات وفق علاقة يعمل_في التاريخية والنطاق المزدوج
     */
    private function baseMatrixQuery(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        $population = app(StatisticsService::class)
            ->buildScopedEmployeeQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
            ->select('e.employee_id');

        $query = DB::table('employee_organizational_units as eou')
            ->join('employees as e', 'eou.employee_id', '=', 'e.employee_id')
            ->join('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
            ->where('ou.is_active', true)
            ->leftJoin('unit_types as ou_ut', 'ou.unit_type_id', '=', 'ou_ut.unit_type_id')
            ->leftJoin('organizational_units as parent', function ($join): void {
                $join->on('ou.parent_unit_id', '=', 'parent.organizational_unit_id')
                    ->where('parent.is_active', true);
            })
            ->leftJoin('organizational_units as grandparent', function ($join): void {
                $join->on('parent.parent_unit_id', '=', 'grandparent.organizational_unit_id')
                    ->where('grandparent.is_active', true);
            })
            ->whereIn('e.employee_id', $population)
            ->where('eou.is_primary_unit', true)
            ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_n WHERE eou_n.employee_id = e.employee_id AND eou_n.is_primary_unit = true AND eou_n.start_date > eou.start_date)');

        if ($scopeUnitIds !== null) {
            if (empty($scopeUnitIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('eou.organizational_unit_id', $scopeUnitIds);
            }
        }

        return $query;
    }

    private function facultyNameSql(): string
    {
        return "CASE
            WHEN COALESCE(ou_ut.is_top_branch, FALSE) = TRUE OR ou_ut.scope_level = 'faculty' THEN ou.unit_name_ar
            WHEN grandparent.parent_unit_id IS NOT NULL THEN grandparent.unit_name_ar
            WHEN parent.parent_unit_id IS NOT NULL THEN parent.unit_name_ar
            ELSE ou.unit_name_ar
        END as raw_faculty_name";
    }

    public function getMatrixEh1(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh1', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->select([
                    DB::raw($this->facultyNameSql()),
                    'ou.unit_name_ar as dept_name',
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'dept_name')
                ->get();

            $deptQuery = OrganizationalUnit::where(function ($q) {
                $q->ofType('department')->orWhere('unit_name_ar', 'عام');
            });
            if ($scopeUnitIds !== null) {
                $deptQuery->whereIn('organizational_unit_id', $scopeUnitIds);
            }

            $allDepts = $deptQuery->orderBy('unit_name_ar')
                ->pluck('unit_name_ar')
                ->unique()
                ->values()
                ->toArray();

            if (! in_array('عام', $allDepts)) {
                array_unshift($allDepts, 'عام');
            }

            return $this->formatMatrix('eh1', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب القسم', 'القسم', $records, $faculties, $allDepts, 'dept_name');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh2(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh2', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin('employment_records as er_p', function ($j) {
                    $j->on('e.employee_id', '=', 'er_p.employee_id')
                        ->where('er_p.is_primary', true)
                        ->whereNull('er_p.end_date');
                })
                ->leftJoin('job_positions as jp', 'er_p.job_position_id', '=', 'jp.job_position_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(NULLIF(jp.position_name_ar, ''), 'غير محدد') as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = $this->buildDynamicMatrixColumns(
                ReferenceCacheService::jobPositions()->pluck('position_name_ar'),
                $records
            );

            return $this->formatMatrix('eh2', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الموقف الوظيفي', 'الموقف الوظيفي', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh3(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh3', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin('employment_records as er', function ($j) {
                    $j->on('e.employee_id', '=', 'er.employee_id')
                        ->where('er.is_primary', true)
                        ->whereNull('er.end_date');
                })
                ->leftJoin('employment_statuses as es', 'er.employment_status_id', '=', 'es.employment_status_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(es.status_name_ar, 'غير محدد') as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = $this->buildDynamicMatrixColumns(
                ReferenceCacheService::employmentStatuses()->pluck('status_name_ar'),
                $records
            );

            return $this->formatMatrix('eh3', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الحالة ش اكاديمية', 'الحالة ش اكاديمية', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh4(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh4', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin('administrative_grade_histories as agh', function ($j) {
                    $j->on('e.employee_id', '=', 'agh.employee_id')
                        ->whereRaw('NOT EXISTS (SELECT 1 FROM administrative_grade_histories agh_n WHERE agh_n.employee_id = agh.employee_id AND agh_n.start_date > agh.start_date)');
                })
                ->leftJoin('job_grades as jg', 'agh.job_grade_id', '=', 'jg.job_grade_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(NULLIF(jg.grade_name_ar, ''), 'غير محدد') as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = $this->buildDynamicMatrixColumns(
                ReferenceCacheService::jobGrades()->pluck('grade_name_ar'),
                $records
            );

            return $this->formatMatrix('eh4', 'احصائية بعدد الكوادر في الكليات والمراكز بحسب الدرجة الوظيفية', 'الدرجة الوظيفية', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh5(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh5', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin('academic_rank_histories as arh', function ($j) {
                    $j->on('e.employee_id', '=', 'arh.employee_id')
                        ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_n WHERE arh_n.employee_id = arh.employee_id AND arh_n.start_date > arh.start_date)');
                })
                ->leftJoin('academic_ranks as ar', 'arh.academic_rank_id', '=', 'ar.academic_rank_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(ar.rank_name_ar, 'غير محدد') as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = $this->buildDynamicMatrixColumns(
                ReferenceCacheService::academicRanks()->pluck('rank_name_ar'),
                $records
            );

            return $this->formatMatrix('eh5', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الدرجة ش اكاديمية', 'الدرجة ش اكاديمية', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh6(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh6', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin('qualification_levels as aql', 'e.appointment_qual_level_id', '=', 'aql.qualification_level_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(
                        NULLIF(aql.level_name_ar, ''),
                        (
                            SELECT ql.level_name_ar
                            FROM employee_qualifications eq
                            JOIN qualification_levels ql ON eq.qualification_level_id = ql.qualification_level_id
                            WHERE eq.employee_id = e.employee_id
                            ORDER BY ql.level_order DESC, eq.graduation_date DESC NULLS LAST
                            LIMIT 1
                        ),
                        'غير محدد'
                    ) as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = $this->buildDynamicMatrixColumns(
                ReferenceCacheService::qualificationLevels()->sortByDesc('level_order')->pluck('level_name_ar'),
                $records
            );

            return $this->formatMatrix('eh6', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب المؤهل', 'المؤهل', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh7(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh7', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin('employment_records as er', function ($j) {
                    $j->on('e.employee_id', '=', 'er.employee_id')
                        ->where('er.is_primary', true)
                        ->whereNull('er.end_date');
                })
                ->leftJoin('job_positions as jp', 'er.job_position_id', '=', 'jp.job_position_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(NULLIF(jp.position_name_ar, ''), 'غير محدد') as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = $this->buildDynamicMatrixColumns(
                ReferenceCacheService::jobPositions()->pluck('position_name_ar'),
                $records
            );

            return $this->formatMatrix('eh7', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الموقف الوظيفي', 'الموقف الوظيفي', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh8(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh8', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("CASE
                        WHEN LOWER(TRIM(e.gender)) IN ('female', 'f', 'أنثى', 'انثى') THEN 'انثى'
                        ELSE 'ذكر'
                    END as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = ['ذكر', 'انثى'];

            return $this->formatMatrix('eh8', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الجنس', 'الجنس', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh9(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh9', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->join('hourly_contractors as hc', 'e.employee_id', '=', 'hc.employee_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("CASE
                        WHEN LOWER(TRIM(COALESCE(hc.job_classification, 'administrative'))) IN ('أكاديمي', 'اكاديمي', 'academic', 'تدريس') THEN 'أكاديمي'
                        ELSE 'إداري'
                    END as col_val"),
                    DB::raw('COUNT(DISTINCT e.employee_id) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = ['أكاديمي', 'إداري'];

            return $this->formatMatrix('eh9', 'احصائية المتعاقدين في الكليات والمراكز بحسب تصنيف الوظيفة', 'تصنيف الوظيفة', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getSummaryStar1(?string $collegeId = null, ?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all', ?string $employeeId = null)
    {
        $statsService = app(StatisticsService::class);
        $officialMatrices = $statsService->computeOfficialMatrices($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain, $employeeId);
        $totalStaff = (int) ($officialMatrices['gender']['total'] ?? 0);

        return [
            'id' => 'star1',
            'code' => 'star1',
            'title' => 'احصائيات اجمالية ومخططات بيانية',
            'totalStaff' => $totalStaff,
            'matrices' => $officialMatrices,
        ];
    }

    public function getSummaryStar2(?string $collegeId = null, ?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all', ?string $employeeId = null): array
    {
        $statsService = app(StatisticsService::class);
        $adminMatrices = $statsService->computeAdministrativeMatrices($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain, $employeeId);
        $totalStaff = (int) ($adminMatrices['gender']['total'] ?? 0);

        return [
            'id' => 'star2',
            'code' => 'star2',
            'title' => 'احصائيات اجمالية ورسوم بيانية',
            'totalStaff' => $totalStaff,
            'matrices' => $adminMatrices,
        ];
    }

    /**
     * بناء كتلة جدول ومخطط بياني موحدة متوافقة مع واجهة star1.
     */
    private function buildStar1MatrixBlock(string $colLabel, string $chartTitle, iterable $items): array
    {
        $rows = [];
        $labels = [];
        $data = [];
        $total = 0;

        foreach ($items as $item) {
            $name = (string) ($item->name ?? 'غير محدد');
            $count = (int) ($item->total ?? 0);
            $rows[] = ['name' => $name, 'count' => $count];
            $labels[] = $name;
            $data[] = $count;
            $total += $count;
        }

        return [
            'col_label' => $colLabel,
            'chart_title' => $chartTitle,
            'rows' => $rows,
            'labels' => $labels,
            'data' => $data,
            'total' => $total,
        ];
    }

    /**
     * لوحة المؤشرات المركزية المخصصة لدور الشؤون القانونية (القرارات الإدارية).
     */
    public function getLegalAffairsStar1(
        ?string $collegeId = null,
        ?array $scopeUnitIds = null,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        bool $canViewConfidential = false,
        ?string $viewerEmployeeId = null
    ): array {
        $extraCache = [
            'confidential' => $canViewConfidential,
            'viewer_emp' => $canViewConfidential ? null : $viewerEmployeeId,
        ];

        return $this->rememberMatrix('legal_star1_'.($collegeId ?? 'all'), $scopeUnitIds, function () use ($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain, $canViewConfidential, $viewerEmployeeId) {
            $statsService = app(StatisticsService::class);
            $unitIds = $statsService->resolveUnitFilter($collegeId, $scopeUnitIds);
            $scopedEmpIds = $statsService
                ->buildScopedEmployeeQuery($unitIds, $allowedStaffTypes, $dataDomain)
                ->select('e.employee_id');

            $applyScope = function ($query, string $alias = 'ed') use ($scopedEmpIds) {
                $query->where("{$alias}.is_active", true);
                $query->whereExists(function ($q) use ($alias, $scopedEmpIds) {
                    $q->select(DB::raw(1))
                        ->from('employee_decision_members as edm')
                        ->whereColumn('edm.decision_id', "{$alias}.decision_id")
                        ->whereIn('edm.employee_id', clone $scopedEmpIds);
                });

                return $query;
            };

            $totalDecisions = $applyScope(DB::table('employee_decisions as ed'))->count();

            // 1. سريان القرارات (بديل الجنس)
            $validityItems = $applyScope(DB::table('employee_decisions as ed'))
                ->select(
                    DB::raw("CASE WHEN ed.is_valid THEN 'سارٍ ونافذ' ELSE 'غير سارٍ / منتهٍ' END as name"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy('ed.is_valid')
                ->orderByDesc('total')
                ->get();

            // 2. أنواع القرارات (بديل الدرجة الحالية)
            $typeItems = DB::table('decision_types as dt')
                ->leftJoin('employee_decisions as ed', function ($j) use ($applyScope) {
                    $j->on('dt.decision_type_id', '=', 'ed.decision_type_id');
                    $applyScope($j);
                })
                ->select('dt.type_name_ar as name', DB::raw('COUNT(ed.decision_id) as total'))
                ->groupBy('dt.decision_type_id', 'dt.type_name_ar')
                ->orderByDesc('total')
                ->limit(10)
                ->get();

            // 3. سنوات الإصدار (بديل الموقف الوظيفي)
            $yearItems = $applyScope(DB::table('employee_decisions as ed'))
                ->select(
                    DB::raw("COALESCE(CAST(EXTRACT(YEAR FROM ed.issue_date) AS TEXT), 'غير محدد') as name"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy(DB::raw("COALESCE(CAST(EXTRACT(YEAR FROM ed.issue_date) AS TEXT), 'غير محدد')"))
                ->orderByDesc('name')
                ->limit(8)
                ->get();

            // 4. توثيق القرارات بالملفات (بديل الحالة بكشف الراتب)
            $docConfidentialSql = $canViewConfidential
                ? 'd.is_active = TRUE'
                : ($viewerEmployeeId
                    ? '(d.is_active = TRUE AND (d.is_confidential = false OR d.employee_id = ?))'
                    : '(d.is_active = TRUE AND d.is_confidential = false)');
            $docConfidentialSql .= '
                AND (d.employee_id IS NULL OR EXISTS (
                    SELECT 1 FROM employees active_employee
                    WHERE active_employee.employee_id = d.employee_id
                        AND active_employee.is_active = TRUE
                ))
                AND (d.contract_id IS NULL OR EXISTS (
                    SELECT 1 FROM contractor_contracts active_contract
                    JOIN employees active_contract_employee
                        ON active_contract_employee.employee_id = active_contract.employee_id
                        AND active_contract_employee.is_active = TRUE
                    WHERE active_contract.contract_id = d.contract_id
                ))
                AND (d.qualification_id IS NULL OR EXISTS (
                    SELECT 1 FROM employee_qualifications active_qualification
                    JOIN employees active_qualification_employee
                        ON active_qualification_employee.employee_id = active_qualification.employee_id
                        AND active_qualification_employee.is_active = TRUE
                    WHERE active_qualification.qualification_id = d.qualification_id
                ))';
            $docBindings = (! $canViewConfidential && $viewerEmployeeId) ? [$viewerEmployeeId] : [];
            $docLinkBase = $applyScope(DB::table('employee_decisions as ed'))
                ->selectRaw(
                    "CASE WHEN EXISTS (SELECT 1 FROM documents d WHERE d.decision_id = ed.decision_id AND {$docConfidentialSql}) THEN 'موثق بوثيقة' ELSE 'بدون وثيقة' END as name",
                    $docBindings
                );

            $docLinkItems = DB::query()
                ->fromSub($docLinkBase, 'dl')
                ->select('dl.name', DB::raw('COUNT(*) as total'))
                ->groupBy('dl.name')
                ->orderByDesc('total')
                ->get();

            // 5. الكليات / الجهات المشمولة بالقرارات (بديل المؤهل العلمي)
            $unitItems = DB::table('organizational_units as ou')
                ->join('employee_organizational_units as eou', function ($j) {
                    $j->on('ou.organizational_unit_id', '=', 'eou.organizational_unit_id')
                        ->where('eou.is_primary_unit', true)
                        ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('eou', 'eou.employee_id'));
                })
                ->join('employee_decision_members as edm', 'eou.employee_id', '=', 'edm.employee_id')
                ->join('employee_decisions as ed', 'edm.decision_id', '=', 'ed.decision_id')
                ->where('ed.is_active', true)
                ->whereIn('eou.employee_id', clone $scopedEmpIds)
                ->when($unitIds !== null, fn ($q) => $q->whereIn('eou.organizational_unit_id', $unitIds))
                ->select('ou.unit_name_ar as name', DB::raw('COUNT(DISTINCT ed.decision_id) as total'))
                ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
                ->orderByDesc('total')
                ->limit(8)
                ->get();

            // 6. فئة الكادر المشمول بالقرارات (بديل الحالة شؤون أكاديمية)
            $decisionStaffCategories = DB::table('employee_decisions as ed_cat')
                ->where('ed_cat.is_active', true)
                ->leftJoin('employee_decision_members as edm', function ($j) use ($scopedEmpIds) {
                    $j->on('ed_cat.decision_id', '=', 'edm.decision_id')
                        ->whereIn('edm.employee_id', clone $scopedEmpIds);
                })
                ->leftJoin('academic_staff as acs', 'edm.employee_id', '=', 'acs.employee_id')
                ->leftJoin('administrative_staff as adm', 'edm.employee_id', '=', 'adm.employee_id')
                ->leftJoin('hourly_contractors as hrc', 'edm.employee_id', '=', 'hrc.employee_id')
                ->select('ed_cat.decision_id')
                ->selectRaw("CASE
                    WHEN MAX(CASE WHEN acs.employee_id IS NOT NULL THEN 1 ELSE 0 END) = 1
                        AND MAX(CASE WHEN adm.employee_id IS NOT NULL OR hrc.employee_id IS NOT NULL THEN 1 ELSE 0 END) = 1
                        THEN 'كادر مختلط'
                    WHEN MAX(CASE WHEN acs.employee_id IS NOT NULL THEN 1 ELSE 0 END) = 1 THEN 'كادر أكاديمي'
                    WHEN MAX(CASE WHEN adm.employee_id IS NOT NULL OR hrc.employee_id IS NOT NULL THEN 1 ELSE 0 END) = 1
                        THEN 'كادر إداري / متعاقد'
                    ELSE 'قرارات عامة / جماعية'
                END as name")
                ->groupBy('ed_cat.decision_id');

            $staffCatItems = $applyScope(DB::table('employee_decisions as ed'))
                ->leftJoinSub($decisionStaffCategories, 'dsc', 'ed.decision_id', '=', 'dsc.decision_id')
                ->select(
                    DB::raw("COALESCE(dsc.name, 'قرارات عامة / جماعية') as name"),
                    DB::raw('COUNT(DISTINCT ed.decision_id) as total')
                )
                ->groupBy('dsc.name')
                ->orderByDesc('total')
                ->get();

            $matrices = [
                'gender' => $this->buildStar1MatrixBlock('سريان القرار', 'إحصائية القرارات حسب السريان', $validityItems),
                'ranks' => $this->buildStar1MatrixBlock('نوع القرار', 'إحصائية بحسب نوع القرار', $typeItems),
                'position' => $this->buildStar1MatrixBlock('سنة الإصدار', 'إحصائية القرارات حسب السنة', $yearItems),
                'payroll' => $this->buildStar1MatrixBlock('التوثيق', 'حالة توثيق القرارات بالوثائق', $docLinkItems),
                'qualifications' => $this->buildStar1MatrixBlock('الجهة / الكلية', 'توزيع القرارات حسب الجهات', $unitItems),
                'academicStatus' => $this->buildStar1MatrixBlock('فئة الكادر', 'توزيع القرارات حسب فئة الكادر', $staffCatItems),
            ];

            return [
                'id' => 'star1',
                'code' => 'star1',
                'title' => 'إحصائيات القرارات والشؤون القانونية',
                'totalLabel' => 'إجمالي القرارات:',
                'totalStaff' => $totalDecisions,
                'matrices' => $matrices,
            ];
        }, $allowedStaffTypes, $dataDomain, $extraCache);
    }

    /**
     * لوحة المؤشرات المركزية المخصصة لدور مسؤول الأرشيف.
     */
    public function getArchiveOfficerStar1(
        ?string $collegeId = null,
        ?array $scopeUnitIds = null,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        bool $canViewConfidential = false,
        ?string $viewerEmployeeId = null
    ): array {
        $extraCache = [
            'confidential' => $canViewConfidential,
            'viewer_emp' => $canViewConfidential ? null : $viewerEmployeeId,
        ];

        return $this->rememberMatrix('archive_star1_'.($collegeId ?? 'all'), $scopeUnitIds, function () use ($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain, $canViewConfidential, $viewerEmployeeId) {
            $statsService = app(StatisticsService::class);
            $unitIds = $statsService->resolveUnitFilter($collegeId, $scopeUnitIds);

            $applyActiveDocumentRelations = function ($query, string $alias = 'd'): void {
                $query
                    ->where(function ($sub) use ($alias): void {
                        $sub->whereNull("{$alias}.decision_id")
                            ->orWhereExists(function ($related) use ($alias): void {
                                $related->select(DB::raw(1))
                                    ->from('employee_decisions as active_decision')
                                    ->whereColumn('active_decision.decision_id', "{$alias}.decision_id")
                                    ->where('active_decision.is_active', true)
                                    ->whereExists(function ($member): void {
                                        $member->select(DB::raw(1))
                                            ->from('employee_decision_members as active_member')
                                            ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_member.employee_id')
                                            ->whereColumn('active_member.decision_id', 'active_decision.decision_id')
                                            ->where('active_employee.is_active', true);
                                    });
                            });
                    })
                    ->where(function ($sub) use ($alias): void {
                        $sub->whereNull("{$alias}.contract_id")
                            ->orWhereExists(function ($related) use ($alias): void {
                                $related->select(DB::raw(1))
                                    ->from('contractor_contracts as active_contract')
                                    ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_contract.employee_id')
                                    ->whereColumn('active_contract.contract_id', "{$alias}.contract_id")
                                    ->where('active_employee.is_active', true);
                            });
                    })
                    ->where(function ($sub) use ($alias): void {
                        $sub->whereNull("{$alias}.qualification_id")
                            ->orWhereExists(function ($related) use ($alias): void {
                                $related->select(DB::raw(1))
                                    ->from('employee_qualifications as active_qualification')
                                    ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_qualification.employee_id')
                                    ->whereColumn('active_qualification.qualification_id', "{$alias}.qualification_id")
                                    ->where('active_employee.is_active', true);
                            });
                    });
            };

            $applyDocVisibility = function ($query, string $alias = 'd') use ($canViewConfidential, $viewerEmployeeId): void {
                if (! $canViewConfidential) {
                    $query->where(function ($sub) use ($alias, $viewerEmployeeId) {
                        $sub->where("{$alias}.is_confidential", false);
                        if ($viewerEmployeeId) {
                            $sub->orWhere("{$alias}.employee_id", $viewerEmployeeId);
                        }
                    });
                }
            };

            $scopedDocQuery = DB::table('documents as d')
                ->where('d.is_active', true);
            $applyActiveDocumentRelations($scopedDocQuery, 'd');
            $scopedEmpIds = $statsService
                ->buildScopedEmployeeQuery($unitIds, $allowedStaffTypes, $dataDomain)
                ->select('e.employee_id');
            $scopedDocQuery->whereIn('d.employee_id', clone $scopedEmpIds);
            $applyDocVisibility($scopedDocQuery, 'd');

            $totalDocuments = (clone $scopedDocQuery)->count();

            // 1. الارتباط بقرار (بديل الجنس)
            $decisionLinkItems = (clone $scopedDocQuery)
                ->select(
                    DB::raw("CASE WHEN d.decision_id IS NOT NULL THEN 'مرتبطة بقرار' ELSE 'وثيقة ملف شخصي' END as name"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy(DB::raw("CASE WHEN d.decision_id IS NOT NULL THEN 'مرتبطة بقرار' ELSE 'وثيقة ملف شخصي' END"))
                ->orderByDesc('total')
                ->get();

            // 2. أنواع الوثائق (بديل الدرجة الحالية)
            $typeItems = DB::table('document_types as dt')
                ->leftJoin('documents as d', function ($j) use ($scopedEmpIds, $applyDocVisibility, $applyActiveDocumentRelations) {
                    $j->on('dt.document_type_id', '=', 'd.document_type_id');
                    $j->where('d.is_active', true);
                    $j->whereIn('d.employee_id', clone $scopedEmpIds);
                    $applyActiveDocumentRelations($j, 'd');
                    $applyDocVisibility($j, 'd');
                })
                ->select('dt.type_name_ar as name', DB::raw('COUNT(d.document_id) as total'))
                ->groupBy('dt.document_type_id', 'dt.type_name_ar')
                ->orderByDesc('total')
                ->limit(10)
                ->get();

            // 3. اكتمال الملفات (بديل الموقف الوظيفي)
            $fileStatusItems = (clone $scopedDocQuery)
                ->select(
                    DB::raw("CASE WHEN EXISTS (SELECT 1 FROM document_versions dv WHERE dv.document_id = d.document_id) THEN 'تحتوي ملفات' ELSE 'بدون ملف مرفق' END as name"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy(DB::raw("CASE WHEN EXISTS (SELECT 1 FROM document_versions dv WHERE dv.document_id = d.document_id) THEN 'تحتوي ملفات' ELSE 'بدون ملف مرفق' END"))
                ->orderByDesc('total')
                ->get();

            // 4. سنوات الأرشفة (بديل الحالة بكشف الراتب)
            $yearItems = (clone $scopedDocQuery)
                ->select(
                    DB::raw("COALESCE(CAST(EXTRACT(YEAR FROM d.document_date) AS TEXT), 'غير محدد') as name"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy(DB::raw("COALESCE(CAST(EXTRACT(YEAR FROM d.document_date) AS TEXT), 'غير محدد')"))
                ->orderByDesc('name')
                ->limit(8)
                ->get();

            // 5. الجهات / الكليات (بديل المؤهل العلمي)
            $unitItems = DB::table('organizational_units as ou')
                ->join('employee_organizational_units as eou', function ($j) {
                    $j->on('ou.organizational_unit_id', '=', 'eou.organizational_unit_id')
                        ->where('eou.is_primary_unit', true)
                        ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('eou', 'eou.employee_id'));
                })
                ->join('documents as d', 'eou.employee_id', '=', 'd.employee_id')
                ->where('d.is_active', true)
                ->whereIn('d.employee_id', clone $scopedEmpIds)
                ->tap(fn ($q) => $applyDocVisibility($q, 'd'))
                ->when($unitIds !== null, fn ($q) => $q->whereIn('ou.organizational_unit_id', $unitIds))
                ->select('ou.unit_name_ar as name', DB::raw('COUNT(DISTINCT d.document_id) as total'))
                ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
                ->orderByDesc('total')
                ->limit(8)
                ->get();

            // 6. فئة الكادر للوثائق (بديل الحالة شؤون أكاديمية)
            $staffCatItems = (clone $scopedDocQuery)
                ->leftJoin('academic_staff as acs', 'd.employee_id', '=', 'acs.employee_id')
                ->leftJoin('administrative_staff as adm', 'd.employee_id', '=', 'adm.employee_id')
                ->leftJoin('hourly_contractors as hrc', 'd.employee_id', '=', 'hrc.employee_id')
                ->select(
                    DB::raw("CASE
                    WHEN (acs.employee_id IS NOT NULL AND (adm.employee_id IS NOT NULL OR hrc.employee_id IS NOT NULL))
                        OR (adm.employee_id IS NOT NULL AND hrc.employee_id IS NOT NULL) THEN 'وثائق مزدوجي التصنيف'
                    WHEN acs.employee_id IS NOT NULL THEN 'وثائق أكاديميين'
                    WHEN adm.employee_id IS NOT NULL THEN 'وثائق إداريين'
                    WHEN hrc.employee_id IS NOT NULL THEN 'وثائق متعاقدين'
                    ELSE 'وثائق أخرى'
                END as name"),
                    DB::raw('COUNT(DISTINCT d.document_id) as total')
                )
                ->groupBy(DB::raw("CASE
                WHEN (acs.employee_id IS NOT NULL AND (adm.employee_id IS NOT NULL OR hrc.employee_id IS NOT NULL))
                    OR (adm.employee_id IS NOT NULL AND hrc.employee_id IS NOT NULL) THEN 'وثائق مزدوجي التصنيف'
                WHEN acs.employee_id IS NOT NULL THEN 'وثائق أكاديميين'
                WHEN adm.employee_id IS NOT NULL THEN 'وثائق إداريين'
                WHEN hrc.employee_id IS NOT NULL THEN 'وثائق متعاقدين'
                ELSE 'وثائق أخرى'
            END"))
                ->orderByDesc('total')
                ->get();

            $matrices = [
                'gender' => $this->buildStar1MatrixBlock('الارتباط', 'توزيع الوثائق حسب الارتباط', $decisionLinkItems),
                'ranks' => $this->buildStar1MatrixBlock('نوع الوثيقة', 'إحصائية بحسب نوع الوثيقة', $typeItems),
                'position' => $this->buildStar1MatrixBlock('المرفقات', 'اكتمال الملفات المرفقة', $fileStatusItems),
                'payroll' => $this->buildStar1MatrixBlock('سنة الأرشفة', 'الوثائق المؤرشفة حسب السنة', $yearItems),
                'qualifications' => $this->buildStar1MatrixBlock('الجهة / الكلية', 'توزيع الوثائق حسب الجهات', $unitItems),
                'academicStatus' => $this->buildStar1MatrixBlock('فئة الكادر', 'توزيع الوثائق حسب فئة الكادر', $staffCatItems),
            ];

            return [
                'id' => 'star1',
                'code' => 'star1',
                'title' => 'إحصائيات الأرشيف الرقمي والوثائق',
                'totalLabel' => 'إجمالي الوثائق:',
                'totalStaff' => $totalDocuments,
                'matrices' => $matrices,
            ];
        }, $allowedStaffTypes, $dataDomain, $extraCache);
    }

    private function formatMatrix($id, $title, $colHeader, $records, array $faculties, array $columns, $valueField)
    {
        $matrix = [];
        $colTotals = array_fill_keys($columns, 0);
        $rowTotals = array_fill_keys($faculties, 0);

        foreach ($records as $r) {
            $facName = $this->normalizeFacultyName($r->raw_faculty_name ?? null);
            $colVal = trim((string) ($r->{$valueField} ?? 'غير محدد'));

            $matchedCol = $this->matchColumn($colVal, $columns);
            $totalCount = (int) $r->total;

            $matrix[$facName][$matchedCol] = ($matrix[$facName][$matchedCol] ?? 0) + $totalCount;
            $rowTotals[$facName] = ($rowTotals[$facName] ?? 0) + $totalCount;
            $colTotals[$matchedCol] = ($colTotals[$matchedCol] ?? 0) + $totalCount;
        }

        $activeFaculties = [];
        foreach ($faculties as $fac) {
            if (($rowTotals[$fac] ?? 0) > 0) {
                $activeFaculties[] = $fac;
            }
        }
        if (! empty($activeFaculties)) {
            $faculties = $activeFaculties;
        }

        if ($id === 'eh1') {
            $activeColumns = [];
            foreach ($columns as $col) {
                if (($colTotals[$col] ?? 0) > 0) {
                    $activeColumns[] = $col;
                }
            }
            if (! empty($activeColumns)) {
                $columns = $activeColumns;
                $colTotals = array_intersect_key($colTotals, array_flip($columns));
            }
        }

        $chartDatasets = [];
        $palette = [
            'منقطع' => '#4682B4',
            'ايفاد' => '#8B0000',
            'تفرغ علمي' => '#6B8E23',
            'اجازه بدون راتب' => '#483D8B',
            'بالغي احد الاجلين' => '#20B2AA',
            'متوفي' => '#D2691E',
            'اختلالات 2017' => '#9370DB',
            'غير محدد' => '#E9967A',
            'ذكر' => '#2B5797',
            'انثى' => '#B91D47',
            'أستاذ' => '#B91D47',
            'أستاذ مشارك' => '#D2691E',
            'أستاذ مساعد' => '#FF8C00',
            'مدرس' => '#2B5797',
            'معيد' => '#00A300',
            'باحث' => '#60A917',
            'دكتوراه' => '#990000',
            'ماجستير' => '#FF6600',
            'بكالوريوس' => '#008080',
            'مثبت' => '#7B68EE',
            'بدون راتب' => '#3CB371',
        ];

        $defaultColors = [
            '#2b5797', '#b91d47', '#ff8c00', '#00a300', '#60a917',
            '#4682b4', '#8b0000', '#483d8b', '#20b2aa', '#d2691e', '#9370db',
        ];

        foreach ($columns as $ci => $colName) {
            $dataForCol = [];
            foreach ($faculties as $fac) {
                $dataForCol[] = $matrix[$fac][$colName] ?? 0;
            }
            $color = $palette[$colName] ?? ($defaultColors[$ci % count($defaultColors)]);
            $chartDatasets[] = [
                'label' => $colName,
                'data' => $dataForCol,
                'backgroundColor' => $color,
                'borderColor' => $color,
                'borderWidth' => 1,
            ];
        }

        return [
            'id' => $id,
            'code' => $id,
            'title' => $title,
            'rowHeader' => 'الجهة',
            'colHeader' => $colHeader,
            'faculties' => $faculties,
            'columns' => $columns,
            'matrix' => $matrix,
            'rowTotals' => $rowTotals,
            'colTotals' => $colTotals,
            'grandTotal' => array_sum($rowTotals),
            'chartLabels' => $faculties,
            'chartDatasets' => $chartDatasets,
        ];
    }

    private function matchColumn($val, array $validCols)
    {
        $val = trim($val);
        if (in_array($val, $validCols)) {
            return $val;
        }

        $vNorm = str_replace(['أ', 'إ', 'آ'], 'ا', $val);
        $vNorm = str_replace('ة', 'ه', $vNorm);

        foreach ($validCols as $c) {
            $cNorm = str_replace(['أ', 'إ', 'آ'], 'ا', $c);
            $cNorm = str_replace('ة', 'ه', $cNorm);
            if ($vNorm === $cNorm) {
                return $c;
            }
        }

        if (str_contains($vNorm, 'استاذ') && ! str_contains($vNorm, 'مشارك') && ! str_contains($vNorm, 'مساعد')) {
            foreach ($validCols as $c) {
                if (in_array($c, ['أستاذ', 'استاذ'])) {
                    return $c;
                }
            }
        }
        if (str_contains($vNorm, 'مشارك')) {
            foreach ($validCols as $c) {
                if (str_contains($c, 'مشارك')) {
                    return $c;
                }
            }
        }
        if (str_contains($vNorm, 'مساعد')) {
            foreach ($validCols as $c) {
                if (str_contains($c, 'مساعد')) {
                    return $c;
                }
            }
        }
        if (str_contains($vNorm, 'مدرس')) {
            foreach ($validCols as $c) {
                if (str_contains($c, 'مدرس')) {
                    return $c;
                }
            }
        }
        if (str_contains($vNorm, 'معيد')) {
            foreach ($validCols as $c) {
                if (str_contains($c, 'معيد')) {
                    return $c;
                }
            }
        }
        if (str_contains($vNorm, 'باحث')) {
            foreach ($validCols as $c) {
                if (str_contains($c, 'باحث')) {
                    return $c;
                }
            }
        }

        if (str_contains($vNorm, 'دكتوراه') && ! str_contains($vNorm, 'مهني')) {
            foreach ($validCols as $c) {
                if ($c === 'دكتوراه') {
                    return $c;
                }
            }
        }
        if (str_contains($vNorm, 'ماجستير') && ! str_contains($vNorm, 'مهني')) {
            foreach ($validCols as $c) {
                if ($c === 'ماجستير') {
                    return $c;
                }
            }
        }
        if (str_contains($vNorm, 'بكالوريوس') || str_contains($vNorm, 'ليسانس')) {
            foreach ($validCols as $c) {
                if ($c === 'بكالوريوس') {
                    return $c;
                }
            }
        }

        foreach ($validCols as $c) {
            $cNorm = str_replace(['أ', 'إ', 'آ'], 'ا', $c);
            $cNorm = str_replace('ة', 'ه', $cNorm);
            if (! empty($cNorm) && $cNorm !== 'غير محدد') {
                if (str_contains($vNorm, $cNorm) || str_contains($cNorm, $vNorm)) {
                    return $c;
                }
            }
        }

        return in_array('غير محدد', $validCols) ? 'غير محدد' : $validCols[0];
    }
}
