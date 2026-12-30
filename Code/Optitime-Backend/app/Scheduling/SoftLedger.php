<?php

namespace App\Scheduling;

use App\Support\Scheduling\WeekPattern;

/**
 * The soft rules' running account of one week: the penalty
 * `SoftConstraintScorer::penalty()` gives it, kept up to date as lectures
 * move, and what a move would change, worked out from the few things the
 * move touches rather than from the whole week.
 *
 * Scored whole, a term's week of three thousand lectures costs some fifty
 * milliseconds: nothing once, but a search that weighs a hundred thousand
 * moves cannot afford it, and the searches that did spent minutes weighing a
 * few thousand. A lecture that moves changes only its own costs (its hour,
 * its teacher's wishes, how full its room is), its teacher's day it leaves
 * and the one it joins, the steps of the day it leaves and those it takes,
 * the gaps between it and the sections that share its students, and the
 * scoped wishes that are about it — so that is all that is weighed again.
 *
 * It weighs exactly what the scorer weighs, term by term; the engines still
 * score the week they hand back with the scorer itself.
 *
 * Beside the penalty it counts how often two lectures of one stream meet
 * (PlacementEvent::$streams): not a soft rule of the settings, so not in the
 * penalty, but what keeps the students the plans send together able to
 * attend all they are sent to, which the engines guard first.
 */
final class SoftLedger
{
    /** @var array<int, PlacementEvent> */
    private readonly array $events;

    /** @var array<int, Placement> the week as it stands */
    private array $placed = [];

    /** @var array<string, array<int, Placement>> teacher|day => the teacher's lectures that day */
    private array $teacherDay = [];

    /** @var array<string, int> day|step => lectures running in it */
    private array $crowd = [];

    /** @var array<string, list<int>> section => its lectures */
    private array $sectionEvents = [];

    /** @var array<string, array<string, int>> section => sections it shares students with, as the first of the pair => times listed */
    private array $pairedAsFirst = [];

    /** @var array<string, array<string, int>> section => sections it shares students with, as the second of the pair => times listed */
    private array $pairedAsSecond = [];

    /** @var list<ScopedRule> the scoped wishes (the walls are the validator's) */
    private array $wishes = [];

    /** @var array<int, array<string, array<int, Placement>>> wish => day => the lectures it is about */
    private array $wishDay = [];

    /** @var array<string, int> teacher => lectures placed (how evenly they fall is a soft rule) */
    private array $teacherCount = [];

    /** @var array<string, array<string, array<int, Placement>>> stream => day => its lectures */
    private array $streamDay = [];

    /**
     * room|day => the room's lectures that day: kept only while the time a
     * room needs between two lectures is the rule this run lets bend.
     *
     * @var array<string, array<int, Placement>>
     */
    private array $roomDay = [];

    /** The hard rule this run lets bend, at its own heavy price (Phase 6, step 7). */
    private readonly ?Relaxation $relaxation;

    private readonly bool $roomDays;

    private float $total = 0.0;

    private int $meetings = 0;

    private readonly float $backToBack;

    private readonly float $morning;

    private readonly float $spread;

    private readonly float $preferences;

    private readonly float $loadBalance;

    private readonly float $maxDaily;

    private readonly float $gaps;

    private readonly float $proximity;

    private readonly bool $capacitySoft;

    private readonly float $threshold;

    private readonly int $step;

    private readonly int $maxPerDay;

    /** @var array<string, int> day|start => the start's rank in its day */
    private readonly array $ranks;

    /** @var array<string, int> day => the day's last rank */
    private readonly array $lastRank;

