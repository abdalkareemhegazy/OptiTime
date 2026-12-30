<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ConflictList;
use App\Scheduling\DayMapping;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\QualityReport;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\SoftConstraintScorer;
use App\Scheduling\SuggestionFinder;
use App\Scheduling\TimeGrid;
use App\Scheduling\WeekUnderCheck;
use PHPUnit\Framework\TestCase;

/**
 * A week's conflicts and quality (Phase 6, step 8): each of the eight soft
 * rules measured out of 100 and weighted; the validator's violations as typed
 * conflicts, each with its lectures and a key that lasts; and the ways to
 * mend one — another room, another time, a swap — each mending its conflict
 * without bringing a hard one.
 */
class ConflictsAndQualityTest extends TestCase
{
    /**
     * @param  array<string, array{enabled: bool, weight: float|int}>  $soft
     * @param  list<string>  $days
     */
    private function settings(array $soft = [], array $days = ['sunday', 'monday'], string $end = '14:00', int $step = 60, int $daily = 4, array $hard = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray([
            'study_days' => array_fill_keys($days, true),
            'day_start' => '08:00',
            'day_end' => $end,
            'step_minutes' => $step,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => $hard,
            'soft_constraints' => $soft + array_fill_keys(QualityReport::RULES, ['enabled' => true, 'weight' => 1]),
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 0.9,
            'max_daily_lectures' => $daily,
        ]);
    }

    private function lecture(int $index, string $teacher, string $section, int $enrollment = 30, bool $lab = false, ?string $department = 'dep-1'): PlacementEvent
    {
        return new PlacementEvent(
            index: $index,
            rowId: 'L'.$index,
            courseId: 'course-'.$section,
            courseSectionId: $section,
            instructorId: $teacher,
            courseOfferingId: 'offering-'.$section,
            sectionInstructorId: 'csi-'.$section.'-'.$teacher,
            enrollment: $enrollment,
            requiresLab: $lab,
            courseCode: 'C-'.$section,
            courseName: 'Course',
            departmentId: $department,
            durationMinutes: 60,
            facultyId: 'faculty-1',
        );
    }

    private function at(string $day, string $start, string $room, string $length = '01:00'): Placement
    {
        [$h, $m] = array_map('intval', explode(':', $start));
        [$lh, $lm] = array_map('intval', explode(':', $length));
        $from = $h * 60 + $m;

        return new Placement($day, $from, $from + $lh * 60 + $lm, $room);
    }

    /**
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, Placement>  $assignments
     * @param  list<RoomRef>  $rooms
     */
    private function week(ScheduleSettings $settings, array $events, array $assignments, array $rooms, array $context = []): WeekUnderCheck
    {
        $grid = TimeGrid::for($settings);
        $byId = [];
        foreach ($rooms as $room) {
            $byId[$room->id] = $room;
        }

        return new WeekUnderCheck($settings, $grid, $grid->steps(), $rooms, $byId, $events, $assignments, new SchedulingContext(
            legalCellKeys: [],
            instructorPreferredAvailabilityByInstructorId: $context['preferred'] ?? [],
            instructorUnavailableAvailabilityByInstructorId: $context['closed'] ?? [],
            sectionPairsWithSharedStudents: $context['pairs'] ?? [],
            instructorWeeklyLoadLimitsByInstructorId: [],
            timeGrid: $grid,
        ));
    }

    /** @return array{hard: array<string, mixed>, quality: QualityReport, conflicts: list<array<string, mixed>>} */
    private function read(WeekUnderCheck $week): array
    {
        $hard = (new HardConstraintValidator)->evaluate($week->assignments, $week->events, $week->settings, $week->roomById, $week->ctx, true, true);
        $quality = QualityReport::measure($week);

        return ['hard' => $hard, 'quality' => $quality, 'conflicts' => ConflictList::build($week, $hard, $quality)];
    }

