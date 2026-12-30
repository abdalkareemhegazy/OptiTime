<?php

namespace App\Scheduling;

/**
 * Mends a week that still breaks hard rules (min-conflicts search with a
 * short tabu memory).
 *
 * Each step takes one lecture caught in a clash and moves it to its least
 * clashing place, judged with the interval-aware `Occupancy` and the scoped
 * walls; a lecture just moved is left alone for a few steps, so the search
 * does not swing one lecture back and forth, and when it circles a few
 * lectures are shaken loose. The validator judges the whole week after every
 * step, and the best week seen is the one kept.
 *
 * What cannot be mended in the time it has is taken off the week instead
 * (`eject()`), the most entangled lecture first, and each one is offered its
 * place back if one has come free: a week that keeps every rule with a few
 * lectures still to place by hand, never a week refused whole.
 */
final class ConflictRepair
{
    /** Candidates weighed for one move when a lecture has more than this many. */
    private const SAMPLE = 600;

    /** Steps without a better week before a few lectures are shaken loose. */
    private const SHAKE_AFTER = 60;

    private HardConstraintValidator $validator;

    /**
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     * @param  array<int, CandidatePool>  $pools  every place each lecture could go
     */
    public function __construct(
        private readonly ScheduleSettings $settings,
        private readonly array $events,
        private readonly array $roomById,
        private readonly SchedulingContext $ctx,
        private readonly array $pools,
        private readonly SeededRandom $rng,
    ) {
        $this->validator = new HardConstraintValidator;
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  callable|null  $onStep  fn(int $step, int $hard): void
     * @return array{assignments: array<int, Placement>, hard: int, steps: int}
     */
    public function resolve(array $assignments, float $deadline, ?callable $onStep = null): array
    {
        $eval = $this->evaluate($assignments);
        $best = $assignments;
        $bestHard = $eval['count'];
        $tabuUntil = [];
        $step = 0;
        $stale = 0;
        $lastGain = 0;
        // A week that has gone this long without getting better is not going
        // to: what is left is taken off instead of the time being spent.
        $patience = max(1500, 40 * count($this->events));

        while ($eval['count'] > 0 && microtime(true) < $deadline && $step - $lastGain < $patience) {
            $step++;
            $caught = $this->movable(array_map('intval', array_keys($eval['by_event'])), $assignments);
            if ($caught === []) {
                // Only rules about a whole week are left (a teacher's weekly load):
                // no single move mends them.
                break;
            }
            $free = array_values(array_filter($caught, fn (int $i) => ($tabuUntil[$i] ?? 0) <= $step));
            $from = $free !== [] ? $free : $caught;
            $pick = $from[$this->rng->nextInt(0, count($from) - 1)];

            $assignments[$pick] = $this->bestPlaceFor($this->events[$pick], $assignments);
            $tabuUntil[$pick] = $step + 2 + $this->rng->nextInt(0, 3);
            $eval = $this->evaluate($assignments);

            if ($eval['count'] < $bestHard) {
                $best = $assignments;
                $bestHard = $eval['count'];
                $stale = 0;
                $lastGain = $step;
            } elseif (++$stale >= self::SHAKE_AFTER) {
                $assignments = $this->shake($assignments, $caught);
                $eval = $this->evaluate($assignments);
                $stale = 0;
            }

            if ($onStep !== null) {
                $onStep($step, $eval['count']);
            }
        }

        return ['assignments' => $best, 'hard' => $bestHard, 'steps' => $step];
    }

    /**
     * Takes lectures off until what is left keeps every hard rule, then offers
     * each one its place back where one has come free.
     *
     * @param  array<int, Placement>  $assignments
     * @return array{assignments: array<int, Placement>, unplaced: list<int>}
     */
    public function eject(array $assignments): array
    {
        $unplaced = [];
        for ($guard = count($this->events); $guard > 0; $guard--) {
            $eval = $this->evaluate($assignments);
            if ($eval['count'] === 0) {
                break;
            }
            $tangled = [];
            foreach ($eval['by_event'] as $index => $count) {
                $index = (int) $index;
                if (isset($assignments[$index]) && ! $this->events[$index]->isFixed()) {
                    $tangled[$index] = (int) $count;
                }
            }
            if ($tangled !== []) {
                arsort($tangled);
                $victim = (int) array_key_first($tangled);
            } else {
                $victim = $this->overloadedTeachersLecture($assignments);
                if ($victim === null) {
                    break;
                }
            }
            unset($assignments[$victim]);
            $unplaced[] = $victim;
        }

        return $this->reinsert($assignments, $unplaced);
    }

    /**
     * Each lecture taken off, offered a place that clashes with nothing now —
     * or, failing that, a place where one other lecture is in the way and can
     * itself move somewhere clear (a short ejection chain).
     *
     * @param  array<int, Placement>  $assignments
     * @param  list<int>  $unplaced
     * @return array{assignments: array<int, Placement>, unplaced: list<int>}
     */
    public function reinsert(array $assignments, array $unplaced, ?float $deadline = null): array
    {
        $deadline ??= microtime(true) + 20.0;
        $left = [];
        foreach ($unplaced as $index) {
            $placed = $this->placeClear($index, $assignments)
                ?? (microtime(true) < $deadline ? $this->placeByMovingOne($index, $assignments, $deadline) : null);
            if ($placed === null) {
                $left[] = $index;

                continue;
            }
            $assignments = $placed;
        }
        ksort($assignments);

        return ['assignments' => $assignments, 'unplaced' => $left];
    }

    /**
     * The week with the lecture in a place that clashes with nothing, if one exists.
     *
     * @param  array<int, Placement>  $assignments
     * @return array<int, Placement>|null
     */
    private function placeClear(int $index, array $assignments): ?array
    {
        $event = $this->events[$index];
        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments);
        foreach ($this->keepingFirst($event, $this->poolOf($index)->all()) as $candidate) {
            if ($occupancy->clashes($event, $candidate) > 0
                || $this->ctx->scoped()->forbidsCandidate($event, $candidate, $assignments, $this->events)) {
                continue;
            }
            $trial = $assignments;
            $trial[$index] = $candidate;
            if ($this->evaluate($trial)['count'] === 0) {
                return $trial;
            }
        }

        return null;
    }

