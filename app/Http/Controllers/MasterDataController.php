<?php

namespace App\Http\Controllers;

use App\Models\AppointingAuthority;
use App\Models\DocumentType;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Services\MasterDataTreeService;
use App\Services\ReferenceCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MasterDataController extends Controller
{
    public function index(Request $request, MasterDataTreeService $treeService)
    {
        $currentUser = $this->currentUser();
        $allowedTabs = [
            'org_units', 'unit_types', 'ranks', 'grades', 'statuses', 'job_positions',
            'doc_types', 'job_titles', 'decision_types',
            'specializations', 'qualification_levels', 'qualification_grades', 'countries', 'appointing_authorities',
        ];
        $requestedTab = (string) $request->query('tab', 'org_units');
        $tab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : 'org_units';

        $countQueries = [
            "SELECT 'org_units' AS lookup_key, COUNT(*) AS total FROM organizational_units",
            "SELECT 'unit_types' AS lookup_key, COUNT(*) AS total FROM unit_types",
            "SELECT 'ranks' AS lookup_key, COUNT(*) AS total FROM academic_ranks",
            "SELECT 'grades' AS lookup_key, COUNT(*) AS total FROM job_grades",
            "SELECT 'statuses' AS lookup_key, COUNT(*) AS total FROM employment_statuses",
            "SELECT 'job_positions' AS lookup_key, COUNT(*) AS total FROM job_positions",
            "SELECT 'doc_types' AS lookup_key, COUNT(*) AS total FROM document_types",
            "SELECT 'job_titles' AS lookup_key, COUNT(*) AS total FROM job_titles",
            "SELECT 'decision_types' AS lookup_key, COUNT(*) AS total FROM decision_types",
            "SELECT 'universities' AS lookup_key, COUNT(*) AS total FROM universities",
            "SELECT 'specializations' AS lookup_key, COUNT(*) AS total FROM specializations",
            "SELECT 'qualification_levels' AS lookup_key, COUNT(*) AS total FROM qualification_levels",
            "SELECT 'qualification_grades' AS lookup_key, COUNT(*) AS total FROM qualification_grades",
            "SELECT 'countries' AS lookup_key, COUNT(*) AS total FROM countries",
            "SELECT 'appointing_authorities' AS lookup_key, COUNT(*) AS total FROM appointing_authorities",
        ];
        $lookupCounts = collect(DB::select(implode(' UNION ALL ', $countQueries)))
            ->mapWithKeys(fn (object $row): array => [$row->lookup_key => (int) $row->total])
            ->all();

        $allParentUnits = collect();
        $rootUniv = null;
        $faculties = collect();
        $orgUnitsByParent = collect();
        $docCountsByUnit = collect();
        $staffStatsByUnit = collect();
        $orgNodeStatsById = [];
        $orgSearchTextById = [];
        $allUnitHierarchyOptions = [];

        if ($tab === 'org_units') {
            $dashboardData = $treeService->buildOrgUnitsDashboardData($currentUser);
            $allParentUnits = $dashboardData['allParentUnits'];
            $rootUniv = $dashboardData['rootUniv'];
            $orgUnitsByParent = $dashboardData['orgUnitsByParent'];
            $faculties = $dashboardData['faculties'];
            $docCountsByUnit = $dashboardData['docCountsByUnit'];
            $staffStatsByUnit = $dashboardData['staffStatsByUnit'];
            $orgNodeStatsById = $dashboardData['orgNodeStatsById'];
            $orgSearchTextById = $dashboardData['orgSearchTextById'];
            $allUnitHierarchyOptions = $dashboardData['allUnitHierarchyOptions'];
        }

        $emptyCollection = collect();
        $needsUnitTypes = in_array($tab, ['org_units', 'unit_types', 'job_titles'], true);
        $unitTypes = $needsUnitTypes
            ? UnitType::withCount('organizationalUnits')->orderBy('type_name_ar')->get()
            : $emptyCollection;
        $activeUnitTypes = $needsUnitTypes ? ReferenceCacheService::activeUnitTypes() : $emptyCollection;
        $ranks = $tab === 'ranks' ? ReferenceCacheService::academicRanks() : $emptyCollection;
        $grades = $tab === 'grades' ? ReferenceCacheService::jobGrades() : $emptyCollection;
        $statuses = $tab === 'statuses' ? ReferenceCacheService::employmentStatuses() : $emptyCollection;
        $jobPositions = $tab === 'job_positions' ? JobPosition::orderBy('position_name_ar')->get() : $emptyCollection;
        $documentTypes = $tab === 'doc_types' ? DocumentType::orderBy('type_name_ar')->get() : $emptyCollection;
        $jobTitles = $tab === 'job_titles' ? JobTitle::orderBy('title_name_ar')->get() : $emptyCollection;
        $decisionTypes = $tab === 'decision_types' ? ReferenceCacheService::decisionTypes() : $emptyCollection;
        $countries = $tab === 'countries' ? ReferenceCacheService::countries() : $emptyCollection;
        $appointingAuthorities = $tab === 'appointing_authorities'
            ? AppointingAuthority::withCount('employees')->orderBy('name_ar')->get()
            : $emptyCollection;
        $countryUniversityRankTree = collect();
        $specializations = $tab === 'specializations'
            ? Specialization::orderBy('specialization_type')->orderBy('specialization_name_ar')->get()
            : $emptyCollection;
        $generalSpecializations = $specializations->where('specialization_type', 'general')->values();
        $needsQualificationLevels = in_array($tab, ['ranks', 'qualification_levels', 'countries'], true);
        $qualificationLevels = $needsQualificationLevels ? ReferenceCacheService::qualificationLevels() : $emptyCollection;
        if ($qualificationLevels->isNotEmpty()) {
            $qlById = $qualificationLevels->keyBy('qualification_level_id');
            $qualificationLevels->each(function ($ql) use ($qlById) {
                $pre = $ql->prerequisite_level_id ? $qlById->get($ql->prerequisite_level_id) : null;
                $ql->setRelation('prerequisiteLevel', $pre);
            });
        }
        $qualificationGrades = $tab === 'qualification_grades' ? ReferenceCacheService::qualificationGrades() : $emptyCollection;

        $viewData = compact(
            'tab',
            'currentUser',
            'rootUniv',
            'faculties',
            'lookupCounts',
            'docCountsByUnit',
            'staffStatsByUnit',
            'allParentUnits',
            'orgUnitsByParent',
            'orgNodeStatsById',
            'orgSearchTextById',
            'allUnitHierarchyOptions',
            'unitTypes',
            'activeUnitTypes',
            'ranks',
            'grades',
            'statuses',
            'jobPositions',
            'documentTypes',
            'jobTitles',
            'decisionTypes',
            'countries',
            'appointingAuthorities',
            'specializations',
            'generalSpecializations',
            'qualificationLevels',
            'qualificationGrades',
            'countryUniversityRankTree'
        );

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            return response()->json([
                'ok' => true,
                'tab' => $tab,
                'lookup_counts' => $lookupCounts,
                'org_tree_html' => $tab === 'org_units'
                    ? view('master_data.partials._org_tree_list_content', $viewData)->render()
                    : null,
                'modals_html' => view('master_data.partials._modals', $viewData)->render(),
            ]);
        }

        return view('master_data.index', $viewData);
    }

    public function treeNodes(Request $request, MasterDataTreeService $treeService): JsonResponse
    {
        return $treeService->buildTreeNodes($request, $this->currentUser());
    }
}
