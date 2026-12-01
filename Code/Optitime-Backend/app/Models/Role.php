<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'code',
        'name_ar',
        'name_en',
        'sidebar_color',
        'description',
        'scope_level',
        'requires_two_factor',
        'is_system',
        'is_active',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'requires_two_factor' => 'boolean',
    ];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id')
            ->withPivot(['granted_at', 'granted_by']);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Every account that holds this role, over any reach. */
    public function assignments(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    /** How many accounts hold the role, as their primary role or one of several. */
    public function holdersCount(): int
    {
        return User::query()
            ->where('role_id', $this->id)
            ->orWhereHas('roleAssignments', fn ($q) => $q->where('role_id', $this->id))
            ->count();
    }

    public function hasPermissionCode(string $code): bool
    {
        return $this->permissions()->where('permissions.code', $code)->exists();
    }
}
