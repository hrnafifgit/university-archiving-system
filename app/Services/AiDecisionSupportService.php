<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\Employee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * محرك دعم اتخاذ القرار والتحليلات التنفيذية المعمّقة (تشكيل اللجان، بطاقات الجاهزية، أولويات التوظيف، محاكاة القرارات، وتقييم الجدارة).
 */
class AiDecisionSupportService
{
    public function __construct(protected ArchiveComplianceService $archiveCompliance) {}

    /**
     * المرحلة 1: تشكيل لجنة متعددة المعايير (تخصص + رتبة + مؤهل + تنوع الوحدات).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function committeeBuilder(AppUser $user, array $params): array
    {
        $topic = trim((string) ($params['topic'] ?? ''));
        $size = min(15, max(2, (int) ($params['size'] ?? 5)));
        $unitName = trim((string) ($params['unit_name'] ?? ''));
        $requirePhd = filter_var($params['require_phd'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $diverseUnits = filter_var($params['diverse_units'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $loaded = $this->loadEmployees($user, $unitName);
        if (! $loaded['ok']) {
            return $loaded['error'];
        }

        /** @var Collection<int, Employee> $employees */
        $employees = $loaded['employees'];
        $archiveMap = $this->archiveMapForUser($user);
        $terms = $this->expandTopicTerms($topic);

        $scored = [];
        foreach ($employees as $emp) {
            if ($emp->isRetired()) {
                continue;
            }

            $highestLevel = $this->highestQualificationLevel($emp);
            $qualName = (string) ($highestLevel?->level_name_ar ?? '-');
            $qualOrder = (int) ($highestLevel?->level_order ?? 0);

            if ($requirePhd && ! str_contains($qualName, 'دكتوراه')) {
                continue;
            }

            $score = 10;
            $specText = ArabicSearchService::normalize((string) ($emp->exactSpecialization?->specialization_name_ar ?? ''));
            $qualTexts = $emp->qualifications->map(fn ($q) => ArabicSearchService::normalize(
                ($q->specialization?->specialization_name_ar ?? '').' '.($q->level?->level_name_ar ?? '')
            ))->implode(' ');
            $combined = trim($specText.' '.$qualTexts);

            if (! empty($terms)) {
                $matched = false;
                foreach ($terms as $t) {
                    if ($t !== '' && str_contains($combined, $t)) {
                        $score += 40;
                        $matched = true;
                        break;
                    }
                }
                if (! $matched) {
                    continue;
                }
            }

            if (str_contains($qualName, 'دكتوراه')) {
                $score += 20;
            } elseif (str_contains($qualName, 'ماجستير')) {
                $score += 10;
            } else {
                $score += min(8, $qualOrder);
            }

            $rank = $emp->current_academic_rank;
            $grade = $emp->current_job_grade;
            $rankScore = $this->rankScore($rank?->rank_order !== null ? (int) $rank->rank_order : null, $grade !== null);
            $score += $rankScore;

            $serviceYears = $emp->first_appointment_date ? max(0, (int) $emp->first_appointment_date->diffInYears(now())) : 0;
            $score += min(10, (int) floor($serviceYears / 2));

            $archivePct = (int) ($archiveMap[(string) $emp->employee_id]['completion_pct'] ?? 0);
            $score += (int) round($archivePct / 20);

            if ($emp->hasDualRoleConflict()) {
                $score -= 15;
            }

            $unit = $emp->current_unit?->unit_name_ar ?? 'غير منسب';
            $scored[] = [
                'employee_id' => (string) $emp->employee_id,
                'name' => $emp->full_name_ar,
                'unit' => $unit,
                'specialization' => $emp->exactSpecialization?->specialization_name_ar ?? '-',
                'qualification' => $qualName,
                'rank_or_grade' => $rank?->rank_name_ar ?? $grade?->grade_name_ar ?? '-',
                'service_years' => $serviceYears,
                'score' => max(10, min(100, $score)),
            ];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $selected = [];
        $usedIds = [];
        $seenUnits = [];

        if ($diverseUnits) {
            foreach ($scored as $cand) {
                if (count($selected) >= $size) {
                    break;
                }
                if (! isset($seenUnits[$cand['unit']])) {
                    $selected[] = $cand;
                    $usedIds[$cand['employee_id']] = true;
                    $seenUnits[$cand['unit']] = true;
                }
            }
        }

        foreach ($scored as $cand) {
            if (count($selected) >= $size) {
                break;
            }
            if (! isset($usedIds[$cand['employee_id']])) {
                $selected[] = $cand;
                $usedIds[$cand['employee_id']] = true;
                $seenUnits[$cand['unit']] = true;
            }
        }

        $avgService = count($selected) > 0
            ? round(array_sum(array_column($selected, 'service_years')) / count($selected), 1)
            : 0;
        $avgScore = count($selected) > 0
            ? (int) round(array_sum(array_column($selected, 'score')) / count($selected))
            : 0;

        $rows = [];
        foreach ($selected as $idx => $c) {
            $rows[] = [
                $idx + 1,
                $c['name'],
                $c['unit'],
                $c['specialization'],
                $c['qualification'],
                $c['rank_or_grade'],
                $c['service_years'] > 0 ? "{$c['service_years']} سنة" : '-',
                "{$c['score']}%",
            ];
        }

        $topicLabel = $topic !== '' ? "لمجال «{$topic}»" : 'العامة';

        return [
            'ok' => true,
            'topic' => $topic,
            'requested_size' => $size,
            'selected_count' => count($selected),
            'distinct_units' => count($seenUnits),
            'summary' => "تشكيل لجنة مقترحة {$topicLabel}: تم اختيار ".count($selected).' أعضاء من '.count($seenUnits)." وحدات تنظيمية بمتوسط ملاءمة {$avgScore}%.",
            'kpis' => [
                ['label' => 'الأعضاء المرشحون', 'value' => count($selected), 'tone' => 'teal'],
                ['label' => 'التنوع التنظيمي', 'value' => count($seenUnits).' وحدات', 'tone' => 'blue'],
                ['label' => 'متوسط سنوات الخدمة', 'value' => "{$avgService} سنة", 'tone' => 'amber'],
                ['label' => 'متوسط الملاءمة', 'value' => "{$avgScore}%", 'tone' => 'emerald'],
            ],
            'chart' => ! empty($selected) ? [
                'type' => 'bar',
                'title' => "ملاءمة أعضاء اللجنة المقترحة {$topicLabel}",
                'labels' => array_map(fn ($c) => $c['name'], $selected),
                'values' => array_map(fn ($c) => $c['score'], $selected),
            ] : null,
            'table' => [
                'title' => "تشكيلة اللجنة المقترحة ({$topicLabel})",
                'columns' => ['#', 'العضو المرشح', 'الوحدة', 'التخصص', 'المؤهل', 'الرتبة / الدرجة', 'الخدمة', 'الملاءمة'],
                'rows' => $rows,
                'row_urls' => array_map(fn ($c) => route('employees.show', $c['employee_id'], false), $selected),
                'link_col' => 1,
            ],
        ];
    }

