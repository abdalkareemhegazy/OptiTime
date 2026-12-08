<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSection;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\TimeGrid;

/**
 * How often a section meets in a week, and for how long each time.
 *
 * A section meets **once**, for as long as its teaching takes: the theory
 * section of a three-hour course is one three-hour lecture, its lab is one
 * hour and a half. Nothing here is cut to a standard length, because there is
 * no standard length — a lecture is as long as the course says it is, and the
 * week is built around that rather than the other way round.
 *
 * Two things override the single meeting. A section may state its own plan
 * ("two meetings of 90 minutes"), which is what a department does when it
 * wants a course split. And a week that cannot hold the whole thing in one
 * stretch is split into the fewest equal pieces that do fit, because the
 * alternative is a lecture that can never be placed. What "cannot hold" means
 * is not only the shape of the day: a teacher who is free in two-hour
 * stretches cannot take a three-hour lecture either, so the caller may pass a
 * test of its own and the plan is split until every meeting passes it.
 */
final class SectionMeetingPlanner
{
    /** The longest single lecture anyone may ask for. */
    public const MAX_MEETING_MINUTES = 480;

    public const MAX_MEETINGS_PER_WEEK = 12;

    /**
     * The meetings of one section, as lengths in minutes.
     *
     * @return list<int>
     */
    /**
     * @param  (callable(int): bool)|null  $fits  whether a meeting of this
     *                                            length can be placed at all
     */
    public static function meetings(Course $course, CourseSection $section, ScheduleSettings $settings, ?TimeGrid $grid = null, ?callable $fits = null): array
    {
        $grid ??= TimeGrid::for($settings);
        $longest = $grid->longestFit();
        $cap = fn (int $minutes): int => $longest > 0 ? min($minutes, $longest) : $minutes;

        $weekly = $grid->round(self::weeklyMinutes($course, $section));
        if ($weekly <= 0) {
            return [];
        }

        $statedMinutes = (int) ($section->meeting_minutes ?? 0);
        $statedCount = (int) ($section->meetings_per_week ?? 0);

        // The section says how long each meeting is: that is the answer, however
        // many of them there are. A stated length is a decision, so it is not
        // second-guessed by the fit test.
        if ($statedMinutes > 0) {
            $count = $statedCount > 0 ? min($statedCount, self::MAX_MEETINGS_PER_WEEK) : 1;

            return array_fill(0, $count, $cap($grid->round($statedMinutes)));
        }

        // It says only how often: the week's teaching is shared between them.
        if ($statedCount > 0) {
            return self::split($weekly, min($statedCount, self::MAX_MEETINGS_PER_WEEK), $cap);
        }

        // Nothing stated, which is the ordinary case and the whole point: one
        // meeting, as long as the teaching takes. A three-hour course is a
        // three-hour lecture, not three of an hour — unless no stretch of the
        // week is long enough to hold it, in which case it becomes the fewest
        // equal pieces that do fit.
        $count = ($longest > 0 && $weekly > $longest) ? (int) ceil($weekly / $longest) : 1;
        $plan = $count === 1 ? [$weekly] : self::split($weekly, $count, $cap);

        if ($fits === null) {
            return $plan;
        }

        // The day may have room for it and the people may not. Splitting once
        // more is a poorer timetable than one long lecture; a lecture that is
        // never placed is no timetable at all.
        while ($count < self::MAX_MEETINGS_PER_WEEK && ! self::allFit($plan, $fits)) {
            $count++;
            $plan = self::split($weekly, $count, $cap);
        }

        return $plan;
    }

    /**
     * @param  list<int>  $plan
     * @param  callable(int): bool  $fits
     */
    private static function allFit(array $plan, callable $fits): bool
    {
        foreach ($plan as $minutes) {
            if (! $fits($minutes)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The week's teaching in this many equal meetings, adding up to the whole.
     *
     * @param  callable(int): int  $cap
     * @return list<int>
     */
    private static function split(int $weekly, int $count, callable $cap): array
    {
        $count = max(1, min($count, self::MAX_MEETINGS_PER_WEEK));
        $piece = max(5, (int) (floor($weekly / $count / 5) * 5));
        $meetings = array_fill(0, $count, $piece);
        // The remainder joins the first, rather than trailing as a stub.
        $meetings[0] += $weekly - ($piece * $count);

        return array_map(fn (int $minutes): int => $cap($minutes), $meetings);
    }

    /** The contact minutes a week the course carries for this kind of section. */
    public static function weeklyMinutes(Course $course, CourseSection $section): int
    {
        $hours = $section->section_type === 'lab'
            ? ($course->lab_consumed_hours ?? $course->required_hours)
            : ($course->room_consumed_hours ?? $course->required_hours);

        return max(1, (int) $hours) * 60;
    }

    /**
     * The plan as the screens show it: how many meetings, how long, and
     * whether the section said so itself or it was worked out.
     *
     * @return array{meetings: list<int>, total_minutes: int, stated: bool}
     */
    public static function describe(Course $course, CourseSection $section, ScheduleSettings $settings, ?TimeGrid $grid = null, ?callable $fits = null): array
    {
        $meetings = self::meetings($course, $section, $settings, $grid, $fits);

        return [
            'meetings' => $meetings,
            'total_minutes' => array_sum($meetings),
            'stated' => $section->meeting_minutes !== null || $section->meetings_per_week !== null,
        ];
    }
}
