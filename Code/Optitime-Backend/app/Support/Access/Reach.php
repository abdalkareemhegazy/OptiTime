<?php

namespace App\Support\Access;

use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\User;
use App\Services\Identity\PermissionResolver;

/**
 * How far one of a person's permissions reaches, in the terms the lists and
 * the checks need: the departments it covers, or everything.
 *
 * A permission held through a global assignment reaches everything. One held
 * through a faculty assignment (a dean) reaches every department of that
 * faculty; one held through a department assignment (a head) reaches that
 * department. The route has already checked that the permission is held at
 * all; this decides which rows it covers.
 */
final class Reach
{
    /**
     * The departments a permission covers, or null when it covers everything.
     *
     * @return list<string>|null
     */
    public static function departmentIds(User $user, string $code): ?array
    {
        $reach = PermissionResolver::for($user)->reachOf($code);
        if ($reach['global']) {
            return null;
        }

        $ids = $reach['departments'];
        if ($reach['faculties'] !== []) {
            $ids = array_merge($ids, Department::query()
                ->whereIn('faculty_id', $reach['faculties'])
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all());
        }

        return array_values(array_unique(array_map('strval', $ids)));
    }

    /**
     * The faculties a permission lets someone see, or null for all of them:
     * the faculties it covers, and the faculty of each department it covers
     * (a head sees their department inside its faculty).
     *
     * @return list<string>|null
     */
    public static function facultyIds(User $user, string $code): ?array
    {
        $reach = PermissionResolver::for($user)->reachOf($code);
        if ($reach['global']) {
            return null;
        }

        $ids = $reach['faculties'];
        if ($reach['departments'] !== []) {
            $ids = array_merge($ids, Department::query()
                ->whereIn('id', $reach['departments'])
                ->pluck('faculty_id')
                ->map(fn ($id) => (string) $id)
                ->all());
        }

        return array_values(array_unique(array_map('strval', $ids)));
    }

    public static function isGlobal(User $user, string $code): bool
    {
        return PermissionResolver::for($user)->reachOf($code)['global'];
    }

    /**
     * Whether a permission covers a row that belongs to this department
     * and/or faculty. A department of a faculty the permission covers is
     * covered; a faculty is covered only by a faculty-wide or global grant.
     */
    public static function covers(User $user, string $code, ?string $departmentId, ?string $facultyId = null): bool
    {
        $resolver = PermissionResolver::for($user);
        if (! $resolver->allows($code)) {
            return false;
        }
        if ($departmentId !== null && $facultyId === null) {
            $facultyId = Department::query()->whereKey($departmentId)->value('faculty_id');
            $facultyId = $facultyId !== null ? (string) $facultyId : null;
        }

        return $resolver->reaches($code, $facultyId, $departmentId);
    }

    /** Refuses with GEN_FORBIDDEN_SCOPE when the row lies outside the reach. */
    public static function assertCovers(User $user, string $code, ?string $departmentId, ?string $facultyId = null): void
    {
        if (! self::covers($user, $code, $departmentId, $facultyId)) {
            throw BusinessRuleException::of('GEN_FORBIDDEN_SCOPE', 403, details: ['permission' => $code]);
        }
    }

    /** Refuses unless the permission reaches everything (creating a faculty, say). */
    public static function assertGlobal(User $user, string $code): void
    {
        if (! self::isGlobal($user, $code)) {
            throw BusinessRuleException::of('GEN_FORBIDDEN_SCOPE', 403, details: ['permission' => $code]);
        }
    }
}
