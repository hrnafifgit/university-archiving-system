<?php

namespace App\Http\Controllers;

use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use Illuminate\Http\Request;

class ArchiveReferenceController extends MasterDataMutationController
{
    public function storeDocType(Request $request)
    {
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'nullable|string|max:60|unique:document_types,type_code',
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar',
            'type_name_en' => 'nullable|string|max:160',
            'applies_to' => 'required|in:employee,qualification,decision,employment,general',
            'is_required_by_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createDocType($validated, isQuickAdd: false, isRequiredByDefault: $request->boolean('is_required_by_default'), isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'doc_types'])->with('success', 'تم إضافة نوع الوثيقة بنجاح.');
    }

    public function updateDocType(Request $request, $id)
    {
        $dt = DocumentType::findOrFail($id);
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'nullable|string|max:60|unique:document_types,type_code,'.$dt->document_type_id.',document_type_id',
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar,'.$dt->document_type_id.',document_type_id',
            'type_name_en' => 'nullable|string|max:160',
            'applies_to' => 'required|in:employee,qualification,decision,employment,general',
            'is_required_by_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['type_name_ar' => $dt->type_name_ar];
        $dt->update([
            'type_code' => isset($validated['type_code']) ? strtoupper($validated['type_code']) : $dt->type_code,
            'type_name_ar' => $validated['type_name_ar'],
            'type_name_en' => $validated['type_name_en'] ?? $dt->type_name_en,
            'applies_to' => $validated['applies_to'],
            'is_required_by_default' => $request->has('is_required_by_default') ? $request->boolean('is_required_by_default') : $dt->is_required_by_default,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $dt->is_active,
        ]);

        return $this->finishLookupMutation('doc_types', 'DOCTYPE_UPDATE', 'document_types', $dt->document_type_id, $old, $validated, 'تم تعديل نوع الوثيقة بنجاح.', clearRefCache: true);
    }

    public function destroyDocType($id)
    {
        return $this->destroyLookupRecord(
            DocumentType::class,
            $id,
            fn ($rec, $id) => Document::where('document_type_id', $id)->exists(),
            'لا يمكن حذف هذا النوع لوجود وثائق مؤرشفة مرتبطة به.',
            'type_name_ar',
            'doc_types',
            'DOCTYPE_DELETE',
            'document_types',
            logUuidColumn: true,
            clearRefCache: true,
            successMessage: 'تم حذف نوع الوثيقة بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 8. المسميات الوظيفية (Job Titles)
    // ------------------------------------------------------------------

    public function storeDecisionType(Request $request)
    {
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'nullable|string|max:50|unique:decision_types,type_code',
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar',
            'type_name_en' => 'nullable|string|max:150',
            'requires_end_date' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createDecisionType($validated, isQuickAdd: false, requiresEndDate: $request->boolean('requires_end_date'), isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'decision_types'])->with('success', 'تم إضافة نوع القرار الإداري بنجاح.');
    }

    public function updateDecisionType(Request $request, $id)
    {
        $dt = DecisionType::findOrFail($id);
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'nullable|string|max:50|unique:decision_types,type_code,'.$dt->decision_type_id.',decision_type_id',
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar,'.$dt->decision_type_id.',decision_type_id',
            'type_name_en' => 'nullable|string|max:150',
            'requires_end_date' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['type_name_ar' => $dt->type_name_ar];
        $dt->update([
            'type_code' => isset($validated['type_code']) ? strtoupper($validated['type_code']) : $dt->type_code,
            'type_name_ar' => $validated['type_name_ar'],
            'type_name_en' => $validated['type_name_en'] ?? $dt->type_name_en,
            'requires_end_date' => $request->has('requires_end_date') ? $request->boolean('requires_end_date') : $dt->requires_end_date,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $dt->is_active,
        ]);

        return $this->finishLookupMutation('decision_types', 'DECISIONTYPE_UPDATE', 'decision_types', null, $old, $validated, 'تم تعديل نوع القرار الإداري بنجاح.', clearRefCache: true);
    }

    public function destroyDecisionType($id)
    {
        return $this->destroyLookupRecord(
            DecisionType::class,
            $id,
            fn ($rec, $id) => EmployeeDecision::where('decision_type_id', $id)->exists(),
            'لا يمكن حذف هذا النوع لوجود قرارات إدارية مسجلة تحت مسماه.',
            'type_name_ar',
            'decision_types',
            'DECISIONTYPE_DELETE',
            'decision_types',
            logUuidColumn: false,
            clearRefCache: true,
            successMessage: 'تم حذف نوع القرار بنجاح.'
        );
    }

    // ------------------------------------------------------------------
    // 10. الجامعات المانحة للمؤهلات (Universities)
    // ------------------------------------------------------------------
}
