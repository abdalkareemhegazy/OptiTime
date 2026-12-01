<?php

namespace App\Models;

use App\Enums\ScopeType;
use App\Enums\UserStatus;
use App\Services\Identity\PermissionResolver;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'role_id',
        'department_id',
        'full_name',
        'name_en',
        'email',
        'phone',
        'username',
        'user_type',
        'status',
        'locale',
        'theme',
        'avatar_url',
        'password_hash',
        'password_updated_at',
        'must_change_password',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password_hash',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    // `is_protected` is cast but never fillable: the founding account's
    // protection is decided by a seeder, not by whoever can reach the API.
    // The two-factor columns are encrypted at rest and written with forceFill
    // by the two-factor service only.
    protected $casts = [
        'password_updated_at' => 'datetime',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
        'is_protected' => 'boolean',
        'must_change_password' => 'boolean',
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'locked_until' => 'datetime',
        'failed_login_attempts' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            $user->keepStatusInStep();
        });

        // Every account holds an assignment for the role it opens in, so the
        // role screens, the permission checks and the scoped queries all read
        // the same rows.
        // Every password an account is given is remembered as well, whichever
        // screen set it (sign-up, a reset code, the accounts, instructors or
        // students screens, a seeder), so "not one of the last five" holds
        // everywhere.
        static::created(function (self $user): void {
            $user->ensurePrimaryAssignment(null);
            if (filled($user->password_hash)) {
                PasswordHistory::remember($user);
            }
        });

        static::updated(function (self $user): void {
            if ($user->wasChanged('role_id')) {
                $user->ensurePrimaryAssignment($user->getOriginal('role_id'));
            }
            if ($user->wasChanged('password_hash') && filled($user->password_hash)) {
                PasswordHistory::remember($user);
            }
        });
    }

    /** E-mail addresses are compared without regard to case. */
    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : strtolower(trim($value));
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function getNameAttribute(): string
    {
        return (string) ($this->full_name ?? '');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Every role this account holds, with the reach and period of each. */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    public function passwordHistories(): HasMany
    {
        return $this->hasMany(PasswordHistory::class);
    }

    public function loginAttempts(): HasMany
    {
        return $this->hasMany(LoginAttempt::class);
    }

    /** Sections this account teaches, when it belongs to an instructor. */
    public function sectionAssignments(): HasManyThrough
    {
        return $this->hasManyThrough(
            CourseSectionInstructor::class,
            Instructor::class,
            'user_id',
            'instructor_id',
            'id',
            'id',
        );
    }

    public function instructor(): HasOne
    {
        return $this->hasOne(Instructor::class);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class, 'user_id');
    }

    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class, 'user_id');
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class, 'user_id');
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(UserDeviceToken::class, 'user_id');
    }

    public function statusEnum(): UserStatus
    {
        return UserStatus::tryFrom((string) $this->status) ?? UserStatus::Active;
    }

    /** Signing in is refused until this passes. */
    public function isLockedOut(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /** Whether any role in force requires this account to use two-factor sign-in. */
    public function requiresTwoFactor(): bool
    {
        return PermissionResolver::for($this)->requiresTwoFactor();
    }

    public function canPermission(string $code): bool
    {
        return PermissionResolver::for($this)->allows($code);
    }

    public function hasRoleKey(string $key): bool
    {
        return PermissionResolver::for($this)->hasRole($key);
    }

    /** Forget permissions worked out earlier in this request, after a change. */
    public function forgetPermissions(): void
    {
        PermissionResolver::forget($this);
    }

    /**
     * `status` is the source of truth; `is_active` follows it so the checks
     * that read the old switch keep working. A caller that only sends the old
     * switch (the v1 user editor) still moves the status.
     */
    private function keepStatusInStep(): void
    {
        if ($this->isDirty('status') || ! $this->exists) {
            $status = UserStatus::tryFrom((string) ($this->status ?: UserStatus::Active->value)) ?? UserStatus::Active;
            if (! $this->exists && $this->isDirty('is_active') && ! $this->isDirty('status') && $this->is_active === false) {
                $status = UserStatus::Inactive;
            }
            $this->status = $status->value;
            $this->is_active = $status->allowsAccess();

            return;
        }

        if ($this->isDirty('is_active')) {
            if (! $this->is_active) {
                $this->status = UserStatus::Inactive->value;
            } elseif (! $this->statusEnum()->allowsAccess()) {
                $this->status = UserStatus::Active->value;
            }
        }
    }

    /**
     * Makes sure the role this account opens in is one it holds.
     *
     * When the primary role changes, the assignment that carried the old one is
     * moved to the new one, keeping its reach and period; otherwise a global
     * assignment is added.
     */
    private function ensurePrimaryAssignment(?string $previousRoleId): void
    {
        if (! $this->role_id) {
            return;
        }

        $assignments = $this->roleAssignments();
        if ($assignments->clone()->where('role_id', $this->role_id)->exists()) {
            $this->forgetPermissions();

            return;
        }

        $previous = $previousRoleId
            ? $assignments->clone()->where('role_id', $previousRoleId)->orderBy('created_at')->first()
            : null;

        if ($previous) {
            $previous->role_id = $this->role_id;
            $previous->save();
        } else {
            $this->roleAssignments()->create([
                'role_id' => $this->role_id,
                'scope_type' => ScopeType::Global->value,
            ]);
        }

        $this->forgetPermissions();
    }
}
