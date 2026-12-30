<?php

namespace App\Scheduling;

/**
 * Genetic search over whole weeks, with every child settled by a short local
 * search (a memetic algorithm, the kind that does best at timetabling).
 *
 *  1. The seed. The hardest lectures first, each to the snuggest free room at
 *     the start the soft rules like best among a sample of the free ones —
 *     weighed by the `SoftLedger`, so the week spreads over the day rather
 *     than piling into its first hours — keeping the students the plans send
 *     together apart where it can. What clashes is mended (`ConflictRepair`).
 *  2. The first generation: the seed, shaken by a few moves and settled.
 *  3. Evolution. Parents are picked by tournament; a child is one parent's
 *     week taking the other's for whole teachers at a time, wherever that
 *     fits; it is mutated by a few moves and settled by a short descent.
 *     The best few go on unchanged.
 *  4. Polish. The best week is annealed for what time is left.
 *
 * Every move is to a place that clashes with nothing (`Occupancy`) and that
 * no scoped wall forbids, so a week that kept every hard rule keeps them, and
 * no move adds a meeting of two lectures of one stream. Moves are weighed by
 * what they change (`SoftLedger`), in hundredths of a millisecond, where a
 * whole week's scoring takes fifty: the search that once spent seven minutes
 * on a term's first generation alone now evolves it within its time.
 */
final class GeneticScheduler implements TimetableEngine
{
    private const DEFAULT_LARGE_EVENT_THRESHOLD = 120;

    private const DEFAULT_VERY_LARGE_EVENT_THRESHOLD = 400;

    private const DEFAULT_HUGE_EVENT_THRESHOLD = 1200;

    private const DEFAULT_EARLY_STOP_STAGNATION_PATIENCE = 4;

    private const DEFAULT_EARLY_STOP_MIN_GENERATIONS = 4;

    private const DEFAULT_EARLY_STOP_LOW_GAIN_PATIENCE = 6;

    /** Share of the time budget kept for polishing the winner. */
    private const POLISH_TIME_SHARE = 0.15;

    /** Share of what is left that mending a seed with clashes may take. */
    private const MEND_SHARE = 0.3;

    /** Free starts weighed by the ledger when the seed places a lecture. */
    private const SEED_SAMPLE = 24;

    /** Tries at a free place before a mutation gives a lecture up. */
    private const MUTATION_TRIES = 6;

    private HardConstraintValidator $hardValidator;

    private SoftConstraintScorer $softScorer;

    private SeededRandom $rng;

    /** @var array<int, GridCell> */
    private array $cells;

    /** @var array<int, RoomRef> */
    private array $rooms;

    /** @var array<int, CandidatePool> */
    private array $candidatePoolByEvent = [];

    /** @var array<int, Placement> Memoised so repeated fallbacks reuse one object. */
    private array $bestEffortByEvent = [];

    /** @var list<int> the lectures a move can take somewhere else */
    private array $movable = [];

    /** @var array<string, list<int>> teacher => their movable lectures, crossed over together */
    private array $byTeacher = [];

    /** @var array<string, list<string>> a start's rooms, snuggest first */
    private array $bySize = [];

    /** @var callable|null fn(float, array): void */
    private $progressReporter = null;

    /**
     * What the run is doing, told with its progress (`TimetableEngine`):
     * seeding, evolving (the generation, the leader's clashes and penalty),
     * polishing (the best penalty yet).
     *
     * @var array{phase: string, hard?: int, best?: float, generation?: int}
     */
    private array $state = ['phase' => 'seed'];

