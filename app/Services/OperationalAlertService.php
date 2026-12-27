<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmploymentStatus;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * خدمة التنبيهات التشغيلية الذكية المرتبطة بصلاحيات ونطاق المستخدم.
 */
class OperationalAlertService
{
    public const CACHE_KEY = 'uas_operational_alerts_snapshot_v3';

    private const AUTOMATED_SOURCE_PREFIXES = [
        'retirement_35y:',
        'contract_expiring:',
        'missing_doc:',
        'missing_national_id:',
        'missing_photo:',
        'qual_no_doc:',
        'perm_expiring:',
        'conflict:',
        'gap:',
    ];

    /**
     * واجهة توافق مع الاسم القديم (تستدعي الفحص اليومي الكامل مع الحذف التلقائي).
     *
     * @return array{upserted: int, deleted: int, by_type: array<string, int>}
     */
    public function scanMonthlyPersistedAlerts(?Carbon $referenceDate = null): array
    {
        return $this->scanDailyPersistedAlerts($referenceDate);
    }

    /**
     * الفحص اليومي التلقائي لتوليد وتحديث التنبيهات المحفوظة في جدول alerts
     * وحذف أي تنبيه زال سببه تلقائياً (دون الحاجة لتغيير الحالة يدوياً):
     * 1. استحقاق التقاعد (الأسبق بين بلوغ السن القانوني 60 للذكر / 55 للأنثى أو إكمال 35 سنة خدمة)
     * 2. قرب انتهاء عقد المتعاقد
     * 3. نقص وثيقة إلزامية
     * 4. نقص رقم البطاقة الشخصية / الهوية
     * 5. نقص الصورة الشخصية الرسمية
     * 6. مؤهل علمي مسجل بدون وثيقة مرفقة
     * 7. قرب أو انتهاء صلاحية مباشرة
     * 8. تعارضات بيانات الكادر (الرتبة/المؤهل، تضارب المسار، التواريخ، والسجلات اليتيمة)
     * 9. نواقص بيانات أساسية (الرتبة الأكاديمية، تاريخ الميلاد، تاريخ التعيين الأول)
     *
     * @return array{upserted: int, deleted: int, by_type: array<string, int>}
     */
    public function scanDailyPersistedAlerts(?Carbon $referenceDate = null): array
    {
        $retirementCalculator = app(RetirementCalculatorService::class);
        $today = ($referenceDate ? $referenceDate->copy() : now())->startOfDay();
        $alertHorizon = $today->copy()->addDays(RetirementCalculatorService::ALERT_LEAD_DAYS);
        $cushionHorizon = $alertHorizon->copy()->addDay();
        $serviceCutoff = $cushionHorizon->copy()->subMonthsNoOverflow(RetirementCalculatorService::MANDATORY_SERVICE_YEARS * 12)->toDateString();
        $maleDobCutoff = $cushionHorizon->copy()->subMonthsNoOverflow(RetirementCalculatorService::MALE_RETIREMENT_AGE * 12)->toDateString();
        $femaleDobCutoff = $cushionHorizon->copy()->subMonthsNoOverflow(RetirementCalculatorService::FEMALE_RETIREMENT_AGE * 12)->toDateString();
        $contractThreshold = $today->copy()->addDays(30)->toDateString();
        $permThreshold = $today->copy()->addDays(30)->endOfDay();

        $candidates = [];
        $byType = [
            Alert::TYPE_RETIREMENT_35Y => 0,
            Alert::TYPE_CONTRACT_EXPIRING => 0,
            Alert::TYPE_MISSING_MANDATORY_DOC => 0,
            Alert::TYPE_MISSING_NATIONAL_ID => 0,
            Alert::TYPE_MISSING_PHOTO => 0,
            Alert::TYPE_QUALIFICATION_WITHOUT_DOC => 0,
            Alert::TYPE_PERMISSION_EXPIRING => 0,
            Alert::TYPE_DATA_CONFLICT => 0,
            Alert::TYPE_DATA_GAP => 0,
        ];

        $activeFilter = function ($q): void {
            $q->whereHas('currentEmployment.employmentStatus', fn ($sq) => $sq->whereIn('status_name_ar', EmploymentStatus::ACTIVE_STATUS_NAMES));
        };

        // 1. استحقاق التقاعد: الأسبق بين بلوغ سن التقاعد (60 للذكر / 55 للأنثى) أو إكمال 35 سنة خدمة
        $retiringEmployees = Employee::query()
            ->where($activeFilter)
            ->where(function ($q) use ($serviceCutoff, $maleDobCutoff, $femaleDobCutoff): void {
                $q->where(function ($sq) use ($serviceCutoff): void {
                    $sq->whereNotNull('first_appointment_date')
                        ->whereDate('first_appointment_date', '<=', $serviceCutoff);
                })->orWhere(function ($dq) use ($maleDobCutoff): void {
                    $dq->whereNotNull('date_of_birth')
                        ->whereRaw("LOWER(TRIM(COALESCE(gender, ''))) IN ('male', 'm', 'ذكر')")
                        ->whereDate('date_of_birth', '<=', $maleDobCutoff);
                })->orWhere(function ($dq) use ($femaleDobCutoff): void {
                    $dq->whereNotNull('date_of_birth')
                        ->whereRaw("LOWER(TRIM(COALESCE(gender, ''))) IN ('female', 'f', 'أنثى', 'انثى')")
                        ->whereDate('date_of_birth', '<=', $femaleDobCutoff);
                });
            })
            ->get(['employee_id', 'full_name_ar', 'employee_number', 'gender', 'date_of_birth', 'first_appointment_date']);

        foreach ($retiringEmployees as $emp) {
            $calc = $retirementCalculator->calculateForEmployee($emp, $today);
            $dueDate = $calc['earliest_retirement_date'];
            if ($dueDate === null || $dueDate->gt($alertHorizon)) {
                continue;
            }

            $isDue = $dueDate->lte($today);
            $reason = $calc['trigger_label'] ?? 'أحد حدي التقاعد';
            $summaryParts = [];
            if ($calc['age_retirement_date'] !== null) {
                $summaryParts[] = "بلوغ السن ({$calc['retirement_age']}): ".$calc['age_retirement_date']->format('Y-m-d');
            }
            if ($calc['service_retirement_date'] !== null) {
                $summaryParts[] = 'إكمال '.RetirementCalculatorService::MANDATORY_SERVICE_YEARS.' سنة خدمة: '.$calc['service_retirement_date']->format('Y-m-d');
            }
            $summaryParts[] = 'التاريخ الأسبق: '.$dueDate->format('Y-m-d');
            $summaryParts[] = 'الحالة: '.$calc['check_status'];

            $candidates[] = [
                'source_key' => 'retirement_35y:'.$emp->employee_id,
                'employee_id' => $emp->employee_id,
                'alert_type' => Alert::TYPE_RETIREMENT_35Y,
                'due_date' => $dueDate->toDateString(),
                'title' => $isDue
                    ? "استحقاق التقاعد ({$reason}): {$emp->full_name_ar}"
                    : "قرب استحقاق التقاعد ({$reason}): {$emp->full_name_ar}",
                'summary' => implode(' — ', $summaryParts),
            ];
            $byType[Alert::TYPE_RETIREMENT_35Y]++;
        }

        // 2. قرب انتهاء عقد متعاقد
        $expiringContracts = ContractorContract::with('employee:employee_id,full_name_ar,employee_number')
            ->whereNotNull('contract_end_date')
            ->whereDate('contract_end_date', '<=', $contractThreshold)
            ->whereHas('employee', fn ($q) => $q->where('employees.is_active', true)->whereHas('hourlyContractor'))
            ->whereNotExists(function ($sub) use ($today) {
                $sub->selectRaw('1')
                    ->from('contractor_contracts as newer')
                    ->whereColumn('newer.employee_id', 'contractor_contracts.employee_id')
                    ->whereColumn('newer.contract_id', '!=', 'contractor_contracts.contract_id')
                    ->where(function ($dateCond) use ($today) {
                        $dateCond->whereNull('newer.contract_end_date')
                            ->orWhereDate('newer.contract_end_date', '>=', $today->toDateString());
                    })
                    ->whereColumn('newer.contract_start_date', '>', 'contractor_contracts.contract_start_date');
            })
            ->get();

        foreach ($expiringContracts as $contract) {
            $emp = $contract->employee;
            if (! $emp || ! $contract->contract_end_date) {
                continue;
            }
            $isExpired = $contract->contract_end_date->lt($today);
            $candidates[] = [
                'source_key' => 'contract_expiring:'.$contract->contract_id,
                'employee_id' => $emp->employee_id,
                'alert_type' => Alert::TYPE_CONTRACT_EXPIRING,
                'due_date' => $contract->contract_end_date->toDateString(),
                'title' => $isExpired
                    ? "عقد منتهٍ: {$emp->full_name_ar}"
                    : "عقد ينتهي قريباً: {$emp->full_name_ar}",
                'summary' => 'رقم العقد: '.($contract->contract_number ?: '—').' — ينتهي بتاريخ '.$contract->contract_end_date->format('Y-m-d'),
            ];
            $byType[Alert::TYPE_CONTRACT_EXPIRING]++;
        }

        // 3. نقص وثيقة إلزامية
        $requiredDocTypes = DocumentType::where('is_required_by_default', true)
            ->get(['document_type_id', 'type_name_ar', 'applies_to']);

        foreach ($requiredDocTypes as $docType) {
            $missingEmployees = Employee::query()
                ->where($activeFilter)
                ->when($docType->applies_to === 'qualification', fn ($q) => $q->whereHas('qualifications'))
                ->when($docType->applies_to === 'decision', fn ($q) => $q->whereHas('decisions'))
                ->whereDoesntHave('documents', fn ($dq) => $dq->where('document_type_id', $docType->document_type_id)->where('is_active', true))
                ->get(['employee_id', 'full_name_ar', 'employee_number']);

            foreach ($missingEmployees as $emp) {
                $candidates[] = [
                    'source_key' => 'missing_doc:'.$emp->employee_id.':'.$docType->document_type_id,
                    'employee_id' => $emp->employee_id,
                    'alert_type' => Alert::TYPE_MISSING_MANDATORY_DOC,
                    'due_date' => $today->toDateString(),
                    'title' => "نقص وثيقة إلزامية ({$docType->type_name_ar}): {$emp->full_name_ar}",
                    'summary' => "الملف يفتقر إلى وثيقة من نوع ({$docType->type_name_ar}) المصنفة كإلزامية.",
                ];
                $byType[Alert::TYPE_MISSING_MANDATORY_DOC]++;
            }
        }

        // 4. نقص رقم البطاقة الشخصية / الهوية
        $missingNationalIds = Employee::query()
            ->where($activeFilter)
            ->where(function ($q): void {
                $q->whereNull('national_id')
                    ->orWhereRaw("BTRIM(COALESCE(national_id, '')) = ''");
            })
            ->get(['employee_id', 'full_name_ar']);

        foreach ($missingNationalIds as $emp) {
            $candidates[] = [
                'source_key' => 'missing_national_id:'.$emp->employee_id,
                'employee_id' => $emp->employee_id,
                'alert_type' => Alert::TYPE_MISSING_NATIONAL_ID,
                'due_date' => $today->toDateString(),
                'title' => "نقص رقم البطاقة الشخصية / الهوية: {$emp->full_name_ar}",
                'summary' => 'يرجى استكمال رقم البطاقة الشخصية في بيانات الكادر.',
            ];
            $byType[Alert::TYPE_MISSING_NATIONAL_ID]++;
        }

        // 5. نقص الصورة الشخصية الرسمية
        $missingPhotos = Employee::query()
            ->where($activeFilter)
            ->whereDoesntHave('photoDocument')
            ->get(['employee_id', 'full_name_ar']);

        foreach ($missingPhotos as $emp) {
            $candidates[] = [
                'source_key' => 'missing_photo:'.$emp->employee_id,
                'employee_id' => $emp->employee_id,
                'alert_type' => Alert::TYPE_MISSING_PHOTO,
                'due_date' => $today->toDateString(),
                'title' => "نقص الصورة الشخصية الرسمية: {$emp->full_name_ar}",
                'summary' => 'لا توجد صورة شخصية رسمية مرفوعة في أرشيف هذا الكادر.',
            ];
            $byType[Alert::TYPE_MISSING_PHOTO]++;
        }

        // 6. مؤهل علمي مسجل بدون وثيقة مرفقة
        $qualsWithoutDoc = DB::table('employee_qualifications as eq')
            ->join('employees as e', 'e.employee_id', '=', 'eq.employee_id')
            ->join('qualification_levels as ql', 'ql.qualification_level_id', '=', 'eq.qualification_level_id')
            ->where('e.is_active', true)
            ->whereExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('employment_records as er')
                    ->join('employment_statuses as es', 'es.employment_status_id', '=', 'er.employment_status_id')
                    ->whereColumn('er.employee_id', 'e.employee_id')
                    ->where('er.is_primary', true)
                    ->whereNull('er.end_date')
                    ->whereIn('es.status_name_ar', EmploymentStatus::ACTIVE_STATUS_NAMES);
            })
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('documents as d')
                    ->whereColumn('d.qualification_id', 'eq.qualification_id')
                    ->where('d.is_active', true);
            })
            ->get([
                'eq.qualification_id',
                'e.employee_id',
                'e.full_name_ar',
                'ql.level_name_ar',
            ]);

        foreach ($qualsWithoutDoc as $qRow) {
            $candidates[] = [
                'source_key' => 'qual_no_doc:'.$qRow->qualification_id,
                'employee_id' => $qRow->employee_id,
                'alert_type' => Alert::TYPE_QUALIFICATION_WITHOUT_DOC,
                'due_date' => $today->toDateString(),
                'title' => "مؤهل بدون وثيقة مرفقة ({$qRow->level_name_ar}): {$qRow->full_name_ar}",
                'summary' => "المؤهل ({$qRow->level_name_ar}) مسجل دون إرفاق وثيقة الشهادة في الأرشيف.",
            ];
            $byType[Alert::TYPE_QUALIFICATION_WITHOUT_DOC]++;
        }

        // 7. قرب أو انتهاء صلاحية مباشرة
        $expiringPerms = DB::table('user_permissions as up')
            ->join('app_users as u', 'u.user_id', '=', 'up.user_id')
            ->join('app_permissions as p', 'p.permission_id', '=', 'up.permission_id')
            ->leftJoin('employees as e', 'e.employee_id', '=', 'u.employee_id')
            ->where('u.is_active', true)
            ->whereNotNull('up.expires_at')
            ->where('up.expires_at', '<=', $permThreshold)
            ->get([
                'u.user_id',
                'u.username',
                'u.employee_id',
                'e.full_name_ar',
                'p.permission_id',
                'p.permission_code',
                'p.screen_name',
                'p.operation_name',
                'up.expires_at',
            ]);

        foreach ($expiringPerms as $row) {
            $expDate = Carbon::parse($row->expires_at);
            $isExpired = $expDate->lte(now());
            $permLabel = trim(($row->screen_name ? $row->screen_name.' — ' : '').($row->operation_name ?: $row->permission_code));
            $ownerLabel = $row->full_name_ar ?: $row->username;
            $candidates[] = [
                'source_key' => 'perm_expiring:'.$row->user_id.':'.$row->permission_id,
                'employee_id' => $row->employee_id,
                'alert_type' => Alert::TYPE_PERMISSION_EXPIRING,
                'due_date' => $expDate->toDateString(),
                'title' => $isExpired
                    ? "صلاحية منتهية ({$permLabel}): {$ownerLabel}"
                    : "صلاحية تنتهي قريباً ({$permLabel}): {$ownerLabel}",
                'summary' => "المستخدم: {$row->username} — ينتهي في: ".$expDate->format('Y-m-d H:i'),
            ];
            $byType[Alert::TYPE_PERMISSION_EXPIRING]++;
        }

        // 8 & 9. تعارضات ونواقص بيانات الكادر (الرتبة/المؤهل، المسار، التواريخ، والسجلات اليتيمة)
        $integrity = app(DataIntegrityAlertService::class)->collectCandidates($today);
        foreach ($integrity['candidates'] as $integrityItem) {
            $candidates[] = $integrityItem;
        }
        $byType[Alert::TYPE_DATA_CONFLICT] = $integrity['by_type'][Alert::TYPE_DATA_CONFLICT] ?? 0;
        $byType[Alert::TYPE_DATA_GAP] = $integrity['by_type'][Alert::TYPE_DATA_GAP] ?? 0;

        $upserted = 0;
        $activeKeys = array_column($candidates, 'source_key');
        $activeKeyLookup = array_fill_keys($activeKeys, true);
        $now = now();

        if (! empty($activeKeys)) {
            $existing = collect();
            foreach (array_chunk($activeKeys, 500) as $chunk) {
                $existing = $existing->merge(Alert::whereIn('source_key', $chunk)->get());
            }
            $existingByKey = $existing->keyBy('source_key');

            $toInsert = [];
            foreach ($candidates as $item) {
                $found = $existingByKey->get($item['source_key']);
                if (! $found) {
                    $toInsert[] = [
                        'alert_id' => (string) Str::uuid(),
                        'employee_id' => $item['employee_id'],
                        'alert_type' => $item['alert_type'],
                        'source_key' => $item['source_key'],
                        'title' => $item['title'],
                        'due_date' => $item['due_date'],
                        'status' => 'open',
                        'created_at' => $now,
                    ];
                    $upserted++;
                } elseif ($found->title !== $item['title'] || $found->due_date?->toDateString() !== $item['due_date'] || $found->status !== 'open') {
                    $found->update([
                        'title' => $item['title'],
                        'due_date' => $item['due_date'],
                        'status' => 'open',
                        'handled_at' => null,
                        'handled_by_user_id' => null,
                    ]);
                    $upserted++;
                }
            }

            foreach (array_chunk($toInsert, 250) as $chunk) {
                DB::table('alerts')->insert($chunk);
            }
        }

        // حذف التنبيهات الآلية التي زال سببها بعد الفحص الدوري
        $deleted = 0;
        $staleAlertIds = Alert::query()
            ->where(function ($q): void {
                foreach (self::AUTOMATED_SOURCE_PREFIXES as $idx => $prefix) {
                    if ($idx === 0) {
                        $q->where('source_key', 'like', $prefix.'%');
                    } else {
                        $q->orWhere('source_key', 'like', $prefix.'%');
                    }
                }
            })
            ->get(['alert_id', 'source_key'])
            ->filter(fn (Alert $a): bool => ! isset($activeKeyLookup[$a->source_key]))
            ->pluck('alert_id')
            ->all();

        foreach (array_chunk($staleAlertIds, 500) as $chunk) {
            $deleted += DB::table('alerts')->whereIn('alert_id', $chunk)->delete();
        }

        return ['upserted' => $upserted, 'deleted' => $deleted, 'by_type' => $byType];
    }

    /**
     * فحص مصادر النظام وحفظ لقطة التنبيهات التشغيلية في الذاكرة المؤقتة.
     *
     * @return array{scanned_at: string, items: array<int, array<string, mixed>>}
     */
    public function scanAndCache(bool $force = false): array
    {
        if ($force) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function (): array {
            $items = [];
            $today = now()->startOfDay();
            $threshold = now()->addDays(30)->endOfDay();

            // 1. طلبات التعديل والاعتماد المفتوحة أولاً لأنها مهام تنفيذية مباشرة بانتظار صاحب الدور الحالي
            $approverCandidates = WorkflowService::activeApproverCandidates();
            $pendingRequests = ChangeRequest::with([
                'employee.currentUnitAssignment.organizationalUnit',
                'employee.latestUnitAssignment.organizationalUnit',
                'employee.unitAssignments',
                'employee.academicStaff',
                'employee.administrativeStaff',
                'employee.hourlyContractor',
                'employee.employmentRecords.employmentStatus',
                'employee.qualifications:qualification_id,employee_id',
                'requestedBy.employee',
                'requestedBy.roles.permissions',
                'requestedBy.directPermissions',
                'requestedBy.scopeUnit',
                'approvals',
            ])
                ->whereIn('status', ['pending', 'in_review'])
                ->orderByDesc('submitted_at')
                ->limit(60)
                ->get();

            $overdueCutoff = now()->subHours(48);
            foreach ($pendingRequests as $cr) {
                $emp = $cr->employee;
                if (! $emp) {
                    continue;
                }

                $unit = $emp->current_unit;
                $unitIds = array_values(array_filter([
                    $unit?->organizational_unit_id,
                    $unit?->parent_unit_id,
                ]));
                $isOverdue = $cr->submitted_at && $cr->submitted_at->lt($overdueCutoff);
                $currentStage = WorkflowService::currentStage($cr, $approverCandidates);
                $stageLabel = $currentStage ? WorkflowService::levelLabel($currentStage, $cr->competent_authority) : 'مكتمل';
                $senderName = $cr->requestedBy?->display_name ?? $cr->requestedBy?->username ?? 'غير محدد';
                $senderUnit = $cr->requestedBy?->scopeUnit?->unit_name_ar ?? $unit?->unit_name_ar;
                $senderSummary = $senderUnit ? "{$senderName} ({$senderUnit})" : $senderName;

                $items[] = [
                    'alert_key' => 'change_req_'.$cr->request_id.'_'.($currentStage ?? 'done'),
                    'category' => 'change_request',
                    'severity' => $isOverdue ? 'warning' : 'info',
                    'title' => $isOverdue
                        ? "طلب متأخر بانتظار {$stageLabel} (#{$cr->reference_code})"
                        : "طلب بانتظار {$stageLabel} (#{$cr->reference_code})",
                    'summary' => "{$emp->full_name_ar} — {$cr->category_label} • المرسل: {$senderSummary}",
                    'url' => route('change_requests.index', ['queue' => 'my_turn'], false),
                    'employee_id' => $emp->employee_id,
                    'unit_ids' => $unitIds,
                    'current_stage' => $currentStage,
                    'competent_authority' => $cr->competent_authority,
                    'requested_by_user_id' => $cr->requested_by_user_id,
                    'required_any_permission' => ['change_requests.approve'],
                    'allow_employee_self' => false,
                ];
            }

            // 2. عقود المتعاقدين المنتهية أو القريبة من الانتهاء خلال 30 يوماً (من مصدر الحقيقة contractor_contracts)
            $expiringContracts = ContractorContract::with([
                'employee.currentUnitAssignment.organizationalUnit',
                'employee.latestUnitAssignment.organizationalUnit',
                'employee.academicStaff',
                'employee.administrativeStaff',
                'employee.hourlyContractor',
                'employee.employmentRecords.employmentStatus',
            ])
                ->whereNotNull('contract_end_date')
                ->whereDate('contract_end_date', '<=', $threshold->toDateString())
                ->whereHas('employee', fn ($q) => $q->where('employees.is_active', true)->whereHas('hourlyContractor'))
                ->whereNotExists(function ($sub) use ($today) {
                    $sub->selectRaw('1')
                        ->from('contractor_contracts as newer')
                        ->whereColumn('newer.employee_id', 'contractor_contracts.employee_id')
                        ->whereColumn('newer.contract_id', '!=', 'contractor_contracts.contract_id')
                        ->where(function ($dateCond) use ($today) {
                            $dateCond->whereNull('newer.contract_end_date')
                                ->orWhereDate('newer.contract_end_date', '>=', $today->toDateString());
                        })
                        ->where(function ($orderCond) {
                            $orderCond->whereColumn('newer.contract_start_date', '>', 'contractor_contracts.contract_start_date')
                                ->orWhere(function ($tie) {
                                    $tie->whereColumn('newer.contract_start_date', '=', 'contractor_contracts.contract_start_date')
                                        ->where(function ($endTie) {
                                            $endTie->whereNull('newer.contract_end_date')
                                                ->orWhereColumn('newer.contract_end_date', '>', 'contractor_contracts.contract_end_date');
                                        });
                                });
                        });
                })
                ->orderByRaw('CASE WHEN contract_end_date >= ? THEN 0 ELSE 1 END ASC', [$today->toDateString()])
                ->orderByRaw('CASE WHEN contract_end_date >= ? THEN contract_end_date END ASC', [$today->toDateString()])
                ->orderByDesc('contract_end_date')
                ->limit(40)
                ->get();

            foreach ($expiringContracts as $contract) {
                $emp = $contract->employee;
                if (! $emp || ! $contract->contract_end_date) {
                    continue;
                }

                $unit = $emp->current_unit;
                $unitIds = array_values(array_filter([
                    $unit?->organizational_unit_id,
                    $unit?->parent_unit_id,
                ]));

                $isExpired = $contract->contract_end_date->lt($today);
                $daysDiff = (int) $today->diffInDays($contract->contract_end_date->copy()->startOfDay(), false);

                $items[] = [
                    'alert_key' => 'hourly_contract_'.$emp->employee_id.'_'.$contract->contract_end_date->format('Ymd'),
                    'category' => 'hourly_contract',
                    'severity' => $isExpired ? 'danger' : 'warning',
                    'title' => $isExpired
                        ? "عقد ساعات منتهٍ: {$emp->full_name_ar}"
                        : "عقد ساعات ينتهي قريباً: {$emp->full_name_ar}",
                    'summary' => $isExpired
                        ? 'انتهى بتاريخ '.$contract->contract_end_date->format('Y-m-d')
                        : "متبقٍ {$daysDiff} يوماً (ينتهي {$contract->contract_end_date->format('Y-m-d')})",
                    'url' => route('employees.show', $emp->employee_id, false),
                    'employee_id' => $emp->employee_id,
                    'unit_ids' => $unitIds,
                    'eligible_domains' => $this->eligibleDomainsForEmployee($emp),
                    'required_any_permission' => ['employees.view', 'employees.update'],
                    'allow_employee_self' => true,
                ];
            }

            // 1ب. القرارات الإدارية السارية المنتهية أو القريبة من الانتهاء (إيفاد / تفرغ / إجازة)
            $expiringDecisions = EmployeeDecision::with([
                'type',
                'employees.currentUnitAssignment.organizationalUnit',
                'employees.latestUnitAssignment.organizationalUnit',
                'employees.academicStaff',
                'employees.administrativeStaff',
                'employees.hourlyContractor',
                'employees.employmentRecords.employmentStatus',
            ])
                ->where('is_valid', true)
                ->whereNotNull('effective_end_date')
                ->whereDate('effective_end_date', '<=', $threshold->toDateString())
                ->whereHas('employees', fn ($eq) => $eq->active())
                ->orderByRaw('CASE WHEN effective_end_date >= ? THEN 0 ELSE 1 END ASC', [$today->toDateString()])
                ->orderByRaw('CASE WHEN effective_end_date >= ? THEN effective_end_date END ASC', [$today->toDateString()])
                ->orderByDesc('effective_end_date')
                ->limit(40)
                ->get();

            foreach ($expiringDecisions as $dec) {
                $emp = $dec->employees->firstWhere('pivot.is_primary', true) ?? $dec->employees->first();
                if (! $emp || ! $dec->effective_end_date) {
                    continue;
                }

                $unit = $emp->current_unit;
                $unitIds = array_values(array_filter([
                    $unit?->organizational_unit_id,
                    $unit?->parent_unit_id,
                ]));

                $isExpired = $dec->effective_end_date->lt($today);
                $daysDiff = (int) $today->diffInDays($dec->effective_end_date->copy()->startOfDay(), false);
                $typeLabel = $dec->type?->type_name_ar ?? 'قرار إداري';
                $decNum = $dec->decision_number ?: 'بدون رقم';

                $items[] = [
                    'alert_key' => 'decision_end_'.$dec->decision_id.'_'.$dec->effective_end_date->format('Ymd'),
                    'category' => 'decision_expiry',
                    'severity' => $isExpired ? 'danger' : 'warning',
                    'title' => $isExpired
                        ? "{$typeLabel} منتهي المدة ({$decNum}): {$emp->full_name_ar}"
                        : "{$typeLabel} يقترب من الانتهاء ({$decNum}): {$emp->full_name_ar}",
                    'summary' => $isExpired
                        ? 'انتهت مدته بتاريخ '.$dec->effective_end_date->format('Y-m-d').' ويستوجب التجديد أو الإغلاق'
                        : "متبقٍ {$daysDiff} يوماً (ينتهي {$dec->effective_end_date->format('Y-m-d')})",
                    'url' => route('decisions.index', ['search' => $dec->decision_number ?: $emp->employee_number], false),
                    'employee_id' => $emp->employee_id,
                    'unit_ids' => $unitIds,
                    'eligible_domains' => $this->eligibleDomainsForEmployee($emp),
                    'required_any_permission' => ['decisions.view', 'decisions.update', 'employees.update'],
                    'allow_employee_self' => true,
                ];
            }

            // 4. التنبيهات المحفوظة النشطة من جدول alerts (تشمل التقاعد بالسن/الخدمة، نقص الوثائق/الهوية/الصورة/المؤهل، وصلاحيات المباشرة)
            $persistedAlerts = Alert::with([
                'employee.currentUnitAssignment.organizationalUnit',
                'employee.latestUnitAssignment.organizationalUnit',
                'employee.academicStaff',
                'employee.administrativeStaff',
                'employee.hourlyContractor',
                'employee.employmentRecords.employmentStatus',
            ])
                ->whereIn('status', ['open', 'in_progress'])
                ->where('alert_type', '!=', Alert::TYPE_CONTRACT_EXPIRING)
                ->orderBy('due_date')
                ->orderByDesc('created_at')
                ->limit(100)
                ->get();

            $retirementCalculator = app(RetirementCalculatorService::class);
            foreach ($persistedAlerts as $row) {
                $emp = $row->employee;
                if ($row->employee_id !== null && ! $emp) {
                    continue;
                }

                $unit = $emp?->current_unit;
                $unitIds = $emp
                    ? array_values(array_filter([
                        $unit?->organizational_unit_id,
                        $unit?->parent_unit_id,
                    ]))
                    : null;

                $isPastDue = $row->due_date !== null && $row->due_date->lte($today);
                $severity = match ($row->alert_type) {
                    Alert::TYPE_DATA_CONFLICT => 'danger',
                    Alert::TYPE_DATA_GAP => 'warning',
                    default => $isPastDue ? 'danger' : 'warning',
                };
                $summary = match ($row->alert_type) {
                    Alert::TYPE_RETIREMENT_35Y => $emp
                        ? $this->formatRetirementAlertSummary($retirementCalculator->calculateForEmployee($emp, $today))
                        : '',
                    Alert::TYPE_DATA_CONFLICT => 'تعارض منطقي في بيانات الكادر — يُرجى المراجعة والتصحيح'.($row->due_date ? ' (رُصد بتاريخ '.$row->due_date->format('Y-m-d').')' : ''),
                    Alert::TYPE_DATA_GAP => 'نقص بيانات أساسية مطلوبة للتحقق وحساب التقاعد'.($row->due_date ? ' (رُصد بتاريخ '.$row->due_date->format('Y-m-d').')' : ''),
                    default => $row->due_date
                        ? 'تاريخ الاستحقاق: '.$row->due_date->format('Y-m-d')
                        : (Alert::TYPE_LABELS[$row->alert_type] ?? ''),
                };

                $items[] = [
                    'alert_key' => (string) ($row->source_key ?: ('alert_'.$row->alert_id)),
                    'category' => (string) $row->alert_type,
                    'severity' => $severity,
                    'title' => (string) $row->title,
                    'summary' => $summary,
                    'url' => $emp
                        ? route('employees.show', $emp->employee_id, false)
                        : route('users.index', [], false),
                    'employee_id' => $emp?->employee_id,
                    'unit_ids' => $unitIds,
                    'eligible_domains' => $emp ? $this->eligibleDomainsForEmployee($emp) : [],
                    'required_any_permission' => Alert::VIEW_PERMISSIONS_BY_TYPE[$row->alert_type] ?? ['employees.view'],
                    'allow_employee_self' => $emp !== null,
                ];
            }

            // 5. حالة النسخ الاحتياطي وسلامة الأرشيف (للإدارة العليا)
            $backupHealth = app(BackupIntegrityService::class)->latestHealthSnapshot();
            if ($backupHealth['needs_backup']) {
                $items[] = [
                    'alert_key' => 'backup_due_'.now()->format('Ymd'),
                    'category' => 'backup',
                    'severity' => 'warning',
                    'title' => 'تذكير النسخ الاحتياطي الدوري',
                    'summary' => $backupHealth['backup_message'],
                    'url' => route('maintenance.backups.index', [], false),
                    'employee_id' => null,
                    'unit_ids' => null,
                    'required_any_permission' => ['audit_logs.view'],
                    'allow_employee_self' => false,
                ];
            }

            if ($backupHealth['integrity_issues_count'] > 0) {
                $items[] = [
                    'alert_key' => 'archive_integrity_'.($backupHealth['integrity_checked_at'] ?? now()->format('Ymd')),
                    'category' => 'integrity',
                    'severity' => 'danger',
                    'title' => 'رصد ملاحظات في فحص سلامة الأرشيف',
                    'summary' => "يوجد {$backupHealth['integrity_issues_count']} ملف مفقود أو ببصمة غير متطابقة في آخر فحص.",
                    'url' => route('maintenance.backups.index', [], false),
                    'employee_id' => null,
                    'unit_ids' => null,
                    'required_any_permission' => ['audit_logs.view'],
                    'allow_employee_self' => false,
                ];
            }

            return [
                'scanned_at' => now()->toDateTimeString(),
                'items' => $items,
            ];
        });
    }

    /**
     * ترشيح التنبيهات التي يحق للمستخدم الحالي الاطلاع عليها مع استبعاد المُتجاهَلة.
     *
     * @return array{alerts: array<int, array<string, mixed>>, unread_count: int, dismissed_count: int, scanned_at: string}
     */
    public function alertsForUser(?AppUser $user, int $limit = 20): array
    {
        if (! $user) {
            return [
                'alerts' => [],
                'unread_count' => 0,
                'dismissed_count' => 0,
                'scanned_at' => now()->toDateTimeString(),
            ];
        }

        $snapshot = $this->scanAndCache();
        $unitIds = $user->accessibleUnitIds();
        $isGlobalPrivileged = $user->isSuperAdmin() || $user->isUniversityAdmin() || $unitIds === null;
        $accessibleUnitIds = $isGlobalPrivileged ? [] : $unitIds;
        $dismissed = $this->getDismissedKeys($user->user_id);

        $visible = [];
        $hiddenDismissedCount = 0;

        foreach ($snapshot['items'] as $item) {
            if (! $this->userCanSeeAlert($user, $item, $isGlobalPrivileged, $accessibleUnitIds)) {
                continue;
            }

            if (isset($dismissed[$item['alert_key']])) {
                $hiddenDismissedCount++;

                continue;
            }

            $visible[] = $item;
        }

        return [
            'alerts' => array_slice($visible, 0, max(1, $limit)),
            'unread_count' => count($visible),
            'dismissed_count' => $hiddenDismissedCount,
            'scanned_at' => $snapshot['scanned_at'],
        ];
    }

    public function dismissForUser(AppUser $user, string $alertKey): void
    {
        $dismissed = $this->getDismissedKeys($user->user_id);
        $current = $this->alertsForUser($user);

        if ($alertKey === '__all__') {
            foreach ($current['alerts'] as $item) {
                $dismissed[$item['alert_key']] = now()->toIso8601String();
            }
        } else {
            $validKeys = array_column($current['alerts'], 'alert_key');
            if (! in_array($alertKey, $validKeys, true)) {
                return;
            }
            $dismissed[$alertKey] = now()->toIso8601String();
        }

        if (count($dismissed) > 500) {
            $dismissed = array_slice($dismissed, -500, 500, true);
        }

        $this->saveDismissedKeys($user->user_id, $dismissed);
    }

    public function resetDismissedForUser(AppUser $user): void
    {
        $path = $this->dismissedFilePath($user->user_id);
        if (file_exists($path)) {
            @unlink($path);
        }
    }

    public static function clearSnapshotCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * استعلام التنبيهات المحفوظة من جدول alerts وفق نطاق صلاحيات المستخدم مع إحصائيات النوع والحالة.
     *
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     type_counts: array<string, int>,
     *     status_counts: array<string, int>,
     *     open_count: int
     * }
     */
    public function persistedAlertsForUser(
        ?AppUser $user,
        string $alertType = 'all',
        string $status = 'open_all',
        string $search = '',
        int $perPage = 20,
        ?string $employeeId = null
    ): array {
        $baseQuery = Alert::query()
            ->visibleTo($user)
            ->when($employeeId !== null && $employeeId !== '', fn ($q) => $q->where('employee_id', $employeeId));

        $typeCounts = (clone $baseQuery)
            ->selectRaw('alert_type, COUNT(*) as cnt')
            ->groupBy('alert_type')
            ->pluck('cnt', 'alert_type')
            ->map(fn ($c): int => (int) $c)
            ->all();

        $statusCounts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->map(fn ($c): int => (int) $c)
            ->all();

        $openCount = (int) ($statusCounts['open'] ?? 0) + (int) ($statusCounts['in_progress'] ?? 0);

        $query = (clone $baseQuery)
            ->with(['employee:employee_id,full_name_ar,employee_number', 'handledBy:user_id,username,employee_id', 'handledBy.employee:employee_id,full_name_ar'])
            ->when($alertType !== '' && $alertType !== 'all', fn ($q) => $q->where('alert_type', $alertType))
            ->when($status === 'open_all', fn ($q) => $q->whereIn('status', ['open', 'in_progress']))
            ->when(! in_array($status, ['', 'all', 'open_all'], true), fn ($q) => $q->where('status', $status))
            ->when(trim($search) !== '', function ($q) use ($search): void {
                $needle = '%'.mb_strtolower(trim($search)).'%';
                $q->where(function ($sub) use ($needle): void {
                    $sub->whereRaw('LOWER(title) LIKE ?', [$needle])
                        ->orWhereHas('employee', function ($eq) use ($needle): void {
                            $eq->whereRaw('LOWER(full_name_ar) LIKE ?', [$needle])
                                ->orWhereRaw('LOWER(employee_number) LIKE ?', [$needle]);
                        });
                });
            })
            ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'resolved' THEN 3 ELSE 4 END ASC")
            ->orderBy('due_date')
            ->orderByDesc('created_at');

        return [
            'paginator' => $query->paginate(max(5, $perPage), ['*'], 'persisted_page')->withQueryString(),
            'type_counts' => $typeCounts,
            'status_counts' => $statusCounts,
            'open_count' => $openCount,
        ];
    }

    /**
     * تحديث حالة تنبيه محفوظ وتسجيل المسؤول ووقت المعالجة في جدول alerts.
     */
    public function updatePersistedAlertStatus(AppUser $user, string $alertId, string $status): Alert
    {
        if (! in_array($status, ['open', 'in_progress', 'resolved', 'dismissed'], true)) {
            throw new \InvalidArgumentException('حالة التنبيه غير صالحة.');
        }

        $alert = Alert::query()
            ->visibleTo($user)
            ->where('alert_id', $alertId)
            ->firstOrFail();

        if (! Alert::canUserManageType($user, (string) $alert->alert_type)) {
            abort(403, 'لا تملك صلاحية تعديل حالة هذا النوع من التنبيهات.');
        }

        $oldValues = [
            'status' => $alert->status,
            'handled_at' => $alert->handled_at?->toIso8601String(),
            'handled_by_user_id' => $alert->handled_by_user_id,
        ];

        $alert->status = $status;
        if ($status === 'open') {
            $alert->handled_at = null;
            $alert->handled_by_user_id = null;
        } else {
            $alert->handled_at = now();
            $alert->handled_by_user_id = $user->user_id;
        }
        $alert->save();

        AuditLogService::log(
            'ALERT_STATUS_UPDATED',
            'alerts',
            $alert->alert_id,
            $oldValues,
            [
                'status' => $alert->status,
                'handled_at' => $alert->handled_at?->toIso8601String(),
                'handled_by_user_id' => $alert->handled_by_user_id,
            ]
        );

        return $alert->fresh(['employee', 'handledBy:user_id,username,employee_id', 'handledBy.employee:employee_id,full_name_ar']);
    }

    /**
     * دمج التنبيهات المحفوظة (جدول alerts) مع التنبيهات الحية لكادر محدد وفق صلاحيات ودور المستخدم.
     *
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     open_count: int,
     *     resolved_count: int,
     *     total_count: int,
     *     can_view: bool,
     *     can_manage_any: bool
     * }
     */
    public function alertsForEmployee(?AppUser $user, Employee $employee): array
    {
        if (! $user) {
            return [
                'items' => [],
                'open_count' => 0,
                'resolved_count' => 0,
                'total_count' => 0,
                'can_view' => false,
                'can_manage_any' => false,
            ];
        }

        $empId = (string) $employee->employee_id;
        $isOwnProfile = $user->employee_id && (string) $user->employee_id === $empId;
        $canViewAny = $isOwnProfile
            || $user->isSuperAdmin()
            || $user->isUniversityAdmin()
            || ! empty(Alert::viewableTypesFor($user))
            || $user->hasPermission('change_requests.approve');

        if (! $canViewAny) {
            return [
                'items' => [],
                'open_count' => 0,
                'resolved_count' => 0,
                'total_count' => 0,
                'can_view' => false,
                'can_manage_any' => false,
            ];
        }

        $items = [];
        $seenSourceKeys = [];
        $hasOpenContractAlert = false;
        $canManageAny = false;
        $retirementCalculator = app(RetirementCalculatorService::class);
        $today = now()->startOfDay();

        // 1. التنبيهات النشطة الناتجة عن الفحص اليومي من جدول alerts (للعرض والقراءة فقط دون تغيير حالة يدوي)
        $persisted = Alert::query()
            ->where('employee_id', $empId)
            ->whereIn('status', ['open', 'in_progress'])
            ->orderBy('due_date')
            ->orderByDesc('created_at')
            ->get();

        foreach ($persisted as $row) {
            if (! Alert::canUserViewType($user, (string) $row->alert_type, $isOwnProfile)) {
                continue;
            }

            if ($row->source_key) {
                $seenSourceKeys[(string) $row->source_key] = true;
            }

            if ($row->alert_type === Alert::TYPE_CONTRACT_EXPIRING) {
                $hasOpenContractAlert = true;
            }

            $isPastDue = $row->due_date && $row->due_date->lte($today);
            $severity = match (true) {
                $row->alert_type === Alert::TYPE_DATA_CONFLICT => 'danger',
                $row->alert_type === Alert::TYPE_DATA_GAP => 'warning',
                $isPastDue || $row->alert_type === Alert::TYPE_CONTRACT_EXPIRING => 'danger',
                default => 'warning',
            };

            $summary = match ($row->alert_type) {
                Alert::TYPE_RETIREMENT_35Y => $this->formatRetirementAlertSummary(
                    $retirementCalculator->calculateForEmployee($employee, $today)
                ),
                Alert::TYPE_DATA_CONFLICT => 'تعارض منطقي في بيانات الكادر — يُرجى المراجعة والتصحيح',
                Alert::TYPE_DATA_GAP => 'نقص بيانات أساسية مطلوبة للتحقق وحساب التقاعد',
                default => '',
            };

            $items[] = [
                'id' => (string) $row->alert_id,
                'source' => 'persisted',
                'alert_type' => (string) $row->alert_type,
                'type_label' => Alert::TYPE_LABELS[$row->alert_type] ?? (string) $row->alert_type,
                'title' => (string) $row->title,
                'summary' => $summary,
                'status' => 'open',
                'status_label' => 'نشط',
                'severity' => $severity,
                'is_open' => true,
                'due_date' => $row->due_date?->format('Y-m-d'),
                'handled_by' => null,
                'handled_at' => null,
                'can_manage' => false,
                'update_url' => null,
                'url' => null,
            ];
        }

        // 2. التنبيهات الحية من لقطة النظام المرتبطة بهذا الكادر (مع منع التكرار)
        $snapshot = $this->scanAndCache();
        $unitIds = $user->accessibleUnitIds();
        $isGlobalPrivileged = $user->isSuperAdmin() || $user->isUniversityAdmin() || $unitIds === null;
        $accessibleUnitIds = $isGlobalPrivileged ? [] : $unitIds;

        foreach ($snapshot['items'] as $live) {
            if (($live['employee_id'] ?? null) !== $empId) {
                continue;
            }
            $liveKey = (string) ($live['alert_key'] ?? '');
            if ($liveKey !== '' && isset($seenSourceKeys[$liveKey])) {
                continue;
            }
            if (($live['category'] ?? null) === 'hourly_contract' && $hasOpenContractAlert) {
                continue;
            }
            if (! $this->userCanSeeAlert($user, $live, $isGlobalPrivileged, $accessibleUnitIds)) {
                continue;
            }

            $categoryLabel = match ($live['category'] ?? '') {
                'hourly_contract' => 'عقد متعاقد',
                'decision_expiry' => 'قرار إداري',
                'change_request' => 'طلب اعتماد',
                default => 'تنبيه فوري',
            };

            $items[] = [
                'id' => (string) ($live['alert_key'] ?? ''),
                'source' => 'live',
                'alert_type' => (string) ($live['category'] ?? 'live'),
                'type_label' => $categoryLabel,
                'title' => (string) ($live['title'] ?? ''),
                'summary' => (string) ($live['summary'] ?? ''),
                'status' => 'open',
                'status_label' => 'فوري',
                'severity' => (string) ($live['severity'] ?? 'warning'),
                'is_open' => true,
                'due_date' => null,
                'handled_by' => null,
                'handled_at' => null,
                'can_manage' => false,
                'update_url' => null,
                'url' => ($live['url'] ?? null) && ($live['url'] !== route('employees.show', $empId, false))
                    ? (string) $live['url']
                    : null,
            ];
        }

        // ترتيب: النشطة أولاً (حسب الخطورة ثم تاريخ الاستحقاق)، ثم المعالجة
        $sevOrder = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($items, static function (array $a, array $b) use ($sevOrder): int {
            if ($a['is_open'] !== $b['is_open']) {
                return $a['is_open'] ? -1 : 1;
            }
            if ($a['is_open']) {
                $sa = $sevOrder[$a['severity']] ?? 3;
                $sb = $sevOrder[$b['severity']] ?? 3;
                if ($sa !== $sb) {
                    return $sa <=> $sb;
                }
            }
            $da = $a['due_date'] ?? '9999-12-31';
            $db = $b['due_date'] ?? '9999-12-31';

            return strcmp($da, $db);
        });

        $openCount = count(array_filter($items, fn (array $i): bool => $i['is_open']));
        $resolvedCount = count($items) - $openCount;

        return [
            'items' => $items,
            'open_count' => $openCount,
            'resolved_count' => $resolvedCount,
            'total_count' => count($items),
            'can_view' => true,
            'can_manage_any' => $canManageAny,
        ];
    }

    private function userCanSeeAlert(
        AppUser $user,
        array $item,
        bool $isGlobalPrivileged,
        array $accessibleUnitIds
    ): bool {
        if (($item['category'] ?? null) === 'change_request') {
            return $this->userCanSeeChangeRequestAlert($user, $item, $accessibleUnitIds);
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isSelfOnly()) {
            return ! empty($item['allow_employee_self'])
                && $user->employee_id
                && ($item['employee_id'] ?? null) === $user->employee_id;
        }

        // التحقق من الصلاحية المطلوبة
        $allowedByPerm = false;
        foreach ($item['required_any_permission'] ?? [] as $perm) {
            if ($user->hasPermission($perm)) {
                $allowedByPerm = true;
                break;
            }
        }

        if (! $allowedByPerm) {
            return ! empty($item['allow_employee_self'])
                && $user->employee_id
                && ($item['employee_id'] ?? null) === $user->employee_id;
        }

        // إذا كان للمستخدم مجال بيانات مقيد (أكاديمي / إداري / متقاعدين)، نتحقق من تطابق تنبيه الكادر مع الفئات الفعلية
        if (! $user->hasUnrestrictedDomain() && ! empty($item['eligible_domains'])) {
            $allowedDomains = $user->effectiveStaffTypes();
            if (! empty($user->data_domain) && in_array($user->data_domain, ['contractor', 'academic_and_contractor', 'dispatched'], true)) {
                $allowedDomains = [$user->data_domain];
            }
            if (count(array_intersect($allowedDomains, $item['eligible_domains'])) === 0) {
                return false;
            }
        }

        // التنبيهات الشاملة على مستوى النظام أو كشوف الرواتب لا تظهر إلا للإدارات الجامعية أو مدراء المستخدمين
        if ($item['unit_ids'] === null) {
            return $isGlobalPrivileged || $user->hasPermission('users.view|audit_logs.view');
        }

        if ($isGlobalPrivileged) {
            return true;
        }

        if ($user->employee_id && ($item['employee_id'] ?? null) === $user->employee_id) {
            return true;
        }

        return count(array_intersect($item['unit_ids'], $accessibleUnitIds)) > 0;
    }

    /**
     * توجيه تنبيهات طلبات الاعتماد والتعديل حصراً للمسؤول عن المرحلة الحالية فقط.
     */
    private function userCanSeeChangeRequestAlert(
        AppUser $user,
        array $item,
        array $accessibleUnitIds
    ): bool {
        if ($user->isSelfOnly()) {
            return false;
        }

        $actingLevel = WorkflowService::actingApprovalLevel($user);
        if (! $actingLevel || $actingLevel !== ($item['current_stage'] ?? null)) {
            return false;
        }

        if (! $user->isSuperAdmin() && ($item['requested_by_user_id'] ?? null) === $user->user_id) {
            return false;
        }

        $authority = $item['competent_authority'] ?? null;
        if (! $user->isSuperAdmin() && $authority) {
            if ($authority === 'system_admin') {
                return false;
            }
            if ($user->hasRole('HR_MANAGER') && $authority !== 'hr') {
                return false;
            }
            if ($user->hasRole('ACADEMIC_AFFAIRS_MANAGER') && $authority !== 'academic_affairs') {
                return false;
            }
            if ($user->hasRole('LEGAL_AFFAIRS') && $authority !== 'legal_affairs') {
                return false;
            }
        }

        if (! $user->hasUnrestrictedDomain() && ! empty($item['eligible_domains'])) {
            $allowedDomains = $user->effectiveStaffTypes();
            if (! empty($user->data_domain) && in_array($user->data_domain, ['contractor', 'academic_and_contractor', 'dispatched'], true)) {
                $allowedDomains = [$user->data_domain];
            }
            if (count(array_intersect($allowedDomains, $item['eligible_domains'])) === 0) {
                return false;
            }
        }

        if (in_array($actingLevel, ['dept', 'faculty'], true)) {
            $itemUnits = is_array($item['unit_ids'] ?? null) ? $item['unit_ids'] : [];

            return count(array_intersect($itemUnits, $accessibleUnitIds)) > 0;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function eligibleDomainsForEmployee(Employee $emp): array
    {
        $domains = ['all', 'legal'];
        $primary = $emp->primaryCategory();

        if ($primary === 'academic') {
            $domains[] = 'academic';
            if ($emp->isHourly()) {
                $domains[] = 'contractor';
                $domains[] = 'academic_and_contractor';
            }
        } else {
            $domains[] = 'administrative';
            if ($emp->isHourly()) {
                $domains[] = 'contractor';
            }
        }

        return array_values(array_unique($domains));
    }

    /**
     * @return array<string, string>
     */
    private function getDismissedKeys(string $userId): array
    {
        $path = $this->dismissedFilePath($userId);
        if (! file_exists($path)) {
            return [];
        }

        $data = json_decode(file_get_contents($path) ?: '[]', true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, string>  $keys
     */
    private function saveDismissedKeys(string $userId, array $keys): void
    {
        $dir = storage_path('app/private/alerts');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents($this->dismissedFilePath($userId), json_encode($keys, JSON_UNESCAPED_UNICODE));
    }

    private function dismissedFilePath(string $userId): string
    {
        $safeId = preg_replace('/[^A-Za-z0-9\-_]/', '', $userId) ?: 'unknown';

        return storage_path('app/private/alerts/dismissed_'.$safeId.'.json');
    }

    /**
     * صياغة ملخص واضح يحدد سبب الاستحقاق الفعلي ويميّزه عن الحد الآخر.
     *
     * @param  array<string, mixed>  $calc
     */
    private function formatRetirementAlertSummary(array $calc): string
    {
        $ageDate = $calc['age_retirement_date']?->format('Y-m-d');
        $serviceDate = $calc['service_retirement_date']?->format('Y-m-d');
        $retAge = $calc['retirement_age'];
        $trigger = $calc['trigger'] ?? null;

        $parts = [];
        if ($trigger === 'age' && $ageDate !== null) {
            $parts[] = "السبب: بلوغ سن {$retAge} سنة ({$ageDate})";
            if ($serviceDate !== null) {
                $parts[] = 'موعد إكمال '.RetirementCalculatorService::MANDATORY_SERVICE_YEARS." سنة خدمة لاحقاً: {$serviceDate}";
            }
        } elseif ($trigger === 'service' && $serviceDate !== null) {
            $parts[] = 'السبب: إكمال '.RetirementCalculatorService::MANDATORY_SERVICE_YEARS." سنة خدمة ({$serviceDate})";
            if ($ageDate !== null) {
                $parts[] = "موعد بلوغ سن {$retAge} سنة لاحقاً: {$ageDate}";
            }
        } elseif ($trigger === 'both' && $ageDate !== null) {
            $parts[] = "السبب: بلوغ سن {$retAge} سنة وإكمال ".RetirementCalculatorService::MANDATORY_SERVICE_YEARS." سنة خدمة معاً ({$ageDate})";
        } else {
            if ($ageDate !== null) {
                $parts[] = "موعد بلوغ سن {$retAge} سنة: {$ageDate}";
            }
            if ($serviceDate !== null) {
                $parts[] = 'موعد إكمال '.RetirementCalculatorService::MANDATORY_SERVICE_YEARS." سنة خدمة: {$serviceDate}";
            }
        }

        if (! empty($calc['check_status'])) {
            $parts[] = 'الحالة: '.$calc['check_status'];
        }

        return implode(' — ', $parts);
    }
}
