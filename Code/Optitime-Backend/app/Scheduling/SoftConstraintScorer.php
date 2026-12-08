<?php

namespace App\Scheduling;

final class SoftConstraintScorer
{
    /**
     * What one breach of a scoped wish costs, before its own weight.
     *
     * In the same range as the other wishes here — a lecture outside a
     * teacher's preferred window costs 8 — so a weight of 1 means "about as
     * important as the rest" rather than "ignore this".
     */
    private const SCOPED_BREACH = 8.0;

    /**
     * Grid-derived lookups (slot rank per day, highest rank per day). They
     * depend only on the grid, which is fixed for a whole solve, yet were
     * rebuilt on every call — and once per placement for the day maximum.
     * The cells array is kept in the memo so its objects stay alive and their
     * ids cannot be recycled into a false match.
     *
     * @var array{key:string,cells:array<int, GridCell>,ranks:array<string,int>,maxRank:array<string,int>}|null
     */
    private ?array $gridMemo = null;

    /** @var array{key:string,events:array<int, PlacementEvent>,sectionToIndexes:array<string, list<int>>}|null */
    private ?array $eventsMemo = null;

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     * @param  array<int, GridCell>  $gridCells
     */
    public function penalty(
        array $assignments,
        array $events,
        ScheduleSettings $settings,
        array $roomById,
        array $gridCells,
        SchedulingContext $ctx,
    ): float {
        $penalty = 0.0;
        $grid = $this->gridMaps($gridCells);
        $slotIndexByDayStart = $grid['ranks'];

        $soft = $settings->getSoft('avoid_back_to_back');
        if ($soft['enabled']) {
            $penalty += $soft['weight'] * $this->backToBackPenalty($assignments, $events, $settings);
        }

        $softMorning = $settings->getSoft('morning_preference');
        if ($softMorning['enabled']) {
            foreach ($assignments as $placement) {
                $key = $placement->day.'|'.$placement->startMin;
                $rank = $slotIndexByDayStart[$key] ?? 0;
                $maxRank = $grid['maxRank'][$placement->day] ?? 0;
                $norm = $maxRank > 0 ? $rank / $maxRank : 0;
                $penalty += $softMorning['weight'] * $norm * 10;
            }
        }

        // Lectures crowding into the same hour. Left alone, "prefer the
        // morning" pulls every lecture to the first hour the room is free, and
        // a week of two hundred lectures comes out as a wall at 08:00 and an
        // empty afternoon — legal, and useless to everybody in it.
        //
        // Each lecture is charged for the company it keeps: a lecture running
        // alongside nine others costs nine. The cost of a crowd therefore
        // grows with its square, so the cheapest week is the evenly spread
        // one, and moving a lecture out of a crowd always pays for itself.
        $spread = $settings->getSoft('spread_over_day');
        if ($spread['enabled']) {
            $penalty += $spread['weight'] * $this->crowdingPenalty($assignments, $settings);
        }

        $pref = $settings->getSoft('instructor_preferences');
        if ($pref['enabled']) {
            foreach ($assignments as $i => $placement) {
                $event = $events[$i] ?? null;
                if ($event === null) {
                    continue;
                }
                $instructorId = $event->instructorId;
                $preferredWindows = $ctx->instructorPreferredAvailabilityByInstructorId[$instructorId] ?? [];
                $unavailableWindows = $ctx->instructorUnavailableAvailabilityByInstructorId[$instructorId] ?? [];

                if ($preferredWindows !== [] && ! $this->placementInsideAnyWindow($placement, $preferredWindows)) {
                    $penalty += $pref['weight'] * 8;
                }
                if ($this->placementOverlapsAnyWindow($placement, $unavailableWindows)) {
                    $penalty += $pref['weight'] * 15;
                }
                if ($preferredWindows === [] && $placement->startMin >= 12 * 60) {
                    $penalty += $pref['weight'] * 2;
                }
            }
        }

        $softLoad = $settings->getSoft('load_balance');
        if ($softLoad['enabled']) {
            $penalty += $softLoad['weight'] * $this->loadBalancePenalty($assignments, $events);
        }

        $softMaxDaily = $settings->getSoft('max_daily_lectures');
        if ($softMaxDaily['enabled']) {
            $penalty += $softMaxDaily['weight'] * $this->maxDailyLecturesSoftPenalty(
                $assignments,
                $events,
                $settings->maxDailyLectures()
            );
        }

        $softStudentGaps = $settings->getSoft('student_gaps');
        if ($softStudentGaps['enabled'] && $ctx->sectionPairsWithSharedStudents !== []) {
            $penalty += $softStudentGaps['weight'] * $this->studentGapsPenalty($assignments, $events, $settings, $ctx);
        }

        $softDeptProximity = $settings->getSoft('department_proximity');
        if ($softDeptProximity['enabled']) {
            $penalty += $softDeptProximity['weight'] * $this->departmentProximityPenalty($assignments, $events, $settings);
        }

        $threshold = $settings->capacityThreshold();
        foreach ($assignments as $i => $placement) {
            $event = $events[$i] ?? null;
            $room = $roomById[$placement->roomId] ?? null;
            if ($event === null || $room === null || $room->capacity < 1) {
                continue;
            }
            if (! $settings->isCapacityThresholdHard()) {
                $ratio = $event->enrollment / $room->capacity;
                if ($ratio > $threshold) {
                    $penalty += ($ratio - $threshold) * 15;
                }
            }
        }

        // Rules written about one teacher, room, course, department or
        // college. The ones marked as walls are the validator's business; the
        // rest are wishes, and a wish is worth what its weight says.
        foreach ($ctx->scoped()->breaches($assignments, $events) as $breach) {
            if ($breach['hard']) {
                continue;
            }
            $penalty += $breach['weight'] * self::SCOPED_BREACH * $breach['count'];
        }

        return $penalty;
    }

