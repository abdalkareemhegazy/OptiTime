<?php

namespace App\Scheduling;

use App\Support\Scheduling\WeekPattern;

/**
 * One hard rule let bend for a single run, as a heavy wish (Phase 6, step 7).
 *
 * A run that leaves lectures unplaced most often stops at one rule: a teacher
 * with too few open hours, a section bigger than every free room, a lab
 * lecture with every lab taken. Run again with that rule relaxed, the engines
 * may break it, but each break costs more than a whole week of wishes could
 * win by a single move, so they break it only where nothing else will do,
 * and as little as they can. The week that comes back says where the rule
 * bent and by how much (`bends()`); those lectures are not saved with it, but
 * offered to be placed once whatever forced them is settled.
 *
 * Every other hard rule holds as before. Nothing here lets a teacher, a room
 * or a section be in two places at once: those rules cannot bend.
 *
 * What the scorers add for it is exactly what `SoftLedger` keeps, term by
 * term: a lecture's own cost, a teacher's day (counted by the teacher who
 * carries the lecture, as the soft rules count it), a room's day.
 */
final class Relaxation
{
    /** What one bend costs: more than any single move could win in wishes. */
    public const WEIGHT = 50_000.0;

    /**
     * A section goes into a room at most this share of its seats short. Past
     * that a room is no answer, and the places to weigh would grow with every
     * room on the campus.
     */
    public const CAPACITY_SHORTFALL = 0.25;

    private const PER_LECTURE = ['instructor_availability', 'room_capacity', 'lab_for_lab', 'capacity_threshold'];

    private readonly int $maxPerDay;

    private readonly float $threshold;

    private readonly int $turnaround;

    /**
     * @param  array<string, RoomRef>  $roomById
     * @param  array<string, list<array{day: string, startMin: int, endMin: int, weeks?: string}>>  $closed  each teacher's closed times
     */
    private function __construct(
        public readonly string $rule,
        ScheduleSettings $plain,
        private readonly array $roomById,
        private readonly array $closed,
    ) {
        $this->maxPerDay = max(1, $plain->maxDailyLectures());
        $this->threshold = $plain->capacityThreshold();
        $this->turnaround = max(0, $plain->roomTurnaroundMinutes());
    }

    /**
     * The rule to let bend, when it may and is a wall in the run's own
     * settings; otherwise none.
     *
     * @param  ScheduleSettings  $plain  the settings before anything was let bend
     * @param  array<string, RoomRef>  $roomById
     */
    public static function of(?string $rule, ScheduleSettings $plain, array $roomById, SchedulingContext $ctx): ?self
    {
        if ($rule === null || ! $plain->isWall($rule)) {
            return null;
        }

        return new self($rule, $plain, $roomById, $ctx->instructorUnavailableAvailabilityByInstructorId);
    }

    /** Whether the rule is about one lecture alone (its time, its room). */
    public function perLecture(): bool
    {
        return in_array($this->rule, self::PER_LECTURE, true);
    }

    /** Whether the rule is about a teacher's day: how many lectures it holds. */
    public function perTeacherDay(): bool
    {
        return $this->rule === 'max_daily_lectures';
    }

    /** Whether the rule is about a room's day: the time between two lectures in it. */
    public function perRoomDay(): bool
    {
        return $this->rule === 'room_turnaround';
    }

    /* ---- What the scorers add -------------------------------------------------------- */

    /** What a lecture there costs on its own: nothing unless it breaks the rule. */
    public function lectureCost(PlacementEvent $event, Placement $placement): float
    {
        if (! $this->perLecture() || ! $this->breaks($event, $placement)) {
            return 0.0;
        }
        $cost = self::WEIGHT;
        $room = $this->roomById[$placement->roomId] ?? null;
        if ($room !== null && $this->rule === 'room_capacity') {
            // A seat short costs a little more, so the nearest room is taken.
            $cost += self::WEIGHT / 100 * max(0, $event->enrollment - $room->capacity);
        } elseif ($room !== null && $this->rule === 'capacity_threshold' && $room->capacity > 0) {
            $cost += self::WEIGHT / 10 * max(0.0, $event->enrollment / $room->capacity - $this->threshold);
        }

        return $cost;
    }

    /** What a teacher's day of this many lectures costs. */
    public function dayCost(int $count): float
    {
        return $this->perTeacherDay() && $count > $this->maxPerDay
            ? self::WEIGHT * ($count - $this->maxPerDay)
            : 0.0;
    }

