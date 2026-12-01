<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContractorContractRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\EmployeeDetailResource;
use App\Http\Resources\EmployeeResource;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\HourlyContractor;
use App\Services\AuditLogService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * API v1 — الكادر الوظيفي
 *
 * GET /api/v1/employees                — قائمة (مع تصفية وترقيم)
 * GET /api/v1/employees/search         — بحث سريع
 * GET /api/v1/employees/{id}           — تفاصيل كاملة (360°)
 * GET /api/v1/employees/{id}/documents — وثائق الموظف
 */
class ApiEmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $perPage = max(1, min((int) $request->input('per_page', 25), 100));

        $query = Employee::visibleTo($user)
            ->approvedOnly()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'administrativeStaff',
                'hourlyContractor',
            ]);

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'), true);
        }

        if ($request->filled('staff_type')) {
            $type = $request->input('staff_type');
            if ($type === 'academic') {
                $query->whereHas('academicStaff');
            } elseif ($type === 'administrative') {
                $query->whereHas('administrativeStaff');
            } elseif ($type === 'dual') {
                $query->whereHas('academicStaff')->whereHas('administrativeStaff');
            } elseif ($type === 'hourly') {
                $query->whereHas('hourlyContractor');
            }
        }

        if ($request->filled('unit_id') && Str::isUuid((string) $request->input('unit_id'))) {
            $unitId = $request->input('unit_id');
            $query->whereHas('unitAssignments', fn (Builder $q) => $q
                ->where('is_primary_unit', true)
                ->where(fn (Builder $c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                ->where(fn (Builder $m) => $m
                    ->where('organizational_unit_id', $unitId)
                    ->orWhereHas('organizationalUnit', fn (Builder $p) => $p->where('parent_unit_id', $unitId))
                )
            );
        }

        if ($request->filled('is_active')) {
            $query->where('is_active_record', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $paginator = $query->orderByDesc('is_active_record')
            ->orderBy('full_name_ar')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => EmployeeResource::collection($paginator->items()),
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $term = trim((string) $request->input('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json([
                'success' => false,
                'message' => 'يجب أن يحتوي مصطلح البحث على حرفين على الأقل.',
            ], 422);
        }

        $results = Employee::visibleTo($user)
            ->approvedOnly()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'administrativeStaff',
                'hourlyContractor',
            ])
            ->search($term, true)
            ->orderBy('full_name_ar')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'query' => $term,
            'count' => $results->count(),
            'data' => EmployeeResource::collection($results),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return response()->json([
                'success' => false,
                'message' => 'معرف الموظف غير صالح.',
            ], 404);
        }

        $user = AppUser::current($request);

        $employee = Employee::visibleTo($user)
            ->approvedOnly()
            ->with([
                'exactSpecialization',
                'appointmentQualLevel',
                'currentUnitAssignment.organizationalUnit',
                'unitAssignments.organizationalUnit',
                'academicStaff.rankHistories.academicRank',
                'academicStaff.currentRankAssignment.academicRank',
                'administrativeStaff.gradeHistories.jobGrade',
                'administrativeStaff.currentGradeAssignment.jobGrade',
                'hourlyContractor.contracts.documents',
                'employmentRecords.employmentStatus',
                'employmentRecords.jobPosition',
                'employmentRecords.jobTitle',
                'payrollRecords.payrollStatus',
                'payrollRecords.jobTitle',
                'payrollRecords.jobGrade',
                'documents.documentType',
                'documents.versions',
                'documents.contract',
                'qualifications.level',
                'qualifications.specialization',
                'qualifications.university',
                'qualifications.country',
            ])
            ->where('employee_id', $id)
            ->first();

        if (! $employee) {
            return response()->json([
                'success' => false,
                'message' => 'الموظف غير موجود أو لا تملك صلاحية الاطلاع عليه.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new EmployeeDetailResource($employee),
        ]);
    }

    public function documents(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return response()->json([
                'success' => false,
                'message' => 'معرف الموظف غير صالح.',
            ], 404);
        }

        $user = AppUser::current($request);
        $employee = Employee::visibleTo($user)->approvedOnly()->where('employee_id', $id)->first();

        if (! $employee) {
            return response()->json([
                'success' => false,
                'message' => 'الموظف غير موجود أو لا تملك صلاحية الاطلاع عليه.',
            ], 404);
        }

        $canViewConfidential = $user->canViewConfidentialDocuments()
            || ($user->employee_id && $user->employee_id === $id);

        $documents = Document::with(['documentType', 'employee', 'versions'])
            ->where('employee_id', $id)
            ->when(! $canViewConfidential, fn (Builder $q) => $q->where('is_confidential', false))
            ->orderBy('document_title')
            ->get();

        return response()->json([
            'success' => true,
            'employee_id' => $id,
            'employee_name' => $employee->full_name_ar,
            'count' => $documents->count(),
            'data' => DocumentResource::collection($documents),
        ]);
    }

    public function contracts(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return response()->json(['success' => false, 'message' => 'معرف الموظف غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        $employee = Employee::visibleTo($user)->approvedOnly()->with(['hourlyContractor.contracts.documents'])->where('employee_id', $id)->first();

        if (! $employee) {
            return response()->json(['success' => false, 'message' => 'الموظف غير موجود أو لا تملك صلاحية الاطلاع عليه.'], 404);
        }

        $contracts = $employee->hourlyContractor?->contracts ?? collect();

        return response()->json([
            'success' => true,
            'employee_id' => $id,
            'employee_name' => $employee->full_name_ar,
            'first_contract_date' => $employee->hourlyContractor?->first_contract_date?->toDateString(),
            'job_classification' => $employee->hourlyContractor?->job_classification,
            'count' => $contracts->count(),
            'data' => $contracts->map(fn ($c) => [
                'contract_id' => $c->contract_id,
                'contract_number' => $c->contract_number,
                'wage_system' => $c->wage_system,
                'approved_wage' => $c->approved_wage !== null ? (float) $c->approved_wage : null,
                'weekly_hours' => $c->weekly_hours,
                'contract_start_date' => $c->contract_start_date?->toDateString(),
                'contract_end_date' => $c->contract_end_date?->toDateString(),
                'contract_status' => $c->contract_status,
                'notes' => $c->notes,
                'documents_count' => $c->documents->count(),
            ])->values(),
        ]);
    }

    public function storeContract(StoreContractorContractRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return response()->json(['success' => false, 'message' => 'معرف الموظف غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        if ($user && ! $user->canAccessStaffType('hourly')) {
            return response()->json([
                'success' => false,
                'message' => 'لا تملك صلاحية إدارة عقود المتعاقدين ضمن نطاقك النوعي.',
            ], 403);
        }

        $employee = Employee::visibleTo($user)->approvedOnly()->where('employee_id', $id)->first();

        if (! $employee) {
            return response()->json(['success' => false, 'message' => 'الموظف غير موجود أو لا تملك صلاحية تعديله.'], 404);
        }

        $validated = $request->validated();

        $hourly = HourlyContractor::firstOrCreate(
            ['employee_id' => $employee->employee_id],
            [
                'first_contract_date' => $validated['contract_start_date'],
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ]
        );

        $contract = ContractorContract::create([
            'employee_id' => $employee->employee_id,
            'contract_number' => $validated['contract_number'] ?? null,
            'wage_system' => $validated['wage_system'],
            'approved_wage' => $validated['approved_wage'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'contract_start_date' => $validated['contract_start_date'],
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        if (! $hourly->first_contract_date) {
            $hourly->update(['first_contract_date' => $validated['contract_start_date']]);
        }

        AuditLogService::log('API_CONTRACT_CREATE', 'contractor_contracts', $contract->contract_id, null, $contract->toArray());
        StaffConstants::clearStatsCache();

        return response()->json([
            'success' => true,
            'message' => 'تم إضافة عقد المتعاقد بنجاح.',
            'data' => [
                'contract_id' => $contract->contract_id,
                'contract_number' => $contract->contract_number,
                'wage_system' => $contract->wage_system,
                'approved_wage' => $contract->approved_wage !== null ? (float) $contract->approved_wage : null,
                'weekly_hours' => $contract->weekly_hours,
                'contract_start_date' => $contract->contract_start_date?->toDateString(),
                'contract_end_date' => $contract->contract_end_date?->toDateString(),
                'contract_status' => $contract->contract_status,
                'notes' => $contract->notes,
            ],
        ], 201);
    }
}
