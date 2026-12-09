<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePayrollRecordRequest;
use App\Http\Requests\SaveQualificationRequest;
use App\Http\Requests\SaveRankHistoryRequest;
use App\Models\AcademicRankHistory;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\PayrollRecord;
use App\Models\University;
use App\Services\AuditLogService;
use App\Services\CareerProgressionService;
use App\Services\DocumentStorageService;
use App\Services\ReferenceLookupService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\DB;

class EmployeeCareerRecordController extends EmployeeOperationController
{
    public function __construct(
        protected readonly CareerProgressionService $careerProgression,
        protected readonly ReferenceLookupService $lookups
    ) {}

    /**
     * إضافة رتبة علمية جديدة في سجل التدرج الأكاديمي (يتدرج_برتبة N:M)
     */
    public function storeRankHistory(SaveRankHistoryRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);

        if (! $employee->isAcademic()) {
            return back()->withErrors([
                'academic_rank_id' => 'سجل التدرج العلمي يقتصر على الكادر الأكاديمي فقط. يرجى تفعيل التصنيف الأكاديمي أولاً.',
            ])->withInput();
        }

        $validated = $request->validated();
        $isCurrent = $request->has('is_current') ? $request->boolean('is_current') : true;

        $error = $this->careerProgression->validateAcademicRankAssignment($employee, $validated['academic_rank_id'], $validated['start_date'], $isCurrent);
        if ($error) {
            return back()->withErrors(['academic_rank_id' => $error])->withInput();
        }

        $rankPayload = [
            'academic_rank_id' => $validated['academic_rank_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'is_current' => $isCurrent,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'rank_data',
                'academic_rank_histories',
                null,
                $rankPayload,
                null,
                'طلب تسجيل ترقية / رتبة علمية جديدة في السجل الأكاديمي',
                'academic_affairs'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تسجيل الرتبة العلمية للاعتماد، ولن يُدرج في السجل إلا بعد موافقة مدير النظام.');
        }

        $history = DB::transaction(function () use ($employee, $validated, $rankPayload, $isCurrent) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            if ($isCurrent) {
                $this->closeCurrentAcademicRanks($employee->employee_id, (string) $validated['start_date']);
            }

            return AcademicRankHistory::create(array_merge([
                'employee_id' => $employee->employee_id,
            ], $rankPayload));
        });

        AuditLogService::log('RANK_HISTORY_CREATE', 'academic_rank_histories', $history->rank_history_id, null, $history->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تسجيل الترقية / الرتبة العلمية في السجل الأكاديمي بنجاح.');
    }

    /**
     * تعديل سجل رتبة علمية في يتدرج_برتبة
     */
    public function updateRankHistory(SaveRankHistoryRequest $request, string $id, string $rankHistoryId)
    {
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);

        $history = AcademicRankHistory::where('employee_id', $employee->employee_id)
            ->where('rank_history_id', $rankHistoryId)
            ->firstOrFail();

        $validated = $request->validated();
        $old = $history->toArray();
        $isCurrent = $request->boolean('is_current');

        $error = $this->careerProgression->validateAcademicRankAssignment(
            $employee,
            (string) $validated['academic_rank_id'],
            (string) $validated['start_date'],
            $isCurrent,
            (string) $history->rank_history_id
        );
        if ($error !== null) {
            return back()->withErrors(['academic_rank_id' => $error])->withInput();
        }

