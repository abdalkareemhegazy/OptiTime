<?php

namespace App\Support\Identity;

use App\Models\User;

/**
 * Everyone who holds a permission, through whatever role: the people a notice
 * about work goes to (the handlers of maintenance reports, the reviewers of
 * resource requests), rather than a role named in the code — an
 * administrator who hands the work to another role on the roles screen moves
 * the notices with it.
 */
final class PermissionHolders
{
    /** @return list<string> user ids */
    public static function ids(string $code, ?string $except = null): array
    {
        return User::query()
            ->where(fn ($q) => $q
                ->whereHas('role.permissions', fn ($p) => $p->where('code', $code))
                ->orWhereHas('roleAssignments.role.permissions', fn ($p) => $p->where('code', $code)))
            ->get()
            ->filter(fn (User $user) => $user->canPermission($code) && (string) $user->id !== $except)
            ->map(fn (User $user) => (string) $user->id)
            ->values()
            ->all();
    }
}