    /**
     * المرحلة 2: بطاقة أداء وجاهزية الوحدات والكليات (Unit Readiness Scorecard).
     *
     * @return array<string, mixed>
     */
    public function unitScorecard(AppUser $user, ?string $unitName = null): array
    {
        $cleanUnit = trim((string) $unitName);
        $version = (int) Cache::get('uas_stats_version', 1);
        $cacheKey = 'uas_v'.$version.'_unit_scorecard_'.md5(json_encode([
            $user->isSuperAdmin(),
            $user->resolveAnchoredScopeLevel(),
            $user->scope_unit_id,
            $user->employee_id,
            $user->data_domain,
            $user->effectiveStaffTypes(),
            $cleanUnit,
        ]));

        return Cache::remember($cacheKey, 120, function () use ($user, $cleanUnit) {
            return $this->computeUnitScorecard($user, $cleanUnit);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function computeUnitScorecard(AppUser $user, string $unitName): array
    {
        $empQuery = Employee::query()
            ->visibleTo($user)
            ->active();

        if ($unitName !== '') {
            $unit = AiAnalyticsService::resolveUnitForUser($user, $unitName);
            if (! $unit) {
                return [
                    'ok' => true,
                    'found' => false,
                    'summary' => "لم يتم العثور على وحدة باسم '{$unitName}' ضمن نطاق صلاحيتك.",
                ];
            }
            $ids = AiAnalyticsService::collectUnitAndDescendantIds((string) $unit->organizational_unit_id);
            $empQuery->where(function ($q) use ($ids) {
                $q->whereHas('currentUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids))
                    ->orWhereHas('latestUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids));
            });
        }

        $scopedSub = $empQuery->select('employee_id')->toBase();
        $cutoff55 = now()->subYears(55)->toDateString();

        $rows = DB::table('employees as e')
            ->whereIn('e.employee_id', $scopedSub)
            ->leftJoin('employee_organizational_units as eou', function ($join) {
                $join->on('eou.employee_id', '=', 'e.employee_id')
                    ->where('eou.is_primary_unit', '=', true)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_n WHERE eou_n.employee_id = e.employee_id AND eou_n.is_primary_unit = true AND eou_n.start_date > eou.start_date)');
            })
            ->leftJoin('organizational_units as ou', function ($join): void {
                $join->on('ou.organizational_unit_id', '=', 'eou.organizational_unit_id')
                    ->where('ou.is_active', true);
            })
            ->leftJoin('academic_staff as ac', 'ac.employee_id', '=', 'e.employee_id')
            ->leftJoin('administrative_staff as ad', 'ad.employee_id', '=', 'e.employee_id')
            ->leftJoin('qualification_levels as ql', function ($join): void {
                $join->on('ql.qualification_level_id', '=', 'e.appointment_qual_level_id')
                    ->where('ql.is_active', true);
            })
            ->select([
                'e.employee_id',
                'e.date_of_birth',
                DB::raw("COALESCE(ou.unit_name_ar, 'غير منسب') as unit_name"),
                DB::raw('eou.organizational_unit_id as has_unit'),
                DB::raw('CASE WHEN ac.employee_id IS NOT NULL AND ad.employee_id IS NOT NULL THEN 1 ELSE 0 END as is_dual'),
                DB::raw("CASE WHEN ql.level_name_ar LIKE '%دكتوراه%' OR ql.level_name_ar LIKE '%ماجستير%' OR EXISTS (SELECT 1 FROM employee_qualifications eq JOIN qualification_levels eql ON eql.qualification_level_id = eq.qualification_level_id AND eql.is_active = TRUE WHERE eq.employee_id = e.employee_id AND (eql.level_name_ar LIKE '%دكتوراه%' OR eql.level_name_ar LIKE '%ماجستير%')) THEN 1 ELSE 0 END as has_higher_qual"),
            ])
            ->get();

        $archiveMap = $this->archiveMapForUser($user);

        $buckets = [];
        foreach ($rows as $r) {
            $uName = (string) $r->unit_name;
            if (! isset($buckets[$uName])) {
                $buckets[$uName] = [
                    'total' => 0,
                    'higher_qual' => 0,
                    'archive_sum' => 0,
                    'under_55' => 0,
                    'clean_records' => 0,
                ];
            }
            $b = &$buckets[$uName];
            $b['total']++;
            $b['higher_qual'] += (int) $r->has_higher_qual;
            $b['archive_sum'] += (int) ($archiveMap[(string) $r->employee_id]['completion_pct'] ?? 0);

            if ($r->date_of_birth === null || (string) $r->date_of_birth > $cutoff55) {
                $b['under_55']++;
            }
            if ($r->date_of_birth !== null && ! (bool) $r->is_dual && $r->has_unit !== null) {
                $b['clean_records']++;
            }
            unset($b);
        }

        $scorecards = [];
        foreach ($buckets as $uName => $b) {
            $t = max(1, $b['total']);
            $qualPct = (int) round(($b['higher_qual'] / $t) * 100);
            $archivePct = (int) round($b['archive_sum'] / $t);
            $stabilityPct = (int) round(($b['under_55'] / $t) * 100);
            $dataPct = (int) round(($b['clean_records'] / $t) * 100);
            $overall = (int) round(0.30 * $qualPct + 0.30 * $archivePct + 0.25 * $stabilityPct + 0.15 * $dataPct);

            $tier = match (true) {
                $overall >= 80 => 'ممتاز',
                $overall >= 60 => 'مستقر',
                $overall >= 40 => 'يحتاج دعم',
                default => 'حرج',
            };

            $scorecards[] = [
                'unit' => $uName,
                'total' => $b['total'],
                'qual_pct' => $qualPct,
                'archive_pct' => $archivePct,
                'stability_pct' => $stabilityPct,
                'score' => $overall,
                'tier' => $tier,
            ];
        }

        usort($scorecards, fn ($a, $b) => [$b['score'], $b['total']] <=> [$a['score'], $a['total']]);
        $avgOverall = count($scorecards) > 0
            ? (int) round(array_sum(array_column($scorecards, 'score')) / count($scorecards))
            : 0;
        $topUnit = $scorecards[0] ?? null;
        $lowestUnit = ! empty($scorecards) ? $scorecards[count($scorecards) - 1] : null;
        $topChart = array_slice($scorecards, 0, 10);

        return [
            'ok' => true,
            'units_evaluated' => count($scorecards),
            'overall_score' => $avgOverall,
            'summary' => 'تقييم جاهزية '.count($scorecards)." وحدة تنظيمية: متوسط الجاهزية المؤسسية {$avgOverall}%؛ الأعلى «".($topUnit['unit'] ?? '-').'» ('.($topUnit['score'] ?? 0).'%)، والأكثر احتياجاً للدعم «'.($lowestUnit['unit'] ?? '-').'» ('.($lowestUnit['score'] ?? 0).'%).',
            'kpis' => [
                ['label' => 'الوحدات المقيّمة', 'value' => count($scorecards), 'tone' => 'teal'],
                ['label' => 'متوسط الجاهزية', 'value' => "{$avgOverall}%", 'tone' => $avgOverall >= 70 ? 'emerald' : 'amber'],
                ['label' => 'الأعلى جاهزية', 'value' => ($topUnit['unit'] ?? '-').' ('.($topUnit['score'] ?? 0).'%)', 'tone' => 'blue'],
                ['label' => 'تحتاج أولوية دعم', 'value' => ($lowestUnit['unit'] ?? '-').' ('.($lowestUnit['score'] ?? 0).'%)', 'tone' => 'rose'],
            ],
            'charts' => [
                [
                    'type' => 'gauge',
                    'title' => 'مؤشر الجاهزية المؤسسية العام للوحدات',
                    'value' => $avgOverall,
                    'max' => 100,
                    'unit' => '%',
                ],
                [
                    'type' => 'bar',
                    'title' => 'ترتيب الوحدات حسب نقاط الجاهزية (من 100)',
                    'labels' => array_map(fn ($s) => $s['unit'], $topChart),
                    'values' => array_map(fn ($s) => $s['score'], $topChart),
                ],
            ],
            'table' => [
                'title' => 'بطاقة جاهزية الوحدات التنظيمية',
                'columns' => ['الوحدة التنظيمية', 'الكوادر', 'المؤهلات العليا', 'اكتمال الأرشيف', 'الاستقرار العمري', 'نقاط الجاهزية', 'التصنيف'],
                'rows' => array_map(fn ($s) => [
                    $s['unit'],
                    $s['total'],
                    "{$s['qual_pct']}%",
                    "{$s['archive_pct']}%",
                    "{$s['stability_pct']}%",
                    "{$s['score']}%",
                    $s['tier'],
                ], array_slice($scorecards, 0, 20)),
            ],
        ];
    }

    /**
     * المرحلة 3: محرك أولويات التعيين والاستقطاب (نقص حملة الدكتوراه، التقاعد القريب، والاعتماد على الساعات).
     *
     * @return array<string, mixed>
     */
    public function recruitmentPriorities(AppUser $user, ?string $unitName = null): array
    {
        $loaded = $this->loadEmployees($user, trim((string) $unitName));
        if (! $loaded['ok']) {
            return $loaded['error'];
        }

        /** @var Collection<int, Employee> $employees */
        $employees = $loaded['employees'];
        $buckets = [];

        foreach ($employees as $emp) {
            $uName = $emp->current_unit?->unit_name_ar ?? 'غير منسب';
            if ($uName === 'غير منسب') {
                continue;
            }
            if (! isset($buckets[$uName])) {
                $buckets[$uName] = ['total' => 0, 'phd' => 0, 'near_ret' => 0, 'hourly' => 0];
            }
            $buckets[$uName]['total']++;
            $qual = (string) ($this->highestQualificationLevel($emp)?->level_name_ar ?? '');
            if (str_contains($qual, 'دكتوراه')) {
                $buckets[$uName]['phd']++;
            }
            $age = $emp->date_of_birth?->age;
            if ($age !== null && $age >= 55) {
                $buckets[$uName]['near_ret']++;
            }
            if ($emp->hourlyContractor !== null && $emp->academicStaff === null) {
                $buckets[$uName]['hourly']++;
            }
        }

        $priorities = [];
        $zeroPhdUnits = 0;
        $totalNearRet = 0;
        $totalHourlyOnly = 0;

        foreach ($buckets as $uName => $b) {
            $t = max(1, $b['total']);
            $score = 0;
            $reasons = [];

            if ($b['phd'] === 0) {
                $zeroPhdUnits++;
                $score += 35;
                $reasons[] = 'لا يوجد حملة دكتوراه';
            } elseif ($b['phd'] === 1) {
                $score += 20;
                $reasons[] = 'حامل دكتوراه واحد فقط';
            }

            if ($b['near_ret'] > 0) {
                $totalNearRet += $b['near_ret'];
                $retPct = ($b['near_ret'] / $t) * 100;
                $score += min(35, (int) round($retPct * 0.6));
                $reasons[] = "تقاعد قريب ({$b['near_ret']})";
            }

            if ($b['hourly'] > 0) {
                $totalHourlyOnly += $b['hourly'];
                $hourlyPct = ($b['hourly'] / $t) * 100;
                $score += min(25, (int) round($hourlyPct * 0.5));
                $reasons[] = "اعتماد على ساعات ({$b['hourly']})";
            }

            if ($b['total'] <= 2) {
                $score += 15;
                $reasons[] = 'حجم كادر محدود';
            }

            if ($score === 0) {
                continue;
            }

            $score = min(100, $score);
            $level = $score >= 70 ? 'حرج' : ($score >= 45 ? 'عالي' : 'متوسط');

            $priorities[] = [
                'unit' => $uName,
                'total' => $b['total'],
                'phd' => $b['phd'],
                'near_ret' => $b['near_ret'],
                'hourly' => $b['hourly'],
                'score' => $score,
                'level' => $level,
                'reasons' => implode('، ', $reasons),
            ];
        }

        usort($priorities, fn ($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($priorities, 0, 12);
        $topUnit = $top[0]['unit'] ?? '-';

        return [
            'ok' => true,
            'priorities_count' => count($priorities),
            'summary' => 'تحليل أولويات التوظيف لـ '.count($priorities)." وحدة تنظيمية: الأولوية القصوى في «{$topUnit}»، مع وجود {$zeroPhdUnits} وحدات بدون حملة دكتوراه و{$totalNearRet} كادراً في سن التقاعد القريب.",
            'kpis' => [
                ['label' => 'وحدات ذات احتياج', 'value' => count($priorities), 'tone' => 'teal'],
                ['label' => 'بلا حملة دكتوراه', 'value' => $zeroPhdUnits, 'tone' => $zeroPhdUnits > 0 ? 'rose' : 'emerald'],
                ['label' => 'تقاعد قريب (≥55)', 'value' => $totalNearRet, 'tone' => 'amber'],
                ['label' => 'الأعلى أولوية', 'value' => $topUnit, 'tone' => 'blue'],
            ],
            'chart' => ! empty($top) ? [
                'type' => 'bar',
                'title' => 'مؤشر أولوية التعيين والاستقطاب حسب الوحدة',
                'labels' => array_map(fn ($p) => $p['unit'], array_slice($top, 0, 8)),
                'values' => array_map(fn ($p) => $p['score'], array_slice($top, 0, 8)),
            ] : null,
            'table' => [
                'title' => 'أولويات التعيين والاستقطاب في الوحدات',
                'columns' => ['الوحدة', 'الإجمالي', 'دكتوراه', 'تقاعد قريب', 'ساعات فقط', 'الأولوية', 'درجة الخطر', 'الأسباب'],
                'rows' => array_map(fn ($p) => [
                    $p['unit'],
                    $p['total'],
                    $p['phd'],
                    $p['near_ret'],
                    $p['hourly'],
                    "{$p['score']}%",
                    $p['level'],
                    $p['reasons'],
                ], $top),
            ],
        ];
    }

    /**
     * المرحلة 4: محاكاة أثر القرارات الإدارية (التقاعد المخصص / إنهاء عقود الساعات / موجة الترقيات).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function decisionImpactSimulator(AppUser $user, array $params): array
    {
        $scenario = trim((string) ($params['scenario'] ?? 'retirement'));
        $unitName = trim((string) ($params['unit_name'] ?? ''));
        $ageThreshold = min(80, max(45, (int) ($params['age_threshold'] ?? 60)));
        $minYears = min(20, max(1, (int) ($params['min_years'] ?? 4)));

        $loaded = $this->loadEmployees($user, $unitName);
        if (! $loaded['ok']) {
            return $loaded['error'];
        }

        /** @var Collection<int, Employee> $employees */
        $employees = $loaded['employees'];
        $total = $employees->count();

        $unitImpact = [];
        $totalAffected = 0;

        foreach ($employees as $emp) {
            $uName = $emp->current_unit?->unit_name_ar ?? 'غير منسب';
            if (! isset($unitImpact[$uName])) {
                $unitImpact[$uName] = ['before' => 0, 'affected' => 0];
            }
            $unitImpact[$uName]['before']++;

            $isAffected = match ($scenario) {
                'contractors_exit' => $emp->hourlyContractor !== null && $emp->academicStaff === null && $emp->administrativeStaff === null,
                'promotion_wave' => $this->isEligibleForPromotion($emp, $minYears),
                default => $emp->date_of_birth !== null && $emp->date_of_birth->age >= $ageThreshold,
            };

            if ($isAffected) {
                $unitImpact[$uName]['affected']++;
                $totalAffected++;
            }
        }

        $rows = [];
        $chartLabels = [];
        $beforeVals = [];
        $afterVals = [];

        uasort($unitImpact, fn ($a, $b) => $b['affected'] <=> $a['affected']);
        foreach ($unitImpact as $uName => $st) {
            if ($st['affected'] === 0 && count($unitImpact) > 8) {
                continue;
            }
            $pct = $st['before'] > 0 ? round(($st['affected'] / $st['before']) * 100, 1) : 0;
            $after = $scenario === 'promotion_wave' ? $st['before'] : ($st['before'] - $st['affected']);
            $risk = $pct >= 35 ? 'حرج' : ($pct >= 15 ? 'عالي' : 'منخفض');

            $rows[] = [$uName, $st['before'], $st['affected'], $after, "{$pct}%", $risk];
            if (count($chartLabels) < 8) {
                $chartLabels[] = $uName;
                $beforeVals[] = $st['before'];
                $afterVals[] = $scenario === 'promotion_wave' ? $st['affected'] : $after;
            }
        }

        $overallPct = $total > 0 ? round(($totalAffected / $total) * 100, 1) : 0;
        $scenarioLabel = match ($scenario) {
            'contractors_exit' => 'الاستغناء عن المتعاقدين بالساعات فقط',
            'promotion_wave' => "تنفيذ موجة ترقيات للمستحقين (>= {$minYears} سنوات)",
            default => "تطبيق التقاعد عند سن {$ageThreshold} عاماً",
        };
        $seriesTwoLabel = $scenario === 'promotion_wave' ? 'المستحقون للترقية' : 'المتبقي بعد القرار';

        return [
            'ok' => true,
            'scenario' => $scenario,
            'total_before' => $total,
            'total_affected' => $totalAffected,
            'impact_pct' => $overallPct,
            'summary' => "محاكاة قرار «{$scenarioLabel}»: يتأثر {$totalAffected} من أصل {$total} موظفاً ({$overallPct}%).",
            'kpis' => [
                ['label' => 'إجمالي الكادر الحالي', 'value' => $total, 'tone' => 'blue'],
                ['label' => 'المتأثرون بالقرار', 'value' => $totalAffected, 'tone' => 'amber'],
                ['label' => 'نسبة التأثير', 'value' => "{$overallPct}%", 'tone' => $overallPct >= 25 ? 'rose' : 'teal'],
                ['label' => $scenario === 'promotion_wave' ? 'نسبة الاستحقاق' : 'المتبقي الصافي', 'value' => $scenario === 'promotion_wave' ? "{$overallPct}%" : ($total - $totalAffected), 'tone' => 'emerald'],
            ],
            'chart' => ! empty($chartLabels) ? [
                'type' => 'grouped_bar',
                'title' => "محاكاة الأثر: {$scenarioLabel}",
                'labels' => $chartLabels,
                'series' => [
                    ['name' => 'الكادر الحالي', 'values' => $beforeVals],
                    ['name' => $seriesTwoLabel, 'values' => $afterVals],
                ],
            ] : null,
            'table' => [
                'title' => "تفصيل الأثر على الوحدات: {$scenarioLabel}",
                'columns' => ['الوحدة', 'الحالي', 'المتأثرون', $scenario === 'promotion_wave' ? 'العدد الكلي' : 'المتبقي', 'نسبة الأثر', 'مستوى التأثير'],
                'rows' => array_slice($rows, 0, 20),
            ],
        ];
    }

    /**
     * المرحلة 5: التقييم الشامل لأهلية وجدارة موظف محدد لاتخاذ قرار (ترقية / تكليف قيادي / ابتعاث).
     *
     * @return array<string, mixed>
     */
    public function employeeDecisionEvaluation(AppUser $user, string $identifier): array
    {
        $clean = ArabicSearchService::stripPersonTitle($identifier);
        if ($clean === '') {
            return ['ok' => true, 'found' => false, 'summary' => 'يرجى تحديد اسم الموظف أو رقمه الوظيفي لتقييم أهليته.'];
        }

        $query = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'exactSpecialization',
                'appointmentQualLevel',
                'qualifications.level',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'administrativeStaff.currentGradeAssignment.jobGrade',
                'administrativeStaff.latestGradeAssignment.jobGrade',
                'decisions',
            ]);

        if (Str::isUuid($clean)) {
            $query->where('employee_id', $clean);
        } else {
            $query->search($clean, false);
        }

        $emp = $query->first();
        if (! $emp) {
            return ['ok' => true, 'found' => false, 'summary' => "لم يتم العثور على موظف باسم أو رقم '{$clean}' ضمن نطاق صلاحيتك."];
        }

        $singleEval = $this->archiveCompliance->analyzeSingleEmployee($emp);
        $archivePct = (int) ($singleEval['completion_pct'] ?? 0);

        $qualLevel = $this->highestQualificationLevel($emp);
        $qualName = (string) ($qualLevel?->level_name_ar ?? 'غير محدد');
        $rank = $emp->current_academic_rank;
        $grade = $emp->current_job_grade;

        $qualAndRankPts = 8;
        if (str_contains($qualName, 'دكتوراه')) {
            $qualAndRankPts += 8;
        } elseif (str_contains($qualName, 'ماجستير')) {
            $qualAndRankPts += 5;
        }
        $qualAndRankPts += min(9, (int) round($this->rankScore($rank?->rank_order, $grade !== null) / 2));

        $serviceYears = $emp->first_appointment_date ? max(0, (int) $emp->first_appointment_date->diffInYears(now())) : 0;
        $servicePts = min(20, $serviceYears * 2);

        $age = $emp->date_of_birth?->age;
        $yearsTo60 = $age !== null ? max(0, 60 - $age) : null;
        $stabilityPts = $age === null ? 10 : ($age < 55 ? 20 : ($age < 60 ? 12 : 5));

        $archivePts = (int) round(($archivePct / 100) * 20);

        $hasConflict = $emp->hasDualRoleConflict();
        $cleanPts = (! $hasConflict && $emp->date_of_birth !== null && $emp->current_unit !== null) ? 15 : 6;

        $totalScore = min(100, $qualAndRankPts + $servicePts + $stabilityPts + $archivePts + $cleanPts);
        $verdict = $totalScore >= 80 ? 'مؤهل بدرجة عالية' : ($totalScore >= 60 ? 'مؤهل' : 'يحتاج استكمال متطلبات');

        return [
            'ok' => true,
            'found' => true,
            'employee' => [
                'employee_id' => (string) $emp->employee_id,
                'name' => $emp->full_name_ar,
                'unit' => $emp->current_unit?->unit_name_ar ?? 'غير محدد',
                'readiness_score' => $totalScore,
                'verdict' => $verdict,
            ],
            'summary' => "تقييم أهلية الموظف {$emp->full_name_ar}: حقق {$totalScore}% ({$verdict}) بخدمة {$serviceYears} سنة واكتمال أرشيف {$archivePct}%.",
            'kpis' => [
                ['label' => 'نقاط الأهلية', 'value' => "{$totalScore}%", 'tone' => $totalScore >= 75 ? 'emerald' : 'amber'],
                ['label' => 'التقييم', 'value' => $verdict, 'tone' => 'teal'],
                ['label' => 'سنوات الخدمة', 'value' => "{$serviceYears} سنة", 'tone' => 'blue'],
                ['label' => 'اكتمال الأرشيف', 'value' => "{$archivePct}%", 'tone' => $archivePct >= 75 ? 'emerald' : 'rose'],
            ],
            'charts' => [
                [
                    'type' => 'gauge',
                    'title' => "مؤشر الأهلية والجاهزية: {$emp->full_name_ar}",
                    'value' => $totalScore,
                    'max' => 100,
                    'unit' => '%',
                ],
                [
                    'type' => 'bar',
                    'title' => 'تفصيل المعايير الموزونة',
                    'labels' => ['المؤهل والرتبة (25)', 'الأقدمية والخدمة (20)', 'الأفق العمري (20)', 'اكتمال الأرشيف (20)', 'سلامة السجل (15)'],
                    'values' => [$qualAndRankPts, $servicePts, $stabilityPts, $archivePts, $cleanPts],
                ],
            ],
            'table' => [
                'title' => "بطاقة تقييم القرار للموظف: {$emp->full_name_ar}",
                'columns' => ['المعيار', 'البيان الفعلي', 'النقاط المحققة', 'الحد الأقصى'],
                'rows' => [
                    ['المؤهل والرتبة/الدرجة', trim($qualName.' — '.($rank?->rank_name_ar ?? $grade?->grade_name_ar ?? '-')), $qualAndRankPts, 25],
                    ['الأقدمية وسنوات الخدمة', "{$serviceYears} سنة خدمة", $servicePts, 20],
                    ['الأفق العمري المتبقي للتقاعد', $yearsTo60 !== null ? "متبقي {$yearsTo60} سنة (العمر {$age})" : 'غير مسجل', $stabilityPts, 20],
                    ['اكتمال الأرشيف الرقمي', "{$archivePct}% ({$emp->decisions->count()} قرارات مسجلة)", $archivePts, 20],
                    ['سلامة القيد والوحدة', $emp->current_unit?->unit_name_ar ?? 'غير منسب', $cleanPts, 15],
                ],
            ],
        ];
    }

    /**
     * @return array{ok: bool, employees?: Collection<int, Employee>, error?: array<string, mixed>}
     */
    private function loadEmployees(AppUser $user, string $unitName): array
    {
        $query = Employee::query()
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
                'administrativeStaff.currentGradeAssignment.jobGrade',
                'administrativeStaff.latestGradeAssignment.jobGrade',
                'hourlyContractor',
                'employmentRecords.employmentStatus',
            ]);

        if ($unitName !== '') {
            $unit = AiAnalyticsService::resolveUnitForUser($user, $unitName);
            if (! $unit) {
                return [
                    'ok' => false,
                    'error' => [
                        'ok' => true,
                        'found' => false,
                        'summary' => "لم يتم العثور على وحدة باسم '{$unitName}' ضمن نطاق صلاحيتك.",
                    ],
                ];
            }
            $ids = AiAnalyticsService::collectUnitAndDescendantIds((string) $unit->organizational_unit_id);
            $query->where(function ($q) use ($ids) {
                $q->whereHas('currentUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids))
                    ->orWhereHas('latestUnitAssignment', fn ($u) => $u->whereIn('organizational_unit_id', $ids));
            });
        }

        return ['ok' => true, 'employees' => $query->get()];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function archiveMapForUser(AppUser $user): array
    {
        $res = $this->archiveCompliance->analyze($user, [], 500, false);
        $map = [];
        foreach ($res['rows'] ?? [] as $row) {
            if (! empty($row['employee_id'])) {
                $map[(string) $row['employee_id']] = $row;
            }
        }

        return $map;
    }

    private function highestQualificationLevel(Employee $emp): ?object
    {
        return $emp->qualifications->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))->first()?->level
            ?? $emp->appointmentQualLevel;
    }

    private function rankScore(?int $rankOrder, bool $hasGrade): int
    {
        return match ($rankOrder) {
            1 => 18,
            2 => 14,
            3 => 10,
            4 => 6,
            5 => 4,
            default => $hasGrade ? 8 : 2,
        };
    }

    private function isEligibleForPromotion(Employee $emp, int $minYears): bool
    {
        $rankAssign = $emp->academicStaff?->currentRankAssignment;
        if ($rankAssign && $rankAssign->start_date && (int) ($rankAssign->academicRank?->rank_order ?? 99) !== 1) {
            if ($rankAssign->start_date->diffInYears(now()) >= $minYears) {
                return true;
            }
        }

        $gradeAssign = $emp->administrativeStaff?->currentGradeAssignment;
        if ($gradeAssign && $gradeAssign->start_date && $gradeAssign->start_date->diffInYears(now()) >= $minYears) {
            return true;
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function expandTopicTerms(string $topic): array
    {
        $normTopic = ArabicSearchService::normalize($topic);
        if ($normTopic === '') {
            return [];
        }

        $synonymGroups = [
            ['ذكاء اصطناعي', 'تعلم الة', 'علوم حاسوب', 'حاسوب', 'برمجيات', 'بيانات', 'تقنية معلومات'],
            ['امن سيبراني', 'شبكات', 'امن معلومات', 'اتصالات'],
            ['هندسة', 'مدنية', 'معمارية', 'كهربائية', 'ميكانيكية'],
            ['ادارة', 'اعمال', 'موارد بشرية', 'تخطيط', 'جودة'],
            ['محاسبة', 'مالية', 'اقتصاد', 'تمويل'],
            ['قانون', 'شريعة', 'فقه', 'تشريع'],
            ['طب', 'صحة', 'تمريض', 'صيدلة', 'مختبرات', 'جراحة'],
        ];

        $terms = array_values(array_filter(explode(' ', $normTopic), fn ($w) => mb_strlen($w) >= 2));
        foreach ($synonymGroups as $group) {
            foreach ($group as $kw) {
                $normKw = ArabicSearchService::normalize($kw);
                if (str_contains($normTopic, $normKw) || str_contains($normKw, $normTopic)) {
                    foreach ($group as $syn) {
                        $terms[] = ArabicSearchService::normalize($syn);
                    }
                    break;
                }
            }
        }

        return array_values(array_unique(array_merge([$normTopic], $terms)));
    }
}
