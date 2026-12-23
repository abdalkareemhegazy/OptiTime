<?php

namespace App\Support\Organization;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The colleges and their departments, as a register's page is filed. */
final class Colleges
{
    /**
     * The colleges with a department in reach, each with those departments.
     *
     * @param  list<string>|null  $reach  department ids, or null for every one
     * @param  list<string>  $also  more of a college's columns
     * @return Collection<int, array<string, mixed>>
     */
    public static function within(?array $reach, array $also = []): Collection
    {
        $departments = DB::table('departments')->when($reach !== null, fn (Builder $query) => $query->whereIn('id', $reach))
            ->orderBy('code')->get(['id', 'faculty_id', 'code', 'name_ar', 'name_en', 'is_active'])
            ->map(fn (object $department) => ['is_active' => (bool) $department->is_active] + (array) $department)
            ->groupBy('faculty_id');

        return DB::table('faculties')->whereIn('id', $departments->keys())->orderBy('code')
            ->get(['id', 'code', 'name_ar', 'name_en', 'color', 'is_active', 'studying_level', ...$also])
            ->map(fn (object $faculty) => ['is_active' => (bool) $faculty->is_active] + (array) $faculty + [
                'departments' => $departments[$faculty->id]->all(),
            ]);
    }
}
