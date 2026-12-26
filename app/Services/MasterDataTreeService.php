<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\AppointingAuthority;
use App\Models\AppUser;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmploymentStatus;
use App\Models\Governorate;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\QualificationGrade;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Models\University;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MasterDataTreeService
{
    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const TREE_ROUTES = [
        'unit_types' => ['master_data.unit_types.update', 'master_data.unit_types.destroy'],
        'ranks' => ['master_data.ranks.update', 'master_data.ranks.destroy'],
        'grades' => ['master_data.grades.update', 'master_data.grades.destroy'],
        'statuses' => ['master_data.statuses.update', 'master_data.statuses.destroy'],
        'job_positions' => ['master_data.positions.update', 'master_data.positions.destroy'],
        'doc_types' => ['master_data.doctypes.update', 'master_data.doctypes.destroy'],
        'job_titles' => ['master_data.jobtitles.update', 'master_data.jobtitles.destroy'],
        'decision_types' => ['master_data.decisiontypes.update', 'master_data.decisiontypes.destroy'],
        'universities' => ['master_data.universities.update', 'master_data.universities.destroy'],
        'specializations' => ['master_data.specializations.update', 'master_data.specializations.destroy'],
        'qualification_levels' => ['master_data.quallevels.update', 'master_data.quallevels.destroy'],
        'qualification_grades' => ['master_data.qualgrades.update', 'master_data.qualgrades.destroy'],
        'countries' => ['master_data.countries.update', 'master_data.countries.destroy'],
        'governorates' => ['master_data.governorates.update', 'master_data.governorates.destroy'],
        'appointing_authorities' => ['master_data.appointing_authorities.update', 'master_data.appointing_authorities.destroy'],
    ];

    /**
     * بناء إحصائيات وبيانات شجرة الوحدات التنظيمية للوحة البيانات المرجعية.
     *
     * @return array<string, mixed>
     */
    public function buildOrgUnitsDashboardData(?AppUser $currentUser): array
    {
        $allParentUnits = OrganizationalUnit::with('unitType')
            ->withCount(['children', 'unitAssignments'])
            ->orderBy('unit_name_ar')
            ->get();
        $rootUniv = $allParentUnits->firstWhere('parent_unit_id', null);
        $orgUnitsByParent = $allParentUnits->groupBy('parent_unit_id');
        $faculties = $rootUniv
            ? $orgUnitsByParent->get($rootUniv->organizational_unit_id, collect())
            : collect();

        $scopedEmployeeIds = Employee::visibleTo($currentUser)
            ->approvedOnly()
            ->select('employees.employee_id')
            ->toBase();

        $docCountsByUnit = Document::query()
            ->respectingConfidentiality($currentUser)
            ->join('employee_organizational_units as eua', function ($join) {
                $join->on('documents.employee_id', '=', 'eua.employee_id')
                    ->where('eua.is_primary_unit', true);
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('employee_organizational_units as eua_newer')
                    ->whereColumn('eua_newer.employee_id', 'eua.employee_id')
                    ->where('eua_newer.is_primary_unit', true)
                    ->whereColumn('eua_newer.start_date', '>', 'eua.start_date');
            })
            ->whereIn('documents.employee_id', $scopedEmployeeIds)
            ->selectRaw('eua.organizational_unit_id, COUNT(DISTINCT documents.document_id) as docs_count')
            ->groupBy('eua.organizational_unit_id')
            ->pluck('docs_count', 'organizational_unit_id');

        $staffStatsByUnit = DB::table('employee_organizational_units as eua')
            ->join('employees as e', 'e.employee_id', '=', 'eua.employee_id')
            ->leftJoin('academic_staff as ac', 'ac.employee_id', '=', 'e.employee_id')
            ->leftJoin('administrative_staff as ad', 'ad.employee_id', '=', 'e.employee_id')
            ->leftJoin('hourly_contractors as hc', 'hc.employee_id', '=', 'e.employee_id')
            ->whereIn('e.employee_id', $scopedEmployeeIds)
            ->where('eua.is_primary_unit', true)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('employee_organizational_units as eua_newer')
                    ->whereColumn('eua_newer.employee_id', 'eua.employee_id')
                    ->where('eua_newer.is_primary_unit', true)
                    ->whereColumn('eua_newer.start_date', '>', 'eua.start_date');
            })
            ->where(function ($activeStaffQuery) {
                $todayStr = now()->toDateString();
                $activeStaffQuery->whereExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('employment_records as er_act')
                        ->join('employment_statuses as es_act', function ($join): void {
                            $join->on('es_act.employment_status_id', '=', 'er_act.employment_status_id')
                                ->where('es_act.is_active', true);
                        })
                        ->whereColumn('er_act.employee_id', 'e.employee_id')
                        ->whereNull('er_act.end_date')
                        ->whereIn('es_act.status_name_ar', ['موجود', 'على رأس العمل']);
                })->orWhereExists(function ($hq) use ($todayStr) {
                    $hq->select(DB::raw(1))
                        ->from('hourly_contractors as hc_act')
                        ->join('contractor_contracts as cc_act', 'cc_act.employee_id', '=', 'hc_act.employee_id')
                        ->whereColumn('hc_act.employee_id', 'e.employee_id')
                        ->where(function ($s) use ($todayStr) {
                            $s->whereNull('cc_act.contract_start_date')
                                ->orWhereDate('cc_act.contract_start_date', '<=', $todayStr);
                        })
                        ->where(function ($eDate) use ($todayStr) {
                            $eDate->whereNull('cc_act.contract_end_date')
                                ->orWhereDate('cc_act.contract_end_date', '>=', $todayStr);
                        });
                });
            })
            ->selectRaw("
                eua.organizational_unit_id,
                COUNT(DISTINCT e.employee_id) as active_total,
                COUNT(DISTINCT ac.employee_id) as academic_count,
                COUNT(DISTINCT ad.employee_id) as admin_count,
                COUNT(DISTINCT hc.employee_id) as contractor_count,
                COUNT(DISTINCT CASE
                    WHEN LOWER(TRIM(e.gender)) IN ('m', 'male', 'ذكر') THEN e.employee_id
                END) as male_count,
                COUNT(DISTINCT CASE
                    WHEN LOWER(TRIM(e.gender)) IN ('f', 'female', 'أنثى', 'انثى') THEN e.employee_id
                END) as female_count,
                COUNT(DISTINCT CASE
                    WHEN COALESCE(LOWER(TRIM(e.gender)), '') NOT IN ('m', 'male', 'ذكر', 'f', 'female', 'أنثى', 'انثى')
                    THEN e.employee_id
                END) as unspecified_gender_count
            ")
            ->groupBy('eua.organizational_unit_id')
            ->get()
            ->keyBy('organizational_unit_id');

        $orgNodeStatsById = [];
        $buildOrgNodeStats = function (OrganizationalUnit $unit) use (&$buildOrgNodeStats, &$orgNodeStatsById, $orgUnitsByParent, $docCountsByUnit, $staffStatsByUnit): array {
            $unitId = (string) $unit->organizational_unit_id;
            $children = $orgUnitsByParent->get($unit->organizational_unit_id, collect());
            $unitStats = $staffStatsByUnit->get($unit->organizational_unit_id);
            $membersTotal = (int) ($unitStats->active_total ?? 0);
            $academicTotal = (int) ($unitStats->academic_count ?? 0);
            $adminTotal = (int) ($unitStats->admin_count ?? 0);
            $contractorTotal = (int) ($unitStats->contractor_count ?? 0);
            $maleTotal = (int) ($unitStats->male_count ?? 0);
            $femaleTotal = (int) ($unitStats->female_count ?? 0);
            $unspecifiedGenderTotal = (int) ($unitStats->unspecified_gender_count ?? 0);
            $docsTotal = (int) $docCountsByUnit->get($unit->organizational_unit_id, 0);
            $activeUnitsTotal = (bool) $unit->is_active ? 1 : 0;
            $unitsTotal = 1;
            $childrenStats = [];

            foreach ($children as $child) {
                $childStats = $buildOrgNodeStats($child);
                $membersTotal += $childStats['members'];
                $academicTotal += $childStats['academic'];
                $adminTotal += $childStats['administrative'];
                $contractorTotal += $childStats['contractors'];
                $maleTotal += $childStats['gender_male'];
                $femaleTotal += $childStats['gender_female'];
                $unspecifiedGenderTotal += $childStats['gender_unspecified'];
                $docsTotal += $childStats['docs'];
                $activeUnitsTotal += $childStats['active_units'];
                $unitsTotal += $childStats['units'];
                $childrenStats[] = [
                    'name' => $child->unit_name_ar,
                    'members' => $childStats['members'],
                    'docs' => $childStats['docs'],
                ];
            }

            usort($childrenStats, fn (array $a, array $b): int => ($b['members'] <=> $a['members']) ?: strcmp($a['name'], $b['name']));
            $orgNodeStatsById[$unitId] = [
                'members' => $membersTotal,
                'academic' => $academicTotal,
                'administrative' => $adminTotal,
                'contractors' => $contractorTotal,
                'gender_male' => $maleTotal,
                'gender_female' => $femaleTotal,
                'gender_unspecified' => $unspecifiedGenderTotal,
                'docs' => $docsTotal,
                'active_units' => $activeUnitsTotal,
                'units' => $unitsTotal,
                'direct_members' => (int) ($unitStats->active_total ?? 0),
                'direct_academic' => (int) ($unitStats->academic_count ?? 0),
                'direct_administrative' => (int) ($unitStats->admin_count ?? 0),
                'direct_contractors' => (int) ($unitStats->contractor_count ?? 0),
                'direct_gender_male' => (int) ($unitStats->male_count ?? 0),
                'direct_gender_female' => (int) ($unitStats->female_count ?? 0),
                'direct_gender_unspecified' => (int) ($unitStats->unspecified_gender_count ?? 0),
                'direct_docs' => (int) $docCountsByUnit->get($unit->organizational_unit_id, 0),
                'children_stats' => array_slice($childrenStats, 0, 5),
                'children_stats_total' => count($childrenStats),
            ];

            return $orgNodeStatsById[$unitId];
        };

        foreach ($allParentUnits->whereNull('parent_unit_id') as $rootUnit) {
            $buildOrgNodeStats($rootUnit);
        }

        $orgSearchTextById = [];
        foreach ($faculties as $faculty) {
            $searchParts = [];
            $appendSearchParts = function (OrganizationalUnit $unit) use (&$appendSearchParts, &$searchParts, $orgUnitsByParent): void {
                array_push($searchParts, $unit->unit_name_ar);
                foreach ($orgUnitsByParent->get($unit->organizational_unit_id, collect()) as $child) {
                    $appendSearchParts($child);
                }
            };
            $appendSearchParts($faculty);
            $orgSearchTextById[(string) $faculty->organizational_unit_id] = trim(implode(' ', array_filter($searchParts)));
        }

        $allowedUnitIds = $currentUser ? $currentUser->accessibleUnitIds() : null;
        $allUnitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($allowedUnitIds, onlyActive: false, includeRoot: $allowedUnitIds === null);

        return compact(
            'allParentUnits',
            'rootUniv',
            'orgUnitsByParent',
            'faculties',
            'docCountsByUnit',
            'staffStatsByUnit',
            'orgNodeStatsById',
            'orgSearchTextById',
            'allUnitHierarchyOptions'
        );
    }

    /**
     * معالجة طلبات عقد الشجرة التفصيلية للبيانات المرجعية.
     */
    public function buildTreeNodes(Request $request, ?AppUser $currentUser): JsonResponse
    {
        $tab = (string) $request->query('tab', 'countries');
        $level = (string) $request->query('level', 'root');
        $offset = max(0, (int) $request->query('offset', 0));
        $limit = min(50, max(1, (int) $request->query('limit', 10)));
        $search = trim((string) $request->query('search', ''));

        $supportedTabs = [
            'unit_types', 'ranks', 'grades', 'statuses', 'job_positions',
            'doc_types', 'job_titles', 'decision_types',
            'specializations', 'qualification_levels', 'qualification_grades', 'countries', 'governorates', 'appointing_authorities',
        ];
        if (! in_array($tab, $supportedTabs, true)) {
            return response()->json(['ok' => false, 'message' => 'نوع تحميل الشجرة غير مدعوم.'], 404);
        }

        $visibleEmployeeIdsSub = Employee::visibleTo($currentUser)
            ->approvedOnly()
            ->select('employees.employee_id')
            ->toBase();
        $searchPattern = $search !== '' ? ArabicSearchService::likePattern($search) : '';

        if ($tab !== 'countries' && in_array($level, ['reference_units', 'reference_unit_children'], true)) {
            return $this->referenceUnitNodes($request, $currentUser, $offset, $limit);
        }

        if ($tab === 'countries') {
            $countryResponse = $this->handleCountriesTabTree(
                $request,
                $currentUser,
                $level,
                $offset,
                $limit,
                $search,
                $searchPattern,
                $visibleEmployeeIdsSub
            );
            if ($countryResponse !== null) {
                return $countryResponse;
            }
        }

        if ($level !== 'root') {
            return response()->json(['ok' => false, 'message' => 'نوع تحميل الشجرة غير مدعوم.'], 404);
        }

        $genericConfigs = [
            'unit_types' => [UnitType::class, 'unit_type_id', 'type_name_ar', null, 'fa-tags'],
            'ranks' => [AcademicRank::class, 'academic_rank_id', 'rank_name_ar', null, 'fa-award'],
            'grades' => [JobGrade::class, 'job_grade_id', 'grade_name_ar', 'grade_code', 'fa-briefcase'],
            'statuses' => [EmploymentStatus::class, 'employment_status_id', 'status_name_ar', null, 'fa-user-check'],
            'job_positions' => [JobPosition::class, 'job_position_id', 'position_name_ar', null, 'fa-user-tie'],
            'doc_types' => [DocumentType::class, 'document_type_id', 'type_name_ar', null, 'fa-file-lines'],
            'job_titles' => [JobTitle::class, 'job_title_id', 'title_name_ar', null, 'fa-id-badge'],
            'decision_types' => [DecisionType::class, 'decision_type_id', 'type_name_ar', null, 'fa-gavel'],
            'specializations' => [Specialization::class, 'specialization_id', 'specialization_name_ar', null, 'fa-flask'],
            'qualification_levels' => [QualificationLevel::class, 'qualification_level_id', 'level_name_ar', null, 'fa-graduation-cap'],
            'qualification_grades' => [QualificationGrade::class, 'qualification_grade_id', 'grade_name_ar', null, 'fa-star-half-stroke'],
            'appointing_authorities' => [AppointingAuthority::class, 'appointing_authority_id', 'name_ar', null, 'fa-building-user'],
            'governorates' => [Governorate::class, 'governorate_id', 'name_ar', null, 'fa-location-dot'],
        ];
        [$modelClass, $idColumn, $nameColumn, $codeColumn, $icon] = $genericConfigs[$tab];
        $query = $modelClass::query();
        if ($search !== '') {
            $query->where(function ($q) use ($nameColumn, $codeColumn, $searchPattern) {
                $q->where($nameColumn, 'ILIKE', $searchPattern);
                if ($codeColumn) {
                    $q->orWhere($codeColumn, 'ILIKE', $searchPattern);
                }
            });
        }
        $total = (clone $query)->count();
        $rows = $tab === 'qualification_grades'
            ? $query->orderBy('sort_order')->orderBy($nameColumn)->get()
            : $query->orderBy($nameColumn)->get();
        $referenceTree = $this->referenceUnitTreeData($tab, $currentUser);
        $usageCounts = collect($referenceTree['total_usage_by_reference']);
        $referenceStatistics = $this->referenceStatistics($tab, $rows->pluck($idColumn)->all(), $currentUser);
        $maxUsageCount = max(0, (int) $usageCounts->max());
        $usageLabel = $this->referenceUnitUsageLabel($tab);
        $canManage = (bool) $currentUser?->isSuperAdmin();
        $canDeleteOwner = (bool) $currentUser?->isSystemOwner();
        $items = $rows->map(function ($row) use ($tab, $idColumn, $nameColumn, $codeColumn, $icon, $usageCounts, $referenceStatistics, $referenceTree, $maxUsageCount, $usageLabel, $canManage, $canDeleteOwner): array {
            $id = $row->{$idColumn};
            $usageCount = (int) ($usageCounts[$id] ?? 0);

            return [
                'id' => (string) $id,
                'entity_type' => $tab,
                'name' => (string) $row->{$nameColumn},
                'name_en' => null,
                'code' => $codeColumn ? $row->{$codeColumn} : null,
                'icon' => $icon,
                'children_count' => (int) ($referenceTree['root_count_by_reference'][$id] ?? 0),
                'members_count' => $usageCount,
                'usage_label' => $usageLabel,
                'children_label' => 'الكليات والوحدات التنظيمية',
                'statistics' => $referenceStatistics[$id] ?? [],
                'chart' => [
                    'title' => 'الاستخدام مقارنة بأعلى تصنيف',
                    'value' => $usageCount,
                    'total' => $maxUsageCount,
                    'value_label' => $usageLabel,
                    'total_label' => 'أعلى عدد في التصنيف',
                ],
                'is_active' => $row->getAttribute('is_active') ?? true,
                'can_manage' => $canManage,
                'can_delete' => $canDeleteOwner && ! ($tab === 'unit_types' && $row->effectiveScopeLevel() === 'university'),
                'update_url' => route(self::TREE_ROUTES[$tab][0], $id),
                'destroy_url' => route(self::TREE_ROUTES[$tab][1], $id),
                'payload' => $row->toArray(),
            ];
        })->values();

        return response()->json([
            'ok' => true,
            'items' => $items,
            'offset' => 0,
            'limit' => $items->count(),
            'total' => $total,
            'has_more' => false,
        ]);
    }

    private function handleCountriesTabTree(
        Request $request,
        ?AppUser $currentUser,
        string $level,
        int $offset,
        int $limit,
        string $search,
        string $searchPattern,
        Builder $visibleEmployeeIdsSub
    ): ?JsonResponse {
        $canManage = (bool) $currentUser?->isSuperAdmin();
        $canDeleteOwner = (bool) $currentUser?->isSystemOwner();

        if ($level === 'root') {
            $query = Country::query();
            if ($search !== '') {
                $query->where('country_name_ar', 'ILIKE', $searchPattern);
            }
            $total = (clone $query)->count();
            $countries = $query->orderBy('country_name_ar')->get();
            $countryIds = $countries->pluck('country_id')->all();
            $universityCounts = $countryIds
                ? DB::table('universities')->whereIn('country_id', $countryIds)
                    ->select('country_id')
                    ->selectRaw('COUNT(*) AS total')
                    ->selectRaw('COUNT(*) AS active_total')
                    ->groupBy('country_id')->get()->keyBy('country_id')
                : collect();
            $memberCounts = $countryIds
                ? DB::table('employee_qualifications as eq')
                    ->join('universities as u', 'u.university_id', '=', 'eq.university_id')
                    ->whereIn('eq.employee_id', $visibleEmployeeIdsSub)
                    ->whereNotNull('u.country_id')
                    ->whereIn('u.country_id', $countryIds)
                    ->select('u.country_id')
                    ->selectRaw('COUNT(DISTINCT eq.employee_id) AS total')
                    ->groupBy('u.country_id')
                    ->pluck('total', 'country_id')
                : collect();

            $qualificationCounts = $countryIds
                ? DB::table('employee_qualifications as eq')
                    ->join('universities as u', 'u.university_id', '=', 'eq.university_id')
                    ->whereIn('eq.employee_id', $visibleEmployeeIdsSub)
                    ->whereNotNull('u.country_id')
                    ->whereIn('u.country_id', $countryIds)
                    ->select('u.country_id')
                    ->selectRaw('COUNT(DISTINCT eq.qualification_id) AS total')
                    ->groupBy('u.country_id')
                    ->pluck('total', 'country_id')
                : collect();

            $items = $countries->map(function (Country $country) use ($universityCounts, $memberCounts, $qualificationCounts, $canManage, $canDeleteOwner): array {
                $universities = $universityCounts[$country->country_id] ?? null;

                return [
                    'id' => (string) $country->country_id,
                    'entity_type' => 'country',
                    'name' => $country->country_name_ar,
                    'name_en' => null,
                    'code' => null,
                    'icon' => 'fa-earth-americas',
                    'children_count' => (int) ($universities->total ?? 0),
                    'members_count' => (int) ($memberCounts[$country->country_id] ?? 0),
                    'usage_label' => 'موظف/مؤهل',
                    'children_label' => 'الجامعات',
                    'statistics' => [
                        ['label' => 'الجامعات المسجلة', 'value' => (int) ($universities->total ?? 0)],
                        ['label' => 'الجامعات النشطة', 'value' => (int) ($universities->active_total ?? 0)],
                        ['label' => 'المؤهلات المرتبطة', 'value' => (int) ($qualificationCounts[$country->country_id] ?? 0)],
                        ['label' => 'الموظفون أصحاب المؤهلات', 'value' => (int) ($memberCounts[$country->country_id] ?? 0)],
                    ],
                    'parent_name' => null,
                    'can_manage' => $canManage,
                    'can_delete' => $canDeleteOwner,
                    'update_url' => route(self::TREE_ROUTES['countries'][0], $country->country_id),
                    'destroy_url' => route(self::TREE_ROUTES['countries'][1], $country->country_id),
                    'payload' => $country->toArray(),
                ];
            })->values();

            $unassignedUniversities = University::query()->whereNull('country_id');
            if ($search !== '') {
                $unassignedUniversities->where('university_name_ar', 'ILIKE', $searchPattern);
            }
            $unassignedUniversityCount = (clone $unassignedUniversities)->count();
            if ($unassignedUniversityCount > 0) {
                $unassignedMembers = DB::table('employee_qualifications as eq')
                    ->join('universities as u', 'u.university_id', '=', 'eq.university_id')
                    ->whereNull('u.country_id')
                    ->whereIn('eq.employee_id', $visibleEmployeeIdsSub);
                if ($search !== '') {
                    $unassignedMembers->where('u.university_name_ar', 'ILIKE', $searchPattern);
                }
                $items->push([
                    'id' => 'unassigned-universities',
                    'entity_type' => 'unassigned_universities',
                    'name' => 'جامعات بلا دولة محددة',
                    'name_en' => null,
                    'code' => null,
                    'icon' => 'fa-building-columns',
                    'children_count' => $unassignedUniversityCount,
                    'members_count' => (int) $unassignedMembers->distinct('eq.employee_id')->count('eq.employee_id'),
                    'usage_label' => 'موظف/مؤهل',
                    'children_label' => 'الجامعات',
                    'statistics' => [
                        ['label' => 'الجامعات بلا دولة', 'value' => $unassignedUniversityCount],
                        ['label' => 'المؤهلات المرتبطة', 'value' => (int) (clone $unassignedMembers)->distinct('eq.qualification_id')->count('eq.qualification_id')],
                        ['label' => 'الموظفون أصحاب المؤهلات', 'value' => (int) $unassignedMembers->distinct('eq.employee_id')->count('eq.employee_id')],
                    ],
                    'parent_name' => null,
                    'can_manage' => false,
                    'can_delete' => false,
                    'update_url' => null,
                    'destroy_url' => null,
                    'payload' => [],
                ]);
                $total += 1;
            }

            $comparisonMax = max(0, (int) $items->max('members_count'));
            $items = $items->map(function (array $item) use ($comparisonMax): array {
                $item['chart'] = [
                    'title' => 'الموظفون أصحاب المؤهلات مقارنة بأعلى دولة أو مجموعة',
                    'value' => (int) $item['members_count'],
                    'total' => $comparisonMax,
                    'value_label' => 'الموظفون أصحاب المؤهلات',
                    'total_label' => 'أعلى عدد في النتائج',
                ];

                return $item;
            });

            return response()->json([
                'ok' => true,
                'items' => $items,
                'offset' => 0,
                'limit' => $items->count(),
                'total' => $total,
                'has_more' => false,
            ]);
        }

        if ($level === 'universities') {
            $countryId = (string) $request->query('country_id', $request->query('parent_id', ''));
            $query = University::query()->with('country');
            if ($countryId === 'unassigned-universities') {
                $query->whereNull('country_id');
            } elseif (ctype_digit($countryId)) {
                $query->where('country_id', (int) $countryId);
            } else {
                $query->whereRaw('1 = 0');
            }
            if ($search !== '') {
                $query->where('university_name_ar', 'ILIKE', $searchPattern);
            }
            $total = (clone $query)->count();
            $bounds = BrowseLimitService::clampOffsetLimit($offset, $limit);
            if ($bounds['skip']) {
                return $this->cappedTreeResponse(collect(), $offset, $limit, $total);
            }

            $universities = $query->orderBy('university_name_ar')->offset($bounds['offset'])->limit($bounds['limit'])->get();
            $universityIds = $universities->pluck('university_id')->all();
            $employeeCounts = $universityIds
                ? DB::table('employee_qualifications')
                    ->whereIn('employee_qualifications.university_id', $universityIds)
                    ->whereIn('employee_qualifications.employee_id', $visibleEmployeeIdsSub)
                    ->select('employee_qualifications.university_id')
                    ->selectRaw('COUNT(DISTINCT employee_qualifications.employee_id) AS total')
                    ->groupBy('employee_qualifications.university_id')->pluck('total', 'university_id')
                : collect();
            $highestByUnivSub = $this->highestQualificationSubquery($visibleEmployeeIdsSub);
            $highestCountsByUniv = $universityIds
                ? DB::query()
                    ->fromSub($highestByUnivSub, 'hq')
                    ->whereIn('hq.university_id', $universityIds)
                    ->select('hq.university_id')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('hq.university_id')
                    ->pluck('total', 'university_id')
                : collect();
            $qualificationStats = $universityIds
                ? DB::table('employee_qualifications as eq')
                    ->whereIn('eq.employee_id', $visibleEmployeeIdsSub)
                    ->whereIn('eq.university_id', $universityIds)
                    ->select('eq.university_id')
                    ->selectRaw('COUNT(*) AS qualification_records')
                    ->groupBy('eq.university_id')->get()->keyBy('university_id')
                : collect();
            $qualificationLevelCounts = $universityIds
                ? DB::table('employee_qualifications as eq')
                    ->whereIn('eq.employee_id', $visibleEmployeeIdsSub)
                    ->whereIn('eq.university_id', $universityIds)
                    ->whereNotNull('eq.qualification_level_id')
                    ->select('eq.university_id')->selectRaw('COUNT(DISTINCT eq.qualification_level_id) AS total')
                    ->groupBy('eq.university_id')->pluck('total', 'university_id')
                : collect();

            $items = $universities->map(function (University $university) use ($employeeCounts, $qualificationLevelCounts, $qualificationStats, $highestCountsByUniv, $canManage, $canDeleteOwner): array {
                $qualificationSummary = $qualificationStats[$university->university_id] ?? null;
                $highestCount = (int) ($highestCountsByUniv[$university->university_id] ?? 0);

                return [
                    'id' => (string) $university->university_id,
                    'entity_type' => 'university',
                    'name' => $university->university_name_ar,
                    'name_en' => null,
                    'code' => null,
                    'icon' => 'fa-building-columns',
                    'children_count' => (int) ($qualificationLevelCounts[$university->university_id] ?? 0),
                    'members_count' => (int) ($employeeCounts[$university->university_id] ?? 0),
                    'usage_label' => 'موظف/مؤهل',
                    'children_label' => 'مستويات المؤهلات',
                    'statistics' => [
                        ['label' => 'المؤهلات المسجلة', 'value' => (int) ($qualificationSummary->qualification_records ?? 0)],
                        ['label' => 'المؤهلات الأعلى', 'value' => $highestCount],
                        ['label' => 'مستويات المؤهلات', 'value' => (int) ($qualificationLevelCounts[$university->university_id] ?? 0)],
                        ['label' => 'الموظفون المرتبطون', 'value' => (int) ($employeeCounts[$university->university_id] ?? 0)],
                    ],
                    'chart' => [
                        'title' => 'المؤهلات الأعلى من إجمالي مؤهلات الجامعة',
                        'value' => $highestCount,
                        'total' => (int) ($qualificationSummary->qualification_records ?? 0),
                        'value_label' => 'المؤهلات الأعلى',
                        'total_label' => 'المؤهلات المسجلة',
                    ],
                    'parent_name' => $university->country?->country_name_ar,
                    'can_manage' => $canManage,
                    'can_delete' => $canDeleteOwner,
                    'update_url' => route(self::TREE_ROUTES['universities'][0], $university->university_id),
                    'destroy_url' => route(self::TREE_ROUTES['universities'][1], $university->university_id),
                    'payload' => [
                        'university_name_ar' => $university->university_name_ar,
                        'country_id' => $university->country_id,
                    ],
                ];
            })->values();

            return $this->cappedTreeResponse($items, $offset, $limit, $total);
        }

        if ($level === 'qualification_levels') {
            $universityId = (string) $request->query('parent_id', '');
            $qualificationQuery = DB::table('employee_qualifications as eq')
                ->join('qualification_levels as ql', 'ql.qualification_level_id', '=', 'eq.qualification_level_id')
                ->join('employees as e', 'e.employee_id', '=', 'eq.employee_id')
                ->when(
                    Str::isUuid($universityId),
                    fn ($q) => $q->where('eq.university_id', $universityId),
                    fn ($q) => $q->whereRaw('1 = 0')
                )
                ->whereIn('e.employee_id', $visibleEmployeeIdsSub)
                ->select(
                    'ql.qualification_level_id',
                    'ql.level_name_ar',
                    'ql.level_order',
                    'ql.prerequisite_level_id'
                )
                ->selectRaw('COUNT(DISTINCT e.employee_id) AS total')
                ->selectRaw('COUNT(*) AS qualification_records')
                ->groupBy(
                    'ql.qualification_level_id',
                    'ql.level_name_ar',
                    'ql.level_order',
                    'ql.prerequisite_level_id'
                );
            if ($search !== '') {
                $qualificationQuery->where('ql.level_name_ar', 'ILIKE', $searchPattern);
            }
            $total = DB::query()->fromSub(clone $qualificationQuery, 'qualification_entries')->count();
            $bounds = BrowseLimitService::clampOffsetLimit($offset, $limit);
            if ($bounds['skip']) {
                return $this->cappedTreeResponse(collect(), $offset, $limit, $total);
            }

            $qualifications = $qualificationQuery->orderByRaw('ql.level_order ASC NULLS LAST, ql.qualification_level_id ASC')->offset($bounds['offset'])->limit($bounds['limit'])->get();
            $highestSub = $this->highestQualificationSubquery($visibleEmployeeIdsSub);
            $highestCountsByLevel = Str::isUuid($universityId)
                ? DB::query()
                    ->fromSub($highestSub, 'hq')
                    ->where('hq.university_id', $universityId)
                    ->select('hq.qualification_level_id')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('hq.qualification_level_id')
                    ->pluck('total', 'qualification_level_id')
                : collect();

            return $this->cappedTreeResponse(
                $qualifications->map(function ($qualification) use ($highestCountsByLevel, $canManage, $canDeleteOwner): array {
                    $highestCount = (int) ($highestCountsByLevel[$qualification->qualification_level_id] ?? 0);

                    return [
                        'id' => (string) $qualification->qualification_level_id,
                        'entity_type' => 'qualification_level',
                        'name' => $qualification->level_name_ar,
                        'name_en' => null,
                        'code' => null,
                        'icon' => 'fa-graduation-cap',
                        'children_count' => (int) $qualification->total,
                        'members_count' => (int) $qualification->total,
                        'usage_label' => 'موظف حاصل على المؤهل',
                        'children_label' => 'الموظفون الحاصلون عليه',
                        'statistics' => [
                            ['label' => 'الموظفون الحاصلون عليه', 'value' => (int) $qualification->total],
                            ['label' => 'سجلات المؤهل', 'value' => (int) $qualification->qualification_records],
                            ['label' => 'سجلات بأعلى مؤهل', 'value' => $highestCount],
                        ],
                        'chart' => [
                            'title' => 'سجلات هذا المستوى المحددة كأعلى مؤهل',
                            'value' => $highestCount,
                            'total' => (int) $qualification->qualification_records,
                            'value_label' => 'سجلات أعلى مؤهل',
                            'total_label' => 'سجلات المستوى',
                        ],
                        'parent_name' => null,
                        'can_manage' => $canManage,
                        'can_delete' => $canDeleteOwner,
                        'update_url' => route(self::TREE_ROUTES['qualification_levels'][0], $qualification->qualification_level_id),
                        'destroy_url' => route(self::TREE_ROUTES['qualification_levels'][1], $qualification->qualification_level_id),
                        'payload' => [
                            'level_name_ar' => $qualification->level_name_ar,
                            'level_order' => $qualification->level_order,
                            'prerequisite_level_id' => $qualification->prerequisite_level_id,
                        ],
                    ];
                }),
                $offset,
                $limit,
                $total
            );
        }

        if ($level === 'employees') {
            return $this->countryEmployeesNodes($request, $currentUser, $offset, $limit, $search, $searchPattern);
        }

        return null;
    }

    /**
     * استعلام فرعي يحدد أعلى مؤهل علمي لكل موظف ضمن نطاق العرض.
     */
    private function highestQualificationSubquery(Builder $visibleEmployeeIdsSub): Builder
    {
        return DB::table('employee_qualifications as eq_h')
            ->join('qualification_levels as ql_h', 'ql_h.qualification_level_id', '=', 'eq_h.qualification_level_id')
            ->selectRaw('DISTINCT ON (eq_h.employee_id) eq_h.qualification_id, eq_h.university_id, eq_h.qualification_level_id')
            ->whereIn('eq_h.employee_id', $visibleEmployeeIdsSub)
            ->orderBy('eq_h.employee_id')
            ->orderByDesc('ql_h.level_order')
            ->orderByDesc('eq_h.graduation_date');
    }

    private function countryEmployeesNodes(
        Request $request,
        ?AppUser $currentUser,
        int $offset,
        int $limit,
        string $search,
        string $searchPattern
    ): JsonResponse {
        $qualificationLevelId = trim((string) $request->query('parent_id', ''));
        $universityId = trim((string) $request->query('university_id', ''));

        // حماية استعلامات PostgreSQL UUID/INT من القيم غير الصالحة قبل الإسناد
        if (! ctype_digit($qualificationLevelId) || ! Str::isUuid($universityId)) {
            return response()->json([
                'ok' => true,
                'items' => [],
                'offset' => $offset,
                'limit' => $limit,
                'total' => 0,
                'has_more' => false,
            ]);
        }

        $levelInt = (int) $qualificationLevelId;
        $query = Employee::visibleTo($currentUser)
            ->active()
            ->whereExists(function ($sub) use ($universityId, $levelInt) {
                $sub->selectRaw('1')
                    ->from('employee_qualifications as eq')
                    ->whereColumn('eq.employee_id', 'employees.employee_id')
                    ->where('eq.university_id', $universityId)
                    ->where('eq.qualification_level_id', $levelInt);
            });

        if ($search !== '') {
            $query->where(function ($q) use ($searchPattern) {
                $q->where('employees.full_name_ar', 'ILIKE', $searchPattern)
                    ->orWhere('employees.employee_number', 'ILIKE', $searchPattern);
            });
        }

        $total = (clone $query)->count();
        $bounds = BrowseLimitService::clampOffsetLimit($offset, $limit);
        if ($bounds['skip']) {
            return $this->cappedTreeResponse(collect(), $offset, $limit, $total);
        }

        $employees = $query
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff',
                'administrativeStaff',
                'hourlyContractor',
                'qualifications' => fn ($q) => $q
                    ->where('university_id', $universityId)
                    ->where('qualification_level_id', $levelInt),
            ])
            ->orderBy('employees.full_name_ar')
            ->offset($bounds['offset'])
            ->limit($bounds['limit'])
            ->get();

        $items = $employees->map(function (Employee $employee): array {
            return [
                'id' => (string) $employee->employee_id,
                'entity_type' => 'employee',
                'name' => (string) $employee->full_name_ar,
                'name_en' => null,
                'code' => $employee->employee_number,
                'icon' => 'fa-user-tie',
                'children_count' => 0,
                'members_count' => 1,
                'usage_label' => 'ملف موظف',
                'children_label' => 'ملف الكادر',
                'statistics' => [
                    ['label' => 'الرقم الوظيفي', 'value' => $employee->employee_number ?: '—'],
                    ['label' => 'الفئة الوظيفية', 'value' => $employee->staff_type_label ?? '—'],
                    ['label' => 'سجلات هذا المؤهل بالجامعة', 'value' => $employee->qualifications->count()],
                ],
                'parent_name' => $employee->current_unit?->unit_name_ar,
                'profile_url' => route('employees.show', $employee->employee_id),
                'can_manage' => false,
                'can_delete' => false,
                'update_url' => null,
                'destroy_url' => null,
                'payload' => [
                    'employee_number' => $employee->employee_number,
                    'staff_type' => $employee->primaryCategory(),
                ],
            ];
        })->values();

        return $this->cappedTreeResponse($items, $offset, $limit, $total);
    }

    private function referenceUnitNodes(Request $request, ?AppUser $currentUser, int $offset, int $limit): JsonResponse
    {
        $tab = (string) $request->query('tab');
        $level = (string) $request->query('level');
        $parentId = (string) $request->query('parent_id', '');
        $referenceId = $level === 'reference_units'
            ? $parentId
            : (string) $request->query('reference_id', '');
        $models = [
            'unit_types' => UnitType::class,
            'ranks' => AcademicRank::class,
            'grades' => JobGrade::class,
            'statuses' => EmploymentStatus::class,
            'job_positions' => JobPosition::class,
            'doc_types' => DocumentType::class,
            'job_titles' => JobTitle::class,
            'decision_types' => DecisionType::class,
            'specializations' => Specialization::class,
            'qualification_levels' => QualificationLevel::class,
            'qualification_grades' => QualificationGrade::class,
            'appointing_authorities' => AppointingAuthority::class,
            'governorates' => Governorate::class,
        ];
        $numericReferenceTabs = ['unit_types', 'statuses', 'job_positions', 'decision_types', 'qualification_levels', 'qualification_grades', 'appointing_authorities', 'governorates'];
        $modelClass = $models[$tab] ?? null;

        if (
            $modelClass === null
            || (in_array($tab, $numericReferenceTabs, true) ? ! ctype_digit($referenceId) : ! Str::isUuid($referenceId))
            || ! $modelClass::query()->whereKey($referenceId)->exists()
        ) {
            return response()->json(['ok' => false, 'message' => 'التصنيف المرجعي غير موجود.'], 404);
        }

        $tree = $this->referenceUnitTreeData($tab, $currentUser, $referenceId);
        $units = $tree['units'];
        $rootIds = $units->whereNull('parent_unit_id')->pluck('organizational_unit_id')->map(fn ($id): string => (string) $id)->all();
        if ($level === 'reference_units') {
            $candidateUnits = $units->filter(fn (OrganizationalUnit $unit): bool => in_array((string) $unit->parent_unit_id, $rootIds, true))->values();
        } elseif (Str::isUuid($parentId)) {
            $candidateUnits = $units->where('parent_unit_id', $parentId)->values();
        } else {
            $candidateUnits = collect();
        }

        $matchingUnits = $candidateUnits
            ->filter(fn (OrganizationalUnit $unit): bool => (int) ($tree['subtree_counts_by_unit'][(string) $unit->organizational_unit_id][$referenceId] ?? 0) > 0)
            ->values();
        $usageLabel = $tab === 'decision_types'
            ? 'ارتباط القرار بالوحدة'
            : $this->referenceUnitUsageLabel($tab);
        $maxSubtreeCount = (int) $matchingUnits
            ->map(fn (OrganizationalUnit $unit): int => (int) ($tree['subtree_counts_by_unit'][(string) $unit->organizational_unit_id][$referenceId] ?? 0))
            ->max();

        $bounds = BrowseLimitService::clampOffsetLimit($offset, $limit);
        $matchedTotal = $matchingUnits->count();
        if ($bounds['skip']) {
            return $this->cappedTreeResponse(collect(), $offset, $limit, $matchedTotal);
        }

        $items = $matchingUnits->slice($bounds['offset'], $bounds['limit'])->map(function (OrganizationalUnit $unit) use ($tree, $referenceId, $units, $usageLabel, $maxSubtreeCount): array {
            $unitId = (string) $unit->organizational_unit_id;
            $subtreeCount = (int) ($tree['subtree_counts_by_unit'][$unitId][$referenceId] ?? 0);
            $directCount = (int) ($tree['direct_counts_by_unit'][$unitId][$referenceId] ?? 0);
            $childrenCount = $units
                ->where('parent_unit_id', $unitId)
                ->filter(fn (OrganizationalUnit $child): bool => (int) ($tree['subtree_counts_by_unit'][(string) $child->organizational_unit_id][$referenceId] ?? 0) > 0)
                ->count();
            $parent = $units->firstWhere('organizational_unit_id', $unit->parent_unit_id);

            return [
                'id' => $unitId,
                'entity_type' => 'organizational_unit',
                'name' => $unit->unit_name_ar,
                'name_en' => null,
                'code' => null,
                'unit_type' => $unit->unit_type,
                'icon' => $this->organizationalUnitTreeIcon($unit->unit_type),
                'children_count' => $childrenCount,
                'members_count' => $subtreeCount,
                'usage_label' => $usageLabel,
                'children_label' => 'وحدات تنظيمية فرعية',
                'statistics' => [
                    ['label' => $usageLabel.' في الوحدة وفروعها', 'value' => $subtreeCount],
                    ['label' => $usageLabel.' المرتبطة مباشرة بالوحدة', 'value' => $directCount],
                ],
                'chart' => [
                    'title' => 'حجم الارتباط مقارنة بأعلى وحدة مناظرة',
                    'value' => $subtreeCount,
                    'total' => $maxSubtreeCount,
                    'value_label' => $usageLabel.' في الوحدة وفروعها',
                    'total_label' => 'أعلى عدد بين الوحدات المناظرة',
                ],
                'parent_name' => $parent?->unit_name_ar,
                'can_manage' => false,
                'can_delete' => false,
                'update_url' => null,
                'destroy_url' => null,
                'payload' => [
                    'is_active' => (bool) $unit->is_active,
                ],
            ];
        })->values();

        return $this->cappedTreeResponse($items, $offset, $limit, $matchedTotal);
    }

    /**
     * بناء استجابة الشجرة مع التمرير التدريجي بدون سقف حصر.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     */
    private function cappedTreeResponse(Collection $items, int $offset, int $limit, int $actualTotal): JsonResponse
    {
        $hasMore = ($offset + $items->count()) < $actualTotal;

        return response()->json([
            'ok' => true,
            'items' => $items,
            'offset' => $offset,
            'limit' => $limit,
            'total' => $actualTotal,
            'has_more' => $hasMore,
            'browse_cap' => null,
            'browse_cap_reached' => false,
            'browse_cap_message' => null,
        ]);
    }

    /**
     * @return array{
     *     units: Collection<int, OrganizationalUnit>,
     *     direct_counts_by_unit: array<string, array<string, int>>,
     *     subtree_counts_by_unit: array<string, array<string, int>>,
     *     total_usage_by_reference: array<string, int>,
     *     root_count_by_reference: array<string, int>
     * }
     */
    private function referenceUnitTreeData(string $tab, ?AppUser $currentUser, ?string $referenceId = null): array
    {
        $units = OrganizationalUnit::query()
            ->with('unitType:unit_type_id,type_name_ar,scope_level,is_top_branch')
            ->orderBy('unit_name_ar')
            ->get([
                'organizational_unit_id',
                'parent_unit_id',
                'unit_name_ar',
                'unit_type_id',
                'is_active',
            ]);
        $unitsByParent = $units->groupBy(fn (OrganizationalUnit $unit): string => (string) $unit->parent_unit_id);
        $directCountsByUnit = [];
        $visibleEmployeeIds = null;
        $referenceUsageRows = null;

        if ($tab === 'unit_types') {
            foreach ($units as $unit) {
                $unitId = (string) $unit->organizational_unit_id;
                $typeId = (string) $unit->unit_type_id;
                $directCountsByUnit[$unitId][$typeId] = 1;
            }
        } else {
            $visibleEmployeeIds = Employee::visibleTo($currentUser)
                ->approvedOnly()
                ->select('employees.employee_id')
                ->toBase();
            $referenceUsageRows = $this->referenceUnitUsageRows($tab, $currentUser);
            $usageCounts = DB::query()
                ->fromSub($referenceUsageRows, 'reference_usage')
                ->join('employee_organizational_units as eua', function ($join) {
                    $join->on('reference_usage.employee_id', '=', 'eua.employee_id')
                        ->where('eua.is_primary_unit', true);
                })
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('employee_organizational_units as eua_newer')
                        ->whereColumn('eua_newer.employee_id', 'eua.employee_id')
                        ->where('eua_newer.is_primary_unit', true)
                        ->whereColumn('eua_newer.start_date', '>', 'eua.start_date');
                })
                ->whereIn('reference_usage.employee_id', $visibleEmployeeIds)
                ->when($referenceId !== null, fn ($query) => $query->where('reference_usage.reference_id', $referenceId))
                ->select('reference_usage.reference_id', 'eua.organizational_unit_id')
                ->selectRaw('COUNT(DISTINCT reference_usage.usage_id) AS total')
                ->groupBy('reference_usage.reference_id', 'eua.organizational_unit_id')
                ->get();

            foreach ($usageCounts as $usageCount) {
                $unitId = (string) $usageCount->organizational_unit_id;
                $usageReferenceId = (string) $usageCount->reference_id;
                $directCountsByUnit[$unitId][$usageReferenceId] = (int) $usageCount->total;
            }
        }

        $subtreeCountsByUnit = [];
        $aggregateUnitCounts = function (OrganizationalUnit $unit) use (&$aggregateUnitCounts, &$subtreeCountsByUnit, $directCountsByUnit, $unitsByParent): array {
            $unitId = (string) $unit->organizational_unit_id;
            $totals = $directCountsByUnit[$unitId] ?? [];
            foreach ($unitsByParent->get($unitId, collect()) as $child) {
                foreach ($aggregateUnitCounts($child) as $refId => $count) {
                    $totals[$refId] = ($totals[$refId] ?? 0) + $count;
                }
            }
            $subtreeCountsByUnit[$unitId] = $totals;

            return $totals;
        };

        $totalUsageByReference = [];
        $rootCountByReference = [];
        foreach ($units->whereNull('parent_unit_id') as $universityRoot) {
            $aggregateUnitCounts($universityRoot);
            foreach ($units->where('parent_unit_id', $universityRoot->organizational_unit_id) as $faculty) {
                foreach ($subtreeCountsByUnit[(string) $faculty->organizational_unit_id] ?? [] as $usageReferenceId => $count) {
                    $totalUsageByReference[$usageReferenceId] = ($totalUsageByReference[$usageReferenceId] ?? 0) + $count;
                    if ($count > 0) {
                        $rootCountByReference[$usageReferenceId] = ($rootCountByReference[$usageReferenceId] ?? 0) + 1;
                    }
                }
            }
        }

        if ($referenceUsageRows !== null && $visibleEmployeeIds !== null) {
            $totalUsageByReference = DB::query()
                ->fromSub(clone $referenceUsageRows, 'reference_usage')
                ->whereIn('reference_usage.employee_id', $visibleEmployeeIds)
                ->when($referenceId !== null, fn ($query) => $query->where('reference_usage.reference_id', $referenceId))
                ->select('reference_usage.reference_id')
                ->selectRaw('COUNT(DISTINCT reference_usage.usage_id) AS total')
                ->groupBy('reference_usage.reference_id')
                ->get()
                ->mapWithKeys(fn (object $row): array => [(string) $row->reference_id => (int) $row->total])
                ->all();
        }

        return [
            'units' => $units,
            'direct_counts_by_unit' => $directCountsByUnit,
            'subtree_counts_by_unit' => $subtreeCountsByUnit,
            'total_usage_by_reference' => $totalUsageByReference,
            'root_count_by_reference' => $rootCountByReference,
        ];
    }

    private function referenceUnitUsageRows(string $tab, ?AppUser $currentUser): Builder
    {
        return match ($tab) {
            'ranks' => DB::table('academic_rank_histories as source')
                ->join('employees as e', 'e.employee_id', '=', 'source.employee_id')
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('academic_rank_histories as newer_rank')
                        ->whereColumn('newer_rank.employee_id', 'source.employee_id')
                        ->whereColumn('newer_rank.start_date', '>', 'source.start_date');
                })
                ->whereExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('employment_records as er_act')
                        ->join('employment_statuses as es_act', 'es_act.employment_status_id', '=', 'er_act.employment_status_id')
                        ->whereColumn('er_act.employee_id', 'e.employee_id')
                        ->whereNull('er_act.end_date')
                        ->whereIn('es_act.status_name_ar', ['موجود', 'على رأس العمل']);
                })
                ->select('source.academic_rank_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employee_id as usage_id'),
            'grades' => DB::table('administrative_grade_histories as source')
                ->select('source.job_grade_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employee_id as usage_id'),
            'statuses' => DB::table('employment_records as source')
                ->select('source.employment_status_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employment_record_id as usage_id'),
            'job_positions' => DB::table('employment_records as source')
                ->select('source.job_position_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employment_record_id as usage_id'),
            'doc_types' => DB::table('documents as source')
                ->where('source.is_active', true)
                ->when(! ($currentUser?->canViewConfidentialDocuments() ?? false), fn ($query) => $query->where('source.is_confidential', false))
                ->select('source.document_type_id as reference_id', 'source.employee_id')
                ->selectRaw('source.document_id as usage_id'),
            'job_titles' => DB::table('employment_records as source')
                ->select('source.job_title_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employment_record_id as usage_id'),
            'decision_types' => DB::table('employee_decisions as source')
                ->where('source.is_active', true)
                ->join('employee_decision_members as members', 'members.decision_id', '=', 'source.decision_id')
                ->select('source.decision_type_id as reference_id', 'members.employee_id')
                ->selectRaw('source.decision_id as usage_id'),
            'specializations' => DB::table('employee_qualifications as source')
                ->select('source.specialization_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employee_id as usage_id')
                ->union(
                    DB::table('employees as extra')
                        ->select('extra.exact_specialization_id as reference_id', 'extra.employee_id')
                        ->selectRaw('extra.employee_id as usage_id')
                ),
            'qualification_levels' => DB::table('employee_qualifications as source')
                ->select('source.qualification_level_id as reference_id', 'source.employee_id')
                ->selectRaw('source.qualification_id as usage_id')
                ->union(
                    DB::table('employees as extra')
                        ->select('extra.appointment_qual_level_id as reference_id', 'extra.employee_id')
                        ->selectRaw('extra.employee_id as usage_id')
                ),
            'qualification_grades' => DB::table('employee_qualifications as source')
                ->whereNotNull('source.qualification_grade_id')
                ->select('source.qualification_grade_id as reference_id', 'source.employee_id')
                ->selectRaw('source.qualification_id as usage_id'),
            'appointing_authorities' => DB::table('employees as source')
                ->whereNotNull('source.appointing_authority_id')
                ->select('source.appointing_authority_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employee_id as usage_id'),
            'governorates' => DB::table('employees as source')
                ->whereNotNull('source.birth_governorate_id')
                ->select('source.birth_governorate_id as reference_id', 'source.employee_id')
                ->selectRaw('source.employee_id as usage_id'),
            default => throw new \LogicException("No organizational tree usage source configured for [{$tab}]."),
        };
    }

    private function referenceUnitUsageLabel(string $tab): string
    {
        return match ($tab) {
            'doc_types' => 'وثيقة من هذا النوع',
            'unit_types' => 'وحدة من هذا النوع',
            'ranks' => 'موظف يشغل الرتبة',
            'grades' => 'موظف مرتبط بالدرجة',
            'statuses', 'job_positions' => 'سجل وظيفي',
            'job_titles' => 'ارتباط بالمسمى',
            'decision_types' => 'قرار مرتبط',
            'specializations' => 'موظف مرتبط بالتخصص',
            'qualification_levels' => 'مؤهل أو تعيين مرتبط بالمستوى',
            'qualification_grades' => 'مؤهل مرتبط بالتقدير',
            'appointing_authorities' => 'موظف معين بالجهة',
            'governorates' => 'موظف مولود بالمحافظة',
            default => 'سجل مرتبط',
        };
    }

    private function organizationalUnitTreeIcon(?string $unitType): string
    {
        return match (strtolower((string) $unitType)) {
            'faculty', 'college', 'center', 'institute', 'administration' => 'fa-building-columns',
            'department' => 'fa-sitemap',
            'office', 'unit', 'other' => 'fa-building',
            default => 'fa-building',
        };
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return Collection<int|string, array<int, array<string, int|string>>>
     */
    private function referenceStatistics(string $tab, array $ids, ?AppUser $currentUser): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $visibleEmployeeIds = fn (): Builder => Employee::visibleTo($currentUser)
            ->approvedOnly()
            ->select('employees.employee_id')
            ->toBase();

        if ($tab === 'job_titles') {
            $employmentStats = DB::table('employment_records as er')
                ->join('employees as e', 'e.employee_id', '=', 'er.employee_id')
                ->whereIn('er.employee_id', $visibleEmployeeIds())
                ->whereIn('er.job_title_id', $ids)
                ->select('er.job_title_id as reference_id')
                ->selectRaw('COUNT(*) AS employment_records')
                ->selectRaw("COUNT(DISTINCT CASE WHEN er.is_primary = TRUE AND er.end_date IS NULL AND EXISTS (SELECT 1 FROM employment_records er_a JOIN employment_statuses es_a ON es_a.employment_status_id = er_a.employment_status_id AND es_a.is_active = TRUE WHERE er_a.employee_id = e.employee_id AND er_a.end_date IS NULL AND es_a.status_name_ar IN ('موجود', 'على رأس العمل')) THEN er.employee_id END) AS current_employees")
                ->groupBy('er.job_title_id')
                ->get()
                ->keyBy('reference_id');

            return collect($ids)->mapWithKeys(function ($id) use ($employmentStats): array {
                $employment = $employmentStats->get($id);

                return [$id => [
                    ['label' => 'السجلات الوظيفية', 'value' => (int) ($employment->employment_records ?? 0)],
                    ['label' => 'الموظفون النشطون في مسمى حالي', 'value' => (int) ($employment->current_employees ?? 0)],
                ]];
            });
        }

        if ($tab === 'specializations') {
            $qualificationStats = DB::table('employee_qualifications as eq')
                ->whereIn('eq.employee_id', $visibleEmployeeIds())
                ->whereIn('eq.specialization_id', $ids)
                ->select('eq.specialization_id as reference_id')
                ->selectRaw('COUNT(DISTINCT eq.qualification_id) AS qualification_records')
                ->groupBy('eq.specialization_id')
                ->get()
                ->keyBy('reference_id');

            $specializationMembers = DB::query()
                ->fromSub(
                    DB::table('employee_qualifications as eq')
                        ->whereIn('eq.employee_id', $visibleEmployeeIds())
                        ->whereIn('eq.specialization_id', $ids)
                        ->select('eq.specialization_id as reference_id', 'eq.employee_id')
                        ->union(
                            DB::table('employees as e')
                                ->whereIn('e.employee_id', $visibleEmployeeIds())
                                ->whereIn('e.exact_specialization_id', $ids)
                                ->select('e.exact_specialization_id as reference_id', 'e.employee_id')
                        ),
                    'specialization_members'
                )
                ->select('reference_id')
                ->selectRaw('COUNT(DISTINCT employee_id) AS employees')
                ->groupBy('reference_id')
                ->get()
                ->keyBy('reference_id');

            return collect($ids)->mapWithKeys(function ($id) use ($qualificationStats, $specializationMembers): array {
                $qualification = $qualificationStats->get($id);
                $members = $specializationMembers->get($id);

                return [$id => [
                    ['label' => 'سجلات المؤهلات بالتخصص', 'value' => (int) ($qualification->qualification_records ?? 0)],
                    ['label' => 'الموظفون المرتبطون بالتخصص', 'value' => (int) ($members->employees ?? 0)],
                ]];
            });
        }

        $query = match ($tab) {
            'unit_types' => DB::table('organizational_units')
                ->where('is_active', true)
                ->whereIn('unit_type_id', $ids)
                ->select('unit_type_id as reference_id')
                ->selectRaw('COUNT(*) AS total')
                ->selectRaw('COUNT(*) FILTER (WHERE is_active = TRUE) AS active_total')
                ->groupBy('unit_type_id'),
            'ranks' => DB::table('academic_rank_histories as arh')
                ->join('employees as e', 'e.employee_id', '=', 'arh.employee_id')
                ->whereIn('arh.employee_id', $visibleEmployeeIds())
                ->whereIn('arh.academic_rank_id', $ids)
                ->select('arh.academic_rank_id as reference_id')
                ->selectRaw('COUNT(*) AS history_total')
                ->selectRaw("COUNT(DISTINCT CASE WHEN NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_n WHERE arh_n.employee_id = arh.employee_id AND arh_n.start_date > arh.start_date) AND EXISTS (SELECT 1 FROM employment_records er_a JOIN employment_statuses es_a ON es_a.employment_status_id = er_a.employment_status_id AND es_a.is_active = TRUE WHERE er_a.employee_id = e.employee_id AND er_a.end_date IS NULL AND es_a.status_name_ar IN ('موجود', 'على رأس العمل')) THEN arh.employee_id END) AS current_employees")
                ->groupBy('arh.academic_rank_id'),
            'grades' => DB::table('administrative_grade_histories as agh')
                ->join('employees as e', 'e.employee_id', '=', 'agh.employee_id')
                ->whereIn('agh.employee_id', $visibleEmployeeIds())
                ->whereIn('agh.job_grade_id', $ids)
                ->select('agh.job_grade_id as reference_id')
                ->selectRaw('COUNT(*) AS history_total')
                ->selectRaw("COUNT(DISTINCT CASE WHEN NOT EXISTS (SELECT 1 FROM administrative_grade_histories agh_n WHERE agh_n.employee_id = agh.employee_id AND agh_n.start_date > agh.start_date) AND EXISTS (SELECT 1 FROM employment_records er_a JOIN employment_statuses es_a ON es_a.employment_status_id = er_a.employment_status_id AND es_a.is_active = TRUE WHERE er_a.employee_id = e.employee_id AND er_a.end_date IS NULL AND es_a.status_name_ar IN ('موجود', 'على رأس العمل')) THEN agh.employee_id END) AS current_employees")
                ->groupBy('agh.job_grade_id'),
            'statuses', 'job_positions' => DB::table('employment_records as er')
                ->join('employees as e', 'e.employee_id', '=', 'er.employee_id')
                ->whereIn('er.employee_id', $visibleEmployeeIds())
                ->whereIn($tab === 'statuses' ? 'er.employment_status_id' : 'er.job_position_id', $ids)
                ->select(($tab === 'statuses' ? 'er.employment_status_id' : 'er.job_position_id').' as reference_id')
                ->selectRaw('COUNT(*) AS history_total')
                ->selectRaw('COUNT(*) FILTER (WHERE er.is_primary = TRUE AND er.end_date IS NULL) AS current_records')
                ->selectRaw("COUNT(DISTINCT CASE WHEN er.is_primary = TRUE AND er.end_date IS NULL AND EXISTS (SELECT 1 FROM employment_records er_a JOIN employment_statuses es_a ON es_a.employment_status_id = er_a.employment_status_id AND es_a.is_active = TRUE WHERE er_a.employee_id = e.employee_id AND er_a.end_date IS NULL AND es_a.status_name_ar IN ('موجود', 'على رأس العمل')) THEN er.employee_id END) AS current_employees")
                ->groupBy($tab === 'statuses' ? 'er.employment_status_id' : 'er.job_position_id'),
            'doc_types' => DB::table('documents')
                ->where('documents.is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('documents.decision_id')
                        ->orWhereExists(function ($related): void {
                            $related->select(DB::raw(1))
                                ->from('employee_decisions as active_decision')
                                ->whereColumn('active_decision.decision_id', 'documents.decision_id')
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
                ->where(function ($query): void {
                    $query->whereNull('documents.contract_id')
                        ->orWhereExists(function ($related): void {
                            $related->select(DB::raw(1))
                                ->from('contractor_contracts as active_contract')
                                ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_contract.employee_id')
                                ->whereColumn('active_contract.contract_id', 'documents.contract_id')
                                ->where('active_employee.is_active', true);
                        });
                })
                ->where(function ($query): void {
                    $query->whereNull('documents.qualification_id')
                        ->orWhereExists(function ($related): void {
                            $related->select(DB::raw(1))
                                ->from('employee_qualifications as active_qualification')
                                ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_qualification.employee_id')
                                ->whereColumn('active_qualification.qualification_id', 'documents.qualification_id')
                                ->where('active_employee.is_active', true);
                        });
                })
                ->join('employee_organizational_units as eua', function ($join) {
                    $join->on('documents.employee_id', '=', 'eua.employee_id')
                        ->where('eua.is_primary_unit', true);
                })
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('employee_organizational_units as eua_newer')
                        ->whereColumn('eua_newer.employee_id', 'eua.employee_id')
                        ->where('eua_newer.is_primary_unit', true)
                        ->whereColumn('eua_newer.start_date', '>', 'eua.start_date');
                })
                ->whereIn('documents.employee_id', Employee::visibleTo($currentUser)
                    ->approvedOnly()
                    ->select('employees.employee_id')
                    ->toBase())
                ->whereIn('documents.document_type_id', $ids)
                ->when(! ($currentUser?->canViewConfidentialDocuments() ?? false), fn ($q) => $q->where('documents.is_confidential', false))
                ->select('documents.document_type_id as reference_id')
                ->selectRaw('COUNT(DISTINCT documents.document_id) AS documents')
                ->selectRaw('COUNT(DISTINCT CASE WHEN documents.is_confidential = TRUE THEN documents.document_id END) AS confidential_documents')
                ->selectRaw('COUNT(DISTINCT documents.employee_id) AS employees')
                ->groupBy('documents.document_type_id'),
            'decision_types' => DB::table('employee_decisions as ed')
                ->where('ed.is_active', true)
                ->join('employee_decision_members as edm', 'edm.decision_id', '=', 'ed.decision_id')
                ->whereIn('edm.employee_id', $visibleEmployeeIds())
                ->whereIn('ed.decision_type_id', $ids)
                ->select('ed.decision_type_id as reference_id')
                ->selectRaw('COUNT(DISTINCT ed.decision_id) AS decisions')
                ->selectRaw('COUNT(DISTINCT CASE WHEN ed.is_valid = TRUE THEN ed.decision_id END) AS valid_decisions')
                ->selectRaw('COUNT(DISTINCT edm.employee_id) AS employees')
                ->groupBy('ed.decision_type_id'),
            'qualification_levels' => DB::table('employee_qualifications as eq')
                ->whereIn('eq.employee_id', $visibleEmployeeIds())
                ->whereIn('eq.qualification_level_id', $ids)
                ->select('eq.qualification_level_id as reference_id')
                ->selectRaw('COUNT(*) AS qualification_records')
                ->selectRaw('COUNT(DISTINCT eq.employee_id) AS employees')
                ->selectRaw('0 AS highest_qualifications')
                ->groupBy('eq.qualification_level_id'),
            'qualification_grades' => DB::table('employee_qualifications as eq')
                ->whereIn('eq.employee_id', $visibleEmployeeIds())
                ->whereIn('eq.qualification_grade_id', $ids)
                ->select('eq.qualification_grade_id as reference_id')
                ->selectRaw('COUNT(*) AS qualification_records')
                ->selectRaw('COUNT(DISTINCT eq.employee_id) AS employees')
                ->groupBy('eq.qualification_grade_id'),
            'appointing_authorities' => DB::table('employees')
                ->whereIn('employee_id', $visibleEmployeeIds())
                ->whereIn('appointing_authority_id', $ids)
                ->select('appointing_authority_id as reference_id')
                ->selectRaw('COUNT(DISTINCT employee_id) AS employees')
                ->groupBy('appointing_authority_id'),
            'governorates' => DB::table('employees')
                ->whereIn('employee_id', $visibleEmployeeIds())
                ->whereIn('birth_governorate_id', $ids)
                ->select('birth_governorate_id as reference_id')
                ->selectRaw('COUNT(DISTINCT employee_id) AS employees')
                ->groupBy('birth_governorate_id'),
            default => null,
        };

        if ($query === null) {
            return collect();
        }

        $rows = $query->get()->keyBy('reference_id');
        $appointmentCounts = $tab === 'qualification_levels'
            ? DB::table('employees')
                ->whereIn('employee_id', $visibleEmployeeIds())
                ->whereIn('appointment_qual_level_id', $ids)
                ->select('appointment_qual_level_id as reference_id')
                ->selectRaw('COUNT(DISTINCT employee_id) AS employees')
                ->groupBy('appointment_qual_level_id')
                ->pluck('employees', 'reference_id')
            : collect();
        $statistics = collect();
        foreach ($ids as $id) {
            $row = $rows->get($id);
            $values = match ($tab) {
                'unit_types' => [
                    ['label' => 'الوحدات المرتبطة', 'value' => (int) ($row->total ?? 0)],
                    ['label' => 'الوحدات النشطة', 'value' => (int) ($row->active_total ?? 0)],
                ],
                'ranks' => [
                    ['label' => 'شاغلو الرتبة حاليًا', 'value' => (int) ($row->current_employees ?? 0)],
                    ['label' => 'سجلات التدرج التاريخية', 'value' => (int) ($row->history_total ?? 0)],
                ],
                'grades' => [
                    ['label' => 'حاملو الدرجة حاليًا', 'value' => (int) ($row->current_employees ?? 0)],
                    ['label' => 'سجلات منح الدرجة', 'value' => (int) ($row->history_total ?? 0)],
                ],
                'statuses' => [
                    ['label' => 'السجلات الوظيفية', 'value' => (int) ($row->history_total ?? 0)],
                    ['label' => 'التكليفات الحالية', 'value' => (int) ($row->current_records ?? 0)],
                    ['label' => 'الموظفون النشطون في تكليف حالي', 'value' => (int) ($row->current_employees ?? 0)],
                ],
                'job_positions' => [
                    ['label' => 'السجلات الوظيفية', 'value' => (int) ($row->history_total ?? 0)],
                    ['label' => 'المواقف الحالية', 'value' => (int) ($row->current_records ?? 0)],
                    ['label' => 'الموظفون النشطون في موقف حالي', 'value' => (int) ($row->current_employees ?? 0)],
                ],
                'doc_types' => array_values(array_filter([
                    ['label' => 'الوثائق المسجلة', 'value' => (int) ($row->documents ?? 0)],
                    ($currentUser?->canViewConfidentialDocuments() ?? false)
                        ? ['label' => 'الوثائق السرية', 'value' => (int) ($row->confidential_documents ?? 0)]
                        : null,
                    ['label' => 'الموظفون أصحاب الوثائق', 'value' => (int) ($row->employees ?? 0)],
                ])),
                'decision_types' => [
                    ['label' => 'القرارات المرتبطة بكادر مرئي', 'value' => (int) ($row->decisions ?? 0)],
                    ['label' => 'القرارات السارية المرتبطة بكادر مرئي', 'value' => (int) ($row->valid_decisions ?? 0)],
                    ['label' => 'الموظفون المرتبطون', 'value' => (int) ($row->employees ?? 0)],
                ],
                'qualification_levels' => [
                    ['label' => 'سجلات المؤهلات', 'value' => (int) ($row->qualification_records ?? 0)],
                    ['label' => 'الموظفون الحاصلون عليها', 'value' => (int) ($row->employees ?? 0)],
                    ['label' => 'سجلات أعلى مؤهل', 'value' => (int) ($row->highest_qualifications ?? 0)],
                    ['label' => 'الموظفون المعينون على هذا المستوى', 'value' => (int) ($appointmentCounts[$id] ?? 0)],
                ],
                'qualification_grades' => [
                    ['label' => 'سجلات المؤهلات بهذا التقدير', 'value' => (int) ($row->qualification_records ?? 0)],
                    ['label' => 'الموظفون المرتبطون', 'value' => (int) ($row->employees ?? 0)],
                ],
                'appointing_authorities' => [
                    ['label' => 'الموظفون المعينون بالجهة', 'value' => (int) ($row->employees ?? 0)],
                ],
                'governorates' => [
                    ['label' => 'الموظفون المولودون بالمحافظة', 'value' => (int) ($row->employees ?? 0)],
                ],
                default => [],
            };
            $statistics->put($id, $values);
        }

        return $statistics;
    }
}