    /**
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     * @param  array<int, GridCell>  $gridCells
     */
    public function __construct(
        private readonly ScheduleSettings $settings,
        array $events,
        private readonly array $roomById,
        array $gridCells,
        private readonly SchedulingContext $ctx,
    ) {
        $this->events = $events;
        $weight = static fn (array $soft): float => $soft['enabled'] ? (float) $soft['weight'] : 0.0;
        $this->backToBack = $weight($settings->getSoft('avoid_back_to_back'));
        $this->morning = $weight($settings->getSoft('morning_preference'));
        $this->spread = $weight($settings->getSoft('spread_over_day'));
        $this->preferences = $weight($settings->getSoft('instructor_preferences'));
        $this->loadBalance = $weight($settings->getSoft('load_balance'));
        $this->maxDaily = $weight($settings->getSoft('max_daily_lectures'));
        $this->gaps = $ctx->sectionPairsWithSharedStudents === [] ? 0.0 : $weight($settings->getSoft('student_gaps'));
        $this->proximity = $weight($settings->getSoft('department_proximity'));
        $this->capacitySoft = ! $settings->isCapacityThresholdHard();
        $this->threshold = $settings->capacityThreshold();
        $this->step = max(5, $settings->stepMinutes());
        $this->maxPerDay = $settings->maxDailyLectures();
        $this->relaxation = $ctx->relaxation;
        $this->roomDays = $this->relaxation?->perRoomDay() ?? false;

        // The morning's ranks, as the scorer reads them off the grid.
        $starts = [];
        foreach ($gridCells as $cell) {
            $starts[$cell->day][$cell->startMin] = true;
        }
        $ranks = [];
        $lastRank = [];
        foreach ($starts as $day => $set) {
            $list = array_keys($set);
            sort($list);
            foreach ($list as $rank => $start) {
                $ranks[$day.'|'.$start] = $rank;
            }
        }
        $cellsPerDay = [];
        foreach ($gridCells as $cell) {
            $cellsPerDay[$cell->day] = ($cellsPerDay[$cell->day] ?? 0) + 1;
        }
        foreach ($cellsPerDay as $day => $count) {
            $lastRank[$day] = max(0, $count - 1);
        }
        $this->ranks = $ranks;
        $this->lastRank = $lastRank;

        foreach ($events as $event) {
            $this->sectionEvents[$event->courseSectionId][] = $event->index;
        }
        if ($this->gaps > 0) {
            foreach ($ctx->sectionPairsWithSharedStudents as [$first, $second]) {
                $this->pairedAsFirst[$first][$second] = ($this->pairedAsFirst[$first][$second] ?? 0) + 1;
                $this->pairedAsSecond[$second][$first] = ($this->pairedAsSecond[$second][$first] ?? 0) + 1;
            }
        }
        foreach ($ctx->scoped()->rules() as $rule) {
            if (! $rule->hard) {
                $this->wishes[] = $rule;
            }
        }
    }

    /**
     * The week to keep the account of, from scratch.
     *
     * @param  array<int, Placement>  $assignments
     */
    public function load(array $assignments): float
    {
        $this->placed = [];
        $this->teacherDay = [];
        $this->crowd = [];
        $this->wishDay = [];
        $this->teacherCount = [];
        $this->streamDay = [];
        $this->roomDay = [];
        $total = 0.0;

        foreach ($assignments as $index => $placement) {
            $index = (int) $index;
            $event = $this->events[$index] ?? null;
            if ($event === null) {
                continue;
            }
            $this->placed[$index] = $placement;
            if ($this->roomDays) {
                $this->roomDay[$placement->roomId.'|'.$placement->day][$index] = $placement;
            }
            $this->teacherCount[$event->instructorId] = ($this->teacherCount[$event->instructorId] ?? 0) + 1;
            $this->teacherDay[$event->instructorId.'|'.$placement->day][$index] = $placement;
            foreach ($event->streams as $stream) {
                $this->streamDay[$stream][$placement->day][$index] = $placement;
            }
            foreach ($this->stepsOf($placement) as $key) {
                $this->crowd[$key] = ($this->crowd[$key] ?? 0) + 1;
            }
            foreach ($this->wishes as $w => $rule) {
                if ($rule->covers($event, $placement)) {
                    $this->wishDay[$w][$placement->day][$index] = $placement;
                }
            }
            $total += $this->ownCost($event, $placement);
        }

        foreach ($this->teacherDay as $members) {
            $total += $this->dayCost($members);
        }
        foreach ($this->roomDay as $members) {
            $total += $this->relaxation->roomDayCost($members);
        }
        foreach ($this->crowd as $count) {
            $total += $this->spread * $count * ($count - 1);
        }
        if ($this->gaps > 0) {
            foreach ($this->ctx->sectionPairsWithSharedStudents as [$first, $second]) {
                foreach ($this->sectionEvents[$first] ?? [] as $a) {
                    $placementA = $this->placed[$a] ?? null;
                    if ($placementA === null) {
                        continue;
                    }
                    foreach ($this->sectionEvents[$second] ?? [] as $b) {
                        $placementB = $this->placed[$b] ?? null;
                        if ($placementB !== null) {
                            $total += $this->gaps * $this->gap($placementA, $placementB);
                        }
                    }
                }
            }
        }
        foreach ($this->wishDay as $w => $byDay) {
            $total += $this->wishCost($w, $byDay);
        }
        $total += $this->loadBalance * $this->loadSpread($this->teacherCount);

        $meetings = 0;
        foreach ($this->placed as $index => $placement) {
            $meetings += $this->meetingsAt($this->events[$index], $placement);
        }
        $this->meetings = intdiv($meetings, 2);

        return $this->total = $total;
    }

