<?php

namespace App\Services\Organization;

use App\Models\AdministrativeUnit;
use App\Models\Building;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\Access\Reach;
use App\Support\Organization\LeaderDuties;
use App\Support\Organization\UnitLeaders;
use Illuminate\Support\Facades\DB;

/**
 * The organisational structure's page in one answer (`GET /organization/register`):
 * the faculties with their departments as far as the person sees them, each
 * with who leads it and what it holds; the administrative units, each with its
 * manager; the buildings they can be housed in; and what a dean and a head may
 * do. A side the person may not read comes empty.
 */
final class OrganizationRegister
{
    /** What a department holds: its people are what keeps it from being deleted, with its courses. */
    private const COUNTED = ['programs', 'courses', 'students', 'teachers', 'members'];

    /** @return array<string, mixed> */
    public function for(User $viewer): array
    {
        $academic = $viewer->canPermission('faculties.view') || $viewer->canPermission('departments.view');
        $offices = $viewer->canPermission('administrative_units.view');

        return [
            'faculties' => $academic ? $this->faculties($viewer) : [],
            'units' => $offices ? $this->units() : [],
            'buildings' => $academic || $offices ? $this->buildings() : [],
            'duties' => $academic ? LeaderDuties::both() : (object) [],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function faculties(User $viewer): array
    {
        $facultyIds = Reach::facultyIds($viewer, 'faculties.view');
        $departmentIds = Reach::departmentIds($viewer, 'departments.view');
        // A department in reach shows the faculty it is in.
        $shownFaculties = $facultyIds === null ? null : array_values(array_unique([
            ...$facultyIds,
            ...Department::query()->whereIn('id', $departmentIds ?? [])->pluck('faculty_id')->map(fn ($id) => (string) $id),
        ]));

        $faculties = Faculty::query()->with('building:id,code,name_ar,name_en')
            ->when($shownFaculties !== null, fn ($query) => $query->whereIn('id', $shownFaculties))
            ->orderBy('code')->get();
        $departments = Department::query()->whereIn('faculty_id', $faculties->modelKeys())->orderBy('code')->get();
        $counts = $this->counts($departments->modelKeys());
        $deans = $faculties->isEmpty() ? [] : UnitLeaders::of($faculties);
        $heads = $departments->isEmpty() ? [] : UnitLeaders::of($departments);

        return $faculties->map(function (Faculty $faculty) use ($departments, $departmentIds, $counts, $deans, $heads) {
            $own = $departments->where('faculty_id', $faculty->id);
            $sum = fn (string $key) => $own->sum(fn (Department $d) => $counts[$d->id][$key]);

            return [
                ...$faculty->only(['id', 'code', 'name_ar', 'name_en', 'color', 'icon_url', 'studying_level', 'graduation_hours', 'building_id']),
                'is_active' => (bool) $faculty->is_active,
                'building' => $faculty->building?->only(['id', 'code', 'name_ar', 'name_en']),
                'dean' => $deans[$faculty->id] ?? null,
                // The whole faculty, whichever of its departments are shown.
                'counts' => ['departments' => $own->count(), ...array_combine(self::COUNTED, array_map($sum, self::COUNTED))],
                'departments' => $own
                    ->filter(fn (Department $d) => $departmentIds === null || in_array((string) $d->id, $departmentIds, true))
                    ->map(fn (Department $d) => [
                        ...$d->only(['id', 'faculty_id', 'code', 'name_ar', 'name_en', 'icon_url']),
                        'is_active' => (bool) $d->is_active,
                        'head' => $heads[$d->id] ?? null,
                        'counts' => $counts[$d->id],
                    ])
                    ->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, int>>
     */
    private function counts(array $ids): array
    {
        $per = fn (string $table, string $column = 'department_id') => DB::table($table)->whereIn($column, $ids)
            ->groupBy($column)->selectRaw("{$column} as id, count(*) as n")->pluck('n', 'id');
        $programs = $per('programs');
        $courses = $per('courses');
        $members = $per('users');
        $students = DB::table('users')->whereIn('department_id', $ids)->where('user_type', 'student')
            ->groupBy('department_id')->selectRaw('department_id as id, count(*) as n')->pluck('n', 'id');
        $teachers = DB::table('instructors')->join('users', 'users.id', '=', 'instructors.user_id')
            ->whereIn('users.department_id', $ids)->groupBy('users.department_id')
            ->selectRaw('users.department_id as id, count(*) as n')->pluck('n', 'id');

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => [
            'programs' => (int) ($programs[$id] ?? 0),
            'courses' => (int) ($courses[$id] ?? 0),
            'students' => (int) ($students[$id] ?? 0),
            'teachers' => (int) ($teachers[$id] ?? 0),
            'members' => (int) ($members[$id] ?? 0),
        ]])->all();
    }

    /** @return list<array<string, mixed>> */
    private function units(): array
    {
        return AdministrativeUnit::query()
            ->with(['manager:id,full_name,name_en,email,avatar_url,status,user_type,administrative_unit_id', 'building:id,code,name_ar,name_en'])
            ->withCount(['children', 'members'])
            ->orderBy('code')->get()
            ->map(fn (AdministrativeUnit $unit) => [
                ...$unit->only(['id', 'parent_id', 'code', 'name_ar', 'name_en', 'email', 'phone', 'building_id']),
                'is_active' => (bool) $unit->is_active,
                'building' => $unit->building?->only(['id', 'code', 'name_ar', 'name_en']),
                'manager' => $this->manager($unit),
                'counts' => ['children' => (int) $unit->children_count, 'members' => (int) $unit->members_count],
            ])
            ->values()->all();
    }

    /** @return array<string, mixed>|null */
    private function manager(AdministrativeUnit $unit): ?array
    {
        $person = $unit->manager;

        return $person ? [
            'id' => $person->id,
            'name' => $person->full_name,
            'name_en' => $person->name_en,
            'email' => $person->email,
            'avatar_url' => $person->avatar_url,
            // An account that can no longer sign in manages nothing.
            'in_force' => $person->statusEnum()->allowsAccess(),
            'in_unit' => (string) $person->administrative_unit_id === (string) $unit->id,
        ] : null;
    }

    /** @return list<array<string, mixed>> */
    private function buildings(): array
    {
        return Building::query()->with('campus:id,code,name_ar,name_en')->orderBy('code')
            ->get(['id', 'campus_id', 'code', 'name_ar', 'name_en', 'is_active'])
            ->map(fn (Building $building) => [
                ...$building->only(['id', 'code', 'name_ar', 'name_en']),
                'is_active' => (bool) $building->is_active,
                'campus' => $building->campus?->only(['id', 'code', 'name_ar', 'name_en']),
            ])
            ->values()->all();
    }
}
