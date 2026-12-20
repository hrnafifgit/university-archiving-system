<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\Employee;
use App\Models\EmployeeUnitAssignment;
use App\Models\OrganizationalUnit;
use App\Support\StaffConstants;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * محرك قياس اكتمال الأرشيف الرقمي ومصفوفة الوثائق المفقودة لكل كادر ووحدة تنظيمية.
 */
class ArchiveComplianceService
{
    public const PILLARS = [
        'personal_id' => 'الهوية / الجواز',
        'photo' => 'الصورة الشخصية',
        'qualification_doc' => 'شهادة المؤهل',
        'decision_doc' => 'قرار التعيين / الإداري',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   summary: array<string, int|float>,
     *   unit_breakdown: array<int, array<string, mixed>>,
     *   rows: array<int, array<string, mixed>>,
     *   paginator: LengthAwarePaginator
     * }
     */
    public function analyzeSingleEmployee(Employee $employee, ?AppUser $viewer = null): array
    {
        $docs = $this->loadBatchedDocuments([(string) $employee->employee_id], $viewer);

        return $this->evaluateEmployeeDocs($docs[(string) $employee->employee_id] ?? []);
    }

    public function analyze(?AppUser $user, array $filters = [], int $perPage = 25, bool $paginate = true): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $cacheFilters = $filters;
        unset($cacheFilters['page']);
        $version = (int) Cache::get('uas_stats_version', 1);
        $cacheKey = 'uas_v'.$version.'_archive_comp_'.md5(json_encode([
            $user?->user_id,
            $user?->scope_level,
            $user?->scope_unit_id,
            $user?->data_domain,
            $user?->effectiveStaffTypes(),
            $cacheFilters,
        ]));

        $computed = Cache::remember($cacheKey, 180, function () use ($user, $filters) {
            return $this->computeComplianceDataset($user, $filters);
        });

        $allRows = $computed['all_rows'];
        $allIds = array_column($allRows, 'employee_id');
        if (! empty($allIds)) {
            $staffLabels = $this->loadBatchedStaffTypeLabels($allIds);
            foreach ($allRows as &$rowItem) {
                $rowItem['staff_type_label'] = $staffLabels[$rowItem['employee_id']] ?? 'غير محدد';
            }
            unset($rowItem);
        }

        $offset = ($page - 1) * $perPage;
        $items = $paginate ? array_slice($allRows, $offset, $perPage) : $allRows;

