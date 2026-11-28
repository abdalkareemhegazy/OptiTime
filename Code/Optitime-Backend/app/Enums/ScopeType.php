<?php

namespace App\Enums;

/**
 * How far one role assignment reaches.
 *
 * A role declares the narrowest scope it is meant for (`scope_level`); an
 * assignment may be that narrow or wider, never narrower: a dean can be given
 * one faculty or every faculty, but not a single department.
 */
enum ScopeType: string
{
    case Global = 'global';
    case Faculty = 'faculty';
    case Department = 'department';
    /** The role only ever acts on its holder's own records (instructor, student). */
    case Self = 'self';

    /**
     * The scopes an assignment of a role at this level may use.
     *
     * @return array<int, self>
     */
    public function assignable(): array
    {
        return match ($this) {
            self::Global, self::Self => [self::Global],
            self::Faculty => [self::Global, self::Faculty],
            self::Department => [self::Global, self::Faculty, self::Department],
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }
}