    public function __construct(
        private ScheduleSettings $settings,
        private array $events,
        array $gridCells,
        array $rooms,
        private array $roomById,
        private SchedulingContext $ctx,
        private int $populationSize,
        private int $maxGenerations,
        private float $maxSeconds,
        private float $crossoverRate,
        private float $mutationRate,
        private int $elitism,
        ?int $seed,
        private ?TimeGrid $timeGrid = null,
        /** @var array<int, CandidatePool>|null the places each lecture could go, when the caller has them already */
        ?array $pools = null,
    ) {
        $this->timeGrid ??= TimeGrid::for($settings);
        $this->hardValidator = new HardConstraintValidator;
        $this->softScorer = new SoftConstraintScorer;
        $this->rng = new SeededRandom($seed);
        $this->cells = $gridCells;
        $this->rooms = $rooms;
        // The same places every engine is offered.
        $this->candidatePoolByEvent = $pools ?? CandidatePools::build($settings, $events, $rooms, $this->timeGrid, $ctx);
        foreach ($this->events as $event) {
            if (! $event->isFixed() && count($this->poolOf($event->index)) > 1) {
                $this->movable[] = $event->index;
                $this->byTeacher[$event->instructorId][] = $event->index;
            }
        }
    }

    /** Receives progress as a fraction in [0, 1]. */
    public function setProgressReporter(?callable $reporter): void
    {
        $this->progressReporter = $reporter;
    }

    public function solve(): array
    {
        $startedAt = microtime(true);
        $budget = max(0.05, $this->maxSeconds);
        $deadline = $startedAt + $budget;
        $searchDeadline = $startedAt + $budget * (1 - self::POLISH_TIME_SHARE);
        $eventCount = count($this->events);
        $effectivePopulation = $this->effectivePopulation($eventCount);
        $effectiveGenerations = $this->effectiveGenerations($eventCount);
        $stagnationPatience = $this->stagnationPatience($eventCount);
        $minGenerationsBeforeStop = min(
            $effectiveGenerations,
            max(self::DEFAULT_EARLY_STOP_MIN_GENERATIONS, intdiv($effectiveGenerations, 10))
        );

        // 1. The seed, mended if it clashes.
        $this->state = ['phase' => 'seed'];
        $seed = $this->seedWeek();
        $hard = $this->hardCount($seed);
        if ($hard > 0 && microtime(true) < $searchDeadline) {
            $repair = new ConflictRepair($this->settings, $this->events, $this->roomById, $this->ctx, $this->candidatePoolByEvent, $this->rng);
            $mended = $repair->resolve($seed, microtime(true) + ($searchDeadline - microtime(true)) * self::MEND_SHARE);
            $seed = $mended['assignments'];
            $hard = $mended['hard'];
        }
        $this->state = ['phase' => 'evolve', 'hard' => $hard, 'generation' => 0];
        $this->report(0.15);

        // 2. The first generation: the seed, shaken and settled.
        $first = $this->individual($seed, $hard);
        $population = [$first];
        while (count($population) < $effectivePopulation && microtime(true) < $searchDeadline) {
            $child = $this->copyOf($first);
            $this->mutate($child, $this->shakeMoves(), $searchDeadline);
            $this->improve($child, $this->improveTries(), $searchDeadline);
            $population[] = $this->settled($child);
            $this->report(0.15 + 0.05 * count($population) / $effectivePopulation);
        }

        // 3. Evolution.
        $best = null;
        $gen = 0;
        $stagnation = 0;
        $lowGainStagnation = 0;
        $terminationReason = null;
        $evolutionStart = microtime(true);
        while (true) {
            usort($population, fn (array $a, array $b): int => $this->compare($a, $b));
            $leader = $population[0];
            $improved = $best === null || $this->compare($leader, $best) < 0;
            $material = $best === null || $leader['hard'] < $best['hard']
                || $leader['ledger']->meetings() < $best['ledger']->meetings()
                || ($best['ledger']->total() - $leader['ledger']->total()) > $this->materialSoftGainEpsilon($best['ledger']->total());
            if ($improved) {
                $best = $leader;
            }
            $this->state = ['phase' => 'evolve', 'hard' => $best['hard'], 'best' => round($best['ledger']->total(), 3), 'generation' => $gen];
            $stagnation = $improved ? 0 : $stagnation + 1;
            $lowGainStagnation = $material ? 0 : $lowGainStagnation + 1;

            if ($gen >= $effectiveGenerations) {
                $terminationReason = 'max_generations_reached';
                break;
            }
            if (microtime(true) >= $searchDeadline) {
                $terminationReason = 'max_seconds_exceeded';
                break;
            }
            if ($best['hard'] === 0 && $gen + 1 >= $minGenerationsBeforeStop) {
                if ($stagnation >= $stagnationPatience) {
                    $terminationReason = 'converged_stagnation';
                    break;
                }
                if ($lowGainStagnation >= $this->lowGainPatience($eventCount)) {
                    $terminationReason = 'converged_low_gain';
                    break;
                }
            }

            $next = array_slice($population, 0, max(0, min($this->elitism, count($population))));
            while (count($next) < $effectivePopulation && microtime(true) < $searchDeadline) {
                $mother = $this->tournamentPick($population);
                $father = $this->tournamentPick($population);
                $child = $this->rng->nextFloat() < $this->crossoverRate
                    ? $this->crossover($mother, $father, $searchDeadline)
                    : $this->copyOf($mother);
                $this->mutate($child, $this->mutationMoves(), $searchDeadline);
                $this->improve($child, $this->improveTries(), $searchDeadline);
                $next[] = $this->settled($child);
            }
            if (count($next) < 2 && count($population) >= 2) {
                // The clock ran out while breeding: the generation is not finished.
                $terminationReason = 'max_seconds_exceeded';
                break;
            }
            $population = $next;
            $gen++;
            $share = ($searchDeadline - $evolutionStart) > 0
                ? (microtime(true) - $evolutionStart) / ($searchDeadline - $evolutionStart)
                : 1.0;
            $this->report(0.2 + 0.65 * min(1.0, max($share, $gen / max(1, $effectiveGenerations))));
        }
        $best ??= $population[0];

        // 4. Polish, when the week keeps every hard rule.
        $assignments = $best['a'];
        if ($best['hard'] === 0) {
            $polishDeadline = min($deadline, microtime(true) + max(0.05, $budget * self::POLISH_TIME_SHARE));
            $assignments = $this->polish($best, $polishDeadline);
        }

        // The winner, measured with the scorer and the validator themselves.
        $soft = $this->softScorer->penalty($assignments, $this->events, $this->settings, $this->roomById, $this->cells, $this->ctx);
        $final = $this->hardValidator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx);
        $this->report(0.99);

