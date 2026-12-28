<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\HardConstraintValidator;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\TimeGrid;
use PHPUnit\Framework\TestCase;

/**
 * The rules both engines place by, for a section taught by a team (Phase 6,
 * step 4): everyone on it is busy for its lecture, may not be somewhere
 * else then or at a time they cannot teach, and counts their share of it
 * towards their week.
 */
class SectionTeamConstraintsTest extends TestCase
{
    /** @param  list<string>  $hard */
    private function settings(array $hard): ScheduleSettings
    {
        return ScheduleSettings::fromArray([
            'study_days' => ['sunday' => true],
            'day_start' => '08:00',
            'day_end' => '16:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => array_fill_keys($hard, ['enabled' => true]),
            'soft_constraints' => [],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 0,
        ]);
    }

    /**
     * A two-hour lecture of a section.
     *
     * @param  list<string>  $others  the co-instructors and assistants on it
     * @param  array<string, float>  $shares
     */
    private function lecture(int $index, string $section, string $primary, array $others = [], array $shares = []): PlacementEvent
    {
        return new PlacementEvent(
            $index, null, 'course-'.$section, $section, $primary, 'offering-1', 'csi-'.$section,
            20, false, 'CS101', 'Course',
            durationMinutes: 120,
            coInstructorIds: $others,
            loadShares: $shares,
        );
    }

    private function at(int $hour, string $room): Placement
    {
        return new Placement('sunday', $hour * 60, ($hour + 2) * 60, $room);
    }

    public function test_a_co_instructor_cannot_be_in_another_lecture_then(): void
    {
        $settings = $this->settings(['no_instructor_overlap', 'working_hours']);
        $ctx = new SchedulingContext([], [], [], [], [], TimeGrid::for($settings));
        $rooms = ['r1' => new RoomRef('r1', 40, false), 'r2' => new RoomRef('r2', 40, false), 'r3' => new RoomRef('r3', 40, false)];
        $lectures = [
            $this->lecture(0, 'shared', 'primary', ['co']),
            $this->lecture(1, 'own', 'co'),
            $this->lecture(2, 'other', 'someone-else'),
        ];
        $validator = new HardConstraintValidator;

        // The co-instructor's own lecture overlaps the shared one; somebody else's does not matter.
        $report = $validator->evaluate([0 => $this->at(8, 'r1'), 1 => $this->at(9, 'r2'), 2 => $this->at(9, 'r3')], $lectures, $settings, $rooms, $ctx);
        $this->assertSame(1, $report['by_constraint']['no_instructor_overlap'] ?? 0);
        $this->assertSame([0, 1], array_keys($report['event_indexes']['no_instructor_overlap']));

        // Moved to when the shared lecture has ended, it is free.
        $this->assertSame(0, $validator->countViolations([0 => $this->at(8, 'r1'), 1 => $this->at(10, 'r2'), 2 => $this->at(9, 'r3')], $lectures, $settings, $rooms, $ctx));
    }

    public function test_a_co_instructors_unavailable_time_keeps_the_lecture_away(): void
    {
        $settings = $this->settings(['instructor_availability']);
        $ctx = new SchedulingContext([], [], ['co' => [['day' => 'sunday', 'startMin' => 8 * 60, 'endMin' => 9 * 60]]], [], [], TimeGrid::for($settings));
        $rooms = ['r1' => new RoomRef('r1', 40, false)];
        $validator = new HardConstraintValidator;

        $this->assertSame(1, $validator->countViolations([0 => $this->at(8, 'r1')], [$this->lecture(0, 'shared', 'primary', ['co'])], $settings, $rooms, $ctx));
        $this->assertSame(0, $validator->countViolations([0 => $this->at(9, 'r1')], [$this->lecture(0, 'shared', 'primary', ['co'])], $settings, $rooms, $ctx));
        // Without them on it, the same time is fine.
        $this->assertSame(0, $validator->countViolations([0 => $this->at(8, 'r1')], [$this->lecture(0, 'shared', 'primary')], $settings, $rooms, $ctx));
    }

    public function test_each_teacher_counts_their_share_of_the_week(): void
    {
        $settings = $this->settings([]);
        $ctx = new SchedulingContext([], [], [], [], ['co' => ['max' => 3]], TimeGrid::for($settings));
        $rooms = ['r1' => new RoomRef('r1', 40, false), 'r2' => new RoomRef('r2', 40, false)];
        $week = [0 => $this->at(8, 'r1'), 1 => $this->at(10, 'r2')];
        $validator = new HardConstraintValidator;

        // Half of the shared two hours and their own two: three hours, within the limit.
        $atHalf = [$this->lecture(0, 'shared', 'primary', ['co'], ['co' => 0.5]), $this->lecture(1, 'own', 'co')];
        $this->assertSame(0, $validator->countViolations($week, $atHalf, $settings, $rooms, $ctx));

        // In full, four hours: over it.
        $inFull = [$this->lecture(0, 'shared', 'primary', ['co']), $this->lecture(1, 'own', 'co')];
        $report = $validator->evaluate($week, $inFull, $settings, $rooms, $ctx);
        $this->assertSame(1, $report['by_constraint']['instructor_max_weekly_load'] ?? 0);
    }
}
