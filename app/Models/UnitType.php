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
        'is_scope_enabled',
        'scope_level',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_top_branch' => 'boolean',
        'is_scope_enabled' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * رموز أنواع الوحدات المفعّل عليها تحديد النطاق المكاني حالياً (باستثناء الجذر الجامعي).
     *
     * @return list<string>
     */
    public static function scopeEnabledUnitCodes(bool $includeUniversity = true): array
    {
        return ReferenceCacheService::unitTypes()
            ->filter(fn (self $ut) => (bool) ($ut->is_active ?? true)
                && (bool) ($ut->is_scope_enabled ?? false)
                && ($includeUniversity || strtolower((string) $ut->type_code) !== 'university'))
            ->map(fn (self $ut) => strtolower((string) $ut->type_code))
            ->values()
            ->all();
    }

    /**
     * النطاق الهرمي الذي ينتمي إليه هذا النوع من قاعدة البيانات مباشرة.
     */
    public function effectiveScopeLevel(): string
    {
        $configured = strtolower(trim((string) ($this->scope_level ?? '')));
        if ($configured !== '') {
            return $configured;
        }

        return match (strtolower((string) $this->type_code)) {
            'university' => 'university',
            'faculty', 'college', 'center', 'institute', 'administration' => 'faculty',
            'department' => 'department',
            default => 'unit',
        };
    }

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
            'is_scope_enabled' => in_array($normalized, ['university', 'faculty', 'college', 'center', 'institute', 'administration'], true),
            'scope_level' => match ($normalized) {
                'university' => 'university',
                'faculty', 'college', 'center', 'institute', 'administration' => 'faculty',
                'department' => 'department',
                default => 'unit',
            },
            'sort_order' => ((int) static::max('sort_order')) + 1,
            'is_active' => true,
        ]);

        ReferenceCacheService::clearCache();

        return $created;
    }
}
