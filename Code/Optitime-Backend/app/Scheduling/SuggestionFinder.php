<?php

namespace App\Scheduling;

/**
 * Ways to mend one conflict in one click (Phase 6, step 8; the plan: "typed
 * conflicts with one-click suggestions (move, swap, another room)").
 *
 * For each lecture of the conflict that is not locked:
 * - another room: the same time, in a room that takes the lecture and is free;
 * - another time: a free start, in its own room when that is free then, else
 *   in the smallest free room that takes it;
 * - a swap: trading places with a lecture of the same length and weeks whose
 *   place it can take, and which can take its own.
 *
 * Candidates are found as the engines search — the places a lecture may go,
 * who holds what when, the scoped walls — and ranked by what they change in
 * the soft rules, by the engine's own ledger. The best of each kind are then
 * put to the whole check: a suggestion is offered only when its conflict is
 * gone and no hard conflict has come, with what it does to the quality score
 * and to the soft conflicts.
 */
final class SuggestionFinder
{
    /** Suggestions of each kind offered at most. */
    private const PER_KIND = 3;

    /** Candidates of each kind put to the whole check at most. */
    private const CHECKS_PER_KIND = 6;

    private readonly HardConstraintValidator $validator;

    private ?SoftLedger $ledger = null;

    /** @var array<string, true> */
    private readonly array $lockedRows;

    /** @var array<string, string> key => severity, of the week as it is */
    private readonly array $before;

    /**
     * @param  list<string>  $locked  the ids of lectures not to be moved
     * @param  list<array<string, mixed>>  $conflicts  the week's conflicts as `ConflictList` built them
     * @param  float|null  $quality  the week's quality score
     */
    public function __construct(
        private readonly WeekUnderCheck $week,
        array $locked,
        array $conflicts,
        private readonly ?float $quality,
    ) {
        $this->validator = new HardConstraintValidator;
        $this->lockedRows = array_fill_keys(array_map('strval', $locked), true);
        $before = [];
        foreach ($conflicts as $conflict) {
            $before[(string) $conflict['key']] = (string) $conflict['severity'];
        }
        $this->before = $before;
    }

    /**
     * @param  array<string, mixed>  $conflict  as `ConflictList` built it
     * @return list<array<string, mixed>>
     */
    public function forConflict(array $conflict): array
    {
        if (! ($conflict['movable'] ?? false)) {
            return [];
        }
        $indexes = [];
        foreach ($conflict['lectures'] ?? [] as $rowId) {
            $index = $this->week->indexOf((string) $rowId);
            if ($index !== null && isset($this->week->assignments[$index]) && ! isset($this->lockedRows[(string) $rowId])) {
                $indexes[] = $index;
            }
        }
        if ($indexes === []) {
            return [];
        }
        $involved = [];
        foreach ($conflict['lectures'] ?? [] as $rowId) {
            $index = $this->week->indexOf((string) $rowId);
            if ($index !== null) {
                $involved[$index] = true;
            }
        }

        $candidates = ['room' => [], 'move' => [], 'swap' => []];
        foreach ($indexes as $index) {
            array_push($candidates['room'], ...$this->otherRooms($index));
            array_push($candidates['move'], ...$this->otherTimes($index));
            array_push($candidates['swap'], ...$this->swaps($index, $involved));
        }

        $out = [];
        foreach ($candidates as $kind => $list) {
            usort($list, fn (array $a, array $b) => $a['delta'] <=> $b['delta']);
            $found = 0;
            foreach (array_slice($list, 0, self::CHECKS_PER_KIND) as $candidate) {
                $checked = $this->check((string) $conflict['key'], $candidate);
                if ($checked === null) {
                    continue;
                }
                $out[] = ['kind' => $kind] + $checked;
                if (++$found >= self::PER_KIND) {
                    break;
                }
            }
        }

        // What leaves the fewest new soft conflicts first, then what does the score most good.
        usort($out, fn (array $a, array $b) => [$a['soft_added'], -($a['quality_delta'] ?? 0), $a['soft_delta']]
            <=> [$b['soft_added'], -($b['quality_delta'] ?? 0), $b['soft_delta']]);

        return $out;
    }

    /* ---- Candidates ------------------------------------------------------------------------ */