        $paginator = new LengthAwarePaginator(
            $items,
            count($allRows),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return [
            'summary' => $computed['summary'],
            'unit_breakdown' => $computed['unit_breakdown'],
            'rows' => $allRows,
            'paginator' => $paginator,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, int>, unit_breakdown: array<int, array<string, mixed>>, all_rows: array<int, array<string, mixed>>}
     */
    private function computeComplianceDataset(?AppUser $user, array $filters): array
    {
        // تحميل كافة الوحدات التنظيمية (بغض النظر عن is_active للوحدات الوسيطة) لضمان تتبع الجذر التنظيمي
        $units = OrganizationalUnit::with('unitType:unit_type_id,type_name_ar,scope_level,is_top_branch')
            ->get([
                'organizational_unit_id',
                'parent_unit_id',
                'unit_name_ar',
                'unit_type_id',
            ])->keyBy('organizational_unit_id');
        $childrenMap = ReferenceCacheService::orgChildrenMap();

        $baseQuery = Employee::visibleTo($user)->approvedOnly();

        if (! empty($filters['search'])) {
            $baseQuery->search((string) $filters['search'], false);
        }

        if (! empty($filters['staff_type'])) {
            $baseQuery->ofStaffTypeFilter((string) $filters['staff_type']);
        }

        if (! empty($filters['unit_id'])) {
            $descendantUnitIds = $this->collectDescendantUnitIds((string) $filters['unit_id'], $childrenMap);
            $baseQuery->whereHas('unitAssignments', function ($q) use ($descendantUnitIds) {
                $q->whereIn('organizational_unit_id', $descendantUnitIds)
                    ->where('is_primary_unit', true)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('employee_organizational_units', 'employee_organizational_units.employee_id'));
            });
        }

        $employees = $baseQuery
            ->orderBy('full_name_ar')
            ->get([
                'employees.employee_id',
                'employees.employee_number',
                'employees.full_name_ar',
            ]);

        $employeeIds = $employees->pluck('employee_id')->all();
        $docsByEmployee = $this->loadBatchedDocuments($employeeIds, $user);
        $unitIdByEmployee = $this->loadBatchedPrimaryUnitIds($employeeIds);

        $allRows = [];
        $unitBuckets = [];
        $totalComplete = 0;
        $totalPartial = 0;
        $totalEmpty = 0;
        $totalPctSum = 0;
        $totalScannedDocs = 0;
        $totalPaperOnlyDocs = 0;

        foreach ($employees as $emp) {
            $empDocs = $docsByEmployee[$emp->employee_id] ?? [];
            $evaluated = $this->evaluateEmployeeDocs($empDocs);

            $unitId = $unitIdByEmployee[$emp->employee_id] ?? null;
            $unit = $unitId ? $units->get($unitId) : null;
            $topUnit = $this->resolveTopLevelUnit($unit, $units);
            $unitKey = $topUnit?->organizational_unit_id ?? ($unit?->organizational_unit_id ?? '_unassigned');
            $unitName = $topUnit?->unit_name_ar ?? ($unit?->unit_name_ar ?? 'غير منسب لوحدة');
            $subUnitName = ($unit && $topUnit && $unit->organizational_unit_id !== $topUnit->organizational_unit_id)
                ? $unit->unit_name_ar
                : null;

            if (! isset($unitBuckets[$unitKey])) {
                $unitBuckets[$unitKey] = [
                    'unit_id' => $unitKey === '_unassigned' ? null : $unitKey,
                    'unit_name' => $unitName,
                    'employees_count' => 0,
                    'complete_count' => 0,
                    'partial_count' => 0,
                    'empty_count' => 0,
                    'pct_sum' => 0,
                ];
            }

            $unitBuckets[$unitKey]['employees_count']++;
            $unitBuckets[$unitKey]['pct_sum'] += $evaluated['completion_pct'];

            if ($evaluated['status'] === 'complete') {
                $totalComplete++;
                $unitBuckets[$unitKey]['complete_count']++;
            } elseif ($evaluated['status'] === 'empty') {
                $totalEmpty++;
                $unitBuckets[$unitKey]['empty_count']++;
            } else {
                $totalPartial++;
                $unitBuckets[$unitKey]['partial_count']++;
            }

            $totalPctSum += $evaluated['completion_pct'];
            $totalScannedDocs += $evaluated['scanned_docs_count'];
            $totalPaperOnlyDocs += $evaluated['paper_only_docs_count'];

            $row = [
                'employee_id' => $emp->employee_id,
                'employee_number' => $emp->employee_number,
                'full_name_ar' => $emp->full_name_ar,
                'staff_type_label' => 'غير محدد',
                'unit_name' => $unitName,
                'sub_unit_name' => $subUnitName,
                'pillars' => $evaluated['pillars'],
                'scanned_pillars' => $evaluated['scanned_pillars'],
                'total_pillars' => count(self::PILLARS),
                'completion_pct' => $evaluated['completion_pct'],
                'status' => $evaluated['status'],
                'docs_count' => $evaluated['docs_count'],
                'paper_only_count' => $evaluated['paper_only_docs_count'],
                'missing_labels' => $evaluated['missing_labels'],
            ];

            $statusFilter = $filters['status'] ?? null;
            $matchesStatus = match ($statusFilter) {
                'complete' => $row['status'] === 'complete',
                'partial' => $row['status'] === 'partial',
                'empty' => $row['status'] === 'empty',
                'incomplete' => $row['status'] !== 'complete',
                default => true,
            };

            if ($matchesStatus) {
                $allRows[] = $row;
            }
        }

        $unitBreakdown = array_values(array_map(function (array $bucket): array {
            $count = max(1, $bucket['employees_count']);

            return [
                'unit_id' => $bucket['unit_id'],
                'unit_name' => $bucket['unit_name'],
                'employees_count' => $bucket['employees_count'],
                'complete_count' => $bucket['complete_count'],
                'partial_count' => $bucket['partial_count'],
                'empty_count' => $bucket['empty_count'],
                'avg_completion_pct' => (int) round($bucket['pct_sum'] / $count),
            ];
        }, $unitBuckets));

        usort($unitBreakdown, fn (array $a, array $b) => [$a['avg_completion_pct'], $b['employees_count']] <=> [$b['avg_completion_pct'], $a['employees_count']]);

        $totalEmployees = $employees->count();
        $summary = [
            'total_employees' => $totalEmployees,
            'filtered_employees' => count($allRows),
            'complete_count' => $totalComplete,
            'partial_count' => $totalPartial,
            'empty_count' => $totalEmpty,
            'avg_completion_pct' => $totalEmployees > 0 ? (int) round($totalPctSum / $totalEmployees) : 0,
            'scanned_docs_count' => $totalScannedDocs,
            'paper_only_docs_count' => $totalPaperOnlyDocs,
        ];

        return [
            'summary' => $summary,
            'unit_breakdown' => $unitBreakdown,
            'all_rows' => $allRows,
        ];
    }

