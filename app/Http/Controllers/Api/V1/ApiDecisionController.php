<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DecisionResource;
use App\Models\AppUser;
use App\Models\DecisionType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Support\StaffConstants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * API v1 — القرارات الإدارية
 *
 * GET /api/v1/decisions      — قائمة القرارات (مع تصفية)
 * GET /api/v1/decisions/{id} — تفاصيل قرار
 */
class ApiDecisionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $perPage = max(1, min((int) $request->input('per_page', 25), 100));

        $query = EmployeeDecision::with(['type', 'employee', 'employees'])
            ->visibleTo($user)
            ->orderByDesc('issue_date');

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $query->where(function ($q) use ($s) {
                ArabicSearchService::whereIdentifierMatch($q, 'decision_number', $s, 'where');
                ArabicSearchService::whereIdentifierMatch($q, 'annual_number', $s, 'or');
                ArabicSearchService::whereNormalizedMatch($q, 'statement', $s, true, 'or');
                ArabicSearchService::whereNormalizedMatch($q, 'notes', $s, true, 'or');
                $q->orWhereHas('employee', fn ($eq) => $eq->search($s, false))
                    ->orWhereHas('employees', fn ($eq) => $eq->search($s, false));
            });
        }

        if ($request->filled('decision_type_id')) {
            $query->where('decision_type_id', $request->input('decision_type_id'));
        }

        if ($request->filled('decision_year') && is_numeric($request->input('decision_year'))) {
            $query->where('decision_year', (int) $request->input('decision_year'));
        }

        if ($request->filled('employee_id') && Str::isUuid((string) $request->input('employee_id'))) {
            $empId = $request->input('employee_id');
            $query->where(fn ($q) => $q->where('employee_id', $empId)->orWhereHas('employees', fn ($e) => $e->where('employees.employee_id', $empId)));
        }

        if ($request->filled('from_date')) {
            $query->where('issue_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->where('issue_date', '<=', $request->input('to_date'));
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => DecisionResource::collection($paginator->items()),
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return response()->json(['success' => false, 'message' => 'معرف القرار غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        $decision = EmployeeDecision::with(['type', 'employee', 'employees'])
            ->visibleTo($user)
            ->where('decision_id', $id)
            ->first();

        if (! $decision) {
            return response()->json(['success' => false, 'message' => 'القرار غير موجود أو لا تملك صلاحية الاطلاع عليه.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new DecisionResource($decision),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = AppUser::current($request);

        $validated = $request->validate([
            'employee_id' => 'required_without:employee_ids|nullable|uuid|exists:employees,employee_id',
            'employee_ids' => 'nullable|array|min:1',
            'employee_ids.*' => 'uuid|exists:employees,employee_id',
            'decision_type_id' => 'required|exists:decision_types,decision_type_id',
            'decision_number' => 'nullable|string|max:100',
            'annual_number' => 'nullable|string|max:60',
            'decision_year' => 'nullable|integer|min:1950|max:2100',
            'issue_date' => 'required|date',
            'effective_start_date' => 'required|date',
            'effective_end_date' => 'nullable|date|after_or_equal:effective_start_date',
            'is_valid' => 'nullable|boolean',
            'statement' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
            'decision_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ]);

        $memberIds = collect($validated['employee_ids'] ?? [])
            ->when(! empty($validated['employee_id']), fn ($c) => $c->prepend($validated['employee_id']))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $members = Employee::whereIn('employee_id', $memberIds)->get();
        foreach ($members as $member) {
            if (! $user || ! $user->canAccessEmployee($member)) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بإصدار قرار إداري لكادر خارج نطاق وحدتك الإدارية.',
                ], 403);
            }
        }
        $employee = $members->first();

        $decType = DecisionType::find($validated['decision_type_id']);
        if ($decType && $decType->requires_end_date && empty($validated['effective_end_date'])) {
            return response()->json([
                'success' => false,
                'message' => 'هذا النوع من القرارات الإدارية يتطلب تحديد تاريخ انتهاء.',
                'errors' => ['effective_end_date' => ['هذا النوع من القرارات الإدارية يتطلب تحديد تاريخ انتهاء.']],
            ], 422);
        }

        $decision = DB::transaction(function () use ($validated, $employee, $memberIds, $request) {
            $generated = EmployeeDecision::resolveNumbering(
                $validated['decision_number'] ?? null,
                $validated['annual_number'] ?? null,
                isset($validated['decision_year']) ? (int) $validated['decision_year'] : null,
                $validated['issue_date'] ?? null
            );

            $decision = EmployeeDecision::create([
                'employee_id' => $employee?->employee_id,
                'decision_type_id' => $validated['decision_type_id'],
                'decision_number' => $generated['decision_number'],
                'annual_number' => $generated['annual_number'],
                'decision_year' => $generated['decision_year'],
                'issue_date' => $validated['issue_date'],
                'effective_start_date' => $validated['effective_start_date'],
                'effective_end_date' => $validated['effective_end_date'] ?? null,
                'is_valid' => $request->has('is_valid') ? $request->boolean('is_valid') : true,
                'statement' => $validated['statement'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'created_at' => now(),
            ]);

            $decision->employees()->sync($memberIds);

            if ($request->hasFile('decision_file')) {
                DocumentStorageService::storeDecisionDocument($decision, $request->file('decision_file'));
            }

            return $decision;
        });

        AuditLogService::log('API_DECISION_CREATE', 'employee_decisions', $decision->decision_id, null, [
            'decision_number' => $decision->decision_number,
            'employee_id' => $decision->employee_id,
        ]);
        StaffConstants::clearStatsCache();

        $decision->load(['type', 'employee', 'employees']);

        return response()->json([
            'success' => true,
            'message' => 'تم إصدار القرار الإداري بنجاح عبر API.',
            'data' => new DecisionResource($decision),
        ], 201);
    }

    private function nextAnnualNumberForYear(int $year): int
    {
        $numbers = EmployeeDecision::where('decision_year', $year)
            ->whereNotNull('annual_number')
            ->pluck('annual_number');

        $max = 0;
        foreach ($numbers as $num) {
            if (preg_match('/^\d+$/', trim((string) $num))) {
                $max = max($max, (int) $num);
            }
        }

        return $max + 1;
    }
}