        $rankPayload = [
            'academic_rank_id' => $validated['academic_rank_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'is_current' => $isCurrent,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'rank_data',
                'academic_rank_histories',
                $history->rank_history_id,
                $rankPayload,
                array_intersect_key($old, $rankPayload),
                'طلب تعديل سجل الرتبة العلمية',
                'academic_affairs'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل الرتبة العلمية للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        DB::transaction(function () use ($employee, $history, $validated, $rankPayload, $isCurrent) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            if ($isCurrent) {
                AcademicRankHistory::where('employee_id', $employee->employee_id)
                    ->where('rank_history_id', '!=', $history->rank_history_id)
                    ->where('is_current', true)
                    ->whereNull('end_date')
                    ->update([
                        'is_current' => false,
                        'end_date' => $validated['start_date'],
                    ]);

                AcademicRankHistory::where('employee_id', $employee->employee_id)
                    ->where('rank_history_id', '!=', $history->rank_history_id)
                    ->where('is_current', true)
                    ->update(['is_current' => false]);
            }

            $history->update($rankPayload);
        });

        AuditLogService::log('RANK_HISTORY_UPDATE', 'academic_rank_histories', $history->rank_history_id, $old, $history->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث سجل الرتبة العلمية بنجاح.');
    }

    /**
     * حذف سجل رتبة علمية من يتدرج_برتبة مع إعادة اعتماد أحدث رتبة متبقية
     */
    public function deleteRankHistory(string $id, string $rankHistoryId)
    {
        $this->requireSystemOwnerForDelete();
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);

        $history = AcademicRankHistory::where('employee_id', $employee->employee_id)
            ->where('rank_history_id', $rankHistoryId)
            ->firstOrFail();

        return $this->deleteChildRecordWithFallback(
            $employee,
            $history,
            'RANK_HISTORY_DELETE',
            'academic_rank_histories',
            $rankHistoryId,
            'تم حذف سجل الرتبة العلمية بنجاح.',
            flagColumn: 'is_current',
            fallbackQuery: fn () => AcademicRankHistory::where('employee_id', $employee->employee_id)->orderByDesc('start_date'),
            fallbackUpdate: ['is_current' => true, 'end_date' => null]
        );
    }

