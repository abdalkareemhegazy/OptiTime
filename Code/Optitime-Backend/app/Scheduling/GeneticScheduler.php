<?php

namespace App\Scheduling;

/**
 * Genetic search over placements (one placement per event).
 *
 * Performance notes — the fitness function is the hot path:
 *  - evaluations are cached per individual (elites and unchanged children are
 *    not re-scored) and skip building violation messages;
 *  - repair moves a violating event to the least-conflicting of a sample of
 *    its candidates instead of a random one, so it converges in far fewer
 *    full evaluations;
 *  - the population is seeded with a greedy, constraint-ordered timetable, so
 *    with elitism the result can never be worse than that seed;
 *  - the tail of the time budget polishes the winner with a local search that
 *    only accepts moves keeping every hard constraint satisfied.
 */
final class GeneticScheduler
{
    private const DEFAULT_PARENT_CONFLICT_FOCUS_PROBABILITY = 0.65;

    private const DEFAULT_PARENT_CONFLICT_FOCUS_LIMIT = 32;

    private const DEFAULT_LARGE_EVENT_THRESHOLD = 120;

    private const DEFAULT_VERY_LARGE_EVENT_THRESHOLD = 180;

    private const DEFAULT_EARLY_STOP_STAGNATION_PATIENCE = 4;

    private const DEFAULT_EARLY_STOP_MIN_GENERATIONS = 4;

    private const DEFAULT_EARLY_STOP_LOW_GAIN_PATIENCE = 6;

    /** Bounded so memory stays flat on long runs. */
    private const EVAL_CACHE_LIMIT = 6000;

    /** Candidates sampled when repair looks for the least-conflicting move. */
    private const REPAIR_SAMPLE = 32;

    /** Candidates tried per event in each polishing pass. */
    private const POLISH_SAMPLE = 16;

    /** Share of the time budget kept for polishing the winner. */
    private const POLISH_TIME_SHARE = 0.15;

    private HardConstraintValidator $hardValidator;

    private SoftConstraintScorer $softScorer;

    private SeededRandom $rng;

    /** @var array<int, GridCell> */
    private array $cells;

    /** @var array<int, RoomRef> */
    private array $rooms;

    /** @var array<int, list<Placement>> */
    private array $candidatePoolByEvent = [];

    /** @var array<int, Placement> Memoised so repeated fallbacks reuse one object (stable cache keys). */
    private array $bestEffortByEvent = [];

    /** @var array<string, array{h:int,v:list<int>,s:?float,f:?float}> */
    private array $evalCache = [];

