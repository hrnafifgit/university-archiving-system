<?php

namespace App\Http\Controllers;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AdministrativeGradeHistory;
use App\Models\AppointingAuthority;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\PayrollRecord;
use App\Models\PayrollStatus;
use Illuminate\Http\Request;

class PersonnelReferenceController extends MasterDataMutationController
{
    public function storeRank(Request $request)
    {
        $this->lookups->normalizeCode($request, 'rank_code');
        $validated = $request->validate([
            'rank_code' => 'nullable|string|max:50|unique:academic_ranks,rank_code',
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar',
            'rank_name_en' => 'nullable|string|max:120',
            'rank_order' => 'required|integer|min:1|max:50|unique:academic_ranks,rank_order',
            'min_qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'is_entry_rank' => 'nullable|boolean',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return redirect()->back()->withErrors(['rank_name_ar' => $error])->withInput();
        }

        $rank = $this->lookups->createRank($validated, isQuickAdd: false);
        $rank->update([
            'min_qualification_level_id' => $validated['min_qualification_level_id'] ?? null,
            'is_entry_rank' => $request->boolean('is_entry_rank'),
        ]);

        return redirect()->route('master_data.index', ['tab' => 'ranks'])->with('success', 'تم إضافة الرتبة الأكاديمية بنجاح.');
    }

    public function updateRank(Request $request, $id)
    {
        $rank = AcademicRank::findOrFail($id);
        $this->lookups->normalizeCode($request, 'rank_code');
        $validated = $request->validate([
            'rank_code' => 'nullable|string|max:50|unique:academic_ranks,rank_code,'.$rank->academic_rank_id.',academic_rank_id',
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar,'.$rank->academic_rank_id.',academic_rank_id',
            'rank_name_en' => 'nullable|string|max:120',
            'rank_order' => 'required|integer|min:1|max:50|unique:academic_ranks,rank_order,'.$rank->academic_rank_id.',academic_rank_id',
            'min_qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'is_entry_rank' => 'nullable|boolean',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return redirect()->back()->withErrors(['rank_name_ar' => $error])->withInput();
        }

        $old = ['rank_name_ar' => $rank->rank_name_ar];
        $rank->update([
            'rank_code' => isset($validated['rank_code']) ? strtoupper($validated['rank_code']) : $rank->rank_code,
            'rank_name_ar' => $validated['rank_name_ar'],
            'rank_name_en' => $validated['rank_name_en'] ?? $rank->rank_name_en,
            'rank_order' => $validated['rank_order'],
            'min_qualification_level_id' => $validated['min_qualification_level_id'] ?? $rank->min_qualification_level_id,
            'is_entry_rank' => $request->has('is_entry_rank') ? $request->boolean('is_entry_rank') : $rank->is_entry_rank,
        ]);

        return $this->finishLookupMutation('ranks', 'RANK_UPDATE', 'academic_ranks', $rank->academic_rank_id, $old, $validated, 'تم تعديل الرتبة الأكاديمية بنجاح.');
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
            'grade_name_en' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
        ]);

        $this->lookups->createGrade($validated, isQuickAdd: false);

        return redirect()->route('master_data.index', ['tab' => 'grades'])->with('success', 'تمت إضافة الدرجة الوظيفية بنجاح.');
    }

