<?php

namespace App\Scheduling;

use App\Support\Scheduling\WeekPattern;

final class HardConstraintValidator
{
    private const MAX_ERROR_MESSAGES = 200;

    /** Whether violation messages are built; off in hot solver loops that only need counts. */
    private bool $collectMessages = true;

    /** Whether each violation is kept on its own, with its lectures and facts (Phase 6, step 8). */
    private bool $collectInstances = false;

    /**
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @param  array<string, RoomRef>  $roomById
     * @param  bool  $withMessages  false skips building the human-readable `errors` list
     *                              (counts and breakdowns are identical either way)
     * @param  bool  $withInstances  also list each violation on its own (`instances`): its rule,
     *                               its lectures and what a message about it needs to say
     * @return array{count:int,by_constraint:array<string,int>,by_event:array<int,int>,event_indexes:array<string,list<int>>,errors:list<string>,instances?:list<array{rule:string,indexes:list<int>,meta:array<string,mixed>}>}
     */
    public function evaluate(
        array $assignments,
        array $events,
        ScheduleSettings $settings,
        array $roomById,
        SchedulingContext $ctx,
        bool $withMessages = true,
        bool $withInstances = false,
    ): array {
        $this->collectMessages = $withMessages;
        $this->collectInstances = $withInstances;
        $state = [
            'count' => 0,
            'by_constraint' => [],
            'by_event' => [],
            'event_indexes' => [],
            'errors' => [],
        ];
        if ($withInstances) {
            $state['instances'] = [];
        }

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
                $this->addViolation($state, 'room_exists', "Unknown room for event index {$i}", [$i], ['room_id' => $placement->roomId]);

                continue;
            }

            if ($settings->isHardEnabled('working_hours')) {
                // A lecture may sit anywhere it fits: on a step, inside the
                // day, clear of the breaks — not only on a block boundary.
                $grid = $ctx->timeGrid ?? TimeGrid::for($settings);
                if (! $grid->isLegal($placement->day, $placement->startMin, $placement->endMin)) {
                    $this->addViolation($state, 'working_hours', "Event index {$i} is outside legal study hours", [$i], ['room_id' => $room->id]);
                }
            }

            if ($settings->isHardEnabled('instructor_availability')) {
                // Every teacher on the section, not only the one carrying it.
                foreach ($event->teacherIds() as $teacherId) {
                    if (! $this->placementInsideInstructorAvailability($teacherId, $placement, $ctx)) {
                        $this->addViolation($state, 'instructor_availability', "Event index {$i} violates instructor availability", [$i], ['teacher_id' => $teacherId]);
                        break;
                    }
                }
            }

            if ($settings->isHardEnabled('room_status_available')) {
                $status = strtolower(trim($room->status));
                if ($status !== '' && $status !== 'available') {
                    $this->addViolation($state, 'room_status_available', "Room {$room->id} is not available for event index {$i}", [$i], ['room_id' => $room->id, 'status' => $status]);
                }
            }

            // Another faculty's timetable in force holds the room then (Phase 6, step 5).
            if ($ctx->roomTakenElsewhere($placement)) {
                $this->addViolation($state, 'room_taken_elsewhere', "Room {$room->id} is taken by another faculty's timetable for event index {$i}", [$i], ['room_id' => $room->id]);
            }

            if ($settings->isHardEnabled('room_capacity') && $event->enrollment > $room->capacity) {
                $this->addViolation(
                    $state,
                    'room_capacity',
                    "Event index {$i} enrollment {$event->enrollment} exceeds room capacity {$room->capacity}",
                    [$i],
                    ['room_id' => $room->id, 'enrollment' => $event->enrollment, 'capacity' => $room->capacity],
                );
            }

            if ($settings->isCapacityThresholdHard() && $room->capacity > 0) {
                $ratio = $event->enrollment / $room->capacity;
                if ($ratio > $settings->capacityThreshold()) {
                    $this->addViolation($state, 'capacity_threshold', "Event index {$i} exceeds capacity threshold", [$i], [
                        'room_id' => $room->id,
                        'enrollment' => $event->enrollment,
                        'capacity' => $room->capacity,
                        'threshold' => $settings->capacityThreshold(),
                    ]);
                }
            }

