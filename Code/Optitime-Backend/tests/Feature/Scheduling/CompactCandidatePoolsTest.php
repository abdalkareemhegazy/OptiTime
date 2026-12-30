<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\CandidatePool;
use App\Scheduling\CandidatePools;
use App\Scheduling\FeasibilityReport;
use App\Scheduling\GenerationCancelled;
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
use App\Support\Scheduling\WeekPattern;
use PHPUnit\Framework\TestCase;

/**
 * The places a lecture could go, held compactly; and the checks made faster
 * for a term's thousands of lectures, each giving the answer it gave before.
 *
 * A faculty's lectures had 3.7 million places, held as an object each — 600
 * MB, built twice per run — and the generation ran out of memory before it
 * placed a lecture. The hard check set every lecture against every other
 * running at the same time, 160 ms a week, which left the hybrid's polish 440
 * moves in fifty seconds.
 */
class CompactCandidatePoolsTest extends TestCase
{
    private function settings(array $overrides = [], array $moreHard = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray($overrides + [
            'study_days' => ['sunday' => true, 'monday' => true, 'tuesday' => true],
            'day_start' => '08:00',
            'day_end' => '14:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => $moreHard + [
                'no_room_overlap' => ['enabled' => true],
                'no_instructor_overlap' => ['enabled' => true],
                'no_section_overlap' => ['enabled' => true],
                'room_capacity' => ['enabled' => true],
                'lab_for_lab' => ['enabled' => true],
                'working_hours' => ['enabled' => true],
                'instructor_availability' => ['enabled' => true],
                'room_status_available' => ['enabled' => true],
            ],
            'soft_constraints' => [],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 0,
        ]);
    }

    private function event(int $index, string $teacher, int $minutes, string $section, int $seats, bool $lab, array $others = [], string $course = ''): PlacementEvent
    {
        return new PlacementEvent(
            index: $index,
            rowId: null,
            courseId: $course !== '' ? $course : 'course-'.$index,
            courseSectionId: $section,
            instructorId: $teacher,
            courseOfferingId: 'offering-'.$index,
            sectionInstructorId: 'si-'.$index,
            enrollment: $seats,
            requiresLab: $lab,
            courseCode: 'C'.$index,
            courseName: 'Course '.$index,
            durationMinutes: $minutes,
            coInstructorIds: $others,
        );
    }

    /**
     * The places as the builder made them before: one object per start and
     * room, the open ones only when there are any.
     *
     * @param  list<RoomRef>  $rooms
     * @return list<array{0:string,1:int,2:int,3:string}>
     */
    private function legacyPlaces(ScheduleSettings $settings, PlacementEvent $event, array $rooms, TimeGrid $grid, SchedulingContext $ctx): array
    {
        $suitable = array_values(array_filter($rooms, fn (RoomRef $room) => CandidatePools::roomSuits($settings, $event, $room)));
        $pool = [];
        $open = [];
        $checkAvailability = $settings->isHardEnabled('instructor_availability');
        foreach ($grid->cellsFor($event->duration($settings)) as $cell) {
            foreach ($suitable as $room) {
                $placement = Placement::fromGridCell($cell, $room->id);
                if ($ctx->roomTakenElsewhere($placement)) {
                    continue;
                }
                $pool[] = $placement;
                if ($checkAvailability && CandidatePools::teachersFree($event, $placement, $ctx)) {
                    $open[] = $placement;
                }
            }
        }
        $chosen = $checkAvailability && $open !== [] ? $open : $pool;

        return array_map(fn (Placement $p) => [$p->day, $p->startMin, $p->endMin, $p->roomId], $chosen);
    }

    /** @return list<array{0:string,1:int,2:int,3:string}> */
    private function places(CandidatePool $pool): array
    {
        return array_map(fn (Placement $p) => [$p->day, $p->startMin, $p->endMin, $p->roomId], $pool->all());
    }

    /**
     * A random term in small: teachers with closed times, rooms of several
     * sizes (one out of service, two labs), some rooms held by another
     * faculty's timetable, and lectures of several lengths.
     *
     * @return array{0: list<PlacementEvent>, 1: list<RoomRef>, 2: SchedulingContext}
     */
    private function term(ScheduleSettings $settings, int $seed, int $lectures = 40): array
    {
        mt_srand($seed);
        $days = ['sunday', 'monday', 'tuesday'];
        $rooms = [];
        foreach (range(1, 9) as $i) {
            $rooms[] = new RoomRef('room-'.$i, [20, 30, 40, 60][$i % 4], $i >= 8, $i === 5 ? 'maintenance' : 'available');
        }
        $closed = [];
        foreach (range(1, 6) as $t) {
            for ($k = mt_rand(0, 3); $k > 0; $k--) {
                $start = 480 + 30 * mt_rand(0, 10);
                $closed['t'.$t][] = ['day' => $days[mt_rand(0, 2)], 'startMin' => $start, 'endMin' => $start + 30 * mt_rand(1, 4)];
            }
        }
        $busy = [];
        foreach (['room-2', 'room-6'] as $roomId) {
            foreach (range(1, mt_rand(1, 4)) as $k) {
                $start = 480 + 30 * mt_rand(0, 10);
                $busy[$roomId][] = ['day' => $days[mt_rand(0, 2)], 'startMin' => $start, 'endMin' => $start + 60];
            }
        }
        $events = [];
        for ($i = 0; $i < $lectures; $i++) {
            $events[] = $this->event(
                $i,
                't'.mt_rand(1, 6),
                [60, 90, 120, 180][mt_rand(0, 3)],
                'section-'.mt_rand(1, 15),
                [15, 24, 35, 50][mt_rand(0, 3)],
                mt_rand(0, 4) === 0,
                mt_rand(0, 3) === 0 ? ['t'.mt_rand(1, 6)] : [],
                'course-'.mt_rand(1, 8),
            );
        }
        $ctx = new SchedulingContext([], [], $closed, [], [], TimeGrid::for($settings), null, $busy);

        return [$events, $rooms, $ctx];
    }

    public function test_the_pools_hold_the_places_the_engines_always_had(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        foreach ([3, 17, 42] as $seed) {
            [$events, $rooms, $ctx] = $this->term($settings, $seed);
            $pools = CandidatePools::build($settings, $events, $rooms, $grid, $ctx);
            foreach ($events as $event) {
                $expected = $this->legacyPlaces($settings, $event, $rooms, $grid, $ctx);
                $pool = $pools[$event->index];
                $this->assertSame($expected, $this->places($pool), "seed {$seed}, lecture {$event->index}");
                $this->assertCount(count($expected), $pool);
                $this->assertSame($expected === [], $pool->isEmpty());
                // Any place, by its number in the list.
                foreach ([0, intdiv(count($expected), 2), count($expected) - 1] as $k) {
                    if ($k >= 0 && $k < count($expected)) {
                        $at = $pool->at($k);
                        $this->assertSame($expected[$k], [$at->day, $at->startMin, $at->endMin, $at->roomId]);
                    }
                }
                // And one lecture's pool, built alone, is the same.
                $this->assertSame($expected, $this->places(CandidatePools::forEvent($settings, $event, $rooms, $grid, $ctx)));
            }
        }
    }

    public function test_a_lecture_is_offered_its_own_college_s_rooms_and_the_shared_ones(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        $rooms = [
            new RoomRef('inf-1', 40, false, 'available', 'informatics'),
            new RoomRef('bus-1', 40, false, 'available', 'business'),
            new RoomRef('shared-1', 40, false, 'available', null),
        ];
        $informatics = new PlacementEvent(0, null, 'c-0', 's-0', 'a', 'o-0', 'si-0', 30, false, 'SE101', 'Calculus', null, null, 120, 'informatics');
        $business = new PlacementEvent(1, null, 'c-1', 's-1', 'b', 'o-1', 'si-1', 30, false, 'ACC101', 'Accounting', null, null, 120, 'business');
        $anywhere = new PlacementEvent(2, null, 'c-2', 's-2', 'c', 'o-2', 'si-2', 30, false, 'X100', 'Unknown', null, null, 120, null);
        $pools = CandidatePools::build($settings, [$informatics, $business, $anywhere], $rooms, $grid, SchedulingContext::empty());

        $roomsOf = fn (CandidatePool $pool) => array_values(array_unique(array_map(fn (Placement $p) => $p->roomId, $pool->all())));
        $this->assertSame(['inf-1', 'shared-1'], $roomsOf($pools[0]));
        $this->assertSame(['bus-1', 'shared-1'], $roomsOf($pools[1]));
        // A lecture whose college is not known keeps every room, as before.
        $this->assertSame(['inf-1', 'bus-1', 'shared-1'], $roomsOf($pools[2]));
    }

    public function test_a_place_is_one_object_however_many_lectures_could_use_it(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        $rooms = [new RoomRef('room-1', 40, false), new RoomRef('room-2', 40, false)];
        $events = [$this->event(0, 'a', 120, 's1', 30, false), $this->event(1, 'b', 120, 's2', 30, false)];
        $pools = CandidatePools::build($settings, $events, $rooms, $grid, SchedulingContext::empty());

        $this->assertSame($pools[0]->at(3), $pools[1]->at(3));
        $this->assertSame($pools[0]->at(3), $pools[0]->at(3));
        $this->assertNotSame($pools[0]->at(2), $pools[0]->at(3));
        $this->expectException(\OutOfRangeException::class);
        $pools[0]->at(count($pools[0]));
    }

    public function test_a_term_s_places_take_megabytes_not_gigabytes(): void
    {
        $settings = $this->settings([
            'study_days' => ['sunday' => true, 'monday' => true, 'tuesday' => true, 'wednesday' => true, 'thursday' => true],
            'day_end' => '17:00',
        ]);
        $grid = TimeGrid::for($settings);
        $rooms = array_map(fn (int $i) => new RoomRef('room-'.$i, 40 + $i % 20, $i % 10 === 0), range(1, 150));
        $events = [];
        for ($i = 0; $i < 3000; $i++) {
            $events[] = $this->event($i, 'teacher-'.($i % 600), [120, 180][$i % 2], 'section-'.$i, 40, $i % 10 === 0, [], 'course-'.($i % 400));
        }

        gc_collect_cycles();
        $before = memory_get_usage();
        $pools = CandidatePools::build($settings, $events, $rooms, $grid, SchedulingContext::empty());
        $used = memory_get_usage() - $before;
        $places = array_sum(array_map('count', $pools));

        // Some 20 million places: as objects, three gigabytes.
        $this->assertGreaterThan(15_000_000, $places);
        $this->assertLessThan(48 * 1024 * 1024, $used, 'held in '.round($used / 1048576).' MB');
    }

    public function test_the_hybrid_weighs_a_start_once_and_finds_the_places_weighing_each_would(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        foreach ([5, 23] as $seed) {
            [$events, $rooms, $ctx] = $this->term($settings, $seed, 60);
            $pools = CandidatePools::build($settings, $events, $rooms, $grid, $ctx);
            $roomById = array_column(array_map(fn (RoomRef $r) => [$r->id, $r], $rooms), 1, 0);
            $hybrid = new HybridScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 1.0, $seed, $grid, $pools);
            (new \ReflectionProperty(HybridScheduler::class, 'pools'))->setValue($hybrid, $pools);
            $least = new \ReflectionMethod(HybridScheduler::class, 'leastClashing');

            // Half the term placed at random; each of the rest weighed against it.
            $rng = new SeededRandom($seed);
            $week = [];
            foreach (array_slice($events, 0, 30) as $event) {
                if (! $pools[$event->index]->isEmpty()) {
                    $week[$event->index] = $pools[$event->index]->at($rng->nextInt(0, count($pools[$event->index]) - 1));
                }
            }
            $occupancy = Occupancy::of($settings, $events, $ctx, $week);
            foreach (array_slice($events, 30) as $event) {
                if ($pools[$event->index]->isEmpty()) {
                    continue;
                }
                $fewest = PHP_INT_MAX;
                $expected = [];
                foreach ($pools[$event->index] as $candidate) {
                    $clashes = $occupancy->clashes($event, $candidate);
                    if ($clashes < $fewest) {
                        [$fewest, $expected] = [$clashes, [$candidate]];
                    } elseif ($clashes === $fewest) {
                        $expected[] = $candidate;
                    }
                }
                $this->assertSame($expected, $least->invoke($hybrid, $event, $occupancy), "seed {$seed}, lecture {$event->index}");
            }
        }
    }

    public function test_a_clash_is_its_room_part_and_its_time_part(): void
    {
        $settings = $this->settings(['gap_minutes' => 10], ['room_turnaround' => ['enabled' => true]]);
        [$events, $rooms, $ctx] = $this->term($settings, 9, 50);
        $pools = CandidatePools::build($settings, $events, $rooms, TimeGrid::for($settings), $ctx);
        $rng = new SeededRandom(9);
        $week = [];
        foreach (array_slice($events, 0, 35) as $event) {
            if (! $pools[$event->index]->isEmpty()) {
                $week[$event->index] = $pools[$event->index]->at($rng->nextInt(0, count($pools[$event->index]) - 1));
            }
        }
        $occupancy = Occupancy::of($settings, $events, $ctx, $week);
        foreach (array_slice($events, 35) as $event) {
            foreach ($pools[$event->index] as $k => $candidate) {
                if ($k % 7 !== 0) {
                    continue;
                }
                $kinds = $occupancy->clashKinds($event, $candidate);
                $this->assertSame(array_sum($kinds), $occupancy->clashes($event, $candidate));
                $this->assertSame($kinds['room'], $occupancy->roomClashes($event, $candidate));
                $this->assertSame(array_sum($kinds) - $kinds['room'], $occupancy->timeClashes($event, $candidate));
            }
        }
    }

    public function test_the_hard_check_finds_what_setting_every_pair_side_by_side_finds(): void
    {
        $settings = ScheduleSettings::fromArray(['hard_constraints' => [
            'no_instructor_overlap' => ['enabled' => true],
            'no_room_overlap' => ['enabled' => true],
            'no_section_overlap' => ['enabled' => true],
        ]]);
        $rooms = ['r1' => new RoomRef('r1', 40, false), 'r2' => new RoomRef('r2', 40, false), 'r3' => new RoomRef('r3', 40, false)];
        $validator = new HardConstraintValidator;
        mt_srand(7);

        for ($round = 0; $round < 40; $round++) {
            $events = [];
            $week = [];
            for ($i = 0; $i < 30; $i++) {
                // Some lectures taught by two, some held in odd or even weeks only.
                $events[] = $this->event($i, 'i'.mt_rand(0, 4), 60, 's'.mt_rand(0, 7), 10, false, mt_rand(0, 2) === 0 ? ['i'.mt_rand(0, 4)] : []);
                $start = 480 + 30 * mt_rand(0, 10);
                $week[$i] = new Placement(['sunday', 'monday'][mt_rand(0, 1)], $start, $start + 30 * mt_rand(1, 3), 'r'.mt_rand(1, 3), WeekPattern::ALL[mt_rand(0, 2)]);
            }

            $errors = [];
            $named = [];
            for ($i = 0; $i < 30; $i++) {
                for ($j = $i + 1; $j < 30; $j++) {
                    [$a, $b] = [$week[$i], $week[$j]];
                    if ($a->day !== $b->day || ! ($a->startMin < $b->endMin && $b->startMin < $a->endMin) || ! WeekPattern::overlaps($a->weeks, $b->weeks)) {
                        continue;
                    }
                    $shared = [
                        'Instructor' => array_intersect($events[$i]->teacherIds(), $events[$j]->teacherIds()) !== [],
                        'Room' => $a->roomId === $b->roomId,
                        'Section' => $events[$i]->courseSectionId === $events[$j]->courseSectionId,
                    ];
                    foreach ($shared as $what => $yes) {
                        if ($yes) {
                            $errors[] = "{$what} overlap between event indexes {$i} and {$j}";
                            $key = 'no_'.($what === 'Instructor' ? 'instructor' : strtolower($what)).'_overlap';
                            $named[$key][$i] = true;
                            $named[$key][$j] = true;
                        }
                    }
                }
            }

            // The week's other rules (its hours, on by default) say their own
            // piece first; the overlaps are compared, word for word and in order.
            $result = $validator->evaluate($week, $events, $settings, $rooms, SchedulingContext::empty());
            $overlaps = array_values(array_filter($result['errors'], fn (string $e) => str_contains($e, ' overlap between ')));
            $this->assertSame($errors, $overlaps, "round {$round}");
            foreach (['no_instructor_overlap', 'no_room_overlap', 'no_section_overlap'] as $key) {
                $this->assertSame(array_keys($named[$key] ?? []), $result['event_indexes'][$key] ?? [], "round {$round}: {$key}");
            }
        }
    }

    public function test_the_teaching_times_check_answers_as_trying_every_week_does(): void
    {
        $settings = $this->settings(['day_end' => '11:00', 'step_minutes' => 60, 'max_daily_lectures' => 2], ['max_daily_lectures' => ['enabled' => true]]);
        $grid = TimeGrid::for($settings);
        $rooms = [new RoomRef('room-1', 60, false), new RoomRef('lab-1', 60, true)];
        mt_srand(11);

        for ($round = 0; $round < 30; $round++) {
            $events = [];
            for ($i = 0; $i < 5; $i++) {
                $events[] = $this->event($i, 't'.mt_rand(1, 2), [60, 120][mt_rand(0, 1)], 's'.mt_rand(1, 3), 20, false, mt_rand(0, 3) === 0 ? ['t3'] : []);
            }
            $pools = CandidatePools::build($settings, $events, $rooms, $grid, SchedulingContext::empty());
            $starts = array_map(fn (CandidatePool $pool) => $pool->cells(), $pools);

            // Every combination of starts: two neighbours (the same section or
            // a teacher in common) may not overlap, nor a teacher teach more
            // than two a day.
            $fits = false;
            $pick = array_fill(0, 5, 0);
            while (true) {
                $ok = true;
                $daily = [];
                for ($a = 0; $a < 5 && $ok; $a++) {
                    $ca = $starts[$a][$pick[$a]];
                    foreach ($events[$a]->teacherIds() as $t) {
                        $daily[$t.'|'.$ca->day] = ($daily[$t.'|'.$ca->day] ?? 0) + 1;
                        $ok = $ok && $daily[$t.'|'.$ca->day] <= 2;
                    }
                    for ($b = $a + 1; $b < 5 && $ok; $b++) {
                        $cb = $starts[$b][$pick[$b]];
                        $near = $events[$a]->courseSectionId === $events[$b]->courseSectionId
                            || array_intersect($events[$a]->teacherIds(), $events[$b]->teacherIds()) !== [];
                        $ok = ! ($near && $ca->day === $cb->day && $ca->startMin < $cb->endMin && $cb->startMin < $ca->endMin);
                    }
                }
                if ($ok) {
                    $fits = true;
                    break;
                }
                $k = 0;
                while ($k < 5 && ++$pick[$k] >= count($starts[$k])) {
                    $pick[$k++] = 0;
                }
                if ($k === 5) {
                    break;
                }
            }

            $this->assertSame($fits, FeasibilityReport::teachingTimesFit($settings, $events, $pools, 10.0), "round {$round}");
        }
    }

    public function test_every_engine_stops_when_its_run_is_no_longer_wanted(): void
    {
        $settings = $this->settings();
        $grid = TimeGrid::for($settings);
        [$events, $rooms, $ctx] = $this->term($settings, 4, 30);
        $roomById = array_column(array_map(fn (RoomRef $r) => [$r->id, $r], $rooms), 1, 0);
        $stop = function (float $fraction): void {
            throw new GenerationCancelled('stopped');
        };

        $hybrid = new HybridScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 5.0, 1, $grid);
        $hybrid->setProgressReporter($stop);
        try {
            $hybrid->solve();
            $this->fail('the hybrid ran on');
        } catch (GenerationCancelled) {
            $this->addToAssertionCount(1);
        }

        $genetic = new GeneticScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 20, 10, 5.0, 0.8, 0.05, 2, 1, $grid);
        $genetic->setProgressReporter($stop);
        try {
            $genetic->solve();
            $this->fail('the genetic search ran on');
        } catch (GenerationCancelled) {
            $this->addToAssertionCount(1);
        }
    }
}
