<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use App\Models\Concerns\UsesActiveOnlyScope;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QualificationLevel extends Model
{
    use InvalidatesReferenceCache, UsesActiveOnlyScope;

    public const TRACK_ACADEMIC = 'academic';

    public const TRACK_ADMINISTRATIVE = 'administrative';

    public const TRACK_BOTH = 'both';

    public const TRACK_LABELS = [
        self::TRACK_BOTH => 'مشترك (أكاديمي وإداري)',
        self::TRACK_ACADEMIC => 'أكاديمي فقط',
        self::TRACK_ADMINISTRATIVE => 'إداري فقط',
    ];

    protected $table = 'qualification_levels';

    protected $primaryKey = 'qualification_level_id';

    public $timestamps = false;

    protected $fillable = [
        'level_name_ar',
        'level_order',
        'prerequisite_level_id',
        'applicable_track',
        'is_active',
    ];

    protected $casts = [
        'level_order' => 'integer',
        'prerequisite_level_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function prerequisiteLevel(): BelongsTo
    {
        return $this->belongsTo(self::class, 'prerequisite_level_id', 'qualification_level_id');
    }

    public function dependentLevels(): HasMany
    {
        return $this->hasMany(self::class, 'prerequisite_level_id', 'qualification_level_id');
    }

    public function isOrdered(): bool
    {
        return $this->level_order !== null;
    }

    public function trackLabel(): string
    {
        return self::TRACK_LABELS[(string) ($this->applicable_track ?? self::TRACK_BOTH)] ?? self::TRACK_LABELS[self::TRACK_BOTH];
    }

    public function isAllowedForStaff(?string $staffType, ?string $jobClassification = null): bool
    {
        $track = (string) ($this->applicable_track ?? self::TRACK_BOTH);
        if ($staffType === 'academic') {
            return in_array($track, [self::TRACK_ACADEMIC, self::TRACK_BOTH], true);
        }
        if ($staffType === 'hourly' && StaffConstants::normalizeHourlyClassification($jobClassification) === 'academic') {
            return in_array($track, [self::TRACK_ACADEMIC, self::TRACK_BOTH], true);
        }

        // الإداري والمزدوج تظهر لهم كافة المستويات (المشتركة والإدارية والأكاديمية)
        return true;
    }

    public function scopeForStaffTrack(Builder $query, ?string $staffType, ?string $jobClassification = null): Builder
    {
        $isAcademicOnly = $staffType === 'academic'
            || ($staffType === 'hourly' && StaffConstants::normalizeHourlyClassification($jobClassification) === 'academic');

        if ($isAcademicOnly) {
            return $query->whereIn('applicable_track', [self::TRACK_ACADEMIC, self::TRACK_BOTH]);
        }

        return $query;
    }

    public function scopeOrderedAsc(Builder $query): Builder
    {
        return $query->orderByRaw('level_order ASC NULLS LAST, qualification_level_id ASC');
    }

    /**
     * @return list<int>
     */
    public function prerequisiteChainIds(): array
    {
        $chain = [];
        $visited = [(int) $this->qualification_level_id];
        $cursorId = $this->prerequisite_level_id ? (int) $this->prerequisite_level_id : null;

        while ($cursorId !== null && ! in_array($cursorId, $visited, true) && count($chain) < 50) {
            $visited[] = $cursorId;
            $chain[] = $cursorId;
            $next = self::where('qualification_level_id', $cursorId)->value('prerequisite_level_id');
            $cursorId = $next !== null ? (int) $next : null;
        }

        return $chain;
    }

    public function minimumGraduationAge(): int
    {
        $name = (string) $this->level_name_ar;
        if (str_contains($name, 'دكتوراه')) {
            return 24;
        }
        if (str_contains($name, 'ماجستير')) {
            return 22;
        }
        if (str_contains($name, 'بكالوريوس') || str_contains($name, 'ليسانس')) {
            return 20;
        }
        if (str_contains($name, 'دبلوم')) {
            return 18;
        }

        return 16;
    }
}
