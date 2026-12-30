<?php

namespace App\Scheduling;

use App\Support\Scheduling\WeekPattern;

/**
 * Builds a week in three movements, the way strong timetablers do.
 *
 *  1. Build. The hardest lectures go first — the fewest places to go, the
 *     biggest sections, the labs, the busiest teachers, the longest — each to
 *     the place that clashes least with what is already placed and, among
 *     those, the one the soft rules like best.
 *  2. Mend. `ConflictRepair` moves the lectures still caught in a clash until
 *     none is; what cannot be mended in time is taken off the week and listed
 *     as still to place, with the reason.
 *  3. Polish. Simulated annealing over moves that keep every hard rule: a
 *     lecture moved to another free place, kept when the soft rules like the
 *     week better, and now and then when they like it a little worse, less
 *     often as the search cools, so it does not settle in the first dip.
 *     Each move is weighed by what it changes (`SoftLedger`) rather than by
 *     scoring the whole week, so the polish tries thousands of moves where
 *     it once tried a few dozen in the same time.
 *
 * Every movement is timed and its progress kept (`trajectory`), so the board
 * can show how the week got where it is.
 */
final class HybridScheduler implements TimetableEngine
{
    /** Share of the time budget the mending may use (building takes what it takes). */
    private const MEND_SHARE = 0.6;

    /** Candidates scored by the soft rules when the build chooses among equally clean places. */
    private const BUILD_SHORTLIST = 40;

    /** Candidates looked at for a polishing move. */
    private const POLISH_TRIES = 10;

    /** At most this many points of progress are kept. */
    private const TRAJECTORY_LIMIT = 240;

    /**
     * The polish stops once this long has brought less than `LOW_GAIN` of
     * the penalty off: past that point a whole term's week went on for most
     * of a minute for a fraction of a percent.
     */
    private const LOW_GAIN_SECONDS = 3.0;

    private const LOW_GAIN = 0.001;

    private HardConstraintValidator $validator;

    private SoftConstraintScorer $softScorer;

    private SeededRandom $rng;

    /** @var array<int, CandidatePool> */
    private array $pools = [];

    /** @var callable|null fn(float, array): void */
    private $progressReporter = null;

    /**
     * What the run is doing, told with its progress (`TimetableEngine`):
     * the movement, the clashes left while it mends, the best penalty yet.
     *
     * @var array{phase: string, hard?: int, best?: float}
     */
    private array $state = ['phase' => 'build'];

    private float $startedAt = 0.0;

    /** @var list<array{t:int,phase:string,hard:int,soft:?float}> */
    private array $trajectory = [];

    /**
     * Each stream's week as placed: stream => day => lecture => its start,
     * end and weeks (PlacementEvent::$streams).
     *
     * @var array<string, array<string, array<int, array{0: int, 1: int, 2: string}>>>
     */
    private array $streamWeek = [];

    /**
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, GridCell>  $gridCells
     * @param  list<RoomRef>  $rooms
     * @param  array<string, RoomRef>  $roomById
     * @param  array<int, CandidatePool>|null  $prebuilt  the places each lecture could go, when the caller has them already
     */
    public function __construct(
        private readonly ScheduleSettings $settings,
        private readonly array $events,
        private readonly array $gridCells,
        private readonly array $rooms,
        private readonly array $roomById,
        private readonly SchedulingContext $ctx,
        private readonly float $maxSeconds,
        ?int $seed,
        private ?TimeGrid $timeGrid = null,
        private readonly ?array $prebuilt = null,
    ) {
        $this->timeGrid ??= TimeGrid::for($settings);
        $this->validator = new HardConstraintValidator;
        $this->softScorer = new SoftConstraintScorer;
        $this->rng = new SeededRandom($seed);
    }

    /** Receives progress as a fraction in [0, 1], and what the run is doing. */
    public function setProgressReporter(?callable $reporter): void
    {
        $this->progressReporter = $reporter;
    }

