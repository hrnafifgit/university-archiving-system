<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\QualificationGrade;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\University;
use Illuminate\Http\Request;

class AcademicReferenceController extends MasterDataMutationController
{
    public function storeUniversity(Request $request)
    {
        $validated = $request->validate([
            'university_name_ar' => 'required|string|max:220',
            'country_id' => 'nullable|exists:countries,country_id',
        ]);

        $exists = University::where('university_name_ar', $validated['university_name_ar'])
            ->where('country_id', $validated['country_id'] ?? null)
            ->exists();
        if ($exists) {
            return $this->masterLiveError('هذه الجامعة مسجلة بالفعل لهذه الدولة.', ['university_name_ar' => 'هذه الجامعة مسجلة بالفعل لهذه الدولة.']);
        }

        $this->lookups->createUniversity($validated, isQuickAdd: false);

        return $this->masterLiveSuccess('universities', 'تمت إضافة الجامعة بنجاح.');
    }

    public function updateUniversity(Request $request, $id)
    {
        $u = University::findOrFail($id);
        $validated = $request->validate([
            'university_name_ar' => 'required|string|max:220',
            'country_id' => 'nullable|exists:countries,country_id',
        ]);

        $exists = University::where('university_name_ar', $validated['university_name_ar'])
            ->where('country_id', $validated['country_id'] ?? null)
            ->where('university_id', '!=', $u->university_id)
            ->exists();
        if ($exists) {
            return $this->masterLiveError('يوجد مسمى مطابق لهذه الجامعة في نفس الدولة.', ['university_name_ar' => 'يوجد مسمى مطابق لهذه الجامعة في نفس الدولة.']);
        }

        $old = ['university_name_ar' => $u->university_name_ar];
        $u->update([
            'university_name_ar' => $validated['university_name_ar'],
            'country_id' => $validated['country_id'] ?? null,
        ]);

        return $this->finishLookupMutation('universities', 'UNIVERSITY_UPDATE', 'universities', $u->university_id, $old, $validated, 'تم تعديل بيانات الجامعة بنجاح.', clearRefCache: true);
    }

