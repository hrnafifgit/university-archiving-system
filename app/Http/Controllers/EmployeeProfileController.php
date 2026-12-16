<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAcademicStaffRequest;
use App\Http\Requests\UpdateAdministrativeStaffRequest;
use App\Http\Requests\UpdateEmployeeBasicRequest;
use App\Http\Requests\UpdateHourlyContractorRequest;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\HourlyContractor;
use App\Services\AuditLogService;
use App\Services\CareerProgressionService;
use App\Services\DocumentStorageService;
use App\Support\StaffConstants;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class EmployeeProfileController extends EmployeeOperationController
{
    public function __construct(
        protected readonly CareerProgressionService $careerProgression
    ) {}

    /**
     * تحديث البيانات الشخصية والأساسية للكيان الأب (employees)
     */
    public function updateBasic(UpdateEmployeeBasicRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();
        $oldValues = $employee->toArray();

        $staffType = $employee->isAcademic()
            ? 'academic'
            : ($employee->isHourly() ? 'hourly' : 'administrative');
        $minAge = $this->careerProgression->minLegalAgeForStaff($staffType, $employee->hourlyContractor?->job_classification);

        $ageError = $this->careerProgression->validateAppointmentAge(
            $validated['date_of_birth'] ?? null,
            $validated['first_appointment_date'] ?? null,
            $minAge
        );
        if ($ageError !== null) {
            $errField = ! empty($validated['first_appointment_date']) && str_contains($ageError, 'التعيين')
                ? 'first_appointment_date'
                : 'date_of_birth';

            return $this->respondEmployeeValidationError($request, [$errField => $ageError]);
        }

        $newValues = [
            'full_name_ar' => $validated['full_name_ar'],
            'national_id' => $validated['national_id'] ?? null,
            'gender' => StaffConstants::normalizeGender($validated['gender']) ?? $employee->gender,
            'phone_number' => $validated['phone_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'email' => $validated['email'] ?? null,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'place_of_birth' => $validated['place_of_birth'] ?? null,
            'first_appointment_date' => $validated['first_appointment_date'] ?? null,
            'appointing_authority_id' => $validated['appointing_authority_id'] ?? null,
            'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
            'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $user = $this->currentUser();
            $diffNew = [];
            $diffOld = [];
            foreach ($newValues as $field => $val) {
                $oldVal = $employee->{$field} instanceof CarbonInterface
                    ? $employee->{$field}->toDateString()
                    : $employee->{$field};
                if ((string) ($oldVal ?? '') !== (string) ($val ?? '')) {
                    $diffNew[$field] = $val;
                    $diffOld[$field] = $oldVal;
                }
            }

            if (empty($diffNew)) {
                return $this->respondEmployeeMutation($request, $employee, 'لم يتم رصد أي تغييرات جديدة لإرسالها للاعتماد.', false);
            }

            $this->queueWorkflowMutation(
                $employee,
                'personal_data',
                $employee->employee_id ? 'employees' : 'employees',
                $employee->employee_id,
                $diffNew,
                $diffOld,
                'طلب تعديل البيانات الأساسية للكادر'
            );

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب تعديل البيانات الأساسية إلى مسار الاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $employee->update(array_merge($newValues, [
            'employee_number' => $employee->isHourly()
                ? null
                : trim((string) ($validated['employee_number'] ?? $employee->employee_number)),
        ]));

        if ($request->hasFile('photo_file')) {
            DocumentStorageService::storeEmployeePhoto($employee, $request->file('photo_file'));
        }

        AuditLogService::log('EMPLOYEE_UPDATE', 'employees', $employee->employee_id, $oldValues, $employee->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation($request, $employee, 'تم تحديث البيانات الأساسية للكادر بنجاح.');
    }

    /**
     * إضافة أو تحديث تخصص الكادر الأكاديمي + الرتبة العلمية الحالية
     */
    public function updateAcademic(UpdateAcademicStaffRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        if ($request->boolean('remove_subtype')) {
            return $this->respondEmployeeValidationError($request, [
                'staff_type' => 'وفق قاعدة التصنيف الحصري (Disjoint + Total ISA) لا يمكن حذف التصنيف الوحيد للكادر؛ يمكنك تحويل التصنيف الأساسي مباشرة أو عبر مسار الاعتماد.',
            ]);
        }

        if (! empty($validated['academic_rank_id'])) {
            $rankStart = $validated['rank_start_date']
                ?? $validated['academic_appointment_date']
                ?? now()->toDateString();

            $currentRank = $employee->academicStaff?->currentRankAssignment()->first();
            if (! $currentRank || (string) $currentRank->academic_rank_id !== (string) $validated['academic_rank_id']) {
                $rankError = $this->careerProgression->validateAcademicRankAssignment(
                    $employee,
                    (string) $validated['academic_rank_id'],
                    (string) $rankStart,
                    true
                );
                if ($rankError !== null) {
                    return $this->respondEmployeeValidationError($request, ['academic_rank_id' => $rankError]);
                }
            }
        }

        if ($this->shouldQueueWorkflow()) {
            $academicPayload = [
                'academic_appointment_date' => $validated['academic_appointment_date']
                    ?? ($employee->academicStaff?->academic_appointment_date?->toDateString() ?? now()->toDateString()),
            ];
            $oldAcademic = $employee->academicStaff
                ? array_intersect_key($employee->academicStaff->toArray(), $academicPayload)
                : null;

            $this->queueWorkflowMutation(
                $employee,
                'academic_data',
                'academic_staff',
                $employee->academicStaff?->employee_id,
                $academicPayload,
                $oldAcademic,
                'طلب حفظ أو تحديث بيانات الكادر الأكاديمي'
            );

            if (! empty($validated['academic_rank_id']) && $employee->isAcademic()) {
                $rankStart = $validated['rank_start_date']
                    ?? $validated['academic_appointment_date']
                    ?? now()->toDateString();
                $currentRank = $employee->academicStaff?->currentRankAssignment()->first();
                if (! $currentRank || (string) $currentRank->academic_rank_id !== (string) $validated['academic_rank_id']) {
                    $rankPayload = [
                        'academic_rank_id' => $validated['academic_rank_id'],
                        'start_date' => $rankStart,
                    ];
                    $this->queueWorkflowMutation(
                        $employee,
                        'rank_data',
                        'academic_rank_histories',
                        null,
                        $rankPayload,
                        $currentRank ? array_intersect_key($currentRank->toArray(), $rankPayload) : null,
                        'طلب تحديث الرتبة العلمية ضمن البيانات الأكاديمية'
                    );
                }
            }

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب تحديث البيانات الأكاديمية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.',
                false
            );
        }

        DB::transaction(function () use ($employee, $validated) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            AdministrativeStaff::where('employee_id', $employee->employee_id)->delete();
            HourlyContractor::where('employee_id', $employee->employee_id)->delete();

            $academic = AcademicStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'academic_appointment_date' => $validated['academic_appointment_date'] ?? now()->toDateString(),
                ]
            );

            if (! empty($validated['academic_rank_id'])) {
                $rankStart = $validated['rank_start_date']
                    ?? $validated['academic_appointment_date']
                    ?? now()->toDateString();

                $currentRank = $academic->currentRankAssignment()->first();
                if (! $currentRank || (string) $currentRank->academic_rank_id !== (string) $validated['academic_rank_id']) {
                    $this->closeCurrentAcademicRanks($employee->employee_id, (string) $rankStart);

                    AcademicRankHistory::create([
                        'employee_id' => $employee->employee_id,
                        'academic_rank_id' => $validated['academic_rank_id'],
                        'start_date' => $rankStart,
                    ]);
                }
            }

            AuditLogService::log('ACADEMIC_UPDATE', 'academic_staff', $employee->employee_id, null, $academic->toArray());
        });

        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation($request, $employee, 'تم حفظ بيانات الكادر الأكاديمي وتحديث الرتبة العلمية بنجاح.');
    }

    /**
     * إضافة أو تحديث تخصص الكادر الإداري (AdministrativeStaff)
     */
    public function updateAdministrative(UpdateAdministrativeStaffRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('administrative');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        if ($request->boolean('remove_subtype')) {
            return $this->respondEmployeeValidationError($request, [
                'staff_type' => 'وفق قاعدة التصنيف الحصري (Disjoint + Total ISA) لا يمكن حذف التصنيف الوحيد للكادر؛ يمكنك تحويل التصنيف الأساسي مباشرة أو عبر مسار الاعتماد.',
            ]);
        }

        if (! empty($validated['job_grade_id'])) {
            $gradeStart = $validated['grade_start_date']
                ?? $validated['admin_appointment_date']
                ?? now()->toDateString();

            $currentGrade = $employee->administrativeStaff?->currentGradeAssignment()->first();
            if (! $currentGrade || (string) $currentGrade->job_grade_id !== (string) $validated['job_grade_id']) {
                $gradeError = $this->careerProgression->validateAdminGradeAssignment(
                    $employee,
                    (string) $validated['job_grade_id'],
                    (string) $gradeStart,
                    true
                );
                if ($gradeError !== null) {
                    return $this->respondEmployeeValidationError($request, ['job_grade_id' => $gradeError]);
                }
            }
        }

        if ($this->shouldQueueWorkflow()) {
            $adminPayload = [
                'admin_appointment_date' => $validated['admin_appointment_date']
                    ?? ($employee->administrativeStaff?->admin_appointment_date?->toDateString() ?? now()->toDateString()),
            ];
            $oldAdmin = $employee->administrativeStaff
                ? array_intersect_key($employee->administrativeStaff->toArray(), $adminPayload)
                : null;

            $this->queueWorkflowMutation(
                $employee,
                'admin_data',
                'administrative_staff',
                $employee->administrativeStaff?->employee_id,
                $adminPayload,
                $oldAdmin,
                'طلب حفظ أو تحديث بيانات الكادر الإداري'
            );

            if (! empty($validated['job_grade_id']) && $employee->isAdministrative()) {
                $gradeStart = $validated['grade_start_date']
                    ?? $validated['admin_appointment_date']
                    ?? now()->toDateString();
                $currentGrade = $employee->administrativeStaff?->currentGradeAssignment()->first();
                if (! $currentGrade || (string) $currentGrade->job_grade_id !== (string) $validated['job_grade_id']) {
                    $gradePayload = [
                        'job_grade_id' => $validated['job_grade_id'],
                        'start_date' => $gradeStart,
                    ];
                    $this->queueWorkflowMutation(
                        $employee,
                        'admin_data',
                        'administrative_grade_histories',
                        null,
                        $gradePayload,
                        $currentGrade ? array_intersect_key($currentGrade->toArray(), $gradePayload) : null,
                        'طلب تحديث الدرجة الوظيفية ضمن البيانات الإدارية'
                    );
                }
            }

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب تحديث البيانات الإدارية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $admin = DB::transaction(function () use ($employee, $validated) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            AcademicStaff::where('employee_id', $employee->employee_id)->delete();
            HourlyContractor::where('employee_id', $employee->employee_id)->delete();

            $admin = AdministrativeStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'admin_appointment_date' => $validated['admin_appointment_date'] ?? now()->toDateString(),
                ]
            );

            if (! empty($validated['job_grade_id'])) {
                $gradeStart = $validated['grade_start_date']
                    ?? $validated['admin_appointment_date']
                    ?? now()->toDateString();

                $currentGrade = $admin->currentGradeAssignment()->first();
                if (! $currentGrade || (string) $currentGrade->job_grade_id !== (string) $validated['job_grade_id']) {
                    AdministrativeGradeHistory::where('employee_id', $employee->employee_id)
                        ->whereNull('end_date')
                        ->update([
                            'end_date' => $gradeStart,
                        ]);

                    AdministrativeGradeHistory::create([
                        'employee_id' => $employee->employee_id,
                        'job_grade_id' => $validated['job_grade_id'],
                        'start_date' => $gradeStart,
                    ]);
                }
            }

            return $admin;
        });

        AuditLogService::log('ADMIN_UPDATE', 'administrative_staff', $employee->employee_id, null, $admin->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation($request, $employee, 'تم حفظ بيانات الكادر الإداري بنجاح.');
    }

    /**
     * إضافة أو تحديث تخصص المتعاقد بالساعات (HourlyContractor)
     */
    public function updateHourly(UpdateHourlyContractorRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();
        $effectiveClass = $validated['job_classification']
            ?? $employee->hourlyContractor?->job_classification
            ?? null;
        $this->authorizeStaffTypeAccess('hourly', $effectiveClass);

        if ($request->boolean('remove_subtype')) {
            return $this->respondEmployeeValidationError($request, [
                'staff_type' => 'وفق قاعدة التصنيف الحصري (Disjoint + Total ISA) لا يمكن حذف التصنيف الوحيد للكادر؛ يمكنك تحويل التصنيف الأساسي مباشرة أو عبر مسار الاعتماد.',
            ]);
        }

        $startDate = $validated['contract_start_date']
            ?? $employee->hourlyContractor?->contract_start_date?->toDateString()
            ?? now()->toDateString();

        $normalizedClass = StaffConstants::normalizeHourlyClassification($effectiveClass);

        if ($this->shouldQueueWorkflow()) {
            $hourlyPayload = [
                'first_contract_date' => $validated['first_contract_date']
                    ?? ($employee->hourlyContractor?->first_contract_date?->toDateString() ?? $startDate),
                'job_classification' => $normalizedClass,
                'contract_start_date' => $startDate,
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ];
            $oldHourly = $employee->hourlyContractor
                ? array_intersect_key($employee->hourlyContractor->toArray(), $hourlyPayload)
                : null;

            $authority = $normalizedClass === 'academic' ? 'academic_affairs' : 'hr';

            $this->queueWorkflowMutation(
                $employee,
                'hourly_data',
                'hourly_contractors',
                $employee->hourlyContractor?->employee_id,
                $hourlyPayload,
                $oldHourly,
                'طلب تحديث بيانات التعاقد',
                $authority
            );

            if (! empty($validated['contract_number']) || ! empty($validated['contract_end_date']) || isset($validated['notes'])) {
                $latestContract = $employee->hourlyContractor?->latestContract;
                $contractNumber = ! empty($validated['contract_number'])
                    ? $validated['contract_number']
                    : ($latestContract?->contract_number ?: ContractorContract::nextContractNumberForDate($startDate));
                $contractPayload = [
                    'contract_number' => $contractNumber,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                    'contract_start_date' => $startDate,
                    'contract_end_date' => $validated['contract_end_date'] ?? ($latestContract?->contract_end_date?->toDateString() ?? $startDate),
                    'notes' => $validated['notes'] ?? null,
                ];
                $this->queueWorkflowMutation(
                    $employee,
                    'hourly_data',
                    'contractor_contracts',
                    $latestContract?->contract_id,
                    $contractPayload,
                    $latestContract ? array_intersect_key($latestContract->toArray(), $contractPayload) : null,
                    'طلب تحديث بيانات العقد الأساسي للمتعاقد',
                    $authority
                );
            }

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب تحديث بيانات المتعاقد للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $hourly = DB::transaction(function () use ($employee, $validated, $startDate, $normalizedClass) {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            if ($employee->employee_number !== null) {
                $employee->forceFill(['employee_number' => null])->save();
            }
            EmploymentRecord::where('employee_id', $employee->employee_id)->delete();
            AcademicStaff::where('employee_id', $employee->employee_id)->delete();
            AdministrativeStaff::where('employee_id', $employee->employee_id)->delete();

            $contractEndDate = $validated['contract_end_date']
                ?? $employee->hourlyContractor?->contract_end_date?->toDateString()
                ?? $employee->hourlyContractor?->latestContract?->contract_end_date?->toDateString();

            $hourly = HourlyContractor::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'first_contract_date' => $validated['first_contract_date'] ?? ($employee->hourlyContractor?->first_contract_date ?? $startDate),
                    'job_classification' => $normalizedClass,
                    'contract_start_date' => $startDate,
                    'contract_end_date' => $contractEndDate,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                ]
            );

            $contractNumber = ! empty($validated['contract_number'])
                ? $validated['contract_number']
                : ($employee->hourlyContractor?->latestContract?->contract_number ?: ContractorContract::nextContractNumberForDate($startDate));

            if ($contractEndDate) {
                $hourly->syncPrimaryContract([
                    'contract_number' => $contractNumber,
                    'contract_start_date' => $startDate,
                    'contract_end_date' => $contractEndDate,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);
            }

            return $hourly;
        });

        AuditLogService::log('HOURLY_UPDATE', 'hourly_contractors', $employee->employee_id, null, $hourly->toArray());
        StaffConstants::clearStatsCache();

        return $this->respondEmployeeMutation($request, $employee, 'تم حفظ بيانات المتعاقد والعقد بنجاح.');
    }
}
