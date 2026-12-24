<?php

namespace App\Http\Controllers;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AdministrativeGradeHistory;
use App\Models\AppointingAuthority;
use App\Models\Employee;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\Governorate;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\QualificationLevel;
use App\Models\SystemPolicy;
use App\Services\SystemPolicyService;
use Illuminate\Http\Request;

class PersonnelReferenceController extends MasterDataMutationController
{
    public function storeRank(Request $request)
    {
        $validated = $request->validate([
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar',
            'rank_order' => 'required|integer|min:1|max:50|unique:academic_ranks,rank_order',
            'min_qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'max_qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return $this->masterLiveError($error, ['rank_name_ar' => $error]);
        }

        if ($rangeErr = $this->validateRankQualificationRange($validated)) {
            return $this->masterLiveError($rangeErr, ['max_qualification_level_id' => $rangeErr]);
        }

        $rank = $this->lookups->createRank($validated, isQuickAdd: false);
        $rank->update([
            'min_qualification_level_id' => ! empty($validated['min_qualification_level_id']) ? (int) $validated['min_qualification_level_id'] : null,
            'max_qualification_level_id' => ! empty($validated['max_qualification_level_id']) ? (int) $validated['max_qualification_level_id'] : null,
        ]);

        return $this->masterLiveSuccess('ranks', 'تم إضافة الرتبة الأكاديمية بنجاح.');
    }

    public function updateRank(Request $request, $id)
    {
        $rank = AcademicRank::findOrFail($id);
        $validated = $request->validate([
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar,'.$rank->academic_rank_id.',academic_rank_id',
            'rank_order' => 'required|integer|min:1|max:50|unique:academic_ranks,rank_order,'.$rank->academic_rank_id.',academic_rank_id',
            'min_qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'max_qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return $this->masterLiveError($error, ['rank_name_ar' => $error]);
        }

        if ($rangeErr = $this->validateRankQualificationRange($validated)) {
            return $this->masterLiveError($rangeErr, ['max_qualification_level_id' => $rangeErr]);
        }

        $old = [
            'rank_name_ar' => $rank->rank_name_ar,
            'min_qualification_level_id' => $rank->min_qualification_level_id,
            'max_qualification_level_id' => $rank->max_qualification_level_id,
        ];
        $rank->update([
            'rank_name_ar' => $validated['rank_name_ar'],
            'rank_order' => $validated['rank_order'],
            'min_qualification_level_id' => ! empty($validated['min_qualification_level_id']) ? (int) $validated['min_qualification_level_id'] : null,
            'max_qualification_level_id' => ! empty($validated['max_qualification_level_id']) ? (int) $validated['max_qualification_level_id'] : null,
        ]);

        return $this->finishLookupMutation('ranks', 'RANK_UPDATE', 'academic_ranks', $rank->academic_rank_id, $old, $validated, 'تم تعديل الرتبة الأكاديمية بنجاح.');
    }

    /**
     * تحديث سياسات وضوابط الكادر الديناميكية من شاشة الهيكل والبيانات المرجعية.
     */
    public function updatePolicies(Request $request)
    {
        $policies = SystemPolicy::all()->keyBy('policy_key');
        $input = (array) $request->input('policies', []);
        $rules = [];
        foreach ($policies as $key => $policy) {
            if ($policy->value_type === 'mode') {
                $rules["policies.{$key}"] = 'required|in:block,warn,off';
            } elseif ($policy->value_type === 'integer') {
                $rules["policies.{$key}"] = 'required|integer|min:0|max:100';
            } else {
                $rules["policies.{$key}"] = 'nullable|in:0,1';
            }
        }

        $validated = $request->validate($rules);
        $now = now();
        $updated = [];
        foreach ($policies as $key => $policy) {
            if (! array_key_exists($key, $validated['policies'] ?? [])) {
                continue;
            }
            $newVal = (string) $validated['policies'][$key];
            if ($policy->policy_value !== $newVal) {
                $policy->update([
                    'policy_value' => $newVal,
                    'updated_at' => $now,
                ]);
                $updated[$key] = $newVal;
            }
        }

        SystemPolicyService::clearCache();

        return $this->finishLookupMutation('policies', 'SYSTEM_POLICIES_UPDATE', 'system_policies', null, [], $updated, 'تم حفظ سياسات وضوابط الكادر بنجاح.', clearRefCache: true);
    }

    private function validateRankQualificationRange(array $validated): ?string
    {
        $minId = ! empty($validated['min_qualification_level_id']) ? (int) $validated['min_qualification_level_id'] : null;
        $maxId = ! empty($validated['max_qualification_level_id']) ? (int) $validated['max_qualification_level_id'] : null;
        if (! $minId || ! $maxId) {
            return null;
        }

        $minLevel = QualificationLevel::find($minId);
        $maxLevel = QualificationLevel::find($maxId);
        if ($minLevel && $maxLevel && $minLevel->level_order !== null && $maxLevel->level_order !== null) {
            if ((int) $maxLevel->level_order < (int) $minLevel->level_order) {
                return "أعلى مؤهل مسموح ({$maxLevel->level_name_ar}) لا يمكن أن يكون أدنى من أدنى مؤهل مطلوب ({$minLevel->level_name_ar}).";
            }
        }

        return null;
    }

    public function destroyRank($id)
    {
        return $this->destroyLookupRecord(
            AcademicRank::class,
            $id,
            fn ($rec, $id) => AcademicRankHistory::where('academic_rank_id', $id)->exists(),
            'لا يمكن حذف هذه الرتبة لارتباطها بسجل تدرج علمي للكوادر.',
            'rank_name_ar',
            'ranks',
            'RANK_DELETE',
            'academic_ranks',
            logUuidColumn: true,
            clearRefCache: false,
            successMessage: 'تم حذف الرتبة بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 3. الدرجات الوظيفية (Job Grades)
    // ------------------------------------------------------------------

    public function storeGrade(Request $request)
    {
        $this->lookups->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_code' => 'nullable|string|max:50|unique:job_grades,grade_code',
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar',
        ]);

        $this->lookups->createGrade($validated, isQuickAdd: false);

        return $this->masterLiveSuccess('grades', 'تمت إضافة الدرجة الوظيفية بنجاح.');
    }

    public function updateGrade(Request $request, $id)
    {
        $grade = JobGrade::findOrFail($id);
        $this->lookups->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_code' => 'nullable|string|max:50|unique:job_grades,grade_code,'.$grade->job_grade_id.',job_grade_id',
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar,'.$grade->job_grade_id.',job_grade_id',
        ]);

        $old = ['grade_name_ar' => $grade->grade_name_ar];
        $grade->update([
            'grade_code' => isset($validated['grade_code']) ? strtoupper($validated['grade_code']) : $grade->grade_code,
            'grade_name_ar' => $validated['grade_name_ar'],
        ]);

        return $this->finishLookupMutation('grades', 'GRADE_UPDATE', 'job_grades', $grade->job_grade_id, $old, $validated, 'تم تعديل الدرجة الوظيفية بنجاح.');
    }

