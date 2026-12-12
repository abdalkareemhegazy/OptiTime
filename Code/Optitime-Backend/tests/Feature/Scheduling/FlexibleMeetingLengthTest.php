<?php

namespace Tests\Feature\Scheduling;

use App\Models\Course;
use App\Models\CourseSection;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\ScheduleSettings as Settings;
use App\Scheduling\TimeGrid;
use App\Services\SectionMeetingPlanner;
use PHPUnit\Framework\TestCase;

/**
 * Lectures are as long as they need to be, and the next one starts when the
 * one before it ends — not on the next block boundary.
 */
class FlexibleMeetingLengthTest extends TestCase
{
    private function settings(array $overrides = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray($overrides + [
            'study_days' => ['sunday' => true],
            'day_start' => '08:00',
            'day_end' => '16:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => [],
            'soft_constraints' => [],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 0,
        ]);
    }

    public function test_a_lecture_may_start_the_moment_the_one_before_it_ends(): void
    {
        // A two-hour lecture, on a grid stepped every half hour.
        $grid = TimeGrid::for($this->settings());

        $twoHours = $grid->cellsFor(120);
        $starts = array_map(fn ($cell) => $cell->startHhmm(), $twoHours);

        $this->assertContains('08:00', $starts);
        // The hour after a two-hour lecture is not swallowed by a three-hour block.
        $this->assertContains('10:00', $starts);
        $this->assertContains('10:30', $starts);
        $this->assertSame('14:00', end($starts), 'the last two-hour lecture ends with the day');

        // A three-hour lecture may follow it at 10:00 and run to 13:00.
        $threeHours = array_map(fn ($cell) => $cell->startHhmm().'-'.$cell->endHhmm(), $grid->cellsFor(180));
        $this->assertContains('10:00-13:00', $threeHours);
    }

    public function test_an_hour_and_a_half_fits_between_whole_hours(): void
    {
        $grid = TimeGrid::for($this->settings());
        $windows = array_map(fn ($cell) => $cell->startHhmm().'-'.$cell->endHhmm(), $grid->cellsFor(90));

        $this->assertContains('08:00-09:30', $windows);
        $this->assertContains('09:30-11:00', $windows);
        $this->assertContains('10:00-11:30', $windows);
    }

    public function test_the_grain_of_the_day_is_a_setting(): void
    {
        $hourly = TimeGrid::for($this->settings(['step_minutes' => 60]));
        $starts = array_map(fn ($cell) => $cell->startHhmm(), $hourly->cellsFor(120));
        $this->assertSame(['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00'], $starts);
        // On a whole-hour grid, half past is not a legal start.
        $this->assertFalse($hourly->isLegal('sunday', 8 * 60 + 30, 10 * 60 + 30));

        $quarter = TimeGrid::for($this->settings(['step_minutes' => 15]));
        $this->assertTrue($quarter->isLegal('sunday', 8 * 60 + 15, 9 * 60 + 45));
    }

    public function test_the_longest_lecture_the_week_can_hold_is_one_it_could_actually_place(): void
    {
        // Breaks at nine and at two leave three stretches: 08:00-09:00,
        // 10:00-14:00 and 15:00-16:00. The longest is the middle four hours.
        $grid = TimeGrid::for($this->settings([
            'break_times' => [
                ['day' => 'sunday', 'start' => '09:00', 'end' => '10:00'],
                ['day' => 'sunday', 'start' => '14:00', 'end' => '15:00'],
            ],
        ]));

        $longest = $grid->longestFit();

        $this->assertSame(240, $longest);
        // And it is a length the grid will really take, which is the whole
        // point of asking: a start inside a break used to be counted as the
        // head of a stretch running to the next one.
        $this->assertNotEmpty($grid->cellsFor($longest));
    }

    public function test_a_lecture_may_not_run_into_a_break_or_past_the_day(): void
    {
        $grid = TimeGrid::for($this->settings([
            'break_times' => [['day' => 'sunday', 'start' => '12:00', 'end' => '13:00']],
        ]));

        $this->assertTrue($grid->isLegal('sunday', 10 * 60, 12 * 60), 'right up to the break is fine');
        $this->assertFalse($grid->isLegal('sunday', 11 * 60, 13 * 60), 'through the break is not');
        $this->assertTrue($grid->isLegal('sunday', 13 * 60, 16 * 60), 'right after it is fine');
        $this->assertFalse($grid->isLegal('sunday', 14 * 60, 17 * 60), 'past the end of the day is not');
        $this->assertFalse($grid->isLegal('monday', 9 * 60, 10 * 60), 'not a study day');

        // The longest lecture the day can hold is now the afternoon, not the whole day.
        $this->assertSame(240, $grid->longestFit());
    }

    public function test_back_to_back_lectures_in_one_room_are_allowed_but_overlaps_are_not(): void
    {
        $settings = $this->settings(['hard_constraints' => [
            'no_room_overlap' => ['enabled' => true],
            'working_hours' => ['enabled' => true],
        ]]);
        $grid = TimeGrid::for($settings);
        $ctx = new SchedulingContext([], [], [], [], [], $grid);
        $rooms = ['r1' => new \App\Scheduling\RoomRef('r1', 40, false)];
        $events = [
            $this->event(0, 'sec-a', 'ins-a', 120),
            $this->event(1, 'sec-b', 'ins-b', 180),
        ];
        $validator = new HardConstraintValidator;

        $backToBack = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1'),
            1 => new Placement('sunday', 10 * 60, 13 * 60, 'r1'),
        ];
        $this->assertSame(0, $validator->countViolations($backToBack, $events, $settings, $rooms, $ctx));

