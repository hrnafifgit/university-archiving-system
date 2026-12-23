<?php

namespace App\Services;

use App\Models\SystemPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * خدمة قراءة وحفظ سياسات وضوابط الكادر الديناميكية من جدول system_policies.
 */
class SystemPolicyService
{
    public const VALID_MODES = ['block', 'warn', 'off'];

    public const DEFAULT_VALUES = [
        'rank_qual_compatibility_mode' => 'block',
        'rank_progression_strict_mode' => 'block',
        'qual_prerequisite_mode' => 'block',
        'min_age_academic' => '20',
        'min_age_administrative' => '18',
        'min_graduation_age' => '15',
    ];

    /**
     * @return Collection<string, SystemPolicy>
     */
    public static function all(): Collection
    {
        try {
            if (! Schema::hasTable('system_policies')) {
                return collect();
            }

            $version = ReferenceCacheService::version();
            $rows = Cache::remember("uas_system_policies_v{$version}", 3600, static function (): array {
                return SystemPolicy::query()
                    ->orderBy('policy_group')
                    ->orderBy('policy_key')
                    ->get()
                    ->map(fn (SystemPolicy $policy): array => $policy->getAttributes())
                    ->values()
                    ->all();
            });

            return SystemPolicy::hydrate($rows)->keyBy('policy_key');
        } catch (\Throwable) {
            return collect();
        }
    }

    public static function raw(string $key, ?string $fallback = null): string
    {
        $policy = self::all()->get($key);
        if ($policy !== null && $policy->policy_value !== null && $policy->policy_value !== '') {
            return (string) $policy->policy_value;
        }

        return $fallback ?? (self::DEFAULT_VALUES[$key] ?? '');
    }

    public static function mode(string $key, string $default = 'block'): string
    {
        $val = strtolower(trim(self::raw($key, $default)));

        return in_array($val, self::VALID_MODES, true) ? $val : $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $val = self::raw($key, (string) $default);

        return is_numeric($val) ? max(0, (int) $val) : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = strtolower(trim(self::raw($key, $default ? '1' : '0')));

        return in_array($val, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @return array<string, string|int>
     */
    public static function frontendConfig(): array
    {
        return [
            'rank_qual_compatibility_mode' => self::mode('rank_qual_compatibility_mode', 'block'),
            'rank_progression_strict_mode' => self::mode('rank_progression_strict_mode', 'block'),
            'qual_prerequisite_mode' => self::mode('qual_prerequisite_mode', 'block'),
            'min_age_academic' => self::int('min_age_academic', 20),
            'min_age_administrative' => self::int('min_age_administrative', 18),
            'min_graduation_age' => self::int('min_graduation_age', 15),
        ];
    }

    public static function clearCache(): void
    {
        ReferenceCacheService::clearCache(broadcast: true, entityType: 'system_policies');
    }
}
