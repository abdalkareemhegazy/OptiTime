<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\ScopedConstraints;
use App\Scheduling\SeededRandom;
use App\Scheduling\SoftConstraintScorer;
use App\Scheduling\SoftLedger;
use App\Scheduling\TimeGrid;
use PHPUnit\Framework\TestCase;

/**
 * The soft ledger keeps the scorer's account of a week as lectures move, and
 * says what a move would change before it is made. The engines weigh their
 * moves with it rather than scoring a whole week each time, so it has to
 * agree with the scorer to the last decimal, on every rule the scorer weighs.
 */
class SoftLedgerTest extends TestCase
{
    private const DAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'];

    private function settings(): ScheduleSettings
    {
        return ScheduleSettings::fromArray([
            'study_days' => array_fill_keys(self::DAYS, true),
            'day_start' => '08:00',
            'day_end' => '18:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => [],
            'soft_constraints' => [
                'avoid_back_to_back' => ['enabled' => true, 'weight' => 2],
                'morning_preference' => ['enabled' => true, 'weight' => 1.5],
                'spread_over_day' => ['enabled' => true, 'weight' => 1],
                'instructor_preferences' => ['enabled' => true, 'weight' => 3],
                'load_balance' => ['enabled' => true, 'weight' => 4],
                'max_daily_lectures' => ['enabled' => true, 'weight' => 5],
                'student_gaps' => ['enabled' => true, 'weight' => 2.5],
                'department_proximity' => ['enabled' => true, 'weight' => 1.25],
            ],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 0.8,
            'max_daily_lectures' => 2,
        ]);
    }

    /** @return array<int, PlacementEvent> */
    private function events(): array
    {
        $events = [];
        for ($i = 0; $i < 40; $i++) {
            $events[$i] = new PlacementEvent(
                index: $i,
                rowId: null,
                courseId: 'course-'.($i % 8),
                courseSectionId: 'section-'.($i % 12),
                instructorId: 'teacher-'.($i % 6),
                courseOfferingId: 'offering-'.($i % 8),
                sectionInstructorId: 'csi-'.($i % 12),
                enrollment: 18 + ($i * 7) % 35,
                requiresLab: false,
                courseCode: 'C'.($i % 8),
                courseName: 'Course',
                departmentId: $i % 5 === 0 ? null : 'department-'.($i % 2),
                durationMinutes: [60, 90, 120][$i % 3],
                facultyId: 'faculty-1',
                coInstructorIds: $i % 7 === 0 ? ['teacher-'.(($i + 1) % 6)] : [],
                streams: $i % 2 === 0 ? ['stream-'.($i % 3)] : ($i % 5 === 1 ? ['stream-0', 'stream-1'] : []),
            );
        }

        return $events;
    }