    /**
     * The same time in another room that takes the lecture and is free then.
     *
     * @return list<array{moves: array<int, Placement>, delta: float}>
     */
    private function otherRooms(int $index): array
    {
        $event = $this->week->events[$index];
        $current = $this->week->assignments[$index];
        $occupancy = Occupancy::of($this->week->settings, $this->week->events, $this->week->ctx, $this->week->assignments, $index);
        $out = [];
        foreach ($this->week->rooms as $room) {
            if ($room->id === $current->roomId || ! CandidatePools::roomSuits($this->week->settings, $event, $room)) {
                continue;
            }
            $place = new Placement($current->day, $current->startMin, $current->endMin, $room->id, $current->weeks);
            if (! $this->clear($event, $place, $occupancy)) {
                continue;
            }
            $out[] = ['moves' => [$index => $place], 'delta' => $this->ledger()->delta($index, $place) + $this->fitCost($event, $room)];
        }

        return $out;
    }

    /**
     * Another start, in the lecture's own room when it is free then, else in
     * the smallest free room that takes it; one candidate a start.
     *
     * @return list<array{moves: array<int, Placement>, delta: float}>
     */
    private function otherTimes(int $index): array
    {
        $event = $this->week->events[$index];
        $current = $this->week->assignments[$index];
        $pool = CandidatePools::forEvent($this->week->settings, $event, $this->week->rooms, $this->week->grid, $this->week->ctx);
        $occupancy = Occupancy::of($this->week->settings, $this->week->events, $this->week->ctx, $this->week->assignments, $index);
        $out = [];
        foreach ($pool->cells() as $position => $cell) {
            if ($cell->day === $current->day && $cell->startMin === $current->startMin) {
                continue;
            }
            $roomIds = $pool->roomsAt($position);
            // Its own room first, then the snuggest.
            usort($roomIds, fn (string $a, string $b) => [$a !== $current->roomId, $this->week->roomById[$a]->capacity ?? PHP_INT_MAX]
                <=> [$b !== $current->roomId, $this->week->roomById[$b]->capacity ?? PHP_INT_MAX]);
            foreach ($roomIds as $roomId) {
                $place = new Placement($cell->day, $cell->startMin, $cell->endMin, $roomId, $current->weeks);
                if (! $this->clear($event, $place, $occupancy)) {
                    continue;
                }
                $room = $this->week->roomById[$roomId];
                $out[] = ['moves' => [$index => $place], 'delta' => $this->ledger()->delta($index, $place) + $this->fitCost($event, $room)];
                break;
            }
        }

        return $out;
    }

    /**
     * Trading places with a lecture of the same length and weeks, neither of
     * them locked or part of the conflict, each able to take the other's room.
     *
     * @param  array<int, true>  $involved  the conflict's lectures
     * @return list<array{moves: array<int, Placement>, delta: float}>
     */
    private function swaps(int $index, array $involved): array
    {
        $week = $this->week;
        $event = $week->events[$index];
        $current = $week->assignments[$index];
        $length = $current->endMin - $current->startMin;
        $ownRoom = $week->roomById[$current->roomId] ?? null;
        if ($ownRoom === null) {
            return [];
        }
        $occupancy = Occupancy::of($week->settings, $week->events, $week->ctx, $week->assignments, $index);
        $out = [];
        foreach ($week->assignments as $other => $there) {
            if ($other === $index || isset($involved[$other]) || $there->endMin - $there->startMin !== $length || $there->weeks !== $current->weeks) {
                continue;
            }
            $otherRow = $week->rowIdOf($other);
            if ($otherRow === null || isset($this->lockedRows[$otherRow])) {
                continue;
            }
            $otherEvent = $week->events[$other];
            $otherRoom = $week->roomById[$there->roomId] ?? null;
            if ($otherRoom === null
                || ! CandidatePools::roomSuits($week->settings, $event, $otherRoom)
                || ! CandidatePools::roomSuits($week->settings, $otherEvent, $ownRoom)) {
                continue;
            }
            $mine = new Placement($there->day, $there->startMin, $there->endMin, $there->roomId, $current->weeks);
            $theirs = new Placement($current->day, $current->startMin, $current->endMin, $current->roomId, $there->weeks);
            if ($week->ctx->roomTakenElsewhere($mine) || $week->ctx->roomTakenElsewhere($theirs)) {
                continue;
            }

            $occupancy->remove($otherEvent, $there);
            $fits = $occupancy->clashes($event, $mine) === 0;
            if ($fits) {
                $occupancy->add($event, $mine);
                $fits = $occupancy->clashes($otherEvent, $theirs) === 0;
                $occupancy->remove($event, $mine);
            }
            $occupancy->add($otherEvent, $there);
            if (! $fits) {
                continue;
            }
            $trial = $week->assignments;
            $trial[$index] = $mine;
            $trial[$other] = $theirs;
            if ($week->ctx->scoped()->forbidsCandidate($event, $mine, $trial, $week->events)
                || $week->ctx->scoped()->forbidsCandidate($otherEvent, $theirs, $trial, $week->events)) {
                continue;
            }

            $ledger = $this->ledger();
            $delta = $ledger->move($index, $mine);
            $delta += $ledger->delta($other, $theirs);
            $ledger->move($index, $current);
            $out[] = ['moves' => [$index => $mine, $other => $theirs], 'delta' => $delta];
        }

        return $out;
    }

