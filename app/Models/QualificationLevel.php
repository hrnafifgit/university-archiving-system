<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Model;

class QualificationLevel extends Model
{
    use InvalidatesReferenceCache;

    protected $table = 'qualification_levels';

    protected $primaryKey = 'qualification_level_id';

    public $timestamps = false;

    protected $fillable = [
        'level_name_ar',
        'level_order',
        'prerequisite_level_id',
    ];

    protected $casts = [];

    public function minimumGraduationAge(): int
    {
        $name = (string) $this->level_name_ar;
        if (str_contains($name, 'دكتوراه')) {
            return 24;
        }
        if (str_contains($name, 'ماجستير')) {
            return 22;
        }
        if (str_contains($name, 'بكالوريوس') || str_contains($name, 'ليسانس')) {
            return 20;
        }
        if (str_contains($name, 'دبلوم')) {
            return 18;
        }

        return 16;
    }
}