    /** @return list<array<string, mixed>> */
    private function ofType(array $conflicts, string $type): array
    {
        return array_values(array_filter($conflicts, fn (array $c) => $c['type'] === $type));
    }

    public function test_each_soft_rule_is_measured_out_of_100_and_the_score_is_their_weighted_average(): void
    {
        // The daily limit a wish, not a wall, as the seeded rules keep it.
        $settings = $this->settings(['morning_preference' => ['enabled' => false, 'weight' => 5], 'load_balance' => ['enabled' => true, 'weight' => 3]], daily: 2, hard: ['max_daily_lectures' => ['enabled' => false]]);
        $events = [
            $this->lecture(0, 'T0', 'S0'),
            $this->lecture(1, 'T1', 'S1'),
            $this->lecture(2, 'T1', 'S2'),
            $this->lecture(3, 'T1', 'S3', department: 'dep-2'),
            $this->lecture(4, 'T2', 'S4'),
        ];
        $assignments = [
            // T0 prefers Sunday morning and is placed in the afternoon.
            0 => $this->at('sunday', '13:00', 'R0'),
            // T1: three classes straight after one another, past a limit of two a day,
            // the last of another department.
            1 => $this->at('sunday', '08:00', 'R0'),
            2 => $this->at('sunday', '09:00', 'R0'),
            3 => $this->at('sunday', '10:00', 'R0'),
            4 => $this->at('monday', '08:00', 'R0'),
        ];
        $week = $this->week($settings, $events, $assignments, [new RoomRef('R0', 40, false)], [
            'preferred' => ['T0' => [['day' => 'sunday', 'startMin' => 480, 'endMin' => 720]]],
        ]);
        ['quality' => $quality, 'conflicts' => $conflicts] = $this->read($week);
        $rules = $quality->rules();

        $this->assertSame(QualityReport::RULES, array_keys($rules));
        $this->assertSame(1, $rules['instructor_preferences']['figures']['outside']);
        $this->assertEqualsWithDelta(80.0, $rules['instructor_preferences']['score'], 0.05);
        // Two touching pairs out of two neighbours in T1's day.
        $this->assertSame(2, $rules['avoid_back_to_back']['missed']);
        $this->assertSame(0.0, $rules['avoid_back_to_back']['score']);
        $this->assertSame(1, $rules['department_proximity']['missed'], 'S2 runs straight into another department\'s S3');
        $this->assertSame(1, $rules['max_daily_lectures']['figures']['over']);
        $this->assertFalse($rules['morning_preference']['counts'], 'a rule switched off does not count');
        $this->assertFalse($rules['student_gaps']['counts'], 'nothing to measure without shared students');

        $weighted = 0.0;
        $weights = 0.0;
        foreach ($rules as $rule) {
            if ($rule['counts']) {
                $weighted += $rule['weight'] * $rule['score'];
                $weights += $rule['weight'];
            }
        }
        $this->assertEqualsWithDelta(round($weighted / $weights, 1), $quality->score(), 0.11);

        $this->assertCount(1, $this->ofType($conflicts, 'preference_violated'));
        $run = $this->ofType($conflicts, 'consecutive_hours_exceeded');
        $this->assertCount(1, $run);
        $this->assertSame(['L1', 'L2', 'L3'], $run[0]['lectures']);
        $this->assertSame(['08:00', '11:00'], [$run[0]['details']['start'], $run[0]['details']['end']]);
        $daily = $this->ofType($conflicts, 'daily_hours_exceeded');
        $this->assertCount(1, $daily);
        $this->assertSame('soft', $daily[0]['severity'], 'the daily limit is a wish here');
        $this->assertSame(['count' => 3, 'limit' => 2], ['count' => $daily[0]['details']['count'], 'limit' => $daily[0]['details']['limit']]);
    }