    /**
     * Lower score means a better candidate.
     *
     * @param  array<int, GridCell>  $gridCells
     */
    public function candidateValueOrderingScore(
        PlacementEvent $event,
        Placement $placement,
        ScheduleSettings $settings,
        array $gridCells,
        SchedulingContext $ctx,
    ): float {
        $score = 0.0;

        $morning = $settings->getSoft('morning_preference');
        if ($morning['enabled']) {
            $grid = $this->gridMaps($gridCells);
            $key = $placement->day.'|'.$placement->startMin;
            $rank = $grid['ranks'][$key] ?? 0;
            $maxRank = $grid['maxRank'][$placement->day] ?? 0;
            $norm = $maxRank > 0 ? $rank / $maxRank : 0;
            $score += $morning['weight'] * $norm * 10;
        }

        $pref = $settings->getSoft('instructor_preferences');
        if ($pref['enabled']) {
            $preferredWindows = $ctx->instructorPreferredAvailabilityByInstructorId[$event->instructorId] ?? [];
            if ($preferredWindows !== [] && ! $this->placementInsideAnyWindow($placement, $preferredWindows)) {
                $score += $pref['weight'] * 8;
            }
            if ($preferredWindows === [] && $placement->startMin >= 12 * 60) {
                $score += $pref['weight'] * 2;
            }
        }

        return $score;
    }

