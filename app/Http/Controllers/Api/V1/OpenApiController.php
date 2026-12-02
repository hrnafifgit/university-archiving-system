<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * مواصفات OpenAPI 3.1.0 الكاملة لواجهة برمجة التطبيقات REST API v1 (تعمل محلياً دون إنترنت).
 */
class OpenApiController extends Controller
{
    public static function buildSpec(): array
    {
        $serverUrl = rtrim(url('/api/v1'), '/');

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Ibb University Archiving System (UAS) API v1',
                'version' => '1.1.0',
                'description' => 'واجهة التكامل البرمجي الآمنة لمنظومة إدارة وأرشفة كوادر جامعة إب بصيغة JSON ومصادقة Bearer Token مقيّدة بالنطاق الهرمي.',
            ],
            'servers' => [
                ['url' => $serverUrl, 'description' => 'Local / Campus Server'],
            ],
            'components' => [
                'securitySchemes' => [
                    'BearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'UAS-SHA256-Token',
                    ],
                ],
                'schemas' => [
                    'ChangeRequest' => [
                        'type' => 'object',
                        'properties' => [
                            'request_id' => ['type' => 'string', 'format' => 'uuid'],
                            'employee_id' => ['type' => 'string', 'format' => 'uuid'],
                            'requested_by_user_id' => ['type' => 'string', 'format' => 'uuid'],
                            'request_type' => ['type' => 'string', 'enum' => ['modification', 'accreditation']],
                            'change_category' => ['type' => 'string'],
                            'competent_authority' => ['type' => 'string', 'nullable' => true],
                            'request_channel' => ['type' => 'string', 'nullable' => true],
                            'target_table' => ['type' => 'string', 'nullable' => true],
                            'target_record_id' => ['type' => 'string', 'format' => 'uuid', 'nullable' => true],
                            'old_values' => ['type' => 'object', 'nullable' => true],
                            'requested_values' => ['type' => 'object'],
                            'status' => ['type' => 'string', 'enum' => ['pending', 'in_review', 'approved', 'applied', 'rejected']],
                            'notes' => ['type' => 'string', 'nullable' => true],
                            'rejection_reason' => ['type' => 'string', 'nullable' => true],
                            'submitted_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                            'resolved_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        ],
                    ],
                    'Decision' => [
                        'type' => 'object',
                        'properties' => [
                            'decision_id' => ['type' => 'string', 'format' => 'uuid'],
                            'decision_number' => ['type' => 'string'],
                            'annual_number' => ['type' => 'string', 'nullable' => true],
                            'decision_year' => ['type' => 'integer', 'nullable' => true],
                            'decision_type_id' => ['type' => 'string', 'format' => 'uuid'],
                            'decision_type' => ['type' => 'string', 'nullable' => true],
                            'employee_id' => ['type' => 'string', 'format' => 'uuid', 'nullable' => true],
                            'employee_name' => ['type' => 'string', 'nullable' => true],
                            'employee_number' => ['type' => 'string', 'nullable' => true],
                            'issue_date' => ['type' => 'string', 'format' => 'date', 'nullable' => true],
                            'effective_start_date' => ['type' => 'string', 'format' => 'date', 'nullable' => true],
                            'effective_end_date' => ['type' => 'string', 'format' => 'date', 'nullable' => true],
                            'is_valid' => ['type' => 'boolean'],
                            'statement' => ['type' => 'string', 'nullable' => true],
                            'notes' => ['type' => 'string', 'nullable' => true],
                            'created_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                        ],
                    ],
                ],
            ],
            'paths' => [
                '/ping' => [
                    'get' => [
                        'tags' => ['System'],
                        'summary' => 'فحص نبض وجاهزية API v1',
                        'responses' => ['200' => ['description' => 'الخدمة متاحة']],
                    ],
                ],
                '/openapi.json' => [
                    'get' => [
                        'tags' => ['System'],
                        'summary' => 'مخطط OpenAPI 3.1.0 JSON القياسي',
                        'responses' => ['200' => ['description' => 'مواصفات OpenAPI 3.1.0']],
                    ],
                ],
                '/auth/token' => [
                    'post' => [
                        'tags' => ['Auth'],
                        'summary' => 'إصدار رمز Bearer Token بالتحقق من اسم المستخدم وكلمة المرور',
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['username', 'password'],
                                        'properties' => [
                                            'username' => ['type' => 'string'],
                                            'password' => ['type' => 'string'],
                                            'token_name' => ['type' => 'string'],
                                            'abilities' => ['type' => 'string', 'enum' => ['read', 'read,write']],
                                            'expires_days' => ['type' => 'integer'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['201' => ['description' => 'تم إصدار الرمز'], '401' => ['description' => 'بيانات غير صحيحة']],
                    ],
                    'delete' => [
                        'tags' => ['Auth'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'إلغاء رمز Bearer Token الحالي',
                        'responses' => ['200' => ['description' => 'تم إلغاء الرمز بنجاح']],
                    ],
                ],
                '/me' => [
                    'get' => [
                        'tags' => ['Auth'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'بيانات المستخدم الحالي والصلاحيات والنطاق',
                        'responses' => ['200' => ['description' => 'بيانات الحساب']],
                    ],
                ],
                '/auth/tokens' => [
                    'get' => [
                        'tags' => ['Auth'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'استعراض رموز API النشطة الخاصة بالمستخدم',
                        'responses' => ['200' => ['description' => 'قائمة الرموز']],
                    ],
                ],
                '/auth/tokens/{tokenId}' => [
                    'delete' => [
                        'tags' => ['Auth'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'إلغاء رمز API محدد بالمعرف',
                        'parameters' => [
                            ['name' => 'tokenId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'تم إلغاء الرمز'], '403' => ['description' => 'مرفوض'], '404' => ['description' => 'الرمز غير موجود']],
                    ],
                ],
                '/employees' => [
                    'get' => [
                        'tags' => ['Employees'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'دليل الكوادر المقيد بالنطاق التنظيمي مع فلاتر وتقسيم صفحات',
                        'parameters' => [
                            ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'staff_type', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => ['200' => ['description' => 'قائمة الكوادر']],
                    ],
                ],
                '/employees/search' => [
                    'get' => [
                        'tags' => ['Employees'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'بحث فوري مطبّع بالاسم أو الرقم الوظيفي أو الوطني',
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']],
                        ],
                        'responses' => ['200' => ['description' => 'نتائج مطابقة']],
                    ],
                ],
                '/employees/{id}' => [
                    'get' => [
                        'tags' => ['Employees'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'ملف الكادر الكامل 360°',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'تفاصيل الكادر'], '404' => ['description' => 'غير موجود أو خارج النطاق']],
                    ],
                ],
                '/employees/{id}/documents' => [
                    'get' => [
                        'tags' => ['Employees'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'وثائق الكادر المصرح بالاطلاع عليها',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'قائمة وثائق الموظف'], '404' => ['description' => 'غير موجود أو خارج النطاق']],
                    ],
                ],
                '/employees/{id}/contracts' => [
                    'get' => [
                        'tags' => ['Employees'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'عقود المتعاقد بالساعات المرتبطة بالكادر',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'قائمة العقود'], '404' => ['description' => 'غير موجود أو خارج النطاق']],
                    ],
                    'post' => [
                        'tags' => ['Employees'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'إضافة أو مزامنة عقد متعاقد بالساعات (يتطلب ability: write + employees.create)',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['wage_system', 'contract_start_date'],
                                        'properties' => [
                                            'contract_number' => ['type' => 'string'],
                                            'wage_system' => ['type' => 'string', 'enum' => ['hourly', 'monthly']],
                                            'approved_wage' => ['type' => 'number'],
                                            'weekly_hours' => ['type' => 'integer'],
                                            'contract_start_date' => ['type' => 'string', 'format' => 'date'],
                                            'contract_end_date' => ['type' => 'string', 'format' => 'date'],
                                            'notes' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['201' => ['description' => 'تم حفظ العقد'], '403' => ['description' => 'مرفوض'], '404' => ['description' => 'غير موجود']],
                    ],
                ],
                '/decisions' => [
                    'get' => [
                        'tags' => ['Decisions'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'قائمة القرارات الإدارية (decisions.view)',
                        'responses' => ['200' => ['description' => 'سجل القرارات']],
                    ],
                    'post' => [
                        'tags' => ['Decisions'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'إصدار قرار إداري جديد وإرفاق وثيقته (يتطلب ability: write + decisions.create)',
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'multipart/form-data' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['employee_id', 'decision_type_id', 'decision_number', 'issue_date', 'effective_start_date'],
                                        'properties' => [
                                            'employee_id' => ['type' => 'string', 'format' => 'uuid'],
                                            'decision_type_id' => ['type' => 'string', 'format' => 'uuid'],
                                            'decision_number' => ['type' => 'string'],
                                            'issue_date' => ['type' => 'string', 'format' => 'date'],
                                            'effective_start_date' => ['type' => 'string', 'format' => 'date'],
                                            'effective_end_date' => ['type' => 'string', 'format' => 'date'],
                                            'is_valid' => ['type' => 'boolean'],
                                            'notes' => ['type' => 'string'],
                                            'decision_file' => ['type' => 'string', 'format' => 'binary'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['201' => ['description' => 'تم إصدار القرار'], '403' => ['description' => 'صلاحية أو نطاق غير كافٍ']],
                    ],
                ],
                '/decisions/{id}' => [
                    'get' => [
                        'tags' => ['Decisions'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'تفاصيل قرار إداري محدد',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'تفاصيل القرار'], '404' => ['description' => 'القرار غير موجود']],
                    ],
                ],
                '/documents' => [
                    'get' => [
                        'tags' => ['Archive'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'قائمة الوثائق المصرح بها (مع حجب السرية)',
                        'responses' => ['200' => ['description' => 'سجل الوثائق']],
                    ],
                    'post' => [
                        'tags' => ['Archive'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'أرشفة وثيقة جديدة ورفع نسختها الأولى (يتطلب ability: write + archive.create)',
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'multipart/form-data' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['employee_id', 'document_type_id', 'document_title', 'document_file'],
                                        'properties' => [
                                            'employee_id' => ['type' => 'string', 'format' => 'uuid'],
                                            'document_type_id' => ['type' => 'string', 'format' => 'uuid'],
                                            'document_title' => ['type' => 'string'],
                                            'is_confidential' => ['type' => 'boolean'],
                                            'document_file' => ['type' => 'string', 'format' => 'binary'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['201' => ['description' => 'تم أرشفة الوثيقة'], '403' => ['description' => 'صلاحية أو نطاق غير كافٍ']],
                    ],
                ],
                '/documents/versions/{versionId}' => [
                    'get' => [
                        'tags' => ['Archive'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'بيانات نسخة وثيقة محددة وبصمة SHA-256',
                        'parameters' => [
                            ['name' => 'versionId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'بيانات النسخة'], '403' => ['description' => 'محجوب للسرية'], '404' => ['description' => 'غير موجود']],
                    ],
                ],
                '/documents/versions/{versionId}/download' => [
                    'get' => [
                        'tags' => ['Archive'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'تنزيل ملف نسخة الوثيقة بعد فك التشفير',
                        'parameters' => [
                            ['name' => 'versionId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'تدفق الملف'], '403' => ['description' => 'محجوب للسرية'], '404' => ['description' => 'غير موجود']],
                    ],
                ],
                '/documents/{documentId}/versions' => [
                    'get' => [
                        'tags' => ['Archive'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'استعراض كافة إصدارات وثيقة',
                        'parameters' => [
                            ['name' => 'documentId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'قائمة الإصدارات']],
                    ],
                    'post' => [
                        'tags' => ['Archive'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'رفع وترقية إصدار جديد لوثيقة مع حساب SHA-256 (يتطلب ability: write + archive.create)',
                        'parameters' => [
                            ['name' => 'documentId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'multipart/form-data' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['document_file'],
                                        'properties' => [
                                            'document_file' => ['type' => 'string', 'format' => 'binary'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['201' => ['description' => 'تم رفع الإصدار الجديد']],
                    ],
                ],
                '/change-requests' => [
                    'get' => [
                        'tags' => ['Workflow'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'سجل طلبات التعديل حسب النطاق',
                        'responses' => ['200' => ['description' => 'قائمة الطلبات']],
                    ],
                    'post' => [
                        'tags' => ['Workflow'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'تقديم طلب تعديل بيانات كادر',
                        'responses' => ['201' => ['description' => 'تم تقديم الطلب']],
                    ],
                ],
                '/change-requests/{id}/process' => [
                    'post' => [
                        'tags' => ['Workflow'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'اعتماد أو رفض طلب تعديل (يتطلب ability: write + change_requests.approve)',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['action', 'approval_level'],
                                        'properties' => [
                                            'action' => ['type' => 'string', 'enum' => ['approved', 'rejected', 'revision_requested', 'forwarded']],
                                            'approval_level' => ['type' => 'string', 'enum' => ['dept', 'faculty', 'university', 'system']],
                                            'notes' => ['type' => 'string'],
                                            'digital_signature' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => ['200' => ['description' => 'تمت المعالجة'], '403' => ['description' => 'مرفوض']],
                    ],
                ],
                '/stats/dashboard' => [
                    'get' => [
                        'tags' => ['Analytics'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'ملخص إحصائيات لوحة المؤشرات (reports.view)',
                        'responses' => ['200' => ['description' => 'بيانات المؤشرات']],
                    ],
                ],
                '/stats/staff-by-unit' => [
                    'get' => [
                        'tags' => ['Analytics'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'توزيع الكادر على الوحدات التنظيمية',
                        'responses' => ['200' => ['description' => 'إحصائية الوحدات']],
                    ],
                ],
                '/stats/staff-by-type' => [
                    'get' => [
                        'tags' => ['Analytics'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'توزيع الكادر حسب التصنيف الوظيفي',
                        'responses' => ['200' => ['description' => 'إحصائية التصنيفات']],
                    ],
                ],
                '/stats/staff-by-rank' => [
                    'get' => [
                        'tags' => ['Analytics'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'توزيع الكادر الأكاديمي حسب الرتبة العلمية',
                        'responses' => ['200' => ['description' => 'إحصائية الرتب']],
                    ],
                ],
                '/stats/matrices/{matrix}' => [
                    'get' => [
                        'tags' => ['Analytics'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'المصفوفات الإحصائية الرسمية (eh1..eh9, star1, official)',
                        'parameters' => [
                            ['name' => 'matrix', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'enum' => ['eh1', 'eh2', 'eh3', 'eh4', 'eh5', 'eh6', 'eh7', 'eh8', 'eh9', 'star1', 'official']]],
                            ['name' => 'college_id', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'uuid']],
                        ],
                        'responses' => ['200' => ['description' => 'بيانات المصفوفة'], '404' => ['description' => 'رمز المصفوفة غير مدعوم']],
                    ],
                ],
            ],
        ];
    }

    public function __invoke(): JsonResponse
    {
        return response()->json(self::buildSpec());
    }
}
