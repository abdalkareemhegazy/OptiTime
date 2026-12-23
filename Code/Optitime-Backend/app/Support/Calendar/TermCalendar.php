<?php

namespace App\Support\Calendar;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The small pieces of calendar arithmetic the years and semesters share.
 *
 * An academic year is written "2026/2027" and runs, unless it says otherwise,
 * from the first of September to the last day of August. A semester is a
 * fall, spring or summer term; its kind follows from the month it starts in
 * when nobody has said, and its names follow the university's habits: the
 * Arabic name counts the terms of the academic year ("الفصل الأول
 * 2026/2027"), the English one names the season and the calendar year
 * ("Fall 2026").
 */
final class TermCalendar
{
    public const TYPES = ['fall', 'spring', 'summer'];

    private const NAMES_AR = [
        'fall' => 'الفصل الأول',
        'spring' => 'الفصل الثاني',
        'summer' => 'الفصل الصيفي',
    ];

    private const NAMES_EN = [
        'fall' => 'Fall',
        'spring' => 'Spring',
        'summer' => 'Summer',
    ];

    /**
     * A year's code from however it was written: "2026-2027", "2026 / 2027"
     * and "2026/27" all become "2026/2027". Null when it names no two
     * consecutive years.
     */
    public static function normalizeYearCode(?string $text): ?string
    {
        $text = trim((string) $text);
        if (preg_match('/^(\d{4})\s*[\/\-–_ ]\s*(\d{2}|\d{4})$/u', $text, $m) !== 1) {
            return null;
        }
        $first = (int) $m[1];
        $second = strlen($m[2]) === 2 ? (int) (substr($m[1], 0, 2).$m[2]) : (int) $m[2];

        return $second === $first + 1 ? sprintf('%d/%d', $first, $second) : null;
    }

    /** The academic year a day falls in, by the September-to-August habit. */
    public static function yearCodeFor(DateTimeInterface|string $day): string
    {
        $day = CarbonImmutable::parse($day);
        $first = $day->month >= 9 ? $day->year : $day->year - 1;

        return sprintf('%d/%d', $first, $first + 1);
    }

    /**
     * The days a year runs by default.
     *
     * @return array{0: string, 1: string} starts_on, ends_on
     */
    public static function defaultYearRange(string $code): array
    {
        $first = (int) substr($code, 0, 4);

        return [sprintf('%d-09-01', $first), sprintf('%d-08-31', $first + 1)];
    }

    /** Fall from August to November, spring from December to April, summer otherwise. */
    public static function typeFor(DateTimeInterface|string $start): string
    {
        $month = CarbonImmutable::parse($start)->month;

        return match (true) {
            $month >= 8 && $month <= 11 => 'fall',
            $month === 12 || $month <= 4 => 'spring',
            default => 'summer',
        };
    }

    public static function nameAr(string $type, string $yearCode): string
    {
        return (self::NAMES_AR[$type] ?? self::NAMES_AR['fall']).' '.$yearCode;
    }

    public static function nameEn(string $type, DateTimeInterface|string $start): string
    {
        return (self::NAMES_EN[$type] ?? self::NAMES_EN['fall']).' '.CarbonImmutable::parse($start)->year;
    }

    /** "2026-FALL", after the plan's semester codes. */
    public static function suggestCode(string $type, DateTimeInterface|string $start): string
    {
        return CarbonImmutable::parse($start)->year.'-'.strtoupper($type);
    }

    /**
     * Teaching weeks between two days, both counted: a part week is a week.
     */
    public static function weeksBetween(DateTimeInterface|string|null $from, DateTimeInterface|string|null $to): ?int
    {
        if ($from === null || $to === null || $from === '' || $to === '') {
            return null;
        }
        $days = (int) CarbonImmutable::parse($from)->startOfDay()->diffInDays(CarbonImmutable::parse($to)->startOfDay(), false) + 1;

        return $days > 0 ? (int) ceil($days / 7) : null;
    }
}
