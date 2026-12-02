<?php

namespace App\Services;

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

    private function rememberMatrix(string $matrixCode, ?array $scopeUnitIds, callable $resolver, array $allowedStaffTypes = ['all'], string $dataDomain = 'all'): array
    {
        $normalizedTypes = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);
        $version = (int) Cache::get('uas_stats_version', 1);
        $isDefaultFilter = $normalizedTypes === ['all'] && $dataDomain === 'all';
        $cacheKey = 'uas_v'.$version.'_matrix_'.$matrixCode.'_'.md5($isDefaultFilter ? json_encode($scopeUnitIds) : json_encode([$scopeUnitIds, $normalizedTypes, $dataDomain]));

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

        $facultiesQuery = OrganizationalUnit::ofType(['faculty', 'college', 'center'])
            ->orderBy('unit_name_ar');

        if ($scopeUnitIds !== null) {
            if (empty($scopeUnitIds)) {
                return $this->facultiesMemo[$memoKey] = ['غير محدد'];
            }
            $facultiesQuery->where(function ($q) use ($scopeUnitIds) {
                $q->whereIn('organizational_unit_id', $scopeUnitIds)
                    ->orWhereHas('children', fn ($c) => $c->whereIn('organizational_unit_id', $scopeUnitIds));
            });
        }

        $dbFaculties = $facultiesQuery->pluck('unit_name_ar')->toArray();

        $preferredOrder = [
            'كلية طب الاسنان',
            'كلية الاداب',
            'كلية الهندسة',
            'كلية العلوم التطبيقية',
            'كلية العلوم التطبيقية والتربوية النادرة',
            'كلية العلوم الادارية',
            'كلية التربية',
            'كلية الزراعة وعلوم الاغذية',
            'مركز الحاسوب',
            'مركز التعليم المستمر',
            'مركز الارشاد',
            'مركز اللغات',
            'الكلية النوعية بالسده',
            'كلية القانون',
            'مركز البيئة',
            'كلية الطب والعلوم الصحية',
        ];

        $ordered = [];
        foreach ($preferredOrder as $po) {
            foreach ($dbFaculties as $dbf) {
                if ($this->isSameFaculty($po, $dbf) && ! in_array($dbf, $ordered)) {
                    $ordered[] = $dbf;
                }
            }
        }

        foreach ($dbFaculties as $dbf) {
            if (! in_array($dbf, $ordered)) {
                $ordered[] = $dbf;
            }
        }

        if (empty($ordered)) {
            $ordered = $preferredOrder;
        }

        if (! in_array('غير محدد', $ordered)) {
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

        $dbUnit = OrganizationalUnit::where('unit_name_ar', $name)->first();
        if ($dbUnit) {
            if ($dbUnit->parent && $dbUnit->parent->unit_name_ar !== 'جامعة إب') {
                return $this->normalizedFacultyMemo[$name] = $this->normalizeFacultyName($dbUnit->parent->unit_name_ar);
            }
            if (in_array($dbUnit->unit_type, ['faculty', 'college', 'center'])) {
                return $this->normalizedFacultyMemo[$name] = $dbUnit->unit_name_ar;
            }
        }

        return $this->normalizedFacultyMemo[$name] = 'غير محدد';
    }

    private function cleanArabic(string $str): string
    {
        $n = trim($str);
        $n = str_replace(['أ', 'إ', 'آ'], 'ا', $n);
        $n = str_replace('ة', 'ه', $n);
        $n = str_replace('ى', 'ي', $n);

        return $n;
    }

    private function isSameFaculty(string $a, string $b): bool
    {
        $ca = $this->cleanArabic($a);
        $cb = $this->cleanArabic($b);
        if ($ca === $cb) {
            return true;
        }

        $keywords = [
            'طب الاسنان', 'الاداب', 'الهندسه', 'النادره', 'العلوم التطبيقيه',
            'العلوم الاداريه', 'التربيه', 'الزراعه', 'التعليم المستمر',
            'الحاسوب', 'الارشاد', 'اللغات', 'بالسده', 'القانون', 'البيئه', 'الطب والعلوم الصحيه',
        ];

        foreach ($keywords as $kw) {
            if (str_contains($ca, $kw) && str_contains($cb, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * الاستعلام الأساسي الموحد لبناء المصفوفات وفق علاقة يعمل_في التاريخية والنطاق المزدوج
     */
    private function baseMatrixQuery(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        $query = DB::table('employee_organizational_units as eou')
            ->join('employees as e', 'eou.employee_id', '=', 'e.employee_id')
            ->join('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
            ->leftJoin('unit_types as ou_ut', 'ou.unit_type_id', '=', 'ou_ut.unit_type_id')
            ->leftJoin('organizational_units as parent', 'ou.parent_unit_id', '=', 'parent.organizational_unit_id')
            ->where('e.approval_status', 'approved')
            ->where('eou.is_primary_unit', true)
            ->where(function ($activeOrFinal) {
                $activeOrFinal->whereNull('eou.end_date')
                    ->orWhereNotExists(function ($open) {
                        $open->select(DB::raw(1))
                            ->from('employee_organizational_units as eou_o')
                            ->whereColumn('eou_o.employee_id', 'e.employee_id')
                            ->where('eou_o.is_primary_unit', true)
                            ->whereNull('eou_o.end_date');
                    });
            });

        if ($scopeUnitIds !== null) {
            if (empty($scopeUnitIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('eou.organizational_unit_id', $scopeUnitIds);
            }
        }

        app(StatisticsService::class)->applyCategoryFilterToBuilder($query, $allowedStaffTypes, $dataDomain);

        return $query;
    }

    private function facultyNameSql(): string
    {
        return "CASE
            WHEN ou_ut.type_code IN ('faculty', 'college', 'center') THEN ou.unit_name_ar
            WHEN parent.unit_name_ar != 'جامعة إب' AND parent.unit_name_ar IS NOT NULL THEN parent.unit_name_ar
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
                    DB::raw('COUNT(*) as total'),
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
                ->leftJoin(DB::raw('(SELECT DISTINCT ON (employee_id) employee_id, payroll_status_id FROM payroll_records ORDER BY employee_id, payroll_month DESC NULLS LAST, created_at DESC) lp'), 'e.employee_id', '=', 'lp.employee_id')
                ->leftJoin('payroll_statuses as ps', 'lp.payroll_status_id', '=', 'ps.payroll_status_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(NULLIF(ps.status_name_ar, ''), 'غير محدد') as col_val"),
                    DB::raw('COUNT(*) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = [
                'منقطع', 'ايفاد', 'تفرغ علمي', 'اجازه بدون راتب',
                'بالغي احد الاجلين', 'متوفي', 'اختلالات 2017', 'غير محدد',
            ];

            return $this->formatMatrix('eh2', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الحالة بكشف الراتب', 'الحالة بكشف الراتب', $records, $faculties, $columns, 'col_val');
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
                    DB::raw('COUNT(*) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = [
                'موجود', 'منقطع', 'موفد بالخارج', 'موفد بالداخل', 'موفد',
                'اجازة تفرغ علمي', 'اجازة تفرغ براتب', 'اجازة بدون راتب',
                'منقول من الجامعة', 'مهمة وطنية', 'بلغ اجل التقاعد', 'متوفي',
                'مفصول', 'غير موجود', 'مريض', 'غير محدد',
            ];

            return $this->formatMatrix('eh3', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الحالة ش اكاديمية', 'الحالة ش اكاديمية', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh4(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh4', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin(DB::raw('(SELECT DISTINCT ON (employee_id) employee_id, job_grade_id FROM payroll_records ORDER BY employee_id, payroll_month DESC NULLS LAST, created_at DESC) lp'), 'e.employee_id', '=', 'lp.employee_id')
                ->leftJoin('job_grades as jg', 'lp.job_grade_id', '=', 'jg.job_grade_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(NULLIF(jg.grade_name_ar, ''), 'غير محدد') as col_val"),
                    DB::raw('COUNT(*) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = ['نائب وزير', 'استاذ', 'استاذ مشارك', 'استاذ مساعد', 'مدرس', 'معيد', 'باحث', 'غير محدد'];

            return $this->formatMatrix('eh4', 'احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب الدرجة بكشف الراتب', 'الدرجة بكشف الراتب', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getMatrixEh5(?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all')
    {
        return $this->rememberMatrix('eh5', $scopeUnitIds, function () use ($scopeUnitIds, $allowedStaffTypes, $dataDomain) {
            $faculties = $this->getFaculties($scopeUnitIds);

            $records = $this->baseMatrixQuery($scopeUnitIds, $allowedStaffTypes, $dataDomain)
                ->leftJoin('academic_rank_histories as arh', function ($j) {
                    $j->on('e.employee_id', '=', 'arh.employee_id')
                        ->where('arh.is_current', true)
                        ->whereNull('arh.end_date');
                })
                ->leftJoin('academic_ranks as ar', 'arh.academic_rank_id', '=', 'ar.academic_rank_id')
                ->select([
                    DB::raw($this->facultyNameSql()),
                    DB::raw("COALESCE(ar.rank_name_ar, 'غير محدد') as col_val"),
                    DB::raw('COUNT(*) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = ['أستاذ', 'أستاذ مشارك', 'أستاذ مساعد', 'مدرس', 'معيد', 'باحث', 'غير محدد'];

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
                            ORDER BY eq.is_highest_qualification DESC, eq.graduation_date DESC NULLS LAST
                            LIMIT 1
                        ),
                        'غير محدد'
                    ) as col_val"),
                    DB::raw('COUNT(*) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = ['دكتوراه', 'دكتوراه مهنية', 'ماجستير', 'ماجستير مهني', 'بورد', 'بكالوريوس', 'غير محدد'];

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
                    DB::raw('COUNT(*) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = ['مثبت', 'بدون راتب', 'خفض واضافة', 'احلال', 'بدل', 'غير محدد'];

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
                    DB::raw('COUNT(*) as total'),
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
                        WHEN TRIM(COALESCE(hc.job_classification, '')) IN ('أكاديمي', 'اكاديمي', 'academic') THEN 'أكاديمي'
                        WHEN TRIM(COALESCE(hc.job_classification, '')) IN ('إداري', 'اداري', 'administrative') THEN 'إداري'
                        WHEN TRIM(COALESCE(hc.job_classification, '')) IN ('فني', 'technical') THEN 'فني'
                        ELSE 'غير محدد'
                    END as col_val"),
                    DB::raw('COUNT(*) as total'),
                ])
                ->groupBy('raw_faculty_name', 'col_val')
                ->get();

            $columns = ['أكاديمي', 'إداري', 'فني', 'غير محدد'];

            return $this->formatMatrix('eh9', 'احصائية المتعاقدين في الكليات والمراكز بحسب تصنيف الوظيفة', 'تصنيف الوظيفة', $records, $faculties, $columns, 'col_val');
        }, $allowedStaffTypes, $dataDomain);
    }

    public function getSummaryStar1(?string $collegeId = null, ?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all', ?string $employeeId = null)
    {
        $statsService = app(StatisticsService::class);
        $officialMatrices = $statsService->computeOfficialMatrices($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain, $employeeId);
        $totalStaff = (int) ($officialMatrices['gender']['total'] ?? 0);

        $genderStats = [];
        foreach ($officialMatrices['gender']['rows'] as $r) {
            $genderStats[$r['name']] = $r['count'];
        }
        $rankStats = [];
        foreach ($officialMatrices['ranks']['rows'] as $r) {
            $rankStats[$r['name']] = $r['count'];
        }
        $payrollStats = [];
        foreach ($officialMatrices['payroll']['rows'] as $r) {
            $payrollStats[$r['name']] = $r['count'];
        }
        $academicStatusStats = [];
        foreach ($officialMatrices['academicStatus']['rows'] as $r) {
            $academicStatusStats[$r['name']] = $r['count'];
        }
        $appointmentBasisStats = [];
        foreach ($officialMatrices['position']['rows'] as $r) {
            $appointmentBasisStats[$r['name']] = $r['count'];
        }
        $qualificationStats = [];
        foreach ($officialMatrices['qualifications']['rows'] as $r) {
            $qualificationStats[$r['name']] = $r['count'];
        }

        return [
            'id' => 'star1',
            'code' => 'star1',
            'title' => 'احصائيات اجمالية ومخططات بيانية',
            'totalStaff' => $totalStaff,
            'matrices' => $officialMatrices,
            'genderStats' => $genderStats,
            'rankStats' => $rankStats,
            'payrollStats' => $payrollStats,
            'academicStatusStats' => $academicStatusStats,
            'appointmentBasisStats' => $appointmentBasisStats,
            'qualificationStats' => $qualificationStats,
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
    public function getLegalAffairsStar1(?string $collegeId = null, ?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all'): array
    {
        $statsService = app(StatisticsService::class);
        $unitIds = $statsService->resolveUnitFilter($collegeId, $scopeUnitIds);
        $hasCategoryRestriction = $statsService->hasCategoryRestriction($allowedStaffTypes, $dataDomain);

        $scopedDecisionIds = null;
        if ($unitIds !== null || $hasCategoryRestriction) {
            $empQuery = DB::table('employees as e')->select('e.employee_id');
            if ($unitIds !== null) {
                $empInUnits = DB::table('employee_organizational_units')
                    ->whereIn('organizational_unit_id', $unitIds)
                    ->whereNull('end_date')
                    ->select('employee_id');
                $empQuery->whereIn('e.employee_id', $empInUnits);
            }
            if ($hasCategoryRestriction) {
                $statsService->applyCategoryFilterToBuilder($empQuery, $allowedStaffTypes, $dataDomain, 'e');
            }

            $scopedDecisionIds = DB::table('employee_decisions as ed')
                ->where(function ($q) use ($empQuery) {
                    $q->whereIn('ed.employee_id', clone $empQuery)
                        ->orWhereExists(function ($sub) use ($empQuery) {
                            $sub->select(DB::raw(1))
                                ->from('employee_decision_members as edm')
                                ->whereColumn('edm.decision_id', 'ed.decision_id')
                                ->whereIn('edm.employee_id', clone $empQuery);
                        });
                })
                ->select('ed.decision_id');
        }

        $applyScope = function ($query, string $alias = 'ed') use ($scopedDecisionIds) {
            if ($scopedDecisionIds !== null) {
                $query->whereIn("{$alias}.decision_id", clone $scopedDecisionIds);
            }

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
            ->leftJoin('employee_decisions as ed', function ($j) use ($scopedDecisionIds) {
                $j->on('dt.decision_type_id', '=', 'ed.decision_type_id');
                if ($scopedDecisionIds !== null) {
                    $j->whereIn('ed.decision_id', clone $scopedDecisionIds);
                }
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
        $docLinkItems = $applyScope(DB::table('employee_decisions as ed'))
            ->select(
                DB::raw("CASE WHEN EXISTS (SELECT 1 FROM documents d WHERE d.decision_id = ed.decision_id) THEN 'موثق بوثيقة' ELSE 'بدون وثيقة' END as name"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy(DB::raw("CASE WHEN EXISTS (SELECT 1 FROM documents d WHERE d.decision_id = ed.decision_id) THEN 'موثق بوثيقة' ELSE 'بدون وثيقة' END"))
            ->orderByDesc('total')
            ->get();

        // 5. الكليات / الجهات المشمولة بالقرارات (بديل المؤهل العلمي)
        $unitItems = DB::table('organizational_units as ou')
            ->join('employee_organizational_units as eou', function ($j) {
                $j->on('ou.organizational_unit_id', '=', 'eou.organizational_unit_id')
                    ->whereNull('eou.end_date');
            })
            ->join('employee_decisions as ed', 'eou.employee_id', '=', 'ed.employee_id')
            ->when($scopedDecisionIds !== null, fn ($q) => $q->whereIn('ed.decision_id', clone $scopedDecisionIds))
            ->select('ou.unit_name_ar as name', DB::raw('COUNT(DISTINCT ed.decision_id) as total'))
            ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        // 6. فئة الكادر المشمول بالقرارات (بديل الحالة شؤون أكاديمية)
        $staffCatItems = $applyScope(DB::table('employee_decisions as ed'))
            ->leftJoin('academic_staff as acs', 'ed.employee_id', '=', 'acs.employee_id')
            ->leftJoin('administrative_staff as adm', 'ed.employee_id', '=', 'adm.employee_id')
            ->leftJoin('hourly_contractors as hrc', 'ed.employee_id', '=', 'hrc.employee_id')
            ->select(
                DB::raw("CASE
                    WHEN acs.employee_id IS NOT NULL THEN 'كادر أكاديمي'
                    WHEN adm.employee_id IS NOT NULL THEN 'كادر إداري'
                    WHEN hrc.employee_id IS NOT NULL THEN 'متعاقد بالساعة'
                    ELSE 'قرارات عامة / جماعية'
                END as name"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy(DB::raw("CASE
                WHEN acs.employee_id IS NOT NULL THEN 'كادر أكاديمي'
                WHEN adm.employee_id IS NOT NULL THEN 'كادر إداري'
                WHEN hrc.employee_id IS NOT NULL THEN 'متعاقد بالساعة'
                ELSE 'قرارات عامة / جماعية'
            END"))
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
    }

    /**
     * لوحة المؤشرات المركزية المخصصة لدور مسؤول الأرشيف.
     */
    public function getArchiveOfficerStar1(?string $collegeId = null, ?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all'): array
    {
        $statsService = app(StatisticsService::class);
        $unitIds = $statsService->resolveUnitFilter($collegeId, $scopeUnitIds);
        $hasCategoryRestriction = $statsService->hasCategoryRestriction($allowedStaffTypes, $dataDomain);

        $scopedDocQuery = DB::table('documents as d');
        $scopedEmpIds = null;
        if ($unitIds !== null || $hasCategoryRestriction) {
            $empQuery = DB::table('employees as e')->select('e.employee_id');
            if ($unitIds !== null) {
                $empInUnits = DB::table('employee_organizational_units')
                    ->whereIn('organizational_unit_id', $unitIds)
                    ->whereNull('end_date')
                    ->select('employee_id');
                $empQuery->whereIn('e.employee_id', $empInUnits);
            }
            if ($hasCategoryRestriction) {
                $statsService->applyCategoryFilterToBuilder($empQuery, $allowedStaffTypes, $dataDomain, 'e');
            }
            $scopedEmpIds = $empQuery;
            $scopedDocQuery->whereIn('d.employee_id', clone $scopedEmpIds);
        }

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
            ->leftJoin('documents as d', function ($j) use ($scopedEmpIds) {
                $j->on('dt.document_type_id', '=', 'd.document_type_id');
                if ($scopedEmpIds !== null) {
                    $j->whereIn('d.employee_id', clone $scopedEmpIds);
                }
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
                DB::raw("COALESCE(CAST(EXTRACT(YEAR FROM d.created_at) AS TEXT), 'غير محدد') as name"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy(DB::raw("COALESCE(CAST(EXTRACT(YEAR FROM d.created_at) AS TEXT), 'غير محدد')"))
            ->orderByDesc('name')
            ->limit(8)
            ->get();

        // 5. الجهات / الكليات (بديل المؤهل العلمي)
        $unitItems = DB::table('organizational_units as ou')
            ->join('employee_organizational_units as eou', function ($j) {
                $j->on('ou.organizational_unit_id', '=', 'eou.organizational_unit_id')
                    ->whereNull('eou.end_date');
            })
            ->join('documents as d', 'eou.employee_id', '=', 'd.employee_id')
            ->when($unitIds !== null, fn ($q) => $q->whereIn('ou.organizational_unit_id', $unitIds))
            ->when($scopedEmpIds !== null, fn ($q) => $q->whereIn('d.employee_id', clone $scopedEmpIds))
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
                    WHEN acs.employee_id IS NOT NULL THEN 'وثائق أكاديميين'
                    WHEN adm.employee_id IS NOT NULL THEN 'وثائق إداريين'
                    WHEN hrc.employee_id IS NOT NULL THEN 'وثائق متعاقدين'
                    ELSE 'وثائق أخرى'
                END as name"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy(DB::raw("CASE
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