        return [
            'assignments' => $assignments,
            'fitness' => $this->fitnessFrom($final['count'], $soft),
            'hard_violations' => $final['count'],
            'hard_breakdown' => $final['by_constraint'],
            'hard_errors' => $final['errors'],
            'soft_penalty' => $soft,
            'generations' => $gen,
            // No generation at all means the first population was built but
            // never evolved: a feasible week nothing improved on. Worth saying
            // rather than passing off as a search result.
            'unoptimised' => $gen === 0,
            'termination_reason' => $terminationReason,
            'effective_population' => $effectivePopulation,
            'effective_generations' => $effectiveGenerations,
            'stagnation_generations' => $stagnation,
            'low_gain_stagnation_generations' => $lowGainStagnation,
        ];
    }

    private function report(float $fraction): void
    {
        if ($this->progressReporter !== null) {
            ($this->progressReporter)(max(0.0, min(1.0, $fraction)), $this->state);
        }
    }

    private function fitnessFrom(int $hard, float $soft): float
    {
        return 1_000_000.0 - ($hard * 1_000_000.0) - $soft;
    }

    /* ---- Individuals --------------------------------------------------------------------- */

    /**
     * A week with its bookkeeping: who holds what and when, and the soft
     * rules' account of it.
     *
     * @param  array<int, Placement>  $assignments
     * @return array{a: array<int, Placement>, occ: Occupancy, ledger: SoftLedger, hard: int}
     */
    private function individual(array $assignments, int $hard): array
    {
        $ledger = new SoftLedger($this->settings, $this->events, $this->roomById, $this->cells, $this->ctx);
        $ledger->load($assignments);

        return [
            'a' => $assignments,
            'occ' => Occupancy::of($this->settings, $this->events, $this->ctx, $assignments),
            'ledger' => $ledger,
            'hard' => $hard,
        ];
    }

    /**
     * Another individual to change, the original left as it was. Its arrays
     * are shared until they are written to, so a copy costs what it changes.
     *
     * @param  array{a: array<int, Placement>, occ: Occupancy, ledger: SoftLedger, hard: int}  $individual
     * @return array{a: array<int, Placement>, occ: Occupancy, ledger: SoftLedger, hard: int}
     */
    private function copyOf(array $individual): array
    {
        return [
            'a' => $individual['a'],
            'occ' => clone $individual['occ'],
            'ledger' => clone $individual['ledger'],
            'hard' => $individual['hard'],
        ];
    }

    /**
     * A child of a week with clashes is counted again: the moves only ever go
     * to free places, so one that keeps every rule stays that way, but one
     * that did not may have mended some.
     */
    private function settled(array $individual): array
    {
        if ($individual['hard'] > 0) {
            $individual['hard'] = $this->hardCount($individual['a']);
        }

        return $individual;
    }

    /** Fewer clashes first, then fewer meetings of a stream, then the lower penalty. */
    private function compare(array $a, array $b): int
    {
        return [$a['hard'], $a['ledger']->meetings(), $a['ledger']->total()]
            <=> [$b['hard'], $b['ledger']->meetings(), $b['ledger']->total()];
    }

    /** @param array<int, Placement> $assignments */
    private function hardCount(array $assignments): int
    {
        return (int) $this->hardValidator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx, false)['count'];
    }

    /* ---- 1. The seed ---------------------------------------------------------------------- */

    /**
     * The hardest lectures first — the fewest places to go, the biggest, the
     * labs, the busiest teachers, the longest — each to its best free place.
     *
     * @return array<int, Placement>
     */
    private function seedWeek(): array
    {
        $assignments = [];
        $open = [];
        $lecturesOf = [];
        foreach ($this->events as $event) {
            foreach ($event->teacherIds() as $teacherId) {
                $lecturesOf[$teacherId] = ($lecturesOf[$teacherId] ?? 0) + 1;
            }
        }
        foreach ($this->events as $event) {
            if ($event->isFixed() && $event->fixed !== null) {
                $assignments[$event->index] = $event->fixed;
            } elseif ($this->poolOf($event->index)->isEmpty()) {
                $assignments[$event->index] = $this->bestEffortPlacement($event);
            } else {
                $open[] = $event;
            }
        }
        $busiest = static fn (PlacementEvent $event): int => max(array_map(
            static fn (string $id) => $lecturesOf[$id] ?? 0,
            $event->teacherIds(),
        ));
        usort($open, fn (PlacementEvent $a, PlacementEvent $b) => [
            count($this->poolOf($a->index)), -$a->enrollment, -(int) $a->requiresLab,
            -$busiest($a), -$a->duration($this->settings), $a->index,
        ] <=> [
            count($this->poolOf($b->index)), -$b->enrollment, -(int) $b->requiresLab,
            -$busiest($b), -$b->duration($this->settings), $b->index,
        ]);

        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments);
        $ledger = new SoftLedger($this->settings, $this->events, $this->roomById, $this->cells, $this->ctx);
        $ledger->load($assignments);
        $total = max(1, count($open));
        foreach ($open as $done => $event) {
            $chosen = $this->seedPlace($event, $occupancy, $ledger, $assignments);
            $assignments[$event->index] = $chosen;
            $occupancy->add($event, $chosen);
            $ledger->place($event->index, $chosen);
            if ($done % 50 === 0) {
                $this->report(0.15 * $done / $total);
            }
        }
        ksort($assignments);

        return $assignments;
    }

    /**
     * Its best free place: at each start that clashes with nothing, the
     * snuggest free room (one it does not overfill, if the room size is a
     * wish); of those, the ones that meet fewest lectures of its streams; of
     * those, a sample weighed by the ledger. With no free place at all, the
     * least clashing one, for the mending to deal with.
     *
     * @param  array<int, Placement>  $assignments
     */
    private function seedPlace(PlacementEvent $event, Occupancy $occupancy, SoftLedger $ledger, array $assignments): Placement
    {
        $pool = $this->poolOf($event->index);
        $free = [];
        foreach (array_keys($pool->cells()) as $c) {
            $rooms = $this->roomsBySize($pool->roomsAt($c));
            if ($occupancy->timeClashes($event, $pool->place($c, $rooms[0])) > 0) {
                continue;
            }
            $snug = null;
            foreach ($rooms as $roomId) {
                $candidate = $pool->place($c, $roomId);
                if ($occupancy->roomClashes($event, $candidate) > 0) {
                    continue;
                }
                $snug ??= $candidate;
                if (! $this->overfills($event, $roomId)) {
                    $snug = $candidate;
                    break;
                }
            }
            if ($snug !== null) {
                $free[] = $snug;
            }
        }
        if ($free === []) {
            return $this->leastClashing($event, $occupancy);
        }

        if ($event->streams !== [] && count($free) > 1) {
            $met = [];
            foreach ($free as $k => $candidate) {
                $met[$k] = $ledger->placeMeetings($event->index, $candidate);
            }
            $fewest = min($met);
            $free = array_values(array_filter($free, fn (Placement $candidate, int $k) => $met[$k] === $fewest, ARRAY_FILTER_USE_BOTH));
        }

        $sample = count($free) <= self::SEED_SAMPLE ? $free : $this->pick($free, self::SEED_SAMPLE);
        $costs = [];
        foreach ($sample as $k => $candidate) {
            $costs[$k] = $ledger->placeCost($event->index, $candidate) + $this->rng->nextFloat() * 1e-6;
        }
        asort($costs);
        foreach (array_keys($costs) as $k) {
            if (! $this->ctx->scoped()->forbidsCandidate($event, $sample[$k], $assignments, $this->events)) {
                return $sample[$k];
            }
        }

        return $sample[array_key_first($costs)];
    }

    /** Whether a room is fuller with the lecture than the settings wish rooms to be. */
    private function overfills(PlacementEvent $event, string $roomId): bool
    {
        $capacity = $this->roomById[$roomId]->capacity ?? 0;

        return $capacity > 0 && $event->enrollment / $capacity > $this->settings->capacityThreshold();
    }

    /**
     * A start's rooms, the smallest first, so a lecture takes the snuggest
     * room that fits and leaves the big halls to the big sections.
     *
     * @param  list<string>  $roomIds
     * @return list<string>
     */
    private function roomsBySize(array $roomIds): array
    {
        $key = implode(',', $roomIds);
        if (! isset($this->bySize[$key])) {
            $sorted = $roomIds;
            usort($sorted, fn (string $a, string $b) => [$this->roomById[$a]->capacity ?? PHP_INT_MAX, $a]
                <=> [$this->roomById[$b]->capacity ?? PHP_INT_MAX, $b]);
            $this->bySize[$key] = $sorted;
        }

        return $this->bySize[$key];
    }

    /** The least clashing place, the first in the pool's order among equals. */
    private function leastClashing(PlacementEvent $event, Occupancy $occupancy): Placement
    {
        $pool = $this->poolOf($event->index);
        $least = PHP_INT_MAX;
        $best = null;
        foreach (array_keys($pool->cells()) as $c) {
            $rooms = $pool->roomsAt($c);
            $time = $occupancy->timeClashes($event, $pool->place($c, $rooms[0]));
            if ($time >= $least) {
                continue;
            }
            foreach ($rooms as $roomId) {
                $candidate = $pool->place($c, $roomId);
                $clashes = $time + $occupancy->roomClashes($event, $candidate);
                if ($clashes < $least) {
                    $least = $clashes;
                    $best = $candidate;
                }
            }
        }

        return $best ?? $this->bestEffortPlacement($event);
    }

    private function poolOf(int $index): CandidatePool
    {
        return $this->candidatePoolByEvent[$index] ?? CandidatePool::empty();
    }

    private function bestEffortPlacement(PlacementEvent $event): Placement
    {
        if (isset($this->bestEffortByEvent[$event->index])) {
            return $this->bestEffortByEvent[$event->index];
        }

        // A last resort: the first place a lecture of this length could sit.
        $cell = ($this->timeGrid->cellsFor($event->duration($this->settings))[0] ?? null) ?? $this->cells[0];

        $bestRoom = null;
        $bestCap = -1;
        foreach ($this->rooms as $room) {
            // Another college's room is not on offer, as anywhere else.
            if ($room->facultyId !== null && $event->facultyId !== null && $room->facultyId !== $event->facultyId) {
                continue;
            }
            if (! $this->settings->isRoomAllowedForCourse($event->courseId, $room->id)) {
                continue;
            }
            if ($this->settings->isHardEnabled('room_status_available') && strtolower($room->status) !== 'available') {
                continue;
            }
            if ($this->settings->isHardEnabled('room_capacity') && $event->enrollment > $room->capacity) {
                continue;
            }
            if ($this->settings->isHardEnabled('lab_for_lab') && $event->requiresLab && ! $room->isLab) {
                continue;
            }
            if ($room->capacity > $bestCap) {
                $bestCap = $room->capacity;
                $bestRoom = $room;
            }
        }

        return $this->bestEffortByEvent[$event->index] = Placement::fromGridCell($cell, ($bestRoom ?? $this->rooms[0])->id);
    }

    /* ---- Moves ------------------------------------------------------------------------------- */

    /**
     * Moves a lecture there if the place clashes with nothing, no wall forbids
     * it and it meets no more lectures of its streams — and, when only a
     * better week will do, if the week is the better for it.
     */
    private function tryMove(array &$individual, int $index, Placement $to, bool $onlyBetter): bool
    {
        $current = $individual['a'][$index] ?? null;
        if ($current === null || $current === $to) {
            return false;
        }
        $event = $this->events[$index];
        // Never into a place that bends the rule let bend, from one that does not.
        if ($this->ctx->relaxation?->adds($event, $current, $to)) {
            return false;
        }
        $occupancy = $individual['occ'];
        $ledger = $individual['ledger'];
        $occupancy->remove($event, $current);
        $meetings = $ledger->meetingsDelta($index, $to);
        if ($meetings > 0 || $occupancy->clashes($event, $to) > 0) {
            $occupancy->add($event, $current);

            return false;
        }
        if ($onlyBetter && $meetings === 0 && $ledger->delta($index, $to) >= -1e-9) {
            $occupancy->add($event, $current);

            return false;
        }
        if ($this->ctx->scoped()->forbidsCandidate($event, $to, $individual['a'], $this->events)) {
            $occupancy->add($event, $current);

            return false;
        }
        $ledger->move($index, $to);
        $occupancy->add($event, $to);
        $individual['a'][$index] = $to;

        return true;
    }

    /** A few lectures moved to free places at random. */
    private function mutate(array &$individual, int $moves, float $deadline): void
    {
        if ($this->movable === []) {
            return;
        }
        for ($m = 0; $m < $moves; $m++) {
            if (($m & 15) === 15 && microtime(true) >= $deadline) {
                return;
            }
            $index = $this->movable[$this->rng->nextInt(0, count($this->movable) - 1)];
            $pool = $this->poolOf($index);
            for ($try = 0; $try < self::MUTATION_TRIES; $try++) {
                if ($this->tryMove($individual, $index, $pool->at($this->rng->nextInt(0, count($pool) - 1)), false)) {
                    break;
                }
            }
        }
    }

    /** A short descent: lectures moved to free places that leave the week better. */
    private function improve(array &$individual, int $tries, float $deadline): void
    {
        if ($this->movable === []) {
            return;
        }
        $last = count($this->movable) - 1;
        for ($t = 0; $t < $tries; $t++) {
            if (($t & 255) === 255 && microtime(true) >= $deadline) {
                return;
            }
            $index = $this->movable[$this->rng->nextInt(0, $last)];
            $pool = $this->poolOf($index);
            $this->tryMove($individual, $index, $pool->at($this->rng->nextInt(0, count($pool) - 1)), true);
        }
    }

    /**
     * One parent's week taking the other's for whole teachers at a time — a
     * teacher's lectures keep their order among themselves — wherever the
     * other parent's place for a lecture is free in the child.
     */
    private function crossover(array $mother, array $father, float $deadline): array
    {
        $child = $this->copyOf($mother);
        $checked = 0;
        foreach ($this->byTeacher as $indexes) {
            if ($this->rng->nextFloat() >= 0.5) {
                continue;
            }
            foreach ($indexes as $index) {
                $theirs = $father['a'][$index] ?? null;
                if ($theirs !== null && $theirs !== $child['a'][$index]) {
                    $this->tryMove($child, $index, $theirs, false);
                }
            }
            if ((++$checked & 31) === 0 && microtime(true) >= $deadline) {
                break;
            }
        }

        return $child;
    }

    private function tournamentPick(array $population): array
    {
        $last = max(0, count($population) - 1);
        $best = $population[$this->rng->nextInt(0, $last)];
        for ($t = 0; $t < 2; $t++) {
            $pick = $population[$this->rng->nextInt(0, $last)];
            if ($this->compare($pick, $best) < 0) {
                $best = $pick;
            }
        }

        return $best;
    }

    /* ---- 4. Polish -------------------------------------------------------------------------- */

    /**
     * Simulated annealing over free places: a move that leaves the week better
     * is kept, one that leaves it worse now and then, less often as the search
     * cools, so it does not settle in the first dip. The best week seen is the
     * one handed back.
     *
     * @return array<int, Placement>
     */
    private function polish(array $individual, float $deadline): array
    {
        $individual = $this->copyOf($individual);
        $best = $individual['a'];
        if ($this->movable === [] || microtime(true) >= $deadline) {
            return $best;
        }
        $ledger = $individual['ledger'];
        $occupancy = $individual['occ'];
        $bestSoft = $ledger->total();
        $this->state = ['phase' => 'polish', 'hard' => 0, 'best' => round($bestSoft, 3)];
        $hot = max(0.01, $this->typicalWorsening($individual) / 1.2);
        $cold = $hot * 0.001;
        $started = microtime(true);
        $span = max(0.001, $deadline - $started);
        $temperature = $hot;
        $last = count($this->movable) - 1;

        for ($move = 0; ; $move++) {
            if (($move & 127) === 0) {
                $now = microtime(true);
                if ($now >= $deadline) {
                    break;
                }
                $temperature = $hot * ($cold / $hot) ** (($now - $started) / $span);
                $this->report(0.85 + 0.13 * ($now - $started) / $span);
            }
            $index = $this->movable[$this->rng->nextInt(0, $last)];
            $event = $this->events[$index];
            $pool = $this->poolOf($index);
            $to = $pool->at($this->rng->nextInt(0, count($pool) - 1));
            $current = $individual['a'][$index];
            if ($to === $current || $this->ctx->relaxation?->adds($event, $current, $to)) {
                continue;
            }
            $occupancy->remove($event, $current);
            if ($occupancy->clashes($event, $to) > 0 || $ledger->meetingsDelta($index, $to) > 0) {
                $occupancy->add($event, $current);

                continue;
            }
            $delta = $ledger->delta($index, $to);
            if (($delta > 0 && $this->rng->nextFloat() >= exp(-$delta / $temperature))
                || $this->ctx->scoped()->forbidsCandidate($event, $to, $individual['a'], $this->events)) {
                $occupancy->add($event, $current);

                continue;
            }
            $ledger->move($index, $to);
            $occupancy->add($event, $to);
            $individual['a'][$index] = $to;
            if ($ledger->total() < $bestSoft - 1e-9) {
                $bestSoft = $ledger->total();
                $best = $individual['a'];
                $this->state['best'] = round($bestSoft, 3);
            }
        }

        return $best;
    }

    /** What a move to a free place typically costs when it costs anything: the polish's first heat. */
    private function typicalWorsening(array $individual): float
    {
        $worse = [];
        $last = count($this->movable) - 1;
        for ($k = 0; $k < 400 && count($worse) < 60; $k++) {
            $index = $this->movable[$this->rng->nextInt(0, $last)];
            $event = $this->events[$index];
            $pool = $this->poolOf($index);
            $to = $pool->at($this->rng->nextInt(0, count($pool) - 1));
            $current = $individual['a'][$index];
            if ($to === $current) {
                continue;
            }
            $individual['occ']->remove($event, $current);
            $clear = $individual['occ']->clashes($event, $to) === 0;
            $individual['occ']->add($event, $current);
            if ($clear) {
                $delta = $individual['ledger']->delta($index, $to);
                if ($delta > 0) {
                    $worse[] = $delta;
                }
            }
        }
        if ($worse === []) {
            return 1.0;
        }
        sort($worse);

        return $worse[intdiv(count($worse), 2)];
    }

    /* ---- Sizes, by the size of the week ------------------------------------------------------- */

    private function effectivePopulation(int $eventCount): int
    {
        $cap = $this->populationSize;
        if ($eventCount > self::DEFAULT_HUGE_EVENT_THRESHOLD) {
            $cap = min($cap, 12);
        } elseif ($eventCount > self::DEFAULT_VERY_LARGE_EVENT_THRESHOLD) {
            $cap = min($cap, 16);
        } elseif ($eventCount > self::DEFAULT_LARGE_EVENT_THRESHOLD) {
            $cap = min($cap, 24);
        } else {
            $cap = min($cap, 32);
        }

        return max(6, $cap);
    }

    private function effectiveGenerations(int $eventCount): int
    {
        $cap = $this->maxGenerations;
        if ($eventCount > self::DEFAULT_VERY_LARGE_EVENT_THRESHOLD) {
            $cap = min($cap, 110);
        } elseif ($eventCount > self::DEFAULT_LARGE_EVENT_THRESHOLD) {
            $cap = min($cap, 120);
        }

        return max(24, $cap);
    }

    private function stagnationPatience(int $eventCount): int
    {
        if ($eventCount > self::DEFAULT_VERY_LARGE_EVENT_THRESHOLD) {
            return 3;
        }

        return self::DEFAULT_EARLY_STOP_STAGNATION_PATIENCE;
    }

    private function lowGainPatience(int $eventCount): int
    {
        if ($eventCount > self::DEFAULT_VERY_LARGE_EVENT_THRESHOLD) {
            return 5;
        }

        return self::DEFAULT_EARLY_STOP_LOW_GAIN_PATIENCE;
    }

    /** Moves that shake the seed into each of the first generation's other weeks. */
    private function shakeMoves(): int
    {
        return max(2, min(300, (int) round(count($this->movable) * 0.1)));
    }

    /** Moves a child is mutated by: the configured rate, within reason for a large week. */
    private function mutationMoves(): int
    {
        return max(1, min(40, (int) round(count($this->movable) * $this->mutationRate)));
    }

    /** Tries a child's descent makes: more for a bigger week, within what a generation can afford. */
    private function improveTries(): int
    {
        return max(150, min(6000, 2 * count($this->movable)));
    }

    private function materialSoftGainEpsilon(float $softPenalty): float
    {
        return max(0.5, abs($softPenalty) * 0.0025);
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     * @return list<T>
     */
    private function pick(array $items, int $size): array
    {
        $last = count($items) - 1;
        $out = [];
        for ($k = 0; $k < $size; $k++) {
            $out[] = $items[$this->rng->nextInt(0, $last)];
        }

        return $out;
    }
}
