<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QualificationGrade extends Model
{
    protected $table = 'qualification_grades';

    protected $primaryKey = 'qualification_grade_id';

    public $timestamps = false;

    protected $fillable = [
        'grade_name_ar',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function qualifications(): HasMany
    {
        return $this->hasMany(EmployeeQualification::class, 'qualification_grade_id', 'qualification_grade_id');
    }
}