    public function destroyUniversity($id)
    {
        return $this->destroyLookupRecord(
            University::class,
            $id,
            fn ($rec, $id) => EmployeeQualification::where('university_id', $id)->exists(),
            'لا يمكن حذف هذه الجامعة لوجود مؤهلات علمية مسجلة منها.',
            'university_name_ar',
            'universities',
            'UNIVERSITY_DELETE',
            'universities',
            logUuidColumn: true,
            clearRefCache: true,
            successMessage: 'تم حذف الجامعة بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 11. التخصصات العلمية (Specializations)
    // ------------------------------------------------------------------

    public function storeSpecialization(Request $request)
    {
        $validated = $request->validate([
            'specialization_name_ar' => 'required|string|max:200',
            'specialization_type' => 'required|in:general,sub',
        ]);

        $exists = Specialization::where('specialization_name_ar', $validated['specialization_name_ar'])
            ->where('specialization_type', $validated['specialization_type'])
            ->exists();
        if ($exists) {
            return $this->masterLiveError('هذا التخصص مسجل بالفعل بنفس النوع.', ['specialization_name_ar' => 'هذا التخصص مسجل بالفعل بنفس النوع.']);
        }

        $this->lookups->createSpecialization($validated, isQuickAdd: false);

        return $this->masterLiveSuccess('specializations', 'تمت إضافة التخصص العلمي بنجاح.');
    }

    public function updateSpecialization(Request $request, $id)
    {
        $spec = Specialization::findOrFail($id);
        $validated = $request->validate([
            'specialization_name_ar' => 'required|string|max:200',
            'specialization_type' => 'required|in:general,sub',
        ]);

        $exists = Specialization::where('specialization_name_ar', $validated['specialization_name_ar'])
            ->where('specialization_type', $validated['specialization_type'])
            ->where('specialization_id', '!=', $spec->specialization_id)
            ->exists();
        if ($exists) {
            return $this->masterLiveError('يوجد تخصص مسجل بنفس الاسم والنوع بالفعل.', ['specialization_name_ar' => 'يوجد تخصص مسجل بنفس الاسم والنوع بالفعل.']);
        }

        $old = ['specialization_name_ar' => $spec->specialization_name_ar];
        $spec->update([
            'specialization_name_ar' => $validated['specialization_name_ar'],
            'specialization_type' => $validated['specialization_type'],
        ]);

        return $this->finishLookupMutation('specializations', 'SPEC_UPDATE', 'specializations', $spec->specialization_id, $old, $validated, 'تم تحديث التخصص العلمي بنجاح.', clearRefCache: true);
    }

    public function destroySpecialization($id)
    {
        return $this->destroyLookupRecord(
            Specialization::class,
            $id,
            fn ($rec, $id) => Employee::where('exact_specialization_id', $id)->exists()
                || EmployeeQualification::where('specialization_id', $id)->exists(),
            'لا يمكن حذف هذا التخصص لارتباطه بملفات الكوادر ومؤهلاتهم.',
            'specialization_name_ar',
            'specializations',
            'SPEC_DELETE',
            'specializations',
            logUuidColumn: true,
            clearRefCache: true,
            successMessage: 'تم حذف التخصص العلمي بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 12. المستويات العلمية للمؤهلات (Qualification Levels)
    // ------------------------------------------------------------------

    public function storeQualificationLevel(Request $request)
    {
        $validated = $request->validate([
            'level_name_ar' => 'required|string|max:120|unique:qualification_levels,level_name_ar',
            'applicable_track' => 'required|in:academic,administrative,both',
            'level_order' => [
                'nullable',
                'integer',
                'min:1',
                'max:50',
                \Illuminate\Validation\Rule::unique('qualification_levels', 'level_order')->whereNotNull('level_order'),
            ],
            'prerequisite_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
        ], [
            'level_order.unique' => 'هذا الرقم الترتيبي مستخدم بالفعل لمستوى علمي آخر.',
        ]);

        if ($hierError = $this->validateQualificationLevelHierarchyInput($validated)) {
            return $this->masterLiveError($hierError['message'], [$hierError['field'] => $hierError['message']]);
        }

        $ql = $this->lookups->createQualificationLevel($validated, isQuickAdd: false);
        $ql->update([
            'applicable_track' => $validated['applicable_track'],
            'level_order' => isset($validated['level_order']) && $validated['level_order'] !== '' ? (int) $validated['level_order'] : null,
            'prerequisite_level_id' => ! empty($validated['prerequisite_level_id']) ? (int) $validated['prerequisite_level_id'] : null,
        ]);

        return $this->masterLiveSuccess('qualification_levels', 'تم إضافة المستوى العلمي بنجاح.');
    }

    public function updateQualificationLevel(Request $request, $id)
    {
        $ql = QualificationLevel::findOrFail($id);
        $validated = $request->validate([
            'level_name_ar' => 'required|string|max:120|unique:qualification_levels,level_name_ar,'.$ql->qualification_level_id.',qualification_level_id',
            'applicable_track' => 'required|in:academic,administrative,both',
            'level_order' => [
                'nullable',
                'integer',
                'min:1',
                'max:50',
                \Illuminate\Validation\Rule::unique('qualification_levels', 'level_order')
                    ->whereNotNull('level_order')
                    ->ignore($ql->qualification_level_id, 'qualification_level_id'),
            ],
            'prerequisite_level_id' => 'nullable|exists:qualification_levels,qualification_level_id|not_in:'.$ql->qualification_level_id,
        ], [
            'level_order.unique' => 'هذا الرقم الترتيبي مستخدم بالفعل لمستوى علمي آخر.',
        ]);

        if ($hierError = $this->validateQualificationLevelHierarchyInput($validated, (int) $ql->qualification_level_id)) {
            return $this->masterLiveError($hierError['message'], [$hierError['field'] => $hierError['message']]);
        }

        $newOrder = isset($validated['level_order']) && $validated['level_order'] !== '' ? (int) $validated['level_order'] : null;
        if ($ql->level_order !== null && $newOrder === null) {
            $childName = QualificationLevel::where('prerequisite_level_id', $ql->qualification_level_id)->value('level_name_ar');
            if ($childName !== null) {
                $msg = "لا يمكن إلغاء الترتيب لهذا المستوى لارتباط مستوى آخر به كمتطلب سابق ({$childName}).";

                return $this->masterLiveError($msg, ['level_order' => $msg]);
            }
        }

        $old = [
            'level_name_ar' => $ql->level_name_ar,
            'level_order' => $ql->level_order,
            'applicable_track' => $ql->applicable_track,
            'prerequisite_level_id' => $ql->prerequisite_level_id,
        ];
        $ql->update([
            'level_name_ar' => $validated['level_name_ar'],
            'applicable_track' => $validated['applicable_track'],
            'level_order' => $newOrder,
            'prerequisite_level_id' => array_key_exists('prerequisite_level_id', $validated)
                ? (! empty($validated['prerequisite_level_id']) ? (int) $validated['prerequisite_level_id'] : null)
                : $ql->prerequisite_level_id,
        ]);

        return $this->finishLookupMutation('qualification_levels', 'QUALLEVEL_UPDATE', 'qualification_levels', null, $old, $validated, 'تم تحديث المستوى العلمي بنجاح.', clearRefCache: true);
    }

    /**
     * @return array{field: string, message: string}|null
     */
    private function validateQualificationLevelHierarchyInput(array $validated, ?int $ignoreId = null): ?array
    {
        $order = isset($validated['level_order']) && $validated['level_order'] !== '' ? (int) $validated['level_order'] : null;
        $prereqId = ! empty($validated['prerequisite_level_id']) ? (int) $validated['prerequisite_level_id'] : null;

        if ($prereqId === null) {
            return null;
        }

        if ($order === null) {
            return [
                'field' => 'prerequisite_level_id',
                'message' => 'لا يمكن تحديد مؤهل متطلب سابق لمستوى غير متسلسل (بدون ترتيب).',
            ];
        }

        $prereq = QualificationLevel::find($prereqId);
        if (! $prereq || $prereq->level_order === null) {
            return [
                'field' => 'prerequisite_level_id',
                'message' => 'المؤهل المتطلب السابق يجب أن يكون ضمن المستويات ذات الترتيب التسلسلي.',
            ];
        }

        if ((int) $prereq->level_order >= $order) {
            return [
                'field' => 'prerequisite_level_id',
                'message' => "ترتيب المؤهل المتطلب ({$prereq->level_name_ar}: {$prereq->level_order}) يجب أن يكون أصغر من ترتيب المستوى الحالي ({$order}).",
            ];
        }

        if ($ignoreId !== null && in_array($ignoreId, $prereq->prerequisiteChainIds(), true)) {
            return [
                'field' => 'prerequisite_level_id',
                'message' => 'لا يمكن ربط هذا المتطلب لأنه يُنشئ حلقة دائرية في سلسلة المؤهلات.',
            ];
        }

        return null;
    }

    public function destroyQualificationLevel($id)
    {
        return $this->destroyLookupRecord(
            QualificationLevel::class,
            $id,
            fn ($rec, $id) => Employee::where('appointment_qual_level_id', $id)->exists()
                || EmployeeQualification::where('qualification_level_id', $id)->exists()
                || QualificationLevel::where('prerequisite_level_id', $id)->exists(),
            'لا يمكن حذف هذا المستوى العلمي لوجود كوادر أو مؤهلات أو مستويات أخرى تعتمد عليه كمتطلب سابق.',
            'level_name_ar',
            'qualification_levels',
            'QUALLEVEL_DELETE',
            'qualification_levels',
            logUuidColumn: false,
            clearRefCache: true,
            successMessage: 'تم حذف المستوى العلمي بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 12ب. التقديرات العلمية (Qualification Grades)
    // ------------------------------------------------------------------

    public function storeQualificationGrade(Request $request)
    {
        $validated = $request->validate([
            'grade_name_ar' => 'required|string|max:80|unique:qualification_grades,grade_name_ar',
        ]);

        $grade = QualificationGrade::create([
            'grade_name_ar' => trim($validated['grade_name_ar']),
        ]);

        return $this->finishLookupMutation(
            'qualification_grades',
            'QUALGRADE_CREATE',
            'qualification_grades',
            null,
            [],
            $grade->toArray(),
            'تم إضافة التقدير العلمي بنجاح.',
            clearRefCache: true
        );
    }

    public function updateQualificationGrade(Request $request, $id)
    {
        $grade = QualificationGrade::findOrFail($id);
        $validated = $request->validate([
            'grade_name_ar' => 'required|string|max:80|unique:qualification_grades,grade_name_ar,'.$grade->qualification_grade_id.',qualification_grade_id',
        ]);

        $old = ['grade_name_ar' => $grade->grade_name_ar];
        $grade->update([
            'grade_name_ar' => trim($validated['grade_name_ar']),
        ]);

        return $this->finishLookupMutation(
            'qualification_grades',
            'QUALGRADE_UPDATE',
            'qualification_grades',
            null,
            $old,
            $validated,
            'تم تحديث التقدير العلمي بنجاح.',
            clearRefCache: true
        );
    }

    public function destroyQualificationGrade($id)
    {
        return $this->destroyLookupRecord(
            QualificationGrade::class,
            $id,
            fn ($rec, $id) => EmployeeQualification::where('qualification_grade_id', $id)->exists(),
            'لا يمكن حذف هذا التقدير لوجود مؤهلات علمية مرتبطة به.',
            'grade_name_ar',
            'qualification_grades',
            'QUALGRADE_DELETE',
            'qualification_grades',
            logUuidColumn: false,
            clearRefCache: true,
            successMessage: 'تم حذف التقدير العلمي بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 13. الدول والجنسيات (Countries)
    // ------------------------------------------------------------------

    public function storeCountry(Request $request)
    {
        $validated = $request->validate([
            'country_name_ar' => 'required|string|max:120|unique:countries,country_name_ar',
        ]);

        $this->lookups->createCountry($validated);

        return $this->masterLiveSuccess('countries', 'تم إضافة الدولة بنجاح.');
    }

    public function updateCountry(Request $request, $id)
    {
        $country = Country::findOrFail($id);
        $validated = $request->validate([
            'country_name_ar' => 'required|string|max:120|unique:countries,country_name_ar,'.$country->country_id.',country_id',
        ]);

        $old = ['country_name_ar' => $country->country_name_ar];
        $country->update([
            'country_name_ar' => $validated['country_name_ar'],
        ]);

        return $this->finishLookupMutation('countries', 'COUNTRY_UPDATE', 'countries', null, $old, $validated, 'تم تحديث بيانات الدولة بنجاح.', clearRefCache: true);
    }

    public function destroyCountry($id)
    {
        return $this->destroyLookupRecord(
            Country::class,
            $id,
            fn ($rec, $id) => University::where('country_id', $id)->exists()
                || EmployeeQualification::whereHas('university', fn ($q) => $q->where('country_id', $id))->exists(),
            'لا يمكن حذف هذه الدولة لارتباطها بسجلات جامعات أو مؤهلات علمية.',
            'country_name_ar',
            'countries',
            'COUNTRY_DELETE',
            'countries',
            logUuidColumn: false,
            clearRefCache: true,
            successMessage: 'تم حذف الدولة بنجاح.'
        );
    }
}
