<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationalUnit extends Model
{
    use HasFactory, HasUuids, InvalidatesReferenceCache;

    protected $table = 'organizational_units';
    protected $primaryKey = 'organizational_unit_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'parent_unit_id',
        'unit_code',
        'unit_name_ar',
        'unit_name_en',
        'unit_type',
        'is_active',
        'created_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'parent_unit_id', 'organizational_unit_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(OrganizationalUnit::class, 'parent_unit_id', 'organizational_unit_id');
    }

    public function unitAssignments(): HasMany
    {
        return $this->hasMany(EmployeeUnitAssignment::class, 'organizational_unit_id', 'organizational_unit_id');
    }

    public function scopedUsers(): HasMany
    {
        return $this->hasMany(AppUser::class, 'scope_unit_id', 'organizational_unit_id');
    }

    /**
     * Return the given unit ID together with all descendant unit IDs.
     *
     * @return array<int, string>
     */
    public static function selfAndDescendantIds(string $unitId): array
    {
        $allIds = [$unitId];
        $frontier = [$unitId];

        while (! empty($frontier)) {
            $children = static::whereIn('parent_unit_id', $frontier)
                ->pluck('organizational_unit_id')
                ->diff($allIds)
                ->values()
                ->all();

            if (empty($children)) {
                break;
            }

            $allIds = array_merge($allIds, $children);
            $frontier = $children;
        }

        return $allIds;
    }
}
