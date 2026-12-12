<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\SoftConstraintScorer;
use App\Scheduling\TimeGrid;
use PHPUnit\Framework\TestCase;

/**
 * A week should use the day it has.
 *
 * "Prefer the morning" on its own pulls every lecture to the first hour a room
 * is free: two hundred lectures come out as a wall at 08:00 and an empty
 * afternoon. Legal, and useless to everybody in it.
 */
class SpreadOverDayTest extends TestCase
{
    private function settings(array $overrides = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray($overrides + [
            'study_days' => ['sunday' => true],
            'day_start' => '08:00',
            'day_end' => '16:00',
            'step_minutes' => 60,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => [],
            'soft_constraints' => [
                'spread_over_day' => ['enabled' => true, 'weight' => 1],
                'morning_preference' => ['enabled' => true, 'weight' => 1],
            ],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 0,
        ]);
    }

    private function event(int $index): PlacementEvent
    {
        return new PlacementEvent(
            index: $index,
            rowId: null,
            courseId: 'course-'.$index,
            courseSectionId: 'section-'.$index,
            instructorId: 'teacher-'.$index,
            courseOfferingId: 'offering-1',
            sectionInstructorId: 'csi-'.$index,
            enrollment: 20,
            requiresLab: false,
            courseCode: 'C'.$index,
            courseName: 'Course',
        );
    }

    private function at(int $hour, string $room): Placement
    {
        return new Placement('sunday', $hour * 60, ($hour + 1) * 60, $room);
    }

    public function test_a_week_that_uses_the_day_scores_better_than_a_wall_at_eight(): void
    {
        $settings = $this->settings();
        $scorer = new SoftConstraintScorer;
        $grid = TimeGrid::for($settings)->steps();
        $ctx = SchedulingContext::empty();

        $events = [];
        for ($i = 0; $i < 8; $i++) {
            $events[$i] = $this->event($i);
        }

        // Eight lectures all at eight o'clock, in eight different rooms.
        $stacked = [];
        for ($i = 0; $i < 8; $i++) {
            $stacked[$i] = $this->at(8, 'room-'.$i);
        }

        // The same eight, one an hour, in one room.
        $spread = [];
        for ($i = 0; $i < 8; $i++) {
            $spread[$i] = $this->at(8 + $i, 'room-0');
        }

        $rooms = [];
        $wallScore = $scorer->penalty($stacked, $events, $settings, $rooms, $grid, $ctx);
        $spreadScore = $scorer->penalty($spread, $events, $settings, $rooms, $grid, $ctx);

        $this->assertLessThan(
            $wallScore,
            $spreadScore,
            'a week spread over the day should cost less than one stacked at its first hour',
        );
    }

    public function test_the_crowd_costs_more_the_bigger_it_gets(): void
    {
        $settings = $this->settings();
        $scorer = new SoftConstraintScorer;
        $grid = TimeGrid::for($settings)->steps();
        $ctx = SchedulingContext::empty();

        $scoreFor = function (int $together) use ($scorer, $settings, $grid, $ctx): float {
            $events = [];
            $placements = [];
            for ($i = 0; $i < $together; $i++) {
                $events[$i] = $this->event($i);
                $placements[$i] = $this->at(8, 'room-'.$i);
            }

            return $scorer->penalty($placements, $events, $settings, [], $grid, $ctx);
        };

        $two = $scoreFor(2);
        $four = $scoreFor(4);
        $eight = $scoreFor(8);

        // Doubling the crowd more than doubles what it costs, which is what
        // stops the solver settling for one very busy hour.
        $this->assertGreaterThan(($four - $two) * 2, $eight - $four);
    }

    public function test_switching_the_rule_off_leaves_the_week_alone(): void
    {
        $settings = $this->settings([
            'soft_constraints' => [
                'spread_over_day' => ['enabled' => false, 'weight' => 1],
                'morning_preference' => ['enabled' => false, 'weight' => 1],
            ],
        ]);
        $scorer = new SoftConstraintScorer;
        $grid = TimeGrid::for($settings)->steps();
        $ctx = SchedulingContext::empty();

        $events = [];
        $stacked = [];
        for ($i = 0; $i < 6; $i++) {
            $events[$i] = $this->event($i);
            $stacked[$i] = $this->at(8, 'room-'.$i);
        }

        // With both rules off, where the lectures sit costs nothing at all.
        $this->assertSame(0.0, $scorer->penalty($stacked, $events, $settings, [], $grid, $ctx));
    }
}
