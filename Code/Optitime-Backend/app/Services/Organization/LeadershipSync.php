<?php

namespace App\Services\Organization;

use App\Actions\Organization\AssignLeaderAction;
use App\Enums\ScopeType;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;

/**
 * Keeps "who leads" and "who holds the leading role" saying the same thing
 * when roles are changed from the account side (the roles an account holds).
 *
 * Taking someone's `dean` role over a faculty away there means the faculty
 * no longer names them; giving someone that role over a faculty that has no
 * dean names them. A faculty that already has a dean keeps them: a second
 * person given the role over it holds its permissions without replacing them.
 */
final class LeadershipSync
{
    public static function afterRolesChanged(User $user): void
    {
        self::sync($user, AssignLeaderAction::DEAN, ScopeType::Faculty, Faculty::class, 'dean_user_id');
        self::sync($user, AssignLeaderAction::HEAD, ScopeType::Department, Department::class, 'head_user_id');
    }

    /** @param class-string<Faculty|Department> $model */
    private static function sync(User $user, string $roleCode, ScopeType $scope, string $model, string $column): void
    {
        $roleId = Role::query()->where('code', $roleCode)->value('id');
        if (! $roleId) {
            return;
        }

        $held = UserRole::query()
            ->where('user_id', $user->id)
            ->where('role_id', $roleId)
            ->where('scope_type', $scope->value)
            ->pluck('scope_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        // Named, but no longer holding the role over it.
        $model::query()
            ->where($column, $user->id)
            ->when($held !== [], fn ($q) => $q->whereNotIn('id', $held))
            ->update([$column => null]);

        // Holding the role over one with nobody named.
        if ($held !== []) {
            $model::query()->whereIn('id', $held)->whereNull($column)->update([$column => $user->id]);
        }
    }
}