    /**
     * What one room's day costs: each lecture that starts sooner after the one
     * before it, in the weeks both are held, than the room needs.
     *
     * @param  array<int, Placement>  $members  index => where it is
     */
    public function roomDayCost(array $members): float
    {
        if (! $this->perRoomDay() || count($members) < 2) {
            return 0.0;
        }

        return self::WEIGHT * count($this->tooClose($members));
    }

    /**
     * The week's whole cost for the rule, as the ledger keeps it.
     *
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     */
    public function total(array $assignments, array $events): float
    {
        $total = 0.0;
        if ($this->perLecture()) {
            foreach ($assignments as $index => $placement) {
                $event = $events[$index] ?? null;
                if ($event !== null) {
                    $total += $this->lectureCost($event, $placement);
                }
            }
        } elseif ($this->perTeacherDay()) {
            $counts = [];
            foreach ($assignments as $index => $placement) {
                $event = $events[$index] ?? null;
                if ($event !== null) {
                    $key = $event->instructorId.'|'.$placement->day;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }
            foreach ($counts as $count) {
                $total += $this->dayCost($count);
            }
        } elseif ($this->perRoomDay()) {
            $byRoomDay = [];
            foreach ($assignments as $index => $placement) {
                $byRoomDay[$placement->roomId.'|'.$placement->day][(int) $index] = $placement;
            }
            foreach ($byRoomDay as $members) {
                $total += $this->roomDayCost($members);
            }
        }

        return $total;
    }

    /**
     * Whether moving a lecture from one place to another would make it bend a
     * rule about one lecture where it did not: such a move is never worth its
     * price, so the engines do not spend their tries weighing it.
     */
    public function adds(PlacementEvent $event, Placement $from, Placement $to): bool
    {
        return $this->perLecture() && $this->breaks($event, $to) && ! $this->breaks($event, $from);
    }

    /* ---- Where it bent ------------------------------------------------------------------- */

    /** Whether a lecture there breaks a rule about one lecture, as the validator holds it. */
    public function breaks(PlacementEvent $event, Placement $placement): bool
    {
        $room = $this->roomById[$placement->roomId] ?? null;

        return match ($this->rule) {
            'instructor_availability' => $this->closedTeachers($event, $placement) !== [],
            'room_capacity' => $room !== null && $event->enrollment > $room->capacity,
            'capacity_threshold' => $room !== null && $room->capacity > 0 && $event->enrollment / $room->capacity > $this->threshold,
            'lab_for_lab' => $room !== null && $event->requiresLab && ! $room->isLab,
            default => false,
        };
    }

    /**
     * The lectures to take off the week for it to keep the rule again, the
     * fewest the rule allows and a movable one before a locked one, each with
     * what it bent. Held as the validator holds the rule: a teacher's day by
     * every teacher on its lectures, in the busier of its odd and even weeks.
     *
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @return array<int, array<string, mixed>> index => what it bent
     */
    public function bends(array $assignments, array $events): array
    {
        $out = [];
        if ($this->perLecture()) {
            foreach ($assignments as $index => $placement) {
                $event = $events[$index] ?? null;
                if ($event !== null && $this->breaks($event, $placement)) {
                    $out[(int) $index] = $this->detail($event, $placement);
                }
            }

            return $out;
        }

        $week = $assignments;
        // Each round takes one lecture off every day still over the rule.
        for ($round = 0; $round < 5000; $round++) {
            $over = $this->perTeacherDay() ? $this->overfullDays($week, $events) : $this->closeInRooms($week);
            if ($over === []) {
                break;
            }
            foreach ($over as [$candidates, $detail]) {
                $index = $this->firstToGo($candidates, $week, $events);
                if ($index === null) {
                    continue;
                }
                $out[$index] = $detail;
                unset($week[$index]);
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * What a lecture bent, for the board to say.
     *
     * @return array<string, mixed>
     */
    private function detail(PlacementEvent $event, Placement $placement): array
    {
        $room = $this->roomById[$placement->roomId] ?? null;

        return match ($this->rule) {
            'instructor_availability' => ['teachers' => $this->closedTeachers($event, $placement)],
            'room_capacity' => ['enrollment' => $event->enrollment, 'capacity' => $room?->capacity],
            'capacity_threshold' => ['enrollment' => $event->enrollment, 'capacity' => $room?->capacity, 'threshold' => $this->threshold],
            'lab_for_lab' => ['room_is_lab' => false],
            default => [],
        };
    }

    /** @return list<string> the lecture's teachers whose closed time it meets */
    private function closedTeachers(PlacementEvent $event, Placement $placement): array
    {
        $out = [];
        foreach ($event->teacherIds() as $teacherId) {
            foreach ($this->closed[$teacherId] ?? [] as $window) {
                if ($placement->meets($window)) {
                    $out[] = $teacherId;
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Each teacher's day past the limit, with the lectures of its busier
     * weeks and what it holds.
     *
     * @param  array<int, Placement>  $week
     * @param  array<int, PlacementEvent>  $events
     * @return list<array{0: list<int>, 1: array<string, mixed>}>
     */
    private function overfullDays(array $week, array $events): array
    {
        $parities = WeekPattern::paritiesOf(array_map(fn (Placement $placement) => $placement->weeks, $week));
        $groups = [];
        foreach ($week as $index => $placement) {
            $event = $events[$index] ?? null;
            if ($event === null) {
                continue;
            }
            foreach ($event->teacherIds() as $teacherId) {
                foreach ($parities as $parity) {
                    if (WeekPattern::inParity($placement->weeks, $parity)) {
                        $groups[$teacherId.'|'.$placement->day][$parity][] = (int) $index;
                    }
                }
            }
        }
        $over = [];
        foreach ($groups as $key => $byParity) {
            $busiest = [];
            foreach ($byParity as $indexes) {
                if (count($indexes) > count($busiest)) {
                    $busiest = $indexes;
                }
            }
            if (count($busiest) > $this->maxPerDay) {
                [$teacherId, $day] = explode('|', $key, 2);
                $over[] = [$busiest, ['teacher' => $teacherId, 'day' => $day, 'count' => count($busiest), 'max' => $this->maxPerDay]];
            }
        }

        return $over;
    }

    /**
     * Each room's day with two lectures too close: the later of its first
     * such pair, and the gap.
     *
     * @param  array<int, Placement>  $week
     * @return list<array{0: list<int>, 1: array<string, mixed>}>
     */
    private function closeInRooms(array $week): array
    {
        $byRoomDay = [];
        foreach ($week as $index => $placement) {
            $byRoomDay[$placement->roomId.'|'.$placement->day][(int) $index] = $placement;
        }
        $over = [];
        foreach ($byRoomDay as $members) {
            $pairs = count($members) < 2 ? [] : $this->tooClose($members);
            if ($pairs !== []) {
                [$before, $after, $gap] = $pairs[0];
                $over[] = [[$after, $before], ['gap' => $gap, 'needed' => $this->turnaround]];
            }
        }

        return $over;
    }

    /**
     * Pairs of lectures in one room's day, each with the one held before it
     * in a week both are held, that start sooner after it than the room needs.
     *
     * @param  array<int, Placement>  $members
     * @return list<array{0: int, 1: int, 2: int}> before, after, minutes between
     */
    private function tooClose(array $members): array
    {
        $order = array_map('intval', array_keys($members));
        usort($order, static fn (int $a, int $b): int => [$members[$a]->startMin, $a] <=> [$members[$b]->startMin, $b]);
        $pairs = [];
        $count = count($order);
        for ($k = 1; $k < $count; $k++) {
            $after = $members[$order[$k]];
            for ($m = $k - 1; $m >= 0; $m--) {
                $before = $members[$order[$m]];
                if (! WeekPattern::overlaps($before->weeks, $after->weeks)) {
                    continue;
                }
                $gap = $after->startMin - $before->endMin;
                if ($gap >= 0 && $gap < $this->turnaround) {
                    $pairs[] = [$order[$m], $order[$k], $gap];
                }

                break;
            }
        }

        return $pairs;
    }

    /**
     * The lecture to take off among some: one the run was free to move before
     * one kept where it was, then the latest in the day.
     *
     * @param  list<int>  $candidates
     * @param  array<int, Placement>  $week
     * @param  array<int, PlacementEvent>  $events
     */
    private function firstToGo(array $candidates, array $week, array $events): ?int
    {
        $live = array_values(array_filter($candidates, fn (int $index) => isset($week[$index])));
        if ($live === []) {
            return null;
        }
        $fixed = static fn (int $index): int => (int) (($events[$index] ?? null)?->isFixed() ?? false);
        usort($live, static fn (int $a, int $b): int => [$fixed($a), -$week[$a]->startMin, -$a]
            <=> [$fixed($b), -$week[$b]->startMin, -$b]);

        return $live[0];
    }
}