    /**
     * @return array{
     *     assignments: array<int, Placement>,
     *     unplaced: list<int>,
     *     hard_violations: int,
     *     hard_breakdown: array<string, int>,
     *     hard_errors: list<string>,
     *     soft_penalty: float,
     *     trajectory: list<array{t:int,phase:string,hard:int,soft:?float}>,
     *     phases: array<string, array<string, int|float>>
     * }
     */
    public function solve(): array
    {
        $this->startedAt = microtime(true);
        $this->state = ['phase' => 'build'];
        $deadline = $this->startedAt + max(1.0, $this->maxSeconds);
        $this->pools = $this->prebuilt ?? CandidatePools::build(
            $this->settings,
            $this->events,
            $this->rooms,
            $this->timeGrid,
            $this->ctx,
            fn (float $f) => $this->report(0.02 * $f),
        );
        $repair = new ConflictRepair($this->settings, $this->events, $this->roomById, $this->ctx, $this->pools, $this->rng);

        // 1. Build.
        [$assignments, $nowhere] = $this->build();
        $builtHard = $repair->evaluate($assignments)['count'];
        // With how often students the plans send together are given two lectures at once.
        $phases = ['build' => ['ms' => $this->elapsedMs(), 'hard' => $builtHard, 'nowhere' => count($nowhere), 'stream_overlaps' => $this->streamOverlapsIn($assignments)]];
        $this->mark('build', $builtHard, null);
        $this->report(0.15);

        // 2. Mend.
        $this->state['phase'] = 'repair';
        $mendStarted = $this->elapsedMs();
        $mendDeadline = min($deadline, microtime(true) + ($deadline - microtime(true)) * self::MEND_SHARE);
        $mended = $repair->resolve($assignments, $mendDeadline, function (int $step, int $hard) use ($mendDeadline): void {
            if ($step % 4 === 0) {
                $this->mark('repair', $hard, null);
            }
            $this->report(0.15 + 0.55 * $this->share($mendDeadline));
        });
        $assignments = $mended['assignments'];
        $unplaced = $nowhere;
        $ejected = 0;
        if ($mended['hard'] > 0) {
            $left = $repair->eject($assignments);
            $assignments = $left['assignments'];
            $ejected = count($left['unplaced']);
            $unplaced = array_values(array_merge($unplaced, $left['unplaced']));
        }
        $soft = $this->softPenalty($assignments);
        $phases['repair'] = [
            'ms' => $this->elapsedMs() - $mendStarted,
            'steps' => $mended['steps'],
            'hard_before' => $builtHard,
            'hard_after' => $mended['hard'],
            'taken_off' => $ejected,
        ];
        $this->mark('repair', 0, $soft);
        $this->report(0.72);

        // 3. Polish.
        $this->state['phase'] = 'polish';
        $polishStarted = $this->elapsedMs();
        $softBefore = $soft;
        $mendedWeek = $assignments;
        [$assignments, $soft, $moves, $kept] = $this->anneal($assignments, $soft, $deadline);
        $final = $this->validator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx);
        if ($final['count'] > 0) {
            // Every move goes to a free place no wall forbids, so this does not
            // happen; were it to, the week as mended is the one handed back.
            $assignments = $mendedWeek;
            $soft = $softBefore;
            $final = $this->validator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx);
        }
        $phases['polish'] = [
            'ms' => $this->elapsedMs() - $polishStarted,
            'moves' => $moves,
            'kept' => $kept,
            'soft_before' => round($softBefore, 3),
            'soft_after' => round($soft, 3),
            'stream_overlaps' => $this->streamOverlapsIn($assignments),
        ];
        $this->mark('polish', 0, $soft);
        $this->report(0.98);

        return [
            'assignments' => $assignments,
            'unplaced' => $unplaced,
            'hard_violations' => $final['count'],
            'hard_breakdown' => $final['by_constraint'],
            'hard_errors' => $final['errors'],
            'soft_penalty' => $soft,
            'trajectory' => $this->trajectory,
            'phases' => $phases,
        ];
    }

    /** @return array<int, CandidatePool> every place each lecture could go */
    public function pools(): array
    {
        return $this->pools;
    }

    private function poolOf(int $index): CandidatePool
    {
        return $this->pools[$index] ?? CandidatePool::empty();
    }

    /* ---- 1. Build ------------------------------------------------------------------------ */

    /**
     * @return array{0: array<int, Placement>, 1: list<int>} the week, and the lectures with nowhere at all to go
     */
    private function build(): array
    {
        $assignments = [];
        $nowhere = [];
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
                $nowhere[] = $event->index;
            } else {
                $open[] = $event;
            }
        }

        $busiest = static fn (PlacementEvent $event): int => max(array_map(
            static fn (string $id) => $lecturesOf[$id] ?? 0,
            $event->teacherIds(),
        ));
        usort($open, fn (PlacementEvent $a, PlacementEvent $b) => [
            count($this->pools[$a->index]), -$a->enrollment, -(int) $a->requiresLab,
            -$busiest($a), -$a->duration($this->settings), $a->index,
        ] <=> [
            count($this->pools[$b->index]), -$b->enrollment, -(int) $b->requiresLab,
            -$busiest($b), -$b->duration($this->settings), $b->index,
        ]);

        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments);
        $this->streamOverlapsIn($assignments);
        $total = max(1, count($open));
        foreach ($open as $done => $event) {
            $chosen = $this->cleanestPlace($event, $occupancy, $assignments);
            $assignments[$event->index] = $chosen;
            $occupancy->add($event, $chosen);
            $this->enterStreams($event, $chosen);
            if ($done % 50 === 0) {
                $this->report(0.02 + 0.13 * $done / $total);
            }
        }
        ksort($assignments);

        return [$assignments, $nowhere];
    }

    /**
     * The least clashing place; among equally clean ones, a few the soft rules
     * are asked about, and the one they like best (a wall-free one first).
     *
     * @param  array<int, Placement>  $assignments
     */
    private function cleanestPlace(PlacementEvent $event, Occupancy $occupancy, array $assignments): Placement
    {
        $tied = $this->leastClashing($event, $occupancy);
        // Among places equally clean, the ones that meet fewest lectures of its
        // streams: the students the plans send together, kept able to attend all.
        if ($event->streams !== [] && count($tied) > 1) {
            $met = [];
            $fewest = PHP_INT_MAX;
            foreach ($tied as $candidate) {
                $at = $candidate->day.'|'.$candidate->startMin;
                $met[$at] ??= $this->streamOverlaps($event, $candidate);
                $fewest = min($fewest, $met[$at]);
            }
            $tied = array_values(array_filter($tied, fn (Placement $candidate) => $met[$candidate->day.'|'.$candidate->startMin] === $fewest));
        }

        $shortlist = count($tied) <= self::BUILD_SHORTLIST ? $tied : $this->pick($tied, self::BUILD_SHORTLIST);
        $best = null;
        $bestScore = INF;
        $fallback = null;
        foreach ($shortlist as $candidate) {
            if ($this->ctx->scoped()->forbidsCandidate($event, $candidate, $assignments, $this->events)) {
                $fallback ??= $candidate;

                continue;
            }
            $score = $this->softScorer->candidateValueOrderingScore($event, $candidate, $this->settings, $this->gridCells, $this->ctx)
                + $this->rng->nextFloat() * 1e-6;
            if ($score < $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        return $best ?? $fallback ?? $tied[0];
    }

    /**
     * The places that clash least with what is placed, in the pool's order.
     *
     * A start's clashes with the section and the teachers are the same in
     * every room, so they are counted once a start, and a start already worse
     * than the best place found is passed over whole: the answer is the one
     * weighing every place in turn gives, without weighing most of them.
     *
     * @return list<Placement>
     */
    private function leastClashing(PlacementEvent $event, Occupancy $occupancy): array
    {
        $pool = $this->poolOf($event->index);
        $least = PHP_INT_MAX;
        $tied = [];
        foreach (array_keys($pool->cells()) as $c) {
            $rooms = $pool->roomsAt($c);
            $time = $occupancy->timeClashes($event, $pool->place($c, $rooms[0]));
            if ($time > $least) {
                continue;
            }
            foreach ($rooms as $roomId) {
                $candidate = $pool->place($c, $roomId);
                $clashes = $time + $occupancy->roomClashes($event, $candidate);
                if ($clashes < $least) {
                    $least = $clashes;
                    $tied = [$candidate];
                } elseif ($clashes === $least) {
                    $tied[] = $candidate;
                }
            }
        }

        return $tied;
    }

    /* ---- 3. Polish ------------------------------------------------------------------------- */

    /**
     * @param  array<int, Placement>  $assignments  a week that keeps every hard rule
     * @return array{0: array<int, Placement>, 1: float, 2: int, 3: int} the best week, its penalty, moves tried, moves kept
     */
    private function anneal(array $assignments, float $soft, float $deadline): array
    {
        $movable = [];
        foreach ($assignments as $index => $placement) {
            if (! $this->events[$index]->isFixed() && count($this->pools[$index] ?? []) > 1) {
                $movable[] = (int) $index;
            }
        }
        if ($movable === [] || $soft <= 0.0) {
            return [$assignments, $soft, 0, 0];
        }

        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments);
        $this->streamOverlapsIn($assignments);
        $ledger = new SoftLedger($this->settings, $this->events, $this->roomById, $this->gridCells, $this->ctx);
        $ledger->load($assignments);
        $best = $assignments;
        $bestSoft = $soft;
        $temperature = max(0.5, $soft * 0.03);
        $moves = 0;
        $kept = 0;
        $lastGain = 0;
        // A week that has stopped getting better stops being polished.
        $patience = max(300, count($movable) * 6);
        $polishStart = microtime(true);
        $windowStart = $polishStart;
        $windowSoft = $bestSoft;

        while (microtime(true) < $deadline && $moves - $lastGain < $patience) {
            if (($moves & 4095) === 4095) {
                $now = microtime(true);
                if ($now - $windowStart >= self::LOW_GAIN_SECONDS) {
                    if ($windowSoft - $bestSoft < $windowSoft * self::LOW_GAIN) {
                        break;
                    }
                    $windowStart = $now;
                    $windowSoft = $bestSoft;
                }
            }
            $moves++;
            $index = $movable[$this->rng->nextInt(0, count($movable) - 1)];
            $event = $this->events[$index];
            $current = $assignments[$index];
            $occupancy->remove($event, $current);
            $this->leaveStreams($event, $current);
            $streamsBefore = $event->streams === [] ? 0 : $this->streamOverlaps($event, $current);

            $candidate = null;
            $pool = $this->pools[$index];
            // A lecture bending the rule let bend looks harder for a place that does not.
            $relaxation = $this->ctx->relaxation;
            $tries = $relaxation !== null && $relaxation->perLecture() && $relaxation->breaks($event, $current)
                ? 4 * self::POLISH_TRIES
                : self::POLISH_TRIES;
            for ($try = 0; $try < $tries; $try++) {
                $option = $pool->at($this->rng->nextInt(0, count($pool) - 1));
                if ($relaxation !== null && $relaxation->adds($event, $current, $option)) {
                    continue;
                }
                if ($option !== $current && $occupancy->clashes($event, $option) === 0
                    && ($event->streams === [] || $this->streamOverlaps($event, $option) <= $streamsBefore)
                    && ! $this->ctx->scoped()->forbidsCandidate($event, $option, $assignments, $this->events)) {
                    $candidate = $option;
                    break;
                }
            }
            if ($candidate === null) {
                $occupancy->add($event, $current);
                $this->enterStreams($event, $current);

                continue;
            }

            // A free place, no wall in the way, the lecture's length unchanged:
            // nothing the validator holds the week to can come of the move, so
            // the week is weighed by what the move changes and nothing more.
            $delta = $ledger->delta($index, $candidate);
            $accept = $delta <= 0 || $this->rng->nextFloat() < exp(-$delta / max(0.01, $temperature));
            if ($accept) {
                $ledger->move($index, $candidate);
                $assignments[$index] = $candidate;
                $soft = $ledger->total();
                $occupancy->add($event, $candidate);
                $this->enterStreams($event, $candidate);
                $kept++;
                if ($soft < $bestSoft - 1e-6) {
                    $best = $assignments;
                    $bestSoft = $soft;
                    $lastGain = $moves;
                    $this->mark('polish', 0, $soft);
                }
            } else {
                $occupancy->add($event, $current);
                $this->enterStreams($event, $current);
            }
            $temperature *= 0.995;
            // Thousands of moves a second now: progress is told every so many.
            if (($moves & 63) === 0) {
                $this->report(0.72 + 0.26 * min(1.0, (microtime(true) - $polishStart) / max(0.001, $deadline - $polishStart)));
            }
        }

        return [$best, $bestSoft, $moves, $kept];
    }

    /* ---- Streams ----------------------------------------------------------------------------- */

    private function enterStreams(PlacementEvent $event, Placement $placement): void
    {
        foreach ($event->streams as $stream) {
            $this->streamWeek[$stream][$placement->day][$event->index] = [$placement->startMin, $placement->endMin, $placement->weeks];
        }
    }

    private function leaveStreams(PlacementEvent $event, Placement $placement): void
    {
        foreach ($event->streams as $stream) {
            unset($this->streamWeek[$stream][$placement->day][$event->index]);
        }
    }

    /** How many lectures of its streams a lecture would meet there. */
    private function streamOverlaps(PlacementEvent $event, Placement $placement): int
    {
        $met = 0;
        foreach ($event->streams as $stream) {
            foreach ($this->streamWeek[$stream][$placement->day] ?? [] as $index => [$start, $end, $weeks]) {
                if ($index !== $event->index && $start < $placement->endMin && $placement->startMin < $end
                    && WeekPattern::overlaps($weeks, $placement->weeks)) {
                    $met++;
                }
            }
        }

        return $met;
    }

    /**
     * The streams' week, made again from a whole week, and how many times two
     * lectures of one stream meet in it.
     *
     * @param  array<int, Placement>  $assignments
     */
    private function streamOverlapsIn(array $assignments): int
    {
        $this->streamWeek = [];
        foreach ($assignments as $index => $placement) {
            $event = $this->events[$index] ?? null;
            if ($event !== null && $event->streams !== []) {
                $this->enterStreams($event, $placement);
            }
        }
        $met = 0;
        foreach ($assignments as $index => $placement) {
            $event = $this->events[$index] ?? null;
            if ($event !== null && $event->streams !== []) {
                $met += $this->streamOverlaps($event, $placement);
            }
        }

        return intdiv($met, 2);
    }

    /* ---- Bookkeeping ------------------------------------------------------------------------ */

    /** @param array<int, Placement> $assignments */
    private function softPenalty(array $assignments): float
    {
        return $this->softScorer->penalty($assignments, $this->events, $this->settings, $this->roomById, $this->gridCells, $this->ctx);
    }

    private function mark(string $phase, int $hard, ?float $soft): void
    {
        $this->state = ['phase' => $phase, 'hard' => $hard] + ($soft === null ? array_intersect_key($this->state, ['best' => true]) : ['best' => round($soft, 3)]);
        $this->trajectory[] = [
            't' => $this->elapsedMs(),
            'phase' => $phase,
            'hard' => $hard,
            'soft' => $soft === null ? null : round($soft, 3),
        ];
        if (count($this->trajectory) > self::TRAJECTORY_LIMIT) {
            // Every other point of the older half goes; the latest stay sharp.
            $half = intdiv(count($this->trajectory), 2);
            $older = array_values(array_filter(
                array_slice($this->trajectory, 0, $half),
                static fn (array $point, int $i) => $i % 2 === 0,
                ARRAY_FILTER_USE_BOTH,
            ));
            $this->trajectory = array_merge($older, array_slice($this->trajectory, $half));
        }
    }

    private function elapsedMs(): int
    {
        return (int) round((microtime(true) - $this->startedAt) * 1000);
    }

    /** How far through a stretch that ends at $until the clock is, measured from the start of the run. */
    private function share(float $until): float
    {
        $span = max(0.001, $until - $this->startedAt);

        return max(0.0, min(1.0, (microtime(true) - $this->startedAt) / $span));
    }

    private function report(float $fraction): void
    {
        if ($this->progressReporter !== null) {
            ($this->progressReporter)(max(0.0, min(1.0, $fraction)), $this->state);
        }
    }

    /**
     * @param  list<Placement>  $items
     * @return list<Placement>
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
