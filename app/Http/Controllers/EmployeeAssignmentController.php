<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveUnitAssignmentRequest;
use App\Http\Requests\StoreEmploymentRecordRequest;
use App\Http\Requests\UpdateEmploymentRecordRequest;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Services\AuditLogService;
use App\Services\CareerProgressionService;
use App\Services\DocumentStorageService;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\DB;

class EmployeeAssignmentController extends EmployeeOperationController
{
    public function __construct(
        protected readonly CareerProgressionService $careerProgression
    ) {}

    /**
     * إضافة تكليف أو انتقال إلى وحدة تنظيمية جديدة (علاقة يعمل_في N:M)
     */
    public function storeUnitAssignment(SaveUnitAssignmentRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();
        $validated = $request->validated();

        if ($user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return $this->respondEmployeeValidationError($request, [
                'organizational_unit_id' => 'لا تملك صلاحية نقل أو تكليف كوادر إلى هذه الوحدة التنظيمية.',
            ]);
        }

        $isPrimary = $request->has('is_primary_unit') ? $request->boolean('is_primary_unit') : true;

        if ($isPrimary) {
            $currentPrimary = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                ->where('is_primary_unit', true)
                ->whereNull('end_date')
                ->first();
            if ($currentPrimary && $currentPrimary->start_date && (string) $validated['start_date'] < $currentPrimary->start_date->toDateString()) {
                return $this->respondEmployeeValidationError($request, [
                    'start_date' => 'تاريخ مباشرة الوحدة الجديدة لا يمكن أن يسبق تاريخ بداية التكليف الأساسي الحالي ('.$currentPrimary->start_date->toDateString().').',
                ]);
            }

            $activeTitleId = EmploymentRecord::where('employee_id', $employee->employee_id)
                ->where('is_primary', true)
                ->whereNull('end_date')
                ->value('job_title_id');
            $unitTitleError = $this->careerProgression->validateLeadershipTitleAssignment(
                $employee,
                $activeTitleId ? (string) $activeTitleId : null,
                (string) $validated['organizational_unit_id'],
                true,
                $validated['end_date'] ?? null
            );
            if ($unitTitleError !== null) {
                return $this->respondEmployeeValidationError($request, ['organizational_unit_id' => $unitTitleError]);
            }
        }

        $unitPayload = [
            'organizational_unit_id' => $validated['organizational_unit_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'is_primary_unit' => $isPrimary,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'unit_data',
                'employee_organizational_units',
                null,
                $unitPayload,
                null,
                'طلب تسجيل حركة تنظيمية أو تكليف لوحدة جديدة'
            );

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب الحركة التنظيمية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $assignment = DB::transaction(function () use ($employee, $validated, $unitPayload, $isPrimary) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            if ($isPrimary) {
                EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->where('is_primary_unit', true)
                    ->whereNull('end_date')
                    ->update([
                        'is_primary_unit' => false,
                        'end_date' => $validated['start_date'],
                    ]);
            }

            return EmployeeUnitAssignment::create(array_merge([
                'employee_id' => $employee->employee_id,
            ], $unitPayload));
        });

        AuditLogService::log('UNIT_ASSIGNMENT_CREATE', 'employee_organizational_units', $assignment->unit_assignment_id, null, $assignment->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation(
            $request,
            $employee,
            'تم تسجيل الحركة التنظيمية وتحديث الوحدة بنجاح.',
            true,
            'unit_updated',
            (string) $validated['organizational_unit_id']
        );
    }

    /**
     * تعديل حركة وحدة تنظيمية قائمة في علاقة يعمل_في
     */
    public function updateUnitAssignment(SaveUnitAssignmentRequest $request, string $id, string $assignmentId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();

        $assignment = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
            ->where('unit_assignment_id', $assignmentId)
            ->firstOrFail();

        $validated = $request->validated();

        if ($user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            abort(403, 'لا تملك صلاحية تعيين وحدة تنظيمية خارج نطاقك.');
        }

        $old = $assignment->toArray();
        $isPrimary = $request->boolean('is_primary_unit');
        $activeTitleId = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('is_primary', true)
            ->whereNull('end_date')
            ->value('job_title_id');
        $unitTitleError = $this->careerProgression->validateLeadershipTitleAssignment(
            $employee,
            $activeTitleId ? (string) $activeTitleId : null,
            (string) $validated['organizational_unit_id'],
            $isPrimary,
            $validated['end_date'] ?? null
        );
        if ($unitTitleError !== null) {
            return $this->respondEmployeeValidationError($request, ['organizational_unit_id' => $unitTitleError]);
        }
        $unitPayload = [
            'organizational_unit_id' => $validated['organizational_unit_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'is_primary_unit' => $isPrimary,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'unit_data',
                'employee_organizational_units',
                $assignment->unit_assignment_id,
                $unitPayload,
                array_intersect_key($old, $unitPayload),
                'طلب تعديل سجل الوحدة التنظيمية'
            );

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب تعديل سجل الوحدة التنظيمية للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.',
                false
            );
        }

        DB::transaction(function () use ($employee, $assignment, $validated, $unitPayload, $isPrimary) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            if ($isPrimary && empty($validated['end_date'])) {
                EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->where('unit_assignment_id', '!=', $assignment->unit_assignment_id)
                    ->where('is_primary_unit', true)
                    ->whereNull('end_date')
                    ->update([
                        'is_primary_unit' => false,
                        'end_date' => $validated['start_date'],
                    ]);

                EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->where('unit_assignment_id', '!=', $assignment->unit_assignment_id)
                    ->where('is_primary_unit', true)
                    ->update(['is_primary_unit' => false]);
            }

            $assignment->update($unitPayload);
        });

