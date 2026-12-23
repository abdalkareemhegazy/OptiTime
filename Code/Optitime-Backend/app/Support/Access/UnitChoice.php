<?php

namespace App\Support\Access;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Services\Identity\PermissionResolver;

/**
 * The faculty or department a page about a unit shows (the published
 * timetable of a faculty or department, its teaching loads), as far as one
 * permission reaches: a dean their faculty and its departments, a head their
 * department, someone whose reach is everything any unit or the whole
 * institution.
 */
final class UnitChoice
{
    /**
     * The faculties, each with its departments, this person may look at
     * through `$code`. A department reached on its own brings its faculty
     * along as a heading, marked so a screen does not offer the whole faculty.
     *
     * @return list<array<string, mixed>>
     */
    public static function reachable(User $user, string $code): array
    {
        $reached = Reach::departmentIds($user, $code);
        $wholeFaculties = Reach::isGlobal($user, $code)
            ? null
            : PermissionResolver::for($user)->reachOf($code)['faculties'];

        $faculties = Faculty::query()
            ->with(['departments' => fn ($q) => $q->orderBy('code')])
            ->orderBy('code')
            ->get(['id', 'code', 'name_ar', 'name_en', 'color']);

        $out = [];
        foreach ($faculties as $faculty) {
            $departments = $faculty->departments
                ->filter(fn (Department $d) => $reached === null || in_array((string) $d->id, $reached, true))
                ->map(fn (Department $d) => ['id' => $d->id, 'code' => $d->code, 'name_ar' => $d->name_ar, 'name_en' => $d->name_en])
                ->values()
                ->all();
            if ($departments === []) {
                continue;
            }
            $out[] = [
                'id' => $faculty->id,
                'code' => $faculty->code,
                'name_ar' => $faculty->name_ar,
                'name_en' => $faculty->name_en,
                'color' => $faculty->color,
                // Whether the whole faculty may be looked at, or only some of it.
                'whole' => $wholeFaculties === null || in_array((string) $faculty->id, $wholeFaculties, true),
                'departments' => $departments,
            ];
        }

        return $out;
    }

    /**
     * The unit asked for (`faculty_id` or `department_id`), or the widest one
     * reached: the whole institution for someone who reaches everything, their
     * faculty for a dean, their department for a head.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $units
     * @return array{type: string, id: string|null}
     */
    public static function chosen(array $data, array $units, bool $global): array
    {
        if (! empty($data['department_id'])) {
            return ['type' => 'department', 'id' => (string) $data['department_id']];
        }
        if (! empty($data['faculty_id'])) {
            return ['type' => 'faculty', 'id' => (string) $data['faculty_id']];
        }
        if ($global) {
            return ['type' => 'all', 'id' => null];
        }
        foreach ($units as $faculty) {
            if ($faculty['whole']) {
                return ['type' => 'faculty', 'id' => (string) $faculty['id']];
            }
        }
        $first = $units[0]['departments'][0]['id'] ?? null;

        return $first ? ['type' => 'department', 'id' => (string) $first] : ['type' => 'none', 'id' => null];
    }

    /** Refuses a unit the permission does not reach (GEN_FORBIDDEN_SCOPE). */
    public static function assertCovers(User $user, string $code, array $unit): void
    {
        if ($unit['type'] === 'faculty') {
            Reach::assertCovers($user, $code, null, $unit['id']);
        } elseif ($unit['type'] === 'department') {
            Reach::assertCovers($user, $code, $unit['id']);
        }
    }

    /**
     * The departments a unit holds: null for the whole institution, none when
     * nothing is reached.
     *
     * @param  array{type: string, id: string|null}  $unit
     * @return list<string>|null
     */
    public static function departmentIds(array $unit): ?array
    {
        return match ($unit['type']) {
            'department' => [(string) $unit['id']],
            'faculty' => Department::query()->where('faculty_id', $unit['id'])->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'all' => null,
            default => [],
        };
    }
}
