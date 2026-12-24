<?php

namespace App\Services;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\AcademicRank;
use App\Models\AppointingAuthority;
use App\Models\AppUser;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\EmploymentStatus;
use App\Models\Governorate;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\QualificationGrade;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Models\University;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * طبقة التخزين المؤقت للبيانات المرجعية وشجرة الوحدات التنظيمية.
 * تخزّن مصفوفات أولية (Primitives Only) لتكون آمنة بالكامل مع serializable_classes=false،
 * ثم تُعيد بناء نماذج Eloquent وتبطل تلقائياً عند أي تعديل.
 */
final class ReferenceCacheService
{
    private const TTL_SECONDS = 3600;

    public static function version(): int
    {
        $val = Cache::get('uas_ref_version', 1);

        return is_numeric($val) ? (int) $val : 1;
    }

    public static function clearCache(bool $broadcast = true, string $entityType = 'all'): void
    {
        $next = self::version() + 1;
        Cache::forever('uas_ref_version', $next);

        if ($broadcast) {
            $actorId = AppUser::current()?->user_id;
            RealtimeDispatcher::dispatchThrottled(
                'reference_data',
                1,
                static fn () => new SidebarTabUpdated(
                    tab: 'master_data',
                    actorUserId: $actorId ? (string) $actorId : null,
                    title: 'تحديث البيانات المرجعية',
                    summary: 'تم تحديث البيانات المرجعية في النظام.',
                    actionCode: 'MASTER_DATA_UPDATED',
                )
            );
        }
    }

    private static function rememberArray(string $suffix, callable $resolver): array
    {
        $key = 'uas_ref_v'.self::version().'_'.$suffix;

        try {
            $cached = Cache::get($key);
            if (is_array($cached) && self::containsNoIncompleteObjects($cached)) {
                return $cached;
            }
        } catch (\Throwable) {
            // fallback cleanly
        }

        $fresh = $resolver();

        try {
            Cache::put($key, $fresh, self::TTL_SECONDS);
        } catch (\Throwable) {
            // ignore cache write error
        }

        return $fresh;
    }