    public function test_the_engine_now_prices_lectures_run_straight_into_each_other(): void
    {
        $settings = $this->settings(['department_proximity' => ['enabled' => false, 'weight' => 1]]);
        $events = [$this->lecture(0, 'T1', 'S1'), $this->lecture(1, 'T1', 'S2')];
        $rooms = [new RoomRef('R0', 40, false)];
        $grid = TimeGrid::for($settings);
        $byId = ['R0' => $rooms[0]];
        $ctx = SchedulingContext::empty();
        $scorer = new SoftConstraintScorer;
        $together = [0 => $this->at('sunday', '08:00', 'R0'), 1 => $this->at('sunday', '09:00', 'R0')];
        $apart = [0 => $this->at('sunday', '08:00', 'R0'), 1 => $this->at('sunday', '10:00', 'R0')];
        $soft = fn (array $week) => $scorer->penalty($week, $events, ScheduleSettings::fromArray(array_replace_recursive([], [
            'study_days' => ['sunday' => true], 'day_start' => '08:00', 'day_end' => '14:00', 'step_minutes' => 60, 'gap_minutes' => 0,
            'break_times' => [], 'hard_constraints' => [], 'room_constraints' => [], 'load_settings' => [], 'capacity_threshold' => 0.9,
            'max_daily_lectures' => 4, 'soft_constraints' => ['avoid_back_to_back' => ['enabled' => true, 'weight' => 1]],
        ])), $byId, $grid->steps(), $ctx);

        $this->assertSame(1.0, $soft($together), 'one class straight into another costs');
        $this->assertSame(0.0, $soft($apart));
    }

    public function test_hard_conflicts_are_typed_with_their_lectures_and_a_key_that_lasts(): void
    {
        $settings = $this->settings();
        $events = [
            $this->lecture(0, 'T0', 'S0'),
            $this->lecture(1, 'T1', 'S1'),
            $this->lecture(2, 'T1', 'S2'),
            $this->lecture(3, 'T3', 'S3', enrollment: 55),
            $this->lecture(4, 'T4', 'S4', lab: true),
        ];
        $assignments = [
            0 => $this->at('sunday', '08:00', 'R0'),
            1 => $this->at('sunday', '08:30', 'R0', '01:30'),
            2 => $this->at('sunday', '09:00', 'R1'),
            3 => $this->at('monday', '08:00', 'R1'),
            4 => $this->at('monday', '10:00', 'R1'),
        ];
        $rooms = [new RoomRef('R0', 40, false), new RoomRef('R1', 40, false), new RoomRef('R2', 60, false), new RoomRef('LAB', 40, true)];
        ['conflicts' => $conflicts] = $this->read($this->week($settings, $events, $assignments, $rooms));

        $room = $this->ofType($conflicts, 'room_double_booked');
        $this->assertCount(1, $room);
        $this->assertSame('hard', $room[0]['severity']);
        $this->assertSame(['L0', 'L1'], $room[0]['lectures']);
        $this->assertSame(['room_id' => 'R0', 'day' => 'sun', 'start' => '08:30', 'end' => '09:00'], array_intersect_key($room[0]['details'], array_flip(['room_id', 'day', 'start', 'end'])));
        $teacher = $this->ofType($conflicts, 'instructor_double_booked');
        $this->assertSame(['L1', 'L2'], $teacher[0]['lectures']);
        $this->assertSame('T1', $teacher[0]['details']['teacher_id']);
        $seats = $this->ofType($conflicts, 'room_capacity_exceeded');
        $this->assertSame(['enrollment' => 55, 'capacity' => 40], array_intersect_key($seats[0]['details'], array_flip(['enrollment', 'capacity'])));
        $this->assertCount(1, $this->ofType($conflicts, 'room_type_mismatch'));

        // The same week read again gives the same keys.
        ['conflicts' => $again] = $this->read($this->week($settings, $events, $assignments, $rooms));
        $this->assertSame(array_column($conflicts, 'key'), array_column($again, 'key'));
    }