    private function context(TimeGrid $grid): SchedulingContext
    {
        $scoped = ScopedConstraints::fromRows([
            ['scope_type' => 'instructor', 'scope_id' => 'teacher-2', 'rule_key' => 'max_daily_hours', 'value' => ['hours' => 3], 'is_hard' => false, 'weight' => 2],
            ['scope_type' => 'global', 'scope_id' => null, 'rule_key' => 'max_consecutive_hours', 'value' => ['hours' => 3], 'is_hard' => false, 'weight' => 1],
            ['scope_type' => 'department', 'scope_id' => 'department-1', 'rule_key' => 'max_weekly_days', 'value' => ['days_count' => 2], 'is_hard' => false, 'weight' => 3],
            ['scope_type' => 'room', 'scope_id' => 'room-1', 'rule_key' => 'no_classes_window', 'value' => ['day' => '', 'start' => '12:00', 'end' => '13:00'], 'is_hard' => false, 'weight' => 2],
            ['scope_type' => 'course', 'scope_id' => 'course-3', 'rule_key' => 'preferred_days', 'value' => ['days' => ['sunday', 'tuesday']], 'is_hard' => false, 'weight' => 1],
            // A wall is the validator's, never the scorer's.
            ['scope_type' => 'instructor', 'scope_id' => 'teacher-3', 'rule_key' => 'max_daily_hours', 'value' => ['hours' => 2], 'is_hard' => true, 'weight' => 1],
        ]);

        return new SchedulingContext(
            legalCellKeys: [],
            instructorPreferredAvailabilityByInstructorId: [
                'teacher-0' => [
                    ['day' => 'sunday', 'startMin' => 480, 'endMin' => 720],
                    ['day' => 'monday', 'startMin' => 600, 'endMin' => 900],
                ],
            ],
            instructorUnavailableAvailabilityByInstructorId: [
                'teacher-1' => [['day' => 'tuesday', 'startMin' => 480, 'endMin' => 600]],
                'teacher-0' => [['day' => 'thursday', 'startMin' => 840, 'endMin' => 960]],
            ],
            sectionPairsWithSharedStudents: [
                ['section-0', 'section-1'],
                ['section-1', 'section-2'],
                ['section-0', 'section-3'],
                ['section-4', 'section-5'],
                // Listed twice, and a section paired with itself: counted as listed.
                ['section-0', 'section-1'],
                ['section-6', 'section-6'],
                ['section-7', 'section-2'],
            ],
            instructorWeeklyLoadLimitsByInstructorId: [],
            timeGrid: $grid,
            scopedConstraints: $scoped,
        );
    }

    /** @return array<string, RoomRef> */
    private function rooms(): array
    {
        return [
            'room-0' => new RoomRef('room-0', 40, false),
            'room-1' => new RoomRef('room-1', 25, false),
            'room-2' => new RoomRef('room-2', 60, false),
            'room-3' => new RoomRef('room-3', 15, true),
        ];
    }

    private function somewhere(PlacementEvent $event, TimeGrid $grid, ScheduleSettings $settings, SeededRandom $rng): Placement
    {
        $cells = $grid->cellsFor($event->duration($settings));
        $cell = $cells[$rng->nextInt(0, count($cells) - 1)];

        return Placement::fromGridCell($cell, 'room-'.$rng->nextInt(0, 3));
    }

    public function test_the_ledger_keeps_the_scorers_account_move_after_move(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        $cells = $grid->steps();
        $ctx = $this->context($grid);
        $rooms = $this->rooms();
        $events = $this->events();
        $scorer = new SoftConstraintScorer;
        $rng = new SeededRandom(17);

        // A crowded week, clashes and all: the account is of the soft rules alone.
        $week = [];
        foreach ($events as $event) {
            $week[$event->index] = $this->somewhere($event, $grid, $settings, $rng);
        }

        $ledger = new SoftLedger($settings, $events, $rooms, $cells, $ctx);
        $whole = fn (array $week): float => $scorer->penalty($week, $events, $settings, $rooms, $cells, $ctx);
        $this->assertEqualsWithDelta($whole($week), $ledger->load($week), 1e-6);
        $this->assertGreaterThan(0.0, $ledger->total());

        for ($move = 0; $move < 400; $move++) {
            $index = $rng->nextInt(0, count($events) - 1);
            // Now and then the same day, so a teacher's day is weighed with the lecture in it.
            $to = $this->somewhere($events[$index], $grid, $settings, $rng);
            if ($move % 4 === 0) {
                $to = new Placement($week[$index]->day, $to->startMin, $to->endMin, $to->roomId);
            }
            $before = $whole($week);
            $after = $week;
            $after[$index] = $to;
            $expected = $whole($after) - $before;

            $this->assertEqualsWithDelta($expected, $ledger->delta($index, $to), 1e-6, "move {$move} of lecture {$index}");
            $this->assertEqualsWithDelta($expected, $ledger->move($index, $to), 1e-6);
            $week = $after;
            $this->assertEqualsWithDelta($whole($week), $ledger->total(), 1e-6, "the account after move {$move}");
        }
    }

