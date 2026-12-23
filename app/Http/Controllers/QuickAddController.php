<?php

namespace App\Http\Controllers;

use App\Services\ReferenceCacheService;
use App\Services\ReferenceLookupService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuickAddController extends Controller
{
    public function __construct(private readonly ReferenceLookupService $lookups) {}

    public function callAction($method, $parameters)
    {
        $user = $this->currentUser();
        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'الإضافة السريعة للبيانات المرجعية محصورة بمدير النظام فقط.');
        }

        return $this->{$method}(...array_values($parameters));
    }

    private function jsonLookupCreated(Model $item, string $pkField, string $nameField, bool $clearRefCache = false): JsonResponse
    {
        if ($clearRefCache) {
            ReferenceCacheService::clearCache();
        }
        StaffConstants::clearStatsCache();

        return response()->json([
            'success' => true,
            'item' => $item,
            'id' => $item->{$pkField},
            'name' => $item->{$nameField},
        ]);
    }

    public function storeUnit(Request $request): JsonResponse
    {
        if ($request->filled('unit_type')) {
            $request->merge(['unit_type' => strtolower(trim((string) $request->input('unit_type')))]);
        }

        $validated = $request->validate([
            'unit_name_ar' => 'required|string|max:200',
            'unit_type_id' => 'nullable|integer|exists:unit_types,unit_type_id',
            'unit_type' => 'nullable|string|max:30',
            'parent_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createUnit($validated, isQuickAdd: true),
            'organizational_unit_id',
            'unit_name_ar'
        );
    }

    public function storeRank(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar',
            'rank_order' => 'nullable|integer|min:1|max:50|unique:academic_ranks,rank_order',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return response()->json(['error' => $error], 422);
        }

        return $this->jsonLookupCreated(
            $this->lookups->createRank($validated, isQuickAdd: true),
            'academic_rank_id',
            'rank_name_ar'
        );
    }

    public function storeGrade(Request $request): JsonResponse
    {
        $this->lookups->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar',
            'grade_code' => 'nullable|string|max:50|unique:job_grades,grade_code',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createGrade($validated, isQuickAdd: true),
            'job_grade_id',
            'grade_name_ar'
        );
    }

    public function storeStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createStatus($validated, isQuickAdd: true),
            'employment_status_id',
            'status_name_ar'
        );
    }

    public function storeJobPosition(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createJobPosition($validated, isQuickAdd: true),
            'job_position_id',
            'position_name_ar'
        );
    }

    public function storeDocType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar',
            'applies_to' => 'nullable|in:employee,qualification,decision,employment,general',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createDocType($validated, isQuickAdd: true),
            'document_type_id',
            'type_name_ar'
        );
    }

    public function storeQualificationLevel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'level_name_ar' => 'required|string|max:120|unique:qualification_levels,level_name_ar',
            'level_order' => 'nullable|integer|min:1|max:50|unique:qualification_levels,level_order',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createQualificationLevel($validated, isQuickAdd: true),
            'qualification_level_id',
            'level_name_ar'
        );
    }

    public function storeSpecialization(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'specialization_name_ar' => 'required|string|max:200',
            'specialization_type' => 'nullable|in:general,sub',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createSpecialization($validated, isQuickAdd: true),
            'specialization_id',
            'specialization_name_ar'
        );
    }

    public function storeJobTitle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createJobTitle($validated, isQuickAdd: true),
            'job_title_id',
            'title_name_ar'
        );
    }

    public function storeUniversity(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'university_name_ar' => 'required|string|max:220',
            'country_id' => 'nullable|exists:countries,country_id',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createUniversity($validated, isQuickAdd: true),
            'university_id',
            'university_name_ar'
        );
    }

    public function storeDecisionType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createDecisionType($validated, isQuickAdd: true),
            'decision_type_id',
            'type_name_ar'
        );
    }

    public function storeUnitType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:120|unique:unit_types,type_name_ar',
            'is_top_branch' => 'nullable|boolean',
            'scope_level' => 'nullable|in:university,faculty,department,unit',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createUnitType($validated),
            'unit_type_id',
            'type_name_ar'
        );
    }

    public function storeCountry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'country_name_ar' => 'required|string|max:120|unique:countries,country_name_ar',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createCountry($validated),
            'country_id',
            'country_name_ar',
            clearRefCache: true
        );
    }

    public function storeAppointingAuthority(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ar' => 'required|string|max:220|unique:appointing_authorities,name_ar',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createAppointingAuthority($validated, isQuickAdd: true),
            'appointing_authority_id',
            'name_ar',
            clearRefCache: true
        );
    }

    public function storeGovernorate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ar' => 'required|string|max:120|unique:governorates,name_ar',
            'country_id' => 'nullable|integer|exists:countries,country_id',
        ]);

        return $this->jsonLookupCreated(
            $this->lookups->createGovernorate($validated, isQuickAdd: true),
            'governorate_id',
            'name_ar',
            clearRefCache: true
        );
    }
}
