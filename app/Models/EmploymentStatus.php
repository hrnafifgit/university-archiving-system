<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Model;

class EmploymentStatus extends Model
{
    use InvalidatesReferenceCache, UsesActiveOnlyScope;

    public const ACTIVE_STATUS_NAMES = ['موجود', 'على رأس العمل'];

    public const RETIRED_STATUS_NAMES = ['بلغ أجل التقاعد', 'متقاعد'];

    protected $table = 'employment_statuses';

    protected $primaryKey = 'employment_status_id';

    public $timestamps = false;

    protected $fillable = [
        'status_name_ar',
        'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public static function defaultActive(): ?self
    {
        return self::whereIn('status_name_ar', self::ACTIVE_STATUS_NAMES)
            ->orderByRaw("CASE WHEN status_name_ar = 'موجود' THEN 0 ELSE 1 END")
            ->first() ?? self::first();
    }

    public function getIsActiveStatusAttribute(): bool
    {
        return ! in_array((string) $this->status_name_ar, ['بلغ أجل التقاعد', 'متقاعد', 'منقول من الجامعة', 'منقطع'], true);
    }
}