    /**
     * @param  array<int, string>  $employeeIds
     * @return array<string, array<int, object>>
     */
    private function loadBatchedDocuments(array $employeeIds, ?AppUser $viewer = null): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $canViewConfidential = $viewer?->canViewConfidentialDocuments() ?? false;
        $viewerEmployeeId = $viewer?->employee_id;

        $grouped = [];
        foreach (array_chunk($employeeIds, 2000) as $chunk) {
            $docs = DB::table('documents')
                ->where('documents.is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('documents.decision_id')
                        ->orWhereExists(function ($related): void {
                            $related->select(DB::raw(1))
                                ->from('employee_decisions as active_decision')
                                ->whereColumn('active_decision.decision_id', 'documents.decision_id')
                                ->where('active_decision.is_active', true)
                                ->whereExists(function ($member): void {
                                    $member->select(DB::raw(1))
                                        ->from('employee_decision_members as active_member')
                                        ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_member.employee_id')
                                        ->whereColumn('active_member.decision_id', 'active_decision.decision_id')
                                        ->where('active_employee.is_active', true);
                                });
                        });
                })
                ->where(function ($query): void {
                    $query->whereNull('documents.contract_id')
                        ->orWhereExists(function ($related): void {
                            $related->select(DB::raw(1))
                                ->from('contractor_contracts as active_contract')
                                ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_contract.employee_id')
                                ->whereColumn('active_contract.contract_id', 'documents.contract_id')
                                ->where('active_employee.is_active', true);
                        });
                })
                ->where(function ($query): void {
                    $query->whereNull('documents.qualification_id')
                        ->orWhereExists(function ($related): void {
                            $related->select(DB::raw(1))
                                ->from('employee_qualifications as active_qualification')
                                ->join('employees as active_employee', 'active_employee.employee_id', '=', 'active_qualification.employee_id')
                                ->whereColumn('active_qualification.qualification_id', 'documents.qualification_id')
                                ->where('active_employee.is_active', true);
                        });
                })
                ->leftJoin('document_types', 'documents.document_type_id', '=', 'document_types.document_type_id')
                ->leftJoin('document_versions', function ($join) {
                    $join->on('documents.document_id', '=', 'document_versions.document_id')
                        ->whereRaw('document_versions.version_number = (SELECT MAX(dv2.version_number) FROM document_versions dv2 WHERE dv2.document_id = documents.document_id)');
                })
                ->whereIn('documents.employee_id', $chunk)
                ->when(! $canViewConfidential, function ($q) use ($viewerEmployeeId): void {
                    $q->where(function ($sub) use ($viewerEmployeeId): void {
                        $sub->where('documents.is_confidential', false);
                        if (! empty($viewerEmployeeId)) {
                            $sub->orWhere('documents.employee_id', $viewerEmployeeId);
                        }
                    });
                })
                ->select([
                    'documents.employee_id',
                    'documents.qualification_id',
                    'documents.decision_id',
                    'documents.document_title',
                    'document_types.type_name_ar',
                    'document_types.applies_to',
                    'document_types.is_required_by_default',
                    'document_versions.storage_key',
                ])
                ->get();

