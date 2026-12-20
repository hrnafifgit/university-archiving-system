<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Models\Concerns\UsesActiveOnlyScope;
use App\Services\ReferenceCacheService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @property-read ?string $unit_type
 * @property-read string $unit_type_name
 * @property-read bool $is_top_branch
 */
class OrganizationalUnit extends Model
{
    use HasFactory, HasUuids, InvalidatesReferenceCache, UsesActiveOnlyScope;

    protected $table = 'organizational_units';

    protected $primaryKey = 'organizational_unit_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'parent_unit_id',
        'unit_name_ar',
        'unit_type_id',
        'unit_type',
        'is_active',
    ];

    protected $casts = [
        'unit_type_id' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (OrganizationalUnit $unit): void {
            if (empty($unit->unit_type_id)) {
                $fallbackCode = $unit->parent_unit_id ? 'department' : 'faculty';
                $unit->unit_type_id = UnitType::ensureByCode($fallbackCode)->unit_type_id;
            }

            if ($unit->parent_unit_id === null && $unit->unit_type !== 'university') {
                $rootId = static::rootUnitId();
                if ($rootId !== null) {
                    $unit->parent_unit_id = $rootId;
                }
            }
        });
    }

    public function unitType(): BelongsTo
    {
        return $this->belongsTo(UnitType::class, 'unit_type_id', 'unit_type_id');
    }

    public function getUnitTypeAttribute(): ?string
    {
        if ($this->relationLoaded('unitType')) {
            $rel = $this->getRelation('unitType');
            if ($rel) {
                return $rel->semanticKey();
            }
        }

        return $this->unit_type_id
            ? UnitType::codeForId((int) $this->unit_type_id)
            : null;
    }

    public function setUnitTypeAttribute(?string $value): void
    {
        $code = strtolower(trim((string) $value));
        if ($code !== '') {
            $this->attributes['unit_type_id'] = UnitType::ensureByCode($code)->unit_type_id;
        }
    }

    public function getUnitTypeNameAttribute(): string
    {
        if ($this->relationLoaded('unitType')) {
            $rel = $this->getRelation('unitType');
            if ($rel) {
                return (string) $rel->type_name_ar;
            }
        }

        if ($this->unit_type_id) {
            $ut = ReferenceCacheService::unitTypes()->firstWhere('unit_type_id', (int) $this->unit_type_id);
            if ($ut) {
                return (string) $ut->type_name_ar;
            }
        }

        return (string) ($this->unit_type ?? '—');
    }

    public function getIsTopBranchAttribute(): bool
    {
        if ($this->relationLoaded('unitType')) {
            $rel = $this->getRelation('unitType');
            if ($rel) {
                return (bool) $rel->is_top_branch;
            }
        }

        if ($this->unit_type_id) {
            $ut = ReferenceCacheService::unitTypes()->firstWhere('unit_type_id', (int) $this->unit_type_id);
            if ($ut) {
                return (bool) $ut->is_top_branch;
            }
        }

        return false;
    }

    public function scopeOfType(Builder $query, string|array $typeCodes): Builder
    {
        $codes = array_values(array_filter(array_map(fn ($c) => strtolower(trim((string) $c)), (array) $typeCodes)));
        if (empty($codes)) {
            return $query->whereRaw('1 = 0');
        }

        $ids = ReferenceCacheService::unitTypes()
            ->filter(function (UnitType $ut) use ($codes): bool {
                $key = $ut->semanticKey();
                $scope = strtolower(trim((string) ($ut->scope_level ?? '')));

                return in_array($key, $codes, true)
                    || in_array($scope, $codes, true)
                    || (in_array('college', $codes, true) && ($key === 'faculty' || $scope === 'faculty'));
            })
            ->pluck('unit_type_id')
            ->all();

        if (! empty($ids)) {
            return $query->whereIn($this->getTable().'.unit_type_id', $ids);
        }

        return $query->whereHas('unitType', fn (Builder $q) => $q->whereIn('scope_level', $codes));
    }

    public function scopeTopBranch(Builder $query): Builder
    {
        $ids = ReferenceCacheService::unitTypes()
            ->filter(fn (UnitType $ut) => (bool) $ut->is_top_branch)
            ->pluck('unit_type_id')
            ->all();

        if (! empty($ids)) {
            return $query->whereIn($this->getTable().'.unit_type_id', $ids);
        }

        return $query->whereHas('unitType', fn (Builder $q) => $q->where('is_top_branch', true));
    }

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

    public function scopeScopeEligible(Builder $query, bool $includeUniversity = true): Builder
    {
        $codes = UnitType::scopeEnabledUnitCodes($includeUniversity);
        if (empty($codes)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->ofType($codes);
    }

    public function effectiveScopeLevel(): string
    {
        if ($this->relationLoaded('unitType') && ($rel = $this->getRelation('unitType'))) {
            return $rel->effectiveScopeLevel();
        }

        $unitType = $this->unit_type_id
            ? (ReferenceCacheService::unitTypes()->firstWhere('unit_type_id', (int) $this->unit_type_id) ?? UnitType::find((int) $this->unit_type_id))
            : null;
        if ($unitType) {
            return $unitType->effectiveScopeLevel();
        }

        if ($this->parent_unit_id === null) {
            return 'university';
        }

        return $this->depth() >= 3 ? 'department' : 'faculty';
    }

    public function isRootUniversity(): bool
    {
        return $this->parent_unit_id === null || $this->effectiveScopeLevel() === 'university';
    }

    public function scopedUsers(): HasMany
    {
        return $this->hasMany(AppUser::class, 'scope_unit_id', 'organizational_unit_id');
    }

    public function activeManager(): HasOne
    {
        return $this->hasOne(AppUser::class, 'scope_unit_id', 'organizational_unit_id')
            ->where('is_active', true);
    }

    /**
     * Return the given unit ID together with all descendant unit IDs.
     *
     * @return array<int, string>
     */
    public static function selfAndDescendantIds(string $unitId): array
    {
        $childrenMap = ReferenceCacheService::orgChildrenMap();
        $allIds = [$unitId];
        $visited = [$unitId => true];
        $queue = [$unitId];

        while (! empty($queue)) {
            $current = array_shift($queue);
            foreach ($childrenMap[$current] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $visited[$childId] = true;
                    $allIds[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $allIds;
    }

    /**
     * استرجاع الجذر الوحيد للشجرة التنظيمية (الجامعة).
     */
    public static function rootUnit(): ?self
    {
        return static::whereNull('parent_unit_id')->first();
    }

    /**
     * استرجاع معرّف الجذر الوحيد للشجرة التنظيمية.
     */
    public static function rootUnitId(): ?string
    {
        return static::whereNull('parent_unit_id')->value('organizational_unit_id');
    }

    /**
     * استرجاع سلسلة الوحدات الأعلى من الجذر وصولاً إلى الوحدة الحالية.
     *
     * @return Collection<int, OrganizationalUnit>
     */
    public function hierarchyChain(): Collection
    {
        $chain = collect();
        $visited = [];
        $current = $this;

        while ($current !== null) {
            if (in_array($current->organizational_unit_id, $visited, true)) {
                break;
            }
            $visited[] = $current->organizational_unit_id;
            $chain->prepend($current);
            $current = $current->parent_unit_id
                ? ($current->relationLoaded('parent') ? $current->parent : static::find($current->parent_unit_id))
                : null;
        }

        return $chain->values();
    }

    /**
     * حساب عمق الوحدة داخل الشجرة (الجذر = 1، المستوى التالي = 2، وهكذا).
     */
    public function depth(): int
    {
        return $this->hierarchyChain()->count();
    }

    /**
     * المسار الهرمي الكامل للوحدة بدءاً من الجذر (مثلاً: جامعة إب / كلية العلوم / قسم علوم الحاسوب).
     */
    public function hierarchyPath(string $separator = ' / '): string
    {
        return $this->hierarchyChain()
            ->pluck('unit_name_ar')
            ->filter()
            ->implode($separator);
    }

    /**
     * جلب الشجرة التنظيمية كاملة مع العمق والمسار باستخدام استعلام تكراري في PostgreSQL.
     *
     * @return array<int, object>
     */
    public static function recursiveHierarchy(bool $onlyActive = false): array
    {
        $anchorFilter = $onlyActive ? 'AND u.is_active = true' : '';
        $childFilter = $onlyActive ? 'WHERE u.is_active = true' : '';

        return DB::select("
            WITH RECURSIVE org_tree AS (
                SELECT
                    u.organizational_unit_id,
                    u.parent_unit_id,
                    u.unit_name_ar,
                    u.unit_type_id,
                    COALESCE(CASE ut.type_name_ar
                        WHEN 'جامعة' THEN 'university'
                        WHEN 'كلية' THEN 'faculty'
                        WHEN 'كلية فرعية' THEN 'college'
                        WHEN 'مركز' THEN 'center'
                        WHEN 'إدارة عامة' THEN 'administration'
                        WHEN 'معهد' THEN 'institute'
                        WHEN 'قسم علمي / إداري' THEN 'department'
                        WHEN 'مكتب' THEN 'office'
                        WHEN 'وحدة' THEN 'unit'
                        ELSE NULLIF(ut.scope_level, '')
                    END, 'other')::text AS unit_type,
                    COALESCE(ut.type_name_ar, '')::text AS unit_type_name_ar,
                    COALESCE(ut.is_top_branch, false) AS is_top_branch,
                    u.is_active,
                    1 AS depth,
                    u.unit_name_ar::text AS full_path
                FROM organizational_units u
                LEFT JOIN unit_types ut ON ut.unit_type_id = u.unit_type_id
                WHERE u.parent_unit_id IS NULL {$anchorFilter}
                UNION ALL
                SELECT
                    u.organizational_unit_id,
                    u.parent_unit_id,
                    u.unit_name_ar,
                    u.unit_type_id,
                    COALESCE(CASE ut.type_name_ar
                        WHEN 'جامعة' THEN 'university'
                        WHEN 'كلية' THEN 'faculty'
                        WHEN 'كلية فرعية' THEN 'college'
                        WHEN 'مركز' THEN 'center'
                        WHEN 'إدارة عامة' THEN 'administration'
                        WHEN 'معهد' THEN 'institute'
                        WHEN 'قسم علمي / إداري' THEN 'department'
                        WHEN 'مكتب' THEN 'office'
                        WHEN 'وحدة' THEN 'unit'
                        ELSE NULLIF(ut.scope_level, '')
                    END, 'other')::text AS unit_type,
                    COALESCE(ut.type_name_ar, '')::text AS unit_type_name_ar,
                    COALESCE(ut.is_top_branch, false) AS is_top_branch,
                    u.is_active,
                    t.depth + 1 AS depth,
                    (t.full_path || ' / ' || u.unit_name_ar)::text AS full_path
                FROM organizational_units u
                LEFT JOIN unit_types ut ON ut.unit_type_id = u.unit_type_id
                INNER JOIN org_tree t ON u.parent_unit_id = t.organizational_unit_id
                {$childFilter}
            )
            SELECT * FROM org_tree
            ORDER BY depth ASC, full_path ASC
        ");
    }

    /**
     * بناء قائمة مسطحة مرتبة هرمياً (DFS) لخيارات الوحدات التنظيمية في القوائم المنسدلة.
     *
     * @param  array<int, string>|null  $allowedUnitIds
     * @return array<int, array<string, mixed>>
     */
    public static function buildHierarchyOptions(?array $allowedUnitIds = null, bool $onlyActive = true, bool $includeRoot = false): array
    {
        $rows = static::recursiveHierarchy($onlyActive);
        $childrenByParent = [];

        foreach ($rows as $row) {
            $parentKey = $row->parent_unit_id ?? '__ROOT__';
            $childrenByParent[$parentKey][] = $row;
        }

        $options = [];
        $walk = function (string $parentKey, ?string $rootBranchId) use (&$walk, &$options, $childrenByParent, $allowedUnitIds, $includeRoot): void {
            foreach ($childrenByParent[$parentKey] ?? [] as $row) {
                $id = $row->organizational_unit_id;
                $depth = (int) $row->depth;
                $branchId = $depth === 2 ? $id : $rootBranchId;

                if (($depth > 1 || $includeRoot) && ($allowedUnitIds === null || in_array($id, $allowedUnitIds, true))) {
                    $indent = str_repeat('— ', max(0, $depth - 2));
                    $options[] = [
                        'id' => $id,
                        'name' => $row->unit_name_ar,
                        'unit_type_id' => (int) $row->unit_type_id,
                        'unit_type' => $row->unit_type,
                        'unit_type_name_ar' => $row->unit_type_name_ar,
                        'is_top_branch' => (bool) $row->is_top_branch,
                        'depth' => $depth,
                        'parent_id' => $row->parent_unit_id,
                        'root_branch_id' => $branchId ?? $id,
                        'full_path' => $row->full_path,
                        'indented_label' => $indent.$row->unit_name_ar,
                    ];
                }

                $walk($id, $branchId);
            }
        };

        $walk('__ROOT__', null);

        return $options;
    }

    /**
     * استرجاع الفروع التنظيمية العليا النشطة (كليات/مراكز/إدارات) المتاحة لنطاق المستخدم على أي عمق في الشجرة.
     *
     * @param  array<int, string>|null  $allowedUnitIds
     * @return Collection<int, OrganizationalUnit>
     */
    public static function accessibleTopBranches(?array $allowedUnitIds = null, bool $withActiveChildren = false): Collection
    {
        if ($allowedUnitIds !== null && empty($allowedUnitIds)) {
            return collect();
        }

        $activeUnits = ReferenceCacheService::activeUnits();
        $allowedSet = $allowedUnitIds !== null ? array_flip($allowedUnitIds) : null;
        $matchedBranchIds = null;

        if ($allowedSet !== null) {
            $byId = $activeUnits->keyBy('organizational_unit_id');
            $matchedBranchIds = [];

            foreach ($allowedUnitIds as $unitId) {
                $cursor = $byId->get($unitId);
                $visited = [];
                while ($cursor !== null) {
                    $cid = $cursor->organizational_unit_id;
                    if (isset($visited[$cid])) {
                        break;
                    }
                    $visited[$cid] = true;
                    if ($cursor->is_top_branch) {
                        $matchedBranchIds[$cid] = true;
                    }
                    $cursor = $cursor->parent_unit_id ? $byId->get($cursor->parent_unit_id) : null;
                }
            }
        }

        $branches = $activeUnits
            ->filter(function (OrganizationalUnit $u) use ($matchedBranchIds): bool {
                if (! $u->is_top_branch) {
                    return false;
                }

                return $matchedBranchIds === null || isset($matchedBranchIds[$u->organizational_unit_id]);
            })
            ->sortBy('unit_name_ar')
            ->values();

        if (! $withActiveChildren) {
            return $branches;
        }

        $scopedUnits = $allowedSet === null
            ? $activeUnits
            : $activeUnits->filter(fn (OrganizationalUnit $u) => isset($allowedSet[$u->organizational_unit_id]))->values();
        $childrenByParent = $scopedUnits->sortBy('unit_name_ar')->groupBy('parent_unit_id');
        $byIdAll = $activeUnits->keyBy('organizational_unit_id');

        return $branches->map(function (OrganizationalUnit $branch) use ($childrenByParent, $scopedUnits, $byIdAll): OrganizationalUnit {
            $copy = clone $branch;
            $direct = $childrenByParent->get($branch->organizational_unit_id, collect());
            if ($direct->isEmpty() && $scopedUnits->isNotEmpty()) {
                $direct = $scopedUnits->filter(function (OrganizationalUnit $u) use ($branch, $byIdAll): bool {
                    if ($u->organizational_unit_id === $branch->organizational_unit_id) {
                        return false;
                    }
                    $cursor = $u->parent_unit_id ? $byIdAll->get($u->parent_unit_id) : null;
                    $seen = [];
                    while ($cursor !== null && ! isset($seen[$cursor->organizational_unit_id])) {
                        $seen[$cursor->organizational_unit_id] = true;
                        if ($cursor->organizational_unit_id === $branch->organizational_unit_id) {
                            return true;
                        }
                        $cursor = $cursor->parent_unit_id ? $byIdAll->get($cursor->parent_unit_id) : null;
                    }

                    return false;
                })->values();
            }
            $copy->setRelation('children', $direct->values());

            return $copy;
        })->values();
    }

    /**
     * استرجاع الفرع التنظيمي الأعلى (الكلية/المركز/الإدارة العامة) الذي تنتمي إليه هذه الوحدة مهما كان عمقها.
     */
    public function rootBranchUnit(): ?self
    {
        $chain = $this->hierarchyChain();
        foreach ($chain as $node) {
            if ($node->is_top_branch) {
                return $node;
            }
        }

        return $chain->get(1) ?? $chain->first() ?? $this;
    }

    /**
     * استرجاع الوحدة الفرعية/القسم إذا لم تكن الوحدة نفسها فرعاً أعلى أو جذراً.
     */
    public function subUnitOrDepartment(): ?self
    {
        if ($this->parent_unit_id === null || $this->is_top_branch) {
            return null;
        }

        return $this;
    }
}
