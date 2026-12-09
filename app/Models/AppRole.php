<?php

namespace App\Models;

use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AppRole extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'app_roles';

    protected $primaryKey = 'role_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'role_code',
        'role_name',
        'default_scope_level',
        'default_scope_unit_id',
        'allowed_staff_types',
        'description',
    ];

    protected $casts = [
        'allowed_staff_types' => 'array',
    ];

    public function defaultScopeUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'default_scope_unit_id', 'organizational_unit_id');
    }

    public function effectiveScopeLevel(): string
    {
        if ($this->default_scope_level === 'self') {
            return 'self';
        }

        if (! empty($this->default_scope_unit_id)) {
            $unit = OrganizationalUnit::find($this->default_scope_unit_id);
            if ($unit) {
                return $unit->effectiveScopeLevel();
            }
        }

        if (! empty($this->default_scope_level)) {
            return $this->default_scope_level === 'system' ? 'university' : $this->default_scope_level;
        }

        $fallback = StaffConstants::ROLE_PROFILES[$this->role_code]['scope_level'] ?? 'university';

        return $fallback === 'system' ? 'university' : $fallback;
    }

    public function effectiveScopeUnitId(): ?string
    {
        if ($this->effectiveScopeLevel() === 'self') {
            return null;
        }

        if (! empty($this->default_scope_unit_id)) {
            return (string) $this->default_scope_unit_id;
        }

        if ($this->effectiveScopeLevel() === 'university') {
            return OrganizationalUnit::rootUnitId();
        }

        return null;
    }

    public function effectiveStaffTypes(): array
    {
        $types = $this->allowed_staff_types;
        if (is_array($types) && ! empty($types)) {
            return StaffConstants::normalizeStaffTypes($types);
        }

        $profile = StaffConstants::ROLE_PROFILES[$this->role_code] ?? null;
        if ($profile) {
            return $profile['allowed_staff_types'] ?? StaffConstants::normalizeStaffTypes(null, $profile['data_domain'] ?? 'all');
        }

        return ['all'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(AppUser::class, 'user_roles', 'role_id', 'user_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(AppPermission::class, 'role_permissions', 'role_id', 'permission_id');
    }

    protected static function booted(): void
    {
        $invalidateRoleUsers = static function (self $role): void {
            foreach ($role->users()->pluck('app_users.user_id') as $uid) {
                AppUser::forgetAuthCache((string) $uid);
            }
        };

        static::saved($invalidateRoleUsers);
        static::deleting($invalidateRoleUsers);
    }
}