        $overlapping = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1'),
            1 => new Placement('sunday', 9 * 60 + 30, 12 * 60 + 30, 'r1'),
        ];
        $this->assertSame(1, $validator->countViolations($overlapping, $events, $settings, $rooms, $ctx));
    }

    public function test_a_room_can_be_given_minutes_between_lectures(): void
    {
        $settings = $this->settings([
            'gap_minutes' => 15,
            'hard_constraints' => ['room_turnaround' => ['enabled' => true], 'working_hours' => ['enabled' => true]],
        ]);
        $grid = TimeGrid::for($settings);
        $ctx = new SchedulingContext([], [], [], [], [], $grid);
        $rooms = ['r1' => new \App\Scheduling\RoomRef('r1', 40, false)];
        $events = [$this->event(0, 'sec-a', 'ins-a', 120), $this->event(1, 'sec-b', 'ins-b', 60)];

        $touching = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1'),
            1 => new Placement('sunday', 10 * 60, 11 * 60, 'r1'),
        ];
        $report = $validator = (new HardConstraintValidator)->evaluate($touching, $events, $settings, $rooms, $ctx);
        $this->assertSame(1, $report['count']);
        $this->assertSame(1, $report['by_constraint']['room_turnaround'] ?? 0);

        $spaced = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'r1'),
            1 => new Placement('sunday', 10 * 60 + 30, 11 * 60 + 30, 'r1'),
        ];
        $this->assertSame(0, (new HardConstraintValidator)->countViolations($spaced, $events, $settings, $rooms, $ctx));
    }

    public function test_a_placement_off_the_grid_is_refused(): void
    {
        $settings = $this->settings(['hard_constraints' => ['working_hours' => ['enabled' => true]]]);
        $ctx = new SchedulingContext([], [], [], [], [], TimeGrid::for($settings));
        $rooms = ['r1' => new \App\Scheduling\RoomRef('r1', 40, false)];
        $events = [$this->event(0, 'sec-a', 'ins-a', 120)];

        $offStep = [0 => new Placement('sunday', 8 * 60 + 10, 10 * 60 + 10, 'r1')];
        $report = (new HardConstraintValidator)->evaluate($offStep, $events, $settings, $rooms, $ctx);
        $this->assertSame(1, $report['by_constraint']['working_hours'] ?? 0);
    }

    private function event(int $index, string $sectionId, string $instructorId, int $minutes): PlacementEvent
    {
        return new PlacementEvent(
            $index,
            null,
            'course-'.$sectionId,
            $sectionId,
            $instructorId,
            'offering-1',
            'csi-'.$sectionId,
            20,
            false,
            'CS101',
            'Course',
            null,
            null,
            $minutes,
        );
    }

    public function test_a_lecture_takes_its_own_length_and_nothing_supplies_a_default(): void
    {
        $settings = $this->settings();
        $ninety = $this->event(0, 'sec-a', 'ins-a', 90);
        $this->assertSame(90, $ninety->duration($settings));

        // There is no standard length left to fall back on, so an event that
        // says nothing takes one step of the grid — the smallest thing the day
        // can hold — rather than a length nobody chose for it.
        $silent = $this->event(1, 'sec-b', 'ins-b', 0);
        $this->assertSame($settings->stepMinutes(), $silent->duration($settings));
        $this->assertInstanceOf(Settings::class, $settings);
    }

    /**
     * The length of a session and the credit the course carries are two
     * different things: a three-credit course may be taught as one three-hour
     * theory session a week and an hour and a half of lab.
     */
    public function test_a_section_may_state_a_length_the_credit_hours_do_not_imply(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);

        $course = new Course;
        $course->required_hours = 3;
        $course->room_consumed_hours = 3;
        $course->lab_consumed_hours = 3;

        $theory = new CourseSection;
        $theory->section_type = 'room';
        $theory->meetings_per_week = 1;
        $theory->meeting_minutes = 180;

        $lab = new CourseSection;
        $lab->section_type = 'lab';
        $lab->meetings_per_week = 1;
        $lab->meeting_minutes = 90;

        $this->assertSame([180], SectionMeetingPlanner::meetings($course, $theory, $settings, $grid));
        $this->assertSame([90], SectionMeetingPlanner::meetings($course, $lab, $settings, $grid));

        // Said nothing: the weekly contact hours are cut into equal meetings no
        // longer than the default, and they still add up to the week.
        $silent = new CourseSection;
        $silent->section_type = 'room';
        $plan = SectionMeetingPlanner::meetings($course, $silent, $settings, $grid);
        $this->assertSame(180, array_sum($plan));

        // Both lengths fit the same day, one after the other.
        $this->assertTrue($grid->isLegal('sunday', 8 * 60, 11 * 60));
        $this->assertTrue($grid->isLegal('sunday', 11 * 60, 12 * 60 + 30));
    }
}
