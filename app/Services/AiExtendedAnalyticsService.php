<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\ContractorContract;
use App\Models\Employee;
use Illuminate\Support\Str;

/**
 * خدمات التحليلات البصرية المتقدمة (الخط الزمني للتعيينات، التراكيب المكدسة، مطابقة الكفاءات، الترقيات، التدقيق، والسيرة الزمنية).
 */
class AiExtendedAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function hiringTimeline(AppUser $user): array
    {
        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->get(['employee_id', 'first_appointment_date']);

        $byYear = [];
        $missing = 0;
        $yearsTenure = [];
        $oldest = null;
        $newest = null;

        foreach ($employees as $emp) {
            if (! $emp->first_appointment_date) {
                $missing++;

                continue;
            }
            $y = (string) $emp->first_appointment_date->year;
            $byYear[$y] = ($byYear[$y] ?? 0) + 1;
            $yearsTenure[] = max(0, $emp->first_appointment_date->diffInYears(now()));

            if ($oldest === null || $emp->first_appointment_date->lt($oldest)) {
                $oldest = $emp->first_appointment_date;
            }
            if ($newest === null || $emp->first_appointment_date->gt($newest)) {
                $newest = $emp->first_appointment_date;
            }
        }
        ksort($byYear);
        $avgTenure = ! empty($yearsTenure) ? round(array_sum($yearsTenure) / count($yearsTenure), 1) : 0;

        return [
            'ok' => true,
            'summary' => 'تحليل التعيينات عبر '.count($byYear)." سنة: متوسط سنوات الخدمة {$avgTenure} سنة (أقدم تعيين: ".($oldest?->format('Y-m-d') ?? '-').').',
            'kpis' => [
                ['label' => 'متوسط سنوات الخدمة', 'value' => "{$avgTenure} سنة", 'tone' => 'teal'],
                ['label' => 'أقدم تعيين', 'value' => $oldest?->format('Y') ?? '-', 'tone' => 'slate'],
                ['label' => 'أحدث تعيين', 'value' => $newest?->format('Y') ?? '-', 'tone' => 'blue'],
                ['label' => 'بدون تاريخ تعيين', 'value' => $missing, 'tone' => $missing > 0 ? 'amber' : 'emerald'],
            ],
            'chart' => [
                'type' => 'line',
                'title' => 'منحنى التعيينات عبر السنوات',
                'labels' => array_keys($byYear),
                'values' => array_values($byYear),
            ],
            'table' => [
                'title' => 'توزيع التعيينات حسب السنة',
                'columns' => ['سنة التعيين', 'عدد المعينين'],
                'rows' => array_map(fn ($y, $c) => [$y, $c], array_keys($byYear), array_values($byYear)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function unitCompositionStacked(AppUser $user): array
    {
        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff',
                'administrativeStaff',
                'hourlyContractor',
            ])
            ->get();

        $units = [];
        foreach ($employees as $emp) {
            $uName = $emp->current_unit?->unit_name_ar ?? 'غير منسب';
            if (! isset($units[$uName])) {
                $units[$uName] = ['academic' => 0, 'admin' => 0, 'hourly' => 0, 'total' => 0];
            }
            $units[$uName]['total']++;
            if ($emp->academicStaff) {
                $units[$uName]['academic']++;
            } elseif ($emp->administrativeStaff) {
                $units[$uName]['admin']++;
            } elseif ($emp->hourlyContractor) {
                $units[$uName]['hourly']++;
            }
        }
        uasort($units, fn ($a, $b) => $b['total'] <=> $a['total']);
        $top = array_slice($units, 0, 10, true);

        return [
            'ok' => true,
            'summary' => 'تحليل التركيب الوظيفي المكدس لـ '.count($units).' وحدة تنظيمية (أكاديمي مقابل إداري مقابل متعاقد).',
            'chart' => [
                'type' => 'stacked_bar',
                'title' => 'تركيب الكوادر حسب الوحدة (مكدس)',
                'labels' => array_keys($top),
                'series' => [
                    ['name' => 'أكاديمي', 'values' => array_map(fn ($u) => $u['academic'], $top)],
                    ['name' => 'إداري', 'values' => array_map(fn ($u) => $u['admin'], $top)],
                    ['name' => 'متعاقد', 'values' => array_map(fn ($u) => $u['hourly'], $top)],
                ],
            ],
            'table' => [
                'title' => 'تفصيل التركيب حسب الوحدة',
                'columns' => ['الوحدة', 'أكاديمي', 'إداري', 'متعاقد', 'الإجمالي'],
                'rows' => array_map(fn ($name, $u) => [$name, $u['academic'], $u['admin'], $u['hourly'], $u['total']], array_keys($units), array_values($units)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function contractWageAnalytics(AppUser $user): array
    {
        $accessibleEmpIds = Employee::query()->visibleTo($user)->approvedOnly()->select('employee_id');
        $contracts = ContractorContract::query()
            ->whereIn('employee_id', $accessibleEmpIds)
            ->with('employee')
            ->orderByDesc('contract_start_date')
            ->get();

        $today = now()->startOfDay();
        $active = 0;
        $expired = 0;
        $hoursSum = 0;
        $hoursCount = 0;
        $byClass = [];

        foreach ($contracts as $c) {
            if ($c->contract_end_date && $c->contract_end_date->lt($today)) {
                $expired++;
            } else {
                $active++;
            }
            if ($c->weekly_hours) {
                $hoursSum += (int) $c->weekly_hours;
                $hoursCount++;
            }
            $clsLabel = $c->employee?->hourlyContractor?->classification_label ?? 'غير محدد';
            $byClass[$clsLabel] = ($byClass[$clsLabel] ?? 0) + 1;
        }
        $avgHours = $hoursCount > 0 ? round($hoursSum / $hoursCount, 1) : 0;

        return [
            'ok' => true,
            'summary' => "تحليل عقود المتعاقدين ({$contracts->count()} عقداً): سارية {$active}، منتهية {$expired}، متوسط الساعات الأسبوعية {$avgHours} ساعة.",
            'kpis' => [
                ['label' => 'إجمالي العقود', 'value' => $contracts->count(), 'tone' => 'slate'],
                ['label' => 'عقود سارية', 'value' => $active, 'tone' => 'emerald'],
                ['label' => 'عقود منتهية', 'value' => $expired, 'tone' => $expired > 0 ? 'rose' : 'emerald'],
                ['label' => 'متوسط الساعات/أسبوع', 'value' => $avgHours, 'tone' => 'blue'],
            ],
            'chart' => [
                'type' => 'column',
                'title' => 'توزيع العقود حسب تصنيف المتعاقد',
                'labels' => array_keys($byClass),
                'values' => array_values($byClass),
            ],
            'table' => [
                'title' => 'سجل عقود المتعاقدين',
                'columns' => ['رقم العقد', 'الموظف', 'التصنيف', 'الساعات', 'انتهاء العقد'],
                'rows' => $contracts->take(20)->map(fn ($c) => [
                    $c->contract_number ?? '-',
                    $c->employee?->full_name_ar ?? '-',
                    $c->employee?->hourlyContractor?->classification_label ?? '-',
                    (string) ($c->weekly_hours ?? '-'),
                    $c->contract_end_date?->format('Y-m-d') ?? 'مفتوح',
                ])->values()->all(),
            ],
        ];
    }

    /**
     * مطابقة الكفاءات والخبراء (Expert Finder) مع توسيع المترادفات الدلالية.
     *
     * @return array<string, mixed>
     */
    public function expertMatcher(AppUser $user, string $topic): array
    {
        $cleanTopic = trim($topic);
        $normTopic = ArabicSearchService::normalize($cleanTopic);

        $synonymGroups = [
            ['ذكاء اصطناعي', 'تعلم الة', 'تعلم الي', 'علوم حاسوب', 'حاسوب', 'برمجيات', 'بيانات', 'ai', 'machine learning', 'computer'],
            ['امن سيبراني', 'شبكات', 'امن معلومات', 'اتصالات'],
            ['هندسة', 'مدنية', 'معمارية', 'كهربائية', 'ميكانيكية'],
            ['ادارة', 'اعمال', 'موارد بشرية', 'تخطيط', 'جودة'],
            ['محاسبة', 'مالية', 'اقتصاد', 'تمويل'],
            ['قانون', 'شريعة', 'فقه', 'تشريع'],
            ['طب', 'صحة', 'تمريض', 'صيدلة', 'مختبرات'],
        ];

        $searchTerms = array_values(array_filter(explode(' ', $normTopic)));
        foreach ($synonymGroups as $group) {
            foreach ($group as $kw) {
                $normKw = ArabicSearchService::normalize($kw);
                if ($normTopic !== '' && (str_contains($normTopic, $normKw) || str_contains($normKw, $normTopic))) {
                    foreach ($group as $syn) {
                        $searchTerms[] = ArabicSearchService::normalize($syn);
                    }
                    break;
                }
            }
        }
        $searchTerms = array_values(array_unique(array_filter($searchTerms)));

        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'exactSpecialization',
                'appointmentQualLevel',
                'qualifications.level',
                'qualifications.specialization',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
            ])
            ->get();

        $candidates = [];
        foreach ($employees as $emp) {
            $specText = ArabicSearchService::normalize((string) ($emp->exactSpecialization?->specialization_name_ar ?? ''));
            $qualTexts = $emp->qualifications->map(fn ($q) => ArabicSearchService::normalize(
                ($q->specialization?->specialization_name_ar ?? '').' '.($q->level?->level_name_ar ?? '')
            ))->implode(' ');
            $combined = trim($specText.' '.$qualTexts);

            if ($combined === '' && empty($searchTerms)) {
                continue;
            }

            $score = 0;
            $matchedTerms = [];
            if ($normTopic !== '' && str_contains($combined, $normTopic)) {
                $score += 50;
                $matchedTerms[] = $cleanTopic;
            }
            foreach ($searchTerms as $term) {
                if (mb_strlen($term) >= 2 && str_contains($combined, $term)) {
                    $score += 20;
                    $matchedTerms[] = $term;
                }
            }

            if ($score === 0 && $normTopic !== '') {
                continue;
            }

            $highestLevel = $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first()?->level
                ?? $emp->appointmentQualLevel;
            $score += min(30, ((int) ($highestLevel?->level_order ?? 0)) * 3);

            $rankName = $emp->current_academic_rank?->rank_name_ar ?? '-';
            if ($rankName !== '-') {
                $score += 10;
            }

            $candidates[] = [
                'employee_id' => (string) $emp->employee_id,
                'name' => $emp->full_name_ar,
                'unit' => $emp->current_unit?->unit_name_ar ?? 'غير محدد',
                'specialization' => $emp->exactSpecialization?->specialization_name_ar ?? 'غير محدد',
                'qualification' => $highestLevel?->level_name_ar ?? 'غير محدد',
                'rank' => $rankName,
                'score' => min(100, $score),
            ];
        }

        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($candidates, 0, 15);

        return [
            'ok' => true,
            'topic' => $cleanTopic,
            'matched_count' => count($candidates),
            'summary' => 'مطابقة الكفاءات لمجال «'.($cleanTopic ?: 'الكل').'»: تم ترشيح '.count($candidates).' خبيراً مرتبين حسب درجة الملاءمة والمؤهل والرتبة.',
            'chart' => ! empty($top) ? [
                'type' => 'bar',
                'title' => 'أعلى المرشحين ملاءمة للمجال',
                'labels' => array_map(fn ($c) => $c['name'], array_slice($top, 0, 8)),
                'values' => array_map(fn ($c) => $c['score'], array_slice($top, 0, 8)),
            ] : null,
            'table' => [
                'title' => 'قائمة الخبراء والمرشحين للجان',
                'columns' => ['الاسم', 'الوحدة', 'التخصص الدقيق', 'المؤهل', 'الرتبة', 'درجة الملاءمة'],
                'rows' => array_map(fn ($c) => [
                    $c['name'],
                    $c['unit'],
                    $c['specialization'],
                    $c['qualification'],
                    $c['rank'],
                    "{$c['score']}%",
                ], $top),
                'row_urls' => array_map(fn ($c) => route('employees.show', $c['employee_id'], false), $top),
                'link_col' => 0,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function promotionEligibility(AppUser $user, int $minYears = 4): array
    {
        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff.currentRankAssignment.academicRank',
                'administrativeStaff.currentGradeAssignment.jobGrade',
            ])
            ->get();

        $eligible = [];
        $byTrack = ['أكاديمي' => 0, 'إداري' => 0];

        foreach ($employees as $emp) {
            $rankAssign = $emp->academicStaff?->currentRankAssignment;
            $gradeAssign = $emp->administrativeStaff?->currentGradeAssignment;
            if ($rankAssign && $rankAssign->start_date && (int) ($rankAssign->academicRank?->rank_order ?? 99) !== 1) {
                $years = $rankAssign->start_date->diffInYears(now());
                if ($years >= $minYears) {
                    $byTrack['أكاديمي']++;
                    $eligible[] = [
                        $emp->full_name_ar,
                        'أكاديمي',
                        $emp->current_unit?->unit_name_ar ?? '-',
                        $rankAssign->academicRank?->rank_name_ar ?? '-',
                        "{$years} سنة",
                    ];
                }
            } elseif ($gradeAssign && $gradeAssign->start_date) {
                $years = $gradeAssign->start_date->diffInYears(now());
                if ($years >= $minYears) {
                    $byTrack['إداري']++;
                    $eligible[] = [
                        $emp->full_name_ar,
                        'إداري',
                        $emp->current_unit?->unit_name_ar ?? '-',
                        $gradeAssign->jobGrade?->grade_name_ar ?? '-',
                        "{$years} سنة",
                    ];
                }
            }
        }

        return [
            'ok' => true,
            'eligible_count' => count($eligible),
            'min_years' => $minYears,
            'summary' => "مستحقو الترقية المحتملون (أقدمية >= {$minYears} سنوات): ".count($eligible)." موظفاً (أكاديمي: {$byTrack['أكاديمي']}، إداري: {$byTrack['إداري']}).",
            'kpis' => [
                ['label' => 'إجمالي المستحقين', 'value' => count($eligible), 'tone' => 'teal'],
                ['label' => 'مسار أكاديمي', 'value' => $byTrack['أكاديمي'], 'tone' => 'blue'],
                ['label' => 'مسار إداري', 'value' => $byTrack['إداري'], 'tone' => 'amber'],
                ['label' => 'عتبة الأقدمية', 'value' => "{$minYears} سنوات", 'tone' => 'slate'],
            ],
            'chart' => [
                'type' => 'column',
                'title' => 'توزيع استحقاق الترقية حسب المسار',
                'labels' => array_keys($byTrack),
                'values' => array_values($byTrack),
            ],
            'table' => [
                'title' => "المرشحون لمراجعة الترقية ({$minYears}+ سنوات)",
                'columns' => ['الموظف', 'المسار', 'الوحدة', 'الرتبة/الدرجة الحالية', 'مدة البقاء'],
                'rows' => array_slice($eligible, 0, 25),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function auditActivitySummary(AppUser $user, int $days = 14): array
    {
        if (! $user->isSuperAdmin() && ! $user->hasPermission('audit_logs.view')) {
            return [
                'ok' => true,
                'total_events' => 0,
                'summary' => 'ليس لديك صلاحية الاطلاع على سجلات التدقيق الرقمي.',
                'kpis' => [],
                'charts' => [],
                'table' => [
                    'title' => 'سجلات التدقيق',
                    'columns' => [],
                    'rows' => [],
                ],
            ];
        }

        $since = now()->subDays(min(60, max(1, $days)));
        $logs = AuditLog::query()
            ->where('occurred_at', '>=', $since)
            ->orderByDesc('occurred_at')
            ->limit(400)
            ->get(['action_code', 'entity_name', 'occurred_at']);

        $byDay = [];
        $byAction = [];
        foreach ($logs as $log) {
            $d = $log->occurred_at?->format('m-d') ?? '-';
            $byDay[$d] = ($byDay[$d] ?? 0) + 1;
            $act = (string) ($log->action_code ?? 'OTHER');
            $byAction[$act] = ($byAction[$act] ?? 0) + 1;
        }
        ksort($byDay);
        arsort($byAction);
        $topActions = array_slice($byAction, 0, 8, true);

        return [
            'ok' => true,
            'total_events' => $logs->count(),
            'summary' => "نشاط التدقيق الرقمي خلال آخر {$days} يوماً: {$logs->count()} عملية مسجلة عبر ".count($byAction).' نوعاً.',
            'kpis' => [
                ['label' => 'إجمالي العمليات', 'value' => $logs->count(), 'tone' => 'teal'],
                ['label' => 'أكثر عملية تكراراً', 'value' => array_key_first($topActions) ?? '-', 'tone' => 'blue'],
                ['label' => 'الفترة', 'value' => "{$days} يوماً", 'tone' => 'slate'],
            ],
            'charts' => [
                [
                    'type' => 'line',
                    'title' => "نشاط النظام اليومي (آخر {$days} يوماً)",
                    'labels' => array_keys($byDay),
                    'values' => array_values($byDay),
                ],
                [
                    'type' => 'column',
                    'title' => 'توزيع العمليات حسب النوع',
                    'labels' => array_keys($topActions),
                    'values' => array_values($topActions),
                ],
            ],
        ];
    }

    /**
     * بناء السيرة الزمنية الكاملة للموظف (Timeline Visualization).
     *
     * @return array<string, mixed>
     */
    public function employeeCareerTimeline(AppUser $user, string $identifier): array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return ['ok' => true, 'summary' => 'يرجى تحديد اسم الموظف أو رقمه الوظيفي.'];
        }

        $query = Employee::query()
            ->visibleTo($user)
            ->approvedOnly()
            ->with([
                'unitAssignments.organizationalUnit',
                'qualifications.level',
                'qualifications.university',
                'academicStaff.rankHistories.academicRank',
                'administrativeStaff.gradeHistories.jobGrade',
                'decisions.type',
            ]);

        if (Str::isUuid($clean)) {
            $query->where('employee_id', $clean);
        } else {
            $query->search(ArabicSearchService::stripPersonTitle($clean), false);
        }

        $emp = $query->first();
        if (! $emp) {
            return ['ok' => true, 'summary' => "لم يتم العثور على موظف باسم أو رقم '{$clean}' ضمن نطاق صلاحيتك."];
        }

        $events = [];
        if ($emp->first_appointment_date) {
            $events[] = [
                'date' => $emp->first_appointment_date->format('Y-m-d'),
                'kind' => 'تعيين',
                'title' => 'التعيين الأول بالخدمة',
                'detail' => $emp->appointingAuthority?->name_ar ?? 'جامعة إب',
            ];
        }

        foreach ($emp->qualifications as $q) {
            $d = $q->graduation_date?->format('Y-m-d') ?? 'غير مؤرخ';
            $events[] = [
                'date' => $d,
                'kind' => 'مؤهل',
                'title' => 'الحصول على '.($q->level?->level_name_ar ?? 'مؤهل علمي'),
                'detail' => trim(($q->specialization?->specialization_name_ar ?? '').' — '.($q->university?->university_name_ar ?? '')),
            ];
        }

        foreach ($emp->academicStaff?->rankHistories ?? [] as $rh) {
            $events[] = [
                'date' => $rh->start_date?->format('Y-m-d') ?? 'غير مؤرخ',
                'kind' => 'رتبة',
                'title' => 'رتبة علمية: '.($rh->academicRank?->rank_name_ar ?? '-'),
                'detail' => 'رتبة أكاديمية مسجلة',
            ];
        }

        foreach ($emp->administrativeStaff?->gradeHistories ?? [] as $gh) {
            $events[] = [
                'date' => $gh->start_date?->format('Y-m-d') ?? 'غير مؤرخ',
                'kind' => 'درجة',
                'title' => 'درجة إدارية: '.($gh->jobGrade?->grade_name_ar ?? '-'),
                'detail' => 'درجة إدارية مسجلة',
            ];
        }

        foreach ($emp->unitAssignments as $ua) {
            $events[] = [
                'date' => $ua->start_date?->format('Y-m-d') ?? 'غير مؤرخ',
                'kind' => 'تنسيب',
                'title' => 'العمل في '.($ua->organizationalUnit?->unit_name_ar ?? 'وحدة'),
                'detail' => $ua->is_primary_unit ? 'وحدة أساسية' : 'تكليف فرعي',
            ];
        }

        foreach ($emp->decisions as $dec) {
            $events[] = [
                'date' => $dec->issue_date?->format('Y-m-d') ?? 'غير مؤرخ',
                'kind' => 'قرار',
                'title' => ($dec->type?->type_name_ar ?? 'قرار إداري').' رقم '.($dec->decision_number ?? ''),
                'detail' => mb_substr((string) ($dec->statement ?? ''), 0, 120),
            ];
        }

        usort($events, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return [
            'ok' => true,
            'employee_name' => $emp->full_name_ar,
            'events_count' => count($events),
            'summary' => "السيرة الزمنية للموظف {$emp->full_name_ar}: ".count($events).' محطة وظيفية وعلمية.',
            'kpis' => [
                ['label' => 'نوع الكادر', 'value' => $emp->staff_type_label, 'tone' => 'teal'],
                ['label' => 'المحطات المسجلة', 'value' => count($events), 'tone' => 'blue'],
                ['label' => 'الوحدة الحالية', 'value' => $emp->current_unit?->unit_name_ar ?? '-', 'tone' => 'slate'],
            ],
            'timeline' => [
                'title' => "المسار الوظيفي والعلمي: {$emp->full_name_ar}",
                'events' => $events,
            ],
        ];
    }

    /**
     * ترشيح البدلاء الأنسب لموظف أو منصب بناءً على الوحدة والكلية والتخصص والرتبة وسنوات الخدمة ضمن نطاق صلاحية المستخدم.
     *
     * @return array<string, mixed>
     */
    public function successorCandidates(AppUser $user, string $identifier): array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return ['ok' => true, 'found' => false, 'summary' => 'يرجى تحديد اسم الموظف أو رقمه الوظيفي للبحث عن البديل الأنسب.'];
        }

        $relations = [
            'currentUnitAssignment.organizationalUnit',
            'latestUnitAssignment.organizationalUnit',
            'exactSpecialization',
            'appointmentQualLevel',
            'qualifications.level',
            'qualifications.specialization',
            'academicStaff.currentRankAssignment.academicRank',
            'academicStaff.latestRankAssignment.academicRank',
            'administrativeStaff.currentGradeAssignment.jobGrade',
            'administrativeStaff.latestGradeAssignment.jobGrade',
            'hourlyContractor',
        ];

        $targetQuery = Employee::query()->visibleTo($user)->active()->with($relations);
        if (Str::isUuid($clean)) {
            $targetQuery->where('employee_id', $clean);
        } else {
            $targetQuery->search(ArabicSearchService::stripPersonTitle($clean), false);
        }

        $target = $targetQuery->first();
        if (! $target) {
            return ['ok' => true, 'found' => false, 'summary' => "لم يتم العثور على موظف باسم أو رقم '{$clean}' ضمن نطاق صلاحيتك."];
        }

        $targetUnit = $target->current_unit;
        $sameUnitIds = $targetUnit ? AiAnalyticsService::collectUnitAndDescendantIds((string) $targetUnit->organizational_unit_id) : [];
        $facultyBranch = $targetUnit?->rootBranchUnit();
        $facultyId = $facultyBranch?->organizational_unit_id ?? $targetUnit?->organizational_unit_id;
        $facultyUnitIds = $facultyId ? AiAnalyticsService::collectUnitAndDescendantIds((string) $facultyId) : [];

        $targetSpecId = $target->exact_specialization_id ? (string) $target->exact_specialization_id : null;
        $targetSpecWords = array_values(array_filter(
            explode(' ', ArabicSearchService::normalize((string) ($target->exactSpecialization?->specialization_name_ar ?? ''))),
            fn ($w) => mb_strlen($w) >= 3
        ));
        $targetPrimaryCategory = $target->primaryCategory();

        $pool = Employee::query()
            ->visibleTo($user)
            ->active()
            ->where('employee_id', '!=', $target->employee_id)
            ->with($relations)
            ->get();

        $rankScoreMap = [
            'PROF' => 18,
            'ASSOC_PROF' => 14,
            'ASST_PROF' => 10,
            'LECTURER' => 6,
            'TA' => 4,
        ];

        $candidates = [];
        foreach ($pool as $emp) {
            $score = 0;
            $reasons = [];

            $empUnitId = (string) ($emp->current_unit?->organizational_unit_id ?? '');
            if ($empUnitId !== '' && in_array($empUnitId, $sameUnitIds, true)) {
                $score += 40;
                $reasons[] = 'نفس القسم/الوحدة';
            } elseif ($empUnitId !== '' && in_array($empUnitId, $facultyUnitIds, true)) {
                $score += 22;
                $reasons[] = 'نفس الكلية';
            }

            $empSpecName = (string) ($emp->exactSpecialization?->specialization_name_ar ?? '');
            $normEmpSpec = ArabicSearchService::normalize($empSpecName);
            if ($targetSpecId !== null && (string) ($emp->exact_specialization_id ?? '') === $targetSpecId) {
                $score += 25;
                $reasons[] = 'نفس التخصص الدقيق';
            } elseif ($normEmpSpec !== '' && ! empty($targetSpecWords)) {
                foreach ($targetSpecWords as $w) {
                    if (str_contains($normEmpSpec, $w)) {
                        $score += 12;
                        $reasons[] = 'تخصص قريب';
                        break;
                    }
                }
            }

            if ($emp->primaryCategory() === $targetPrimaryCategory) {
                $score += 10;
            }

            if ($score < 15) {
                continue;
            }

            $highestLevel = $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first()?->level
                ?? $emp->appointmentQualLevel;
            $score += min(15, ((int) ($highestLevel?->level_order ?? 0)) * 2);

            $rank = $emp->current_academic_rank;
            $grade = $emp->current_job_grade;
            $rankOrder = $rank?->rank_order !== null ? (int) $rank->rank_order : null;
            if ($rankOrder !== null) {
                $score += match ($rankOrder) {
                    1 => 18,
                    2 => 14,
                    3 => 10,
                    4 => 6,
                    5 => 4,
                    default => 5,
                };
            } elseif ($grade) {
                $score += 8;
            }

            $serviceYears = $emp->first_appointment_date ? max(0, (int) $emp->first_appointment_date->diffInYears(now())) : 0;
            $score += min(12, (int) floor($serviceYears / 2));

            $rankOrGrade = $rank?->rank_name_ar ?? $grade?->grade_name_ar ?? '-';
            $candidates[] = [
                'employee_id' => (string) $emp->employee_id,
                'name' => $emp->full_name_ar,
                'unit' => $emp->current_unit?->unit_name_ar ?? '-',
                'specialization' => $empSpecName !== '' ? $empSpecName : '-',
                'qualification' => $highestLevel?->level_name_ar ?? '-',
                'rank_or_grade' => $rankOrGrade,
                'service_years' => $serviceYears,
                'reasons' => implode('، ', $reasons),
                'score' => min(100, $score),
            ];
        }

        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($candidates, 0, 10);

        $rows = [];
        foreach ($top as $idx => $c) {
            $rows[] = [
                $idx + 1,
                $c['name'],
                $c['unit'],
                $c['specialization'],
                $c['qualification'],
                $c['rank_or_grade'],
                $c['service_years'] > 0 ? "{$c['service_years']} سنة" : '-',
                "{$c['score']}% ({$c['reasons']})",
            ];
        }

        $targetUnitName = $targetUnit?->unit_name_ar ?? 'غير محددة';
        $targetSpecLabel = $target->exactSpecialization?->specialization_name_ar ?? 'غير محدد';
        $topSummary = count($top) > 0
            ? 'المرشح الأعلى: '.$top[0]['name']." ({$top[0]['score']}%)."
            : 'لا يوجد مرشحون مطابقون في نفس الوحدة أو التخصص ضمن النطاق.';

        return [
            'ok' => true,
            'found' => true,
            'target' => [
                'employee_id' => (string) $target->employee_id,
                'name' => $target->full_name_ar,
                'unit' => $targetUnitName,
                'specialization' => $targetSpecLabel,
                'rank_or_grade' => $target->current_academic_rank?->rank_name_ar ?? $target->current_job_grade?->grade_name_ar ?? '-',
                'staff_type' => $target->staff_type_label,
            ],
            'candidates_count' => count($candidates),
            'summary' => "مرشحو البديل للموظف {$target->full_name_ar} ({$targetUnitName} - {$targetSpecLabel}): ".count($candidates)." مرشحاً متاحاً. {$topSummary}",
            'kpis' => [
                ['label' => 'المرشحون المتاحون', 'value' => count($candidates), 'tone' => 'teal'],
                ['label' => 'الوحدة المرجعية', 'value' => $targetUnitName, 'tone' => 'blue'],
                ['label' => 'أعلى ملاءمة', 'value' => count($top) > 0 ? "{$top[0]['score']}%" : '-', 'tone' => 'emerald'],
            ],
            'chart' => ! empty($top) ? [
                'type' => 'bar',
                'title' => "أنسب المرشحين بديلاً عن: {$target->full_name_ar}",
                'labels' => array_map(fn ($c) => $c['name'], array_slice($top, 0, 6)),
                'values' => array_map(fn ($c) => $c['score'], array_slice($top, 0, 6)),
            ] : null,
            'table' => [
                'title' => "قائمة المرشحين البدلاء لـ {$target->full_name_ar}",
                'columns' => ['#', 'المرشح البديل', 'الوحدة', 'التخصص', 'المؤهل', 'الرتبة / الدرجة', 'الخدمة', 'الملاءمة'],
                'rows' => $rows,
                'row_urls' => array_map(fn ($c) => route('employees.show', $c['employee_id'], false), $top),
                'link_col' => 1,
            ],
        ];
    }
}