    /** Whether a lecture may go there: nothing in its way, no wall against it. */
    private function clear(PlacementEvent $event, Placement $place, Occupancy $occupancy): bool
    {
        return $occupancy->clashes($event, $place) === 0
            && ! $this->week->ctx->roomTakenElsewhere($place)
            && ! $this->week->ctx->scoped()->forbidsCandidate($event, $place, $this->week->assignments, $this->week->events);
    }

    /** A little against a room far bigger than the lecture needs, so the snug one comes first. */
    private function fitCost(PlacementEvent $event, RoomRef $room): float
    {
        return $room->capacity > 0 ? max(0, $room->capacity - $event->enrollment) / max(1, $room->capacity) : 0.0;
    }

    private function ledger(): SoftLedger
    {
        if ($this->ledger === null) {
            $this->ledger = new SoftLedger($this->week->settings, $this->week->events, $this->week->roomById, $this->week->gridCells, $this->week->ctx);
            $this->ledger->load($this->week->assignments);
        }

        return $this->ledger;
    }

    /* ---- The whole check ------------------------------------------------------------------- */

    /**
     * The week with the candidate's moves made, checked whole: null when the
     * conflict is still there or a hard conflict has come.
     *
     * @param  array{moves: array<int, Placement>, delta: float}  $candidate
     * @return array<string, mixed>|null
     */
    private function check(string $key, array $candidate): ?array
    {
        $trial = $this->week->with($candidate['moves']);
        $hard = $this->validator->evaluate($trial->assignments, $trial->events, $trial->settings, $trial->roomById, $trial->ctx, false, true);
        $quality = QualityReport::measure($trial);
        $after = [];
        foreach (ConflictList::build($trial, $hard, $quality) as $conflict) {
            $after[(string) $conflict['key']] = (string) $conflict['severity'];
        }
        if (isset($after[$key])) {
            return null;
        }
        $softAdded = 0;
        foreach ($after as $afterKey => $severity) {
            if (isset($this->before[$afterKey])) {
                continue;
            }
            if ($severity === 'hard') {
                return null;
            }
            $softAdded++;
        }
        $mended = count(array_diff_key($this->before, $after));
        $score = $quality->score();

        $moves = [];
        foreach ($candidate['moves'] as $index => $place) {
            $from = $this->week->assignments[$index];
            $moves[] = [
                'lecture' => $this->week->rowIdOf($index),
                'day' => DayMapping::toShort($place->day),
                'start' => TimeUtil::toHhmm($place->startMin),
                'end' => TimeUtil::toHhmm($place->endMin),
                'room_id' => $place->roomId,
                'from' => [
                    'day' => DayMapping::toShort($from->day),
                    'start' => TimeUtil::toHhmm($from->startMin),
                    'end' => TimeUtil::toHhmm($from->endMin),
                    'room_id' => $from->roomId,
                ],
            ];
        }

        return [
            'moves' => $moves,
            'mends' => $mended,
            'soft_added' => $softAdded,
            'soft_delta' => round($candidate['delta'], 2),
            'quality_after' => $score,
            'quality_delta' => $score !== null && $this->quality !== null ? round($score - $this->quality, 1) : null,
        ];
    }
}
