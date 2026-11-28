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
                        'responses' => ['200' => ['description' => 'تم إصدار الرمز'], '401' => ['description' => 'بيانات غير صحيحة']],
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
                '/decisions' => [
                    'get' => [
                        'tags' => ['Decisions'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'قائمة القرارات الإدارية (manage_decisions)',
                        'responses' => ['200' => ['description' => 'سجل القرارات']],
                    ],
                    'post' => [
                        'tags' => ['Decisions'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'إصدار قرار إداري جديد وإرفاق وثيقته (يتطلب ability: write + manage_decisions)',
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
                '/documents' => [
                    'get' => [
                        'tags' => ['Archive'],
                        'security' => [['BearerAuth' => []]],
                        'summary' => 'قائمة الوثائق المصرح بها (مع حجب السرية)',
                        'responses' => ['200' => ['description' => 'سجل الوثائق']],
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
                        'summary' => 'رفع وترقية إصدار جديد لوثيقة مع حساب SHA-256 (يتطلب ability: write + manage_archive)',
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
                        'summary' => 'اعتماد أو رفض طلب تعديل (يتطلب ability: write + approve_change_requests)',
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
                        'summary' => 'ملخص إحصائيات لوحة المؤشرات (view_reports)',
                        'responses' => ['200' => ['description' => 'بيانات المؤشرات']],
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
