<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollStatus extends Model
{
    use InvalidatesReferenceCache;

    protected $table = 'payroll_statuses';

    protected $primaryKey = 'payroll_status_id';

    public $timestamps = false;

    protected $fillable = [
        'status_code',
        'status_name_ar',
        'scope',
        'is_active',
        'is_active_disbursement',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_active_disbursement' => 'boolean',
    ];

    public function payrollRecords(): HasMany
    {
        return $this->hasMany(PayrollRecord::class, 'payroll_status_id', 'payroll_status_id');
    }
}