    /**
     * إضافة كشف راتب جديد (كيان كشف راتب الضعيف التابع للكادر)
     */
    public function storePayrollRecord(SavePayrollRecordRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();
        $payrollError = $this->careerProgression->validatePayrollRules(
            $employee,
            $validated['payroll_status_id'] ?? null,
            $validated['job_grade_id'] ?? null
        );
        if ($payrollError !== null) {
            return back()->withErrors(['payroll_status_id' => $payrollError])->withInput();
        }
        $payrollPayload = [
            'payroll_month' => trim($validated['payroll_month']),
            'payroll_status_id' => $validated['payroll_status_id'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? null,
            'job_grade_id' => $validated['job_grade_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'payroll_data',
                'payroll_records',
                null,
                $payrollPayload,
                null,
                'طلب تسجيل كشف راتب جديد لشهر: '.$payrollPayload['payroll_month']
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب إضافة كشف الراتب للاعتماد، ولن يُدرج في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        $payroll = PayrollRecord::create(array_merge([
            'employee_id' => $employee->employee_id,
        ], $payrollPayload));

        AuditLogService::log('PAYROLL_CREATE', 'payroll_records', $payroll->payroll_id, null, $payroll->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تسجيل كشف الراتب بنجاح.');
    }

    /**
     * تحديث كشف راتب قائم
     */
    public function updatePayrollRecord(SavePayrollRecordRequest $request, string $id, string $payrollId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);

        $payroll = PayrollRecord::where('employee_id', $employee->employee_id)
            ->where('payroll_id', $payrollId)
            ->firstOrFail();

        $validated = $request->validated();
        $payrollError = $this->careerProgression->validatePayrollRules(
            $employee,
            $validated['payroll_status_id'] ?? null,
            $validated['job_grade_id'] ?? null
        );
        if ($payrollError !== null) {
            return back()->withErrors(['payroll_status_id' => $payrollError])->withInput();
        }
        $old = $payroll->toArray();
        $payrollPayload = [
            'payroll_month' => trim($validated['payroll_month']),
            'payroll_status_id' => $validated['payroll_status_id'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? null,
            'job_grade_id' => $validated['job_grade_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'payroll_data',
                'payroll_records',
                $payroll->payroll_id,
                $payrollPayload,
                array_intersect_key($old, $payrollPayload),
                'طلب تعديل بيانات كشف الراتب لشهر: '.$payrollPayload['payroll_month']
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل كشف الراتب للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        $payroll->update($payrollPayload);

        AuditLogService::log('PAYROLL_UPDATE', 'payroll_records', $payroll->payroll_id, $old, $payroll->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث كشف الراتب بنجاح.');
    }

    /**
     * حذف كشف راتب
     */
    public function deletePayrollRecord(string $id, string $payrollId)
    {
        $this->requireSystemOwnerForDelete();
        $employee = $this->findVisibleEmployeeOrFail($id);

        $payroll = PayrollRecord::where('employee_id', $employee->employee_id)
            ->where('payroll_id', $payrollId)
            ->firstOrFail();

        return $this->deleteChildRecordWithFallback(
            $employee,
            $payroll,
            'PAYROLL_DELETE',
            'payroll_records',
            $payrollId,
            'تم حذف كشف الراتب بنجاح.'
        );
    }

    /**
     * إضافة مؤهل علمي للكادر (تثبت_مؤهلاً)
     */
    public function storeQualification(SaveQualificationRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        if (! empty($validated['dispatch_decision_id']) && ! DocumentStorageService::decisionBelongsToEmployee((string) $validated['dispatch_decision_id'], (string) $employee->employee_id)) {
            return back()->withErrors(['dispatch_decision_id' => 'قرار الابتعاث المحدد لا يخص هذا الكادر.'])->withInput();
        }

        if ($univError = $this->authorizeUniversityCreationIfMissing($validated)) {
            return back()->withErrors(['university_name' => $univError])->withInput();
        }

        $univId = $this->resolveUniversityId($validated);
        $isHighest = ! empty($validated['is_highest']) || ! empty($validated['is_highest_qualification']);

        $qualError = $this->careerProgression->validateQualificationRules(
            $employee,
            (int) $validated['qualification_level_id'],
            (string) $validated['degree_title'],
            $isHighest,
            null,
            $validated['graduation_date'] ?? null,
            $validated['award_date'] ?? null
        );
        if ($qualError !== null) {
            return back()->withErrors(['qualification_level_id' => $qualError])->withInput();
        }

        $qualPayload = $this->buildQualificationPayload($validated, $univId, $isHighest, 'pending');

        if ($this->shouldQueueWorkflow()) {
            $user = $this->currentUser();
            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'qualification',
                $qualPayload,
                'employee_qualifications',
                null,
                null,
                'طلب إضافة مؤهل علمي جديد: '.$validated['degree_title'],
                'modification',
                null,
                $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب إضافة المؤهل العلمي للاعتماد التسلسلي، ولن يُدرج في السجل إلا بعد موافقة مدير النظام.');
        }

        $qualification = DB::transaction(function () use ($employee, $qualPayload, $validated, $isHighest) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            if ($isHighest) {
                EmployeeQualification::where('employee_id', $employee->employee_id)
                    ->update(['is_highest_qualification' => false]);
            }

            return EmployeeQualification::create(array_merge($qualPayload, [
                'employee_id' => $employee->employee_id,
                'verification_status' => $validated['verification_status'] ?? 'verified',
            ]));
        });

        AuditLogService::log('QUALIFICATION_CREATE', 'employee_qualifications', $qualification->qualification_id, null, $qualification->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إضافة المؤهل العلمي بنجاح.');
    }

    /**
     * تحديث مؤهل علمي قائم
     */
    public function updateQualification(SaveQualificationRequest $request, string $employeeId, string $qualId)
    {
        $employee = $this->findVisibleEmployeeOrFail($employeeId);
        $validated = $request->validated();

        $qualification = EmployeeQualification::where('employee_id', $employee->employee_id)
            ->where('qualification_id', $qualId)
            ->firstOrFail();

        if (! empty($validated['dispatch_decision_id']) && ! DocumentStorageService::decisionBelongsToEmployee((string) $validated['dispatch_decision_id'], (string) $employee->employee_id)) {
            return back()->withErrors(['dispatch_decision_id' => 'قرار الابتعاث المحدد لا يخص هذا الكادر.'])->withInput();
        }

        if ($univError = $this->authorizeUniversityCreationIfMissing($validated)) {
            return back()->withErrors(['university_name' => $univError])->withInput();
        }

        $univId = $this->resolveUniversityId($validated);
        $old = $qualification->toArray();
        $isHighest = ! empty($validated['is_highest']) || ! empty($validated['is_highest_qualification']);

        $qualError = $this->careerProgression->validateQualificationRules(
            $employee,
            (int) $validated['qualification_level_id'],
            (string) $validated['degree_title'],
            $isHighest,
            (string) $qualification->qualification_id,
            $validated['graduation_date'] ?? null,
            $validated['award_date'] ?? null
        );
        if ($qualError !== null) {
            return back()->withErrors(['qualification_level_id' => $qualError])->withInput();
        }

        $qualPayload = $this->buildQualificationPayload($validated, $univId, $isHighest, (string) $qualification->verification_status);

        if ($this->shouldQueueWorkflow()) {
            $user = $this->currentUser();
            $oldPayload = array_intersect_key($old, $qualPayload);
            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'qualification',
                $qualPayload,
                'employee_qualifications',
                $qualification->qualification_id,
                $oldPayload,
                'طلب تعديل بيانات المؤهل العلمي: '.$validated['degree_title'],
                'modification',
                null,
                $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل المؤهل العلمي للاعتماد التسلسلي، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        DB::transaction(function () use ($employee, $qualification, $qualPayload, $isHighest) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            if ($isHighest) {
                EmployeeQualification::where('employee_id', $employee->employee_id)
                    ->where('qualification_id', '!=', $qualification->qualification_id)
                    ->update(['is_highest_qualification' => false]);
            }

            $qualification->update($qualPayload);
        });

        AuditLogService::log('QUALIFICATION_UPDATE', 'employee_qualifications', $qualification->qualification_id, $old, $qualification->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث بيانات المؤهل العلمي بنجاح.');
    }

    /**
     * حذف مؤهل علمي
     */
    public function deleteQualification(string $employeeId, string $qualId)
    {
        $this->requireSystemOwnerForDelete();
        $employee = $this->findVisibleEmployeeOrFail($employeeId);

        $qualification = EmployeeQualification::where('employee_id', $employee->employee_id)
            ->where('qualification_id', $qualId)
            ->firstOrFail();

        $old = $qualification->toArray();
        $wasHighest = (bool) $qualification->is_highest_qualification;

        DB::transaction(function () use ($qualification, $wasHighest, $employee) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            $qualification->delete();

            if ($wasHighest) {
                $this->careerProgression->syncHighestQualificationOnDelete($employee);
            }
        });

        AuditLogService::log('QUALIFICATION_DELETE', 'employee_qualifications', $qualId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف المؤهل العلمي بنجاح.');
    }

    private function authorizeUniversityCreationIfMissing(array $validated): ?string
    {
        if (! empty($validated['university_id']) || empty($validated['university_name']) || trim((string) $validated['university_name']) === '') {
            return null;
        }

        $exists = University::where('university_name_ar', trim((string) $validated['university_name']))
            ->when(! empty($validated['country_id']), fn ($q) => $q->where('country_id', $validated['country_id']))
            ->exists();

        if ($exists) {
            return null;
        }

        $user = $this->currentUser();
        if (! $user || (! $user->isSuperAdmin() && ! $user->hasPermission('master_data.create'))) {
            return 'لا تملك صلاحية إضافة جامعة جديدة في البيانات المرجعية (يتطلب صلاحية: master_data.create)؛ يرجى اختيار جامعة مسجلة.';
        }

        return null;
    }

    private function resolveUniversityId(array $validated): ?string
    {
        [$univId] = $this->lookups->resolveUniversity(
            $validated['university_id'] ?? null,
            $validated['university_name'] ?? null,
            $validated['country_id'] ?? null
        );

        return $univId;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQualificationPayload(
        array $validated,
        ?string $univId,
        bool $isHighest,
        string $defaultVerificationStatus
    ): array {
        return [
            'qualification_level_id' => (int) $validated['qualification_level_id'],
            'specialization_id' => $validated['specialization_id'] ?? null,
            'university_id' => $univId,
            'country_id' => $validated['country_id'] ?? null,
            'degree_title' => $validated['degree_title'],
            'grade_or_gpa' => $validated['grade_or_gpa'] ?? null,
            'study_mode' => $validated['study_mode'] ?? null,
            'dispatch_decision_id' => $validated['dispatch_decision_id'] ?? null,
            'graduation_date' => $validated['graduation_date'] ?? null,
            'award_date' => $validated['award_date'] ?? null,
            'is_highest_qualification' => $isHighest,
            'verification_status' => (! $this->shouldQueueWorkflow() && isset($validated['verification_status']))
                ? $validated['verification_status']
                : $defaultVerificationStatus,
        ];
    }
}
