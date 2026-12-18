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
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar',
            'applies_to' => 'required|in:employee,qualification,decision,employment,general',
            'is_required_by_default' => 'nullable|boolean',
        ]);

        $this->lookups->createDocType($validated, isQuickAdd: false, isRequiredByDefault: $request->boolean('is_required_by_default'));

        return $this->masterLiveSuccess('doc_types', 'تم إضافة نوع الوثيقة بنجاح.');
    }

    public function updateDocType(Request $request, $id)
    {
        $dt = DocumentType::findOrFail($id);
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar,'.$dt->document_type_id.',document_type_id',
            'applies_to' => 'required|in:employee,qualification,decision,employment,general',
            'is_required_by_default' => 'nullable|boolean',
        ]);

        $old = ['type_name_ar' => $dt->type_name_ar];
        $dt->update([
            'type_name_ar' => $validated['type_name_ar'],
            'applies_to' => $validated['applies_to'],
            'is_required_by_default' => $request->has('is_required_by_default') ? $request->boolean('is_required_by_default') : $dt->is_required_by_default,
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
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar',
            'requires_end_date' => 'nullable|boolean',
        ]);

        $dt = $this->lookups->createDecisionType($validated, isQuickAdd: false);
        $dt->update(['requires_end_date' => $request->boolean('requires_end_date')]);

        return $this->masterLiveSuccess('decision_types', 'تم إضافة نوع القرار الإداري بنجاح.');
    }

    public function updateDecisionType(Request $request, $id)
    {
        $dt = DecisionType::findOrFail($id);
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar,'.$dt->decision_type_id.',decision_type_id',
            'requires_end_date' => 'nullable|boolean',
        ]);

        $old = ['type_name_ar' => $dt->type_name_ar, 'requires_end_date' => (bool) $dt->requires_end_date];
        $dt->update([
            'type_name_ar' => $validated['type_name_ar'],
            'requires_end_date' => $request->has('requires_end_date') ? $request->boolean('requires_end_date') : $dt->requires_end_date,
        ]);

        return $this->finishLookupMutation('decision_types', 'DECISIONTYPE_UPDATE', 'decision_types', null, $old, $dt->only(['type_name_ar', 'requires_end_date']), 'تم تعديل نوع القرار الإداري بنجاح.', clearRefCache: true);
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