    /**
     * How much company each lecture keeps, summed over the week.
     *
     * Counted on the grid's own step, so a lecture is "alongside" another when
     * they share any part of a step — which is what a person sees on the board
     * and what a corridor feels at the change of hour.
     *
     * @param  array<int, Placement>  $assignments
     */
    private function crowdingPenalty(array $assignments, ScheduleSettings $settings): float
    {
        $step = max(5, $settings->stepMinutes());

        $counts = [];
        foreach ($assignments as $placement) {
            $from = intdiv($placement->startMin, $step);
            $to = intdiv(max($placement->startMin + 1, $placement->endMin) - 1, $step);
            for ($bucket = $from; $bucket <= $to; $bucket++) {
                $key = $placement->day.'|'.$bucket;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        $penalty = 0.0;
        foreach ($counts as $count) {
            // One lecture alone in its hour costs nothing; the second costs a
            // little; the twenty-second costs a great deal.
            $penalty += $count * ($count - 1);
        }

        return $penalty;
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     */
    private function backToBackPenalty(array $assignments, array $events, ScheduleSettings $settings): float
    {
        // Two lectures are back to back when almost nothing separates them.
        // This used to be measured in whole slots, which meant nothing once a
        // lecture could be any length.
        $step = ScheduleSettings::TOUCHING_GAP_MINUTES;
        $byInstructorDay = [];
        foreach ($assignments as $i => $placement) {
            $event = $events[$i] ?? null;
            if ($event === null) {
                continue;
            }
            $byInstructorDay[$event->instructorId][$placement->day][] = [
                'start' => $placement->startMin,
                'section' => $event->courseSectionId,
            ];
        }

        $penalty = 0.0;
        foreach ($byInstructorDay as $byDay) {
            foreach ($byDay as $slots) {
                usort($slots, fn ($a, $b) => $a['start'] <=> $b['start']);
                $count = count($slots);
                for ($a = 0; $a < $count - 1; $a++) {
                    if ($slots[$a + 1]['start'] - $slots[$a]['start'] !== $step) {
                        continue;
                    }
                    // Two consecutive hours of the same section are not two
                    // lectures in a row — they are one meeting that happens to
                    // be two hours long, and a practical is normally exactly
                    // that. Penalising them pulled the halves of a single lab
                    // onto different days, which is not how a lab is taught;
                    // this rule exists to spare an instructor an unbroken
                    // stretch of *different* classes.
                    if ($slots[$a + 1]['section'] === $slots[$a]['section']) {
                        continue;
                    }
                    $penalty += 1.0;
                }
            }
        }

        return $penalty;
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     */
    private function studentGapsPenalty(
        array $assignments,
        array $events,
        ScheduleSettings $settings,
        SchedulingContext $ctx,
    ): float {
        // An idle hour between two lectures is an idle hour whatever their
        // lengths, so it is counted on the grain of the day.
        $step = max(5, $settings->stepMinutes());
        $sectionToIndexes = $this->sectionIndexes($events);

        $penalty = 0.0;
        foreach ($ctx->sectionPairsWithSharedStudents as $pair) {
            [$sectionA, $sectionB] = $pair;
            $indexesA = $sectionToIndexes[$sectionA] ?? [];
            $indexesB = $sectionToIndexes[$sectionB] ?? [];
            if ($indexesA === [] || $indexesB === []) {
                continue;
            }
            foreach ($indexesA as $indexA) {
                $placementA = $assignments[$indexA] ?? null;
                if ($placementA === null) {
                    continue;
                }
                foreach ($indexesB as $indexB) {
                    $placementB = $assignments[$indexB] ?? null;
                    if ($placementB === null || $placementA->day !== $placementB->day) {
                        continue;
                    }

                    if ($placementA->startMin <= $placementB->startMin) {
                        $first = $placementA;
                        $second = $placementB;
                    } else {
                        $first = $placementB;
                        $second = $placementA;
                    }

                    $gap = $second->startMin - $first->endMin;
                    if ($gap < 0) {
                        $penalty += 4.0;
                        continue;
                    }
                    if ($gap === 0) {
                        $penalty += 1.0;
                        continue;
                    }
                    if ($gap === $step) {
                        $penalty += 0.5;
                        continue;
                    }
                    $penalty += min(3.0, $gap / max(1, $step));
                }
            }
        }

        return $penalty;
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     */
    private function departmentProximityPenalty(
        array $assignments,
        array $events,
        ScheduleSettings $settings,
    ): float {
        $step = max(5, $settings->stepMinutes());
        $penalty = 0.0;
        $n = count($events);

        // Only pairs taught by the same instructor can score, so compare within
        // each instructor's events instead of across every pair (was O(n²)).
        $byInstructor = [];
        for ($i = 0; $i < $n; $i++) {
            $event = $events[$i];
            if (($assignments[$i] ?? null) === null || $event->departmentId === null) {
                continue;
            }
            $byInstructor[$event->instructorId][] = $i;
        }

        foreach ($byInstructor as $indexes) {
            $count = count($indexes);
            for ($a = 0; $a < $count; $a++) {
                $i = $indexes[$a];
                $eventI = $events[$i];
                $placementI = $assignments[$i];
                for ($b = $a + 1; $b < $count; $b++) {
                    $j = $indexes[$b];
                    $eventJ = $events[$j];
                    $placementJ = $assignments[$j];
                    if ($eventI->departmentId === $eventJ->departmentId) {
                        continue;
                    }
                    if ($placementI->day !== $placementJ->day) {
                        continue;
                    }
                    $distance = abs($placementI->startMin - $placementJ->startMin);
                    if ($distance === $step) {
                        $penalty += 1.0;
                    }
                }
            }
        }

        return $penalty;
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     */
    private function loadBalancePenalty(array $assignments, array $events): float
    {
        $counts = [];
        foreach ($assignments as $i => $placement) {
            $event = $events[$i] ?? null;
            if ($event === null) {
                continue;
            }
            $counts[$event->instructorId] = ($counts[$event->instructorId] ?? 0) + 1;
        }
        if (count($counts) < 2) {
            return 0.0;
        }

        $values = array_values($counts);
        $mean = array_sum($values) / count($values);
        $variance = 0.0;
        foreach ($values as $value) {
            $variance += ($value - $mean) ** 2;
        }
        $variance /= count($values);

        return sqrt($variance);
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     */
    private function maxDailyLecturesSoftPenalty(array $assignments, array $events, int $maxPerDay): float
    {
        $byInstructorDay = [];
        foreach ($assignments as $i => $placement) {
            $event = $events[$i] ?? null;
            if ($event === null) {
                continue;
            }
            $byInstructorDay[$event->instructorId][$placement->day] = ($byInstructorDay[$event->instructorId][$placement->day] ?? 0) + 1;
        }

        $penalty = 0.0;
        foreach ($byInstructorDay as $byDay) {
            foreach ($byDay as $count) {
                if ($count > $maxPerDay) {
                    $penalty += ($count - $maxPerDay);
                }
            }
        }

        return $penalty;
    }

    /**
     * @param  array<int, GridCell>  $gridCells
     * @return array{key:string,cells:array<int, GridCell>,ranks:array<string,int>,maxRank:array<string,int>}
     */
    private function gridMaps(array $gridCells): array
    {
        $key = $this->fingerprint($gridCells);
        if ($this->gridMemo !== null && $this->gridMemo['key'] === $key) {
            return $this->gridMemo;
        }

        // Highest rank on a day: the number of cells on that day, minus one.
        $cellsPerDay = [];
        foreach ($gridCells as $cell) {
            $cellsPerDay[$cell->day] = ($cellsPerDay[$cell->day] ?? 0) + 1;
        }
        $maxRank = [];
        foreach ($cellsPerDay as $day => $count) {
            $maxRank[$day] = max(0, $count - 1);
        }

        return $this->gridMemo = [
            'key' => $key,
            'cells' => $gridCells,
            'ranks' => $this->slotRankPerDay($gridCells),
            'maxRank' => $maxRank,
        ];
    }

    /**
     * @param  array<int, PlacementEvent>  $events
     * @return array<string, list<int>>
     */
    private function sectionIndexes(array $events): array
    {
        $key = $this->fingerprint($events);
        if ($this->eventsMemo !== null && $this->eventsMemo['key'] === $key) {
            return $this->eventsMemo['sectionToIndexes'];
        }

        $sectionToIndexes = [];
        foreach ($events as $event) {
            $sectionToIndexes[$event->courseSectionId][] = $event->index;
        }
        $this->eventsMemo = ['key' => $key, 'events' => $events, 'sectionToIndexes' => $sectionToIndexes];

        return $sectionToIndexes;
    }

    /**
     * Identity of an array of objects: its size plus the ids of its ends.
     * Memos keep the array referenced, so those ids cannot be reused meanwhile.
     *
     * @param  array<int, object>  $items
     */
    private function fingerprint(array $items): string
    {
        if ($items === []) {
            return 'empty';
        }
        $first = reset($items);
        $last = end($items);

        return count($items).':'.spl_object_id($first).':'.spl_object_id($last);
    }

    /**
     * @param  array<int, GridCell>  $gridCells
     * @return array<string, int>
     */
    private function slotRankPerDay(array $gridCells): array
    {
        $byDay = [];
        foreach ($gridCells as $cell) {
            $byDay[$cell->day][] = $cell->startMin;
        }

        $map = [];
        foreach ($byDay as $day => $starts) {
            $starts = array_values(array_unique($starts));
            sort($starts);
            foreach ($starts as $idx => $start) {
                $map[$day.'|'.$start] = $idx;
            }
        }

        return $map;
    }

    /**
     * @param  list<array{day:string,startMin:int,endMin:int}>  $windows
     */
    private function placementInsideAnyWindow(Placement $placement, array $windows): bool
    {
        foreach ($windows as $window) {
            if ($window['day'] !== $placement->day) {
                continue;
            }
            if ($window['startMin'] <= $placement->startMin && $window['endMin'] >= $placement->endMin) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{day:string,startMin:int,endMin:int}>  $windows
     */
    private function placementOverlapsAnyWindow(Placement $placement, array $windows): bool
    {
        foreach ($windows as $window) {
            if ($window['day'] !== $placement->day) {
                continue;
            }
            if (TimeUtil::intervalsOverlap($placement->startMin, $placement->endMin, $window['startMin'], $window['endMin'])) {
                return true;
            }
        }

        return false;
    }
}
