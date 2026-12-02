<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePayrollRecordRequest;
use App\Http\Requests\SaveQualificationRequest;
use App\Http\Requests\SaveRankHistoryRequest;
use App\Http\Requests\SaveUnitAssignmentRequest;
use App\Http\Requests\StoreContractorContractRequest;
use App\Http\Requests\StoreEmployeeDocumentRequest;
use App\Http\Requests\StoreEmploymentRecordRequest;
use App\Http\Requests\UpdateAcademicStaffRequest;
use App\Http\Requests\UpdateAdministrativeStaffRequest;
use App\Http\Requests\UpdateEmployeeBasicRequest;
use App\Http\Requests\UpdateEmploymentRecordRequest;
use App\Http\Requests\UpdateHourlyContractorRequest;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\PayrollRecord;
use App\Services\AuditLogService;
use App\Services\CareerProgressionService;
use App\Services\DocumentStorageService;
use App\Services\ReferenceLookupService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeOperationsController extends Controller
{
    public function __construct(
        private readonly CareerProgressionService $careerProgression,
        private readonly ReferenceLookupService $lookups
    ) {}

    protected function findVisibleEmployeeOrFail(
        string $id,
        string $forbiddenMessage = 'لا تملك صلاحية تعديل ملف كادر خارج نطاق وحدتك التنظيمية.'
    ): Employee {
        return parent::findVisibleEmployeeOrFail($id, $forbiddenMessage);
    }

    private function authorizeStaffTypeAccess(string $staffType): void
    {
        $user = $this->currentUser();
        if ($user && ! $user->canAccessStaffType($staffType)) {
            abort(403, 'لا تملك صلاحية إدارة هذا التصنيف الوظيفي ضمن نطاقك النوعي.');
        }
    }

    /**
     * التحقق مما إذا كان المستخدم الحالي غير مدير النظام، وبالتالي يجب توجيه تعديلاته لمسار الاعتماد.
     */
    private function shouldQueueWorkflow(): bool
    {
        $user = $this->currentUser();

        return $user !== null && ! $user->isSuperAdmin();
    }

    /**
     * منع الحذف المباشر للسجلات الفرعية والوثائق على غير مدير النظام.
     */
    private function forbidDirectDeleteForWorkflowUsers(): void
    {
        if ($this->shouldQueueWorkflow()) {
            abort(403, 'لا تملك صلاحية الحذف المباشر؛ عمليات الحذف محصورة بمدير النظام.');
        }
    }

    /**
     * تقديم طلب اعتماد عبر مسار سير العمل بدلاً من التعديل المباشر عند عدم امتلاك صلاحية مدير النظام.
     *
     * @param  array<string, mixed>  $requestedValues
     * @param  array<string, mixed>|null  $oldValues
     */
    private function queueWorkflowMutation(
        Employee $employee,
        string $category,
        string $targetTable,
        ?string $targetRecordId,
        array $requestedValues,
        ?array $oldValues,
        string $notes,
        ?string $competentAuthority = null
    ): void {
        $user = $this->currentUser();
        if (! $user) {
            abort(403);
        }

        WorkflowService::submitChangeRequest(
            $user,
            $employee,
            $category,
            $requestedValues,
            $targetTable,
            $targetRecordId,
            $oldValues,
            $notes,
            'modification',
            $competentAuthority,
            $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
        );
    }

    /**
     * تحديث البيانات الشخصية والأساسية للكيان الأب (employees)
     */
    public function updateBasic(UpdateEmployeeBasicRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();
        $oldValues = $employee->toArray();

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
            'initial_appointing_entity' => $validated['initial_appointing_entity'] ?? null,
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
                return redirect()->route('employees.show', $employee->employee_id)
                    ->with('info', 'لم يتم رصد أي تغييرات جديدة لإرسالها للاعتماد.');
            }

            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'personal_data',
                $diffNew,
                'employees',
                $employee->employee_id,
                $diffOld,
                'طلب تعديل البيانات الأساسية للكادر',
                'modification',
                null,
                $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل البيانات الأساسية إلى مسار الاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        $employee->update(array_merge($newValues, [
            'employee_number' => $validated['employee_number'] ?? $employee->employee_number,
        ]));

        if ($request->hasFile('photo_file')) {
            DocumentStorageService::storeEmployeePhoto($employee, $request->file('photo_file'));
        }

        AuditLogService::log('EMPLOYEE_UPDATE', 'employees', $employee->employee_id, $oldValues, $employee->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث البيانات الأساسية للكادر بنجاح.');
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
            if ($this->shouldQueueWorkflow()) {
                abort(403, 'لا تملك صلاحية إزالة التصنيف مباشرة؛ يتطلب الأمر اعتماد مدير النظام.');
            }

            if (! $employee->isAdministrative() && ! $employee->isHourly()) {
                return back()->withErrors([
                    'staff_type' => 'لا يمكن إزالة التصنيف الأكاديمي لأنه التصنيف الوحيد للكادر وفق قاعدة التغطية الكلية (Total ISA).',
                ]);
            }

            $old = $employee->academicStaff?->toArray();
            $employee->academicStaff()?->delete();
            AuditLogService::log('ACADEMIC_REMOVE', 'academic_staff', $employee->employee_id, $old, null);
            StaffConstants::clearStatsCache();

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إزالة المسار الأكاديمي مع بقاء الكادر ضمن تصنيفاته الأخرى.');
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
                    return back()->withErrors(['academic_rank_id' => $rankError]);
                }
            }
        }

        if ($this->shouldQueueWorkflow()) {
            $academicPayload = [
                'academic_appointment_date' => $validated['academic_appointment_date']
                    ?? ($employee->academicStaff?->academic_appointment_date?->toDateString() ?? now()->toDateString()),
                'is_department_head' => ! empty($validated['is_department_head']),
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
                        'is_current' => true,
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تحديث البيانات الأكاديمية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        DB::transaction(function () use ($employee, $validated) {
            $academic = AcademicStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'academic_appointment_date' => $validated['academic_appointment_date'] ?? now()->toDateString(),
                    'is_department_head' => ! empty($validated['is_department_head']),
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
                        'is_current' => true,
                    ]);
                }
            }

            AuditLogService::log('ACADEMIC_UPDATE', 'academic_staff', $employee->employee_id, null, $academic->toArray());
        });

        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حفظ بيانات الكادر الأكاديمي وتحديث الرتبة العلمية بنجاح.');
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
            if ($this->shouldQueueWorkflow()) {
                abort(403, 'لا تملك صلاحية إزالة التصنيف مباشرة؛ يتطلب الأمر اعتماد مدير النظام.');
            }

            if (! $employee->isAcademic() && ! $employee->isHourly()) {
                return back()->withErrors([
                    'staff_type' => 'لا يمكن إزالة التصنيف الإداري لأنه التصنيف الوحيد للكادر وفق قاعدة التغطية الكلية (Total ISA).',
                ]);
            }

            $old = $employee->administrativeStaff?->toArray();
            $employee->administrativeStaff()?->delete();
            AuditLogService::log('ADMIN_REMOVE', 'administrative_staff', $employee->employee_id, $old, null);
            StaffConstants::clearStatsCache();

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إزالة التصنيف الإداري بنجاح.');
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
                    return back()->withErrors(['job_grade_id' => $gradeError]);
                }
            }
        }

        if ($this->shouldQueueWorkflow()) {
            $adminPayload = [
                'admin_appointment_date' => $validated['admin_appointment_date']
                    ?? ($employee->administrativeStaff?->admin_appointment_date?->toDateString() ?? now()->toDateString()),
                'contract_type' => $validated['contract_type']
                    ?? ($employee->administrativeStaff?->contract_type ?? 'تعيين ثابت'),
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
                        'is_current' => true,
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تحديث البيانات الإدارية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        $admin = DB::transaction(function () use ($employee, $validated) {
            $admin = AdministrativeStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'admin_appointment_date' => $validated['admin_appointment_date'] ?? now()->toDateString(),
                    'contract_type' => $validated['contract_type'] ?? 'تعيين ثابت',
                ]
            );

            if (! empty($validated['job_grade_id'])) {
                $gradeStart = $validated['grade_start_date']
                    ?? $validated['admin_appointment_date']
                    ?? now()->toDateString();

                $currentGrade = $admin->currentGradeAssignment()->first();
                if (! $currentGrade || (string) $currentGrade->job_grade_id !== (string) $validated['job_grade_id']) {
                    AdministrativeGradeHistory::where('employee_id', $employee->employee_id)
                        ->where('is_current', true)
                        ->whereNull('end_date')
                        ->update([
                            'is_current' => false,
                            'end_date' => $gradeStart,
                        ]);

                    AdministrativeGradeHistory::create([
                        'employee_id' => $employee->employee_id,
                        'job_grade_id' => $validated['job_grade_id'],
                        'start_date' => $gradeStart,
                        'is_current' => true,
                    ]);
                }
            }

            return $admin;
        });

        AuditLogService::log('ADMIN_UPDATE', 'administrative_staff', $employee->employee_id, null, $admin->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حفظ بيانات الكادر الإداري بنجاح.');
    }

    /**
     * إضافة أو تحديث تخصص المتعاقد بالساعات (HourlyContractor)
     */
    public function updateHourly(UpdateHourlyContractorRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        if ($request->boolean('remove_subtype')) {
            if ($this->shouldQueueWorkflow()) {
                abort(403, 'لا تملك صلاحية إزالة التصنيف مباشرة؛ يتطلب الأمر اعتماد مدير النظام.');
            }

            if (! $employee->isAcademic() && ! $employee->isAdministrative()) {
                return back()->withErrors([
                    'staff_type' => 'لا يمكن إزالة التعاقد بالساعات لأنه التصنيف الوحيد للكادر وفق قاعدة التغطية الكلية (Total ISA).',
                ]);
            }

            $old = $employee->hourlyContractor?->toArray();
            $employee->hourlyContractor()?->delete();
            AuditLogService::log('HOURLY_REMOVE', 'hourly_contractors', $employee->employee_id, $old, null);
            StaffConstants::clearStatsCache();

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إزالة تصنيف التعاقد بالساعات بنجاح.');
        }

        $startDate = $validated['contract_start_date']
            ?? $employee->hourlyContractor?->contract_start_date?->toDateString()
            ?? now()->toDateString();

        if ($this->shouldQueueWorkflow()) {
            $hourlyPayload = [
                'first_contract_date' => $validated['first_contract_date']
                    ?? ($employee->hourlyContractor?->first_contract_date?->toDateString() ?? $startDate),
                'job_classification' => $validated['job_classification'] ?? $employee->hourlyContractor?->job_classification,
                'contract_start_date' => $startDate,
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ];
            $oldHourly = $employee->hourlyContractor
                ? array_intersect_key($employee->hourlyContractor->toArray(), $hourlyPayload)
                : null;

            $this->queueWorkflowMutation(
                $employee,
                'hourly_data',
                'hourly_contractors',
                $employee->hourlyContractor?->employee_id,
                $hourlyPayload,
                $oldHourly,
                'طلب تحديث بيانات التعاقد بالساعات',
                'hr'
            );

            if (! empty($validated['contract_number']) || ! empty($validated['wage_system']) || isset($validated['approved_wage']) || isset($validated['notes'])) {
                $latestContract = $employee->hourlyContractor?->latestContract;
                $contractNumber = ! empty($validated['contract_number'])
                    ? $validated['contract_number']
                    : ($latestContract?->contract_number ?: ContractorContract::nextContractNumberForDate($startDate));
                $contractPayload = [
                    'contract_number' => $contractNumber,
                    'wage_system' => $validated['wage_system'] ?? 'hourly',
                    'approved_wage' => $validated['approved_wage'] ?? null,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                    'contract_start_date' => $startDate,
                    'contract_end_date' => $validated['contract_end_date'] ?? null,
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
                    'hr'
                );
            }

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تحديث بيانات المتعاقد للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        $hourly = HourlyContractor::updateOrCreate(
            ['employee_id' => $employee->employee_id],
            [
                'first_contract_date' => $validated['first_contract_date'] ?? ($employee->hourlyContractor?->first_contract_date ?? $startDate),
                'job_classification' => $validated['job_classification'] ?? $employee->hourlyContractor?->job_classification,
                'contract_start_date' => $startDate,
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ]
        );

        $contractNumber = ! empty($validated['contract_number'])
            ? $validated['contract_number']
            : ($employee->hourlyContractor?->latestContract?->contract_number ?: ContractorContract::nextContractNumberForDate($startDate));

        $hourly->syncPrimaryContract([
            'contract_number' => $contractNumber,
            'wage_system' => $validated['wage_system'] ?? 'hourly',
            'approved_wage' => $validated['approved_wage'] ?? null,
            'contract_start_date' => $startDate,
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogService::log('HOURLY_UPDATE', 'hourly_contractors', $employee->employee_id, null, $hourly->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حفظ بيانات المتعاقد والعقد بنجاح.');
    }

    /**
     * إضافة عقد جديد لمتعاقد (contractor_contracts 1:N)
     */
    public function storeContract(StoreContractorContractRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        $contractNumber = ! empty($validated['contract_number'])
            ? trim((string) $validated['contract_number'])
            : ContractorContract::nextContractNumberForDate($validated['contract_start_date']);

        if (ContractorContract::where('employee_id', $employee->employee_id)->where('contract_number', $contractNumber)->exists()) {
            return back()->withErrors([
                'contract_number' => 'رقم العقد مسجل مسبقاً لهذا المتعاقد ولا يمكن تكراره.',
            ]);
        }

        $contractPayload = [
            'contract_number' => $contractNumber,
            'wage_system' => $validated['wage_system'],
            'approved_wage' => $validated['approved_wage'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'contract_start_date' => $validated['contract_start_date'],
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'hourly_data',
                'contractor_contracts',
                null,
                $contractPayload,
                null,
                'طلب إضافة عقد متعاقد جديد رقم: '.$contractNumber,
                'hr'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب إضافة العقد للاعتماد التسلسلي، ولن يُدرج في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        $hourly = HourlyContractor::firstOrCreate(
            ['employee_id' => $employee->employee_id],
            [
                'first_contract_date' => $validated['contract_start_date'],
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ]
        );

        if ($hourly->wasRecentlyCreated) {
            $contract = $hourly->syncPrimaryContract($contractPayload);
        } else {
            $contract = ContractorContract::create(array_merge([
                'employee_id' => $employee->employee_id,
            ], $contractPayload));

            if (! $hourly->first_contract_date) {
                $hourly->update(['first_contract_date' => $validated['contract_start_date']]);
            }
        }

        AuditLogService::log('CONTRACT_CREATE', 'contractor_contracts', $contract->contract_id, null, $contract->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إضافة عقد المتعاقد بنجاح.');
    }

    /**
     * تحديث عقد متعاقد قائم (contractor_contracts)
     */
    public function updateContract(StoreContractorContractRequest $request, string $id, string $contractId)
    {
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $contract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        $old = $contract->toArray();
        $validated = $request->validated();
        $contractPayload = [
            'contract_number' => $validated['contract_number'] ?? null,
            'wage_system' => $validated['wage_system'],
            'approved_wage' => $validated['approved_wage'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'contract_start_date' => $validated['contract_start_date'],
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $this->queueWorkflowMutation(
                $employee,
                'hourly_data',
                'contractor_contracts',
                $contract->contract_id,
                $contractPayload,
                array_intersect_key($old, $contractPayload),
                'طلب تعديل بيانات عقد المتعاقد',
                'hr'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل بيانات العقد للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        $contract->update($contractPayload);

        AuditLogService::log('CONTRACT_UPDATE', 'contractor_contracts', $contract->contract_id, $old, $contract->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث بيانات العقد بنجاح.');
    }

    /**
     * حذف عقد متعاقد من سجل العقود
     */
    public function deleteContract(string $id, string $contractId)
    {
        $this->forbidDirectDeleteForWorkflowUsers();
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $contract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        $old = $contract->toArray();
        $contract->delete();

        AuditLogService::log('CONTRACT_DELETE', 'contractor_contracts', $contractId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف سجل العقد بنجاح.');
    }

    /**
     * عرض وطباعة نموذج عقد متعاقد الرسمي (PDF / Print)
     */
    public function printContract(string $id, string $contractId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $employee->load([
            'hourlyContractor',
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'exactSpecialization',
        ]);

        $contract = ContractorContract::with('documents')
            ->where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        return view('employees.contract_print', [
            'employee' => $employee,
            'contract' => $contract,
        ]);
    }

    /**
     * إضافة تكليف أو انتقال إلى وحدة تنظيمية جديدة (علاقة يعمل_في N:M)
     */
    public function storeUnitAssignment(SaveUnitAssignmentRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();
        $validated = $request->validated();

        if ($user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return back()->withErrors([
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
                return back()->withErrors([
                    'start_date' => 'تاريخ مباشرة الوحدة الجديدة لا يمكن أن يسبق تاريخ بداية التكليف الأساسي الحالي ('.$currentPrimary->start_date->toDateString().').',
                ]);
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب الحركة التنظيمية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        $assignment = DB::transaction(function () use ($employee, $validated, $unitPayload, $isPrimary) {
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

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تسجيل الحركة التنظيمية وتحديث الوحدة بنجاح.');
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل سجل الوحدة التنظيمية للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        DB::transaction(function () use ($employee, $assignment, $validated, $unitPayload, $isPrimary) {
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

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث سجل الوحدة التنظيمية بنجاح.');
    }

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
            ]);
        }

        $validated = $request->validated();
        $isCurrent = $request->has('is_current') ? $request->boolean('is_current') : true;

        $error = $this->careerProgression->validateAcademicRankAssignment($employee, $validated['academic_rank_id'], $validated['start_date'], $isCurrent);
        if ($error) {
            return back()->withErrors(['academic_rank_id' => $error]);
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
            return back()->withErrors(['academic_rank_id' => $error]);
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
     * تسجيل حركة وسجل وظيفي جديد (الحالة والموقف والمسمى والدرجة)
     */
    public function storeAssignment(StoreEmploymentRecordRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();
        $validated = $request->validated();

        if (! empty($validated['organizational_unit_id']) && $user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return back()->withErrors([
                'organizational_unit_id' => 'لا تملك صلاحية تعيين الكادر لوحدة خارج نطاق صلاحياتك.',
            ]);
        }

        $currentPrimaryRecord = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('is_primary', true)
            ->whereNull('end_date')
            ->first();
        if ($currentPrimaryRecord && $currentPrimaryRecord->start_date && (string) $validated['start_date'] < $currentPrimaryRecord->start_date->toDateString()) {
            return back()->withErrors([
                'start_date' => 'تاريخ بداية السجل الوظيفي الجديد لا يمكن أن يسبق تاريخ بداية السجل الحالي ('.$currentPrimaryRecord->start_date->toDateString().').',
            ]);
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب الحركة الوظيفية للاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        $record = DB::transaction(function () use ($employee, $validated, $assignmentPayload) {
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
                EmployeeDecision::createForAssignment($employee, $validated['decision_number'], [
                    'decision_type_id' => $validated['decision_type_id'] ?? null,
                    'issue_date' => $validated['issue_date'] ?? $validated['start_date'],
                    'effective_start_date' => $validated['start_date'],
                    'notes' => $validated['notes'] ?? null,
                ]);
            }

            $employee->syncDerivedActiveFlag();

            return $record;
        });

        AuditLogService::log('EMPLOYMENT_ASSIGNMENT_CREATE', 'employment_records', $record->employment_record_id, null, $record->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إضافة السجل الوظيفي الجديد وتحديث حالة الكادر بنجاح.');
    }

    /**
     * تحديث سجل وظيفي قائم
     */
    public function updateAssignment(UpdateEmploymentRecordRequest $request, string $id, string $assignmentId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        $record = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('employment_record_id', $assignmentId)
            ->firstOrFail();

        $old = $record->toArray();
        $closingPrimary = $record->is_primary && ! empty($validated['end_date']);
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

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل السجل الوظيفي للاعتماد، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        DB::transaction(function () use ($employee, $record, $assignmentPayload, $closingPrimary) {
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

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث السجل الوظيفي بنجاح.');
    }

    /**
     * إضافة كشف راتب جديد (كيان كشف راتب الضعيف التابع للكادر)
     */
    public function storePayrollRecord(SavePayrollRecordRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();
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
        $this->forbidDirectDeleteForWorkflowUsers();
        $employee = $this->findVisibleEmployeeOrFail($id);

        $payroll = PayrollRecord::where('employee_id', $employee->employee_id)
            ->where('payroll_id', $payrollId)
            ->firstOrFail();

        $old = $payroll->toArray();
        $payroll->delete();

        AuditLogService::log('PAYROLL_DELETE', 'payroll_records', $payrollId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف كشف الراتب بنجاح.');
    }

    /**
     * إضافة مؤهل علمي للكادر (تثبت_مؤهلاً)
     */
    public function storeQualification(SaveQualificationRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();
        $univId = $this->resolveUniversityId($validated);
        $isHighest = ! empty($validated['is_highest']) || ! empty($validated['is_highest_qualification']);

        $qualError = $this->careerProgression->validateQualificationRules(
            $employee,
            (int) $validated['qualification_level_id'],
            (string) $validated['degree_title'],
            $isHighest
        );
        if ($qualError !== null) {
            return back()->withErrors(['qualification_level_id' => $qualError]);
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

        $univId = $this->resolveUniversityId($validated);
        $old = $qualification->toArray();
        $isHighest = ! empty($validated['is_highest']) || ! empty($validated['is_highest_qualification']);

        $qualError = $this->careerProgression->validateQualificationRules(
            $employee,
            (int) $validated['qualification_level_id'],
            (string) $validated['degree_title'],
            $isHighest,
            (string) $qualification->qualification_id
        );
        if ($qualError !== null) {
            return back()->withErrors(['qualification_level_id' => $qualError]);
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
        $this->forbidDirectDeleteForWorkflowUsers();
        $employee = $this->findVisibleEmployeeOrFail($employeeId);

        $qualification = EmployeeQualification::where('employee_id', $employee->employee_id)
            ->where('qualification_id', $qualId)
            ->firstOrFail();

        $old = $qualification->toArray();
        $wasHighest = (bool) $qualification->is_highest_qualification;
        $qualification->delete();

        if ($wasHighest) {
            $this->careerProgression->syncHighestQualificationOnDelete($employee);
        }

        AuditLogService::log('QUALIFICATION_DELETE', 'employee_qualifications', $qualId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف المؤهل العلمي بنجاح.');
    }

    /**
     * رفع وأرشفة وثيقة جديدة وربطها المباشر بمؤهل أو قرار حسب المخطط
     */
    public function storeDocument(StoreEmployeeDocumentRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), [
            'document_type_id' => $validated['document_type_id'] ?? null,
            'document_title' => $validated['document_title'],
            'auto_link_number' => $validated['auto_link_number'] ?? ($validated['document_number'] ?? null),
            'document_date' => $validated['document_date'] ?? now()->toDateString(),
            'is_confidential' => $request->boolean('is_confidential'),
            'qualification_id' => $validated['qualification_id'] ?? null,
            'decision_id' => $validated['decision_id'] ?? null,
            'contract_id' => $validated['contract_id'] ?? null,
        ]);

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم أرشفة الوثيقة وربطها بالملف الرقمي بنجاح.');
    }

    /**
     * حذف وثيقة أرشيفية ونسخها الفيزيائية
     */
    public function deleteDocument(string $employeeId, string $docId)
    {
        $this->forbidDirectDeleteForWorkflowUsers();
        $employee = $this->findVisibleEmployeeOrFail($employeeId);
        $user = $this->currentUser();

        $document = Document::with('versions')
            ->where('employee_id', $employee->employee_id)
            ->where('document_id', $docId)
            ->firstOrFail();

        if ($user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'غير مصرح لك بحذف وثيقة سرية.');
        }

        DocumentStorageService::deleteDocument($document);

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف الوثيقة وإصداراتها من المستودع الرقمي بنجاح.');
    }

    /**
     * حذف حركة وحدة تنظيمية مع حماية بقاء وحدة واحدة على الأقل للكادر
     */
    public function deleteUnitAssignment(string $id, string $assignmentId)
    {
        $this->forbidDirectDeleteForWorkflowUsers();
        $employee = $this->findVisibleEmployeeOrFail($id);

        $assignment = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
            ->where('unit_assignment_id', $assignmentId)
            ->firstOrFail();

        if ($employee->unitAssignments()->count() <= 1) {
            return back()->withErrors([
                'unit_assignment' => 'لا يمكن حذف آخر حركة وحدة تنظيمية؛ يجب أن يبقى الكادر مرتبطاً بوحدة تنظيمية واحدة على الأقل.',
            ]);
        }

        $old = $assignment->toArray();
        $wasPrimary = (bool) $assignment->is_primary_unit;

        DB::transaction(function () use ($employee, $assignment, $wasPrimary) {
            $assignment->delete();

            if ($wasPrimary) {
                $fallback = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_primary_unit' => true]);
                }
            }
        });

        AuditLogService::log('UNIT_ASSIGNMENT_DELETE', 'employee_organizational_units', $assignmentId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف سجل الوحدة التنظيمية وتحديث الوحدة الأساسية بنجاح.');
    }

    /**
     * حذف سجل رتبة علمية من يتدرج_برتبة مع إعادة اعتماد أحدث رتبة متبقية
     */
    public function deleteRankHistory(string $id, string $rankHistoryId)
    {
        $this->forbidDirectDeleteForWorkflowUsers();
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);

        $history = AcademicRankHistory::where('employee_id', $employee->employee_id)
            ->where('rank_history_id', $rankHistoryId)
            ->firstOrFail();

        $old = $history->toArray();
        $wasCurrent = (bool) $history->is_current;

        DB::transaction(function () use ($employee, $history, $wasCurrent) {
            $history->delete();

            if ($wasCurrent) {
                $fallback = AcademicRankHistory::where('employee_id', $employee->employee_id)
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_current' => true, 'end_date' => null]);
                }
            }
        });

        AuditLogService::log('RANK_HISTORY_DELETE', 'academic_rank_histories', $rankHistoryId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف سجل الرتبة العلمية بنجاح.');
    }

    /**
     * حذف حركة سجل وظيفي مع الحفاظ على بقاء سجل واحد على الأقل ومزامنة حالة النشاط
     */
    public function deleteAssignment(string $id, string $assignmentId)
    {
        $this->forbidDirectDeleteForWorkflowUsers();
        $employee = $this->findVisibleEmployeeOrFail($id);

        $record = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('employment_record_id', $assignmentId)
            ->firstOrFail();

        if ($employee->employmentRecords()->count() <= 1) {
            return back()->withErrors([
                'employment_record' => 'لا يمكن حذف آخر سجل وظيفي للكادر؛ يمكنك تعديل بياناته بدلاً من الحذف.',
            ]);
        }

        $old = $record->toArray();
        $wasPrimary = (bool) $record->is_primary;

        DB::transaction(function () use ($employee, $record, $wasPrimary) {
            $record->delete();

            if ($wasPrimary) {
                $fallback = EmploymentRecord::where('employee_id', $employee->employee_id)
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_primary' => true]);
                }
            }

            $employee->syncDerivedActiveFlag();
        });

        AuditLogService::log('EMPLOYMENT_ASSIGNMENT_DELETE', 'employment_records', $assignmentId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف السجل الوظيفي ومزامنة حالة الكادر بنجاح.');
    }

    /**
     * تنزيل حزمة أرشيف الوثائق الفعلية للكادر بصيغة ZIP
     */
    public function downloadDocumentsZip(Request $request, string $id)
    {
        $user = $this->currentUser();
        $isOwnProfile = $user && $user->employee_id && (string) $user->employee_id === (string) $id;

        if (! $isOwnProfile && (! $user || ! $user->hasPermission('archive.view|employees.export|reports.view'))) {
            abort(403, 'غير مصرح لك بتنزيل حزمة وثائق الأرشيف.');
        }

        $employee = $isOwnProfile
            ? Employee::findOrFail($id)
            : $this->findVisibleEmployeeOrFail($id);

        $bundle = DocumentStorageService::buildEmployeeArchiveZip($employee, $user);

        if (! $bundle['path'] || $bundle['count'] === 0) {
            return back()->with('error', 'لا توجد ملفات إلكترونية فعلية مرفوعة على القرص لهذا الكادر لتضمينها في حزمة ZIP.');
        }

        AuditLogService::log('EMPLOYEE_ARCHIVE_ZIP_DOWNLOAD', 'employees', $employee->employee_id, null, [
            'files_count' => $bundle['count'],
            'archive_name' => $bundle['filename'],
        ]);

        return response()->download($bundle['path'], $bundle['filename'])->deleteFileAfterSend(true);
    }

    /**
     * إغلاق سجل الرتبة العلمية الحالية بأسلوب آمن خالٍ من دمج النصوص في الاستعلامات.
     */
    private function closeCurrentAcademicRanks(string $employeeId, string $endDate): void
    {
        AcademicRankHistory::where('employee_id', $employeeId)
            ->where('is_current', true)
            ->whereNull('end_date')
            ->update([
                'is_current' => false,
                'end_date' => $endDate,
            ]);

        AcademicRankHistory::where('employee_id', $employeeId)
            ->where('is_current', true)
            ->whereNotNull('end_date')
            ->update(['is_current' => false]);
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
            'verification_status' => $validated['verification_status'] ?? $defaultVerificationStatus,
        ];
    }
}
