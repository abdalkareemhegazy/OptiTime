<?php

namespace App\Support\Database;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What ids stand for: the few columns a screen names things by, read once for all of them. */
final class Names
{
    /**
     * @param  iterable<string|null>  $ids
     * @param  list<string>  $columns
     * @return array<string, object> by id
     */
    public static function of(string $table, iterable $ids, array $columns = ['code', 'name_ar', 'name_en']): array
    {
        $ids = self::each($ids);

        return $ids === [] ? [] : DB::table($table)->whereIn('id', $ids)->get(['id', ...$columns])->keyBy('id')->all();
    }

    /**
     * Teachers, by their own id (not their account's).
     *
     * @param  iterable<string|null>  $ids
     * @return array<string, object{id: string, name: string, name_en: ?string}>
     */
    public static function ofTeachers(iterable $ids): array
    {
        $ids = self::each($ids);

        return $ids === [] ? [] : DB::table('instructors as teacher')->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->whereIn('teacher.id', $ids)->get(['teacher.id', 'person.full_name as name', 'person.name_en'])->keyBy('id')->all();
    }

    /**
     * @param  iterable<string|null>  $ids
     * @return list<string>
     */
    private static function each(iterable $ids): array
    {
        return Collection::make($ids)->filter()->unique()->values()->all();
    }
}