    public function test_each_suggestion_mends_its_conflict_and_brings_no_hard_one(): void
    {
        $settings = $this->settings();
        $events = [$this->lecture(0, 'T0', 'S0'), $this->lecture(1, 'T1', 'S1'), $this->lecture(2, 'T2', 'S2')];
        $assignments = [
            0 => $this->at('sunday', '08:00', 'R0'),
            1 => $this->at('sunday', '08:00', 'R0'),
            2 => $this->at('sunday', '09:00', 'R1'),
        ];
        $rooms = [new RoomRef('R0', 40, false), new RoomRef('R1', 40, false), new RoomRef('R2', 80, false)];
        $week = $this->week($settings, $events, $assignments, $rooms);
        ['conflicts' => $conflicts, 'quality' => $quality] = $this->read($week);
        $clash = $this->ofType($conflicts, 'room_double_booked')[0];

        $suggestions = (new SuggestionFinder($week, [], $conflicts, $quality->score()))->forConflict($clash);
        $kinds = array_unique(array_column($suggestions, 'kind'));
        $this->assertContains('room', $kinds);
        $this->assertContains('move', $kinds);
        $roomFix = array_values(array_filter($suggestions, fn (array $s) => $s['kind'] === 'room'))[0];
        $this->assertSame('R1', $roomFix['moves'][0]['room_id'], 'the snug free room before the big one');
        foreach ($suggestions as $suggestion) {
            $this->assertMends($week, $suggestion, $clash['key']);
        }

        // Neither lecture may move: nothing to suggest.
        $this->assertSame([], (new SuggestionFinder($week, ['L0', 'L1'], $conflicts, $quality->score()))->forConflict($clash));
    }

    public function test_a_swap_is_offered_where_only_trading_places_mends_a_clash(): void
    {
        // One day of two hours and two rooms, both full at nine: the teacher's
        // second class can only go there by changing places with one of them.
        $settings = $this->settings(days: ['sunday'], end: '10:00');
        $events = [
            $this->lecture(0, 'T1', 'S0'),
            $this->lecture(1, 'T1', 'S1'),
            $this->lecture(2, 'T2', 'S2'),
            $this->lecture(3, 'T3', 'S3'),
        ];
        $assignments = [
            0 => $this->at('sunday', '08:00', 'R0'),
            1 => $this->at('sunday', '08:00', 'R1'),
            2 => $this->at('sunday', '09:00', 'R0'),
            3 => $this->at('sunday', '09:00', 'R1'),
        ];
        $week = $this->week($settings, $events, $assignments, [new RoomRef('R0', 40, false), new RoomRef('R1', 40, false)]);
        ['conflicts' => $conflicts, 'quality' => $quality] = $this->read($week);
        $clash = $this->ofType($conflicts, 'instructor_double_booked')[0];

        $suggestions = (new SuggestionFinder($week, [], $conflicts, $quality->score()))->forConflict($clash);
        $this->assertNotSame([], $suggestions);
        $this->assertSame(['swap'], array_values(array_unique(array_column($suggestions, 'kind'))));
        foreach ($suggestions as $suggestion) {
            $this->assertCount(2, $suggestion['moves']);
            $this->assertMends($week, $suggestion, $clash['key']);
        }
    }

    /** Applies a suggestion to the week and reads it again: its conflict gone, no hard one left. */
    private function assertMends(WeekUnderCheck $week, array $suggestion, string $key): void
    {
        $moves = [];
        foreach ($suggestion['moves'] as $move) {
            $index = $week->indexOf($move['lecture']);
            $from = $week->assignments[$index];
            [$h, $m] = array_map('intval', explode(':', $move['start']));
            $start = $h * 60 + $m;
            $moves[$index] = new Placement(DayMapping::toLong($move['day']), $start, $start + ($from->endMin - $from->startMin), $move['room_id'], $from->weeks);
        }
        ['conflicts' => $after, 'hard' => $hard] = $this->read($week->with($moves));
        $this->assertNotContains($key, array_column($after, 'key'), json_encode($suggestion));
        $this->assertSame(0, $hard['count'], 'no hard rule broken after '.json_encode($suggestion['moves']));
    }
}
