<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AdministrativeStaff extends Model
{
    use HasFactory;

    protected $table = 'administrative_staff';

    protected $primaryKey = 'employee_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'employee_id',
        'admin_appointment_date',
        'contract_type',
    ];

    protected $casts = [
        'admin_appointment_date' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function gradeHistories(): HasMany
    {
        return $this->hasMany(AdministrativeGradeHistory::class, 'employee_id', 'employee_id')
            ->orderByDesc('start_date');
    }

    public function currentGradeAssignment(): HasOne
    {
        return $this->hasOne(AdministrativeGradeHistory::class, 'employee_id', 'employee_id')
            ->where('is_current', true)
            ->whereNull('end_date');
    }

    public function latestGradeAssignment(): HasOne
    {
        return $this->hasOne(AdministrativeGradeHistory::class, 'employee_id', 'employee_id')
            ->latest('start_date');
    }
}
