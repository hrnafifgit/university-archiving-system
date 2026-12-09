<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JobGrade extends Model
{
    use HasUuids, InvalidatesReferenceCache;

    protected $table = 'job_grades';

    protected $primaryKey = 'job_grade_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['grade_code', 'grade_name_ar', 'grade_name_en', 'description'];
}
