<?php

namespace App\Scheduling;

final class BacktrackingScheduler implements TimetableEngine
{
    private const DEFAULT_FAILED_STATE_CACHE_MAX = 20_000;

    private const DEFAULT_FAILED_STATE_CACHE_MIN_DEPTH = 6;

    private const DEFAULT_DYNAMIC_MCV_SAMPLE_SIZE = 28;

    private const DEFAULT_FORWARD_CHECK_SAMPLE_SIZE = 14;

    private const DEFAULT_HARDEST_UNSCHEDULED_LIMIT = 8;

    private const DEFAULT_PROGRESS_PROBE_INTERVAL = 256;

    /**
     * Variable ordering only needs exact domain sizes for constrained events;
     * past this many feasible candidates an event counts as "roomy" and the
     * static order breaks the tie. Ordering only — the search stays complete.
     */
    private const MCV_COUNT_CAP = 48;

    /** Soft-improvement pass limits: its own time budget and candidates per event. */
    private const SOFT_IMPROVE_MAX_SECONDS = 6.0;

    private const SOFT_IMPROVE_CANDIDATES = 60;

    /** @var callable|null fn(float, array): void */
    private $progressReporter = null;

    /** The search, or the polish of the week it found (`TimetableEngine`). */
    private string $phase = 'search';

    /** The polished week's penalty so far, once there is a week to polish. */
    private ?float $polishBest = null;

    private float $lastProgressAt = 0.0;

    private int $backtracks = 0;

    private int $recursiveSteps = 0;

    private int $candidateChecks = 0;

    private int $prunedBranches = 0;

    private int $forwardCheckPrunes = 0;

    private int $failedStateCacheHits = 0;

    private int $symmetryPrunes = 0;

    private int $maxDepth = 0;

    private int $precomputeCandidatesTotal = 0;

    private float $precomputeSeconds = 0.0;

    private array $dayOrder;

    private array $dayRank = [];

    private float $deadline = 0.0;

    private ?string $terminationReason = null;

    private ?string $terminationDetail = null;

    private array $lastHardestUnscheduled = [];

    private HardConstraintValidator $hardValidator;

    private SoftConstraintScorer $softScorer;

    /** @var array<int, CandidatePool> each lecture's places, best first */
    private array $precomputedCandidates = [];

    /** @var array<int, int> */
    private array $initialDomainCountByEvent = [];

    /** @var array<int, PlacementEvent> */
    private array $eventByIndex = [];

    /** @var list<int> */
    private array $nonFixedStaticOrder = [];

    /** @var array<string, list<int>> */
    private array $eventsByInstructor = [];

    /** @var array<string, list<int>> */
    private array $eventsBySection = [];

    /** @var array<string, list<int>> */
    private array $eventsBySectionInstructor = [];

    /** @var array<int, list<int>> */
    private array $siblingEventsByEventIndex = [];

    /** @var array<int, int> */
    private array $siblingPositionByEventIndex = [];

    /** @var array<string, int> */
    private array $slotCountByDay = [];

    /**
     * Dead ends already met, by the state's hash (see `zobrist()`): eight
     * bytes each. They were once the whole week written out — a term's is
     * some ninety kilobytes — twenty thousand of them, and a search of a
     * whole term ran the process out of memory remembering them.
     *
     * @var array<int, true>
     */
    private array $failedStateCache = [];

    /** @var array<int, int> the remembered states in a ring, the oldest overwritten first */
    private array $failedStateRing = [];

    private int $failedStateNext = 0;

    /** Chooses the places the soft rules' last pass weighs. */
    private SeededRandom $rng;

    private int $failedStateCacheMax;

    private int $failedStateCacheMinDepth;

    private int $dynamicMcvSampleSize;

    private int $forwardCheckSampleSize;

    private int $hardestUnscheduledLimit;

    /** Whether the week should be spread rather than stacked at its earliest hours. */
    private bool $spreadsOverDay = true;

    private int $progressProbeInterval;

    /**
     * Memory the search may take before it stops, in bytes (0: no ceiling).
     *
     * An exhaustive search holds the places left at every level it has gone
     * down, and a term is three thousand levels deep: on a whole term it ran
     * the process out of memory, which killed the run outright. Stopped here
     * instead, it ends like a search out of time — the hybrid builds the
     * week — with a quarter of the memory left for that.
     */
    private int $memoryCeiling = 0;

    public function __construct(
        private ScheduleSettings $settings,
        private array $events,
        private array $gridCells,
        private array $rooms,
        private array $roomById,
        private SchedulingContext $ctx,
        private int $maxBacktracks,
        private float $maxSeconds,
        private int $maxRecursiveSteps,
        private array $tuning = [],
        private ?TimeGrid $timeGrid = null,
    ) {
        // Where a lecture may start depends on how long it is, so the grid is
        // asked per event rather than being one list of equal blocks.
        $this->timeGrid ??= TimeGrid::for($settings);
        $this->hardValidator = new HardConstraintValidator;
        $this->softScorer = new SoftConstraintScorer;
        $this->rng = new SeededRandom(7);
        $this->dayOrder = $settings->enabledStudyDayKeys();
        $this->dayRank = array_flip($this->dayOrder);

        $this->failedStateCacheMax = $this->tuningInt('failed_state_cache_max', self::DEFAULT_FAILED_STATE_CACHE_MAX, 0);
        $this->failedStateCacheMinDepth = $this->tuningInt('failed_state_cache_min_depth', self::DEFAULT_FAILED_STATE_CACHE_MIN_DEPTH, 1);
        $this->dynamicMcvSampleSize = $this->tuningInt('dynamic_mcv_sample_size', self::DEFAULT_DYNAMIC_MCV_SAMPLE_SIZE, 1);
        $this->forwardCheckSampleSize = $this->tuningInt('forward_check_sample_size', self::DEFAULT_FORWARD_CHECK_SAMPLE_SIZE, 1);
        $this->hardestUnscheduledLimit = $this->tuningInt('hardest_unscheduled_limit', self::DEFAULT_HARDEST_UNSCHEDULED_LIMIT, 1);
        $this->spreadsOverDay = $this->settings->getSoft('spread_over_day')['enabled'];
        $this->progressProbeInterval = $this->tuningInt('progress_probe_interval', self::DEFAULT_PROGRESS_PROBE_INTERVAL, 1);
        $limit = self::bytes((string) ini_get('memory_limit'));
        $this->memoryCeiling = $limit > 0 ? (int) ($limit * 0.75) : 0;

        foreach ($this->events as $event) {
            $this->eventByIndex[$event->index] = $event;
            // A co-taught section's meetings belong to each of its teachers.
            foreach ($event->teacherIds() as $teacherId) {
                $this->eventsByInstructor[$teacherId][] = $event->index;
            }
            $this->eventsBySection[$event->courseSectionId][] = $event->index;
            $this->eventsBySectionInstructor[$event->sectionInstructorId][] = $event->index;
        }

        foreach ($this->eventsBySectionInstructor as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            sort($indexes);
            foreach ($indexes as $pos => $idx) {
                $this->siblingEventsByEventIndex[$idx] = $indexes;
                $this->siblingPositionByEventIndex[$idx] = $pos;
            }
        }

        $slotSets = [];
        foreach ($this->gridCells as $cell) {
            $slotSets[$cell->day][$cell->startMin.'|'.$cell->endMin] = true;
        }
        foreach ($slotSets as $day => $slots) {
            $this->slotCountByDay[$day] = count($slots);
        }
    }

