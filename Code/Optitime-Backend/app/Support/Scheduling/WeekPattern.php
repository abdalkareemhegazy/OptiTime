<?php

namespace App\Support\Scheduling;

use App\Models\Semester;
use Carbon\CarbonImmutable;

/**
 * Which weeks of its term a lecture is held in (Phase 6, step 6): every week,
 * or every other week — the odd weeks or the even ones, counted from the week
 * classes start, a week running Saturday to Friday. A holiday does not shift
 * the count: the weeks alternate as the calendar does.
 *
 * Two lectures can only clash in a week both are held, so an odd-week lab and
 * an even-week lab may share a room, a teacher or a section at the same hour.
 */
final class WeekPattern
{
    public const EVERY = 'every';

    public const ODD = 'odd';

    public const EVEN = 'even';

    public const ALL = [self::EVERY, self::ODD, self::EVEN];

    /** A known pattern, every week for anything else (a lecture saved before patterns existed). */
    public static function normalize(mixed $value): string
    {
        $value = strtolower(trim((string) $value));

        return in_array($value, self::ALL, true) ? $value : self::EVERY;
    }

    /** Whether two lectures are ever held in the same week. */
    public static function overlaps(string $a, string $b): bool
    {
        return $a === self::EVERY || $b === self::EVERY || $a === $b;
    }

    /** Whether a lecture is held in its term's n-th week, the week classes start being the first. */
    public static function holdsIn(string $pattern, int $week): bool
    {
        return match ($pattern) {
            self::ODD => $week % 2 === 1,
            self::EVEN => $week % 2 === 0,
            default => true,
        };
    }

    /** The week of its term a date falls in: 1 for the week classes start in, 0 for the one before. */
    public static function weekOf(Semester $term, string $date): int
    {
        $opens = $term->classes_start_date ?? $term->start_date;
        if ($opens === null) {
            return 1;
        }
        $first = self::weekStart(CarbonImmutable::parse($opens));
        $day = self::weekStart(CarbonImmutable::parse($date));

        // Both are Saturdays, so the days between them are whole weeks.
        return intdiv((int) round($first->diffInDays($day, false)), 7) + 1;
    }

    /** Whether a lecture of this pattern is held on a date of its term. */
    public static function heldOn(mixed $pattern, Semester $term, string $date): bool
    {
        $pattern = self::normalize($pattern);

        return $pattern === self::EVERY || self::holdsIn($pattern, self::weekOf($term, $date));
    }

    /** How much of a week a lecture counts for, on average: half when it is held every other week. */
    public static function weeklyShare(mixed $pattern): float
    {
        return self::normalize($pattern) === self::EVERY ? 1.0 : 0.5;
    }

    /**
     * The weeks a week's figures are counted for, to compare with a weekly
     * limit: an odd and an even week when any lecture alternates, else one.
     *
     * @param  iterable<string>  $patterns
     * @return list<string> the parities to count, each with the every-week lectures
     */
    public static function paritiesOf(iterable $patterns): array
    {
        foreach ($patterns as $pattern) {
            if ($pattern !== self::EVERY) {
                return [self::ODD, self::EVEN];
            }
        }

        return [self::EVERY];
    }

    /** Whether a lecture of this pattern is held in a week of this parity. */
    public static function inParity(string $pattern, string $parity): bool
    {
        return $pattern === self::EVERY || $parity === self::EVERY || $pattern === $parity;
    }

    /** The Saturday a week starts on. */
    public static function weekStart(CarbonImmutable $day): CarbonImmutable
    {
        return $day->startOfDay()->subDays(($day->dayOfWeek + 1) % 7);
    }
}
