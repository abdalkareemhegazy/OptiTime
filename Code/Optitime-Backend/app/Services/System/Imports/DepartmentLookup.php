<?php

namespace App\Services\System\Imports;

use App\Models\Department;
use App\Models\Faculty;

/**
 * Finds a department or faculty by what a spreadsheet is likely to hold: its
 * code, its Arabic name or its English name, compared loosely.
 */
final class DepartmentLookup
{
    /** @return array<string, string> normalized code or name => department id */
    public static function map(): array
    {
        return self::build(Department::query()->get(['id', 'code', 'name_ar', 'name_en']));
    }

    /** @return array<string, string> normalized code or name => faculty id */
    public static function faculties(): array
    {
        return self::build(Faculty::query()->get(['id', 'code', 'name_ar', 'name_en']));
    }

    /** @return array<string, string> */
    private static function build(iterable $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            foreach ([$row->code, $row->name_ar, $row->name_en] as $key) {
                $key = Importer::normalize((string) $key);
                // A name shared by two records is ambiguous: neither wins.
                if ($key === '') {
                    continue;
                }
                $map[$key] = isset($map[$key]) && $map[$key] !== $row->id ? '' : $row->id;
            }
        }

        return array_filter($map);
    }
}
