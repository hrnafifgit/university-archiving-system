<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
        'allowed_staff_types',
        'description',
    ];

    protected $casts = [
        'allowed_staff_types' => 'array',
    ];

    public function effectiveScopeLevel(): string
    {
        if (! empty($this->default_scope_level)) {
            return $this->default_scope_level;
        }

        return \App\Support\StaffConstants::ROLE_PROFILES[$this->role_code]['scope_level'] ?? 'university';
    }

    public function effectiveStaffTypes(): array
    {
        $types = $this->allowed_staff_types;
        if (is_array($types) && ! empty($types)) {
            return \App\Support\StaffConstants::normalizeStaffTypes($types);
        }

        $profile = \App\Support\StaffConstants::ROLE_PROFILES[$this->role_code] ?? null;
        if ($profile) {
            return $profile['allowed_staff_types'] ?? \App\Support\StaffConstants::normalizeStaffTypes(null, $profile['data_domain'] ?? 'all');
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
}
