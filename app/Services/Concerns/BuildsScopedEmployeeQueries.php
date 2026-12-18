<?php

namespace App\Services\Concerns;

use App\Support\StaffConstants;
use Illuminate\Support\Facades\DB;

trait BuildsScopedEmployeeQueries
{
    public function hasCategoryRestriction(array $allowedStaffTypes, string $dataDomain = 'all'): bool
    {
        if (in_array($dataDomain, ['dispatched', 'contractor', 'academic_and_contractor'], true)) {
            return true;
        }

        $normalized = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);

        return ! in_array('all', $normalized, true);
    }

    /**
     * ظٹظˆط²ط¹ ط§ظ„ظ…ظˆط¸ظپظٹظ† ظپظٹ ظپط¦ط§طھ طھطµظ†ظٹظپ ط­طµط±ظٹط© ظ„ط§ طھطھط¯ط§ط®ظ„ ظˆظپظ‚ ظ‚ط§ط¹ط¯ط© Disjoint + Total ISA (ط£ظƒط§ط¯ظٹظ…ظٹ / ط¥ط¯ط§ط±ظٹ / ظ…طھط¹ط§ظ‚ط¯).
     */
    public function getExclusiveStaffCategoryCounts(
        ?array $unitIds,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        ?string $rankId = null,
        ?string $employeeId = null
    ): array {
        $query = $this->buildScopedEmployeeQuery($unitIds, $allowedStaffTypes, $dataDomain, $rankId);

        if ($employeeId) {
            $query->where('e.employee_id', $employeeId);
        }

        $row = $query->selectRaw('
            COUNT(DISTINCT e.employee_id) as total_employees,
            COUNT(DISTINCT CASE WHEN acs.employee_id IS NOT NULL
                AND adm.employee_id IS NULL
                AND hrc.employee_id IS NULL THEN e.employee_id END) as academic_only,
            COUNT(DISTINCT CASE WHEN adm.employee_id IS NOT NULL
                AND acs.employee_id IS NULL
                AND hrc.employee_id IS NULL THEN e.employee_id END) as administrative_only,
            COUNT(DISTINCT CASE WHEN hrc.employee_id IS NOT NULL
                AND acs.employee_id IS NULL
                AND adm.employee_id IS NULL THEN e.employee_id END) as contractor_only,
            COUNT(DISTINCT CASE WHEN hrc.employee_id IS NOT NULL
                AND '.StaffConstants::hourlyAcademicSqlCondition('hrc').'
                THEN e.employee_id END) as contractor_academic,
            COUNT(DISTINCT CASE WHEN hrc.employee_id IS NOT NULL
                AND NOT ('.StaffConstants::hourlyAcademicSqlCondition('hrc').')
                THEN e.employee_id END) as contractor_administrative,
            0 as dual_noted,
            COUNT(DISTINCT CASE WHEN acs.employee_id IS NULL
                AND adm.employee_id IS NULL
                AND hrc.employee_id IS NULL THEN e.employee_id END) as unspecified
        ')->first();

        $academicOnly = (int) ($row->academic_only ?? 0);
        $adminOnly = (int) ($row->administrative_only ?? 0);
        $contractorOnly = (int) ($row->contractor_only ?? 0);
        $contractorAcademic = (int) ($row->contractor_academic ?? 0);
        $contractorAdmin = (int) ($row->contractor_administrative ?? 0);

        return [
            'academic_only' => $academicOnly,
            'administrative_only' => $adminOnly,
            'contractor_only' => $contractorOnly,
            'contractor_academic' => $contractorAcademic,
            'contractor_administrative' => $contractorAdmin,
            'dual_noted' => (int) ($row->dual_noted ?? 0),
            'academic_administrative' => 0,
            'academic_contractor' => 0,
            'administrative_contractor' => 0,
            'academic_administrative_contractor' => 0,
            'unspecified' => (int) ($row->unspecified ?? 0),
            'multiple' => 0,
            'academic' => $academicOnly + $contractorAcademic,
            'administrative' => $adminOnly + $contractorAdmin,
            'contractor' => $contractorOnly,
            'total' => (int) ($row->total_employees ?? 0),
        ];
    }

    /**
     * ط£ط¹ط¯ط§ط¯ ط¨ط·ط§ظ‚ط§طھ ظ„ظˆط­ط© ط§ظ„ظ…ط¤ط´ط±ط§طھ ظ„ظ„ظƒظˆط§ط¯ط± ط§ظ„ظ…ط¹طھظ…ط¯ط© ط¶ظ…ظ† ط§ظ„ظ†ط·ط§ظ‚ ظˆط§ظ„طµظ„ط§ط­ظٹط§طھ ظˆط¨ط­طµط± ط؛ظٹط± ظ…طھط¯ط§ط®ظ„ (ط£ظƒط§ط¯ظٹظ…ظٹ / ط¥ط¯ط§ط±ظٹ / ظ…طھط¹ط§ظ‚ط¯).
     */
    public function getDashboardStaffCounts(
        ?array $unitIds,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        ?string $rankId = null
    ): array {
        $query = $this->buildScopedEmployeeQuery($unitIds, $allowedStaffTypes, $dataDomain, $rankId, true);
        $staffTypes = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);
        $canAcademic = in_array('all', $staffTypes, true) || in_array('academic', $staffTypes, true);
        $canAdmin = in_array('all', $staffTypes, true) || in_array('administrative', $staffTypes, true);

        $academicCondition = $canAcademic ? 'acs.employee_id IS NOT NULL' : '1 = 0';
        $administrativeCondition = $canAdmin ? 'adm.employee_id IS NOT NULL' : '1 = 0';

        $contractorCondition = match (true) {
            $canAcademic && $canAdmin => 'hrc.employee_id IS NOT NULL',
            $canAcademic => 'hrc.employee_id IS NOT NULL AND '.StaffConstants::hourlyAcademicSqlCondition('hrc'),
            $canAdmin => 'hrc.employee_id IS NOT NULL AND NOT ('.StaffConstants::hourlyAcademicSqlCondition('hrc').')',
            default => '1 = 0',
        };

        $retiredOrInactive = $this->inactiveOrRetiredCondition();

        $row = $query->selectRaw("
            COUNT(DISTINCT e.employee_id) as total_employees,
            COUNT(DISTINCT CASE WHEN {$academicCondition} THEN e.employee_id END) as academic_count,
            COUNT(DISTINCT CASE WHEN {$administrativeCondition} THEN e.employee_id END) as admin_count,
            COUNT(DISTINCT CASE WHEN {$contractorCondition} THEN e.employee_id END) as contract_count,
            0 as dual_noted_count,
            COUNT(DISTINCT CASE WHEN {$retiredOrInactive} THEN e.employee_id END) as inactive_count,
            COUNT(DISTINCT CASE WHEN {$academicCondition} AND {$retiredOrInactive} THEN e.employee_id END) as academic_inactive_count,
            COUNT(DISTINCT CASE WHEN {$administrativeCondition} AND {$retiredOrInactive} THEN e.employee_id END) as admin_inactive_count,
            COUNT(DISTINCT CASE WHEN {$contractorCondition} AND {$retiredOrInactive} THEN e.employee_id END) as contract_inactive_count
        ")->first();

        return [
            'total' => (int) ($row->total_employees ?? 0),
            'academic' => (int) ($row->academic_count ?? 0),
            'admin' => (int) ($row->admin_count ?? 0),
            'contract' => (int) ($row->contract_count ?? 0),
            'multiple' => 0,
            'dual_noted' => (int) ($row->dual_noted_count ?? 0),
            'inactive' => (int) ($row->inactive_count ?? 0),
            'academic_inactive' => (int) ($row->academic_inactive_count ?? 0),
            'admin_inactive' => (int) ($row->admin_inactive_count ?? 0),
            'contract_inactive' => (int) ($row->contract_inactive_count ?? 0),
            'multiple_inactive' => 0,
        ];
    }

    private function whereEmployeeActiveSql($query, string $empAlias = 'e'): void
    {
        $query->where(function ($activeQ) use ($empAlias) {
            $activeQ->where(function ($nonHourly) use ($empAlias) {
                $nonHourly->whereNotExists(function ($hx) use ($empAlias) {
                    $hx->select(DB::raw(1))
                        ->from('hourly_contractors as hc_chk')
                        ->whereColumn('hc_chk.employee_id', "{$empAlias}.employee_id");
                })->whereExists(function ($q) use ($empAlias) {
                    $q->select(DB::raw(1))
                        ->from('employment_records as er_act')
                        ->join('employment_statuses as es_act', 'es_act.employment_status_id', '=', 'er_act.employment_status_id')
                        ->whereColumn('er_act.employee_id', "{$empAlias}.employee_id")
                        ->whereNull('er_act.end_date')
                        ->whereIn('es_act.status_name_ar', ['موجود', 'على رأس العمل']);
                });
            })->orWhereExists(function ($hcActive) use ($empAlias) {
                $hcActive->select(DB::raw(1))
                    ->from('hourly_contractors as hc_act')
                    ->join('contractor_contracts as cc_act', 'cc_act.employee_id', '=', 'hc_act.employee_id')
                    ->whereColumn('hc_act.employee_id', "{$empAlias}.employee_id")
                    ->where(function ($s) {
                        $s->whereNull('cc_act.contract_start_date')
                            ->orWhereRaw('cc_act.contract_start_date <= CURRENT_DATE');
                    })
                    ->where(function ($e) {
                        $e->whereNull('cc_act.contract_end_date')
                            ->orWhereRaw('cc_act.contract_end_date >= CURRENT_DATE');
                    });
            });
        });
    }

    private function inactiveOrRetiredCondition(string $employeeAlias = 'e', string $employmentStatusAlias = 'es'): string
    {
        return "(1 = 0
            OR (
                NOT EXISTS (SELECT 1 FROM hourly_contractors hc_chk WHERE hc_chk.employee_id = {$employeeAlias}.employee_id)
                AND COALESCE({$employmentStatusAlias}.status_name_ar, '') NOT IN ('موجود', 'على رأس العمل')
            )
            OR (
                EXISTS (SELECT 1 FROM hourly_contractors hc_chk2 WHERE hc_chk2.employee_id = {$employeeAlias}.employee_id)
                AND NOT EXISTS (
                    SELECT 1 FROM contractor_contracts cc_act
                    WHERE cc_act.employee_id = {$employeeAlias}.employee_id
                      AND (cc_act.contract_start_date IS NULL OR cc_act.contract_start_date <= CURRENT_DATE)
                      AND (cc_act.contract_end_date IS NULL OR cc_act.contract_end_date >= CURRENT_DATE)
                )
            )
            OR EXISTS (
                SELECT 1
                FROM employment_records er_retired
                JOIN employment_statuses es_retired
                    ON es_retired.employment_status_id = er_retired.employment_status_id
                WHERE er_retired.employee_id = {$employeeAlias}.employee_id
                    AND es_retired.status_name_ar IN ('بلغ أجل التقاعد', 'متقاعد')
            ))";
    }

    public function buildScopedEmployeeQuery(
        ?array $unitIds,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        ?string $rankId = null,
        bool $includeInactiveRecords = true,
        ?string $selfEmployeeId = null
    ) {
        $query = DB::table('employees as e')
            ->leftJoin('employment_records as er', function ($j) {
                $j->on('e.employee_id', '=', 'er.employee_id')
                    ->where('er.is_primary', '=', true)
                    ->whereNull('er.end_date');
            })
            ->leftJoin('employment_statuses as es', 'er.employment_status_id', '=', 'es.employment_status_id')
            ->leftJoin('job_positions as jp', 'er.job_position_id', '=', 'jp.job_position_id')
            ->leftJoin('academic_staff as acs', 'e.employee_id', '=', 'acs.employee_id')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('acs.employee_id', '=', 'arh.employee_id')
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_n WHERE arh_n.employee_id = arh.employee_id AND arh_n.start_date > arh.start_date)');
            })
            ->leftJoin('administrative_staff as adm', 'e.employee_id', '=', 'adm.employee_id')
            ->leftJoin('hourly_contractors as hrc', 'e.employee_id', '=', 'hrc.employee_id');

        if ($selfEmployeeId !== null) {
            $query->where('e.employee_id', $selfEmployeeId);
            if (! $includeInactiveRecords) {
                $this->applyActiveEmployeeSqlFilter($query, 'e');
            }

            return $query;
        }

        if ($unitIds !== null) {
            if (empty($unitIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereExists(function ($q) use ($unitIds) {
                    $q->select(DB::raw(1))
                        ->from('employee_organizational_units as eou_f')
                        ->whereColumn('eou_f.employee_id', 'e.employee_id')
                        ->whereIn('eou_f.organizational_unit_id', $unitIds)
                        ->where('eou_f.is_primary_unit', true)
                        ->whereNotExists(function ($newer) {
                            $newer->select(DB::raw(1))
                                ->from('employee_organizational_units as eou_o')
                                ->whereColumn('eou_o.employee_id', 'eou_f.employee_id')
                                ->where('eou_o.is_primary_unit', true)
                                ->whereColumn('eou_o.start_date', '>', 'eou_f.start_date');
                        });
                });
            }
        }

        if ($rankId) {
            $query->where('arh.academic_rank_id', $rankId);
        }

        $this->applyCategoryFilterToBuilder($query, $allowedStaffTypes, $dataDomain, 'e', $includeInactiveRecords);

        return $query;
    }

    protected function applyActiveEmployeeSqlFilter($query, string $empAlias = 'e'): void
    {
        $query->where("{$empAlias}.is_active", true)
            ->where(function ($activeQ) use ($empAlias): void {
                $activeQ->where(function ($permQ) use ($empAlias): void {
                    $permQ->whereNotExists(function ($hc) use ($empAlias): void {
                        $hc->select(DB::raw(1))
                            ->from('hourly_contractors as hc_chk')
                            ->whereColumn('hc_chk.employee_id', "{$empAlias}.employee_id");
                    })->whereExists(function ($q) use ($empAlias): void {
                        $q->select(DB::raw(1))
                            ->from('employment_records as er_act')
                            ->join('employment_statuses as es_act', 'es_act.employment_status_id', '=', 'er_act.employment_status_id')
                            ->whereColumn('er_act.employee_id', "{$empAlias}.employee_id")
                            ->whereNull('er_act.end_date')
                            ->whereIn('es_act.status_name_ar', ['موجود', 'على رأس العمل']);
                    });
                })->orWhereExists(function ($hcAct) use ($empAlias): void {
                    $hcAct->select(DB::raw(1))
                        ->from('hourly_contractors as hc_act')
                        ->join('contractor_contracts as cc_act', 'cc_act.employee_id', '=', 'hc_act.employee_id')
                        ->whereColumn('hc_act.employee_id', "{$empAlias}.employee_id")
                        ->where(fn ($s) => $s->whereNull('cc_act.contract_start_date')->orWhereDate('cc_act.contract_start_date', '<=', now()->toDateString()))
                        ->where(fn ($e) => $e->whereNull('cc_act.contract_end_date')->orWhereDate('cc_act.contract_end_date', '>=', now()->toDateString()));
                });
            });
    }

    public function applyCategoryFilterToBuilder(
        $query,
        array $allowedStaffTypes,
        string $dataDomain = 'all',
        string $empAlias = 'e',
        bool $includeInactiveRecords = true
    ): void {
        if ($dataDomain === 'dispatched') {
            if (! $includeInactiveRecords) {
                $this->applyActiveEmployeeSqlFilter($query, $empAlias);
            }
            $query->whereExists(function ($q) use ($empAlias) {
                $q->select(DB::raw(1))
                    ->from('employment_records as er_disp')
                    ->join('employment_statuses as es_disp', 'es_disp.employment_status_id', '=', 'er_disp.employment_status_id')
                    ->whereColumn('er_disp.employee_id', "{$empAlias}.employee_id")
                    ->whereNull('er_disp.end_date')
                    ->where('es_disp.status_name_ar', 'like', 'موفد%');
            });

            return;
        }

        if ($dataDomain === 'contractor') {
            if (! $includeInactiveRecords) {
                $this->applyActiveEmployeeSqlFilter($query, $empAlias);
            }
            $query->whereExists(function ($q) use ($empAlias) {
                $q->select(DB::raw(1))
                    ->from('hourly_contractors as hrc_d')
                    ->whereColumn('hrc_d.employee_id', "{$empAlias}.employee_id");
            });

            return;
        }

        if ($dataDomain === 'academic_and_contractor') {
            if (! $includeInactiveRecords) {
                $this->applyActiveEmployeeSqlFilter($query, $empAlias);
            }
            $query->where(function ($sub) use ($empAlias) {
                $sub->whereExists(function ($s) use ($empAlias) {
                    $s->select(DB::raw(1))
                        ->from('academic_staff as acs_f')
                        ->whereColumn('acs_f.employee_id', "{$empAlias}.employee_id");
                })->orWhereExists(function ($s) use ($empAlias) {
                    $s->select(DB::raw(1))
                        ->from('hourly_contractors as hrc_f')
                        ->whereColumn('hrc_f.employee_id', "{$empAlias}.employee_id");
                });
            });

            return;
        }

        $normalized = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);
        if (empty($normalized)) {
            $query->whereRaw('1 = 0');

            return;
        }

        if (! $includeInactiveRecords) {
            $this->applyActiveEmployeeSqlFilter($query, $empAlias);
        }

        if (in_array('all', $normalized, true)) {
            return;
        }

        $query->where(function ($catQ) use ($normalized, $empAlias) {
            if (in_array('academic', $normalized, true)) {
                $catQ->orWhere(function ($aq) use ($empAlias) {
                    $aq->whereExists(function ($sub) use ($empAlias) {
                        $sub->select(DB::raw(1))
                            ->from('academic_staff as acs_f')
                            ->whereColumn('acs_f.employee_id', "{$empAlias}.employee_id");
                    })->orWhereExists(function ($sub) use ($empAlias) {
                        $sub->select(DB::raw(1))
                            ->from('hourly_contractors as hrc_f')
                            ->whereColumn('hrc_f.employee_id', "{$empAlias}.employee_id")
                            ->whereRaw(StaffConstants::hourlyAcademicSqlCondition('hrc_f'));
                    });
                });
            }

            if (in_array('administrative', $normalized, true)) {
                $catQ->orWhere(function ($adq) use ($empAlias) {
                    $adq->whereExists(function ($staff) use ($empAlias) {
                        $staff->select(DB::raw(1))
                            ->from('administrative_staff as adm_f')
                            ->whereColumn('adm_f.employee_id', "{$empAlias}.employee_id");
                    })->orWhereExists(function ($contractors) use ($empAlias) {
                        $contractors->select(DB::raw(1))
                            ->from('hourly_contractors as hrc_f')
                            ->whereColumn('hrc_f.employee_id', "{$empAlias}.employee_id")
                            ->whereRaw('NOT ('.StaffConstants::hourlyAcademicSqlCondition('hrc_f').')');
                    });
                });
            }
        });
    }

    public function resolveUnitFilter(?string $collegeId, ?array $scopeUnitIds): ?array
    {
        if (! $collegeId && $scopeUnitIds === null) {
            return null;
        }

        $collegeDescendantIds = null;
        if ($collegeId) {
            $childrenByParent = ReferenceCacheService::orgChildrenMap();

            $ids = [];
            $queue = [$collegeId];
            while (! empty($queue)) {
                $curr = array_shift($queue);
                if (in_array($curr, $ids, true)) {
                    continue;
                }
                $ids[] = $curr;
                foreach ($childrenByParent[$curr] ?? [] as $child) {
                    $queue[] = $child;
                }
            }
            $collegeDescendantIds = $ids;
        }

        if ($collegeDescendantIds !== null && $scopeUnitIds !== null) {
            return array_values(array_intersect($collegeDescendantIds, $scopeUnitIds));
        }

        return $collegeDescendantIds ?? $scopeUnitIds;
    }
}