    /**
     * The week with the lecture where exactly one other lecture was in the
     * way, and that one moved to a place clear of everything.
     *
     * @param  array<int, Placement>  $assignments
     * @return array<int, Placement>|null
     */
    private function placeByMovingOne(int $index, array $assignments, float $deadline): ?array
    {
        $event = $this->events[$index];
        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments);
        foreach ($this->shuffle($this->poolOf($index)->all()) as $candidate) {
            if (microtime(true) >= $deadline) {
                return null;
            }
            $kinds = $occupancy->clashKinds($event, $candidate);
            if ($kinds['daily'] > 0 || $kinds['closed'] > 0) {
                continue;
            }
            $blockers = $occupancy->blockers($event, $candidate);
            if (count($blockers) !== 1) {
                continue;
            }
            $other = $blockers[0];
            if ($this->events[$other]->isFixed() || $this->poolOf($other)->isEmpty()) {
                continue;
            }

            $trial = $assignments;
            unset($trial[$other]);
            $trial[$index] = $candidate;
            $around = Occupancy::of($this->settings, $this->events, $this->ctx, $trial);
            foreach ($this->pools[$other] as $elsewhere) {
                if ($around->clashes($this->events[$other], $elsewhere) > 0) {
                    continue;
                }
                $moved = $trial;
                $moved[$other] = $elsewhere;
                if ($this->evaluate($moved)['count'] === 0) {
                    return $moved;
                }
            }
        }