        AuditLogService::log('UNIT_ASSIGNMENT_UPDATE', 'employee_organizational_units', $assignment->unit_assignment_id, $old, $assignment->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation(
            $request,
            $employee,
            'تم تحديث سجل الوحدة التنظيمية بنجاح.',
            true,
            'unit_updated',
            (string) $validated['organizational_unit_id']
        );
    }

    /**
     * تسجيل حركة وسجل وظيفي جديد (الحالة والموقف والمسمى والدرجة)
     */
    public function storeAssignment(StoreEmploymentRecordRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        if ($employee->isHourly()) {
            return $this->respondEmployeeValidationError($request, [
                'employment_status_id' => 'المتعاقد بالساعات لا يملك سجلاً وظيفياً؛ تُدار عقوده من قسم العقود.',
            ]);
        }
        $user = $this->currentUser();
        $validated = $request->validated();

        if (! empty($validated['organizational_unit_id']) && $user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return $this->respondEmployeeValidationError($request, [
                'organizational_unit_id' => 'لا تملك صلاحية تعيين الكادر لوحدة خارج نطاق صلاحياتك.',
            ]);
        }

        $currentPrimaryRecord = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('is_primary', true)
            ->whereNull('end_date')
            ->first();
        if ($currentPrimaryRecord && $currentPrimaryRecord->start_date && (string) $validated['start_date'] < $currentPrimaryRecord->start_date->toDateString()) {
            return $this->respondEmployeeValidationError($request, [
                'start_date' => 'تاريخ بداية السجل الوظيفي الجديد لا يمكن أن يسبق تاريخ بداية السجل الحالي ('.$currentPrimaryRecord->start_date->toDateString().').',
            ]);
        }

        $leadershipError = $this->careerProgression->validateLeadershipTitleAssignment(
            $employee,
            $validated['job_title_id'] ?? null,
            $validated['organizational_unit_id'] ?? null,
            true,
            null
        );
        if ($leadershipError !== null) {
            return $this->respondEmployeeValidationError($request, ['job_title_id' => $leadershipError]);
        }

        $assignmentPayload = [
            'employment_status_id' => $validated['employment_status_id'],
            'job_position_id' => $validated['job_position_id'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? null,
            'start_date' => $validated['start_date'],
            'is_primary' => true,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'employment_data',
                'employment_records',
                null,
                $assignmentPayload,
                null,
                'طلب تسجيل حركة وسجل وظيفي جديد'
            );

            if (! empty($validated['organizational_unit_id'])) {
                $this->queueWorkflowMutation(
                    $employee,
                    'unit_data',
                    'employee_organizational_units',
                    null,
                    [
                        'organizational_unit_id' => $validated['organizational_unit_id'],
                        'start_date' => $validated['start_date'],
                        'is_primary_unit' => true,
                    ],
                    null,
                    'طلب تحديث الوحدة التنظيمية المرافق للسجل الوظيفي'
                );
            }

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب الحركة الوظيفية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $record = DB::transaction(function () use ($request, $employee, $validated, $assignmentPayload) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            EmploymentRecord::where('employee_id', $employee->employee_id)
                ->where('is_primary', true)
                ->whereNull('end_date')
                ->update([
                    'is_primary' => false,
                    'end_date' => $validated['start_date'],
                ]);

            $record = EmploymentRecord::create(array_merge([
                'employee_id' => $employee->employee_id,
            ], $assignmentPayload));

            if (! empty($validated['organizational_unit_id'])) {
                EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->where('is_primary_unit', true)
                    ->whereNull('end_date')
                    ->update([
                        'is_primary_unit' => false,
                        'end_date' => $validated['start_date'],
                    ]);

                EmployeeUnitAssignment::create([
                    'employee_id' => $employee->employee_id,
                    'organizational_unit_id' => $validated['organizational_unit_id'],
                    'start_date' => $validated['start_date'],
                    'is_primary_unit' => true,
                ]);
            }

            if (! empty($validated['decision_number'])) {
                $decision = EmployeeDecision::createForAssignment($employee, $validated['decision_number'], [
                    'decision_type_id' => $validated['decision_type_id'] ?? null,
                    'issue_date' => $validated['issue_date'] ?? $validated['start_date'],
                    'effective_start_date' => $validated['start_date'],
                    'notes' => $validated['notes'] ?? null,
                ]);

                if ($request->hasFile('decision_file')) {
                    $decDocTypeId = DocumentType::where('type_code', 'DECISION')->value('document_type_id')
                        ?? DocumentType::value('document_type_id');
                    DocumentStorageService::storeEmployeeDocument($employee, $request->file('decision_file'), [
                        'document_type_id' => $decDocTypeId,
                        'decision_id' => $decision->decision_id,
                        'document_title' => 'وثيقة قرار التعيين / التكليف رقم '.$decision->decision_number,
                        'auto_link_number' => $decision->decision_number,
                        'document_date' => $validated['issue_date'] ?? $validated['start_date'],
                        'is_confidential' => false,
                    ]);
                } elseif (! empty($validated['existing_document_id'])) {
                    Document::where('document_id', $validated['existing_document_id'])
                        ->where('employee_id', $employee->employee_id)
                        ->whereNull('qualification_id')
                        ->whereNull('contract_id')
                        ->whereNull('decision_id')
                        ->update(['decision_id' => $decision->decision_id]);
                }
            }

            $employee->syncDerivedActiveFlag();

            return $record;
        });

        AuditLogService::log('EMPLOYMENT_ASSIGNMENT_CREATE', 'employment_records', $record->employment_record_id, null, $record->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation(
            $request,
            $employee,
            'تم إضافة السجل الوظيفي الجديد وتحديث حالة الكادر بنجاح.',
            true,
            'assignment_updated',
            ! empty($validated['organizational_unit_id']) ? (string) $validated['organizational_unit_id'] : null
        );
    }

    /**
     * تحديث سجل وظيفي قائم
     */
    public function updateAssignment(UpdateEmploymentRecordRequest $request, string $id, string $assignmentId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        if ($employee->isHourly()) {
            return $this->respondEmployeeValidationError($request, [
                'employment_status_id' => 'المتعاقد بالساعات لا يملك سجلاً وظيفياً؛ تُدار عقوده من قسم العقود.',
            ]);
        }
        $validated = $request->validated();

        $record = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('employment_record_id', $assignmentId)
            ->firstOrFail();

        $old = $record->toArray();
        $closingPrimary = $record->is_primary && ! empty($validated['end_date']);
        $isPrimaryTarget = $closingPrimary ? false : (bool) $record->is_primary;

        $leadershipError = $this->careerProgression->validateLeadershipTitleAssignment(
            $employee,
            $validated['job_title_id'] ?? null,
            null,
            $isPrimaryTarget,
            $validated['end_date'] ?? null
        );
        if ($leadershipError !== null) {
            return $this->respondEmployeeValidationError($request, ['job_title_id' => $leadershipError]);
        }
        $assignmentPayload = [
            'employment_status_id' => $validated['employment_status_id'],
            'job_position_id' => $validated['job_position_id'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? null,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'is_primary' => $closingPrimary ? false : $record->is_primary,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'employment_data',
                'employment_records',
                $record->employment_record_id,
                $assignmentPayload,
                array_intersect_key($old, $assignmentPayload),
                'طلب تعديل السجل الوظيفي'
            );

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب تعديل السجل الوظيفي للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.',
                false
            );
        }

        DB::transaction(function () use ($employee, $record, $assignmentPayload, $closingPrimary) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            $record->update($assignmentPayload);

            if ($closingPrimary) {
                $fallback = EmploymentRecord::where('employee_id', $employee->employee_id)
                    ->where('employment_record_id', '!=', $record->employment_record_id)
                    ->whereNull('end_date')
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_primary' => true]);
                }
            }

            $employee->syncDerivedActiveFlag();
        });

        AuditLogService::log('EMPLOYMENT_ASSIGNMENT_UPDATE', 'employment_records', $record->employment_record_id, $old, $record->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation(
            $request,
            $employee,
            'تم تحديث السجل الوظيفي بنجاح.',
            true,
            'assignment_updated'
        );
    }

    /**
     * حذف حركة وحدة تنظيمية مع حماية بقاء وحدة واحدة على الأقل للكادر
     */
    public function deleteUnitAssignment(string $id, string $assignmentId)
    {
        $this->requireSystemOwnerForDelete();
        $employee = $this->findVisibleEmployeeOrFail($id);

        $assignment = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
            ->where('unit_assignment_id', $assignmentId)
            ->firstOrFail();

        if ($employee->unitAssignments()->count() <= 1) {
            return $this->respondEmployeeValidationError(request(), [
                'unit_assignment' => 'لا يمكن حذف آخر حركة وحدة تنظيمية؛ يجب أن يبقى الكادر مرتبطاً بوحدة تنظيمية واحدة على الأقل.',
            ]);
        }

        return $this->deleteChildRecordWithFallback(
            $employee,
            $assignment,
            'UNIT_ASSIGNMENT_DELETE',
            'employee_organizational_units',
            $assignmentId,
            'تم حذف سجل الوحدة التنظيمية وتحديث الوحدة الأساسية بنجاح.',
            flagColumn: 'is_primary_unit',
            fallbackQuery: fn () => EmployeeUnitAssignment::where('employee_id', $employee->employee_id)->orderByDesc('start_date'),
            fallbackUpdate: ['is_primary_unit' => true]
        );
    }

    /**
     * حذف حركة سجل وظيفي مع الحفاظ على بقاء سجل واحد على الأقل ومزامنة حالة النشاط
     */
    public function deleteAssignment(string $id, string $assignmentId)
    {
        $this->requireSystemOwnerForDelete();
        $employee = $this->findVisibleEmployeeOrFail($id);

        $record = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('employment_record_id', $assignmentId)
            ->firstOrFail();

        if ($employee->employmentRecords()->count() <= 1) {
            return $this->respondEmployeeValidationError(request(), [
                'employment_record' => 'لا يمكن حذف آخر سجل وظيفي للكادر؛ يمكنك تعديل بياناته بدلاً من الحذف.',
            ]);
        }

        return $this->deleteChildRecordWithFallback(
            $employee,
            $record,
            'EMPLOYMENT_ASSIGNMENT_DELETE',
            'employment_records',
            $assignmentId,
            'تم حذف السجل الوظيفي ومزامنة حالة الكادر بنجاح.',
            flagColumn: 'is_primary',
            fallbackQuery: fn () => EmploymentRecord::where('employee_id', $employee->employee_id)->orderByDesc('start_date'),
            fallbackUpdate: ['is_primary' => true],
            afterTransaction: fn () => $employee->syncDerivedActiveFlag()
        );
    }
}