    public function destroyGrade($id)
    {
        return $this->destroyLookupRecord(
            JobGrade::class,
            $id,
            fn ($rec, $id) => AdministrativeGradeHistory::where('job_grade_id', $id)->exists(),
            'لا يمكن حذف هذه الدرجة لارتباطها بسجلات وظيفية.',
            'grade_name_ar',
            'grades',
            'GRADE_DELETE',
            'job_grades',
            logUuidColumn: true,
            clearRefCache: false,
            successMessage: 'تم حذف الدرجة الوظيفية بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 4. الحالات الوظيفية (Employment Statuses)
    // ------------------------------------------------------------------

    public function storeStatus(Request $request)
    {
        $validated = $request->validate([
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar',
        ]);

        $this->lookups->createStatus($validated, isQuickAdd: false);

        return $this->masterLiveSuccess('statuses', 'تم إضافة الحالة الوظيفية بنجاح.');
    }

    public function updateStatus(Request $request, $id)
    {
        $status = EmploymentStatus::findOrFail($id);
        $validated = $request->validate([
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar,'.$status->employment_status_id.',employment_status_id',
        ]);

        $old = ['status_name_ar' => $status->status_name_ar];
        $status->update([
            'status_name_ar' => $validated['status_name_ar'],
        ]);

        return $this->finishLookupMutation('statuses', 'STATUS_UPDATE', 'employment_statuses', null, $old, $validated, 'تم تحديث الحالة الوظيفية بنجاح.');
    }

    public function destroyStatus($id)
    {
        return $this->destroyLookupRecord(
            EmploymentStatus::class,
            $id,
            fn ($rec, $id) => EmploymentRecord::where('employment_status_id', $id)->exists(),
            'لا يمكن حذف هذه الحالة لارتباطها بسجلات التعيين الوظيفي للكوادر.',
            'status_name_ar',
            'statuses',
            'STATUS_DELETE',
            'employment_statuses',
            logUuidColumn: false,
            clearRefCache: false,
            successMessage: 'تم حذف الحالة الوظيفية بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 5. المواقف الوظيفية (Job Positions)
    // ------------------------------------------------------------------

    public function storeJobPosition(Request $request)
    {
        $validated = $request->validate([
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar',
        ]);

        $this->lookups->createJobPosition($validated, isQuickAdd: false);

        return $this->masterLiveSuccess('job_positions', 'تم إضافة الموقف الوظيفي بنجاح.');
    }

    public function updateJobPosition(Request $request, $id)
    {
        $pos = JobPosition::findOrFail($id);
        $validated = $request->validate([
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar,'.$pos->job_position_id.',job_position_id',
        ]);

        $old = ['position_name_ar' => $pos->position_name_ar];
        $pos->update([
            'position_name_ar' => $validated['position_name_ar'],
        ]);

        return $this->finishLookupMutation('job_positions', 'POSITION_UPDATE', 'job_positions', null, $old, $validated, 'تم تعديل الموقف الوظيفي بنجاح.');
    }

    public function destroyJobPosition($id)
    {
        return $this->destroyLookupRecord(
            JobPosition::class,
            $id,
            fn ($rec, $id) => EmploymentRecord::where('job_position_id', $id)->exists(),
            'لا يمكن حذف هذا الموقف الوظيفي لارتباطه بسجلات التعيين الوظيفي للكوادر.',
            'position_name_ar',
            'job_positions',
            'POSITION_DELETE',
            'job_positions',
            logUuidColumn: false,
            clearRefCache: false,
            successMessage: 'تم حذف الموقف الوظيفي بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 8. المسميات الوظيفية (Job Titles)
    // ------------------------------------------------------------------

    public function storeJobTitle(Request $request)
    {
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar',
            'is_unique_per_unit' => 'nullable|boolean',
            'allowed_unit_type_ids' => 'nullable|array',
            'allowed_unit_type_ids.*' => 'integer|exists:unit_types,unit_type_id',
        ]);

        $allowedIds = ! empty($validated['allowed_unit_type_ids'])
            ? array_values(array_map('intval', $validated['allowed_unit_type_ids']))
            : null;

        $jt = $this->lookups->createJobTitle($validated, isQuickAdd: false);
        $jt->update([
            'is_unique_per_unit' => $request->boolean('is_unique_per_unit'),
            'allowed_unit_type_ids' => $allowedIds,
        ]);

        return $this->masterLiveSuccess('job_titles', 'تم إضافة المسمى الوظيفي بنجاح.');
    }

    public function updateJobTitle(Request $request, $id)
    {
        $jt = JobTitle::findOrFail($id);
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar,'.$jt->job_title_id.',job_title_id',
            'is_unique_per_unit' => 'nullable|boolean',
            'allowed_unit_type_ids' => 'nullable|array',
            'allowed_unit_type_ids.*' => 'integer|exists:unit_types,unit_type_id',
        ]);

        $old = ['title_name_ar' => $jt->title_name_ar];
        $jt->update([
            'title_name_ar' => $validated['title_name_ar'],
            'is_unique_per_unit' => $request->has('is_unique_per_unit')
                ? $request->boolean('is_unique_per_unit')
                : $jt->is_unique_per_unit,
            'allowed_unit_type_ids' => array_key_exists('allowed_unit_type_ids', $validated)
                ? (! empty($validated['allowed_unit_type_ids']) ? array_values(array_map('intval', $validated['allowed_unit_type_ids'])) : null)
                : $jt->allowed_unit_type_ids,
        ]);

        return $this->finishLookupMutation('job_titles', 'JOBTITLE_UPDATE', 'job_titles', $jt->job_title_id, $old, $validated, 'تم تعديل المسمى الوظيفي بنجاح.');
    }

    public function destroyJobTitle($id)
    {
        return $this->destroyLookupRecord(
            JobTitle::class,
            $id,
            fn ($rec, $id) => EmploymentRecord::where('job_title_id', $id)->exists(),
            'لا يمكن حذف هذا المسمى الوظيفي لارتباطه بسجلات وظيفية.',
            'title_name_ar',
            'job_titles',
            'JOBTITLE_DELETE',
            'job_titles',
            logUuidColumn: true,
            clearRefCache: false,
            successMessage: 'تم حذف المسمى الوظيفي بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 9. أنواع القرارات الإدارية (Decision Types)
    // ------------------------------------------------------------------

    // ------------------------------------------------------------------
    // 10. جهات التعيين (Appointing Authorities)
    // ------------------------------------------------------------------

    public function storeAppointingAuthority(Request $request)
    {
        $validated = $request->validate([
            'name_ar' => 'required|string|max:220|unique:appointing_authorities,name_ar',
        ]);

        $this->lookups->createAppointingAuthority($validated, isQuickAdd: false);

        return $this->masterLiveSuccess('appointing_authorities', 'تم إضافة جهة التعيين بنجاح.');
    }

    public function updateAppointingAuthority(Request $request, $id)
    {
        $authority = AppointingAuthority::findOrFail($id);
        $validated = $request->validate([
            'name_ar' => 'required|string|max:220|unique:appointing_authorities,name_ar,'.$authority->appointing_authority_id.',appointing_authority_id',
        ]);

        $old = ['name_ar' => $authority->name_ar];
        $authority->update([
            'name_ar' => trim($validated['name_ar']),
        ]);

        return $this->finishLookupMutation(
            'appointing_authorities',
            'APPOINTING_AUTHORITY_UPDATE',
            'appointing_authorities',
            null,
            $old,
            $authority->toArray(),
            'تم تحديث جهة التعيين بنجاح.',
            clearRefCache: true
        );
    }

    public function destroyAppointingAuthority($id)
    {
        return $this->destroyLookupRecord(
            AppointingAuthority::class,
            $id,
            fn ($rec, $id) => Employee::where('appointing_authority_id', $id)->exists(),
            'لا يمكن حذف جهة التعيين لارتباطها بسجلات كوادر قائمة.',
            'name_ar',
            'appointing_authorities',
            'APPOINTING_AUTHORITY_DELETE',
            'appointing_authorities',
            logUuidColumn: false,
            clearRefCache: true,
            successMessage: 'تم حذف جهة التعيين بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 11. المحافظات (Governorates)
    // ------------------------------------------------------------------

    public function storeGovernorate(Request $request)
    {
        $validated = $request->validate([
            'name_ar' => 'required|string|max:120|unique:governorates,name_ar',
            'country_id' => 'nullable|integer|exists:countries,country_id',
        ]);

        $this->lookups->createGovernorate($validated, isQuickAdd: false);

        return $this->masterLiveSuccess('governorates', 'تم إضافة المحافظة بنجاح.');
    }

    public function updateGovernorate(Request $request, $id)
    {
        $gov = Governorate::findOrFail($id);
        $validated = $request->validate([
            'name_ar' => 'required|string|max:120|unique:governorates,name_ar,'.$gov->governorate_id.',governorate_id',
            'country_id' => 'nullable|integer|exists:countries,country_id',
        ]);

        $old = [
            'name_ar' => $gov->name_ar,
            'country_id' => $gov->country_id,
        ];
        $gov->update([
            'name_ar' => trim($validated['name_ar']),
            'country_id' => array_key_exists('country_id', $validated) && $validated['country_id'] !== '' && $validated['country_id'] !== null
                ? (int) $validated['country_id']
                : $gov->country_id,
        ]);

        return $this->finishLookupMutation(
            'governorates',
            'GOVERNORATE_UPDATE',
            'governorates',
            null,
            $old,
            $gov->toArray(),
            'تم تحديث المحافظة بنجاح.',
            clearRefCache: true
        );
    }

    public function destroyGovernorate($id)
    {
        return $this->destroyLookupRecord(
            Governorate::class,
            $id,
            fn ($rec, $id) => Employee::where('birth_governorate_id', $id)->exists(),
            'لا يمكن حذف المحافظة لارتباطها بسجلات كوادر قائمة.',
            'name_ar',
            'governorates',
            'GOVERNORATE_DELETE',
            'governorates',
            logUuidColumn: false,
            clearRefCache: true,
            successMessage: 'تم حذف المحافظة بنجاح.'
        );
    }
}
