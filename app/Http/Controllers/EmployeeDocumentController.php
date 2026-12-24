<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Http\Requests\StoreEmployeeDocumentRequest;
use App\Models\Document;
use App\Models\Employee;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\WorkflowService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Http\Request;

class EmployeeDocumentController extends EmployeeOperationController
{
    /**
     * رفع وأرشفة وثيقة جديدة وربطها المباشر بمؤهل أو قرار حسب المخطط
     */
    public function storeDocument(StoreEmployeeDocumentRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();
        $validated = $request->validated();

        if ($request->boolean('is_confidential') && (! $user || ! $user->isSuperAdmin())) {
            abort(403, 'تصنيف الوثيقة كسرية محصور بمدير النظام فقط.');
        }
        $this->authorizePolicy($user, 'createDocument', [
            $employee,
            $request->boolean('is_confidential'),
        ]);

        $docPayload = [
            'document_type_id' => $validated['document_type_id'] ?? null,
            'document_title' => $validated['document_title'],
            'document_date' => $validated['document_date'] ?? now()->toDateString(),
            'is_confidential' => ($user && $user->isSuperAdmin()) && $request->boolean('is_confidential'),
            'qualification_id' => $validated['qualification_id'] ?? null,
            'decision_id' => $validated['decision_id'] ?? null,
            'contract_id' => $validated['contract_id'] ?? null,
        ];

        if ($user && ! $user->isSuperAdmin()) {
            $docPayload['_staged_file'] = DocumentStorageService::stagePendingWorkflowDocument(
                $employee,
                $request->file('document_file'),
                ['pdf', 'jpg', 'jpeg', 'png'],
                'document_file'
            );

            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'document_upload',
                $docPayload,
                'documents',
                null,
                null,
                'طلب أرشفة وثيقة: '.$validated['document_title'],
                'document_attachment'
            );

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'change_requests',
                (string) $user->user_id,
                $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null
            ));

            return $this->respondEmployeeMutation(
                $request,
                $employee,
                'تم إرسال طلب أرشفة الوثيقة إلى سلسلة الاعتمادات، ولن تُعتمد فعلياً إلا بعد موافقة مدير النظام.',
                false
            );
        }

        $storedDoc = DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), $docPayload);

        StaffConstants::clearStatsCache();
        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            $employee->primaryCategory()
        ));

        return $this->respondEmployeeMutation($request, $employee, 'تم أرشفة الوثيقة وربطها بالملف الرقمي بنجاح.');
    }

    /**
     * حذف وثيقة أرشيفية ونسخها الفيزيائية
     */
    public function deleteDocument(string $employeeId, string $docId)
    {
        $this->requireSystemOwnerForDelete();
        $employee = $this->findVisibleEmployeeOrFail($employeeId);
        $user = $this->currentUser();

        $document = Document::with('versions')
            ->where('employee_id', $employee->employee_id)
            ->where('document_id', $docId)
            ->firstOrFail();

        if ($user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'غير مصرح لك بحذف وثيقة سرية.');
        }
        $this->authorizePolicy($user, 'delete', $document);

        DocumentStorageService::deleteDocument($document);
        StaffConstants::clearStatsCache();
        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            $employee->primaryCategory()
        ));

        return $this->respondEmployeeMutation(request(), $employee, 'تم حذف الوثيقة وإصداراتها من المستودع الرقمي بنجاح.');
    }

    /**
     * تنزيل حزمة أرشيف الوثائق الفعلية للكادر بصيغة ZIP
     */
    public function downloadDocumentsZip(Request $request, string $id)
    {
        $user = $this->currentUser();
        $isOwnProfile = $user !== null && $user->ownsEmployeeRecord((string) $id);

        if ($isOwnProfile) {
            abort_unless($user->canViewOwnProfile(), 403, 'غير مصرح لك بتنزيل حزمة وثائق ملفك الشخصي.');
            $employee = Employee::findOrFail($id);
        } else {
            if (! $user || ! $user->hasPermission('archive.view|employees.export')) {
                abort(403, 'غير مصرح لك بتنزيل حزمة وثائق الأرشيف.');
            }
            $employee = $this->findVisibleEmployeeOrFail($id);
        }
        $this->authorizePolicy($user, 'downloadArchive', $employee);

        $bundle = DocumentStorageService::buildEmployeeArchiveZip($employee, $user);

        if (! $bundle['path'] || $bundle['count'] === 0) {
            return back()->with('error', 'لا توجد ملفات إلكترونية فعلية مرفوعة على القرص لهذا الكادر لتضمينها في حزمة ZIP.');
        }

        $bundlePath = $bundle['path'];
        register_shutdown_function(static function () use ($bundlePath): void {
            if (is_file($bundlePath)) {
                @unlink($bundlePath);
            }
        });

        AuditLogService::log('EMPLOYEE_ARCHIVE_ZIP_DOWNLOAD', 'employees', $employee->employee_id, null, [
            'files_count' => $bundle['count'],
            'archive_name' => $bundle['filename'],
        ]);

        return response()->download($bundlePath, $bundle['filename'], [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