    /** Receives progress as a fraction in [0, 1], and what the run is doing, at most every half second. */
    public function setProgressReporter(?callable $reporter): void
    {
        $this->progressReporter = $reporter;
    }

    private function report(float $fraction, bool $force = false): void
    {
        if ($this->progressReporter === null) {
            return;
        }
        $now = microtime(true);
        if (! $force && $now - $this->lastProgressAt < 0.5) {
            return;
        }
        $this->lastProgressAt = $now;
        // The search tells how deep it has got; the polish, the penalty it has brought the week to.
        $state = $this->phase === 'polish'
            ? ['phase' => 'polish', 'hard' => 0] + ($this->polishBest === null ? [] : ['best' => round($this->polishBest, 3)])
            : ['phase' => 'search', 'placed' => $this->maxDepth, 'total' => count($this->events)];
        ($this->progressReporter)(max(0.0, min(1.0, $fraction)), $state);
    }

    public function solve(): array
    {
        $this->resetDiagnostics();
        $this->phase = 'search';
        $this->polishBest = null;
        $this->deadline = microtime(true) + $this->maxSeconds;

        $assignments = [];
        foreach ($this->events as $event) {
            if ($event->isFixed() && $event->fixed !== null) {
                $assignments[$event->index] = $event->fixed;
            }
        }

        $state = $this->buildInitialState($assignments);

        $baseHardEval = $this->hardValidator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx);
        if (($baseHardEval['count'] ?? 0) > 0) {
            $this->setTermination('base_hard_conflict');

            return [
                'ok' => false,
                'reason' => 'baseDraft fixed sessions conflict with hard constraints',
                'hard_count' => $baseHardEval['count'],
                'hard_breakdown' => $baseHardEval['by_constraint'],
                'hard_errors' => $baseHardEval['errors'],
                'diagnostics' => $this->getDiagnostics(),
            ];
        }

        if ($this->limitExceeded()) {
            return $this->terminateFailureResponse();
        }

        $candidateBuild = $this->prepareCandidatePools();
        if (! $candidateBuild['ok']) {
            return [
                'ok' => false,
                'reason' => $candidateBuild['reason'],
                'diagnostics' => $this->getDiagnostics(),
            ];
        }

        $impossible = $this->precheckImpossible($state);
        if ($impossible !== null) {
            $this->setTermination('precheck_impossible', $impossible);

            return [
                'ok' => false,
                'reason' => $impossible,
                'diagnostics' => $this->getDiagnostics(),
            ];
        }

        $this->report(0.15, true);
        $result = $this->search($state, 0);
        if ($result !== null) {
            // Bounded by its own time budget, so it now runs for large timetables too.
            $this->report(0.9, true);
            $improved = $this->localSoftImprove($result);

            return [
                'ok' => true,
                'assignments' => $improved,
                'diagnostics' => $this->getDiagnostics(),
            ];
        }

        $this->lastHardestUnscheduled = $this->hardestUnscheduledEvents($state);

