<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\BacktrackingScheduler;
use App\Scheduling\CandidatePools;
use App\Scheduling\ConflictRepair;
use App\Scheduling\ConstraintCatalogue;
use App\Scheduling\GeneticScheduler;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\HybridScheduler;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\Relaxation;
use App\Scheduling\RoomRef;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\SchedulingContext;
use App\Scheduling\SeededRandom;
use App\Scheduling\SoftConstraintScorer;
use App\Scheduling\SoftLedger;
use App\Scheduling\TimeGrid;
use PHPUnit\Framework\TestCase;

/**
 * A hard rule let bend for one run (Phase 6, step 7): the engines may break
 * it, at a price heavier than any week of wishes, so they break it only where
 * nothing else will do; the week says where it bent, and taking those
 * lectures off leaves a week that keeps every rule again. The rules that keep
 * a teacher, a room or a section in one place at a time never bend.
 */
class RelaxationTest extends TestCase
{
    private const WALLS = ['no_room_overlap', 'no_instructor_overlap', 'no_section_overlap', 'room_capacity', 'lab_for_lab', 'working_hours', 'instructor_availability'];

    private function settings(array $hard = [], array $overrides = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray($overrides + [
            'study_days' => ['sunday' => true],
            'day_start' => '08:00',
            'day_end' => '14:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => array_fill_keys(array_merge(self::WALLS, $hard), ['enabled' => true]),
            'soft_constraints' => ['morning_preference' => ['enabled' => true, 'weight' => 1]],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 2,
        ]);
    }

    private function event(int $index, string $teacher, int $minutes, int $seats = 30, bool $lab = false): PlacementEvent
    {
        return new PlacementEvent(
            index: $index,
            rowId: null,
            courseId: 'course-'.$index,
            courseSectionId: 'section-'.$index,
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

    /**
     * The week a run would build, with the rule let bend or not: the hybrid's
     * answer, and what bent.
     *
     * @param  array<int, PlacementEvent>  $events
     * @param  list<RoomRef>  $rooms
     * @return array{result: array<string, mixed>, bends: array<int, array<string, mixed>>, ctx: SchedulingContext, roomById: array<string, RoomRef>}
     */
    private function solve(ScheduleSettings $plain, ?string $relax, array $events, array $rooms, array $closed = [], string $engine = 'hybrid'): array
    {
        $settings = $plain->withRelaxed($relax);
        $grid = TimeGrid::for($settings);
        $roomById = [];
        foreach ($rooms as $room) {
            $roomById[$room->id] = $room;
        }
        $ctx = new SchedulingContext([], [], $closed, [], [], $grid);
        $relaxation = Relaxation::of($settings->relaxedRule(), $plain, $roomById, $ctx);
        $ctx = $ctx->withRelaxation($relaxation);

        $solver = match ($engine) {
            'genetic' => new GeneticScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 16, 30, 4.0, 0.8, 0.05, 2, 5, $grid),
            'backtracking' => new BacktrackingScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 20_000, 4.0, 200_000, [], $grid),
            default => new HybridScheduler($settings, $events, $grid->steps(), $rooms, $roomById, $ctx, 4.0, 9, $grid),
        };
        $result = $solver->solve();

        return [
            'result' => $result,
            'bends' => $relaxation?->bends($result['assignments'] ?? [], $events) ?? [],
            'ctx' => $ctx,
            'roomById' => $roomById,
        ];
    }

    /** The rules a week breaks when nothing is let bend. */
    private function plainBreaks(ScheduleSettings $plain, array $assignments, array $events, array $roomById, array $closed = []): array
    {
        $ctx = new SchedulingContext([], [], $closed, [], [], TimeGrid::for($plain));

        return (new HardConstraintValidator)->evaluate($assignments, $events, $plain, $roomById, $ctx)['by_constraint'];
    }

