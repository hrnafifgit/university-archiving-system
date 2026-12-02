<?php

namespace App\Http\Controllers;

use App\Services\ReferenceCacheService;
use App\Services\ReferenceLookupService;
use App\Support\StaffConstants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuickAddController extends Controller
{
    public function __construct(private readonly ReferenceLookupService $lookups) {}

    public function storeUnit(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'unit_code');
        if ($request->filled('unit_type')) {
            $request->merge(['unit_type' => strtolower(trim((string) $request->input('unit_type')))]);
        }

        $validated = $request->validate([
            'unit_name_ar' => 'required|string|max:200',
            'unit_code' => 'nullable|string|max:50|unique:organizational_units,unit_code',
            'unit_type_id' => 'nullable|integer|exists:unit_types,unit_type_id',
            'unit_type' => 'nullable|string|max:30|exists:unit_types,type_code',
            'parent_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
        ]);

        $unit = $this->lookups->createUnit($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $unit, 'id' => $unit->organizational_unit_id, 'name' => $unit->unit_name_ar]);
    }

    public function storeRank(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'rank_code');
        $validated = $request->validate([
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar',
            'rank_code' => 'nullable|string|max:50|unique:academic_ranks,rank_code',
            'rank_order' => 'nullable|integer|min:1|max:50|unique:academic_ranks,rank_order',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return response()->json(['error' => $error], 422);
        }

        $rank = $this->lookups->createRank($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $rank, 'id' => $rank->academic_rank_id, 'name' => $rank->rank_name_ar]);
    }

    public function storeGrade(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar',
            'grade_code' => 'nullable|string|max:50|unique:job_grades,grade_code',
        ]);

        $grade = $this->lookups->createGrade($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $grade, 'id' => $grade->job_grade_id, 'name' => $grade->grade_name_ar]);
    }

    public function storeStatus(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar',
            'status_code' => 'nullable|string|max:40|unique:employment_statuses,status_code',
            'is_active_status' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active_status') ? $request->boolean('is_active_status') : true;
        $status = $this->lookups->createStatus($validated, isQuickAdd: true, isActiveStatus: $isActive);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $status, 'id' => $status->employment_status_id, 'name' => $status->status_name_ar]);
    }

    public function storeJobPosition(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'position_code');
        $validated = $request->validate([
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar',
            'position_code' => 'nullable|string|max:40|unique:job_positions,position_code',
        ]);

        $pos = $this->lookups->createJobPosition($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $pos, 'id' => $pos->job_position_id, 'name' => $pos->position_name_ar]);
    }

    public function storePayrollStatus(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_name_ar' => 'required|string|max:120|unique:payroll_statuses,status_name_ar',
            'status_code' => 'nullable|string|max:40|unique:payroll_statuses,status_code',
            'scope' => 'nullable|in:all,academic,administrative',
        ]);

        $ps = $this->lookups->createPayrollStatus($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $ps, 'id' => $ps->payroll_status_id, 'name' => $ps->status_name_ar]);
    }

    public function storeDocType(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar',
            'type_code' => 'nullable|string|max:60|unique:document_types,type_code',
            'applies_to' => 'nullable|in:employee,qualification,decision,employment,general',
        ]);

        $dt = $this->lookups->createDocType($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $dt, 'id' => $dt->document_type_id, 'name' => $dt->type_name_ar]);
    }

    public function storeQualificationLevel(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'level_code');
        $validated = $request->validate([
            'level_name_ar' => 'required|string|max:120|unique:qualification_levels,level_name_ar',
            'level_code' => 'nullable|string|max:40|unique:qualification_levels,level_code',
            'level_order' => 'nullable|integer|min:1|max:50|unique:qualification_levels,level_order',
        ]);

        $ql = $this->lookups->createQualificationLevel($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $ql, 'id' => $ql->qualification_level_id, 'name' => $ql->level_name_ar]);
    }

    public function storeSpecialization(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'specialization_name_ar' => 'required|string|max:200',
            'specialization_type' => 'nullable|in:general,sub',
            'parent_specialization_id' => 'nullable|exists:specializations,specialization_id',
        ]);

        $spec = $this->lookups->createSpecialization($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $spec, 'id' => $spec->specialization_id, 'name' => $spec->specialization_name_ar]);
    }

    public function storeJobTitle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar',
            'title_name_en' => 'nullable|string|max:180',
        ]);

        $jt = $this->lookups->createJobTitle($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $jt, 'id' => $jt->job_title_id, 'name' => $jt->title_name_ar]);
    }

    public function storeUniversity(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'university_name_ar' => 'required|string|max:220',
            'country_id' => 'nullable|exists:countries,country_id',
        ]);

        $u = $this->lookups->createUniversity($validated, isQuickAdd: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $u, 'id' => $u->university_id, 'name' => $u->university_name_ar]);
    }

    public function storeDecisionType(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar',
            'type_code' => 'nullable|string|max:50|unique:decision_types,type_code',
            'requires_end_date' => 'nullable|boolean',
        ]);

        $dt = $this->lookups->createDecisionType($validated, isQuickAdd: true, requiresEndDate: $request->boolean('requires_end_date'));
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $dt, 'id' => $dt->decision_type_id, 'name' => $dt->type_name_ar]);
    }

    public function storeUnitType(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:120|unique:unit_types,type_name_ar',
            'type_code' => 'nullable|string|max:40|unique:unit_types,type_code',
            'type_name_en' => 'nullable|string|max:120',
            'is_top_branch' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:1|max:500',
        ]);

        $unitType = $this->lookups->createUnitType($validated, isActive: true);
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $unitType, 'id' => $unitType->unit_type_id, 'name' => $unitType->type_name_ar]);
    }

    public function storeCountry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'country_name_ar' => 'required|string|max:120|unique:countries,country_name_ar',
            'country_name_en' => 'nullable|string|max:120',
            'iso_code' => 'nullable|string|size:2|unique:countries,iso_code',
        ]);

        $country = $this->lookups->createCountry($validated);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return response()->json(['success' => true, 'item' => $country, 'id' => $country->country_id, 'name' => $country->country_name_ar]);
    }
}