    public function total(): float
    {
        return $this->total;
    }

    /** How many times two lectures of one stream meet in the week. */
    public function meetings(): int
    {
        return $this->meetings;
    }

    /** What the week's penalty would become, less what it is, were a lecture moved there. */
    public function delta(int $index, Placement $to): float
    {
        $from = $this->placed[$index] ?? null;
        $event = $this->events[$index] ?? null;
        if ($from === null || $event === null || $from === $to) {
            return 0.0;
        }

        $delta = $this->ownCost($event, $to) - $this->ownCost($event, $from);

        // The teacher's day it leaves and the one it joins.
        $teacher = $event->instructorId;
        $leaving = $this->teacherDay[$teacher.'|'.$from->day] ?? [];
        if ($from->day === $to->day) {
            $after = $leaving;
            $after[$index] = $to;
            $delta += $this->dayCost($after) - $this->dayCost($leaving);
        } else {
            $joining = $this->teacherDay[$teacher.'|'.$to->day] ?? [];
            $left = $leaving;
            unset($left[$index]);
            $joined = $joining;
            $joined[$index] = $to;
            $delta += $this->dayCost($left) + $this->dayCost($joined)
                - $this->dayCost($leaving) - $this->dayCost($joining);
        }

        // The room's day it leaves and the one it joins, while the time a
        // room needs between lectures is the rule this run lets bend.
        if ($this->roomDays) {
            $delta += $this->roomDayDelta($index, $from, $to);
        }

        // The steps it leaves, then the ones it takes: a crowd costs the
        // square of its size, so a step losing one of c lectures saves
        // 2(c - 1), and one gaining a lecture where c already are costs 2c.
        if ($this->spread > 0) {
            $counts = [];
            foreach ($this->stepsOf($from) as $key) {
                $count = $this->crowd[$key] ?? 0;
                $delta -= $this->spread * 2 * ($count - 1);
                $counts[$key] = $count - 1;
            }
            foreach ($this->stepsOf($to) as $key) {
                $count = $counts[$key] ?? ($this->crowd[$key] ?? 0);
                $delta += $this->spread * 2 * $count;
            }
        }

        if ($this->gaps > 0) {
            $delta += $this->gaps * ($this->gapsWith($event, $to) - $this->gapsWith($event, $from));
        }

        foreach ($this->wishes as $w => $rule) {
            $before = $rule->covers($event, $from);
            $after = $rule->covers($event, $to);
            if (! $before && ! $after) {
                continue;
            }
            $delta += $this->wishDelta($w, $index, $before ? $from : null, $after ? $to : null);
        }

        return $delta;
    }