        return $this->terminateFailureResponse();
    }

    public function getBacktracks(): int
    {
        return $this->backtracks;
    }

    public function getRecursiveSteps(): int
    {
        return $this->recursiveSteps;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDiagnostics(): array
    {
        return [
            'termination_reason' => $this->terminationReason,
            'termination_detail' => $this->terminationDetail,
            'backtracks' => $this->backtracks,
            'recursive_steps' => $this->recursiveSteps,
            'candidate_checks' => $this->candidateChecks,
            'pruned_branches' => $this->prunedBranches,
            'forward_check_prunes' => $this->forwardCheckPrunes,
            'failed_state_cache_hits' => $this->failedStateCacheHits,
            'failed_state_cache_size' => count($this->failedStateCache),
            'symmetry_prunes' => $this->symmetryPrunes,
            'max_depth' => $this->maxDepth,
            'precompute_candidates_total' => $this->precomputeCandidatesTotal,
            'precompute_seconds' => round($this->precomputeSeconds, 6),
            'hardest_unscheduled_events' => $this->lastHardestUnscheduled,
        ];
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     * @return array<int, Placement>|null
     */
    private function search(array &$state, int $depth): ?array
    {
        $this->recursiveSteps++;
        if ($depth > $this->maxDepth) {
            $this->maxDepth = $depth;
        }

        if ($this->limitExceeded()) {
            return null;
        }

        if ($state['assigned_count'] >= count($this->events)) {
            return $state['assignments'];
        }

        $next = $this->pickNextEvent($state);
        if ($next === null) {
            return $state['assignments'];
        }

        $eventIndex = $next['index'];
        if ($next['domain_count'] < 1) {
            $this->prunedBranches++;

            return null;
        }

        $event = $this->eventByIndex[$eventIndex] ?? null;
        if ($event === null) {
            $this->prunedBranches++;

            return null;
        }

        // Only the starts it may take are kept at this level, not every place:
        // a term is three thousand levels deep, and a list of every place at
        // each of them was what the search's memory went on.
        $pool = $this->precomputedCandidates[$eventIndex] ?? null;
        $starts = $pool === null ? [] : $this->orderedStarts($event, $pool, $state);
        if ($starts === []) {
            $this->prunedBranches++;

            return null;
        }

        foreach ($starts as $c) {
            // What is placed is put back as it was after each try, so the
            // start, checked once, holds for every room at it.
            foreach ($pool->roomsAt($c) as $roomId) {
                if ($this->limitExceeded()) {
                    return null;
                }

                $candidate = $pool->place($c, $roomId);
                if (! $this->roomFeasible($event, $candidate, $state)) {
                    continue;
                }

                if ($this->violatesSymmetry($event, $candidate, $state)) {
                    $this->symmetryPrunes++;
                    $this->prunedBranches++;

                    continue;
                }

                $this->storePlacementInState($event, $candidate, $state);

                $childKey = $this->buildStateKey($state, $depth + 1);
                if ($childKey !== null && isset($this->failedStateCache[$childKey])) {
                    $this->failedStateCacheHits++;
                    $this->removeCandidate($event, $state);
                    $this->backtracks++;

                    continue;
                }

                if (! $this->forwardCheckingFails($state, $eventIndex)) {
                    $sub = $this->search($state, $depth + 1);
                    if ($sub !== null) {
                        return $sub;
                    }
                } else {
                    $this->forwardCheckPrunes++;
                    $this->prunedBranches++;
                }

                if ($childKey !== null) {
                    $this->rememberFailedState($childKey);
                }

                $this->removeCandidate($event, $state);
                $this->backtracks++;
            }
        }

        return null;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function precheckImpossible(array $state): ?string
    {
        $boundFailure = $this->crudeBoundsFail();
        if ($boundFailure !== null) {
            return $boundFailure;
        }

        $weeklyFailure = $this->instructorWeeklyLoadImpossible($state);
        if ($weeklyFailure !== null) {
            return $weeklyFailure;
        }

        $maxDailyFailure = $this->maxDailyLecturesImpossible($state);
        if ($maxDailyFailure !== null) {
            return $maxDailyFailure;
        }

        return null;
    }

    /**
     * @return array{ok:bool,reason?:string}
     */
    private function prepareCandidatePools(): array
    {
        $startedAt = microtime(true);
        $this->precomputedCandidates = [];
        $this->initialDomainCountByEvent = [];
        $this->precomputeCandidatesTotal = 0;

        $probe = 0;
        $places = new PlacementCache;
        $suitableByKind = [];
        $busyRooms = $this->ctx->roomBusyWindowsByRoomId !== [];

        foreach ($this->events as $event) {
            if ($event->isFixed()) {
                continue;
            }

            // The rooms that may take it at all, in the order they are tried
            // (one list for every lecture of the same course and size, kept
            // once however many starts use it); then each start in turn: its
            // teachers' closed times and its soft ordering score depend on
            // the time alone, so they are asked once a start, not once a place.
            $kind = $event->courseId.'|'.$event->enrollment.'|'.($event->requiresLab ? 'lab' : 'room');
            if (! isset($suitableByKind[$kind])) {
                $ids = array_values(array_map(
                    static fn (RoomRef $room) => $room->id,
                    array_filter($this->rooms, fn (RoomRef $room) => CandidatePools::roomSuits($this->settings, $event, $room)),
                ));
                usort($ids, 'strcmp');
                $suitableByKind[$kind] = $ids;
            }
            $suitable = $suitableByKind[$kind];
            $starts = [];
            foreach ($this->timeGrid->cellsFor($event->duration($this->settings)) as $cell) {
                $probe += max(1, count($this->rooms));
                if ($probe >= $this->progressProbeInterval) {
                    $probe = 0;
                    if ($this->limitExceeded()) {
                        $this->precomputeSeconds = microtime(true) - $startedAt;

                        return [
                            'ok' => false,
                            'reason' => 'backtracking terminated while preparing candidates',
                        ];
                    }
                }
                if ($suitable === []) {
                    continue;
                }

                $probePlacement = $places->get($cell, $suitable[0]);
                if ($this->settings->isHardEnabled('instructor_availability')
                    && ! $this->insideEveryTeachersAvailability($event, $probePlacement)) {
                    continue;
                }
                // Taken by another faculty's timetable in force (Phase 6, step 5).
                $rooms = ! $busyRooms ? $suitable : array_values(array_filter(
                    $suitable,
                    fn (string $roomId) => ! $this->ctx->roomTakenElsewhere($places->get($cell, $roomId)),
                ));
                if ($rooms === []) {
                    continue;
                }

                $starts[] = [
                    'cell' => $cell,
                    'rooms' => $rooms,
                    'score' => $this->softScorer->candidateValueOrderingScore($event, $probePlacement, $this->settings, $this->gridCells, $this->ctx),
                    'day_rank' => $this->dayRank[$cell->day] ?? 99,
                ];
            }

            // Best first: the soft ordering score, then the day, the start, the room.
            usort($starts, function (array $a, array $b): int {
                if ($a['score'] !== $b['score']) {
                    return $a['score'] <=> $b['score'];
                }
                if ($a['day_rank'] !== $b['day_rank']) {
                    return $a['day_rank'] <=> $b['day_rank'];
                }

                return $a['cell']->startMin <=> $b['cell']->startMin;
            });

            $candidates = new CandidatePool(array_column($starts, 'cell'), array_column($starts, 'rooms'), $places);

            $this->precomputedCandidates[$event->index] = $candidates;
            $this->initialDomainCountByEvent[$event->index] = count($candidates);
            $this->precomputeCandidatesTotal += count($candidates);

            if ($candidates->isEmpty()) {
                $this->setTermination('zero_domain_precheck', 'event_index:'.$event->index);
                $this->precomputeSeconds = microtime(true) - $startedAt;

                return [
                    'ok' => false,
                    'reason' => "backtracking precheck failed: event index {$event->index} has zero feasible candidates",
                ];
            }
        }

        $this->precomputeSeconds = microtime(true) - $startedAt;
        $this->buildStaticEventOrder();

        return ['ok' => true];
    }

    private function buildStaticEventOrder(): void
    {
        $rows = [];
        foreach ($this->events as $event) {
            if ($event->isFixed()) {
                continue;
            }
            $rows[] = [
                'index' => $event->index,
                'domain' => $this->initialDomainCountByEvent[$event->index] ?? PHP_INT_MAX,
                'requires_lab' => $event->requiresLab ? 1 : 0,
                'enrollment' => $event->enrollment,
                'instructor_span' => max(array_map(fn (string $t) => count($this->eventsByInstructor[$t] ?? []), $event->teacherIds())),
                'section_span' => count($this->eventsBySection[$event->courseSectionId] ?? []),
                'section_instructor_span' => count($this->eventsBySectionInstructor[$event->sectionInstructorId] ?? []),
            ];
        }

        usort($rows, function (array $a, array $b): int {
            if ($a['domain'] !== $b['domain']) {
                return $a['domain'] <=> $b['domain'];
            }
            if ($a['section_instructor_span'] !== $b['section_instructor_span']) {
                return $b['section_instructor_span'] <=> $a['section_instructor_span'];
            }
            if ($a['section_span'] !== $b['section_span']) {
                return $b['section_span'] <=> $a['section_span'];
            }
            if ($a['requires_lab'] !== $b['requires_lab']) {
                return $b['requires_lab'] <=> $a['requires_lab'];
            }
            if ($a['enrollment'] !== $b['enrollment']) {
                return $b['enrollment'] <=> $a['enrollment'];
            }
            if ($a['instructor_span'] !== $b['instructor_span']) {
                return $b['instructor_span'] <=> $a['instructor_span'];
            }

            return $a['index'] <=> $b['index'];
        });

        $this->nonFixedStaticOrder = [];
        foreach ($rows as $row) {
            $this->nonFixedStaticOrder[] = (int) $row['index'];
        }
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     * @return array{index:int,domain_count:int}|null
     */
    private function pickNextEvent(array $state): ?array
    {
        $unscheduled = [];
        foreach ($this->nonFixedStaticOrder as $index) {
            if (! isset($state['assignments'][$index])) {
                $unscheduled[] = $index;
            }
        }

        if ($unscheduled === []) {
            return null;
        }

        $sampleSize = min(count($unscheduled), max(1, $this->dynamicMcvSampleSize));

        $bestIndex = $unscheduled[0];
        $bestCount = PHP_INT_MAX;

        for ($i = 0; $i < $sampleSize; $i++) {
            $idx = $unscheduled[$i];
            $event = $this->eventByIndex[$idx] ?? null;
            if ($event === null) {
                continue;
            }

            $count = $this->countFeasibleCandidates($event, $state, min($bestCount, self::MCV_COUNT_CAP));
            if ($count < $bestCount) {
                $bestCount = $count;
                $bestIndex = $idx;
            }

            if ($bestCount < 1) {
                break;
            }
        }

        if ($bestCount === PHP_INT_MAX) {
            $bestCount = 0;
        }

        return [
            'index' => $bestIndex,
            'domain_count' => $bestCount,
        ];
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function countFeasibleCandidates(PlacementEvent $event, array $state, int $stopAt = PHP_INT_MAX): int
    {
        $pool = $this->precomputedCandidates[$event->index] ?? null;
        if ($pool === null) {
            return 0;
        }

        // A start whose time is taken is passed over with all its rooms: in a
        // crowded week most are, and each has dozens of rooms.
        $count = 0;
        foreach (array_keys($pool->cells()) as $c) {
            $rooms = $pool->roomsAt($c);
            if (! $this->timeFeasible($event, $pool->place($c, $rooms[0]), $state)) {
                continue;
            }
            foreach ($rooms as $roomId) {
                if ($this->roomFeasible($event, $pool->place($c, $roomId), $state) && ++$count >= $stopAt) {
                    return $count;
                }
            }
        }

        return $count;
    }

    /**
     * The starts this lecture may take now, in the order they are tried, as
     * positions in its pool's starts.
     *
     * The places were ranked once, before anything was placed, so they all
     * say "the earliest hour is best" — which is how a week ends up as a wall
     * at 08:00 and an empty afternoon. When the week is to be spread, what is
     * already placed has a say instead: the emptiest hour first. A start's
     * rooms are tried in the pool's order, so the order is the one weighing
     * every place in turn gave, without weighing the rooms of a taken start.
     *
     * @return list<int>
     */
    private function orderedStarts(PlacementEvent $event, CandidatePool $pool, array $state): array
    {
        $rows = [];
        foreach ($pool->cells() as $c => $cell) {
            $probe = $pool->place($c, $pool->roomsAt($c)[0]);
            if ($this->timeFeasible($event, $probe, $state)) {
                $rows[] = [$this->spreadsOverDay ? $this->crowdAt($probe, $state) : 0, $c];
            }
        }
        if ($this->spreadsOverDay) {
            usort($rows, static fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        }

        return array_column($rows, 1);
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function hasAnyFeasibleCandidate(PlacementEvent $event, array $state): bool
    {
        return $this->countFeasibleCandidates($event, $state, 1) > 0;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function forwardCheckingFails(array $state, int $lastAssignedEventIndex): bool
    {
        foreach ($this->impactedIndexesForForwardCheck($state, $lastAssignedEventIndex) as $idx) {
            $event = $this->eventByIndex[$idx] ?? null;
            if ($event === null || isset($state['assignments'][$idx])) {
                continue;
            }

            if (! $this->hasAnyFeasibleCandidate($event, $state)) {
                return true;
            }

            if ($this->limitExceeded()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     * @return list<int>
     */
    private function impactedIndexesForForwardCheck(array $state, int $lastAssignedEventIndex): array
    {
        $event = $this->eventByIndex[$lastAssignedEventIndex] ?? null;
        if ($event === null) {
            return [];
        }

        $picked = [];

        foreach ($event->teacherIds() as $teacherId) {
            foreach ($this->eventsByInstructor[$teacherId] ?? [] as $idx) {
                if (! isset($state['assignments'][$idx])) {
                    $picked[$idx] = true;
                }
            }
        }
        foreach ($this->eventsBySection[$event->courseSectionId] ?? [] as $idx) {
            if (! isset($state['assignments'][$idx])) {
                $picked[$idx] = true;
            }
        }

        $added = 0;
        foreach ($this->nonFixedStaticOrder as $idx) {
            if ($added >= $this->forwardCheckSampleSize) {
                break;
            }
            if (isset($state['assignments'][$idx]) || isset($picked[$idx])) {
                continue;
            }
            $picked[$idx] = true;
            $added++;
        }

        return array_map('intval', array_keys($picked));
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function removeCandidate(PlacementEvent $event, array &$state): void
    {
        $placement = $state['assignments'][$event->index] ?? null;
        if ($placement === null) {
            return;
        }

        unset($state['assignments'][$event->index], $state['assigned_keys'][$event->index]);
        $state['assigned_count'] = max(0, $state['assigned_count'] - 1);
        $state['hash'] ^= $this->zobrist($event->index, $placement);

        unset($state['room_day_intervals'][$placement->roomId][$placement->day][$event->index]);
        unset($state['section_day_intervals'][$event->courseSectionId][$placement->day][$event->index]);

        $duration = $this->durationMinutes($placement);
        foreach ($event->teacherIds() as $teacherId) {
            unset($state['instructor_day_intervals'][$teacherId][$placement->day][$event->index]);
            if (isset($state['instructor_day_counts'][$teacherId][$placement->day])) {
                $state['instructor_day_counts'][$teacherId][$placement->day] = max(0, $state['instructor_day_counts'][$teacherId][$placement->day] - 1);
            }
            $state['instructor_weekly_minutes'][$teacherId] = max(0, (int) ($state['instructor_weekly_minutes'][$teacherId] ?? 0) - $this->loadMinutes($event, $teacherId, $duration));
        }

        foreach ($this->bucketsOf($placement) as $bucket) {
            $state['slot_counts'][$bucket] = max(0, (int) ($state['slot_counts'][$bucket] ?? 0) - 1);
        }
    }

    /**
     * The steps of the week a placement occupies, as keys.
     *
     * @return list<string>
     */
    private function bucketsOf(Placement $placement): array
    {
        $step = max(5, $this->settings->stepMinutes());
        $from = intdiv($placement->startMin, $step);
        $to = intdiv(max($placement->startMin + 1, $placement->endMin) - 1, $step);

        $out = [];
        for ($bucket = $from; $bucket <= $to; $bucket++) {
            $out[] = $placement->day.'|'.$bucket;
        }

        return $out;
    }

    /** How many lectures already run alongside this one, at its busiest step. */
    private function crowdAt(Placement $placement, array $state): int
    {
        $worst = 0;
        foreach ($this->bucketsOf($placement) as $bucket) {
            $worst = max($worst, (int) ($state['slot_counts'][$bucket] ?? 0));
        }

        return $worst;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function storePlacementInState(PlacementEvent $event, Placement $placement, array &$state): void
    {
        $index = $event->index;
        $state['assignments'][$index] = $placement;
        $state['assigned_keys'][$index] = $this->placementKey($placement);
        $state['assigned_count']++;
        $state['hash'] ^= $this->zobrist($index, $placement);

        $state['room_day_intervals'][$placement->roomId][$placement->day][$index] = [
            'start' => $placement->startMin,
            'end' => $placement->endMin,
        ];
        $state['section_day_intervals'][$event->courseSectionId][$placement->day][$index] = [
            'start' => $placement->startMin,
            'end' => $placement->endMin,
        ];

        $duration = $this->durationMinutes($placement);
        foreach ($event->teacherIds() as $teacherId) {
            $state['instructor_day_intervals'][$teacherId][$placement->day][$index] = [
                'start' => $placement->startMin,
                'end' => $placement->endMin,
            ];
            $state['instructor_day_counts'][$teacherId][$placement->day] = ((int) ($state['instructor_day_counts'][$teacherId][$placement->day] ?? 0)) + 1;
            $state['instructor_weekly_minutes'][$teacherId] = ((int) ($state['instructor_weekly_minutes'][$teacherId] ?? 0)) + $this->loadMinutes($event, $teacherId, $duration);
        }

        foreach ($this->bucketsOf($placement) as $bucket) {
            $state['slot_counts'][$bucket] = ((int) ($state['slot_counts'][$bucket] ?? 0)) + 1;
        }
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function isCandidateFeasible(PlacementEvent $event, Placement $candidate, array $state): bool
    {
        return $this->timeFeasible($event, $candidate, $state) && $this->roomFeasible($event, $candidate, $state);
    }

    /**
     * What a place asks of its room: big enough, free then, not taken by
     * another faculty's week, and no wall written about it in the way.
     */
    private function roomFeasible(PlacementEvent $event, Placement $candidate, array $state): bool
    {
        if ($this->settings->isCapacityThresholdHard()) {
            $room = $this->roomById[$candidate->roomId] ?? null;
            if ($room === null) {
                return false;
            }
            if ($room->capacity > 0) {
                $ratio = $event->enrollment / $room->capacity;
                if ($ratio > $this->settings->capacityThreshold()) {
                    return false;
                }
            }
        }

        if ($this->settings->isHardEnabled('no_room_overlap')) {
            $roomIntervals = $state['room_day_intervals'][$candidate->roomId][$candidate->day] ?? [];
            if ($this->overlapsAny($roomIntervals, $candidate->startMin, $candidate->endMin)) {
                return false;
            }
        }

        if ($this->ctx->roomTakenElsewhere($candidate)) {
            return false;
        }

        // Rules written about this teacher, room, course, department or
        // college. The search has to ask the same question the final check
        // will: without this, it would build a week around a closed window and
        // only be told afterwards.
        return ! $this->ctx->scoped()->forbidsCandidate($event, $candidate, $state['assignments'], $this->events);
    }

    /**
     * What a start asks whatever the room: its teachers and its section free
     * then, inside the teachers' open hours, and no teacher's day or week past
     * its limit. The same for every room at one start, so a start that fails
     * is passed over with all its rooms unweighed.
     */
    private function timeFeasible(PlacementEvent $event, Placement $candidate, array $state): bool
    {
        $this->candidateChecks++;

        if ($this->settings->isHardEnabled('no_instructor_overlap')) {
            foreach ($event->teacherIds() as $teacherId) {
                $instructorIntervals = $state['instructor_day_intervals'][$teacherId][$candidate->day] ?? [];
                if ($this->overlapsAny($instructorIntervals, $candidate->startMin, $candidate->endMin)) {
                    return false;
                }
            }
        }

        if ($this->settings->isHardEnabled('no_section_overlap')) {
            $sectionIntervals = $state['section_day_intervals'][$event->courseSectionId][$candidate->day] ?? [];
            if ($this->overlapsAny($sectionIntervals, $candidate->startMin, $candidate->endMin)) {
                return false;
            }
        }

        if ($this->settings->isHardEnabled('instructor_availability')
            && ! $this->insideEveryTeachersAvailability($event, $candidate)) {
            return false;
        }

        foreach ($event->teacherIds() as $teacherId) {
            if ($this->settings->isMaxDailyLecturesHardEnabled()) {
                $currentDayCount = (int) ($state['instructor_day_counts'][$teacherId][$candidate->day] ?? 0);
                if ($currentDayCount + 1 > max(1, $this->settings->maxDailyLectures())) {
                    return false;
                }
            }

            $limits = $this->ctx->instructorWeeklyLoadLimitsByInstructorId[$teacherId] ?? null;
            if (is_array($limits)) {
                $maxHours = (int) ($limits['max'] ?? 0);
                if ($maxHours > 0) {
                    $currentMinutes = (int) ($state['instructor_weekly_minutes'][$teacherId] ?? 0);
                    if (($currentMinutes + $this->loadMinutes($event, $teacherId, $this->durationMinutes($candidate))) > ($maxHours * 60)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * @param  array<int, array{start:int,end:int}>  $intervals
     */
    private function overlapsAny(array $intervals, int $startMin, int $endMin): bool
    {
        foreach ($intervals as $window) {
            if (TimeUtil::intervalsOverlap($startMin, $endMin, $window['start'], $window['end'])) {
                return true;
            }
        }

        return false;
    }

    /** A meeting fits only where every teacher on it is free. */
    private function insideEveryTeachersAvailability(PlacementEvent $event, Placement $placement): bool
    {
        foreach ($event->teacherIds() as $teacherId) {
            if (! $this->placementInsideInstructorAvailability($teacherId, $placement)) {
                return false;
            }
        }

        return true;
    }

    /** The minutes of a meeting that count towards one teacher's load: their share of it. */
    private function loadMinutes(PlacementEvent $event, string $teacherId, int $minutes): int
    {
        return (int) round($minutes * $event->shareOf($teacherId));
    }

    /** Same rule as HardConstraintValidator: only a closed time is out of bounds; a preferred one is tried first. */
    private function placementInsideInstructorAvailability(string $instructorId, Placement $placement): bool
    {
        foreach ($this->ctx->instructorUnavailableAvailabilityByInstructorId[$instructorId] ?? [] as $window) {
            if ($placement->meets($window)) {
                return false;
            }
        }

        return true;
    }

    private function crudeBoundsFail(): ?string
    {
        $unplaced = 0;
        foreach ($this->events as $event) {
            if (! $event->isFixed()) {
                $unplaced++;
            }
        }

        $slots = count($this->gridCells) * max(1, count($this->rooms));
        if ($unplaced > $slots) {
            return 'required slots exceed legal cells × rooms (crude bound)';
        }

        return null;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function instructorWeeklyLoadImpossible(array $state): ?string
    {
        $requiredMinutesByInstructor = [];
        foreach ($this->events as $event) {
            $placement = $state['assignments'][$event->index] ?? null;
            // Not yet placed, so it is worth however long it is.
            $minutes = $placement !== null ? $this->durationMinutes($placement) : $event->duration($this->settings);
            foreach ($event->teacherIds() as $teacherId) {
                $requiredMinutesByInstructor[$teacherId] = ($requiredMinutesByInstructor[$teacherId] ?? 0) + $this->loadMinutes($event, $teacherId, $minutes);
            }
        }

        foreach ($requiredMinutesByInstructor as $instructorId => $requiredMinutes) {
            $limits = $this->ctx->instructorWeeklyLoadLimitsByInstructorId[$instructorId] ?? null;
            if (! is_array($limits)) {
                continue;
            }
            $maxHours = (int) ($limits['max'] ?? 0);
            if ($maxHours > 0 && $requiredMinutes > ($maxHours * 60)) {
                return "instructor max weekly load infeasible for {$instructorId} ({$requiredMinutes}min > ".($maxHours * 60).'min)';
            }
        }

        return null;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function maxDailyLecturesImpossible(array $state): ?string
    {
        if (! $this->settings->isMaxDailyLecturesHardEnabled()) {
            return null;
        }

        $maxDaily = max(1, $this->settings->maxDailyLectures());

        foreach ($this->eventsByInstructor as $instructorId => $eventIndexes) {
            $requiredUnfixed = 0;
            $possibleSlotsByDay = [];

            foreach ($eventIndexes as $idx) {
                if (isset($state['assignments'][$idx])) {
                    continue;
                }

                $requiredUnfixed++;
                foreach ($this->precomputedCandidates[$idx] ?? [] as $candidate) {
                    $possibleSlotsByDay[$candidate->day][$candidate->startMin.'|'.$candidate->endMin] = true;
                }
            }

            if ($requiredUnfixed < 1) {
                continue;
            }

            $availableCapacity = 0;
            foreach ($possibleSlotsByDay as $day => $slotMap) {
                $dayCap = min($maxDaily, count($slotMap));
                $fixedOnDay = (int) ($state['instructor_day_counts'][$instructorId][$day] ?? 0);
                if ($fixedOnDay > $dayCap) {
                    return "max daily lectures infeasible for {$instructorId} on {$day}";
                }
                $availableCapacity += max(0, $dayCap - $fixedOnDay);
            }

            if ($requiredUnfixed > $availableCapacity) {
                return "max daily lectures infeasible for {$instructorId}: required {$requiredUnfixed} > available {$availableCapacity}";
            }
        }

        return null;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function violatesSymmetry(PlacementEvent $event, Placement $candidate, array $state): bool
    {
        $siblings = $this->siblingEventsByEventIndex[$event->index] ?? null;
        $position = $this->siblingPositionByEventIndex[$event->index] ?? null;
        if (! is_array($siblings) || $position === null || $position < 1) {
            return false;
        }

        $candidateKey = $this->placementKey($candidate);

        for ($pos = $position - 1; $pos >= 0; $pos--) {
            $siblingIndex = $siblings[$pos];
            $siblingPlacementKey = $state['assigned_keys'][$siblingIndex] ?? null;
            if ($siblingPlacementKey === null) {
                continue;
            }

            return strcmp($candidateKey, $siblingPlacementKey) < 0;
        }

        return false;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     */
    private function buildStateKey(array $state, int $depth): ?int
    {
        if ($this->failedStateCacheMax < 1 || $depth < $this->failedStateCacheMinDepth) {
            return null;
        }

        return $state['assigned_count'] > 0 ? $state['hash'] : null;
    }

    /**
     * A random number for one lecture at one place, the same each time it is
     * asked. A state's key is its lectures' numbers XOR-ed together, kept up
     * to date as each is placed and taken back (Zobrist hashing): one step
     * where writing the whole week out took thousands.
     */
    private function zobrist(int $index, Placement $placement): int
    {
        return unpack('q', hash('xxh64', $index.'='.$this->placementKey($placement), true))[1];
    }

    private function rememberFailedState(int $key): void
    {
        if ($this->failedStateCacheMax < 1 || isset($this->failedStateCache[$key])) {
            return;
        }

        $slot = $this->failedStateNext;
        $oldest = $this->failedStateRing[$slot] ?? null;
        if ($oldest !== null) {
            unset($this->failedStateCache[$oldest]);
        }
        $this->failedStateRing[$slot] = $key;
        $this->failedStateCache[$key] = true;
        $this->failedStateNext = ($slot + 1) % $this->failedStateCacheMax;
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @return array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}
     */
    private function buildInitialState(array $assignments): array
    {
        $state = [
            'assignments' => [],
            'assigned_keys' => [],
            'room_day_intervals' => [],
            'instructor_day_intervals' => [],
            'section_day_intervals' => [],
            'instructor_day_counts' => [],
            'instructor_weekly_minutes' => [],
            // How many lectures already run in each step of each day. Without
            // it the search takes the first legal slot for every lecture, and
            // "prefer the morning" turns a week into a wall at 08:00.
            'slot_counts' => [],
            'assigned_count' => 0,
            // Every placed lecture's `zobrist()` number XOR-ed together.
            'hash' => 0,
        ];

        foreach ($assignments as $index => $placement) {
            $event = $this->eventByIndex[$index] ?? null;
            if ($event === null) {
                continue;
            }
            $this->storePlacementInState($event, $placement, $state);
        }

        return $state;
    }

    private function durationMinutes(Placement $placement): int
    {
        return max(0, $placement->endMin - $placement->startMin);
    }

    private function placementKey(Placement $placement): string
    {
        $dayRank = $this->dayRank[$placement->day] ?? 99;

        return sprintf('%02d|%04d|%04d|%s', (int) $dayRank, $placement->startMin, $placement->endMin, $placement->roomId);
    }

    /** A php.ini size ("512M", "2G", "-1") in bytes; 0 for no limit. */
    private static function bytes(string $size): int
    {
        $size = trim($size);
        if ($size === '' || $size === '-1') {
            return 0;
        }
        $value = (int) $size;

        return match (strtolower(substr($size, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }

    private function setTermination(string $reason, ?string $detail = null): void
    {
        if ($this->terminationReason !== null) {
            return;
        }

        $this->terminationReason = $reason;
        $this->terminationDetail = $detail;
    }

    private function limitExceeded(): bool
    {
        if ($this->progressReporter !== null && $this->events !== []) {
            // Search depth tracks how many events are placed; scaled into 15%–90%.
            $this->report(0.15 + 0.75 * min(1.0, $this->maxDepth / count($this->events)));
        }
        if ($this->deadline > 0 && microtime(true) > $this->deadline) {
            $this->setTermination('max_seconds_exceeded');

            return true;
        }
        if ($this->memoryCeiling > 0 && memory_get_usage() > $this->memoryCeiling) {
            $this->setTermination('memory_exceeded');

            return true;
        }
        if ($this->backtracks >= $this->maxBacktracks) {
            $this->setTermination('max_backtracks_exceeded');

            return true;
        }
        if ($this->recursiveSteps >= $this->maxRecursiveSteps) {
            $this->setTermination('max_recursive_steps_exceeded');

            return true;
        }

        return false;
    }

    /**
     * @return array{ok:false,reason:string,diagnostics:array<string,mixed>}
     */
    private function terminateFailureResponse(): array
    {
        $reason = $this->terminationReason !== null
            ? 'backtracking terminated: '.$this->terminationReason
            : 'no feasible schedule found';

        return [
            'ok' => false,
            'reason' => $reason,
            'diagnostics' => $this->getDiagnostics(),
        ];
    }

    private function resetDiagnostics(): void
    {
        $this->backtracks = 0;
        $this->recursiveSteps = 0;
        $this->candidateChecks = 0;
        $this->prunedBranches = 0;
        $this->forwardCheckPrunes = 0;
        $this->failedStateCacheHits = 0;
        $this->symmetryPrunes = 0;
        $this->maxDepth = 0;
        $this->precomputeCandidatesTotal = 0;
        $this->precomputeSeconds = 0.0;
        $this->terminationReason = null;
        $this->terminationDetail = null;
        $this->lastHardestUnscheduled = [];
        $this->failedStateCache = [];
        $this->failedStateRing = [];
        $this->failedStateNext = 0;
    }

    /**
     * @param  array{assignments:array<int, Placement>,assigned_keys:array<int, string>,room_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,section_day_intervals:array<string, array<string, array<int, array{start:int,end:int}>>>,instructor_day_counts:array<string, array<string, int>>,instructor_weekly_minutes:array<string, int>,assigned_count:int}  $state
     * @return list<array<string,mixed>>
     */
    private function hardestUnscheduledEvents(array $state): array
    {
        $rows = [];

        // The places left are counted up to a few dozen: enough to tell the
        // hardest lectures apart. Counted to the end, a term's thousand
        // lectures left took five minutes after the search had stopped.
        $enough = 64;
        $done = 0;
        foreach ($this->nonFixedStaticOrder as $idx) {
            if (isset($state['assignments'][$idx])) {
                continue;
            }

            $event = $this->eventByIndex[$idx] ?? null;
            if ($event === null) {
                continue;
            }
            if (++$done % 50 === 0 && $this->events !== []) {
                // Where the search got to; the run can still be stopped here.
                $this->report(0.15 + 0.75 * min(1.0, $this->maxDepth / count($this->events)));
            }

            $rows[] = [
                'event_index' => $idx,
                'course_id' => $event->courseId,
                'section_id' => $event->courseSectionId,
                'section_instructor_id' => $event->sectionInstructorId,
                'instructor_id' => $event->instructorId,
                'domain_count' => $this->countFeasibleCandidates($event, $state, $enough),
                'enrollment' => $event->enrollment,
                'requires_lab' => $event->requiresLab,
            ];
        }

        usort($rows, function (array $a, array $b): int {
            if ($a['domain_count'] !== $b['domain_count']) {
                return $a['domain_count'] <=> $b['domain_count'];
            }
            if ($a['requires_lab'] !== $b['requires_lab']) {
                return ($b['requires_lab'] ? 1 : 0) <=> ($a['requires_lab'] ? 1 : 0);
            }

            return $b['enrollment'] <=> $a['enrollment'];
        });

        return array_slice($rows, 0, $this->hardestUnscheduledLimit);
    }

    /**
     * Each lecture in turn moved to the best of a sample of its places that
     * the search's own checks allow, when that leaves the week better —
     * meeting fewer lectures of its streams first, then costing less — until
     * a pass changes nothing or its time is up.
     *
     * Moves are weighed by the `SoftLedger`, by what they change: this pass
     * once scored the whole week for every place it tried, and on a term's
     * week its six seconds came to a few dozen tries.
     *
     * @param  array<int, Placement>  $assignments
     * @return array<int, Placement>
     */
    private function localSoftImprove(array $assignments): array
    {
        if ($assignments === []) {
            return $assignments;
        }

        $softDeadline = microtime(true) + self::SOFT_IMPROVE_MAX_SECONDS;
        $ledger = new SoftLedger($this->settings, $this->events, $this->roomById, $this->gridCells, $this->ctx);
        $ledger->load($assignments);
        $state = $this->buildInitialState($assignments);
        $this->phase = 'polish';
        $this->polishBest = $ledger->total();
        $polishStarted = microtime(true);

        for ($pass = 0; $pass < 80; $pass++) {
            $changed = false;
            foreach ($this->nonFixedStaticOrder as $index) {
                if (microtime(true) > $softDeadline || $this->limitExceeded()) {
                    break 2;
                }
                $event = $this->eventByIndex[$index];
                $orig = $state['assignments'][$index] ?? null;
                $pool = $this->precomputedCandidates[$index] ?? null;
                if ($orig === null || $pool === null || count($pool) < 2) {
                    continue;
                }

                $this->removeCandidate($event, $state);
                $best = null;
                $bestMet = 0;
                $bestDelta = -1e-9;
                $last = count($pool) - 1;
                for ($tried = 0; $tried < self::SOFT_IMPROVE_CANDIDATES; $tried++) {
                    $candidate = $pool->at($this->rng->nextInt(0, $last));
                    if ($candidate === $orig || ($this->ctx->relaxation?->adds($event, $orig, $candidate) ?? false)
                        || ! $this->isCandidateFeasible($event, $candidate, $state)) {
                        continue;
                    }
                    $met = $ledger->meetingsDelta($index, $candidate);
                    if ($met > $bestMet) {
                        continue;
                    }
                    $delta = $ledger->delta($index, $candidate);
                    if ($met < $bestMet || $delta < $bestDelta) {
                        $best = $candidate;
                        $bestMet = $met;
                        $bestDelta = $delta;
                    }
                }

                if ($best !== null) {
                    $ledger->move($index, $best);
                    $this->polishBest = $ledger->total();
                    $changed = true;
                }
                $this->storePlacementInState($event, $best ?? $orig, $state);
                $this->report(0.9 + 0.08 * min(1.0, (microtime(true) - $polishStarted) / max(0.001, $softDeadline - $polishStarted)));
            }
            if (! $changed) {
                break;
            }
        }

        $improved = $state['assignments'];
        ksort($improved);

        return $improved;
    }

    private function tuningInt(string $key, int $default, int $min): int
    {
        $value = $this->tuning[$key] ?? $default;

        return max($min, (int) $value);
    }
}
