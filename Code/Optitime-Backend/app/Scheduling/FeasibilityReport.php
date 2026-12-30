<?php

namespace App\Scheduling;

/**
 * What a week asks for set against what it has, before any search runs, and
 * afterwards why a lecture could not be placed.
 *
 * A search that cannot finish says little about why; this does. A teacher
 * given more lecture time than the week has open hours for them, or more than
 * their contract; more lab or large-hall time asked for than such rooms have;
 * a lecture with nowhere at all to go. Each is a reason the coordinator can
 * act on (another teacher, another room, another length), and none stops the
 * search: it places what it can and lists the rest.
 *
 * Every issue is data — a code, a subject, what is needed and what there is —
 * never a sentence: the board says it in the reader's language.
 */
final class FeasibilityReport
{
    /**
     * @param  array<int, PlacementEvent>  $events
     * @param  list<RoomRef>  $rooms
     * @param  array<int, CandidatePool>  $pools  every place each lecture could go
     * @param  float  $timeLimit  seconds the exact check of the teaching times may take
     * @return list<array<string, mixed>>
     */
    public static function issues(
        ScheduleSettings $settings,
        array $events,
        array $rooms,
        SchedulingContext $ctx,
        TimeGrid $grid,
        array $pools,
        float $timeLimit = 3.0,
    ): array {
        $steps = $grid->steps();
        $weekMinutes = 0;
        foreach ($steps as $cell) {
            $weekMinutes += max(0, $cell->endMin - $cell->startMin);
        }
        if ($weekMinutes === 0 || $events === []) {
            return [];
        }

        $issues = [];

        // What a room has of the week, less what another faculty's timetable in force holds.
        $roomMinutes = static function (string $roomId) use ($steps, $ctx): int {
            $free = 0;
            foreach ($steps as $cell) {
                if (! $ctx->roomTakenElsewhere(Placement::fromGridCell($cell, $roomId))) {
                    $free += $cell->endMin - $cell->startMin;
                }
            }

            return $free;
        };

        // ---- Teachers: the time asked of each, against their open hours and their contract.
        $need = [];
        foreach ($events as $event) {
            foreach ($event->teacherIds() as $teacherId) {
                $need[$teacherId] = ($need[$teacherId] ?? 0)
                    + (int) round($event->duration($settings) * $event->shareOf($teacherId));
            }
        }
        // A teacher's closed hours are a wall only while availability is one:
        // not when it is switched off, nor when a run lets it bend. The week
        // itself is always one: nobody teaches two lectures at once.
        $availability = $settings->isHardEnabled('instructor_availability');
        foreach ($need as $teacherId => $minutes) {
            $open = 0;
            foreach ($steps as $cell) {
                $placement = Placement::fromGridCell($cell, '');
                $closed = false;
                foreach ($availability ? ($ctx->instructorUnavailableAvailabilityByInstructorId[$teacherId] ?? []) : [] as $window) {
                    if ($placement->meets($window)) {
                        $closed = true;
                        break;
                    }
                }
                if (! $closed) {
                    $open += $cell->endMin - $cell->startMin;
                }
            }
            if ($minutes > $open) {
                $issues[] = ['code' => 'teacher_time', 'teacher_id' => $teacherId, 'need' => $minutes, 'have' => $open];
            }
            $max = (int) (($ctx->instructorWeeklyLoadLimitsByInstructorId[$teacherId] ?? [])['max'] ?? 0);
            if ($max > 0 && $minutes > $max * 60) {
                $issues[] = ['code' => 'teacher_contract', 'teacher_id' => $teacherId, 'need' => $minutes, 'have' => $max * 60];
            }
        }

        // ---- Rooms: for labs and for every room, the time asked of rooms of
        // each size against the time such rooms have; only the tightest size
        // of each kind is reported.
        foreach ([true, false] as $lab) {
            $asking = array_values(array_filter($events, fn (PlacementEvent $e) => $e->requiresLab === $lab));
            if ($asking === []) {
                continue;
            }
            $sizes = array_values(array_unique(array_map(fn (PlacementEvent $e) => $e->enrollment, $asking)));
            rsort($sizes);
            $worst = null;
            foreach ($sizes as $seats) {
                $demand = 0;
                foreach ($asking as $event) {
                    if ($event->enrollment >= $seats) {
                        $demand += $event->duration($settings);
                    }
                }
                $fittingRooms = array_filter($rooms, fn (RoomRef $room) => $room->capacity >= $seats
                    && strtolower($room->status) === 'available'
                    && (! $lab || $room->isLab || ! $settings->isHardEnabled('lab_for_lab')));
                $fitting = count($fittingRooms);
                $supply = 0;
                foreach ($fittingRooms as $room) {
                    $supply += $roomMinutes($room->id);
                }
                if ($demand > $supply && ($worst === null || $demand / max(1, $supply) > $worst['need'] / max(1, $worst['have']))) {
                    $worst = ['code' => 'rooms_short', 'lab' => $lab, 'seats' => $seats, 'rooms' => $fitting, 'need' => $demand, 'have' => $supply];
                }
            }
            if ($worst !== null) {
                $issues[] = $worst;
            }
        }

        // ---- Lectures with nowhere at all to go.
        $nowhere = [];
        foreach ($events as $event) {
            if (! $event->isFixed() && self::emptyPool($pools, $event->index)) {
                $nowhere[] = $event->index;
            }
        }
        if ($nowhere !== []) {
            $issues[] = ['code' => 'nowhere', 'events' => $nowhere, 'need' => count($nowhere), 'have' => 0];
        }

        // ---- The teaching times alone, solved exactly: can every lecture have
        // a start where its whole team is free, no teacher or section in two
        // places and no teacher past the day's limit? Rooms are left out, so
        // a "no" here is a proof the data cannot make a whole week.
        if ($nowhere === [] && self::teachingTimesFit($settings, $events, $pools, $timeLimit) === false) {
            $narrow = [];
            foreach ($events as $event) {
                if (! $event->isFixed()) {
                    $narrow[$event->index] = count(self::startsOf($pools[$event->index] ?? null));
                }
            }
            asort($narrow);
            $issues[] = [
                'code' => 'no_complete_week',
                'events' => array_slice(array_keys($narrow), 0, 5),
                'starts' => array_slice(array_values($narrow), 0, 5),
                'need' => 1,
                'have' => 0,
            ];
        }

        // The worst shortfall first.
        usort($issues, static fn (array $a, array $b) => ($b['need'] / max(1, $b['have'])) <=> ($a['need'] / max(1, $a['have'])));

        return $issues;
    }

