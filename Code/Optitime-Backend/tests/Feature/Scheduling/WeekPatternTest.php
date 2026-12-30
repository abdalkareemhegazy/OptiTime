<?php

namespace Tests\Feature\Scheduling;

use App\Models\Semester;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\TimeGrid;
use App\Support\Scheduling\WeekPattern;
use Tests\TestCase;

/**
 * Lectures held every week, or every other week (Phase 6, step 6): the weeks
 * are counted from the week classes start, a week running Saturday to
 * Friday, and two lectures can only clash in a week both are held.
 */
class WeekPatternTest extends TestCase
{
    private function term(): Semester
    {
        // Classes start on a Tuesday; its week began on the Saturday before.
        return new Semester(['start_date' => '2026-09-12', 'classes_start_date' => '2026-09-22']);
    }

    public function test_the_weeks_are_counted_from_the_week_classes_start(): void
    {
        $term = $this->term();

        $this->assertSame(1, WeekPattern::weekOf($term, '2026-09-19'), 'the Saturday that opens the first week');
        $this->assertSame(1, WeekPattern::weekOf($term, '2026-09-22'));
        $this->assertSame(1, WeekPattern::weekOf($term, '2026-09-25'), 'its Friday');
        $this->assertSame(2, WeekPattern::weekOf($term, '2026-09-26'));
        $this->assertSame(3, WeekPattern::weekOf($term, '2026-10-06'));
        $this->assertSame(0, WeekPattern::weekOf($term, '2026-09-18'), 'the week before');

        // An odd-week lecture on Sundays: the first, third and fifth Sundays.
        $sundays = ['2026-09-20', '2026-09-27', '2026-10-04', '2026-10-11', '2026-10-18'];
        $this->assertSame(['2026-09-20', '2026-10-04', '2026-10-18'], array_values(array_filter($sundays, fn ($d) => WeekPattern::heldOn('odd', $term, $d))));
        $this->assertSame(['2026-09-27', '2026-10-11'], array_values(array_filter($sundays, fn ($d) => WeekPattern::heldOn('even', $term, $d))));
        $this->assertCount(5, array_filter($sundays, fn ($d) => WeekPattern::heldOn('every', $term, $d)));
        // Anything unknown is every week, as every lecture saved before this was.
        $this->assertSame('every', WeekPattern::normalize(null));
        $this->assertSame('every', WeekPattern::normalize('fortnightly'));
        $this->assertSame('odd', WeekPattern::normalize(' ODD '));
    }

    public function test_lectures_meet_only_in_a_week_both_are_held(): void
    {
        $this->assertTrue(WeekPattern::overlaps('every', 'odd'));
        $this->assertTrue(WeekPattern::overlaps('even', 'every'));
        $this->assertTrue(WeekPattern::overlaps('odd', 'odd'));
        $this->assertFalse(WeekPattern::overlaps('odd', 'even'));
        $this->assertSame(['every'], WeekPattern::paritiesOf(['every', 'every']));
        $this->assertSame(['odd', 'even'], WeekPattern::paritiesOf(['every', 'even']));
        $this->assertSame(0.5, WeekPattern::weeklyShare('odd'));
        $this->assertSame(1.0, WeekPattern::weeklyShare('every'));
    }

    public function test_the_rules_read_each_week_an_alternating_lecture_is_held_in(): void
    {
        $settings = ScheduleSettings::fromArray([
            'study_days' => ['sunday' => true],
            'day_start' => '08:00',
            'day_end' => '16:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => [
                'no_room_overlap' => ['enabled' => true],
                'no_instructor_overlap' => ['enabled' => true],
                'no_section_overlap' => ['enabled' => true],
                'working_hours' => ['enabled' => true],
                'max_daily_lectures' => ['enabled' => true],
                'instructor_availability' => ['enabled' => true],
            ],
            'soft_constraints' => [],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 2,
        ]);
        $ctx = new SchedulingContext([], [], [], [], ['t1' => ['min' => 0, 'max' => 5]], TimeGrid::for($settings));
        $rooms = ['r1' => new RoomRef('r1', 40, true)];
        $event = fn (int $i, string $section) => new PlacementEvent($i, null, 'c1', $section, 't1', 'o1', 'csi-'.$section, 20, true, 'CS1', 'Course', null, null, 120);
        $events = [$event(0, 's1'), $event(1, 's1'), $event(2, 's2')];
        $validator = new HardConstraintValidator;

        // One section's lab, the odd weeks in one hour and the even weeks in the same: no clash at all.
        $alternating = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1', 'odd'),
            1 => new Placement('sunday', 8 * 60, 10 * 60, 'r1', 'even'),
        ];
        $this->assertSame(0, $validator->countViolations($alternating, $events, $settings, $rooms, $ctx));

        // The same two in the same weeks clash on the room, the teacher and the section.
        $together = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1', 'odd'),
            1 => new Placement('sunday', 8 * 60, 10 * 60, 'r1', 'every'),
        ];
        $report = $validator->evaluate($together, $events, $settings, $rooms, $ctx);
        $this->assertSame(1, $report['by_constraint']['no_room_overlap'] ?? 0);
        $this->assertSame(1, $report['by_constraint']['no_instructor_overlap'] ?? 0);
        $this->assertSame(1, $report['by_constraint']['no_section_overlap'] ?? 0);

        // Three lectures of the teacher on a Sunday, but never more than two in
        // one week: within a limit of two a day. Five hours a week at most, and
        // the busier week holds four.
        $byWeek = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1', 'odd'),
            1 => new Placement('sunday', 10 * 60, 12 * 60, 'r1', 'even'),
            2 => new Placement('sunday', 12 * 60, 14 * 60, 'r1', 'every'),
        ];
        $this->assertSame(0, $validator->countViolations($byWeek, $events, $settings, $rooms, $ctx));

        // All three every week: one lecture over the day's limit, and six hours over five.
        $everyWeek = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1'),
            1 => new Placement('sunday', 10 * 60, 12 * 60, 'r1'),
            2 => new Placement('sunday', 12 * 60, 14 * 60, 'r1'),
        ];
        $report = $validator->evaluate($everyWeek, $events, $settings, $rooms, $ctx);
        $this->assertSame(1, $report['by_constraint']['max_daily_lectures'] ?? 0);
        $this->assertSame(1, $report['by_constraint']['instructor_max_weekly_load'] ?? 0);

        // A teacher busy elsewhere in the odd weeks is free for an even-week lecture.
        $busy = new SchedulingContext([], [], ['t1' => [['day' => 'sunday', 'startMin' => 8 * 60, 'endMin' => 10 * 60, 'weeks' => 'odd']]], [], [], TimeGrid::for($settings));
        $evenOnly = [2 => new Placement('sunday', 8 * 60, 10 * 60, 'r1', 'even')];
        $this->assertSame(0, $validator->countViolations($evenOnly, $events, $settings, $rooms, $busy));
        $everyOnly = [2 => new Placement('sunday', 8 * 60, 10 * 60, 'r1')];
        $this->assertSame(1, $validator->countViolations($everyOnly, $events, $settings, $rooms, $busy));
    }
}
