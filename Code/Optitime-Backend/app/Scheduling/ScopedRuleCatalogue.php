<?php

namespace App\Scheduling;

/**
 * The scheduling rules that can be attached to one thing.
 *
 * The settings screen holds the rules everybody obeys. These are the ones that
 * belong to somebody: a teacher who gives at most four hours a day, a lab
 * closed on Thursday afternoons, a department that would rather teach in the
 * morning. They are all the same shape — a rule, a thing it is about, and the
 * numbers it needs — so the list lives here and the API, the solver and the
 * screen all read it. A rule nobody can see is a rule nobody can fix.
 */
final class ScopedRuleCatalogue
{
    /** The whole university; every other scope names one thing. */
    public const GLOBAL_SCOPE = 'global';

    /** @var list<string> */
    public const SCOPES = ['global', 'faculty', 'department', 'instructor', 'room', 'course'];

    /**
     * How long a gap may be for two lectures to still count as one stretch.
     *
     * A ten-minute breather between lectures is not a rest: somebody teaching
     * 08:00–10:00 and 10:10–12:10 has taught for four hours together, and a
     * rule about consecutive hours has to see that.
     */
    public const CONSECUTIVE_GAP_MINUTES = 15;

    /**
     * Every rule: which things it can be about, and what it needs to know.
     *
     * `fields` names the shape of `value`; `hard` says whether it makes sense
     * as a wall as well as a preference.
     *
     * @var array<string, array{scopes: list<string>, fields: list<string>, hard: bool}>
     */
    private const RULES = [
        // At most this many teaching hours in one day.
        'max_daily_hours' => [
            'scopes' => ['global', 'faculty', 'department', 'instructor', 'room', 'course'],
            'fields' => ['hours'],
            'hard' => true,
        ],
        // At most this many hours without a real break.
        'max_consecutive_hours' => [
            'scopes' => ['global', 'faculty', 'department', 'instructor', 'room'],
            'fields' => ['hours'],
            'hard' => true,
        ],
        // Spread over at most this many days of the week.
        'max_weekly_days' => [
            'scopes' => ['global', 'faculty', 'department', 'instructor', 'course'],
            'fields' => ['days_count'],
            'hard' => true,
        ],
        // Nothing here: a closed afternoon, a standing meeting, maintenance.
        'no_classes_window' => [
            'scopes' => ['global', 'faculty', 'department', 'instructor', 'room', 'course'],
            'fields' => ['day', 'start', 'end'],
            'hard' => true,
        ],
        // These days, please — a wall when it has to be, a wish otherwise.
        'preferred_days' => [
            'scopes' => ['global', 'faculty', 'department', 'instructor', 'course'],
            'fields' => ['days'],
            'hard' => true,
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::RULES);
    }

    public static function isKnown(string $key): bool
    {
        return isset(self::RULES[$key]);
    }

    /** Whether this rule may be attached to this kind of thing. */
    public static function allowsScope(string $key, string $scopeType): bool
    {
        return in_array($scopeType, self::RULES[$key]['scopes'] ?? [], true);
    }

    /** @return list<string> */
    public static function scopesFor(string $key): array
    {
        return self::RULES[$key]['scopes'] ?? [];
    }

    /**
     * The whole catalogue as the screens read it.
     *
     * @return array<string, array{scopes: list<string>, fields: list<string>, hard: bool}>
     */
    public static function all(): array
    {
        return self::RULES;
    }

    /**
     * What a rule's settings mean, once read the way the solver will read them.
     *
     * Returns null when they say nothing the solver could act on, which is how
     * a half-filled rule is refused rather than saved as a rule that quietly
     * does nothing.
     *
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>|null
     */
    public static function normalize(string $key, array $value): ?array
    {
        return match ($key) {
            'max_daily_hours', 'max_consecutive_hours' => self::hours($value),
            'max_weekly_days' => self::daysCount($value),
            'no_classes_window' => self::window($value),
            'preferred_days' => self::days($value),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $value */
    private static function hours(array $value): ?array
    {
        $hours = (float) ($value['hours'] ?? 0);
        if ($hours <= 0 || $hours > 24) {
            return null;
        }

        // Kept in minutes: a rule of "three and a half hours" is ordinary.
        return ['hours' => round($hours, 2), 'minutes' => (int) round($hours * 60)];
    }

    /** @param  array<string, mixed>  $value */
    private static function daysCount(array $value): ?array
    {
        $days = (int) ($value['days_count'] ?? 0);

        return $days >= 1 && $days <= 7 ? ['days_count' => $days] : null;
    }

    /** @param  array<string, mixed>  $value */
    private static function window(array $value): ?array
    {
        $from = trim((string) ($value['start'] ?? ''));
        $to = trim((string) ($value['end'] ?? ''));
        if (! preg_match('/^\d{1,2}:\d{2}$/', $from) || ! preg_match('/^\d{1,2}:\d{2}$/', $to)) {
            return null;
        }
        $start = TimeUtil::toMinutes($from);
        $end = TimeUtil::toMinutes($to);
        if ($end <= $start || $end > 24 * 60) {
            return null;
        }
        $day = self::day($value['day'] ?? '');

        return [
            // An empty day means every day of the week.
            'day' => $day,
            'start' => TimeUtil::toHhmm($start),
            'end' => TimeUtil::toHhmm($end),
        ];
    }

    /** @param  array<string, mixed>  $value */
    private static function days(array $value): ?array
    {
        $given = is_array($value['days'] ?? null) ? $value['days'] : [];
        $days = [];
        foreach ($given as $one) {
            $day = self::day($one);
            if ($day !== '' && ! in_array($day, $days, true)) {
                $days[] = $day;
            }
        }

        return $days === [] ? null : ['days' => $days];
    }

    /** The days of the week as the rest of the scheduler spells them. */
    private const DAYS = [
        'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday',
    ];

    /** A day as the scheduler spells it, or '' when it is not a day at all. */
    private static function day(mixed $value): string
    {
        $day = DayMapping::toLong((string) $value);

        return in_array($day, self::DAYS, true) ? $day : '';
    }
}
