<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeUnitAssignment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'employee_organizational_units';

    protected $primaryKey = 'unit_assignment_id';

    public $incrementing = false;

    protected $keyType = 'string';

    const CREATED_AT = 'created_at';

    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'employee_id',
        'organizational_unit_id',
        'start_date',
        'end_date',
        'is_primary_unit',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_primary_unit' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id', 'organizational_unit_id');
    }

    /**
     * شرط SQL موحد لاختيار أحدث ارتباط وحدة أساسية للموظف (يفضل السجل النشط المفتوح ثم الأحدث تاريخياً).
     */
    public static function latestPrimarySqlCondition(string $outerAlias = 'eou', string $employeeColumn = 'eou.employee_id', bool $preferOpenEndDate = true): string
    {
        $openOrder = $preferOpenEndDate ? 'CASE WHEN eou_latest.end_date IS NULL THEN 0 ELSE 1 END ASC, ' : '';

        return "{$outerAlias}.unit_assignment_id = (
            SELECT eou_latest.unit_assignment_id
            FROM employee_organizational_units eou_latest
            WHERE eou_latest.employee_id = {$employeeColumn}
                AND eou_latest.is_primary_unit = true
            ORDER BY {$openOrder}eou_latest.start_date DESC, eou_latest.created_at DESC, eou_latest.unit_assignment_id DESC
            LIMIT 1
        )";
    }
}
