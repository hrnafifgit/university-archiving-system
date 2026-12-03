<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Services\ReferenceCacheService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UnitType extends Model
{
    use HasFactory, InvalidatesReferenceCache;

    protected $table = 'unit_types';

    protected $primaryKey = 'unit_type_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'type_code',
        'type_name_ar',
        'type_name_en',
        'is_top_branch',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_top_branch' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function organizationalUnits(): HasMany
    {
        return $this->hasMany(OrganizationalUnit::class, 'unit_type_id', 'unit_type_id');
    }

    public static function idForCode(string $typeCode): ?int
    {
        $normalized = strtolower(trim($typeCode));
        if ($normalized === '') {
            return null;
        }

        $cached = ReferenceCacheService::unitTypes()
            ->first(fn (self $ut) => strtolower((string) $ut->type_code) === $normalized);

        if ($cached) {
            return (int) $cached->unit_type_id;
        }

        $id = static::whereRaw('LOWER(type_code) = ?', [$normalized])->value('unit_type_id');

        return $id !== null ? (int) $id : null;
    }

    public static function codeForId(?int $unitTypeId): ?string
    {
        if (! $unitTypeId) {
            return null;
        }

        $cached = ReferenceCacheService::unitTypes()->firstWhere('unit_type_id', $unitTypeId);
        if ($cached) {
            return (string) $cached->type_code;
        }

        return static::where('unit_type_id', $unitTypeId)->value('type_code');
    }

    public static function ensureByCode(string $typeCode): self
    {
        $normalized = strtolower(trim($typeCode));
        $existing = static::whereRaw('LOWER(type_code) = ?', [$normalized])->first();
        if ($existing) {
            return $existing;
        }

        $created = static::create([
            'type_code' => $normalized,
            'type_name_ar' => $normalized,
            'type_name_en' => ucfirst($normalized),
            'is_top_branch' => in_array($normalized, ['faculty', 'college', 'center', 'institute', 'administration'], true),
            'sort_order' => ((int) static::max('sort_order')) + 1,
            'is_active' => true,
        ]);

        ReferenceCacheService::clearCache();

        return $created;
    }
}
