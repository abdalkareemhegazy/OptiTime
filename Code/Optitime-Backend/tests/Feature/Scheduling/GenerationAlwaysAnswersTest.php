<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\CandidatePools;
use App\Scheduling\ConflictRepair;
use App\Scheduling\FeasibilityReport;
use App\Scheduling\GeneticScheduler;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\HybridScheduler;
use App\Scheduling\Occupancy;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\SeededRandom;
use App\Scheduling\TimeGrid;
use PHPUnit\Framework\TestCase;

/**
 * Generation answers with a week (repaired engines, the hybrid, the report).
 *
 * Every run on a busy faculty had been refused since lectures got lengths of
 * their own: the genetic search kept its books by start time, so two lectures
 * that overlapped without starting together were invisible to its repair and
 * the run ended with them unmended; the backtracking search thrashed a few
 * lectures deep and handed back nothing. These hold the repairs in place.
 */
class GenerationAlwaysAnswersTest extends TestCase
{
    private function settings(array $overrides = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray($overrides + [
            'study_days' => ['sunday' => true, 'monday' => true],
            'day_start' => '08:00',
            'day_end' => '14:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => [
                'no_room_overlap' => ['enabled' => true],
                'no_instructor_overlap' => ['enabled' => true],
                'no_section_overlap' => ['enabled' => true],
                'room_capacity' => ['enabled' => true],
                'lab_for_lab' => ['enabled' => true],
                'working_hours' => ['enabled' => true],
            ],
            'soft_constraints' => [],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 0,
        ]);
    }

    private function event(int $index, string $teacher, int $minutes, string $section = '', int $seats = 30, bool $lab = false): PlacementEvent
    {
        return new PlacementEvent(
            index: $index,
            rowId: null,
            courseId: 'course-'.$index,
            courseSectionId: $section !== '' ? $section : 'section-'.$index,
            instructorId: $teacher,
            courseOfferingId: 'offering-'.$index,
            sectionInstructorId: 'si-'.$index,
            enrollment: $seats,
            requiresLab: $lab,
            courseCode: 'C'.$index,
            courseName: 'Course '.$index,
            durationMinutes: $minutes,
        );
    }

    /** @return list<RoomRef> */
    private function rooms(int $count, int $seats = 40, bool $lab = false): array
    {
        return array_map(fn (int $i) => new RoomRef('room-'.$i, $seats, $lab), range(1, $count));
    }

    private function context(ScheduleSettings $settings, array $closed = [], array $limits = []): SchedulingContext
    {
        return new SchedulingContext([], [], $closed, [], $limits, TimeGrid::for($settings));
    }

    public function test_the_bookkeeping_sees_lectures_that_overlap_without_starting_together(): void
    {
        $settings = $this->settings();
        $events = [$this->event(0, 'lama', 120), $this->event(1, 'lama', 120)];
        $occupancy = Occupancy::of($settings, $events, $this->context($settings), [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'room-1'),
        ]);

        // Half an hour later, in another room: the teacher is still teaching.
        $this->assertSame(1, $occupancy->clashes($events[1], new Placement('sunday', 9 * 60, 11 * 60, 'room-2')));
        $this->assertSame(1, $occupancy->clashKinds($events[1], new Placement('sunday', 9 * 60 + 30, 11 * 60 + 30, 'room-2'))['teacher']);
        // The moment the first one ends, the teacher is free.
        $this->assertSame(0, $occupancy->clashes($events[1], new Placement('sunday', 10 * 60, 12 * 60, 'room-2')));
        // An odd-week lecture and an even-week one share the hour, not the teacher.
        $odd = Occupancy::of($settings, $events, $this->context($settings), [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'room-1', 'odd'),
        ]);
        $this->assertSame(0, $odd->clashes($events[1], new Placement('sunday', 9 * 60, 11 * 60, 'room-2', 'even')));
    }

    public function test_the_genetic_search_counts_an_overlap_that_does_not_start_together(): void
    {
        $settings = $this->settings();
        $events = [$this->event(0, 'lama', 120), $this->event(1, 'lama', 120)];
        $rooms = $this->rooms(2);
        $roomById = array_column(array_map(fn (RoomRef $r) => [$r->id, $r], $rooms), 1, 0);
        $grid = TimeGrid::for($settings);
        $ga = new GeneticScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $this->context($settings), 4, 1, 1.0, 0.8, 0.05, 1, 1, $grid);

        // A week of the two, apart; then the second moved by the search's own move.
        $individual = (new \ReflectionMethod($ga, 'individual'))->invoke($ga, [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'room-1'),
            1 => new Placement('sunday', 12 * 60, 14 * 60, 'room-2'),
        ], 0);
        $tryMove = new \ReflectionMethod($ga, 'tryMove');

        // It once counted only lectures starting at the same minute, so it took this one.
        $args = [&$individual, 1, new Placement('sunday', 9 * 60, 11 * 60, 'room-2'), false];
        $this->assertFalse($tryMove->invokeArgs($ga, $args));
        $this->assertSame(12 * 60, $individual['a'][1]->startMin);
        // The moment the first one ends, the teacher is free.
        $args = [&$individual, 1, new Placement('sunday', 10 * 60, 12 * 60, 'room-2'), false];
        $this->assertTrue($tryMove->invokeArgs($ga, $args));
        $this->assertSame(10 * 60, $individual['a'][1]->startMin);
    }

    public function test_the_genetic_search_packs_a_teacher_s_full_day(): void
    {
        // Three teachers, each with exactly as much teaching as two days hold:
        // only lectures back to back, never half an hour apart, will do.
        $settings = $this->settings(['day_end' => '16:00']);
        $events = [];
        foreach (range(0, 23) as $i) {
            $events[] = $this->event($i, 'teacher-'.($i % 3), 120);
        }
        $rooms = $this->rooms(8);
        $roomById = array_column(array_map(fn (RoomRef $r) => [$r->id, $r], $rooms), 1, 0);
        $grid = TimeGrid::for($settings);

        $ga = new GeneticScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $this->context($settings), 24, 40, 6.0, 0.8, 0.05, 2, 7, $grid);
        $result = $ga->solve();

        $this->assertSame(0, $result['hard_violations'], implode('; ', array_slice($result['hard_errors'], 0, 5)));
    }

    public function test_the_repair_mends_a_teacher_in_two_places(): void
    {
        $settings = $this->settings();
        $events = [$this->event(0, 'lama', 120), $this->event(1, 'lama', 120), $this->event(2, 'basem', 90)];
        $rooms = $this->rooms(2);
        $roomById = array_column(array_map(fn (RoomRef $r) => [$r->id, $r], $rooms), 1, 0);
        $ctx = $this->context($settings);
        $pools = CandidatePools::build($settings, $events, $rooms, TimeGrid::for($settings), $ctx);
        $repair = new ConflictRepair($settings, $events, $roomById, $ctx, $pools, new SeededRandom(3));

        $week = [
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'room-1'),
            1 => new Placement('sunday', 9 * 60, 11 * 60, 'room-2'),
            2 => new Placement('sunday', 8 * 60 + 30, 10 * 60, 'room-1'),
        ];
        $this->assertGreaterThan(0, $repair->evaluate($week)['count']);

        $mended = $repair->resolve($week, microtime(true) + 5);

        $this->assertSame(0, $mended['hard']);
        $this->assertSame(0, (new HardConstraintValidator)->evaluate($mended['assignments'], $events, $settings, $roomById, $ctx)['count']);
        $this->assertCount(3, $mended['assignments']);
    }

    public function test_the_hybrid_builds_a_clean_week_and_shows_its_way_there(): void
    {
        $settings = $this->settings();
        $events = [];
        foreach (range(0, 15) as $i) {
            // Four teachers, two sections each sharing their students, a lab now and then.
            $events[] = $this->event($i, 'teacher-'.($i % 4), $i % 3 === 0 ? 120 : 90, 'section-'.intdiv($i, 2), 25, $i % 5 === 0);
        }
        $rooms = [...$this->rooms(3), new RoomRef('lab-1', 30, true)];
        $roomById = array_column(array_map(fn (RoomRef $r) => [$r->id, $r], $rooms), 1, 0);
        $grid = TimeGrid::for($settings);
        $ctx = $this->context($settings);

        $hybrid = new HybridScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 6.0, 5, $grid);
        $result = $hybrid->solve();

        $this->assertSame([], $result['unplaced']);
        $this->assertSame(0, $result['hard_violations'], implode('; ', $result['hard_errors']));
        $this->assertCount(16, $result['assignments']);
        $this->assertSame(['build', 'repair', 'polish'], array_keys($result['phases']));
        $this->assertNotEmpty($result['trajectory']);
        $last = end($result['trajectory']);
        $this->assertSame(0, $last['hard']);
    }

    public function test_what_does_not_fit_is_listed_and_the_rest_is_kept(): void
    {
        // One room, one morning of four hours, three two-hour lectures: two fit.
        $settings = $this->settings(['study_days' => ['sunday' => true], 'day_end' => '12:00']);
        $events = [$this->event(0, 'a', 120), $this->event(1, 'b', 120), $this->event(2, 'c', 120)];
        $rooms = $this->rooms(1);
        $roomById = ['room-1' => $rooms[0]];
        $grid = TimeGrid::for($settings);
        $ctx = $this->context($settings);

        $result = (new HybridScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 4.0, 9, $grid))->solve();

        $this->assertCount(1, $result['unplaced']);
        $this->assertCount(2, $result['assignments']);
        $this->assertSame(0, $result['hard_violations']);

        // And it says why: the room is taken whenever the lecture could go.
        $left = $result['unplaced'][0];
        $pool = CandidatePools::forEvent($settings, $events[$left], $rooms, $grid, $ctx);
        $why = FeasibilityReport::whyUnplaced($events[$left], $pool, $events, $result['assignments'], $settings, $rooms, $ctx, $grid);
        $this->assertSame('rooms_busy', $why[0]);
    }

    public function test_the_report_names_what_the_week_cannot_hold(): void
    {
        // A morning of six hours; one teacher asked for seven; a lab with no lab.
        $settings = $this->settings(['study_days' => ['sunday' => true]]);
        $events = [
            $this->event(0, 'lama', 180),
            $this->event(1, 'lama', 120),
            $this->event(2, 'lama', 120),
            $this->event(3, 'basem', 60, lab: true),
        ];
        $rooms = $this->rooms(3);
        $grid = TimeGrid::for($settings);
        $ctx = $this->context($settings, [], ['lama' => ['max' => 6]]);
        $pools = CandidatePools::build($settings, $events, $rooms, $grid, $ctx);

        $issues = FeasibilityReport::issues($settings, $events, $rooms, $ctx, $grid, $pools);
        $codes = array_column($issues, 'code');

        $this->assertContains('teacher_time', $codes);
        $this->assertContains('teacher_contract', $codes);
        $this->assertContains('nowhere', $codes);
        $time = $issues[array_search('teacher_time', $codes, true)];
        $this->assertSame(['lama', 420, 360], [$time['teacher_id'], $time['need'], $time['have']]);

        $why = FeasibilityReport::whyUnplaced($events[3], $pools[3], $events, [], $settings, $rooms, $ctx, $grid);
        $this->assertSame(['no_lab'], $why);
    }

    public function test_the_report_proves_when_no_complete_week_exists(): void
    {
        // One day of six hours, one teacher, three three-hour lectures: two
        // fit, three never will, however the rooms are chosen.
        $settings = $this->settings(['study_days' => ['sunday' => true]]);
        $events = [$this->event(0, 'lama', 180), $this->event(1, 'lama', 180), $this->event(2, 'lama', 180)];
        $rooms = $this->rooms(3);
        $grid = TimeGrid::for($settings);
        $ctx = $this->context($settings);
        $pools = CandidatePools::build($settings, $events, $rooms, $grid, $ctx);

        $this->assertFalse(FeasibilityReport::teachingTimesFit($settings, $events, $pools));
        $this->assertContains('no_complete_week', array_column(FeasibilityReport::issues($settings, $events, $rooms, $ctx, $grid, $pools), 'code'));

        // Two of them fit, and the check finds the times.
        $two = [$events[0], $events[1]];
        $this->assertTrue(FeasibilityReport::teachingTimesFit($settings, $two, CandidatePools::build($settings, $two, $rooms, $grid, $ctx)));
    }
}