    /** Moves a lecture in the account, and returns what that changed. */
    public function move(int $index, Placement $to): float
    {
        $from = $this->placed[$index] ?? null;
        $event = $this->events[$index] ?? null;
        if ($from === null || $event === null || $from === $to) {
            return 0.0;
        }
        $delta = $this->delta($index, $to);

        $this->placed[$index] = $to;
        if ($this->roomDays) {
            $leaving = $from->roomId.'|'.$from->day;
            unset($this->roomDay[$leaving][$index]);
            if ($this->roomDay[$leaving] === []) {
                unset($this->roomDay[$leaving]);
            }
            $this->roomDay[$to->roomId.'|'.$to->day][$index] = $to;
        }
        $teacher = $event->instructorId;
        unset($this->teacherDay[$teacher.'|'.$from->day][$index]);
        if ($this->teacherDay[$teacher.'|'.$from->day] === []) {
            unset($this->teacherDay[$teacher.'|'.$from->day]);
        }
        $this->teacherDay[$teacher.'|'.$to->day][$index] = $to;
        foreach ($this->stepsOf($from) as $key) {
            if (--$this->crowd[$key] === 0) {
                unset($this->crowd[$key]);
            }
        }
        foreach ($this->stepsOf($to) as $key) {
            $this->crowd[$key] = ($this->crowd[$key] ?? 0) + 1;
        }
        foreach ($this->wishes as $w => $rule) {
            if ($rule->covers($event, $from)) {
                unset($this->wishDay[$w][$from->day][$index]);
            }
            if ($rule->covers($event, $to)) {
                $this->wishDay[$w][$to->day][$index] = $to;
            }
        }
        if ($event->streams !== []) {
            $this->meetings += $this->meetingsAt($event, $to) - $this->meetingsAt($event, $from);
            foreach ($event->streams as $stream) {
                unset($this->streamDay[$stream][$from->day][$index]);
                $this->streamDay[$stream][$to->day][$index] = $to;
            }
        }
        $this->total += $delta;

        return $delta;
    }

    /** How many more (or, below zero, fewer) times its streams would meet with a lecture moved there. */
    public function meetingsDelta(int $index, Placement $to): int
    {
        $from = $this->placed[$index] ?? null;
        $event = $this->events[$index] ?? null;
        if ($from === null || $event === null || $event->streams === [] || $from === $to) {
            return 0;
        }

        return $this->meetingsAt($event, $to) - $this->meetingsAt($event, $from);
    }

    /**
     * What placing a lecture not yet in the week there would add to the
     * penalty, but for the share that is the same wherever it goes — how its
     * teacher's count of lectures weighs against the others' — so places can
     * be weighed against each other with it.
     */
    public function placeCost(int $index, Placement $at): float
    {
        $event = $this->events[$index] ?? null;
        if ($event === null || isset($this->placed[$index])) {
            return 0.0;
        }

        $cost = $this->ownCost($event, $at);
        $day = $this->teacherDay[$event->instructorId.'|'.$at->day] ?? [];
        $joined = $day;
        $joined[$index] = $at;
        $cost += $this->dayCost($joined) - $this->dayCost($day);
        if ($this->spread > 0) {
            foreach ($this->stepsOf($at) as $key) {
                $cost += $this->spread * 2 * ($this->crowd[$key] ?? 0);
            }
        }
        if ($this->gaps > 0) {
            $cost += $this->gaps * $this->gapsWith($event, $at);
        }
        foreach ($this->wishes as $w => $rule) {
            if ($rule->covers($event, $at)) {
                $cost += $this->wishDelta($w, $index, null, $at);
            }
        }
        if ($this->roomDays) {
            $cost += $this->roomDayDelta($index, null, $at);
        }

        return $cost;
    }

    /** How many times its streams would meet were a lecture not yet in the week placed there. */
    public function placeMeetings(int $index, Placement $at): int
    {
        $event = $this->events[$index] ?? null;

        return $event === null || isset($this->placed[$index]) ? 0 : $this->meetingsAt($event, $at);
    }

