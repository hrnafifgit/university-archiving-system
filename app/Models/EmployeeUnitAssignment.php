<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeUnitAssignment extends Model
{
    use UsesActiveOnlyScope;

    protected $table = 'employee_organizational_units';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'organizational_unit_id',
        'start_date',
        'is_primary_unit',
    ];

    protected $casts = [
        'start_date' => 'date',
        'is_primary_unit' => 'boolean',
    ];

    protected function setKeysForSaveQuery($query): Builder
    {
        return $query
            ->where('employee_id', $this->getAttribute('employee_id'))
            ->where('organizational_unit_id', $this->getAttribute('organizational_unit_id'))
            ->where('start_date', $this->getOriginal('start_date') ?? $this->getAttribute('start_date'));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id', 'organizational_unit_id');
    }

    public static function latestPrimarySqlCondition(string $outerAlias = 'eou', string $employeeColumn = 'eou.employee_id'): string
    {
        return "{$outerAlias}.is_primary_unit = true AND {$outerAlias}.start_date = (
            SELECT MAX(eou_latest.start_date)
            FROM employee_organizational_units eou_latest
            WHERE eou_latest.employee_id = {$employeeColumn}
                AND eou_latest.is_primary_unit = true
        )";
    }
}