    public function test_a_teacher_with_too_few_open_hours_is_placed_where_the_rule_bends_least(): void
    {
        // Six hours on Sunday; the teacher is closed until noon and has two two-hour lectures.
        $plain = $this->settings();
        $events = [$this->event(0, 'lama', 120), $this->event(1, 'lama', 120)];
        $rooms = [new RoomRef('room-1', 40, false), new RoomRef('room-2', 40, false)];
        $closed = ['lama' => [['day' => 'sunday', 'startMin' => 8 * 60, 'endMin' => 12 * 60]]];

        $kept = $this->solve($plain, null, $events, $rooms, $closed);
        $this->assertCount(1, $kept['result']['unplaced'], 'without bending, one of the two waits');

        foreach (['hybrid', 'genetic', 'backtracking'] as $engine) {
            $bent = $this->solve($plain, 'instructor_availability', $events, $rooms, $closed, $engine);
            $week = $bent['result']['assignments'];
            $this->assertCount(2, $week, $engine);
            $this->assertSame(0, (int) ($bent['result']['hard_violations'] ?? 0), $engine);
            // Once, not twice: the noon start goes to one of them.
            $this->assertCount(1, $bent['bends'], $engine);
            $this->assertSame(['teachers' => ['lama']], array_values($bent['bends'])[0]);
            $this->assertSame(['instructor_availability' => 1], $this->plainBreaks($plain, $week, $events, $bent['roomById'], $closed), $engine);
            // Taken off, the week keeps every rule.
            $this->assertSame([], $this->plainBreaks($plain, array_diff_key($week, $bent['bends']), $events, $bent['roomById'], $closed), $engine);
        }
    }

    public function test_a_teachers_day_past_its_limit_bends_by_one_lecture(): void
    {
        $plain = $this->settings(['max_daily_lectures']);
        $events = [$this->event(0, 'basem', 60), $this->event(1, 'basem', 60), $this->event(2, 'basem', 60)];
        $rooms = [new RoomRef('room-1', 40, false)];

        $this->assertCount(1, $this->solve($plain, null, $events, $rooms)['result']['unplaced']);

        $bent = $this->solve($plain, 'max_daily_lectures', $events, $rooms);
        $this->assertSame([], $bent['result']['unplaced']);
        $this->assertCount(1, $bent['bends']);
        $this->assertSame(['teacher' => 'basem', 'day' => 'sunday', 'count' => 3, 'max' => 2], array_values($bent['bends'])[0]);
        $this->assertSame([], $this->plainBreaks($plain, array_diff_key($bent['result']['assignments'], $bent['bends']), $events, $bent['roomById']));
    }

    public function test_seats_run_short_in_the_nearest_room_and_never_by_more_than_a_quarter(): void
    {
        $plain = $this->settings();
        // Fifty students: the 45-seat room is a bend, the 30-seat one is no answer. Seventy fit nowhere.
        $events = [$this->event(0, 'lama', 90, 50), $this->event(1, 'samer', 90, 70)];
        $rooms = [new RoomRef('room-45', 45, false), new RoomRef('room-30', 30, false)];

        $bent = $this->solve($plain, 'room_capacity', $events, $rooms);
        $this->assertSame([1], $bent['result']['unplaced']);
        $this->assertSame('room-45', $bent['result']['assignments'][0]->roomId);
        $this->assertSame([0 => ['enrollment' => 50, 'capacity' => 45]], $bent['bends']);
    }

    public function test_a_lab_lecture_goes_to_a_classroom_when_the_rule_bends(): void
    {
        $plain = $this->settings();
        $events = [$this->event(0, 'lama', 120, 24, true), $this->event(1, 'samer', 60)];
        $rooms = [new RoomRef('room-1', 40, false)];

        $this->assertSame([0], $this->solve($plain, null, $events, $rooms)['result']['unplaced']);
        $bent = $this->solve($plain, 'lab_for_lab', $events, $rooms);
        $this->assertSame([], $bent['result']['unplaced']);
        $this->assertSame([0 => ['room_is_lab' => false]], $bent['bends']);
    }

    public function test_a_room_used_again_too_soon_bends_once(): void
    {
        // Three hours, one room that needs half an hour between lectures, two of an hour and a half.
        $plain = $this->settings(['room_turnaround'], ['day_end' => '11:00', 'gap_minutes' => 30]);
        $events = [$this->event(0, 'lama', 90), $this->event(1, 'samer', 90)];
        $rooms = [new RoomRef('room-1', 40, false)];

        $this->assertCount(1, $this->solve($plain, null, $events, $rooms)['result']['unplaced']);
        $bent = $this->solve($plain, 'room_turnaround', $events, $rooms);
        $this->assertSame([], $bent['result']['unplaced']);
        $this->assertCount(1, $bent['bends']);
        $this->assertSame(['gap' => 0, 'needed' => 30], array_values($bent['bends'])[0]);
        $this->assertSame([], $this->plainBreaks($plain, array_diff_key($bent['result']['assignments'], $bent['bends']), $events, $bent['roomById']));
    }

