<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * The columns of a table that the database works out for itself.
 *
 * The plan's partial unique indexes ("one current year") are held here by a
 * generated column that is NULL except on the row that counts, under a unique
 * index (roadmap §2). Such a column is read like any other, but nothing may
 * write to it: an INSERT that names it fails. Backups read whole rows and
 * restores write them back, so both leave these columns out.
 */
final class GeneratedColumns
{
    /** @return list<string> */
    public static function of(string $table): array
    {
        $connection = DB::connection();

        return match ($connection->getDriverName()) {
            'mysql', 'mariadb' => array_values(array_map(
                fn ($column) => (string) $column->name,
                $connection->select(
                    "SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                       AND (EXTRA LIKE '%GENERATED%' OR EXTRA LIKE '%VIRTUAL%' OR EXTRA LIKE '%PERSISTENT%' OR EXTRA LIKE '%STORED%')",
                    [$table],
                ),
            )),
            // table_xinfo marks a generated column hidden = 2 (virtual) or 3 (stored).
            'sqlite' => array_values(array_map(
                fn ($column) => (string) $column->name,
                array_filter(
                    $connection->select('PRAGMA table_xinfo('.$connection->getPdo()->quote($table).')'),
                    fn ($column) => in_array((int) $column->hidden, [2, 3], true),
                ),
            )),
            default => [],
        };
    }

    /**
     * A row with the generated columns taken out.
     *
     * @param  array<string, mixed>  $row
     * @param  list<string>  $generated  from of()
     * @return array<string, mixed>
     */
    public static function strip(array $row, array $generated): array
    {
        return $generated === [] ? $row : array_diff_key($row, array_flip($generated));
    }
}
