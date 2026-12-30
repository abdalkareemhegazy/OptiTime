<?php

namespace App\Scheduling;

/**
 * Every rule the generator actually reads, in one place.
 *
 * The screens, the validator and the solver each used to carry their own idea
 * of which rules exist: the constraints page offered five hard rules and five
 * room rules, the solver honoured ten hard rules and ignored the room ones
 * entirely, and any string at all could be saved as a rule key. A rule nobody
 * can see is a rule nobody can fix, so the list lives here and everything else
 * reads it.
 */
final class ConstraintCatalogue
{
    /**
     * Hard rules, with what the solver does when the setting is missing.
     *
     * The safety rules default to enforced: a settings row that has never heard
     * of "no room overlap" must not quietly allow two lectures in one room.
     * The last two are different in kind — they say whether a limit that always
     * exists is a wall or a preference — so an absent row means "not a wall".
     */
    private const HARD = [
        'working_hours' => true,
        'no_instructor_overlap' => true,
        'no_room_overlap' => true,
        'no_section_overlap' => true,
        'room_capacity' => true,
        'room_status_available' => true,
        'lab_for_lab' => true,
        'instructor_availability' => true,
        'room_turnaround' => true,
        'max_daily_lectures' => false,
        'capacity_threshold' => false,
    ];

    /** Soft rules the scorer reads, with the weight they start at. */
    private const SOFT = [
        'instructor_preferences' => 1.0,
        'student_gaps' => 1.0,
        'load_balance' => 1.0,
        'avoid_back_to_back' => 1.0,
        'morning_preference' => 1.0,
        'spread_over_day' => 1.0,
        'department_proximity' => 1.0,
        'max_daily_lectures' => 1.0,
    ];

    /**
     * Keys the screens used before the catalogue existed, kept so an older
     * client's save is understood rather than silently stored as a dead rule.
     */
    private const LEGACY_SOFT = [
        'instructor_pref' => 'instructor_preferences',
        'student_gap' => 'student_gaps',
    ];

    /**
     * The hard rules a single run may let bend (Phase 6, step 7): each turned
     * into a heavy wish for that run (`Relaxation`). A teacher, a room or a
     * section in two places at once, a lecture outside the day, a room out of
     * service: none of those can bend, so none is here.
     */
    private const RELAXABLE = [
        'instructor_availability',
        'room_capacity',
        'lab_for_lab',
        'max_daily_lectures',
        'capacity_threshold',
        'room_turnaround',
    ];

    /** @return list<string> */
    public static function hardKeys(): array
    {
        return array_keys(self::HARD);
    }

    /** @return list<string> */
    public static function relaxableKeys(): array
    {
        return self::RELAXABLE;
    }

    public static function isRelaxable(string $key): bool
    {
        return in_array($key, self::RELAXABLE, true);
    }

    /** @return list<string> */
    public static function softKeys(): array
    {
        return array_keys(self::SOFT);
    }

    public static function isHardKey(string $key): bool
    {
        return array_key_exists($key, self::HARD);
    }

    public static function isSoftKey(string $key): bool
    {
        return array_key_exists(self::canonicalSoftKey($key), self::SOFT);
    }

    /** Whether a hard rule that has no stored row is enforced anyway. */
    public static function hardDefault(string $key): bool
    {
        return self::HARD[$key] ?? false;
    }

    public static function softDefaultWeight(string $key): float
    {
        return self::SOFT[self::canonicalSoftKey($key)] ?? 1.0;
    }

    /** Older screens sent their own spelling of two soft keys. */
    public static function canonicalSoftKey(string $key): string
    {
        return self::LEGACY_SOFT[$key] ?? $key;
    }

    /**
     * The full set of hard rules with their default state, for seeding a
     * settings row that predates a rule.
     *
     * @return array<string, bool>
     */
    public static function hardDefaults(): array
    {
        return self::HARD;
    }

    /**
     * @return array<string, float>
     */
    public static function softDefaults(): array
    {
        return self::SOFT;
    }
}
