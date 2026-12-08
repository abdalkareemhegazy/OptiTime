<?php

namespace App\Scheduling;

final class HardConstraintValidator
{
    private const MAX_ERROR_MESSAGES = 200;

    /** Whether violation messages are built; off in hot solver loops that only need counts. */
    private bool $collectMessages = true;

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     * @param  bool  $withMessages  false skips building the human-readable `errors` list
     *                              (counts and breakdowns are identical either way)
     * @return array{count:int,by_constraint:array<string,int>,by_event:array<int,int>,event_indexes:array<string,list<int>>,errors:list<string>}
     */
    public function evaluate(
        array $assignments,
        array $events,
        ScheduleSettings $settings,
        array $roomById,
        SchedulingContext $ctx,
        bool $withMessages = true,
    ): array {
        $this->collectMessages = $withMessages;
        $state = [
            'count' => 0,
            'by_constraint' => [],
            'by_event' => [],
            'event_indexes' => [],
            'errors' => [],
        ];

        $byIndex = $assignments;
        $n = count($events);

        for ($i = 0; $i < $n; $i++) {
            if (! isset($byIndex[$i])) {
                continue;
            }
            $placement = $byIndex[$i];
            $event = $events[$i];
            $room = $roomById[$placement->roomId] ?? null;

            if ($room === null) {
                $this->addViolation($state, 'room_exists', "Unknown room for event index {$i}", [$i]);
                continue;
            }

            if ($settings->isHardEnabled('working_hours')) {
                // A lecture may sit anywhere it fits: on a step, inside the
                // day, clear of the breaks — not only on a block boundary.
                $grid = $ctx->timeGrid ?? TimeGrid::for($settings);
                if (! $grid->isLegal($placement->day, $placement->startMin, $placement->endMin)) {
                    $this->addViolation($state, 'working_hours', "Event index {$i} is outside legal study hours", [$i]);
                }
            }

            if ($settings->isHardEnabled('instructor_availability')) {
                if (! $this->placementInsideInstructorAvailability($event->instructorId, $placement, $ctx)) {
                    $this->addViolation($state, 'instructor_availability', "Event index {$i} violates instructor availability", [$i]);
                }
            }

            if ($settings->isHardEnabled('room_status_available')) {
                $status = strtolower(trim($room->status));
                if ($status !== '' && $status !== 'available') {
                    $this->addViolation($state, 'room_status_available', "Room {$room->id} is not available for event index {$i}", [$i]);
                }
            }

            if ($settings->isHardEnabled('room_capacity') && $event->enrollment > $room->capacity) {
                $this->addViolation(
                    $state,
                    'room_capacity',
                    "Event index {$i} enrollment {$event->enrollment} exceeds room capacity {$room->capacity}",
                    [$i]
                );
            }

            if ($settings->isCapacityThresholdHard() && $room->capacity > 0) {
                $ratio = $event->enrollment / $room->capacity;
                if ($ratio > $settings->capacityThreshold()) {
                    $this->addViolation($state, 'capacity_threshold', "Event index {$i} exceeds capacity threshold", [$i]);
                }
            }

            if ($settings->isHardEnabled('lab_for_lab') && $event->requiresLab && ! $room->isLab) {
                $this->addViolation($state, 'lab_for_lab', "Event index {$i} requires lab room", [$i]);
            }
        }

        if ($settings->isMaxDailyLecturesHardEnabled()) {
            $maxPerDay = max(1, $settings->maxDailyLectures());
            $byInstructorDay = [];
            $eventIndexesByInstructorDay = [];
            foreach ($byIndex as $idx => $placement) {
                $event = $events[$idx] ?? null;
                if ($event === null) {
                    continue;
                }
                $key = $event->instructorId.'|'.$placement->day;
                $byInstructorDay[$key] = ($byInstructorDay[$key] ?? 0) + 1;
                $eventIndexesByInstructorDay[$key][] = (int) $idx;
            }
            foreach ($byInstructorDay as $key => $count) {
                if ($count <= $maxPerDay) {
                    continue;
                }
                $excess = $count - $maxPerDay;
                $indexes = $eventIndexesByInstructorDay[$key] ?? [];
                for ($k = 0; $k < $excess; $k++) {
                    $this->addViolation($state, 'max_daily_lectures', "Instructor/day {$key} exceeds max daily lectures", $indexes);
                }
            }
        }

        if ($ctx->instructorWeeklyLoadLimitsByInstructorId !== []) {
            $minutesByInstructor = [];
            foreach ($byIndex as $idx => $placement) {
                $event = $events[$idx] ?? null;
                if ($event === null) {
                    continue;
                }
                $minutesByInstructor[$event->instructorId] = ($minutesByInstructor[$event->instructorId] ?? 0)
                    + max(0, $placement->endMin - $placement->startMin);
            }

            foreach ($minutesByInstructor as $instructorId => $minutes) {
                $limits = $ctx->instructorWeeklyLoadLimitsByInstructorId[$instructorId] ?? null;
                if (! is_array($limits)) {
                    continue;
                }
                $maxHours = (int) ($limits['max'] ?? 0);
                if ($maxHours > 0 && $minutes > ($maxHours * 60)) {
                    $this->addViolation(
                        $state,
                        'instructor_max_weekly_load',
                        "Instructor {$instructorId} weekly load exceeds max ({$minutes}min > ".($maxHours * 60).'min)'
                    );
                }
            }
        }

        $checkInstructor = $settings->isHardEnabled('no_instructor_overlap');
        $checkRoom = $settings->isHardEnabled('no_room_overlap');
        $checkSection = $settings->isHardEnabled('no_section_overlap');

        if ($checkInstructor || $checkRoom || $checkSection) {
            foreach ($this->overlappingPairs($byIndex, $n) as [$i, $j]) {
                $pi = $byIndex[$i];
                $pj = $byIndex[$j];
                $ei = $events[$i];
                $ej = $events[$j];

                if ($checkInstructor && $ei->instructorId === $ej->instructorId) {
                    $this->addViolation($state, 'no_instructor_overlap', "Instructor overlap between event indexes {$i} and {$j}", [$i, $j]);
                }
                if ($checkRoom && $pi->roomId === $pj->roomId) {
                    $this->addViolation($state, 'no_room_overlap', "Room overlap between event indexes {$i} and {$j}", [$i, $j]);
                }
                if ($checkSection && $ei->courseSectionId === $ej->courseSectionId) {
                    $this->addViolation($state, 'no_section_overlap', "Section overlap between event indexes {$i} and {$j}", [$i, $j]);
                }
            }
        }

        // Two lectures in one room, back to back, when the room needs a few
        // minutes between them (moving between buildings, cleaning a lab).
        $turnaround = $settings->roomTurnaroundMinutes();
        if ($turnaround > 0 && $settings->isHardEnabled('room_turnaround')) {
            $byRoomDay = [];
            foreach ($byIndex as $idx => $placement) {
                $byRoomDay[$placement->roomId.'|'.$placement->day][] = (int) $idx;
            }
            foreach ($byRoomDay as $indexes) {
                if (count($indexes) < 2) {
                    continue;
                }
                usort($indexes, static fn (int $a, int $b): int => $byIndex[$a]->startMin <=> $byIndex[$b]->startMin);
                for ($k = 1; $k < count($indexes); $k++) {
                    $before = $byIndex[$indexes[$k - 1]];
                    $after = $byIndex[$indexes[$k]];
                    $between = $after->startMin - $before->endMin;
                    if ($between >= 0 && $between < $turnaround) {
                        $this->addViolation(
                            $state,
                            'room_turnaround',
                            "Room {$after->roomId} needs {$turnaround} minutes between lectures (got {$between})",
                            [$indexes[$k - 1], $indexes[$k]],
                        );
                    }
                }
            }
        }

        // Rules about one teacher, room, course, department or college. The
        // soft ones are the scorer's business; only the walls belong here.
        foreach ($ctx->scoped()->breaches($byIndex, $events) as $breach) {
            if (! $breach['hard']) {
                continue;
            }
            for ($k = 0; $k < $breach['count']; $k++) {
                $this->addViolation(
                    $state,
                    'scoped.'.$breach['rule'],
                    $breach['message'],
                    $breach['indexes'],
                );
            }
        }

        foreach ($state['event_indexes'] as $key => $indexMap) {
            $state['event_indexes'][$key] = array_map('intval', array_keys($indexMap));
        }

        return $state;
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     */
    public function countViolations(
        array $assignments,
        array $events,
        ScheduleSettings $settings,
        array $roomById,
        SchedulingContext $ctx,
    ): int {
        return $this->evaluate($assignments, $events, $settings, $roomById, $ctx)['count'];
    }

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     */
    public function violatesForCandidate(
        PlacementEvent $event,
        Placement $candidate,
        array $assignments,
        array $events,
        ScheduleSettings $settings,
        array $roomById,
        SchedulingContext $ctx,
    ): bool {
        $tmp = $assignments;
        $tmp[$event->index] = $candidate;

        return $this->countViolations($tmp, $events, $settings, $roomById, $ctx) > 0;
    }

    /**
     * Every pair (i < j) of placed events that share a day and overlap in time.
     *
     * Replaces an all-pairs O(n²) scan: events are bucketed by day and swept in
     * start order, so each event is only compared with those still running.
     * Pairs come back sorted by (i, j) — the order the all-pairs scan produced —
     * so violation counts, breakdowns and messages are unchanged.
     *
     * @param  array<int, Placement>  $byIndex
     * @return list<array{0:int,1:int}>
     */
    private function overlappingPairs(array $byIndex, int $n): array
    {
        $byDay = [];
        for ($i = 0; $i < $n; $i++) {
            if (isset($byIndex[$i])) {
                $byDay[$byIndex[$i]->day][] = $i;
            }
        }

        $pairs = [];
        foreach ($byDay as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            usort($indexes, static function (int $a, int $b) use ($byIndex): int {
                return [$byIndex[$a]->startMin, $a] <=> [$byIndex[$b]->startMin, $b];
            });

            $active = [];
            foreach ($indexes as $current) {
                $pc = $byIndex[$current];
                // Anything that ended at or before this start can overlap neither
                // this event nor any later one (they all start no earlier).
                foreach ($active as $key => $other) {
                    if ($byIndex[$other]->endMin <= $pc->startMin) {
                        unset($active[$key]);
                    }
                }
                foreach ($active as $other) {
                    $po = $byIndex[$other];
                    if (TimeUtil::intervalsOverlap($po->startMin, $po->endMin, $pc->startMin, $pc->endMin)) {
                        $pairs[] = $other < $current ? [$other, $current] : [$current, $other];
                    }
                }
                $active[] = $current;
            }
        }

        usort($pairs, static fn (array $a, array $b): int => $a <=> $b);

        return $pairs;
    }

    private function cellKey(Placement $placement): string
    {
        return $placement->day.'|'.$placement->startMin.'|'.$placement->endMin;
    }

    private function placementInsideInstructorAvailability(string $instructorId, Placement $placement, SchedulingContext $ctx): bool
    {
        $preferred = $ctx->instructorPreferredAvailabilityByInstructorId[$instructorId] ?? [];
        $unavailable = $ctx->instructorUnavailableAvailabilityByInstructorId[$instructorId] ?? [];

        foreach ($unavailable as $window) {
            if ($window['day'] !== $placement->day) {
                continue;
            }
            if (TimeUtil::intervalsOverlap($placement->startMin, $placement->endMin, $window['startMin'], $window['endMin'])) {
                return false;
            }
        }

        if ($preferred === []) {
            return true;
        }

        foreach ($preferred as $window) {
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
     * @param  array{count:int,by_constraint:array<string,int>,by_event:array<int,int>,event_indexes:array<string,list<int>>,errors:list<string>}  $state
     * @param  list<int>  $eventIndexes
     */
    private function addViolation(array &$state, string $key, string $message, array $eventIndexes = []): void
    {
        $state['count']++;
        $state['by_constraint'][$key] = ($state['by_constraint'][$key] ?? 0) + 1;
        foreach ($eventIndexes as $idx) {
            $state['by_event'][$idx] = ($state['by_event'][$idx] ?? 0) + 1;
            $state['event_indexes'][$key][$idx] = true;
        }
        if ($this->collectMessages && count($state['errors']) < self::MAX_ERROR_MESSAGES) {
            $state['errors'][] = $message;
        }
    }
}