    public function test_a_week_built_one_lecture_at_a_time_keeps_the_same_account(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        $cells = $grid->steps();
        $ctx = $this->context($grid);
        $rooms = $this->rooms();
        $events = $this->events();
        $scorer = new SoftConstraintScorer;
        $rng = new SeededRandom(29);

        $ledger = new SoftLedger($settings, $events, $rooms, $cells, $ctx);
        $week = [];
        $this->assertSame(0.0, $ledger->load($week));
        $order = array_keys($events);
        for ($i = count($order) - 1; $i > 0; $i--) {
            $j = $rng->nextInt(0, $i);
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }

        // How unevenly the lectures fall among the teachers, as the scorer reads it.
        $spread = function (array $week) use ($events): float {
            $counts = [];
            foreach (array_keys($week) as $index) {
                $counts[$events[$index]->instructorId] = ($counts[$events[$index]->instructorId] ?? 0) + 1;
            }
            if (count($counts) < 2) {
                return 0.0;
            }
            $mean = array_sum($counts) / count($counts);
            $variance = 0.0;
            foreach ($counts as $count) {
                $variance += ($count - $mean) ** 2;
            }

            return sqrt($variance / count($counts));
        };

        foreach ($order as $index) {
            $at = $this->somewhere($events[$index], $grid, $settings, $rng);
            $before = $scorer->penalty($week, $events, $settings, $rooms, $cells, $ctx);
            $spreadBefore = $spread($week);
            $cost = $ledger->placeCost($index, $at);
            $meetings = $ledger->placeMeetings($index, $at);
            $added = $ledger->place($index, $at);
            $week[$index] = $at;
            $after = $scorer->penalty($week, $events, $settings, $rooms, $cells, $ctx);

            $this->assertEqualsWithDelta($after - $before, $added, 1e-6, "placing lecture {$index}");
            $this->assertEqualsWithDelta($after, $ledger->total(), 1e-6);
            // What is the same wherever it goes, the teachers' loads (weight 4),
            // is all that the cost of a place leaves out.
            $this->assertEqualsWithDelta(4 * ($spread($week) - $spreadBefore), $added - $cost, 1e-6);
            $this->assertSame($this->meetingsIn($week, $events), $ledger->meetings());
            $this->assertGreaterThanOrEqual(0, $meetings);
        }

        // And moved about afterwards, the streams' meetings are kept count of too.
        for ($move = 0; $move < 150; $move++) {
            $index = $rng->nextInt(0, count($events) - 1);
            $to = $this->somewhere($events[$index], $grid, $settings, $rng);
            $expected = $this->meetingsIn(array_replace($week, [$index => $to]), $events) - $this->meetingsIn($week, $events);
            $this->assertSame($expected, $ledger->meetingsDelta($index, $to));
            $ledger->move($index, $to);
            $week[$index] = $to;
            $this->assertSame($this->meetingsIn($week, $events), $ledger->meetings());
        }
    }

    /**
     * Two lectures of one stream at once, counted the way the hybrid counts
     * them: once for each stream they share.
     *
     * @param  array<int, Placement>  $week
     * @param  array<int, PlacementEvent>  $events
     */
    private function meetingsIn(array $week, array $events): int
    {
        $met = 0;
        foreach ($week as $a => $here) {
            foreach ($week as $b => $there) {
                if ($a >= $b || $here->day !== $there->day
                    || ! ($here->startMin < $there->endMin && $there->startMin < $here->endMin)) {
                    continue;
                }
                $met += count(array_intersect($events[$a]->streams, $events[$b]->streams));
            }
        }

        return $met;
    }

    public function test_a_move_to_where_a_lecture_already_is_changes_nothing(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        $ctx = $this->context($grid);
        $events = $this->events();
        $rng = new SeededRandom(3);
        $week = [];
        foreach ($events as $event) {
            $week[$event->index] = $this->somewhere($event, $grid, $settings, $rng);
        }

        $ledger = new SoftLedger($settings, $events, $this->rooms(), $grid->steps(), $ctx);
        $total = $ledger->load($week);

        $this->assertSame(0.0, $ledger->delta(5, $week[5]));
        $this->assertSame(0.0, $ledger->move(5, $week[5]));
        $this->assertSame($total, $ledger->total());
    }
}