    /** @var callable|null fn(float $fraction): void */
    private $progressReporter = null;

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
    ) {
        $this->timeGrid ??= TimeGrid::for($settings);
        $this->hardValidator = new HardConstraintValidator;
        $this->softScorer = new SoftConstraintScorer;
        $this->rng = new SeededRandom($seed);
        $this->cells = $gridCells;
        $this->rooms = $rooms;
        foreach ($this->events as $event) {
            $this->candidatePoolByEvent[$event->index] = $this->buildCandidatePool($event);
        }
    }

    /** Receives progress as a fraction in [0, 1] once per generation. */
    public function setProgressReporter(?callable $reporter): void
    {
        $this->progressReporter = $reporter;
    }

    public function solve(): array
    {
        $startedAt = microtime(true);
        $deadline = $startedAt + $this->maxSeconds;
        $searchDeadline = $startedAt + $this->maxSeconds * (1 - self::POLISH_TIME_SHARE);
        $eventCount = count($this->events);
        $effectivePopulation = $this->effectivePopulation($eventCount);
        $effectiveGenerations = $this->effectiveGenerations($eventCount);
        $stagnationPatience = $this->stagnationPatience($eventCount);
        $minGenerationsBeforeStop = min(
            $effectiveGenerations,
            max(self::DEFAULT_EARLY_STOP_MIN_GENERATIONS, intdiv($effectiveGenerations, 10))
        );

        $population = [$this->repair($this->greedyIndividual())];
        while (count($population) < $effectivePopulation) {
            $population[] = $this->repair($this->randomIndividual());
        }
        $this->report(0.05);

        $best = $population[0];
        $bestFitness = -INF;
        $bestHard = PHP_INT_MAX;
        $bestSoft = INF;
        $gen = 0;
        $stagnation = 0;
        $lowGainStagnation = 0;
        $terminationReason = null;

        while ($gen < $effectiveGenerations && microtime(true) < $searchDeadline) {
            $scored = [];
            $improvedInGeneration = false;
            $materialSoftImprovementInGeneration = false;
            foreach ($population as $ind) {
                $score = $this->score($ind);
                $scored[] = [
                    'd' => $ind,
                    'f' => $score['f'],
                    'h' => $score['h'],
                    's' => $score['s'],
                    'violating_indexes' => $score['v'],
                ];

                if ($score['f'] > $bestFitness || ($score['f'] === $bestFitness && $score['h'] < $bestHard)) {
                    $prevBestSoft = $bestSoft;
                    $bestFitness = $score['f'];
                    $best = $ind;
                    $bestHard = $score['h'];
                    $bestSoft = $score['s'];
                    $improvedInGeneration = true;
                    if (! is_finite($prevBestSoft) || (($prevBestSoft - $score['s']) > $this->materialSoftGainEpsilon($prevBestSoft))) {
                        $materialSoftImprovementInGeneration = true;
                    }
                }
            }

            usort($scored, fn ($a, $b) => $b['f'] <=> $a['f']);

            $stagnation = $improvedInGeneration ? 0 : ($stagnation + 1);
            $lowGainStagnation = $materialSoftImprovementInGeneration ? 0 : ($lowGainStagnation + 1);
            if ($bestHard === 0 && ($gen + 1) >= $minGenerationsBeforeStop) {
                if ($stagnation >= $stagnationPatience) {
                    $terminationReason = 'converged_stagnation';
                    $gen++;
                    break;
                }
                if ($lowGainStagnation >= $this->lowGainPatience($eventCount)) {
                    $terminationReason = 'converged_low_gain';
                    $gen++;
                    break;
                }
            }

            $next = [];
            for ($e = 0; $e < $this->elitism && $e < count($scored); $e++) {
                $next[] = $scored[$e]['d'];
            }

            while (count($next) < $effectivePopulation) {
                $p1 = $this->tournamentPick($scored);
                $p2 = $this->tournamentPick($scored);
                $child = $p1['d'];
                if ($this->rng->nextFloat() < $this->crossoverRate) {
                    $child = $this->crossoverPlacements($p1['d'], $p2['d']);
                }

                $focusIndices = [];
                if ($this->rng->nextFloat() < self::DEFAULT_PARENT_CONFLICT_FOCUS_PROBABILITY) {
                    $focusIndices = $this->mergeFocusIndexes($p1['violating_indexes'] ?? [], $p2['violating_indexes'] ?? []);
                }
                $child = $this->mutatePlacements($child, $focusIndices);
                $child = $this->repair($child, $focusIndices);
                $next[] = $child;
            }

            $population = $next;
            $gen++;
            $this->report(0.05 + 0.85 * min(1, $gen / max(1, $effectiveGenerations)));
        }

        if ($terminationReason === null) {
            $terminationReason = microtime(true) >= $searchDeadline
                ? 'max_seconds_exceeded'
                : ($gen >= $effectiveGenerations ? 'max_generations_reached' : 'completed');
        }

        if ($bestHard === 0) {
            $polishDeadline = min($deadline, microtime(true) + max(0.5, $this->maxSeconds * self::POLISH_TIME_SHARE));
            $best = $this->polish($best, $bestSoft, $polishDeadline);
        }

        // The winner is scored whatever happened above. `$bestFitness` and
        // `$bestSoft` start life as -INF and INF so that the first individual
        // always beats them, and on a problem big enough that the search never
        // completes a generation — the initial population alone exhausting the
        // time budget — nothing ever overwrote them. Those sentinels then left
        // here as the reported score, and the job died writing them down,
        // because JSON has no way to spell infinity. Scoring here unconditionally
        // means what is returned is always a measurement of what is returned.
        $score = $this->score($best);
        $bestSoft = $score['s'];
        $bestFitness = $score['f'];
        $this->report(0.99);

        // Messages are only built once, for the winner.
        $final = $this->hardValidator->evaluate($best, $this->events, $this->settings, $this->roomById, $this->ctx);

        return [
            'assignments' => $best,
            'fitness' => $bestFitness,
            'hard_violations' => $final['count'],
            'hard_breakdown' => $final['by_constraint'],
            'hard_errors' => $final['errors'],
            'soft_penalty' => $bestSoft,
            'generations' => $gen,
            // No generation at all means the population was built and repaired
            // but never evolved, so this is a feasible timetable that nothing
            // improved. Worth saying rather than passing off as a search result.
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
            ($this->progressReporter)(max(0.0, min(1.0, $fraction)));
        }
    }

    private function fitnessFrom(int $hard, float $soft): float
    {
        return 1_000_000.0 - ($hard * 1_000_000.0) - $soft;
    }

    /* ---- Evaluation with a per-individual cache ------------------------------------- */

    /**
     * Placements come from shared candidate pools (or memoised fallbacks and
     * fixed placements), so an individual is identified by its objects' ids.
     */
    private function signature(array $ind): string
    {
        $ids = [];
        foreach ($this->events as $event) {
            $placement = $ind[$event->index] ?? null;
            $ids[] = $placement === null ? 0 : spl_object_id($placement);
        }

        return implode(',', $ids);
    }

    /** @return array{h:int,v:list<int>,s:float,f:float} */
    private function score(array $ind): array
    {
        $key = $this->signature($ind);
        $cached = $this->evalCache[$key] ?? null;
        if ($cached !== null && $cached['s'] !== null) {
            return $cached;
        }

        if ($cached === null) {
            $hardEval = $this->hardValidator->evaluate($ind, $this->events, $this->settings, $this->roomById, $this->ctx, false);
            $cached = [
                'h' => (int) $hardEval['count'],
                'v' => $this->trimIndexes(array_map('intval', array_keys($hardEval['by_event'] ?? []))),
                's' => null,
                'f' => null,
            ];
        }

        $soft = $this->softScorer->penalty($ind, $this->events, $this->settings, $this->roomById, $this->cells, $this->ctx);
        $cached['s'] = $soft;
        $cached['f'] = $this->fitnessFrom($cached['h'], $soft);
        $this->remember($key, $cached);

        return $cached;
    }

    private function remember(string $key, array $entry): void
    {
        if (count($this->evalCache) >= self::EVAL_CACHE_LIMIT) {
            $this->evalCache = [];
        }
        $this->evalCache[$key] = $entry;
    }

    /* ---- Construction ---------------------------------------------------------------- */

    private function randomIndividual(): array
    {
        $out = [];
        foreach ($this->events as $event) {
            if ($event->isFixed() && $event->fixed !== null) {
                $out[$event->index] = $event->fixed;
                continue;
            }
            $out[$event->index] = $this->randomLegalPlacement($event);
        }

        return $out;
    }

    /**
     * Most-constrained events first, each given its best-ranked candidate that
     * clashes with nothing placed so far (or the least-clashing one).
     */
    private function greedyIndividual(): array
    {
        $out = [];
        $open = [];
        foreach ($this->events as $event) {
            if ($event->isFixed() && $event->fixed !== null) {
                $out[$event->index] = $event->fixed;
            } else {
                $open[] = $event;
            }
        }
        usort($open, fn (PlacementEvent $a, PlacementEvent $b) => [count($this->candidatePoolByEvent[$a->index] ?? []), $a->index]
            <=> [count($this->candidatePoolByEvent[$b->index] ?? []), $b->index]);

        $occupancy = $this->occupancy($out, -1);
        foreach ($open as $event) {
            $chosen = null;
            $bestConflicts = PHP_INT_MAX;
            foreach ($this->rankedPool($event) as $candidate) {
                $conflicts = $this->conflictsFor($event, $candidate, $occupancy);
                if ($conflicts < $bestConflicts) {
                    $chosen = $candidate;
                    $bestConflicts = $conflicts;
                    if ($conflicts === 0) {
                        break;
                    }
                }
            }
            $chosen ??= $this->bestEffortPlacement($event);
            $out[$event->index] = $chosen;
            $this->occupy($occupancy, $event, $chosen);
        }
        ksort($out);

        return $out;
    }

    /** @return list<Placement> the event's candidates, best soft ordering first */
    private function rankedPool(PlacementEvent $event): array
    {
        $entries = [];
        foreach ($this->candidatePoolByEvent[$event->index] ?? [] as $placement) {
            $entries[] = [
                $this->softScorer->candidateValueOrderingScore($event, $placement, $this->settings, $this->cells, $this->ctx),
                $placement->day,
                $placement->startMin,
                $placement->roomId,
                $placement,
            ];
        }
        usort($entries, static fn (array $a, array $b) => [$a[0], $a[1], $a[2], $a[3]] <=> [$b[0], $b[1], $b[2], $b[3]]);

        return array_column($entries, 4);
    }

    private function randomLegalPlacement(PlacementEvent $event): Placement
    {
        $pool = $this->candidatePoolByEvent[$event->index] ?? [];
        if ($pool !== []) {
            return $pool[$this->rng->nextInt(0, count($pool) - 1)];
        }

        return $this->bestEffortPlacement($event);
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

    /* ---- Conflict bookkeeping used by repair, seeding and polishing ------------------- */

    /**
     * Counts of room / instructor / section use per slot, and lectures per
     * instructor per day, for every placed event except $skipIndex.
     */
    private function occupancy(array $assignments, int $skipIndex): array
    {
        $occupancy = ['room' => [], 'instructor' => [], 'section' => [], 'daily' => []];
        foreach ($assignments as $index => $placement) {
            if ($index === $skipIndex) {
                continue;
            }
            $event = $this->events[$index] ?? null;
            if ($event !== null) {
                $this->occupy($occupancy, $event, $placement);
            }
        }

        return $occupancy;
    }

    private function occupy(array &$occupancy, PlacementEvent $event, Placement $placement): void
    {
        $slot = $placement->day.'|'.$placement->startMin;
        $occupancy['room'][$slot.'|'.$placement->roomId] = ($occupancy['room'][$slot.'|'.$placement->roomId] ?? 0) + 1;
        $occupancy['instructor'][$slot.'|'.$event->instructorId] = ($occupancy['instructor'][$slot.'|'.$event->instructorId] ?? 0) + 1;
        $occupancy['section'][$slot.'|'.$event->courseSectionId] = ($occupancy['section'][$slot.'|'.$event->courseSectionId] ?? 0) + 1;
        $occupancy['daily'][$event->instructorId.'|'.$placement->day] = ($occupancy['daily'][$event->instructorId.'|'.$placement->day] ?? 0) + 1;
    }

    /** Estimated hard clashes if $event took $candidate (exactness is left to the validator). */
    private function conflictsFor(PlacementEvent $event, Placement $candidate, array $occupancy): int
    {
        $slot = $candidate->day.'|'.$candidate->startMin;
        $conflicts = ($occupancy['room'][$slot.'|'.$candidate->roomId] ?? 0)
            + ($occupancy['instructor'][$slot.'|'.$event->instructorId] ?? 0)
            + ($occupancy['section'][$slot.'|'.$event->courseSectionId] ?? 0);

        if ($this->settings->isMaxDailyLecturesHardEnabled()) {
            $maxPerDay = max(1, $this->settings->maxDailyLectures());
            if ((($occupancy['daily'][$event->instructorId.'|'.$candidate->day] ?? 0) + 1) > $maxPerDay) {
                $conflicts++;
            }
        }

        return $conflicts;
    }

    private function leastConflictPlacement(PlacementEvent $event, array $assignments): Placement
    {
        $pool = $this->candidatePoolByEvent[$event->index] ?? [];
        if ($pool === []) {
            return $this->bestEffortPlacement($event);
        }

        $occupancy = $this->occupancy($assignments, $event->index);
        $size = count($pool);
        $best = null;
        $bestConflicts = PHP_INT_MAX;
        for ($k = 0, $samples = min(self::REPAIR_SAMPLE, $size); $k < $samples; $k++) {
            $candidate = $pool[$this->rng->nextInt(0, $size - 1)];
            $conflicts = $this->conflictsFor($event, $candidate, $occupancy);
            if ($conflicts < $bestConflicts) {
                $best = $candidate;
                $bestConflicts = $conflicts;
                if ($conflicts === 0) {
                    break;
                }
            }
        }

        return $best ?? $this->randomLegalPlacement($event);
    }

    /* ---- Repair / variation ------------------------------------------------------------ */

    /**
     * @param  list<int>  $priorityIndexes
     */
    private function repair(array $assignments, array $priorityIndexes = []): array
    {
        $eventCount = count($this->events);
        $maxIter = max(24, min(180, (int) floor($eventCount * 1.4)));
        $priority = $this->trimIndexes(array_map('intval', $priorityIndexes));
        $stuck = 0;
        $lastHard = null;

        $hardEval = $this->hardValidator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx, false);
        for ($iter = 0; $iter < $maxIter; $iter++) {
            $hardCount = (int) ($hardEval['count'] ?? 0);
            if ($hardCount === 0) {
                break;
            }

            $violatingIndexes = array_map('intval', array_keys($hardEval['by_event'] ?? []));
            $focusPool = $this->mergeFocusIndexes($priority, $violatingIndexes);

            if ($violatingIndexes !== []) {
                $candidatePool = $focusPool !== [] ? $focusPool : $violatingIndexes;
                $pick = $candidatePool[$this->rng->nextInt(0, count($candidatePool) - 1)];
            } else {
                $pick = $this->rng->nextInt(0, max(0, count($this->events) - 1));
            }

            $event = $this->events[$pick] ?? null;
            if ($event === null || $event->isFixed()) {
                continue;
            }

            $assignments[$pick] = $this->leastConflictPlacement($event, $assignments);
            $hardEval = $this->hardValidator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx, false);

            if ($lastHard !== null && $hardCount >= $lastHard) {
                $stuck++;
                if ($stuck >= 12) {
                    break;
                }
            } else {
                $stuck = 0;
            }
            $lastHard = $hardCount;
        }

        // The last evaluation matches the returned timetable; keep it for scoring.
        $key = $this->signature($assignments);
        if (! isset($this->evalCache[$key])) {
            $this->remember($key, [
                'h' => (int) ($hardEval['count'] ?? 0),
                'v' => $this->trimIndexes(array_map('intval', array_keys($hardEval['by_event'] ?? []))),
                's' => null,
                'f' => null,
            ]);
        }

        return $assignments;
    }

    /**
     * First-improvement local search on the soft penalty. A move is only kept
     * when the full validator still reports zero hard violations.
     */
    private function polish(array $best, float $bestSoft, float $deadline): array
    {
        $improved = true;
        while ($improved && microtime(true) < $deadline) {
            $improved = false;
            foreach ($this->events as $event) {
                if (microtime(true) >= $deadline) {
                    break 2;
                }
                if ($event->isFixed()) {
                    continue;
                }
                $pool = $this->candidatePoolByEvent[$event->index] ?? [];
                $size = count($pool);
                if ($size < 2) {
                    continue;
                }

                $occupancy = $this->occupancy($best, $event->index);
                for ($k = 0; $k < self::POLISH_SAMPLE; $k++) {
                    $candidate = $pool[$this->rng->nextInt(0, $size - 1)];
                    if ($candidate === ($best[$event->index] ?? null) || $this->conflictsFor($event, $candidate, $occupancy) > 0) {
                        continue;
                    }

                    $trial = $best;
                    $trial[$event->index] = $candidate;
                    $soft = $this->softScorer->penalty($trial, $this->events, $this->settings, $this->roomById, $this->cells, $this->ctx);
                    if ($soft >= $bestSoft - 0.001) {
                        continue;
                    }
                    if ($this->hardValidator->evaluate($trial, $this->events, $this->settings, $this->roomById, $this->ctx, false)['count'] !== 0) {
                        continue;
                    }

                    $best = $trial;
                    $bestSoft = $soft;
                    $improved = true;
                    break;
                }
            }
        }

        return $best;
    }

    private function crossoverPlacements(array $a, array $b): array
    {
        $child = [];
        foreach ($this->events as $event) {
            $i = $event->index;
            if ($event->isFixed() && $event->fixed !== null) {
                $child[$i] = $event->fixed;
                continue;
            }
            $child[$i] = ($this->rng->nextFloat() < 0.5) ? ($a[$i] ?? $b[$i]) : ($b[$i] ?? $a[$i]);
        }

        return $child;
    }

    /**
     * @param  list<int>  $focusIndexes
     */
    private function mutatePlacements(array $ind, array $focusIndexes = []): array
    {
        $focusSet = [];
        foreach ($focusIndexes as $idx) {
            $focusSet[(int) $idx] = true;
        }

        $eventCount = count($this->events);
        $effectiveMutationRate = $eventCount > 180 ? min(0.08, $this->mutationRate * 1.8) : $this->mutationRate;
        foreach ($this->events as $event) {
            if ($event->isFixed()) {
                continue;
            }

            $prob = $effectiveMutationRate;
            if (isset($focusSet[$event->index])) {
                $prob = max($prob, min(0.75, ($effectiveMutationRate * 4) + 0.08));
            }

            if ($this->rng->nextFloat() < $prob) {
                $ind[$event->index] = $this->randomLegalPlacement($event);
            }
        }

        return $ind;
    }

    private function tournamentPick(array $scored): array
    {
        $best = $scored[0];
        $bestF = $scored[0]['f'];
        $maxIdx = max(0, count($scored) - 1);
        for ($t = 0; $t < 3; $t++) {
            $pick = $scored[$this->rng->nextInt(0, $maxIdx)];
            if ($pick['f'] > $bestF) {
                $bestF = $pick['f'];
                $best = $pick;
            }
        }

        return $best;
    }

    private function buildCandidatePool(PlacementEvent $event): array
    {
        $pool = [];
        $withinAvailability = [];
        $checkAvailability = $this->settings->isHardEnabled('instructor_availability');
        foreach ($this->timeGrid->cellsFor($event->duration($this->settings)) as $cell) {
            foreach ($this->rooms as $room) {
                if (! $this->settings->isRoomAllowedForCourse($event->courseId, $room->id)) {
                    continue;
                }
                if ($this->settings->isHardEnabled('room_status_available') && strtolower($room->status) !== 'available') {
                    continue;
                }
                if ($this->settings->isHardEnabled('room_capacity') && $event->enrollment > $room->capacity) {
                    continue;
                }
                if ($this->settings->isCapacityThresholdHard() && $room->capacity > 0) {
                    $ratio = $event->enrollment / $room->capacity;
                    if ($ratio > $this->settings->capacityThreshold()) {
                        continue;
                    }
                }
                if ($this->settings->isHardEnabled('lab_for_lab') && $event->requiresLab && ! $room->isLab) {
                    continue;
                }
                $placement = Placement::fromGridCell($cell, $room->id);
                $pool[] = $placement;
                if ($checkAvailability && $this->insideInstructorAvailability($event->instructorId, $placement)) {
                    $withinAvailability[] = $placement;
                }
            }
        }

        // Prefer slots the instructor can actually teach; fall back to the full
        // pool if availability rules out everything (the validator still reports it).
        return $checkAvailability && $withinAvailability !== [] ? $withinAvailability : $pool;
    }

    /** Same rule as HardConstraintValidator::placementInsideInstructorAvailability(). */
    private function insideInstructorAvailability(string $instructorId, Placement $placement): bool
    {
        foreach ($this->ctx->instructorUnavailableAvailabilityByInstructorId[$instructorId] ?? [] as $window) {
            if ($window['day'] === $placement->day
                && TimeUtil::intervalsOverlap($placement->startMin, $placement->endMin, $window['startMin'], $window['endMin'])) {
                return false;
            }
        }

        $preferred = $this->ctx->instructorPreferredAvailabilityByInstructorId[$instructorId] ?? [];
        if ($preferred === []) {
            return true;
        }
        foreach ($preferred as $window) {
            if ($window['day'] === $placement->day && $window['startMin'] <= $placement->startMin && $window['endMin'] >= $placement->endMin) {
                return true;
            }
        }

        return false;
    }

    private function effectivePopulation(int $eventCount): int
    {
        $cap = $this->populationSize;
        if ($eventCount > self::DEFAULT_VERY_LARGE_EVENT_THRESHOLD) {
            $cap = min($cap, 32);
        } elseif ($eventCount > self::DEFAULT_LARGE_EVENT_THRESHOLD) {
            $cap = min($cap, 36);
        } else {
            $cap = min($cap, 48);
        }

        return max(20, $cap);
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

    private function materialSoftGainEpsilon(float $softPenalty): float
    {
        return max(0.5, abs($softPenalty) * 0.0025);
    }

    /**
     * @param  list<int>  $left
     * @param  list<int>  $right
     * @return list<int>
     */
    private function mergeFocusIndexes(array $left, array $right): array
    {
        $merged = [];
        foreach ($left as $idx) {
            $merged[(int) $idx] = true;
        }
        foreach ($right as $idx) {
            $merged[(int) $idx] = true;
        }

        return $this->trimIndexes(array_map('intval', array_keys($merged)));
    }

    /**
     * @param  list<int>  $indexes
     * @return list<int>
     */
    private function trimIndexes(array $indexes): array
    {
        if (count($indexes) <= self::DEFAULT_PARENT_CONFLICT_FOCUS_LIMIT) {
            return array_values($indexes);
        }

        return array_slice(array_values($indexes), 0, self::DEFAULT_PARENT_CONFLICT_FOCUS_LIMIT);
    }
}