    /** Puts a lecture not yet in the week into it, and returns what that added. */
    public function place(int $index, Placement $at): float
    {
        $event = $this->events[$index] ?? null;
        if ($event === null || isset($this->placed[$index])) {
            return 0.0;
        }
        $spreadBefore = $this->loadSpread($this->teacherCount);
        $added = $this->placeCost($index, $at);
        $this->meetings += $this->meetingsAt($event, $at);

        $this->placed[$index] = $at;
        if ($this->roomDays) {
            $this->roomDay[$at->roomId.'|'.$at->day][$index] = $at;
        }
        $this->teacherCount[$event->instructorId] = ($this->teacherCount[$event->instructorId] ?? 0) + 1;
        $this->teacherDay[$event->instructorId.'|'.$at->day][$index] = $at;
        foreach ($this->stepsOf($at) as $key) {
            $this->crowd[$key] = ($this->crowd[$key] ?? 0) + 1;
        }
        foreach ($this->wishes as $w => $rule) {
            if ($rule->covers($event, $at)) {
                $this->wishDay[$w][$at->day][$index] = $at;
            }
        }
        foreach ($event->streams as $stream) {
            $this->streamDay[$stream][$at->day][$index] = $at;
        }
        $added += $this->loadBalance * ($this->loadSpread($this->teacherCount) - $spreadBefore);
        $this->total += $added;

        return $added;
    }

    /* ---- One lecture's own costs ------------------------------------------------------- */

    /** Its hour, its teacher's wishes, how full its room is. */
    private function ownCost(PlacementEvent $event, Placement $placement): float
    {
        $cost = 0.0;
        if ($this->morning > 0) {
            $rank = $this->ranks[$placement->day.'|'.$placement->startMin] ?? 0;
            $last = $this->lastRank[$placement->day] ?? 0;
            $cost += $this->morning * ($last > 0 ? $rank / $last : 0) * 10;
        }
        if ($this->preferences > 0) {
            $preferred = $this->ctx->instructorPreferredAvailabilityByInstructorId[$event->instructorId] ?? [];
            if ($preferred !== [] && ! $this->insideAny($placement, $preferred)) {
                $cost += $this->preferences * 8;
            }
            foreach ($this->ctx->instructorUnavailableAvailabilityByInstructorId[$event->instructorId] ?? [] as $window) {
                if ($placement->meets($window)) {
                    $cost += $this->preferences * 15;
                    break;
                }
            }
            if ($preferred === [] && $placement->startMin >= 12 * 60) {
                $cost += $this->preferences * 2;
            }
        }
        if ($this->capacitySoft) {
            $room = $this->roomById[$placement->roomId] ?? null;
            if ($room !== null && $room->capacity >= 1) {
                $ratio = $event->enrollment / $room->capacity;
                if ($ratio > $this->threshold) {
                    $cost += ($ratio - $this->threshold) * 15;
                }
            }
        }
        if ($this->relaxation !== null) {
            $cost += $this->relaxation->lectureCost($event, $placement);
        }

        return $cost;
    }

    /** @param list<array{day:string,startMin:int,endMin:int}> $windows */
    private function insideAny(Placement $placement, array $windows): bool
    {
        foreach ($windows as $window) {
            if ($window['day'] === $placement->day
                && $window['startMin'] <= $placement->startMin && $window['endMin'] >= $placement->endMin) {
                return true;
            }
        }

        return false;
    }

    /* ---- A teacher's day ------------------------------------------------------------------ */