    private static function containsNoIncompleteObjects(array $data): bool
    {
        foreach ($data as $item) {
            if ($item instanceof \__PHP_Incomplete_Class || is_object($item)) {
                return false;
            }
            if (is_array($item) && ! self::containsNoIncompleteObjects($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private static function rememberHydrated(string $suffix, string $modelClass, callable $queryBuilder): Collection
    {
        $rows = self::rememberArray($suffix, function () use ($queryBuilder): array {
            /** @var Collection<int, Model> $models */
            $models = $queryBuilder();

            return $models->map(fn (Model $m) => $m->getAttributes())->values()->all();
        });

        return $modelClass::hydrate($rows);
    }

    /**
     * خريطة خفيفة لشجرة الوحدات (parent -> children) لتسريع حساب النطاق الهرمي.
     *
     * @return array<string, list<string>>
     */
    public static function orgChildrenMap(): array
    {
        return self::rememberArray('org_children_map', function (): array {
            $rows = OrganizationalUnit::select('organizational_unit_id', 'parent_unit_id')->get();
            $map = [];
            foreach ($rows as $unit) {
                if ($unit->parent_unit_id) {
                    $map[(string) $unit->parent_unit_id][] = (string) $unit->organizational_unit_id;
                }
            }

            return $map;
        });
    }

    public static function activeUnits(): Collection
    {
        $payload = self::rememberArray('active_units_arr', function (): array {
            $all = OrganizationalUnit::orderBy('unit_name_ar')->get();

            return $all->map(fn (OrganizationalUnit $u) => $u->getAttributes())->values()->all();
        });

        $allUnits = OrganizationalUnit::hydrate($payload);
        $byId = $allUnits->keyBy('organizational_unit_id');
        $unitTypes = self::unitTypes()->keyBy('unit_type_id');

        $active = $allUnits->filter(fn (OrganizationalUnit $u) => (bool) $u->is_active)->values();
        foreach ($active as $unit) {
            $unit->setRelation('parent', $unit->parent_unit_id ? $byId->get($unit->parent_unit_id) : null);
            $unit->setRelation('unitType', $unit->unit_type_id ? $unitTypes->get((int) $unit->unit_type_id) : null);
        }

        return new Collection($active->all());
    }

    public static function unitTypes(): Collection
    {
        return self::rememberHydrated('unit_types_arr', UnitType::class, fn () => UnitType::orderBy('type_name_ar')->get());
    }

    public static function activeUnitTypes(): Collection
    {
        return self::unitTypes();
    }

    public static function academicRanks(): Collection
    {
        return self::rememberHydrated('academic_ranks_arr', AcademicRank::class, fn () => AcademicRank::orderBy('rank_order')->get());
    }

    public static function employmentStatuses(): Collection
    {
        return self::rememberHydrated('employment_statuses_arr', EmploymentStatus::class, fn () => EmploymentStatus::orderBy('status_name_ar')->get());
    }

    public static function jobPositions(): Collection
    {
        return self::rememberHydrated('job_positions_arr', JobPosition::class, fn () => JobPosition::orderBy('position_name_ar')->get());
    }

    public static function documentTypes(): Collection
    {
        return self::rememberHydrated('document_types_arr', DocumentType::class, fn () => DocumentType::orderBy('type_name_ar')->get());
    }

    public static function decisionTypes(): Collection
    {
        return self::rememberHydrated('decision_types_arr', DecisionType::class, fn () => DecisionType::orderBy('type_name_ar')->get());
    }

    public static function jobTitles(): Collection
    {
        return self::rememberHydrated('job_titles_arr', JobTitle::class, fn () => JobTitle::orderBy('title_name_ar')->get());
    }

    public static function jobGrades(): Collection
    {
        return self::rememberHydrated('job_grades_arr', JobGrade::class, fn () => JobGrade::orderByRaw('LENGTH(grade_code), grade_code')->get());
    }

    public static function qualificationLevels(): Collection
    {
        return self::rememberHydrated(
            'qual_levels_arr',
            QualificationLevel::class,
            fn () => QualificationLevel::orderByRaw('level_order ASC NULLS LAST, qualification_level_id ASC')->get()
        );
    }

    public static function qualificationLevelsForStaff(?string $staffType, ?string $jobClassification = null): Collection
    {
        return self::qualificationLevels()
            ->filter(fn (QualificationLevel $ql) => $ql->isAllowedForStaff($staffType, $jobClassification))
            ->values();
    }

    public static function qualificationGrades(): Collection
    {
        return self::rememberHydrated('qual_grades_arr', QualificationGrade::class, fn () => QualificationGrade::orderBy('qualification_grade_id')->get());
    }

    public static function specializations(): Collection
    {
        return self::rememberHydrated('specializations_arr', Specialization::class, fn () => Specialization::orderBy('specialization_name_ar')->get());
    }

    public static function universities(): Collection
    {
        $rows = self::rememberArray('universities_arr', function (): array {
            return University::orderBy('university_name_ar')
                ->get()
                ->map(fn (University $u) => $u->getAttributes())
                ->values()
                ->all();
        });

        $universities = University::hydrate($rows);
        $countries = self::countries()->keyBy('country_id');
        foreach ($universities as $univ) {
            $univ->setRelation('country', $univ->country_id ? $countries->get($univ->country_id) : null);
        }

        return $universities;
    }

    public static function countries(): Collection
    {
        return self::rememberHydrated('countries_arr', Country::class, fn () => Country::orderBy('country_name_ar')->get());
    }

    public static function appointingAuthorities(): Collection
    {
        return self::rememberHydrated('appointing_authorities_arr', AppointingAuthority::class, fn () => AppointingAuthority::orderBy('name_ar')->get());
    }

    public static function governorates(): Collection
    {
        return self::rememberHydrated('governorates_arr', Governorate::class, fn () => Governorate::orderBy('name_ar')->get());
    }
}