    public function updateGrade(Request $request, $id)
    {
        $grade = JobGrade::findOrFail($id);
        $this->lookups->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_code' => 'nullable|string|max:50|unique:job_grades,grade_code,'.$grade->job_grade_id.',job_grade_id',
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar,'.$grade->job_grade_id.',job_grade_id',
            'grade_name_en' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
        ]);

        $old = ['grade_name_ar' => $grade->grade_name_ar];
        $grade->update([
            'grade_code' => isset($validated['grade_code']) ? strtoupper($validated['grade_code']) : $grade->grade_code,
            'grade_name_ar' => $validated['grade_name_ar'],
            'grade_name_en' => $validated['grade_name_en'] ?? $grade->grade_name_en,
            'description' => $validated['description'] ?? null,
        ]);

        return $this->finishLookupMutation('grades', 'GRADE_UPDATE', 'job_grades', $grade->job_grade_id, $old, $validated, 'تم تعديل الدرجة الوظيفية بنجاح.');
    }

    public function destroyGrade($id)
    {
        return $this->destroyLookupRecord(
            JobGrade::class,
            $id,
            fn ($rec, $id) => AdministrativeGradeHistory::where('job_grade_id', $id)->exists()
                || PayrollRecord::where('job_grade_id', $id)->exists(),
            'لا يمكن حذف هذه الدرجة لارتباطها بسجلات وظيفية أو كشوف راتب.',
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
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'nullable|string|max:40|unique:employment_statuses,status_code',
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar',
            'status_name_en' => 'nullable|string|max:120',
            'is_active_status' => 'required|boolean',
            'allows_active_payroll' => 'nullable|boolean',
        ]);

        $status = $this->lookups->createStatus($validated, isQuickAdd: false, isActiveStatus: (bool) $validated['is_active_status']);
        $status->update([
            'allows_active_payroll' => $request->has('allows_active_payroll')
                ? $request->boolean('allows_active_payroll')
                : (bool) $validated['is_active_status'],
        ]);

        return redirect()->route('master_data.index', ['tab' => 'statuses'])->with('success', 'تم إضافة الحالة الوظيفية بنجاح.');
    }

    public function updateStatus(Request $request, $id)
    {
        $status = EmploymentStatus::findOrFail($id);
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'nullable|string|max:40|unique:employment_statuses,status_code,'.$status->employment_status_id.',employment_status_id',
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar,'.$status->employment_status_id.',employment_status_id',
            'status_name_en' => 'nullable|string|max:120',
            'is_active_status' => 'required|boolean',
            'allows_active_payroll' => 'nullable|boolean',
        ]);

        $old = ['status_name_ar' => $status->status_name_ar];
        $status->update([
            'status_code' => isset($validated['status_code']) ? strtoupper($validated['status_code']) : $status->status_code,
            'status_name_ar' => $validated['status_name_ar'],
            'status_name_en' => $validated['status_name_en'] ?? $status->status_name_en,
            'is_active_status' => (bool) $validated['is_active_status'],
            'allows_active_payroll' => $request->has('allows_active_payroll')
                ? $request->boolean('allows_active_payroll')
                : $status->allows_active_payroll,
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
        $this->lookups->normalizeCode($request, 'position_code');
        $validated = $request->validate([
            'position_code' => 'nullable|string|max:40|unique:job_positions,position_code',
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar',
            'position_name_en' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createJobPosition($validated, isQuickAdd: false, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'job_positions'])->with('success', 'تم إضافة الموقف الوظيفي بنجاح.');
    }

    public function updateJobPosition(Request $request, $id)
    {
        $pos = JobPosition::findOrFail($id);
        $this->lookups->normalizeCode($request, 'position_code');
        $validated = $request->validate([
            'position_code' => 'nullable|string|max:40|unique:job_positions,position_code,'.$pos->job_position_id.',job_position_id',
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar,'.$pos->job_position_id.',job_position_id',
            'position_name_en' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['position_name_ar' => $pos->position_name_ar];
        $pos->update([
            'position_code' => isset($validated['position_code']) ? strtoupper($validated['position_code']) : $pos->position_code,
            'position_name_ar' => $validated['position_name_ar'],
            'position_name_en' => $validated['position_name_en'] ?? $pos->position_name_en,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $pos->is_active,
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
    // 6. حالات كشف الراتب (Payroll Statuses)
    // ------------------------------------------------------------------

    public function storePayrollStatus(Request $request)
    {
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'nullable|string|max:40|unique:payroll_statuses,status_code',
            'status_name_ar' => 'required|string|max:120|unique:payroll_statuses,status_name_ar',
            'scope' => 'required|in:all,academic,administrative',
            'is_active' => 'nullable|boolean',
            'is_active_disbursement' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $ps = $this->lookups->createPayrollStatus($validated, isQuickAdd: false, isActive: $isActive);
        $ps->update(['is_active_disbursement' => $request->boolean('is_active_disbursement')]);

        return redirect()->route('master_data.index', ['tab' => 'payroll_statuses'])->with('success', 'تم إضافة حالة كشف الراتب بنجاح.');
    }

    public function updatePayrollStatus(Request $request, $id)
    {
        $ps = PayrollStatus::findOrFail($id);
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'nullable|string|max:40|unique:payroll_statuses,status_code,'.$ps->payroll_status_id.',payroll_status_id',
            'status_name_ar' => 'required|string|max:120|unique:payroll_statuses,status_name_ar,'.$ps->payroll_status_id.',payroll_status_id',
            'scope' => 'required|in:all,academic,administrative',
            'is_active' => 'nullable|boolean',
            'is_active_disbursement' => 'nullable|boolean',
        ]);

        $old = ['status_name_ar' => $ps->status_name_ar];
        $ps->update([
            'status_code' => isset($validated['status_code']) ? strtoupper($validated['status_code']) : $ps->status_code,
            'status_name_ar' => $validated['status_name_ar'],
            'scope' => $validated['scope'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $ps->is_active,
            'is_active_disbursement' => $request->has('is_active_disbursement')
                ? $request->boolean('is_active_disbursement')
                : $ps->is_active_disbursement,
        ]);

        return $this->finishLookupMutation('payroll_statuses', 'PAYROLL_STATUS_UPDATE', 'payroll_statuses', null, $old, $validated, 'تم تعديل حالة كشف الراتب بنجاح.');
    }

    public function destroyPayrollStatus($id)
    {
        return $this->destroyLookupRecord(
            PayrollStatus::class,
            $id,
            fn ($rec, $id) => PayrollRecord::where('payroll_status_id', $id)->exists(),
            'لا يمكن حذف هذه الحالة لارتباطها بسجلات كشوف الراتب.',
            'status_name_ar',
            'payroll_statuses',
            'PAYROLL_STATUS_DELETE',
            'payroll_statuses',
            logUuidColumn: false,
            clearRefCache: false,
            successMessage: 'تم حذف حالة كشف الراتب بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 7. أنواع الوثائق (Document Types)
    // ------------------------------------------------------------------

    public function storeJobTitle(Request $request)
    {
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar',
            'title_name_en' => 'nullable|string|max:180',
            'is_active' => 'nullable|boolean',
            'is_unique_per_unit' => 'nullable|boolean',
            'allowed_unit_type_ids' => 'nullable|array',
            'allowed_unit_type_ids.*' => 'integer|exists:unit_types,unit_type_id',
        ]);

        $allowedIds = ! empty($validated['allowed_unit_type_ids'])
            ? array_values(array_map('intval', $validated['allowed_unit_type_ids']))
            : null;

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $jt = $this->lookups->createJobTitle($validated, isQuickAdd: false, isActive: $isActive);
        $jt->update([
            'is_unique_per_unit' => $request->boolean('is_unique_per_unit'),
            'allowed_unit_type_ids' => $allowedIds,
        ]);

        return redirect()->route('master_data.index', ['tab' => 'job_titles'])->with('success', 'تم إضافة المسمى الوظيفي بنجاح.');
    }

    public function updateJobTitle(Request $request, $id)
    {
        $jt = JobTitle::findOrFail($id);
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar,'.$jt->job_title_id.',job_title_id',
            'title_name_en' => 'nullable|string|max:180',
            'is_active' => 'nullable|boolean',
            'is_unique_per_unit' => 'nullable|boolean',
            'allowed_unit_type_ids' => 'nullable|array',
            'allowed_unit_type_ids.*' => 'integer|exists:unit_types,unit_type_id',
        ]);

        $old = ['title_name_ar' => $jt->title_name_ar];
        $jt->update([
            'title_name_ar' => $validated['title_name_ar'],
            'title_name_en' => $validated['title_name_en'] ?? $jt->title_name_en,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $jt->is_active,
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
            fn ($rec, $id) => EmploymentRecord::where('job_title_id', $id)->exists()
                || PayrollRecord::where('job_title_id', $id)->exists(),
            'لا يمكن حذف هذا المسمى الوظيفي لارتباطه بسجلات وظيفية أو كشوف راتب.',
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
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createAppointingAuthority($validated, isQuickAdd: false, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'appointing_authorities'])
            ->with('success', 'تم إضافة جهة التعيين بنجاح.');
    }

    public function updateAppointingAuthority(Request $request, $id)
    {
        $authority = AppointingAuthority::findOrFail($id);
        $validated = $request->validate([
            'name_ar' => 'required|string|max:220|unique:appointing_authorities,name_ar,'.$authority->appointing_authority_id.',appointing_authority_id',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['name_ar' => $authority->name_ar, 'is_active' => $authority->is_active];
        $authority->update([
            'name_ar' => trim($validated['name_ar']),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $authority->is_active,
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
}