    public function test_a_bend_a_free_place_could_spare_is_taken_off_whatever_built_the_week(): void
    {
        // One two-hour start on Sunday, a lab and a classroom.
        $plain = $this->settings([], ['day_end' => '10:00']);
        $settings = $plain->withRelaxed('lab_for_lab');
        $grid = TimeGrid::for($settings);
        $rooms = [new RoomRef('lab-1', 30, true), new RoomRef('room-1', 40, false)];
        $roomById = ['lab-1' => $rooms[0], 'room-1' => $rooms[1]];
        $base = new SchedulingContext([], [], [], [], [], $grid);
        $ctx = $base->withRelaxation(Relaxation::of('lab_for_lab', $plain, $roomById, $base));
        $repair = fn (array $events) => new ConflictRepair($settings, $events, $roomById, $ctx, CandidatePools::build($settings, $events, $rooms, $grid, $ctx), new SeededRandom(3));

        // The lab is free: the lab lecture goes there.
        $alone = [$this->event(0, 'lama', 120, 24, true)];
        $done = $repair($alone)->unbend([0 => new Placement('sunday', 8 * 60, 10 * 60, 'room-1')], microtime(true) + 5);
        $this->assertSame(1, $done['moved']);
        $this->assertSame('lab-1', $done['assignments'][0]->roomId);

        // A lecture that needs no lab is in it: it moves to the classroom, and the lab lecture takes the lab.
        $both = [$this->event(0, 'lama', 120, 24, true), $this->event(1, 'samer', 120)];
        $done = $repair($both)->unbend([
            0 => new Placement('sunday', 8 * 60, 10 * 60, 'room-1'),
            1 => new Placement('sunday', 8 * 60, 10 * 60, 'lab-1'),
        ], microtime(true) + 5);
        $this->assertSame(1, $done['moved']);
        $this->assertSame(['lab-1', 'room-1'], [$done['assignments'][0]->roomId, $done['assignments'][1]->roomId]);
        $this->assertSame([], $this->plainBreaks($plain, $done['assignments'], $both, $roomById));
    }

    public function test_only_a_wall_that_may_bend_is_let_bend(): void
    {
        $plain = $this->settings();
        // A teacher, a room or a section in two places never bends.
        $this->assertFalse(ConstraintCatalogue::isRelaxable('no_room_overlap'));
        $this->assertNull($plain->withRelaxed('no_room_overlap')->relaxedRule());
        $this->assertTrue($plain->withRelaxed('no_room_overlap')->isHardEnabled('no_room_overlap'));

        // A rule that is no wall has nothing to bend.
        $off = ScheduleSettings::fromArray(['hard_constraints' => ['lab_for_lab' => ['enabled' => false]]]);
        $this->assertNull($off->withRelaxed('lab_for_lab')->relaxedRule());
        $this->assertNull(Relaxation::of('lab_for_lab', $off, [], SchedulingContext::empty()));
        // Nor does a turnaround of no minutes.
        $this->assertNull($this->settings(['room_turnaround'])->withRelaxed('room_turnaround')->relaxedRule());

        // Let bend, it is no wall for the run, and the settings without it are as they were.
        $bent = $plain->withRelaxed('instructor_availability');
        $this->assertSame('instructor_availability', $bent->relaxedRule());
        $this->assertFalse($bent->isHardEnabled('instructor_availability'));
        $this->assertTrue($bent->isWall('instructor_availability'));
        $this->assertTrue($bent->withRelaxed(null)->isHardEnabled('instructor_availability'));
    }