            if ($settings->isHardEnabled('lab_for_lab') && $event->requiresLab && ! $room->isLab) {
                $this->addViolation($state, 'lab_for_lab', "Event index {$i} requires lab room", [$i], ['room_id' => $room->id]);
            }
        }

        // A week of figures is counted for each week it differs in: an odd and
        // an even week once a lecture alternates (Phase 6, step 6), the busier
        // of the two being the one a limit is held to.
        $parities = WeekPattern::paritiesOf(array_map(fn (Placement $placement) => $placement->weeks, $byIndex));

        if ($settings->isMaxDailyLecturesHardEnabled()) {
            $maxPerDay = max(1, $settings->maxDailyLectures());
            $byInstructorDay = [];
            $eventIndexesByInstructorDay = [];
            foreach ($byIndex as $idx => $placement) {
                $event = $events[$idx] ?? null;
                if ($event === null) {
                    continue;
                }
                foreach ($event->teacherIds() as $teacherId) {
                    $key = $teacherId.'|'.$placement->day;
                    foreach ($parities as $parity) {
                        if (! WeekPattern::inParity($placement->weeks, $parity)) {
                            continue;
                        }
                        $byInstructorDay[$key][$parity] = ($byInstructorDay[$key][$parity] ?? 0) + 1;
                        $eventIndexesByInstructorDay[$key][$parity][] = (int) $idx;
                    }
                }
            }
            foreach ($byInstructorDay as $key => $byParity) {
                $count = max($byParity);
                if ($count <= $maxPerDay) {
                    continue;
                }
                $excess = $count - $maxPerDay;
                $indexes = $eventIndexesByInstructorDay[$key][array_search($count, $byParity, true)] ?? [];
                [$teacherId, $day] = explode('|', $key, 2);
                for ($k = 0; $k < $excess; $k++) {
                    // One instance for the teacher's day, however far past the limit.
                    $this->addViolation(
                        $state,
                        'max_daily_lectures',
                        "Instructor/day {$key} exceeds max daily lectures",
                        $indexes,
                        $k === 0 ? ['teacher_id' => $teacherId, 'day' => $day, 'count' => $count, 'limit' => $maxPerDay] : null,
                    );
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
                // Each teacher's load counts their share of the meeting, in each
                // week it is held.
                foreach ($event->teacherIds() as $teacherId) {
                    foreach ($parities as $parity) {
                        if (! WeekPattern::inParity($placement->weeks, $parity)) {
                            continue;
                        }
                        $minutesByInstructor[$teacherId][$parity] = ($minutesByInstructor[$teacherId][$parity] ?? 0)
                            + (int) round(max(0, $placement->endMin - $placement->startMin) * $event->shareOf($teacherId));
                    }
                }
            }

            foreach ($minutesByInstructor as $instructorId => $byParity) {
                $minutes = max($byParity);
                $limits = $ctx->instructorWeeklyLoadLimitsByInstructorId[$instructorId] ?? null;
                if (! is_array($limits)) {
                    continue;
                }
                $maxHours = (int) ($limits['max'] ?? 0);
                if ($maxHours > 0 && $minutes > ($maxHours * 60)) {
                    $this->addViolation(
                        $state,
                        'instructor_max_weekly_load',
                        "Instructor {$instructorId} weekly load exceeds max ({$minutes}min > ".($maxHours * 60).'min)',
                        $this->collectInstances ? $this->lecturesOf((string) $instructorId, $byIndex, $events) : [],
                        ['teacher_id' => (string) $instructorId, 'minutes' => $minutes, 'limit_minutes' => $maxHours * 60],
                        // Named for the instance only: the counts stay as they were.
                        indexesForCounts: false,
                    );
                }
            }
        }

        $checkInstructor = $settings->isHardEnabled('no_instructor_overlap');
        $checkRoom = $settings->isHardEnabled('no_room_overlap');
        $checkSection = $settings->isHardEnabled('no_section_overlap');

        if ($checkInstructor || $checkRoom || $checkSection) {
            foreach ($this->clashingPairs($byIndex, $events, $n, $checkInstructor, $checkRoom, $checkSection) as [$i, $j, $teacher, $room, $section]) {
                if ($teacher) {
                    $shared = array_values(array_intersect($events[$i]->teacherIds(), $events[$j]->teacherIds()));
                    $this->addViolation($state, 'no_instructor_overlap', "Instructor overlap between event indexes {$i} and {$j}", [$i, $j], ['teacher_id' => $shared[0] ?? null]);
                }
                if ($room) {
                    $this->addViolation($state, 'no_room_overlap', "Room overlap between event indexes {$i} and {$j}", [$i, $j], ['room_id' => $byIndex[$i]->roomId]);
                }
                if ($section) {
                    $this->addViolation($state, 'no_section_overlap', "Section overlap between event indexes {$i} and {$j}", [$i, $j], ['section_id' => $events[$i]->courseSectionId]);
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
                    $after = $byIndex[$indexes[$k]];
                    // The lecture before it in the weeks it is held: an odd-week
                    // one is no neighbour of an even-week one.
                    for ($m = $k - 1; $m >= 0; $m--) {
                        $before = $byIndex[$indexes[$m]];
                        if (! WeekPattern::overlaps($before->weeks, $after->weeks)) {
                            continue;
                        }
                        $between = $after->startMin - $before->endMin;
                        if ($between >= 0 && $between < $turnaround) {
                            $this->addViolation(
                                $state,
                                'room_turnaround',
                                "Room {$after->roomId} needs {$turnaround} minutes between lectures (got {$between})",
                                [$indexes[$m], $indexes[$k]],
                                ['room_id' => $after->roomId, 'needed' => $turnaround, 'got' => $between],
                            );
                        }

                        break;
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
                    $k === 0 ? ['rule' => $breach['rule'], 'count' => $breach['count'], 'message' => $breach['message']] : null,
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
     * Every pair (i < j) of placed lectures that overlap in a week both are
     * held and share something that cannot be in two places at once — a
     * teacher, the room, the section — with which of the three they share.
     *
     * Only lectures that share one are compared: they are grouped by teacher,
     * by room and by section, day by day, and each group swept in start order.
     * A faculty's week has a hundred lectures running at once, and setting
     * each against everything else running then took 160 ms a week — most of
     * a polishing move; a teacher's day or a room's is a handful of lectures.
     * Pairs come back sorted by (i, j), the order the all-pairs scan produced,
     * so violation counts, breakdowns and messages are unchanged.
     *
     * @param  array<int, Placement>  $byIndex
     * @param  array<int, PlacementEvent>  $events
     * @return list<array{0:int,1:int,2:bool,3:bool,4:bool}> i, j, and whether they share a teacher, the room, the section
     */
    private function clashingPairs(array $byIndex, array $events, int $n, bool $teachers, bool $rooms, bool $sections): array
    {
        $groups = [];
        for ($i = 0; $i < $n; $i++) {
            if (! isset($byIndex[$i])) {
                continue;
            }
            $day = $byIndex[$i]->day;
            if ($teachers) {
                foreach ($events[$i]->teacherIds() as $teacherId) {
                    $groups[0][$teacherId.'|'.$day][] = $i;
                }
            }
            if ($rooms) {
                $groups[1][$byIndex[$i]->roomId.'|'.$day][] = $i;
            }
            if ($sections) {
                $groups[2][$events[$i]->courseSectionId.'|'.$day][] = $i;
            }
        }

        $found = [];
        foreach ($groups as $kind => $byKey) {
            foreach ($byKey as $indexes) {
                if (count($indexes) < 2) {
                    continue;
                }
                foreach ($this->overlapsAmong($byIndex, $indexes) as [$a, $b]) {
                    // a < b < n, so the key orders the pairs as (a, b) does.
                    $key = $a * $n + $b;
                    $found[$key] ??= [$a, $b, false, false, false];
                    $found[$key][2 + $kind] = true;
                }
            }
        }
        ksort($found);

        return array_values($found);
    }

    /**
     * The pairs (i < j) among lectures of one day that overlap in a week both
     * are held, swept in start order so each is compared only with those
     * still running.
     *
     * @param  array<int, Placement>  $byIndex
     * @param  list<int>  $indexes
     * @return list<array{0:int,1:int}>
     */
    private function overlapsAmong(array $byIndex, array $indexes): array
    {
        usort($indexes, static fn (int $a, int $b): int => [$byIndex[$a]->startMin, $a] <=> [$byIndex[$b]->startMin, $b]);

        $pairs = [];
        $active = [];
        foreach ($indexes as $current) {
            $pc = $byIndex[$current];
            // Anything that ended at or before this start can overlap neither
            // this lecture nor any later one (they all start no earlier).
            foreach ($active as $key => $other) {
                if ($byIndex[$other]->endMin <= $pc->startMin) {
                    unset($active[$key]);
                }
            }
            foreach ($active as $other) {
                $po = $byIndex[$other];
                // Only in a week both are held (Phase 6, step 6).
                if (TimeUtil::intervalsOverlap($po->startMin, $po->endMin, $pc->startMin, $pc->endMin)
                    && WeekPattern::overlaps($po->weeks, $pc->weeks)) {
                    $pairs[] = $other < $current ? [$other, $current] : [$current, $other];
                }
            }
            $active[] = $current;
        }

        return $pairs;
    }

    /**
     * Whether a lecture keeps out of the times the teacher closed (H6).
     *
     * A preferred time is a wish the soft rules weigh, not a limit: a lecture
     * outside it costs, and is never refused. (It used to be a limit, so a
     * teacher who preferred a few hours was refused every hour the screen
     * told them was open.)
     */
    private function placementInsideInstructorAvailability(string $instructorId, Placement $placement, SchedulingContext $ctx): bool
    {
        foreach ($ctx->instructorUnavailableAvailabilityByInstructorId[$instructorId] ?? [] as $window) {
            // In a week both are held: a lecture elsewhere in the odd weeks
            // leaves the teacher free in the even ones (Phase 6, step 6).
            if ($placement->meets($window)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A teacher's lectures in the week, for naming what a weekly limit is about.
     *
     * @param  array<int, Placement>  $byIndex
     * @param  array<int, PlacementEvent>  $events
     * @return list<int>
     */
    private function lecturesOf(string $teacherId, array $byIndex, array $events): array
    {
        $out = [];
        foreach ($byIndex as $idx => $placement) {
            $event = $events[$idx] ?? null;
            if ($event !== null && in_array($teacherId, $event->teacherIds(), true)) {
                $out[] = (int) $idx;
            }
        }

        return $out;
    }

    /**
     * @param  array{count:int,by_constraint:array<string,int>,by_event:array<int,int>,event_indexes:array<string,list<int>>,errors:list<string>}  $state
     * @param  list<int>  $eventIndexes
     * @param  array<string, mixed>|null  $meta  what a message about this violation needs; null when it
     *                                           repeats one already listed (a limit passed by more than one)
     * @param  bool  $indexesForCounts  whether the lectures count towards `by_event` and `event_indexes`
     */
    private function addViolation(
        array &$state,
        string $key,
        string $message,
        array $eventIndexes = [],
        ?array $meta = [],
        bool $indexesForCounts = true,
    ): void {
        $state['count']++;
        $state['by_constraint'][$key] = ($state['by_constraint'][$key] ?? 0) + 1;
        if ($indexesForCounts) {
            foreach ($eventIndexes as $idx) {
                $state['by_event'][$idx] = ($state['by_event'][$idx] ?? 0) + 1;
                $state['event_indexes'][$key][$idx] = true;
            }
        }
        if ($this->collectMessages && count($state['errors']) < self::MAX_ERROR_MESSAGES) {
            $state['errors'][] = $message;
        }
        if ($this->collectInstances && $meta !== null) {
            $state['instances'][] = ['rule' => $key, 'indexes' => array_values(array_map('intval', $eventIndexes)), 'meta' => $meta];
        }
    }
}