    /**
     * Lectures in a row, past the day's limit, and in a row with another
     * department's, for one teacher's lectures of one day.
     *
     * @param  array<int, Placement>  $members
     */
    private function dayCost(array $members): float
    {
        $count = count($members);
        if ($count === 0) {
            return 0.0;
        }
        $cost = 0.0;
        if ($this->maxDaily > 0 && $count > $this->maxPerDay) {
            $cost += $this->maxDaily * ($count - $this->maxPerDay);
        }
        if ($this->relaxation !== null) {
            $cost += $this->relaxation->dayCost($count);
        }
        if ($count < 2 || ($this->backToBack <= 0 && $this->proximity <= 0)) {
            return $cost;
        }

        // In the order the scorer reads them: by start, then as they were placed.
        $rows = [];
        foreach ($members as $index => $placement) {
            $rows[] = [$placement->startMin, $index, $placement->endMin];
        }
        sort($rows);

        // One lecture running straight into another (Phase 6, step 8: end to
        // start, every pair, as the scorer counts them).
        if ($this->backToBack > 0) {
            for ($a = 0; $a < $count; $a++) {
                for ($b = $a + 1; $b < $count; $b++) {
                    if (SoftConstraintScorer::touching($rows[$a][2], $rows[$b][0])
                        && $this->events[$rows[$b][1]]->courseSectionId !== $this->events[$rows[$a][1]]->courseSectionId) {
                        $cost += $this->backToBack;
                    }
                }
            }
        }
        if ($this->proximity > 0) {
            for ($a = 0; $a < $count; $a++) {
                $eventA = $this->events[$rows[$a][1]];
                if ($eventA->departmentId === null) {
                    continue;
                }
                for ($b = $a + 1; $b < $count; $b++) {
                    $eventB = $this->events[$rows[$b][1]];
                    if ($eventB->departmentId !== null && $eventA->departmentId !== $eventB->departmentId
                        && SoftConstraintScorer::touching($rows[$a][2], $rows[$b][0])) {
                        $cost += $this->proximity;
                    }
                }
            }
        }

        return $cost;
    }

    /* ---- A room's day, while the time between its lectures may bend ------------------------- */

    /**
     * What a lecture leaving one room's day (or none) for another (or none)
     * changes in what the rooms' days cost.
     */
    private function roomDayDelta(int $index, ?Placement $from, ?Placement $to): float
    {
        $leaving = $from === null ? null : $from->roomId.'|'.$from->day;
        $joining = $to === null ? null : $to->roomId.'|'.$to->day;
        if ($leaving !== null && $leaving === $joining) {
            $before = $this->roomDay[$leaving] ?? [];
            $after = $before;
            $after[$index] = $to;

            return $this->relaxation->roomDayCost($after) - $this->relaxation->roomDayCost($before);
        }
        $delta = 0.0;
        if ($leaving !== null) {
            $before = $this->roomDay[$leaving] ?? [];
            $after = $before;
            unset($after[$index]);
            $delta += $this->relaxation->roomDayCost($after) - $this->relaxation->roomDayCost($before);
        }
        if ($joining !== null) {
            $before = $this->roomDay[$joining] ?? [];
            $after = $before;
            $after[$index] = $to;
            $delta += $this->relaxation->roomDayCost($after) - $this->relaxation->roomDayCost($before);
        }

        return $delta;
    }

    /* ---- The steps of a day ---------------------------------------------------------------- */

    /** @return list<string> the steps of its day a lecture runs in */
    private function stepsOf(Placement $placement): array
    {
        $from = intdiv($placement->startMin, $this->step);
        $to = intdiv(max($placement->startMin + 1, $placement->endMin) - 1, $this->step);
        $out = [];
        for ($bucket = $from; $bucket <= $to; $bucket++) {
            $out[] = $placement->day.'|'.$bucket;
        }

        return $out;
    }

    /* ---- Students shared between sections ---------------------------------------------------- */

    /** The idle time between two lectures students take both of, as the scorer counts it. */
    private function gap(Placement $a, Placement $b): float
    {
        if ($a->day !== $b->day) {
            return 0.0;
        }
        [$first, $second] = $a->startMin <= $b->startMin ? [$a, $b] : [$b, $a];
        $gap = $second->startMin - $first->endMin;
        if ($gap < 0) {
            return 4.0;
        }
        if ($gap === 0) {
            return 1.0;
        }
        if ($gap === $this->step) {
            return 0.5;
        }

        return min(3.0, $gap / $this->step);
    }

