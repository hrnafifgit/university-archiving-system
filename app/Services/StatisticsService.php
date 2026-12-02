<?php

namespace App\Services;

use App\Models\AcademicRank;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Support\StaffConstants;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StatisticsService
{
    public static function clearCache(): void
    {
        StaffConstants::clearStatsCache();
    }

    public function getDashboardMetrics(array $filters = [], bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            self::clearCache();
        }

        $version = (int) Cache::get('uas_stats_version', 1);
        $hasCustomFilters = ! empty(array_filter(
            $filters,
            fn ($v, $k) => $k !== 'scope_unit_ids' && ! empty($v) && $v !== 'all',
            ARRAY_FILTER_USE_BOTH
        ));

        $cacheKey = 'uas_v'.$version.'_dashboard_'.($hasCustomFilters || array_key_exists('scope_unit_ids', $filters)
            ? md5(json_encode($filters))
            : 'core');

        try {
            $cached = Cache::get($cacheKey);
            if ($cached && is_array($cached) && ! empty($cached)) {
                foreach ($cached as $item) {
                    if ($item instanceof \__PHP_Incomplete_Class) {
                        $cached = null;
                        break;
                    }
                }
                if ($cached) {
                    return $cached;
                }
            }
        } catch (\Throwable $e) {
            // ignore cache read failures
        }

        $metrics = $this->computeMetrics($filters);

        try {
            Cache::put($cacheKey, $metrics, 600);
        } catch (\Throwable $e) {
            // ignore cache write failures
        }

        return $metrics;
    }

    protected function computeMetrics(array $filters): array
    {
        $collegeId = ! empty($filters['college_id']) && $filters['college_id'] !== 'all' ? $filters['college_id'] : null;
        $rankId = ! empty($filters['rank_id']) && $filters['rank_id'] !== 'all' ? $filters['rank_id'] : null;
        $period = $filters['period'] ?? 'all';
        $scopeUnitIds = array_key_exists('scope_unit_ids', $filters) ? $filters['scope_unit_ids'] : null;
        $dataDomain = $filters['data_domain'] ?? 'all';
        $allowedStaffTypes = ! empty($filters['allowed_staff_types'])
            ? StaffConstants::normalizeStaffTypes($filters['allowed_staff_types'])
            : StaffConstants::normalizeStaffTypes(null, $dataDomain);

        $unitIds = $this->resolveUnitFilter($collegeId, $scopeUnitIds);
        $periodStart = match ($period) {
            'today' => now()->startOfDay(),
            'week' => now()->subDays(7),
            'month' => now()->subMonth(),
            'year' => now()->startOfYear(),
            default => null,
        };

        // 1. المحور الأول: الكادر البشري والأكاديمي وفق علاقة يعمل_في والتدرج العلمي
        $empQuery = $this->buildScopedEmployeeQuery($unitIds, $allowedStaffTypes, $dataDomain, $rankId);
        if (! empty($filters['employee_id'])) {
            $empQuery->where('e.employee_id', $filters['employee_id']);
        }

        $empStats = (clone $empQuery)->selectRaw('
            COUNT(*) as total_employees,
            SUM(CASE WHEN acs.employee_id IS NOT NULL THEN 1 ELSE 0 END) as academic_count,
            SUM(CASE WHEN adm.employee_id IS NOT NULL THEN 1 ELSE 0 END) as admin_count,
            SUM(CASE WHEN hrc.employee_id IS NOT NULL THEN 1 ELSE 0 END) as contract_count,
            SUM(CASE WHEN es.is_active_status = true THEN 1 ELSE 0 END) as active_duty_count
        ')->first();

        $totalEmployees = (int) ($empStats->total_employees ?? 0);
        $academicCount = (int) ($empStats->academic_count ?? 0);
        $adminCount = (int) ($empStats->admin_count ?? 0);
        $contractCount = (int) ($empStats->contract_count ?? 0);
        $activeDutyCount = (int) ($empStats->active_duty_count ?? 0);
        $inactiveDutyCount = max(0, $totalEmployees - $activeDutyCount);

        $femaleCount = (clone $empQuery)->whereIn('e.gender', ['female', 'F', 'f', 'أنثى', 'انثى'])->count();
        $maleCount = max(0, $totalEmployees - $femaleCount);

        $scopedEmpIdsSub = (clone $empQuery)->select('e.employee_id');

        // توزيع الرتب العلمية عبر يتدرج_برتبة (مقيد بالنطاق المكاني والنوعي)
        $ranksDistribution = DB::table('academic_ranks as ar')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('ar.academic_rank_id', '=', 'arh.academic_rank_id')
                    ->where('arh.is_current', '=', true)
                    ->whereNull('arh.end_date');
            })
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'arh.employee_id', '=', 'se.employee_id')
            ->select(
                'ar.academic_rank_id',
                'ar.rank_name_ar',
                'ar.rank_order',
                DB::raw('COUNT(se.employee_id) as total')
            )
            ->groupBy('ar.academic_rank_id', 'ar.rank_name_ar', 'ar.rank_order')
            ->orderBy('ar.rank_order')
            ->get();

        // توزيع المؤهلات العلمية (مقيد بالنطاق المكاني والنوعي)
        $qualificationsDistribution = DB::table('qualification_levels as ql')
            ->leftJoin('employee_qualifications as eq', 'ql.qualification_level_id', '=', 'eq.qualification_level_id')
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'eq.employee_id', '=', 'se.employee_id')
            ->select(
                'ql.qualification_level_id',
                'ql.level_name_ar',
                'ql.level_order',
                DB::raw('COUNT(DISTINCT se.employee_id) as total')
            )
            ->groupBy('ql.qualification_level_id', 'ql.level_name_ar', 'ql.level_order')
            ->orderBy('ql.level_order')
            ->get();

        // 2. المحور الثاني: الأرشيف والمستودع الرقمي
        $hasCategoryRestriction = $this->hasCategoryRestriction($allowedStaffTypes, $dataDomain);

        $docQuery = DB::table('documents as d');
        if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
            $docQuery->whereIn('d.employee_id', clone $scopedEmpIdsSub);
        }
        if ($periodStart) {
            $docQuery->where('d.created_at', '>=', $periodStart);
        }

        $totalDocuments = (clone $docQuery)->count();

        $documentsByType = DB::table('document_types as dt')
            ->leftJoin('documents as d', function ($j) use ($unitIds, $hasCategoryRestriction, $rankId, $scopedEmpIdsSub, $periodStart) {
                $j->on('dt.document_type_id', '=', 'd.document_type_id');
                if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
                    $j->whereIn('d.employee_id', clone $scopedEmpIdsSub);
                }
                if ($periodStart) {
                    $j->where('d.created_at', '>=', $periodStart);
                }
            })
            ->select(
                'dt.document_type_id',
                'dt.type_name_ar',
                DB::raw('COUNT(d.document_id) as total')
            )
            ->groupBy('dt.document_type_id', 'dt.type_name_ar')
            ->orderByDesc('total')
            ->get();

        $versionQuery = DB::table('document_versions as dv')
            ->join('documents as d', 'dv.document_id', '=', 'd.document_id');
        if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
            $versionQuery->whereIn('d.employee_id', clone $scopedEmpIdsSub);
        }
        if ($periodStart) {
            $versionQuery->where('d.created_at', '>=', $periodStart);
        }

        $storageStats = (clone $versionQuery)
            ->select(
                DB::raw('COALESCE(SUM(dv.file_size_bytes), 0) as total_bytes'),
                DB::raw('COALESCE(AVG(dv.file_size_bytes), 0) as avg_bytes'),
                DB::raw('COUNT(dv.document_version_id) as total_versions')
            )
            ->first();

        $totalBytes = (float) ($storageStats->total_bytes ?? 0);
        $totalStorageMB = round($totalBytes / (1024 * 1024), 2);
        $totalStorageGB = round($totalBytes / (1024 * 1024 * 1024), 3);
        $avgFileSizeKB = round(((float) ($storageStats->avg_bytes ?? 0)) / 1024, 1);

        $storageByMime = (clone $versionQuery)
            ->select(
                DB::raw("COALESCE(NULLIF(dv.mime_type, ''), 'application/octet-stream') as mime"),
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(dv.file_size_bytes), 0) as total_bytes')
            )
            ->groupBy('mime')
            ->orderByDesc('total_bytes')
            ->get()
            ->map(function ($row) {
                $row->size_mb = round(((float) $row->total_bytes) / (1024 * 1024), 2);
                $row->label = str_contains($row->mime, 'pdf')
                    ? 'ملفات PDF'
                    : (str_contains($row->mime, 'image') ? 'صور رقمية' : 'مستندات أخرى');

                return $row;
            });

        $expiredDocumentsCount = 0;
        if (Schema::hasColumn('documents', 'expiry_date')) {
            $expiredDocumentsQuery = DB::table('documents as d')
                ->whereNotNull('d.expiry_date')
                ->whereDate('d.expiry_date', '<', now()->toDateString());
            if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
                $expiredDocumentsQuery->whereIn('d.employee_id', clone $scopedEmpIdsSub);
            }
            $expiredDocumentsCount = $expiredDocumentsQuery->count();
        }

        $documentsWithoutFilesQuery = DB::table('documents as d')
            ->leftJoin('document_versions as dv', 'd.document_id', '=', 'dv.document_id')
            ->whereNull('dv.document_version_id');
        if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
            $documentsWithoutFilesQuery->whereIn('d.employee_id', clone $scopedEmpIdsSub);
        }
        $documentsWithoutFilesCount = $documentsWithoutFilesQuery->count();

        $employeesWithDocsCount = (clone $empQuery)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('documents as d')
                    ->whereColumn('d.employee_id', 'e.employee_id');
            })
            ->count();

        $archiveCompletenessRate = $totalEmployees > 0
            ? round(($employeesWithDocsCount / $totalEmployees) * 100, 1)
            : 0;

        // 3. المحور الثالث: جودة البيانات واكتمال السجلات
        $employeesWithoutDocsCount = max(0, $totalEmployees - $employeesWithDocsCount);

        $employeesWithoutQualCount = (clone $empQuery)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('employee_qualifications as eq')
                    ->whereColumn('eq.employee_id', 'e.employee_id');
            })
            ->count();

        $missingNationalIdCount = (clone $empQuery)
            ->where(function ($q) {
                $q->whereNull('e.national_id')->orWhere('e.national_id', '');
            })
            ->count();

        $missingPhoneCount = (clone $empQuery)
            ->where(function ($q) {
                $q->whereNull('e.phone_number')->orWhere('e.phone_number', '');
            })
            ->count();

        $qualityScore = 100;
        if ($totalEmployees > 0) {
            $penalties = 0;
            $penalties += ($employeesWithoutDocsCount / $totalEmployees) * 35;
            $penalties += ($employeesWithoutQualCount / $totalEmployees) * 25;
            $penalties += ($missingNationalIdCount / $totalEmployees) * 25;
            $penalties += ($missingPhoneCount / $totalEmployees) * 15;
            $qualityScore = max(0, round(100 - $penalties, 1));
        }

        $incompleteQuery = DB::table('employees as e')
            ->join('employee_organizational_units as eou', function ($j) {
                $j->on('e.employee_id', '=', 'eou.employee_id')
                    ->where('eou.is_primary_unit', true)
                    ->whereNull('eou.end_date');
            })
            ->join('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('e.employee_id', '=', 'arh.employee_id')
                    ->where('arh.is_current', true)
                    ->whereNull('arh.end_date');
            })
            ->leftJoin('academic_ranks as ar', 'arh.academic_rank_id', '=', 'ar.academic_rank_id')
            ->where('e.is_active_record', true)
            ->where(function ($q) {
                $q->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))->from('documents')->whereColumn('documents.employee_id', 'e.employee_id');
                })->orWhereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))->from('employee_qualifications')->whereColumn('employee_qualifications.employee_id', 'e.employee_id');
                })->orWhereNull('e.national_id')->orWhere('e.national_id', '');
            });

        if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
            $incompleteQuery->whereIn('e.employee_id', clone $scopedEmpIdsSub);
        }

        $incompleteEmployees = $incompleteQuery
            ->select(
                'e.employee_id',
                'e.employee_number',
                'e.full_name_ar',
                'ou.unit_name_ar as college_name',
                'ar.rank_name_ar',
                'e.national_id',
                'e.phone_number',
                DB::raw('(SELECT COUNT(*) FROM documents WHERE documents.employee_id = e.employee_id) as doc_count'),
                DB::raw('(SELECT COUNT(*) FROM employee_qualifications WHERE employee_qualifications.employee_id = e.employee_id) as qual_count')
            )
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $row->has_national_id = ! empty($row->national_id);
                $row->has_phone_number = ! empty($row->phone_number);
                unset($row->national_id, $row->phone_number);

                return $row;
            });

        // 4. المحور الرابع: الكليات وسعة الهيكل التنظيمي (مقيد بالنطاق المكاني والنوعي)
        $collegesStatsQuery = DB::table('organizational_units as ou')
            ->join('unit_types as ut', 'ou.unit_type_id', '=', 'ut.unit_type_id')
            ->where(function ($q) {
                $q->whereIn('ut.type_code', ['faculty', 'college', 'center', 'institute'])
                    ->orWhere(function ($customTop) {
                        $customTop->where('ut.is_top_branch', true)
                            ->whereNotIn('ut.type_code', ['university', 'administration', 'department', 'office', 'unit', 'other']);
                    });
            })
            ->leftJoin('organizational_units as children', 'ou.organizational_unit_id', '=', 'children.parent_unit_id')
            ->leftJoin('employee_organizational_units as eou', function ($j) {
                $j->on(function ($cond) {
                    $cond->on('ou.organizational_unit_id', '=', 'eou.organizational_unit_id')
                        ->orOn('children.organizational_unit_id', '=', 'eou.organizational_unit_id');
                })
                    ->where('eou.is_primary_unit', true)
                    ->where(function ($activeOrFinal) {
                        $activeOrFinal->whereNull('eou.end_date')
                            ->orWhereNotExists(function ($open) {
                                $open->select(DB::raw(1))
                                    ->from('employee_organizational_units as eou_o')
                                    ->whereColumn('eou_o.employee_id', 'eou.employee_id')
                                    ->where('eou_o.is_primary_unit', true)
                                    ->whereNull('eou_o.end_date');
                            });
                    });
            })
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'eou.employee_id', '=', 'se.employee_id');

        if ($unitIds !== null) {
            if (empty($unitIds)) {
                $collegesStatsQuery->whereRaw('1 = 0');
            } else {
                $collegesStatsQuery->where(function ($q) use ($unitIds) {
                    $q->whereIn('ou.organizational_unit_id', $unitIds)
                        ->orWhereIn('children.organizational_unit_id', $unitIds);
                });
            }
        }

        $collegesStats = $collegesStatsQuery
            ->select(
                'ou.organizational_unit_id',
                'ou.unit_name_ar',
                DB::raw('COUNT(DISTINCT children.organizational_unit_id) as departments_count'),
                DB::raw('COUNT(DISTINCT se.employee_id) as staff_count')
            )
            ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
            ->orderByDesc('staff_count')
            ->get();

        // 5. المحور الخامس: القرارات الإدارية (حالة ساري 0/1)
        $decisionScopeQuery = DB::table('employee_decisions as ed');
        if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
            $decisionScopeQuery->where(function ($q) use ($scopedEmpIdsSub) {
                $q->whereIn('ed.employee_id', clone $scopedEmpIdsSub)
                    ->orWhereExists(function ($sub) use ($scopedEmpIdsSub) {
                        $sub->select(DB::raw(1))
                            ->from('employee_decision_members as edm')
                            ->whereColumn('edm.decision_id', 'ed.decision_id')
                            ->whereIn('edm.employee_id', clone $scopedEmpIdsSub);
                    });
            });
        }
        if ($periodStart) {
            $decisionScopeQuery->where('ed.issue_date', '>=', $periodStart->toDateString());
        }
        $totalDecisions = (clone $decisionScopeQuery)->count();

        $decisionsByStatus = (clone $decisionScopeQuery)
            ->select(
                DB::raw("CASE WHEN ed.is_valid THEN 'سارٍ ونافذ' ELSE 'غير سارٍ / منتهٍ' END as status_name_ar"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('ed.is_valid')
            ->get();

        $decisionsByType = DB::table('decision_types as dt')
            ->leftJoin('employee_decisions as ed', function ($j) use ($unitIds, $hasCategoryRestriction, $rankId, $scopedEmpIdsSub, $periodStart) {
                $j->on('dt.decision_type_id', '=', 'ed.decision_type_id');
                if ($unitIds !== null || $hasCategoryRestriction || $rankId) {
                    $j->where(function ($q) use ($scopedEmpIdsSub) {
                        $q->whereIn('ed.employee_id', clone $scopedEmpIdsSub)
                            ->orWhereExists(function ($sub) use ($scopedEmpIdsSub) {
                                $sub->select(DB::raw(1))
                                    ->from('employee_decision_members as edm')
                                    ->whereColumn('edm.decision_id', 'ed.decision_id')
                                    ->whereIn('edm.employee_id', clone $scopedEmpIdsSub);
                            });
                    });
                }
                if ($periodStart) {
                    $j->where('ed.issue_date', '>=', $periodStart->toDateString());
                }
            })
            ->select('dt.decision_type_id', 'dt.type_name_ar', DB::raw('COUNT(ed.decision_id) as total'))
            ->groupBy('dt.decision_type_id', 'dt.type_name_ar')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        // 6. المحور السادس: سجل الأنشطة والرقابة (معطل افتراضياً عن كاش اللوحة الإحصائية لعدم كشف حركات وعناوين IP لغير المخولين)
        $includeAuditSummary = (bool) ($filters['include_audit_summary'] ?? false);
        $totalAuditLogs = 0;
        $successfulLogins = 0;
        $failedLogins = 0;
        $documentsUploadedLogs = 0;
        $recentAuditLogs = [];

        if ($includeAuditSummary) {
            $auditBase = DB::table('audit_logs');
            if ($periodStart) {
                $auditBase->where('occurred_at', '>=', $periodStart);
            }
            $totalAuditLogs = (clone $auditBase)->count();
            $successfulLogins = (clone $auditBase)->where('action_code', 'LOGIN')->count();
            $failedLogins = (clone $auditBase)->where('action_code', 'LOGIN_FAILED')->count();
            $documentsUploadedLogs = (clone $auditBase)->where('action_code', 'DOCUMENT_UPLOAD')->count();

            $recentAuditLogs = DB::table('audit_logs as al')
                ->leftJoin('app_users as u', 'al.user_id', '=', 'u.user_id')
                ->leftJoin('employees as e', 'u.employee_id', '=', 'e.employee_id')
                ->when($periodStart, fn ($q) => $q->where('al.occurred_at', '>=', $periodStart))
                ->select(
                    'al.audit_log_id',
                    'al.action_code',
                    'al.entity_name',
                    'al.occurred_at',
                    'al.ip_address',
                    'u.username',
                    DB::raw("COALESCE(e.full_name_ar, u.username, 'مستخدم النظام') as user_full_name")
                )
                ->orderByDesc('al.occurred_at')
                ->limit(10)
                ->get()
                ->map(function ($log) {
                    $log->action_label = match ($log->action_code) {
                        'DOCUMENT_UPLOAD' => 'رفع وثيقة جديدة',
                        'DOCUMENT_DELETE' => 'حذف وثيقة',
                        'DOCUMENT_VERSION_UPGRADE' => 'تحديث إصدار وثيقة',
                        'LOGIN' => 'تسجيل دخول ناجح',
                        'LOGIN_FAILED' => 'محاولة دخول فاشلة',
                        'EMPLOYEE_CREATE' => 'إدراج كادر جديد',
                        'EMPLOYEE_UPDATE' => 'تحديث بيانات كادر',
                        'DECISION_CREATE' => 'إصدار قرار إداري',
                        'DB_INSERT' => 'إدراج سجل (Trigger)',
                        'DB_UPDATE' => 'تعديل سجل (Trigger)',
                        'DB_DELETE' => 'حذف سجل (Trigger)',
                        default => $log->action_code,
                    };

                    return (array) $log;
                })->toArray();
        }

        // 7. أحدث السجلات المضافة ضمن النطاق المكاني والنوعي
        $recentEmployeesQuery = Employee::with([
            'currentUnitAssignment.organizationalUnit',
            'academicStaff.currentRankAssignment.academicRank',
            'currentEmployment.jobTitle',
            'currentEmployment.employmentStatus',
        ])
            ->approvedOnly()
            ->ofStaffCategories($allowedStaffTypes)
            ->latest('created_at')
            ->limit(8);

        if ($unitIds !== null) {
            if (empty($unitIds)) {
                $recentEmployeesQuery->whereRaw('1 = 0');
            } else {
                $recentEmployeesQuery->whereHas('unitAssignments', function ($rec) use ($unitIds) {
                    $rec->whereIn('organizational_unit_id', $unitIds)
                        ->where(function ($activeOrFinal) {
                            $activeOrFinal->whereNull('end_date')
                                ->orWhere(function ($finalPrimary) {
                                    $finalPrimary->where('is_primary_unit', true)
                                        ->whereDoesntHave('employee.unitAssignments', fn ($open) => $open->whereNull('end_date'));
                                });
                        });
                });
            }
        }
        $recentEmployees = $recentEmployeesQuery->get();

        // 8. المصفوفات الإحصائية الستة (مقيدة بالنطاق المكاني والنوعي)
        $excelMatrices = $this->computeOfficialMatrices($collegeId, $scopeUnitIds, $allowedStaffTypes, $dataDomain);

        $allCollegesQuery = OrganizationalUnit::whereHas('unitType', function ($q) {
            $q->whereIn('type_code', ['faculty', 'college', 'center', 'institute'])
                ->orWhere(function ($customTop) {
                    $customTop->where('is_top_branch', true)
                        ->whereNotIn('type_code', ['university', 'administration', 'department', 'office', 'unit', 'other']);
                });
        });
        if ($scopeUnitIds !== null) {
            if (empty($scopeUnitIds)) {
                $allCollegesQuery->whereRaw('1 = 0');
            } else {
                $allCollegesQuery->where(function ($q) use ($scopeUnitIds) {
                    $q->whereIn('organizational_unit_id', $scopeUnitIds)
                        ->orWhereHas('children', fn ($c) => $c->whereIn('organizational_unit_id', $scopeUnitIds));
                });
            }
        }
        $allColleges = $allCollegesQuery->orderBy('unit_name_ar')->get(['organizational_unit_id', 'unit_name_ar']);
        $allRanks = AcademicRank::orderBy('rank_order')->get(['academic_rank_id', 'rank_name_ar']);
        $collegesDistribution = $collegesStats;

        return compact(
            'filters',
            'totalEmployees',
            'academicCount',
            'adminCount',
            'contractCount',
            'activeDutyCount',
            'inactiveDutyCount',
            'maleCount',
            'femaleCount',
            'ranksDistribution',
            'qualificationsDistribution',
            'totalDocuments',
            'documentsByType',
            'totalBytes',
            'totalStorageMB',
            'totalStorageGB',
            'avgFileSizeKB',
            'storageByMime',
            'expiredDocumentsCount',
            'documentsWithoutFilesCount',
            'employeesWithDocsCount',
            'archiveCompletenessRate',
            'employeesWithoutDocsCount',
            'employeesWithoutQualCount',
            'missingNationalIdCount',
            'missingPhoneCount',
            'qualityScore',
            'incompleteEmployees',
            'collegesStats',
            'collegesDistribution',
            'totalDecisions',
            'decisionsByStatus',
            'decisionsByType',
            'totalAuditLogs',
            'successfulLogins',
            'failedLogins',
            'documentsUploadedLogs',
            'recentAuditLogs',
            'recentEmployees',
            'excelMatrices',
            'allColleges',
            'allRanks'
        );
    }

    public function computeOfficialMatrices(?string $collegeId = null, ?array $scopeUnitIds = null, array $allowedStaffTypes = ['all'], string $dataDomain = 'all', ?string $employeeId = null): array
    {
        $normalizedTypes = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);
        $version = (int) Cache::get('uas_stats_version', 1);
        $cacheKey = 'uas_v'.$version.'_official_matrices_'.md5(json_encode([$collegeId, $scopeUnitIds, $normalizedTypes, $dataDomain, $employeeId]));

        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        } catch (\Throwable) {
            // ignore cache failure
        }

        $unitIds = $this->resolveUnitFilter($collegeId, $scopeUnitIds);

        $baseQuery = $this->buildScopedEmployeeQuery($unitIds, $normalizedTypes, $dataDomain);
        if ($employeeId !== null) {
            $baseQuery->where('e.employee_id', $employeeId);
        }
        $scopedEmpIdsSub = (clone $baseQuery)->select('e.employee_id');

        // 1. الجنس
        $genderRows = (clone $baseQuery)
            ->select(
                DB::raw("CASE
                    WHEN LOWER(TRIM(e.gender)) IN ('m', 'male', 'ذكر') THEN 'ذكر'
                    WHEN LOWER(TRIM(e.gender)) IN ('f', 'female', 'أنثى', 'انثى') THEN 'أنثى'
                    ELSE 'غير محدد'
                END as name"),
                DB::raw('COUNT(*) as count')
            )
            ->groupBy('name')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($g) => ['name' => $g->name, 'count' => (int) $g->count])
            ->toArray();

        $matrixGender = [
            'chart_title' => 'احصائية عدد الذكور والاناث',
            'header_label' => 'الجنس',
            'header_bg' => 'bg-[#244c6b]',
            'chart_id' => 'chartGender',
            'rows' => $genderRows,
            'total' => array_sum(array_column($genderRows, 'count')),
            'labels' => array_column($genderRows, 'name'),
            'data' => array_column($genderRows, 'count'),
            'colors' => ['#4682b4', '#d9534f', '#a0aec0'],
        ];

        // 2. الدرجة الحالية (الرتبة العلمية عبر يتدرج_برتبة — مقيد بالنطاق المكاني والنوعي)
        $rankQuery = DB::table('academic_ranks as ar')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('ar.academic_rank_id', '=', 'arh.academic_rank_id')
                    ->where('arh.is_current', true)
                    ->whereNull('arh.end_date');
            })
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'arh.employee_id', '=', 'se.employee_id')
            ->select(
                'ar.rank_name_ar as name',
                DB::raw('COUNT(se.employee_id) as count')
            )
            ->groupBy('ar.academic_rank_id', 'ar.rank_name_ar', 'ar.rank_order')
            ->orderBy('ar.rank_order')
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->count])
            ->toArray();

        $matrixRanks = [
            'chart_title' => 'احصائية بحسب الدرجة الحالية',
            'header_label' => 'الدرجة الحالية',
            'header_bg' => 'bg-[#1c6b82]',
            'chart_id' => 'chartRanks',
            'rows' => $rankQuery,
            'total' => array_sum(array_column($rankQuery, 'count')),
            'labels' => array_column($rankQuery, 'name'),
            'data' => array_column($rankQuery, 'count'),
            'color' => '#d0533f',
        ];

        // 3. الموقف الوظيفي (من جدول job_positions)
        $posQuery = (clone $baseQuery)
            ->select(
                DB::raw("COALESCE(NULLIF(TRIM(jp.position_name_ar), ''), 'غير محدد') as name"),
                DB::raw('COUNT(*) as count')
            )
            ->groupBy('name')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($p) => ['name' => $p->name, 'count' => (int) $p->count])
            ->toArray();

        $matrixPosition = [
            'chart_title' => 'احصائية بحسب الموقف الوظيفي',
            'header_label' => 'الموقف الوظيفي',
            'header_bg' => 'bg-[#5c467d]',
            'chart_id' => 'chartPosition',
            'rows' => $posQuery,
            'total' => array_sum(array_column($posQuery, 'count')),
            'labels' => array_column($posQuery, 'name'),
            'data' => array_column($posQuery, 'count'),
            'color' => '#8770a9',
        ];

        // 4. الحالة بكشف الراتب (من كيان كشف راتب وحالة كشف الراتب)
        $payQuery = (clone $baseQuery)
            ->leftJoin(DB::raw('(SELECT DISTINCT ON (employee_id) employee_id, payroll_status_id FROM payroll_records ORDER BY employee_id, payroll_month DESC NULLS LAST, created_at DESC) lp'), 'e.employee_id', '=', 'lp.employee_id')
            ->leftJoin('payroll_statuses as ps', 'lp.payroll_status_id', '=', 'ps.payroll_status_id')
            ->select(
                DB::raw("COALESCE(NULLIF(TRIM(ps.status_name_ar), ''), 'غير محدد') as name"),
                DB::raw('COUNT(*) as count')
            )
            ->groupBy('name')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($p) => ['name' => $p->name, 'count' => (int) $p->count])
            ->toArray();

        $matrixPayroll = [
            'chart_title' => 'احصائية بحسب الحالة ك راتب',
            'header_label' => 'الحالة بكشف الراتب',
            'header_bg' => 'bg-[#4d6637]',
            'chart_id' => 'chartPayroll',
            'rows' => $payQuery,
            'total' => array_sum(array_column($payQuery, 'count')),
            'labels' => array_column($payQuery, 'name'),
            'data' => array_column($payQuery, 'count'),
            'color' => '#cc4c39',
        ];

        // 5. المؤهل العلمي (مقيد بالنطاق المكاني والنوعي)
        $qualQuery = DB::table('qualification_levels as ql')
            ->leftJoin('employee_qualifications as eq', 'ql.qualification_level_id', '=', 'eq.qualification_level_id')
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'eq.employee_id', '=', 'se.employee_id')
            ->select(
                'ql.level_name_ar as name',
                DB::raw('COUNT(DISTINCT se.employee_id) as count')
            )
            ->groupBy('ql.qualification_level_id', 'ql.level_name_ar', 'ql.level_order')
            ->orderBy('ql.level_order')
            ->get()
            ->map(fn ($q) => ['name' => $q->name, 'count' => (int) $q->count])
            ->toArray();

        $matrixQualifications = [
            'chart_title' => 'احصائية بحسب المؤهل العلمي',
            'header_label' => 'المؤهل العلمي',
            'header_bg' => 'bg-[#6b582b]',
            'chart_id' => 'chartQualifications',
            'rows' => $qualQuery,
            'total' => array_sum(array_column($qualQuery, 'count')),
            'labels' => array_column($qualQuery, 'name'),
            'data' => array_column($qualQuery, 'count'),
            'color' => '#b82e24',
        ];

        // 6. الحالة شؤون أكاديمية (مقيد بالنطاق المكاني والنوعي)
        $acadQuery = DB::table('employment_statuses as es')
            ->leftJoin('employment_records as er', function ($j) {
                $j->on('es.employment_status_id', '=', 'er.employment_status_id')
                    ->where('er.is_primary', true)
                    ->whereNull('er.end_date');
            })
            ->leftJoinSub(clone $scopedEmpIdsSub, 'se', 'er.employee_id', '=', 'se.employee_id')
            ->select(
                'es.status_name_ar as name',
                DB::raw('COUNT(se.employee_id) as count')
            )
            ->groupBy('es.employment_status_id', 'es.status_name_ar')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($s) => ['name' => $s->name, 'count' => (int) $s->count])
            ->toArray();

        $matrixAcademicStatus = [
            'chart_title' => 'احصائية بحسب الحالة ش اكاديمية',
            'header_label' => 'الحالة شؤون اكاديمية',
            'header_bg' => 'bg-[#783636]',
            'chart_id' => 'chartAcademicStatus',
            'rows' => $acadQuery,
            'total' => array_sum(array_column($acadQuery, 'count')),
            'labels' => array_column($acadQuery, 'name'),
            'data' => array_column($acadQuery, 'count'),
            'color' => '#d0533f',
        ];

        $result = [
            'gender' => $matrixGender,
            'ranks' => $matrixRanks,
            'position' => $matrixPosition,
            'payroll' => $matrixPayroll,
            'qualifications' => $matrixQualifications,
            'academicStatus' => $matrixAcademicStatus,
        ];

        try {
            $version = (int) Cache::get('uas_stats_version', 1);
            $cacheKey = 'uas_v'.$version.'_official_matrices_'.md5(json_encode([$collegeId, $scopeUnitIds, $normalizedTypes, $dataDomain, $employeeId]));
            Cache::put($cacheKey, $result, 180);
        } catch (\Throwable) {
            // ignore cache write failure
        }

        return $result;
    }

    public function hasCategoryRestriction(array $allowedStaffTypes, string $dataDomain = 'all'): bool
    {
        if (in_array($dataDomain, ['dispatched', 'contractor', 'academic_and_contractor'], true)) {
            return true;
        }

        $normalized = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);

        return ! in_array('all', $normalized, true);
    }

    public function buildScopedEmployeeQuery(
        ?array $unitIds,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        ?string $rankId = null
    ) {
        $query = DB::table('employees as e')
            ->leftJoin('employment_records as er', function ($j) {
                $j->on('e.employee_id', '=', 'er.employee_id')
                    ->where('er.is_primary', '=', true)
                    ->whereNull('er.end_date');
            })
            ->leftJoin('employment_statuses as es', 'er.employment_status_id', '=', 'es.employment_status_id')
            ->leftJoin('job_positions as jp', 'er.job_position_id', '=', 'jp.job_position_id')
            ->leftJoin('academic_staff as acs', 'e.employee_id', '=', 'acs.employee_id')
            ->leftJoin('academic_rank_histories as arh', function ($j) {
                $j->on('acs.employee_id', '=', 'arh.employee_id')
                    ->where('arh.is_current', '=', true)
                    ->whereNull('arh.end_date');
            })
            ->leftJoin('administrative_staff as adm', 'e.employee_id', '=', 'adm.employee_id')
            ->leftJoin('hourly_contractors as hrc', 'e.employee_id', '=', 'hrc.employee_id');

        if ($unitIds !== null) {
            if (empty($unitIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereExists(function ($q) use ($unitIds) {
                    $q->select(DB::raw(1))
                        ->from('employee_organizational_units as eou_f')
                        ->whereColumn('eou_f.employee_id', 'e.employee_id')
                        ->whereIn('eou_f.organizational_unit_id', $unitIds)
                        ->where(function ($activeOrFinal) {
                            $activeOrFinal->whereNull('eou_f.end_date')
                                ->orWhere(function ($finalPrimary) {
                                    $finalPrimary->where('eou_f.is_primary_unit', true)
                                        ->whereNotExists(function ($open) {
                                            $open->select(DB::raw(1))
                                                ->from('employee_organizational_units as eou_o')
                                                ->whereColumn('eou_o.employee_id', 'e.employee_id')
                                                ->whereNull('eou_o.end_date');
                                        });
                                });
                        });
                });
            }
        }

        if ($rankId) {
            $query->where('arh.academic_rank_id', $rankId);
        }

        $this->applyCategoryFilterToBuilder($query, $allowedStaffTypes, $dataDomain);

        return $query;
    }

    public function applyCategoryFilterToBuilder($query, array $allowedStaffTypes, string $dataDomain = 'all', string $empAlias = 'e'): void
    {
        $query->where("{$empAlias}.approval_status", 'approved');

        if ($dataDomain === 'dispatched') {
            $query->where("{$empAlias}.is_active_record", true)
                ->whereExists(function ($q) use ($empAlias) {
                    $q->select(DB::raw(1))
                        ->from('employee_qualifications as eqd')
                        ->whereColumn('eqd.employee_id', "{$empAlias}.employee_id")
                        ->whereNotNull('eqd.dispatch_decision_id');
                });

            return;
        }

        if ($dataDomain === 'contractor') {
            $query->where("{$empAlias}.is_active_record", true)
                ->whereExists(function ($q) use ($empAlias) {
                    $q->select(DB::raw(1))
                        ->from('hourly_contractors as hrc_d')
                        ->whereColumn('hrc_d.employee_id', "{$empAlias}.employee_id");
                });

            return;
        }

        if ($dataDomain === 'academic_and_contractor') {
            $query->where("{$empAlias}.is_active_record", true)
                ->where(function ($sub) use ($empAlias) {
                    $sub->whereExists(function ($s) use ($empAlias) {
                        $s->select(DB::raw(1))
                            ->from('academic_staff as acs_f')
                            ->whereColumn('acs_f.employee_id', "{$empAlias}.employee_id");
                    })->orWhereExists(function ($s) use ($empAlias) {
                        $s->select(DB::raw(1))
                            ->from('hourly_contractors as hrc_f')
                            ->whereColumn('hrc_f.employee_id', "{$empAlias}.employee_id");
                    });
                });

            return;
        }

        $normalized = StaffConstants::normalizeStaffTypes($allowedStaffTypes, $dataDomain);
        if (empty($normalized)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $retiredExists = function ($rq) use ($empAlias): void {
            $rq->whereExists(function ($sub) use ($empAlias) {
                $sub->select(DB::raw(1))
                    ->from('employment_records as er_r')
                    ->join('employment_statuses as es_r', 'er_r.employment_status_id', '=', 'es_r.employment_status_id')
                    ->whereColumn('er_r.employee_id', "{$empAlias}.employee_id")
                    ->where('es_r.status_code', 'RETIRED');
            })->orWhereExists(function ($sub) use ($empAlias) {
                $sub->select(DB::raw(1))
                    ->from('payroll_records as pr_r')
                    ->join('payroll_statuses as ps_r', 'pr_r.payroll_status_id', '=', 'ps_r.payroll_status_id')
                    ->whereColumn('pr_r.employee_id', "{$empAlias}.employee_id")
                    ->where('ps_r.status_code', 'RETIREMENT_TERM');
            });
        };

        if (in_array('all', $normalized, true)) {
            $query->where(function ($q) use ($empAlias, $retiredExists) {
                $q->where("{$empAlias}.is_active_record", true)
                    ->orWhere($retiredExists);
            });

            return;
        }

        $query->where(function ($catQ) use ($normalized, $empAlias, $retiredExists) {
            if (in_array('retired', $normalized, true)) {
                $catQ->orWhere($retiredExists);
            }

            if (in_array('academic', $normalized, true)) {
                $catQ->orWhere(function ($aq) use ($empAlias, $retiredExists) {
                    $aq->where("{$empAlias}.is_active_record", true)
                        ->whereNot($retiredExists)
                        ->whereExists(function ($s) use ($empAlias) {
                            $s->select(DB::raw(1))
                                ->from('academic_staff as acs_f')
                                ->whereColumn('acs_f.employee_id', "{$empAlias}.employee_id");
                        });
                });
            }

            if (in_array('administrative', $normalized, true)) {
                $catQ->orWhere(function ($adq) use ($empAlias, $retiredExists) {
                    $adq->where("{$empAlias}.is_active_record", true)
                        ->whereNot($retiredExists)
                        ->where(function ($sub) use ($empAlias) {
                            $sub->whereExists(function ($s) use ($empAlias) {
                                $s->select(DB::raw(1))
                                    ->from('administrative_staff as adm_f')
                                    ->whereColumn('adm_f.employee_id', "{$empAlias}.employee_id");
                            })->orWhereExists(function ($s) use ($empAlias) {
                                $s->select(DB::raw(1))
                                    ->from('hourly_contractors as hrc_f')
                                    ->whereColumn('hrc_f.employee_id', "{$empAlias}.employee_id");
                            });
                        });
                });
            }
        });
    }

    public function resolveUnitFilter(?string $collegeId, ?array $scopeUnitIds): ?array
    {
        if (! $collegeId && $scopeUnitIds === null) {
            return null;
        }

        $collegeDescendantIds = null;
        if ($collegeId) {
            $childrenByParent = ReferenceCacheService::orgChildrenMap();

            $ids = [];
            $queue = [$collegeId];
            while (! empty($queue)) {
                $curr = array_shift($queue);
                if (in_array($curr, $ids, true)) {
                    continue;
                }
                $ids[] = $curr;
                foreach ($childrenByParent[$curr] ?? [] as $child) {
                    $queue[] = $child;
                }
            }
            $collegeDescendantIds = $ids;
        }

        if ($collegeDescendantIds !== null && $scopeUnitIds !== null) {
            return array_values(array_intersect($collegeDescendantIds, $scopeUnitIds));
        }

        return $collegeDescendantIds ?? $scopeUnitIds;
    }
}
