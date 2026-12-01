<?php

namespace App\Services\Identity;

use App\Enums\ScopeType;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;

/**
 * The rules that keep an installation administrable.
 *
 * There must always be an active account holding the administrator role over
 * the whole institution; the founding account can never lose it. Now that a
 * role can be one of several an account holds, "is an administrator" means a
 * global administrator assignment in force, not the account's primary role.
 */
final class AdminGuard
{
    public const ADMIN_ROLE = 'admin';

    public static function adminRoleId(): ?string
    {
        return Role::query()->where('code', self::ADMIN_ROLE)->value('id');
    }

    public static function isAdministrator(User $user): bool
    {
        $roleId = self::adminRoleId();
        if (! $roleId) {
            return false;
        }

        return $user->roleAssignments()
            ->current()
            ->where('role_id', $roleId)
            ->where('scope_type', ScopeType::Global->value)
            ->exists()
            || ((string) $user->role_id === (string) $roleId && $user->roleAssignments()->doesntExist());
    }

    /** Whether no other active account would be left administering the system. */
    public static function isLastActiveAdmin(User $user): bool
    {
        if (! self::isAdministrator($user) || ! $user->statusEnum()->allowsAccess()) {
            return false;
        }

        $roleId = self::adminRoleId();

        return UserRole::query()
            ->current()
            ->where('role_id', $roleId)
            ->where('scope_type', ScopeType::Global->value)
            ->where('user_id', '!=', $user->id)
            ->whereHas('user', fn ($q) => $q->whereNotIn('status', [UserStatus::Inactive->value, UserStatus::Suspended->value]))
            ->doesntExist();
    }
}
