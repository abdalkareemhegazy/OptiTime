<?php

namespace App\Scheduling;

final class DayMapping
{
    /**
     * The week in calendar order. Saturday leads because across the region it
     * is the first day of the week, and Friday — the weekend everywhere here —
     * closes it; a week that does not teach on Saturday simply starts on
     * Sunday.
     */
    public const WEEK = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    /** Where a day falls in the week, short or long name alike. */
    public static function position(string $day): int
    {
        $index = array_search(self::toShort($day), self::WEEK, true);

        return $index === false ? count(self::WEEK) : $index;
    }

    private const SHORT_TO_LONG = [
        'sun' => 'sunday',
        'mon' => 'monday',
        'tue' => 'tuesday',
        'wed' => 'wednesday',
        'thu' => 'thursday',
        'fri' => 'friday',
        'sat' => 'saturday',
    ];

    private const LONG_TO_SHORT = [
        'sunday' => 'sun',
        'monday' => 'mon',
        'tuesday' => 'tue',
        'wednesday' => 'wed',
        'thursday' => 'thu',
        'friday' => 'fri',
        'saturday' => 'sat',
    ];

    public static function toLong(string $day): string
    {
        $d = strtolower(trim($day));

        return self::SHORT_TO_LONG[$d] ?? $d;
    }

    public static function toShort(string $day): string
    {
        $d = strtolower(trim($day));

        return self::LONG_TO_SHORT[$d] ?? $d;
    }
}
