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

    public function semanticKey(): string
    {
        $en = strtolower(trim((string) ($this->type_name_en ?? '')));
        if ($en !== '') {
            return $en;
        }

        $scope = strtolower(trim((string) ($this->scope_level ?? '')));
        if ($scope !== '') {
            return $scope;
        }

        return (string) $this->unit_type_id;
    }

    /**
     * رموز أنواع الوحدات المفعّل عليها تحديد النطاق المكاني حالياً.
     *
     * @return list<string>
     */
    public static function scopeEnabledUnitCodes(bool $includeUniversity = true): array
    {
        return ReferenceCacheService::unitTypes()
            ->filter(fn (self $ut) => (bool) ($ut->is_active ?? true)
                && (bool) ($ut->is_scope_enabled ?? false)
                && ($includeUniversity || $ut->effectiveScopeLevel() !== 'university'))
            ->map(fn (self $ut) => $ut->semanticKey())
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

        if ($this->is_top_branch) {
            return 'faculty';
        }

        return match (strtolower((string) ($this->type_name_en ?? ''))) {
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

        $targetEn = $normalized === 'college' ? 'faculty' : $normalized;

        $cached = ReferenceCacheService::unitTypes()
            ->first(function (self $ut) use ($normalized, $targetEn): bool {
                $en = strtolower(trim((string) ($ut->type_name_en ?? '')));
                if ($en === $targetEn || $en === $normalized) {
                    return true;
                }

                return strtolower(trim((string) ($ut->scope_level ?? ''))) === $targetEn;
            });

        if ($cached) {
            return (int) $cached->unit_type_id;
        }

        $existing = static::whereRaw('LOWER(COALESCE(type_name_en, \'\')) = ?', [$targetEn])
            ->orWhereRaw('LOWER(COALESCE(scope_level, \'\')) = ?', [$targetEn])
            ->value('unit_type_id');

        return $existing !== null ? (int) $existing : null;
    }

    public static function codeForId(?int $unitTypeId): ?string
    {
        if (! $unitTypeId) {
            return null;
        }

        $cached = ReferenceCacheService::unitTypes()->firstWhere('unit_type_id', $unitTypeId)
            ?? static::find($unitTypeId);

        return $cached?->semanticKey();
    }

    public static function ensureByCode(string $typeCode): self
    {
        $normalized = strtolower(trim($typeCode));
        $targetEn = $normalized === 'college' ? 'faculty' : $normalized;

        $existing = static::whereRaw('LOWER(COALESCE(type_name_en, \'\')) = ?', [$targetEn])
            ->orWhereRaw('LOWER(COALESCE(scope_level, \'\')) = ?', [$targetEn])
            ->first();
        if ($existing) {
            return $existing;
        }

        $scopeLevel = match ($targetEn) {
            'university' => 'university',
            'faculty', 'college', 'center', 'institute', 'administration' => 'faculty',
            'department' => 'department',
            default => 'unit',
        };

        $created = static::create([
            'type_name_ar' => $normalized,
            'type_name_en' => ucfirst($targetEn),
            'is_top_branch' => in_array($targetEn, ['faculty', 'college', 'center', 'institute', 'administration'], true),
            'is_scope_enabled' => in_array($targetEn, ['university', 'faculty', 'college', 'center', 'institute', 'administration'], true),
            'scope_level' => $scopeLevel,
            'sort_order' => ((int) static::max('sort_order')) + 1,
            'is_active' => true,
        ]);

        ReferenceCacheService::clearCache();

        return $created;
    }
}
