<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Model;

class EmploymentStatus extends Model
{
    use InvalidatesReferenceCache;

    protected $table = 'employment_statuses';

    protected $primaryKey = 'employment_status_id';

    public $timestamps = false;

    protected $fillable = [
        'status_code',
        'status_name_ar',
        'status_name_en',
        'is_active_status',
        'allows_active_payroll',
    ];

    protected $casts = [
        'is_active_status' => 'boolean',
        'allows_active_payroll' => 'boolean',
    ];
}
