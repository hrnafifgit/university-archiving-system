<?php

namespace App\Models\Scopes;

use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class ActiveOnlyScope implements Scope
{
    /**
     * @var list<string>
     */
    private const ACTIVE_TABLES = [
        'academic_ranks',
        'app_roles',
        'app_users',
        'countries',
        'documents',
        'employee_decisions',
        'employees',
        'employment_statuses',
        'job_grades',
        'organizational_units',
        'qualification_levels',
    ];

    public function apply(Builder $builder, Model $model): void
    {
        $table = $model->getTable();

        if (in_array($table, self::ACTIVE_TABLES, true)) {
            $builder->where("{$table}.is_active", true);
        }

        if ($model instanceof Document) {
            $builder
                ->where(function (Builder $query): void {
                    $query->whereNull('documents.employee_id')
                        ->orWhereHas('employee', fn (Builder $employeeQuery) => $employeeQuery->where('employees.is_active', true));
                })
                ->where(function (Builder $query): void {
                    $query->whereNull('documents.decision_id')
                        ->orWhereHas('decision');
                })
                ->where(function (Builder $query): void {
                    $query->whereNull('documents.contract_id')
                        ->orWhereHas('contract');
                })
                ->where(function (Builder $query): void {
                    $query->whereNull('documents.qualification_id')
                        ->orWhereHas('qualification');
                });
        } elseif ($model instanceof EmployeeDecision) {
            $builder->whereHas(
                'employees',
                fn (Builder $employeeQuery) => $employeeQuery->where('employees.is_active', true)
            );
        } elseif ($model instanceof ChangeRequest) {
            $builder->where(function (Builder $query): void {
                $query->whereNull('change_requests.employee_id')
                    ->orWhereHas('employee', fn (Builder $employeeQuery) => $employeeQuery->where('employees.is_active', true));
            });
        } elseif ($model instanceof DocumentVersion) {
            $builder->whereHas('document');
        } elseif ($model instanceof AcademicRankHistory) {
            $builder
                ->whereHas('academicStaff.employee', fn (Builder $employeeQuery) => $employeeQuery->where('employees.is_active', true))
                ->whereHas('academicRank');
        } elseif ($model instanceof AdministrativeGradeHistory) {
            $builder
                ->whereHas('administrativeStaff.employee', fn (Builder $employeeQuery) => $employeeQuery->where('employees.is_active', true))
                ->whereHas('jobGrade');
        } elseif (
            $model instanceof AcademicStaff
            || $model instanceof AdministrativeStaff
            || $model instanceof ContractorContract
            || $model instanceof EmployeeQualification
            || $model instanceof EmployeeUnitAssignment
            || $model instanceof EmploymentRecord
            || $model instanceof HourlyContractor
        ) {
            $builder->whereHas(
                'employee',
                fn (Builder $employeeQuery) => $employeeQuery->where('employees.is_active', true)
            );

            if ($model instanceof EmployeeQualification) {
                $builder->whereHas('level');
            } elseif ($model instanceof EmploymentRecord) {
                $builder->whereHas('employmentStatus');
            } elseif ($model instanceof EmployeeUnitAssignment) {
                $builder->whereHas('organizationalUnit');
            }
        }
    }
}
