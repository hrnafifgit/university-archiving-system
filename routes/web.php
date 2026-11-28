<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupMaintenanceController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DeveloperDocsController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\EmployeeOperationsController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\QuickAddController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SystemHealthController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureDesktopAuthenticated;
use App\Http\Middleware\EnsureHasPermission;
use Illuminate\Support\Facades\Route;

// مسارات المصادقة وتسجيل الدخول وإنشاء الحساب مع حماية Throttling
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.post');
Route::post('/login/quick-role', [AuthController::class, 'quickLogin'])->name('login.quick_role');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// كافة مسارات النظام محمية بواسطة جلسة المصادقة المباشرة
Route::middleware([EnsureDesktopAuthenticated::class])->group(function () {

    // لوحة العمليات المركزية
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search/global', GlobalSearchController::class)->name('search.global');

    // بوابة الحساب الذاتي والأمان وإدارة رموز API
    Route::get('/account', [AccountSecurityController::class, 'show'])->name('account.show');
    Route::get('/developer/api-docs', DeveloperDocsController::class)->name('developer.api_docs');
    Route::post('/account/password', [AccountSecurityController::class, 'updatePassword'])->name('account.password.update');
    Route::post('/account/tokens', [AccountSecurityController::class, 'storeToken'])->name('account.tokens.store');
    Route::delete('/account/tokens/{tokenId}', [AccountSecurityController::class, 'revokeToken'])->name('account.tokens.destroy');

    // دليل وسجلات الكادر (CRUD) واستيراد وتصدير Excel
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('/employees/export', [EmployeeController::class, 'export'])->middleware(EnsureHasPermission::class.':view_reports')->name('employees.export');
    Route::post('/employees/bulk-export', [EmployeeController::class, 'bulkExport'])->middleware(EnsureHasPermission::class.':view_reports')->name('employees.bulk_export');
    Route::post('/employees/bulk-transfer', [EmployeeController::class, 'bulkTransfer'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.bulk_transfer');
    Route::post('/employees/bulk-status', [EmployeeController::class, 'bulkStatus'])->middleware(EnsureHasPermission::class.':delete_employees')->name('employees.bulk_status');
    Route::get('/employees/search', [EmployeeController::class, 'search'])->name('employees.search');
    Route::middleware([EnsureHasPermission::class.':manage_employees'])->group(function () {
        Route::get('/employees/import', [EmployeeImportController::class, 'index'])->name('employees.import.index');
        Route::get('/employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
        Route::post('/employees/import/preview', [EmployeeImportController::class, 'preview'])->name('employees.import.preview');
        Route::post('/employees/import/commit', [EmployeeImportController::class, 'commit'])->name('employees.import.commit');
    });
    Route::get('/employees/create', [EmployeeController::class, 'create'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.create');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.store');
    Route::get('/employees/{id}', [EmployeeController::class, 'show'])->whereUuid('id')->name('employees.show');
    Route::post('/employees/{id}/restore', [EmployeeController::class, 'restore'])->whereUuid('id')->middleware(EnsureHasPermission::class.':delete_employees')->name('employees.restore');
    Route::delete('/employees/{id}', [EmployeeController::class, 'destroy'])->whereUuid('id')->middleware(EnsureHasPermission::class.':delete_employees')->name('employees.destroy');

    // عمليات الملف الموحد التكميلية 360° (Modals & Actions)
    Route::put('/employees/{id}/basic', [EmployeeOperationsController::class, 'updateBasic'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.update.basic');
    Route::put('/employees/{id}/academic', [EmployeeOperationsController::class, 'updateAcademic'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.update.academic');
    Route::put('/employees/{id}/administrative', [EmployeeOperationsController::class, 'updateAdministrative'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.update.administrative');
    Route::put('/employees/{id}/hourly', [EmployeeOperationsController::class, 'updateHourly'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.update.hourly');

    // عقود المتعاقدين (contractor_contracts 1:N + طباعة نموذج العقد PDF)
    Route::post('/employees/{id}/contracts', [EmployeeOperationsController::class, 'storeContract'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.contracts.store');
    Route::put('/employees/{id}/contracts/{contractId}', [EmployeeOperationsController::class, 'updateContract'])->whereUuid(['id', 'contractId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.contracts.update');
    Route::delete('/employees/{id}/contracts/{contractId}', [EmployeeOperationsController::class, 'deleteContract'])->whereUuid(['id', 'contractId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.contracts.destroy');
    Route::get('/employees/{id}/contracts/{contractId}/print', [EmployeeOperationsController::class, 'printContract'])->whereUuid(['id', 'contractId'])->name('employees.contracts.print');

    // علاقة يعمل_في التاريخية (تنقلات الوحدات التنظيمية)
    Route::post('/employees/{id}/units', [EmployeeOperationsController::class, 'storeUnitAssignment'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.units.store');
    Route::put('/employees/{id}/units/{assignmentId}', [EmployeeOperationsController::class, 'updateUnitAssignment'])->whereUuid(['id', 'assignmentId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.units.update');
    Route::delete('/employees/{id}/units/{assignmentId}', [EmployeeOperationsController::class, 'deleteUnitAssignment'])->whereUuid(['id', 'assignmentId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.units.destroy');

    // علاقة يتدرج_برتبة التاريخية (تدرج الرتب العلمية للأكاديمي)
    Route::post('/employees/{id}/ranks', [EmployeeOperationsController::class, 'storeRankHistory'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.ranks.store');
    Route::put('/employees/{id}/ranks/{rankHistoryId}', [EmployeeOperationsController::class, 'updateRankHistory'])->whereUuid(['id', 'rankHistoryId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.ranks.update');
    Route::delete('/employees/{id}/ranks/{rankHistoryId}', [EmployeeOperationsController::class, 'deleteRankHistory'])->whereUuid(['id', 'rankHistoryId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.ranks.destroy');

    // السجل الوظيفي (الحالة والموقف والمسمى والدرجة)
    Route::post('/employees/{id}/assignments', [EmployeeOperationsController::class, 'storeAssignment'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.assignments.store');
    Route::put('/employees/{id}/assignments/{assignmentId}', [EmployeeOperationsController::class, 'updateAssignment'])->whereUuid(['id', 'assignmentId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.assignments.update');
    Route::delete('/employees/{id}/assignments/{assignmentId}', [EmployeeOperationsController::class, 'deleteAssignment'])->whereUuid(['id', 'assignmentId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.assignments.destroy');

    // كشوف الراتب المستقلة (كيان كشف راتب الضعيف)
    Route::post('/employees/{id}/payrolls', [EmployeeOperationsController::class, 'storePayrollRecord'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.payrolls.store');
    Route::put('/employees/{id}/payrolls/{payrollId}', [EmployeeOperationsController::class, 'updatePayrollRecord'])->whereUuid(['id', 'payrollId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.payrolls.update');
    Route::delete('/employees/{id}/payrolls/{payrollId}', [EmployeeOperationsController::class, 'deletePayrollRecord'])->whereUuid(['id', 'payrollId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.payrolls.destroy');

    // المؤهلات والوثائق
    Route::post('/employees/{id}/qualifications', [EmployeeOperationsController::class, 'storeQualification'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.qualifications.store');
    Route::put('/employees/{employeeId}/qualifications/{qualId}', [EmployeeOperationsController::class, 'updateQualification'])->whereUuid(['employeeId', 'qualId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.qualifications.update');
    Route::delete('/employees/{employeeId}/qualifications/{qualId}', [EmployeeOperationsController::class, 'deleteQualification'])->whereUuid(['employeeId', 'qualId'])->middleware(EnsureHasPermission::class.':manage_employees')->name('employees.qualifications.destroy');
    Route::get('/employees/{id}/documents/download-zip', [EmployeeOperationsController::class, 'downloadDocumentsZip'])->whereUuid('id')->name('employees.documents.zip');
    Route::post('/employees/{id}/documents', [EmployeeOperationsController::class, 'storeDocument'])->whereUuid('id')->middleware(EnsureHasPermission::class.':manage_archive')->name('employees.documents.store');
    Route::delete('/employees/{employeeId}/documents/{docId}', [EmployeeOperationsController::class, 'deleteDocument'])->whereUuid(['employeeId', 'docId'])->middleware(EnsureHasPermission::class.':delete_archive')->name('employees.documents.destroy');

    // منظومة سير العمل وطلبات التعديل والموافقات الرقمية
    Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change_requests.index');
    Route::post('/change-requests', [ChangeRequestController::class, 'store'])->middleware(EnsureHasPermission::class.':manage_change_requests')->name('change_requests.store');
    Route::post('/change-requests/bulk-process', [ChangeRequestController::class, 'bulkProcess'])->middleware(EnsureHasPermission::class.':approve_change_requests')->name('change_requests.bulk_process');
    Route::post('/change-requests/{id}/process', [ChangeRequestController::class, 'process'])->whereUuid('id')->middleware(EnsureHasPermission::class.':approve_change_requests')->name('change_requests.process');
    Route::get('/change-requests/{id}/print', [ChangeRequestController::class, 'print'])->whereUuid('id')->name('change_requests.print');
    Route::post('/change-requests/submit', [ChangeRequestController::class, 'store'])->middleware(EnsureHasPermission::class.':manage_change_requests')->name('change_requests.submit');
    Route::get('/change-requests/list', [ChangeRequestController::class, 'index'])->name('change-requests.index');

    // مركز التقارير وبيان الحالة والمصفوفات الإحصائية
    Route::middleware([EnsureHasPermission::class.':view_reports'])->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/reports/matrix-export/{matrix}', [ReportController::class, 'exportMatrix'])->name('reports.matrix.export');
        Route::get('/reports/decisions', [DecisionController::class, 'report'])->name('reports.decisions');
        Route::get('/reports/contractors', [DecisionController::class, 'contractorsReport'])->name('reports.contractors');
    });

    // إدارة الهيكل والبيانات المرجعية
    Route::middleware([EnsureHasPermission::class.':manage_master_data'])->group(function () {
        Route::get('/master-data', [MasterDataController::class, 'index'])->name('master_data.index');

        // 1. الكليات والأقسام
        Route::post('/master-data/units', [MasterDataController::class, 'storeUnit'])->name('master_data.units.store');
        Route::put('/master-data/units/{id}', [MasterDataController::class, 'updateUnit'])->whereUuid('id')->name('master_data.units.update');
        Route::delete('/master-data/units/{id}', [MasterDataController::class, 'destroyUnit'])->whereUuid('id')->name('master_data.units.destroy');

        // 2. الرتب العلمية
        Route::post('/master-data/ranks', [MasterDataController::class, 'storeRank'])->name('master_data.ranks.store');
        Route::put('/master-data/ranks/{id}', [MasterDataController::class, 'updateRank'])->whereUuid('id')->name('master_data.ranks.update');
        Route::delete('/master-data/ranks/{id}', [MasterDataController::class, 'destroyRank'])->whereUuid('id')->name('master_data.ranks.destroy');

        // 3. أنواع الوثائق
        Route::post('/master-data/doc-types', [MasterDataController::class, 'storeDocType'])->name('master_data.doctypes.store');
        Route::put('/master-data/doc-types/{id}', [MasterDataController::class, 'updateDocType'])->whereUuid('id')->name('master_data.doctypes.update');
        Route::delete('/master-data/doc-types/{id}', [MasterDataController::class, 'destroyDocType'])->whereUuid('id')->name('master_data.doctypes.destroy');

        // 4. الدرجات الوظيفية
        Route::post('/master-data/grades', [MasterDataController::class, 'storeGrade'])->name('master_data.grades.store');
        Route::put('/master-data/grades/{id}', [MasterDataController::class, 'updateGrade'])->whereUuid('id')->name('master_data.grades.update');
        Route::delete('/master-data/grades/{id}', [MasterDataController::class, 'destroyGrade'])->whereUuid('id')->name('master_data.grades.destroy');

        // 5. الحالات الوظيفية
        Route::post('/master-data/statuses', [MasterDataController::class, 'storeStatus'])->name('master_data.statuses.store');
        Route::put('/master-data/statuses/{id}', [MasterDataController::class, 'updateStatus'])->name('master_data.statuses.update');
        Route::delete('/master-data/statuses/{id}', [MasterDataController::class, 'destroyStatus'])->name('master_data.statuses.destroy');

        // 6. المواقف الوظيفية (جديد وفق المخطط)
        Route::post('/master-data/positions', [MasterDataController::class, 'storeJobPosition'])->name('master_data.positions.store');
        Route::put('/master-data/positions/{id}', [MasterDataController::class, 'updateJobPosition'])->name('master_data.positions.update');
        Route::delete('/master-data/positions/{id}', [MasterDataController::class, 'destroyJobPosition'])->name('master_data.positions.destroy');

        // 7. حالات كشف الراتب (جديد وفق المخطط)
        Route::post('/master-data/payroll-statuses', [MasterDataController::class, 'storePayrollStatus'])->name('master_data.payroll_statuses.store');
        Route::put('/master-data/payroll-statuses/{id}', [MasterDataController::class, 'updatePayrollStatus'])->name('master_data.payroll_statuses.update');
        Route::delete('/master-data/payroll-statuses/{id}', [MasterDataController::class, 'destroyPayrollStatus'])->name('master_data.payroll_statuses.destroy');

        // 8. المسميات الوظيفية
        Route::post('/master-data/job-titles', [MasterDataController::class, 'storeJobTitle'])->name('master_data.jobtitles.store');
        Route::put('/master-data/job-titles/{id}', [MasterDataController::class, 'updateJobTitle'])->whereUuid('id')->name('master_data.jobtitles.update');
        Route::delete('/master-data/job-titles/{id}', [MasterDataController::class, 'destroyJobTitle'])->whereUuid('id')->name('master_data.jobtitles.destroy');

        // 9. أنواع القرارات
        Route::post('/master-data/decision-types', [MasterDataController::class, 'storeDecisionType'])->name('master_data.decisiontypes.store');
        Route::put('/master-data/decision-types/{id}', [MasterDataController::class, 'updateDecisionType'])->name('master_data.decisiontypes.update');
        Route::delete('/master-data/decision-types/{id}', [MasterDataController::class, 'destroyDecisionType'])->name('master_data.decisiontypes.destroy');

        // 10. الجامعات
        Route::post('/master-data/universities', [MasterDataController::class, 'storeUniversity'])->name('master_data.universities.store');
        Route::put('/master-data/universities/{id}', [MasterDataController::class, 'updateUniversity'])->whereUuid('id')->name('master_data.universities.update');
        Route::delete('/master-data/universities/{id}', [MasterDataController::class, 'destroyUniversity'])->whereUuid('id')->name('master_data.universities.destroy');

        // 11. التخصصات العلمية
        Route::post('/master-data/specializations', [MasterDataController::class, 'storeSpecialization'])->name('master_data.specializations.store');
        Route::put('/master-data/specializations/{id}', [MasterDataController::class, 'updateSpecialization'])->whereUuid('id')->name('master_data.specializations.update');
        Route::delete('/master-data/specializations/{id}', [MasterDataController::class, 'destroySpecialization'])->whereUuid('id')->name('master_data.specializations.destroy');

        // 12. المستويات العلمية للمؤهلات
        Route::post('/master-data/qual-levels', [MasterDataController::class, 'storeQualificationLevel'])->name('master_data.quallevels.store');
        Route::put('/master-data/qual-levels/{id}', [MasterDataController::class, 'updateQualificationLevel'])->name('master_data.quallevels.update');
        Route::delete('/master-data/qual-levels/{id}', [MasterDataController::class, 'destroyQualificationLevel'])->name('master_data.quallevels.destroy');

        // 13. الدول والجنسيات (Countries)
        Route::post('/master-data/countries', [MasterDataController::class, 'storeCountry'])->name('master_data.countries.store');
        Route::put('/master-data/countries/{id}', [MasterDataController::class, 'updateCountry'])->name('master_data.countries.update');
        Route::delete('/master-data/countries/{id}', [MasterDataController::class, 'destroyCountry'])->name('master_data.countries.destroy');
    });

    // القرارات الإدارية (القراءة مقيدة بنطاق المستخدم عبر EmployeeDecision::visibleTo، والكتابة تتطلب manage_decisions)
    Route::get('/decisions', [DecisionController::class, 'index'])->name('decisions.index');
    Route::middleware([EnsureHasPermission::class.':manage_decisions'])->group(function () {
        Route::post('/decisions', [DecisionController::class, 'store'])->name('decisions.store');
        Route::put('/decisions/{id}', [DecisionController::class, 'update'])->whereUuid('id')->name('decisions.update');
    });
    Route::delete('/decisions/{id}', [DecisionController::class, 'destroy'])->whereUuid('id')->middleware(EnsureHasPermission::class.':delete_decisions')->name('decisions.destroy');

    // المستودع الرقمي ومحرك بحث الأرشيف الإلكتروني
    Route::get('/archive', [ArchiveController::class, 'index'])->name('archive.index');
    Route::get('/archive/compliance', [ArchiveController::class, 'compliance'])->name('archive.compliance');
    Route::get('/archive/{docId}/viewer-meta', [ArchiveController::class, 'viewerMeta'])->whereUuid('docId')->name('archive.viewer_meta');
    Route::post('/archive/upload', [ArchiveController::class, 'storeDirect'])->middleware(EnsureHasPermission::class.':manage_archive')->name('archive.store');
    Route::put('/archive/{docId}', [ArchiveController::class, 'updateMetadata'])->whereUuid('docId')->middleware(EnsureHasPermission::class.':manage_archive')->name('archive.update_metadata');
    Route::post('/archive/{docId}/versions', [ArchiveController::class, 'uploadNewVersion'])->whereUuid('docId')->middleware(EnsureHasPermission::class.':manage_archive')->name('archive.versions.store');
    Route::post('/archive/{docId}/versions/{versionId}/activate', [ArchiveController::class, 'activateVersion'])->whereUuid(['docId', 'versionId'])->middleware(EnsureHasPermission::class.':manage_archive')->name('archive.versions.activate');
    Route::delete('/archive/{docId}/versions/{versionId}', [ArchiveController::class, 'deleteVersion'])->whereUuid(['docId', 'versionId'])->middleware(EnsureHasPermission::class.':delete_archive')->name('archive.versions.destroy');
    Route::delete('/archive/{docId}', [ArchiveController::class, 'destroyDocument'])->whereUuid('docId')->middleware(EnsureHasPermission::class.':delete_archive')->name('archive.destroy');
    Route::get('/archive/preview/{versionId}', [ArchiveController::class, 'preview'])->whereUuid('versionId')->name('archive.preview');
    Route::get('/archive/download/{versionId}', [ArchiveController::class, 'download'])->whereUuid('versionId')->name('archive.download');

    // إدارة الحسابات، مصفوفة الصلاحيات، الصلاحيات الاستثنائية، سجل التدقيق، والنسخ الاحتياطي
    Route::middleware([EnsureHasPermission::class.':manage_users'])->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{id}', [UserController::class, 'update'])->whereUuid('id')->name('users.update');
        Route::post('/users/{id}/toggle', [UserController::class, 'toggleStatus'])->whereUuid('id')->name('users.toggle');
        Route::post('/users/{id}/direct-permissions', [UserController::class, 'updateDirectPermissions'])->whereUuid('id')->name('users.direct_permissions.update');
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereUuid('id')->name('users.destroy');
        Route::post('/users/role-permissions', [UserController::class, 'updateRolePermissions'])->name('users.role_permissions.update');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit_logs.index');

        // النسخ الاحتياطي وفحص سلامة الأرشيف الرقمي
        Route::get('/maintenance/backups', [BackupMaintenanceController::class, 'index'])->name('maintenance.backups.index');
        Route::post('/maintenance/backups', [BackupMaintenanceController::class, 'store'])->name('maintenance.backups.store');
        Route::get('/maintenance/backups/{filename}/download', [BackupMaintenanceController::class, 'download'])->name('maintenance.backups.download');
        Route::post('/maintenance/backups/{filename}/verify', [BackupMaintenanceController::class, 'verify'])->name('maintenance.backups.verify');
        Route::delete('/maintenance/backups/{filename}', [BackupMaintenanceController::class, 'destroy'])->name('maintenance.backups.destroy');
        Route::post('/maintenance/archive-integrity', [BackupMaintenanceController::class, 'verifyArchive'])->name('maintenance.archive.verify');

        // صحة النظام والمهام المجدولة والطوابير (Stage 9)
        Route::get('/maintenance/system', [SystemHealthController::class, 'index'])->name('maintenance.system.index');
        Route::post('/maintenance/system/run', [SystemHealthController::class, 'runTask'])->name('maintenance.system.run');
        Route::post('/maintenance/system/failed-jobs/{id}/retry', [SystemHealthController::class, 'retryFailed'])->name('maintenance.system.retry_failed');
        Route::post('/maintenance/system/failed-jobs/flush', [SystemHealthController::class, 'flushFailed'])->name('maintenance.system.flush_failed');
    });

    // التنبيهات التشغيلية المنسدلة في الشريط العلوي
    Route::post('/alerts/scan', [AlertController::class, 'scan'])->name('alerts.scan');
    Route::post('/alerts/dismiss', [AlertController::class, 'dismiss'])->name('alerts.dismiss');
    Route::post('/alerts/reset', [AlertController::class, 'reset'])->name('alerts.reset');

    // الإضافة السريعة للتصنيفات
    Route::middleware([EnsureHasPermission::class.':manage_master_data'])->group(function () {
        Route::post('/quick-add/unit', [QuickAddController::class, 'storeUnit'])->name('quick.add.unit');
        Route::post('/quick-add/rank', [QuickAddController::class, 'storeRank'])->name('quick.add.rank');
        Route::post('/quick-add/grade', [QuickAddController::class, 'storeGrade'])->name('quick.add.grade');
        Route::post('/quick-add/status', [QuickAddController::class, 'storeStatus'])->name('quick.add.status');
        Route::post('/quick-add/job-position', [QuickAddController::class, 'storeJobPosition'])->name('quick.add.jobposition');
        Route::post('/quick-add/payroll-status', [QuickAddController::class, 'storePayrollStatus'])->name('quick.add.payrollstatus');
        Route::post('/quick-add/doc-type', [QuickAddController::class, 'storeDocType'])->name('quick.add.doctype');
        Route::post('/quick-add/qual-level', [QuickAddController::class, 'storeQualificationLevel'])->name('quick.add.quallevel');
        Route::post('/quick-add/specialization', [QuickAddController::class, 'storeSpecialization'])->name('quick.add.specialization');
        Route::post('/quick-add/job-title', [QuickAddController::class, 'storeJobTitle'])->name('quick.add.jobtitle');
        Route::post('/quick-add/university', [QuickAddController::class, 'storeUniversity'])->name('quick.add.university');
        Route::post('/quick-add/decision-type', [QuickAddController::class, 'storeDecisionType'])->name('quick.add.decisiontype');
    });

});