    public function test_the_ledger_keeps_the_scorers_account_with_each_rule_let_bend(): void
    {
        $plain = $this->settings(['max_daily_lectures', 'capacity_threshold', 'room_turnaround'], [
            'study_days' => ['sunday' => true, 'monday' => true],
            'day_end' => '16:00',
            'gap_minutes' => 30,
            'capacity_threshold' => 0.8,
            'soft_constraints' => [
                'morning_preference' => ['enabled' => true, 'weight' => 1.5],
                'spread_over_day' => ['enabled' => true, 'weight' => 1],
                'instructor_preferences' => ['enabled' => true, 'weight' => 3],
                'max_daily_lectures' => ['enabled' => true, 'weight' => 5],
            ],
        ]);
        $rooms = [
            'room-0' => new RoomRef('room-0', 40, false),
            'room-1' => new RoomRef('room-1', 22, false),
            'room-2' => new RoomRef('room-2', 60, false),
            'room-3' => new RoomRef('room-3', 15, true),
        ];
        $events = [];
        for ($i = 0; $i < 30; $i++) {
            $events[$i] = new PlacementEvent(
                index: $i,
                rowId: null,
                courseId: 'course-'.($i % 6),
                courseSectionId: 'section-'.($i % 10),
                instructorId: 'teacher-'.($i % 4),
                courseOfferingId: 'offering-'.($i % 6),
                sectionInstructorId: 'csi-'.($i % 10),
                enrollment: 14 + ($i * 7) % 40,
                requiresLab: $i % 5 === 0,
                courseCode: 'C'.($i % 6),
                courseName: 'Course',
                durationMinutes: [60, 90, 120][$i % 3],
                coInstructorIds: $i % 7 === 0 ? ['teacher-'.(($i + 1) % 4)] : [],
            );
        }
        $closed = [
            'teacher-1' => [['day' => 'sunday', 'startMin' => 8 * 60, 'endMin' => 11 * 60]],
            'teacher-2' => [['day' => 'monday', 'startMin' => 13 * 60, 'endMin' => 16 * 60]],
        ];
        $scorer = new SoftConstraintScorer;

        foreach (ConstraintCatalogue::relaxableKeys() as $rule) {
            $settings = $plain->withRelaxed($rule);
            $this->assertSame($rule, $settings->relaxedRule(), $rule);
            $grid = TimeGrid::for($settings);
            $cells = $grid->steps();
            $base = new SchedulingContext([], [], $closed, [], [], $grid);
            $ctx = $base->withRelaxation(Relaxation::of($rule, $plain, $rooms, $base));
            $rng = new SeededRandom(41);
            $somewhere = function (PlacementEvent $event) use ($grid, $settings, $rng): Placement {
                $starts = $grid->cellsFor($event->duration($settings));

                return Placement::fromGridCell($starts[$rng->nextInt(0, count($starts) - 1)], 'room-'.$rng->nextInt(0, 3));
            };

            $week = [];
            foreach ($events as $event) {
                $week[$event->index] = $somewhere($event);
            }
            $whole = fn (array $week): float => $scorer->penalty($week, $events, $settings, $rooms, $cells, $ctx);
            $ledger = new SoftLedger($settings, $events, $rooms, $cells, $ctx);
            $this->assertEqualsWithDelta($whole($week), $ledger->load($week), 1e-6, $rule);
            $this->assertGreaterThan(Relaxation::WEIGHT, $ledger->total(), "{$rule}: a crowded week bends it somewhere");

            for ($move = 0; $move < 200; $move++) {
                $index = $rng->nextInt(0, count($events) - 1);
                $to = $somewhere($events[$index]);
                if ($move % 3 === 0) {
                    $to = new Placement($week[$index]->day, $to->startMin, $to->endMin, $to->roomId);
                }
                $after = $week;
                $after[$index] = $to;
                $expected = $whole($after) - $whole($week);
                $this->assertEqualsWithDelta($expected, $ledger->delta($index, $to), 1e-6, "{$rule}, move {$move}");
                $ledger->move($index, $to);
                $week = $after;
                $this->assertEqualsWithDelta($whole($week), $ledger->total(), 1e-6, "{$rule}, after move {$move}");
            }

            // Built one lecture at a time, it adds what the scorer adds.
            $ledger->load([]);
            $built = [];
            foreach ($events as $event) {
                $at = $somewhere($event);
                $before = $whole($built);
                $added = $ledger->place($event->index, $at);
                $built[$event->index] = $at;
                $this->assertEqualsWithDelta($whole($built) - $before, $added, 1e-6, "{$rule}, placing {$event->index}");
            }
        }
    }
}