            foreach ($docs as $doc) {
                $grouped[(string) $doc->employee_id][] = $doc;
            }
        }

        return $grouped;
    }

    /**
     * @param  array<int, string>  $employeeIds
     * @return array<string, string>
     */
    private function loadBatchedPrimaryUnitIds(array $employeeIds): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $unitByEmployee = [];
        foreach (array_chunk($employeeIds, 2000) as $chunk) {
            $assignments = DB::table('employee_organizational_units')
                ->whereIn('employee_id', $chunk)
                ->where('is_primary_unit', true)
                ->orderByDesc('start_date')
                ->get(['employee_id', 'organizational_unit_id']);

            foreach ($assignments as $row) {
                $empId = (string) $row->employee_id;
                if (! isset($unitByEmployee[$empId])) {
                    $unitByEmployee[$empId] = (string) $row->organizational_unit_id;
                }
            }
        }

        return $unitByEmployee;
    }

    /**
     * @param  array<int, string>  $employeeIds
     * @return array<string, string>
     */
    private function loadBatchedStaffTypeLabels(array $employeeIds): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $academic = [];
        $admin = [];
        $hourly = [];

        foreach (array_chunk($employeeIds, 2000) as $chunk) {
            foreach (DB::table('academic_staff')->whereIn('employee_id', $chunk)->pluck('employee_id') as $id) {
                $academic[(string) $id] = true;
            }
            foreach (DB::table('administrative_staff')->whereIn('employee_id', $chunk)->pluck('employee_id') as $id) {
                $admin[(string) $id] = true;
            }
            foreach (DB::table('hourly_contractors')->whereIn('employee_id', $chunk)->pluck('job_classification', 'employee_id') as $id => $class) {
                $hourly[(string) $id] = (string) ($class ?? 'administrative');
            }
        }

        $labels = [];
        foreach ($employeeIds as $empId) {
            if (isset($academic[$empId])) {
                $labels[$empId] = 'أكاديمي';
            } elseif (isset($admin[$empId])) {
                $labels[$empId] = 'إداري';
            } elseif (isset($hourly[$empId])) {
                $labels[$empId] = StaffConstants::normalizeHourlyClassification($hourly[$empId]) === 'academic'
                    ? 'متعاقد أكاديمي'
                    : 'متعاقد إداري';
            } else {
                $labels[$empId] = 'غير محدد';
            }
        }

        return $labels;
    }

    /**
     * @param  array<int, object>  $docs
     * @return array<string, mixed>
     */
    private function evaluateEmployeeDocs(array $docs): array
    {
        $pillars = array_fill_keys(array_keys(self::PILLARS), 'missing');
        $scannedDocs = 0;
        $paperOnlyDocs = 0;

        foreach ($docs as $doc) {
            $hasScan = ! empty($doc->storage_key);
            if ($hasScan) {
                $scannedDocs++;
            } else {
                $paperOnlyDocs++;
            }

            $typeName = (string) ($doc->type_name_ar ?? '');
            $appliesTo = strtolower((string) ($doc->applies_to ?? ''));
            $title = (string) ($doc->document_title ?? '');
            $state = $hasScan ? 'scanned' : 'paper_only';

            if (str_contains($typeName, 'صورة') || str_contains($title, 'صورة شخصية')) {
                $pillars['photo'] = $this->upgradeState($pillars['photo'], $state);
            }

            if (str_contains($typeName, 'هوية')
                || str_contains($typeName, 'بطاقة')
                || str_contains($typeName, 'جواز')
                || ($appliesTo === 'employee' && ! str_contains($typeName, 'صورة') && ! str_contains($typeName, 'سيرة ذاتية') && ! empty($doc->is_required_by_default))
                || str_contains($title, 'هوية')
                || str_contains($title, 'بطاقة')
                || str_contains($title, 'جواز')) {
                $pillars['personal_id'] = $this->upgradeState($pillars['personal_id'], $state);
            }

            if (! empty($doc->qualification_id)
                || str_contains($typeName, 'شهادة')
                || str_contains($typeName, 'مؤهل')
                || $appliesTo === 'qualification') {
                $pillars['qualification_doc'] = $this->upgradeState($pillars['qualification_doc'], $state);
            }

            if (! empty($doc->decision_id)
                || str_contains($typeName, 'قرار')
                || $appliesTo === 'decision') {
                $pillars['decision_doc'] = $this->upgradeState($pillars['decision_doc'], $state);
            }
        }

        $scannedCount = 0;
        $presentCount = 0;
        $missingLabels = [];

        foreach ($pillars as $key => $st) {
            if ($st === 'scanned') {
                $scannedCount++;
                $presentCount++;
            } elseif ($st === 'paper_only') {
                $presentCount++;
                $missingLabels[] = self::PILLARS[$key].' (ورقي)';
            } else {
                $missingLabels[] = self::PILLARS[$key];
            }
        }

        $total = count(self::PILLARS);
        $completionPct = (int) round(($scannedCount / $total) * 100);
        $status = match (true) {
            $scannedCount === $total => 'complete',
            $presentCount === 0 && count($docs) === 0 => 'empty',
            default => 'partial',
        };

        return [
            'pillars' => $pillars,
            'scanned_pillars' => $scannedCount,
            'completion_pct' => $completionPct,
            'status' => $status,
            'docs_count' => count($docs),
            'scanned_docs_count' => $scannedDocs,
            'paper_only_docs_count' => $paperOnlyDocs,
            'missing_labels' => $missingLabels,
        ];
    }

    private function upgradeState(string $current, string $incoming): string
    {
        if ($current === 'scanned' || $incoming === 'scanned') {
            return 'scanned';
        }
        if ($current === 'paper_only' || $incoming === 'paper_only') {
            return 'paper_only';
        }

        return 'missing';
    }

    /**
     * @param  array<string, list<string>>  $childrenMap
     * @return list<string>
     */
    private function collectDescendantUnitIds(string $rootUnitId, array $childrenMap): array
    {
        $result = [$rootUnitId];
        $queue = [$rootUnitId];

        while (! empty($queue)) {
            $curr = array_shift($queue);
            foreach ($childrenMap[$curr] ?? [] as $childId) {
                if (! in_array($childId, $result, true)) {
                    $result[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $result;
    }

    private function resolveTopLevelUnit(?OrganizationalUnit $unit, Collection $unitsById): ?OrganizationalUnit
    {
        if (! $unit) {
            return null;
        }

        $cursor = $unitsById->get($unit->organizational_unit_id) ?? $unit;
        $depth = 0;

        while ($cursor && $cursor->parent_unit_id && $depth < 6) {
            $parent = $unitsById->get($cursor->parent_unit_id);
            if (! $parent || $parent->unit_type === 'university' || $parent->parent_unit_id === null) {
                break;
            }
            $cursor = $parent;
            $depth++;
        }

        return $cursor;
    }
}