    /**
     * The gaps a lecture at a place has with the lectures of the sections
     * that share its students, everything else where it stands: as the first
     * of each pair it is listed in and as the second.
     */
    private function gapsWith(PlacementEvent $event, Placement $at): float
    {
        $section = $event->courseSectionId;
        $sum = 0.0;
        foreach ([[$this->pairedAsFirst[$section] ?? [], true], [$this->pairedAsSecond[$section] ?? [], false]] as [$partners, $first]) {
            foreach ($partners as $partner => $times) {
                if ($first && $partner === $section) {
                    // A section paired with itself meets itself, once a listing.
                    $sum += $times * $this->gap($at, $at);
                }
                foreach ($this->sectionEvents[$partner] ?? [] as $other) {
                    $there = $this->placed[$other] ?? null;
                    if ($there === null || $other === $event->index) {
                        continue;
                    }
                    $sum += $times * ($first ? $this->gap($at, $there) : $this->gap($there, $at));
                }
            }
        }

        return $sum;
    }

    /* ---- Streams ------------------------------------------------------------------------- */

    /** How many lectures of its streams a lecture would meet there, itself aside. */
    private function meetingsAt(PlacementEvent $event, Placement $at): int
    {
        $met = 0;
        foreach ($event->streams as $stream) {
            foreach ($this->streamDay[$stream][$at->day] ?? [] as $index => $there) {
                if ($index !== $event->index && $there->startMin < $at->endMin && $at->startMin < $there->endMin
                    && WeekPattern::overlaps($there->weeks, $at->weeks)) {
                    $met++;
                }
            }
        }

        return $met;
    }

    /* ---- Scoped wishes --------------------------------------------------------------------- */

    /** @param array<string, array<int, Placement>> $byDay */
    private function wishCost(int $w, array $byDay): float
    {
        $rule = $this->wishes[$w];
        $scoped = $this->ctx->scoped();
        if ($rule->key === 'max_weekly_days') {
            $mine = [];
            foreach ($byDay as $members) {
                $mine += $members;
            }

            return $rule->weight * 8.0 * $scoped->costOf($rule, $mine);
        }
        $count = 0;
        foreach ($byDay as $members) {
            if ($members !== []) {
                $count += $scoped->costOf($rule, $members);
            }
        }

        return $rule->weight * 8.0 * $count;
    }

    /**
     * What one wish would cost the week with the lecture moved: a wish about
     * a day at a time is weighed again for the two days alone.
     */
    private function wishDelta(int $w, int $index, ?Placement $from, ?Placement $to): float
    {
        $byDay = $this->wishDay[$w] ?? [];
        $before = $byDay;
        if ($from !== null) {
            unset($byDay[$from->day][$index]);
        }
        if ($to !== null) {
            $byDay[$to->day][$index] = $to;
        }
        $rule = $this->wishes[$w];
        if ($rule->key === 'max_weekly_days') {
            return $this->wishCost($w, $byDay) - $this->wishCost($w, $before);
        }
        $days = array_unique(array_filter([$from?->day, $to?->day]));

        return $this->wishCost($w, array_intersect_key($byDay, array_flip($days)))
            - $this->wishCost($w, array_intersect_key($before, array_flip($days)));
    }

    /* ---- The teachers' loads ------------------------------------------------------------------ */

    /**
     * How unevenly the lectures fall among the teachers; a move never changes it.
     *
     * @param  array<string, int>  $counts
     */
    private function loadSpread(array $counts): float
    {
        if (count($counts) < 2) {
            return 0.0;
        }
        $mean = array_sum($counts) / count($counts);
        $variance = 0.0;
        foreach ($counts as $value) {
            $variance += ($value - $mean) ** 2;
        }

        return sqrt($variance / count($counts));
    }
}
