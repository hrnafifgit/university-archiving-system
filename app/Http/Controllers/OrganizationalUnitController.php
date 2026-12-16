<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\EmployeeUnitAssignment;
use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use App\Services\AuditLogService;
use Illuminate\Http\Request;

class OrganizationalUnitController extends MasterDataMutationController
{
    public function storeUnit(Request $request)
    {
        if ($request->filled('unit_type')) {
            $request->merge(['unit_type' => strtolower(trim((string) $request->input('unit_type')))]);
        }

        $validated = $request->validate([
            'unit_name_ar' => 'required|string|max:200',
            'unit_name_en' => 'nullable|string|max:200',
            'unit_type_id' => 'nullable|integer|exists:unit_types,unit_type_id',
            'unit_type' => 'required_without:unit_type_id|nullable|string|max:30',
            'parent_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'is_active' => 'nullable|boolean',
        ]);

        $unitType = $this->resolveUnitTypeModel($validated);
        $validated['unit_type_id'] = $unitType->unit_type_id;
        $validated['unit_type'] = $unitType->semanticKey();
        if (empty($validated['parent_unit_id'])) {
            $existingRootId = OrganizationalUnit::rootUnitId();
            if ($existingRootId !== null) {
                if ($unitType->effectiveScopeLevel() === 'university') {
                    return $this->masterLiveError(
                        'لا يمكن وجود أكثر من جذر واحد (الجامعة) في الهيكل التنظيمي.',
                        ['parent_unit_id' => 'لا يمكن وجود أكثر من جذر واحد (الجامعة) في الهيكل التنظيمي.']
                    );
                }
                $validated['parent_unit_id'] = $existingRootId;
            }
        }

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createUnit($validated, isQuickAdd: false, isActive: $isActive);

        return $this->masterLiveSuccess('org_units', 'تمت إضافة الوحدة التنظيمية بنجاح.');
    }

    public function updateUnit(Request $request, $id)
    {
        $unit = OrganizationalUnit::findOrFail($id);
        if ($request->filled('unit_type')) {
            $request->merge(['unit_type' => strtolower(trim((string) $request->input('unit_type')))]);
        }

        $validated = $request->validate([
            'unit_name_ar' => 'required|string|max:200',
            'unit_name_en' => 'nullable|string|max:200',
            'unit_type_id' => 'nullable|integer|exists:unit_types,unit_type_id',
            'unit_type' => 'required_without:unit_type_id|nullable|string|max:30',
            'parent_unit_id' => 'nullable|uuid|exists:organizational_units,organizational_unit_id',
            'is_active' => 'nullable|boolean',
        ]);

        $unitType = $this->resolveUnitTypeModel($validated);
        $parentId = $validated['parent_unit_id'] ?? null;
        if ($parentId === null) {
            $otherRootExists = OrganizationalUnit::whereNull('parent_unit_id')
                ->where('organizational_unit_id', '!=', $unit->organizational_unit_id)
                ->exists();
            if ($otherRootExists) {
                if ($unitType->effectiveScopeLevel() === 'university') {
                    return $this->masterLiveError(
                        'لا يمكن وجود أكثر من جذر واحد (الجامعة) في الهيكل التنظيمي.',
                        ['parent_unit_id' => 'لا يمكن وجود أكثر من جذر واحد (الجامعة) في الهيكل التنظيمي.']
                    );
                }
                $parentId = OrganizationalUnit::rootUnitId();
                $validated['parent_unit_id'] = $parentId;
            }
        }

        if ($parentId === $unit->organizational_unit_id || ($parentId && $this->lookups->wouldCreateCycle(OrganizationalUnit::class, 'organizational_unit_id', 'parent_unit_id', $unit->organizational_unit_id, $parentId))) {
            return $this->masterLiveError(
                'لا يمكن ربط الوحدة بنفسها أو إنشاء حلقة تبعية هرمية مغلقة.',
                ['parent_unit_id' => 'لا يمكن ربط الوحدة بنفسها أو إنشاء حلقة تبعية هرمية مغلقة.']
            );
        }

        $targetActive = $request->has('is_active') ? $request->boolean('is_active') : $unit->is_active;
        if (! $targetActive && $unit->is_active) {
            if ($unit->isRootUniversity()) {
                return $this->masterLiveError('لا يمكن تعطيل وحدة الجذر الأساسية للجامعة.');
            }
            if (AppUser::where('scope_unit_id', $unit->organizational_unit_id)->where('is_active', true)->exists()) {
                return $this->masterLiveError('لا يمكن تعطيل هذه الوحدة لوجود حسابات مستخدمين نشطة مرتبطة بنطاقها الجغرافي.');
            }
        }

        $old = ['unit_name_ar' => $unit->unit_name_ar, 'unit_type_id' => $unit->unit_type_id, 'is_active' => $unit->is_active];
        $unit->update([
            'unit_name_ar' => $validated['unit_name_ar'],
            'unit_name_en' => $validated['unit_name_en'] ?? $unit->unit_name_en,
            'unit_type_id' => $unitType->unit_type_id,
            'parent_unit_id' => $validated['parent_unit_id'] ?? null,
            'is_active' => $targetActive,
        ]);

        AuditLogService::log('UNIT_UPDATE', 'organizational_units', $unit->organizational_unit_id, $old, array_merge($validated, ['unit_type_id' => $unitType->unit_type_id]));

        return $this->masterLiveSuccess('org_units', 'تم تحديث الوحدة التنظيمية بنجاح.');
    }