    /**
     * Whether every lecture can be given a time, rooms aside: true when a
     * week of times was found, false when none exists, null when the search
     * ran out of time before it could say.
     *
     * A depth-first search, the lecture with the fewest times left first,
     * each time checked against the lectures already timed that share a
     * teacher or the section (and the teacher's daily limit).
     *
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, CandidatePool>  $pools
     */
    public static function teachingTimesFit(ScheduleSettings $settings, array $events, array $pools, float $seconds = 3.0): ?bool
    {
        $starts = [];
        $teachers = [];
        foreach ($events as $event) {
            $teachers[$event->index] = $event->teacherIds();
            $starts[$event->index] = $event->isFixed() && $event->fixed !== null
                ? [[$event->fixed->day, $event->fixed->startMin, $event->fixed->endMin]]
                : self::startsOf($pools[$event->index] ?? null);
            if ($starts[$event->index] === []) {
                return false;
            }
        }

        // Two lectures are neighbours when they share the section or a
        // teacher. Found through those, not by setting every lecture against
        // every other: a term's three thousand lectures made four and a half
        // million pairs to look at before the search began.
        $neighbours = [];
        $indexes = array_keys($events);
        $groups = [];
        foreach ($indexes as $a) {
            $neighbours[$a] = [];
            $groups['s|'.$events[$a]->courseSectionId][] = $a;
            foreach ($teachers[$a] as $teacherId) {
                $groups['t|'.$teacherId][] = $a;
            }
        }
        $linked = [];
        foreach ($groups as $members) {
            $size = count($members);
            for ($x = 0; $x < $size; $x++) {
                for ($y = $x + 1; $y < $size; $y++) {
                    [$a, $b] = [$members[$x], $members[$y]];
                    if ($a === $b || isset($linked[$a][$b])) {
                        continue;
                    }
                    $linked[$a][$b] = $linked[$b][$a] = true;
                    $neighbours[$a][] = $b;
                    $neighbours[$b][] = $a;
                }
            }
        }

        $maxDaily = $settings->isMaxDailyLecturesHardEnabled() ? max(1, $settings->maxDailyLectures()) : 0;
        $deadline = microtime(true) + $seconds;
        $timed = [];
        $daily = [];

        $fits = static function (int $index, array $start) use (&$timed, &$daily, $neighbours, $teachers, $maxDaily): bool {
            foreach ($neighbours[$index] as $other) {
                if (isset($timed[$other])) {
                    [$day, $from, $to] = $timed[$other];
                    if ($day === $start[0] && $start[1] < $to && $from < $start[2]) {
                        return false;
                    }
                }
            }
            if ($maxDaily > 0) {
                foreach ($teachers[$index] as $teacherId) {
                    if (($daily[$teacherId.'|'.$start[0]] ?? 0) + 1 > $maxDaily) {
                        return false;
                    }
                }
            }

            return true;
        };

        $search = static function () use (&$search, &$timed, &$daily, $indexes, $starts, $teachers, $fits, $deadline): ?bool {
            if (microtime(true) > $deadline) {
                return null;
            }
            $pick = null;
            $options = [];
            foreach ($indexes as $index) {
                if (isset($timed[$index])) {
                    continue;
                }
                $live = array_values(array_filter($starts[$index], fn (array $start) => $fits($index, $start)));
                if ($pick === null || count($live) < count($options)) {
                    $pick = $index;
                    $options = $live;
                    if ($live === []) {
                        return false;
                    }
                }
            }
            if ($pick === null) {
                return true;
            }
            foreach ($options as $start) {
                $timed[$pick] = $start;
                foreach ($teachers[$pick] as $teacherId) {
                    $daily[$teacherId.'|'.$start[0]] = ($daily[$teacherId.'|'.$start[0]] ?? 0) + 1;
                }
                $found = $search();
                foreach ($teachers[$pick] as $teacherId) {
                    $daily[$teacherId.'|'.$start[0]]--;
                }
                unset($timed[$pick]);
                if ($found !== false) {
                    return $found;
                }
            }

            return false;
        };

        return $search();
    }

