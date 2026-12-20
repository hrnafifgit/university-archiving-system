<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JobGrade extends Model
{
    use HasUuids, InvalidatesReferenceCache, UsesActiveOnlyScope;

    protected $table = 'job_grades';

    protected $primaryKey = 'job_grade_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['grade_code', 'grade_name_ar', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