    private function resolveUnitTypeModel(array $validated): UnitType
    {
        if (! empty($validated['unit_type_id'])) {
            return UnitType::findOrFail((int) $validated['unit_type_id']);
        }

        return UnitType::ensureByCode((string) ($validated['unit_type'] ?? 'faculty'));
    }

    public function storeUnitType(Request $request)
    {
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:100|unique:unit_types,type_name_ar',
            'type_name_en' => 'nullable|string|max:100',
            'is_top_branch' => 'nullable|boolean',
            'is_scope_enabled' => 'nullable|boolean',
            'scope_level' => 'nullable|in:university,faculty,department,unit',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        if ($request->has('is_scope_enabled')) {
            $validated['is_scope_enabled'] = $request->boolean('is_scope_enabled');
        }
        $this->lookups->createUnitType($validated, isActive: $isActive);

        return $this->masterLiveSuccess('unit_types', 'تمت إضافة نوع الوحدة بنجاح.');
    }

    public function updateUnitType(Request $request, $id)
    {
        $unitType = UnitType::findOrFail($id);

        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:100|unique:unit_types,type_name_ar,'.$unitType->unit_type_id.',unit_type_id',
            'type_name_en' => 'nullable|string|max:100',
            'is_top_branch' => 'nullable|boolean',
            'is_scope_enabled' => 'nullable|boolean',
            'scope_level' => 'nullable|in:university,faculty,department,unit',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
        ]);

        $isRootType = $unitType->effectiveScopeLevel() === 'university';
        $scopeEnabled = $request->has('is_scope_enabled') ? $request->boolean('is_scope_enabled') : (bool) $unitType->is_scope_enabled;
        $scopeLevel = $validated['scope_level'] ?? $unitType->effectiveScopeLevel();
        if ($isRootType) {
            $scopeEnabled = true;
            $scopeLevel = 'university';
        }

        $old = $unitType->toArray();
        $unitType->update([
            'type_name_ar' => trim($validated['type_name_ar']),
            'type_name_en' => $validated['type_name_en'] ?? $unitType->type_name_en,
            'is_top_branch' => $request->has('is_top_branch') ? $request->boolean('is_top_branch') : $unitType->is_top_branch,
            'is_scope_enabled' => $scopeEnabled,
            'scope_level' => $scopeLevel,
            'sort_order' => (int) ($validated['sort_order'] ?? $unitType->sort_order),
            'is_active' => $isRootType
                ? true
                : ($request->has('is_active') ? $request->boolean('is_active') : $unitType->is_active),
        ]);

        return $this->finishLookupMutation(
            'unit_types',
            'UNIT_TYPE_UPDATE',
            'unit_types',
            null,
            $old,
            $unitType->toArray(),
            'تم تحديث نوع الوحدة بنجاح.',
            clearRefCache: true
        );
    }

    public function destroyUnitType($id)
    {
        $unitType = UnitType::findOrFail($id);
        if ($unitType->effectiveScopeLevel() === 'university') {
            return $this->masterLiveError('لا يمكن حذف نوع الجذر الأساسي للجامعة.');
        }

        return $this->destroyLookupRecord(
            UnitType::class,
            $id,
            fn ($rec, $id) => OrganizationalUnit::where('unit_type_id', $id)->exists(),
            'لا يمكن حذف نوع وحدة مرتبط بوحدات تنظيمية قائمة.',
            'type_name_ar',
            'unit_types',
            'UNIT_TYPE_DELETE',
            'unit_types',
            logUuidColumn: false,
            clearRefCache: true,
            successMessage: "تم حذف نوع الوحدة ({$unitType->type_name_ar})."
        );
    }

    public function destroyUnit($id)
    {
        return $this->destroyLookupRecord(
            OrganizationalUnit::class,
            $id,
            fn ($rec, $id) => OrganizationalUnit::where('parent_unit_id', $id)->exists()
                || EmployeeUnitAssignment::where('organizational_unit_id', $id)->exists()
                || AppUser::where('scope_unit_id', $id)->exists(),
            'لا يمكن حذف هذه الوحدة لارتباطها بأقسام فرعية أو سجلات كوادر أو مستخدمين.',
            'unit_name_ar',
            'org_units',
            'UNIT_DELETE',
            'organizational_units',
            logUuidColumn: true,
            clearRefCache: false,
            successMessage: 'تم حذف الوحدة التنظيمية بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 2. الرتب العلمية (Academic Ranks)
    // ------------------------------------------------------------------
}
