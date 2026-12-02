<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Employee;
use App\Services\ReportMatrixService;
use App\Services\StatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API v1 — الإحصاءات والتقارير
 *
 * GET /api/v1/stats/dashboard         — ملخص لوحة التحكم
 * GET /api/v1/stats/staff-by-unit     — توزيع الكادر على الوحدات
 * GET /api/v1/stats/staff-by-type     — توزيع الكادر حسب التصنيف
 * GET /api/v1/stats/staff-by-rank     — توزيع الكادر حسب الرتبة الأكاديمية
 * GET /api/v1/stats/matrices/{matrix} — مصفوفات وزارة التعليم العالي (eh1..eh9, star1, official)
 */
class ApiStatsController extends Controller
{
    public function __construct(
        private readonly StatisticsService $stats,
        private readonly ReportMatrixService $matrices
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $scopeUnitIds = $user->accessibleUnitIds(); // null for university/system, array of unit + children for faculty/dept
        $allowedStaffTypes = $user->effectiveStaffTypes();
        $dataDomain = (! $user->isSuperAdmin()) ? ($user->data_domain ?? 'all') : 'all';

        $filters = [
            'data_domain' => $dataDomain,
            'allowed_staff_types' => $allowedStaffTypes,
        ];
        if ($scopeUnitIds !== null) {
            $filters['scope_unit_ids'] = $scopeUnitIds;
        }
        if ($request->filled('college_id')) {
            $filters['college_id'] = $request->input('college_id');
        }
        if ($request->filled('rank_id')) {
            $filters['rank_id'] = $request->input('rank_id');
        }

        $summary = $this->stats->getDashboardMetrics(
            filters: $filters,
            forceRefresh: false
        );

        // Return clean JSON summary without Eloquent model collections causing massive serialization if unnecessary, or keep structured scalar/array metrics
        return response()->json([
            'success' => true,
            'data' => [
                'total_employees' => $summary['totalEmployees'] ?? 0,
                'academic_count' => $summary['academicCount'] ?? 0,
                'admin_count' => $summary['adminCount'] ?? 0,
                'contract_count' => $summary['contractCount'] ?? 0,
                'active_duty_count' => $summary['activeDutyCount'] ?? 0,
                'inactive_duty_count' => $summary['inactiveDutyCount'] ?? 0,
                'male_count' => $summary['maleCount'] ?? 0,
                'female_count' => $summary['femaleCount'] ?? 0,
                'total_documents' => $summary['totalDocuments'] ?? 0,
                'total_storage_mb' => $summary['totalStorageMB'] ?? 0,
                'archive_completeness_rate' => $summary['archiveCompletenessRate'] ?? 0,
                'quality_score' => $summary['qualityScore'] ?? 0,
                'total_decisions' => $summary['totalDecisions'] ?? 0,
                'ranks_distribution' => $summary['ranksDistribution'] ?? [],
                'qualifications_distribution' => $summary['qualificationsDistribution'] ?? [],
                'colleges_stats' => $summary['collegesStats'] ?? [],
            ],
        ]);
    }

    public function staffByUnit(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $visibleEmployeesSubquery = Employee::visibleTo($user)
            ->select('employees.employee_id')
            ->toBase();

        $data = DB::table('employee_organizational_units as eou')
            ->join('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
            ->leftJoin('unit_types as ut', 'ou.unit_type_id', '=', 'ut.unit_type_id')
            ->whereIn('eou.employee_id', $visibleEmployeesSubquery)
            ->whereNull('eou.end_date')
            ->where('eou.is_primary_unit', true)
            ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar', 'ou.unit_type_id', 'ut.type_code', 'ut.type_name_ar')
            ->selectRaw('ou.organizational_unit_id, ou.unit_name_ar, ou.unit_type_id, ut.type_code as unit_type, ut.type_name_ar as unit_type_name, COUNT(*) as employee_count')
            ->orderByDesc('employee_count')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function staffByType(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $distinctTotal = Employee::visibleTo($user)->count();

        if ($distinctTotal === 0) {
            return response()->json([
                'success' => true,
                'data' => [
                    ['type' => 'academic',       'type_label' => 'أكاديمي',        'count' => 0],
                    ['type' => 'administrative', 'type_label' => 'إداري',          'count' => 0],
                    ['type' => 'hourly',         'type_label' => 'متعاقد بالساعة', 'count' => 0],
                    ['type' => 'total',          'type_label' => 'الإجمالي الفعلي', 'count' => 0],
                ],
            ]);
        }

        $visibleSubquery = fn () => Employee::visibleTo($user)
            ->select('employees.employee_id')
            ->toBase();

        $academic = DB::table('academic_staff')->whereIn('employee_id', $visibleSubquery())->count();
        $administrative = DB::table('administrative_staff')->whereIn('employee_id', $visibleSubquery())->count();
        $hourly = DB::table('hourly_contractors')->whereIn('employee_id', $visibleSubquery())->count();

        return response()->json([
            'success' => true,
            'data' => [
                ['type' => 'academic',       'type_label' => 'أكاديمي',         'count' => $academic],
                ['type' => 'administrative', 'type_label' => 'إداري',           'count' => $administrative],
                ['type' => 'hourly',         'type_label' => 'متعاقد بالساعة',  'count' => $hourly],
                ['type' => 'total',          'type_label' => 'الإجمالي الفعلي', 'count' => $distinctTotal],
            ],
        ]);
    }

    public function staffByRank(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $visibleEmployeesSubquery = Employee::visibleTo($user)
            ->select('employees.employee_id')
            ->toBase();

        $data = DB::table('academic_rank_histories as arh')
            ->join('academic_ranks as ar', 'arh.academic_rank_id', '=', 'ar.academic_rank_id')
            ->whereIn('arh.employee_id', $visibleEmployeesSubquery)
            ->whereNull('arh.end_date')
            ->where('arh.is_current', true)
            ->groupBy('ar.academic_rank_id', 'ar.rank_name_ar', 'ar.rank_order')
            ->selectRaw('ar.academic_rank_id, ar.rank_name_ar, ar.rank_order, COUNT(*) as employee_count')
            ->orderBy('ar.rank_order')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function matrix(Request $request, string $matrix): JsonResponse
    {
        $user = AppUser::current($request);
        $scopeUnitIds = $user->accessibleUnitIds();
        $allowedStaffTypes = $user->effectiveStaffTypes();
        $dataDomain = (! $user->isSuperAdmin()) ? ($user->data_domain ?? 'all') : 'all';
        $code = strtolower(trim($matrix));

        $data = match ($code) {
            'eh1' => $this->matrices->getMatrixEh1($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh2' => $this->matrices->getMatrixEh2($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh3' => $this->matrices->getMatrixEh3($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh4' => $this->matrices->getMatrixEh4($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh5' => $this->matrices->getMatrixEh5($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh6' => $this->matrices->getMatrixEh6($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh7' => $this->matrices->getMatrixEh7($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh8' => $this->matrices->getMatrixEh8($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'eh9' => $this->matrices->getMatrixEh9($scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'star1' => $this->matrices->getSummaryStar1($request->input('college_id'), $scopeUnitIds, $allowedStaffTypes, $dataDomain),
            'official' => $this->stats->computeOfficialMatrices($request->input('college_id'), $scopeUnitIds, $allowedStaffTypes, $dataDomain),
            default => null,
        };

        if ($data === null) {
            return response()->json([
                'success' => false,
                'message' => 'رمز المصفوفة غير مدعوم. الرموز المتاحة: eh1..eh9, star1, official.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'matrix' => $code,
            'data' => $data,
        ]);
    }
}
