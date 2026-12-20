<?php

use App\Http\Controllers\Api\Internal\AiArchiveAndExportBridgeController;
use App\Http\Controllers\Api\Internal\AiDataBridgeController;
use App\Http\Controllers\Api\Internal\AiDecisionBridgeController;
use App\Http\Controllers\Api\Internal\AiExtendedBridgeController;
use App\Http\Middleware\EnsureAiInternalSecret;
use App\Http\Middleware\EnsureAiOperationPermission;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Internal AI Bridge Routes — University Archiving System
|--------------------------------------------------------------------------
|
| جسر البيانات الداخلي لخدمة الذكاء الاصطناعي فقط (قراءة فقط + RBAC).
|
*/

// ─── جسر البيانات الداخلي لخدمة الذكاء الاصطناعي (قراءة فقط + RBAC) ───────
Route::prefix('internal/ai')
    ->middleware([EnsureAiInternalSecret::class, 'throttle:ai-internal'])
    ->group(function () {
        Route::get('/summary', [AiDataBridgeController::class, 'summary'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/charts/staff-by-unit', [AiDataBridgeController::class, 'staffByUnitChart'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/charts/qualifications-ranks', [AiDataBridgeController::class, 'qualificationsAndRanksChart'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/charts/countries-universities', [AiExtendedBridgeController::class, 'countriesAndUniversitiesChart'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/charts/hiring-timeline', [AiExtendedBridgeController::class, 'hiringTimeline'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/charts/unit-composition', [AiExtendedBridgeController::class, 'unitCompositionStacked'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/charts/contract-wages', [AiExtendedBridgeController::class, 'contractWages'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/analytics/diagnostic', [AiExtendedBridgeController::class, 'executiveDiagnostic'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/analytics/cross-tab', [AiExtendedBridgeController::class, 'crossTab'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/experts/match', [AiExtendedBridgeController::class, 'expertMatch'])->middleware(EnsureAiOperationPermission::class.':employees.view');
        Route::get('/reports/matrix', [AiExtendedBridgeController::class, 'officialMatrix'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/forecast/retirement', [AiDataBridgeController::class, 'ageAndRetirementForecast'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/forecast/simulate', [AiExtendedBridgeController::class, 'simulateRetirement'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/forecast/gaps', [AiExtendedBridgeController::class, 'departmentStaffingGaps'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/forecast/promotions', [AiExtendedBridgeController::class, 'promotionEligibility'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/forecast/service-retirees', [AiArchiveAndExportBridgeController::class, 'serviceRetirees'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/employees/search', [AiDataBridgeController::class, 'searchEmployees'])->middleware(EnsureAiOperationPermission::class.':employees.view');
        Route::get('/employees/profile', [AiDataBridgeController::class, 'employeeProfile'])->middleware(EnsureAiOperationPermission::class.':employees.view');
        Route::get('/employees/documents', [AiDataBridgeController::class, 'employeeDocuments'])->middleware(EnsureAiOperationPermission::class.':archive.view');
        Route::get('/employees/timeline', [AiExtendedBridgeController::class, 'employeeTimeline'])->middleware(EnsureAiOperationPermission::class.':employees.view');
        Route::get('/employees/successors', [AiExtendedBridgeController::class, 'successors'])->middleware(EnsureAiOperationPermission::class.':employees.view');
        Route::get('/employees/compare', [AiExtendedBridgeController::class, 'compareUnits'])->middleware(EnsureAiOperationPermission::class.':employees.view');
        Route::get('/decisions/search', [AiExtendedBridgeController::class, 'searchDecisions'])->middleware(EnsureAiOperationPermission::class.':decisions.view');
        Route::get('/decisions/expiring', [AiExtendedBridgeController::class, 'expiringContractsAndDecisions'])->middleware(EnsureAiOperationPermission::class.':decisions.view');
        Route::get('/archive/completeness', [AiExtendedBridgeController::class, 'archiveCompleteness'])->middleware(EnsureAiOperationPermission::class.':archive.view');
        Route::get('/archive/documents/search', [AiArchiveAndExportBridgeController::class, 'searchDocuments'])->middleware(EnsureAiOperationPermission::class.':archive.view');
        Route::get('/archive/document-link', [AiArchiveAndExportBridgeController::class, 'documentLink'])->middleware(EnsureAiOperationPermission::class.':archive.view');
        Route::get('/archive/document', [AiArchiveAndExportBridgeController::class, 'downloadDocumentBytes'])->middleware(EnsureAiOperationPermission::class.':archive.view');
        Route::get('/decisions/leaves', [AiArchiveAndExportBridgeController::class, 'leavesAndSecondments'])->middleware(EnsureAiOperationPermission::class.':decisions.view');
        Route::post('/reports/export-link', [AiArchiveAndExportBridgeController::class, 'exportReportLink'])->middleware(EnsureAiOperationPermission::class.':reports.export');
        Route::post('/reports/export-table', [AiArchiveAndExportBridgeController::class, 'exportTableCsv'])->middleware(EnsureAiOperationPermission::class.':reports.export');
        Route::get('/quality/scan', [AiExtendedBridgeController::class, 'scanDataQuality'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/quality/naming', [AiExtendedBridgeController::class, 'findInconsistentNaming'])->middleware(EnsureAiOperationPermission::class.':reports.view');
        Route::get('/change-requests/pending', [AiExtendedBridgeController::class, 'pendingChangeRequests'])->middleware(EnsureAiOperationPermission::class.':change_requests.view');
        Route::get('/audit/summary', [AiExtendedBridgeController::class, 'auditSummary'])->middleware(EnsureAiOperationPermission::class.':audit_logs.view');
        Route::get('/decisions-support/committee', [AiDecisionBridgeController::class, 'committee'])->middleware(EnsureAiOperationPermission::class.':decisions.view');
        Route::get('/decisions-support/unit-scorecard', [AiDecisionBridgeController::class, 'unitScorecard'])->middleware(EnsureAiOperationPermission::class.':decisions.view');
        Route::get('/decisions-support/recruitment-priorities', [AiDecisionBridgeController::class, 'recruitmentPriorities'])->middleware(EnsureAiOperationPermission::class.':decisions.view');
        Route::get('/decisions-support/impact-simulator', [AiDecisionBridgeController::class, 'impactSimulator'])->middleware(EnsureAiOperationPermission::class.':decisions.view');
        Route::get('/decisions-support/employee-evaluation', [AiDecisionBridgeController::class, 'employeeEvaluation'])->middleware(EnsureAiOperationPermission::class.':employees.view');
        Route::get('/units', [AiDataBridgeController::class, 'units'])->middleware(EnsureAiOperationPermission::class.':master_data.view');
        Route::get('/alerts', [AiDataBridgeController::class, 'alerts'])->middleware(EnsureAiOperationPermission::class.':dashboard.view');
    });