        return null;
    }

    /**
     * The least clashing place for a lecture, all else held where it is; one
     * that breaks no scoped wall before one that does, somewhere new before
     * where it already is.
     *
     * @param  array<int, Placement>  $assignments
     */
    public function bestPlaceFor(PlacementEvent $event, array $assignments): Placement
    {
        $current = $assignments[$event->index] ?? null;
        $pool = $this->poolOf($event->index);
        if ($pool->isEmpty()) {
            return $current ?? throw new \LogicException('a lecture with nowhere to go cannot be moved');
        }

        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments, $event->index);
        $sample = count($pool) <= self::SAMPLE ? $pool : $this->sample($pool, self::SAMPLE);

        $least = PHP_INT_MAX;
        $tied = [];
        foreach ($sample as $candidate) {
            $clashes = $occupancy->clashes($event, $candidate);
            if ($clashes < $least) {
                $least = $clashes;
                $tied = [$candidate];
            } elseif ($clashes === $least) {
                $tied[] = $candidate;
            }
        }

        // Among the least clashing, in no fixed order: one no wall forbids,
        // and not the place it is already in when another will do; one that
        // keeps the rule a run lets bend before one that bends it.
        $tied = $this->keepingFirst($event, $this->shuffle($tied));
        $fallback = null;
        foreach (array_slice($tied, 0, 24) as $candidate) {
            if ($this->ctx->scoped()->forbidsCandidate($event, $candidate, $assignments, $this->events)) {
                $fallback ??= $candidate;

                continue;
            }
            if ($current !== null && $candidate === $current && count($tied) > 1) {
                $fallback = $candidate;

                continue;
            }

            return $candidate;
        }

        return $fallback ?? $tied[0];
    }

    /**
     * A week with a hard rule let bend (Phase 6, step 7), bent as little as
     * can be found: each lecture that bends it moved, where one is free, to
     * the place that keeps it best — clashing with nothing, no wall in the
     * way, meeting no more lectures of its streams — and, where none is free,
     * to a place where one other lecture is in the way and can itself move to
     * a free place that keeps the rule. Whatever engine built the week, a bend
     * that a free place could have spared is not left in it.
     *
     * @param  array<int, Placement>  $assignments
     * @return array{assignments: array<int, Placement>, moved: int}
     */
    public function unbend(array $assignments, float $deadline): array
    {
        $relaxation = $this->ctx->relaxation;
        if ($relaxation === null) {
            return ['assignments' => $assignments, 'moved' => 0];
        }
        $moved = 0;
        $cells = $this->ctx->timeGrid?->steps() ?? TimeGrid::for($this->settings)->steps();
        // Rounds, as moving one lecture out of a full day can free another's.
        for ($round = 0; $round < 3; $round++) {
            $bent = array_keys($relaxation->bends($assignments, $this->events));
            if ($bent === [] || microtime(true) >= $deadline) {
                break;
            }
            $ledger = new SoftLedger($this->settings, $this->events, $this->roomById, $cells, $this->ctx);
            $ledger->load($assignments);
            $before = $moved;
            foreach ($bent as $index) {
                if (microtime(true) >= $deadline) {
                    break;
                }
                $event = $this->events[$index] ?? null;
                if ($event === null || $event->isFixed() || ! isset($assignments[$index])) {
                    continue;
                }
                $to = $this->freeKeepingPlace($index, $assignments, $ledger);
                if ($to !== null) {
                    $ledger->move($index, $to);
                    $assignments[$index] = $to;
                    $moved++;

                    continue;
                }
                if ($relaxation->perLecture()) {
                    $chained = $this->keepingByMovingOne($index, $assignments, $deadline);
                    if ($chained !== null) {
                        $assignments = $chained;
                        $ledger->load($assignments);
                        $moved++;
                    }
                }
            }
            if ($moved === $before) {
                break;
            }
        }
        ksort($assignments);

        return ['assignments' => $assignments, 'moved' => $moved];
    }

    /**
     * The best free place for a lecture that takes a bend off the week: no
     * clash, no wall, no more meetings of its streams, and a change in the
     * penalty past half a bend's price.
     *
     * @param  array<int, Placement>  $assignments
     */
    private function freeKeepingPlace(int $index, array $assignments, SoftLedger $ledger): ?Placement
    {
        $event = $this->events[$index];
        $relaxation = $this->ctx->relaxation;
        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments, $index);
        $best = null;
        $bestDelta = -Relaxation::WEIGHT / 2;
        $looked = 0;
        foreach ($this->poolOf($index) as $candidate) {
            if ($relaxation->perLecture() && $relaxation->breaks($event, $candidate)) {
                continue;
            }
            if (++$looked > 4000) {
                break;
            }
            if ($occupancy->clashes($event, $candidate) > 0 || $ledger->meetingsDelta($index, $candidate) > 0
                || $this->ctx->scoped()->forbidsCandidate($event, $candidate, $assignments, $this->events)) {
                continue;
            }
            $delta = $ledger->delta($index, $candidate);
            if ($delta < $bestDelta) {
                $best = $candidate;
                $bestDelta = $delta;
            }
        }

        return $best;
    }

    /**
     * The week with a bending lecture where it keeps the rule, one other
     * lecture having been in the way there and moved to a free place that
     * keeps it too.
     *
     * @param  array<int, Placement>  $assignments
     * @return array<int, Placement>|null
     */
    private function keepingByMovingOne(int $index, array $assignments, float $deadline): ?array
    {
        $event = $this->events[$index];
        $relaxation = $this->ctx->relaxation;
        $occupancy = Occupancy::of($this->settings, $this->events, $this->ctx, $assignments, $index);
        $looked = 0;
        foreach ($this->poolOf($index) as $candidate) {
            if ($relaxation->breaks($event, $candidate)) {
                continue;
            }
            if (++$looked > 1500 || microtime(true) >= $deadline) {
                return null;
            }
            $blockers = $occupancy->blockers($event, $candidate);
            if (count($blockers) !== 1) {
                continue;
            }
            $other = $blockers[0];
            if ($this->events[$other]->isFixed() || ! isset($assignments[$other])) {
                continue;
            }
            $trial = $assignments;
            unset($trial[$other]);
            $trial[$index] = $candidate;
            $around = Occupancy::of($this->settings, $this->events, $this->ctx, $trial);
            foreach ($this->poolOf($other) as $elsewhere) {
                if ($relaxation->breaks($this->events[$other], $elsewhere) || $around->clashes($this->events[$other], $elsewhere) > 0) {
                    continue;
                }
                $moved = $trial;
                $moved[$other] = $elsewhere;
                if ($this->evaluate($moved)['count'] === 0) {
                    return $moved;
                }
            }
        }

        return null;
    }

    /**
     * Places that keep the rule a run lets bend before those that bend it,
     * each kept in its order; all of them as they are when nothing bends.
     *
     * @param  list<Placement>  $places
     * @return list<Placement>
     */
    private function keepingFirst(PlacementEvent $event, array $places): array
    {
        $relaxation = $this->ctx->relaxation;
        if ($relaxation === null || ! $relaxation->perLecture()) {
            return $places;
        }
        $keeping = [];
        $bending = [];
        foreach ($places as $place) {
            if ($relaxation->breaks($event, $place)) {
                $bending[] = $place;
            } else {
                $keeping[] = $place;
            }
        }

        return array_merge($keeping, $bending);
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @return array{count:int,by_constraint:array<string,int>,by_event:array<int,int>,event_indexes:array<string,list<int>>,errors:list<string>}
     */
    public function evaluate(array $assignments): array
    {
        return $this->validator->evaluate($assignments, $this->events, $this->settings, $this->roomById, $this->ctx, false);
    }

    /**
     * @param  list<int>  $indexes
     * @param  array<int, Placement>  $assignments
     * @return list<int>
     */
    private function movable(array $indexes, array $assignments): array
    {
        return array_values(array_filter(
            $indexes,
            fn (int $i) => isset($assignments[$i], $this->events[$i])
                && ! $this->events[$i]->isFixed()
                && ! $this->poolOf($i)->isEmpty(),
        ));
    }

    /**
     * A few of the lectures caught in clashes, put somewhere at random.
     *
     * @param  array<int, Placement>  $assignments
     * @param  list<int>  $caught
     * @return array<int, Placement>
     */
    private function shake(array $assignments, array $caught): array
    {
        foreach (array_slice($this->shuffle($caught), 0, 3) as $index) {
            $pool = $this->poolOf($index);
            if (! $pool->isEmpty()) {
                $assignments[$index] = $pool->at($this->rng->nextInt(0, count($pool) - 1));
            }
        }

        return $assignments;
    }

    /**
     * A lecture of a teacher taught past their weekly limit, the shortest one
     * (the least taken off to bring them under it).
     *
     * @param  array<int, Placement>  $assignments
     */
    private function overloadedTeachersLecture(array $assignments): ?int
    {
        $minutes = [];
        $lectures = [];
        foreach ($assignments as $index => $placement) {
            $event = $this->events[$index];
            foreach ($event->teacherIds() as $teacherId) {
                $minutes[$teacherId] = ($minutes[$teacherId] ?? 0)
                    + (int) round(($placement->endMin - $placement->startMin) * $event->shareOf($teacherId));
                if (! $event->isFixed()) {
                    $lectures[$teacherId][] = (int) $index;
                }
            }
        }
        foreach ($minutes as $teacherId => $total) {
            $max = (int) (($this->ctx->instructorWeeklyLoadLimitsByInstructorId[$teacherId] ?? [])['max'] ?? 0);
            if ($max <= 0 || $total <= $max * 60 || ($lectures[$teacherId] ?? []) === []) {
                continue;
            }
            $own = $lectures[$teacherId];
            usort($own, fn (int $a, int $b) => [$assignments[$a]->endMin - $assignments[$a]->startMin, $a]
                <=> [$assignments[$b]->endMin - $assignments[$b]->startMin, $b]);

            return $own[0];
        }

        return null;
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     * @return list<T>
     */
    private function shuffle(array $items): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = $this->rng->nextInt(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }

    /** @return list<Placement> */
    private function sample(CandidatePool $pool, int $size): array
    {
        $out = [];
        $last = count($pool) - 1;
        for ($k = 0; $k < $size; $k++) {
            $out[] = $pool->at($this->rng->nextInt(0, $last));
        }

        return $out;
    }

    private function poolOf(int $index): CandidatePool
    {
        return $this->pools[$index] ?? CandidatePool::empty();
    }
}