    /**
     * The distinct times among a lecture's places: its pool's starts, which
     * are each listed once and in the order the places are.
     *
     * @return list<array{0:string,1:int,2:int}>
     */
    private static function startsOf(?CandidatePool $pool): array
    {
        return array_map(
            static fn (GridCell $cell) => [$cell->day, $cell->startMin, $cell->endMin],
            $pool?->cells() ?? [],
        );
    }

    /** @param array<int, CandidatePool> $pools */
    private static function emptyPool(array $pools, int $index): bool
    {
        return ($pools[$index] ?? null)?->isEmpty() ?? true;
    }

    /**
     * Why a lecture was left off a week: what blocked it at every place it
     * could have gone, the commonest first.
     *
     * @param  array<int, PlacementEvent>  $events
     * @param  list<RoomRef>  $rooms
     * @param  array<int, Placement>  $assignments  the week as it was handed back
     * @return list<string> reason codes, at most three
     */
    public static function whyUnplaced(
        PlacementEvent $event,
        CandidatePool $pool,
        array $events,
        array $assignments,
        ScheduleSettings $settings,
        array $rooms,
        SchedulingContext $ctx,
        TimeGrid $grid,
    ): array {
        if ($pool->isEmpty()) {
            $roomFits = array_filter($rooms, fn (RoomRef $room) => CandidatePools::roomSuits($settings, $event, $room)) !== [];
            if (! $roomFits) {
                return [$event->requiresLab ? 'no_lab' : 'no_room_size'];
            }

            return [$grid->cellsFor($event->duration($settings)) === [] ? 'too_long' : 'rooms_elsewhere'];
        }

        $reasons = [];
        $max = 0;
        foreach ($event->teacherIds() as $teacherId) {
            $max = max($max, (int) (($ctx->instructorWeeklyLoadLimitsByInstructorId[$teacherId] ?? [])['max'] ?? 0));
        }
        if ($max > 0) {
            foreach ($event->teacherIds() as $teacherId) {
                $minutes = 0;
                foreach ($assignments as $index => $placement) {
                    if (in_array($teacherId, $events[$index]->teacherIds(), true)) {
                        $minutes += $placement->endMin - $placement->startMin;
                    }
                }
                if ($minutes + $event->duration($settings) > $max * 60) {
                    $reasons['weekly_load'] = PHP_INT_MAX;
                }
            }
        }

        // Each kind of clash counts every place it blocks, so the one that
        // blocks them all comes first: a room taken at every place the lecture
        // could go is the reason, even where its teacher is busy at some.
        $occupancy = Occupancy::of($settings, $events, $ctx, $assignments, $event->index);
        $names = ['room' => 'rooms_busy', 'teacher' => 'teacher_busy', 'section' => 'section_busy', 'daily' => 'daily_limit', 'closed' => 'teacher_closed'];
        foreach ($pool as $candidate) {
            $kinds = $occupancy->clashKinds($event, $candidate);
            $blocked = false;
            foreach ($names as $kind => $name) {
                if ($kinds[$kind] > 0) {
                    $reasons[$name] = ($reasons[$name] ?? 0) + 1;
                    $blocked = true;
                }
            }
            if (! $blocked) {
                $reasons['rules'] = ($reasons['rules'] ?? 0) + 1;
            }
        }
        arsort($reasons);

        return array_slice(array_keys($reasons), 0, 3);
    }
}
