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
        'is_top_branch',
        'scope_level',
    ];

    protected $casts = [
        'is_top_branch' => 'boolean',
    ];

    public static function arabicNameToSemanticKey(?string $nameAr, ?string $scopeLevel = null): string
    {
        $normalized = trim((string) $nameAr);
        $mapped = match ($normalized) {
            'جامعة' => 'university',
            'كلية' => 'faculty',
            'كلية فرعية' => 'college',
            'مركز' => 'center',
            'إدارة عامة' => 'administration',
            'معهد' => 'institute',
            'قسم علمي / إداري', 'قسم' => 'department',
            'مكتب' => 'office',
            'وحدة' => 'unit',
            'أخرى' => 'other',
            default => null,
        };
        if ($mapped !== null) {
            return $mapped;
        }

        $scope = strtolower(trim((string) $scopeLevel));

        return $scope !== '' ? $scope : 'unit';
    }

    public function semanticKey(): string
    {
        return self::arabicNameToSemanticKey($this->type_name_ar, $this->scope_level);
    }

    public function isScopeEligible(): bool
    {
        return trim((string) ($this->scope_level ?? '')) !== '' || (bool) $this->is_top_branch;
    }

    /**
     * رموز أنواع الوحدات المؤهلة لتحديد النطاق المكاني حالياً.
     *
     * @return list<string>
     */
    public static function scopeEnabledUnitCodes(bool $includeUniversity = true): array
    {
        return ReferenceCacheService::unitTypes()
            ->filter(fn (self $ut) => $ut->isScopeEligible()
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

        return match (self::arabicNameToSemanticKey($this->type_name_ar)) {
            'university' => 'university',
            'faculty', 'college', 'center', 'institute', 'administration' => 'faculty',
            'department', 'office' => 'department',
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
                $key = $ut->semanticKey();
                if ($key === $targetEn || $key === $normalized) {
                    return true;
                }

                return strtolower(trim((string) ($ut->scope_level ?? ''))) === $targetEn;
            });

        if ($cached) {
            return (int) $cached->unit_type_id;
        }

        $existing = static::whereRaw('LOWER(COALESCE(scope_level, \'\')) = ?', [$targetEn])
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

        $existingId = static::idForCode($normalized);
        if ($existingId !== null && ($existing = static::find($existingId))) {
            return $existing;
        }

        $scopeLevel = match ($targetEn) {
            'university' => 'university',
            'faculty', 'college', 'center', 'institute', 'administration' => 'faculty',
            'department', 'office' => 'department',
            default => 'unit',
        };

        $arabicName = match ($targetEn) {
            'university' => 'جامعة',
            'faculty' => 'كلية',
            'center' => 'مركز',
            'administration' => 'إدارة عامة',
            'institute' => 'معهد',
            'department' => 'قسم علمي / إداري',
            'office' => 'مكتب',
            'unit' => 'وحدة',
            default => $normalized,
        };

        $created = static::create([
            'type_name_ar' => $arabicName,
            'is_top_branch' => in_array($targetEn, ['faculty', 'college', 'center', 'institute', 'administration'], true),
            'scope_level' => $scopeLevel,
        ]);

        ReferenceCacheService::clearCache();

        return $created;
    }
}
