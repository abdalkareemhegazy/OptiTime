<?php

namespace App\Scheduling;

use App\Support\Scheduling\WeekPattern;

/**
 * Who holds what, and when: every room, teacher and section with the
 * stretches of each day they are taken, so the engines can ask what a
 * candidate place would clash with without checking the whole week.
 *
 * Lectures are as long as they need to be, so two of them clash when their
 * stretches overlap at all — 08:00–10:00 and 09:00–11:00 — and not only when
 * they start together. (The genetic search once keyed its bookkeeping by the
 * start alone, could not see such a pair, and so could never repair it.)
 * They clash only in a week both are held: an odd-week lecture leaves its
 * room free in the even weeks.
 *
 * It answers for the rules that bind two lectures together (a room, a teacher
 * or a section in two places at once; a room's turnaround; a teacher's day
 * past its limit) and for a teacher's closed times. The validator stays the
 * judge of the whole week.
 */
final class Occupancy
{
    /** @var array<string, array<int, array{0:int,1:int,2:string}>> key => [event index => [start, end, weeks]] */
    private array $busy = [];

    /** @var array<string, array<int, true>> teacher|day => event indexes */
    private array $daily = [];

    private readonly bool $checkRoom;

    private readonly bool $checkTeacher;

    private readonly bool $checkSection;

    private readonly bool $checkAvailability;

    private readonly int $turnaround;

    private readonly int $maxPerDay;

    /**
     * @param  array<int, PlacementEvent>  $events
     */
    public function __construct(
        private readonly ScheduleSettings $settings,
        private readonly array $events,
        private readonly SchedulingContext $ctx,
    ) {
        $this->checkRoom = $settings->isHardEnabled('no_room_overlap');
        $this->checkTeacher = $settings->isHardEnabled('no_instructor_overlap');
        $this->checkSection = $settings->isHardEnabled('no_section_overlap');
        $this->checkAvailability = $settings->isHardEnabled('instructor_availability');
        $this->turnaround = $settings->isHardEnabled('room_turnaround') ? max(0, $settings->roomTurnaroundMinutes()) : 0;
        $this->maxPerDay = $settings->isMaxDailyLecturesHardEnabled() ? max(1, $settings->maxDailyLectures()) : 0;
    }

    /**
     * Everything placed, but one.
     *
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, Placement>  $assignments
     */
    public static function of(
        ScheduleSettings $settings,
        array $events,
        SchedulingContext $ctx,
        array $assignments,
        int $skipIndex = -1,
    ): self {
        $occupancy = new self($settings, $events, $ctx);
        foreach ($assignments as $index => $placement) {
            if ((int) $index !== $skipIndex && isset($events[$index])) {
                $occupancy->add($events[$index], $placement);
            }
        }

        return $occupancy;
    }

    public function add(PlacementEvent $event, Placement $placement): void
    {
        $span = [$placement->startMin, $placement->endMin, $placement->weeks];
        $this->busy['r|'.$placement->roomId.'|'.$placement->day][$event->index] = $span;
        $this->busy['s|'.$event->courseSectionId.'|'.$placement->day][$event->index] = $span;
        foreach ($event->teacherIds() as $teacherId) {
            $this->busy['t|'.$teacherId.'|'.$placement->day][$event->index] = $span;
            $this->daily[$teacherId.'|'.$placement->day][$event->index] = true;
        }
    }

    public function remove(PlacementEvent $event, Placement $placement): void
    {
        unset(
            $this->busy['r|'.$placement->roomId.'|'.$placement->day][$event->index],
            $this->busy['s|'.$event->courseSectionId.'|'.$placement->day][$event->index],
        );
        foreach ($event->teacherIds() as $teacherId) {
            unset(
                $this->busy['t|'.$teacherId.'|'.$placement->day][$event->index],
                $this->daily[$teacherId.'|'.$placement->day][$event->index],
            );
        }
    }

    /** How many hard clashes the lecture would have there, with everything held. */
    public function clashes(PlacementEvent $event, Placement $placement): int
    {
        return $this->roomClashes($event, $placement) + $this->timeClashes($event, $placement);
    }

    /**
     * The clashes that come from the room alone: another lecture in it then,
     * or too close to it for the room's turnaround.
     */
    public function roomClashes(PlacementEvent $event, Placement $placement): int
    {
        if (! $this->checkRoom && $this->turnaround === 0) {
            return 0;
        }

        return $this->overlapping('r|'.$placement->roomId.'|'.$placement->day, $placement, $event->index, $this->turnaround);
    }

    /**
     * The clashes that come from the time alone, whatever the room: the
     * section or a teacher elsewhere then, a teacher's day past its limit, a
     * teacher's closed time. The same for every room at one start, so an
     * engine weighing a start's rooms asks once.
     */
    public function timeClashes(PlacementEvent $event, Placement $placement): int
    {
        $kinds = $this->timeKinds($event, $placement);

        return $kinds['section'] + $kinds['teacher'] + $kinds['daily'] + $kinds['closed'];
    }

    /**
     * The clashes by kind, for saying why a lecture could not be placed.
     *
     * @return array{room:int,teacher:int,section:int,daily:int,closed:int}
     */
    public function clashKinds(PlacementEvent $event, Placement $placement): array
    {
        return ['room' => $this->roomClashes($event, $placement)] + $this->timeKinds($event, $placement);
    }

    /** @return array{teacher:int,section:int,daily:int,closed:int} */
    private function timeKinds(PlacementEvent $event, Placement $placement): array
    {
        $kinds = ['teacher' => 0, 'section' => 0, 'daily' => 0, 'closed' => 0];

        if ($this->checkSection) {
            $kinds['section'] = $this->overlapping('s|'.$event->courseSectionId.'|'.$placement->day, $placement, $event->index);
        }
        foreach ($event->teacherIds() as $teacherId) {
            if ($this->checkTeacher) {
                $kinds['teacher'] += $this->overlapping('t|'.$teacherId.'|'.$placement->day, $placement, $event->index);
            }
            if ($this->maxPerDay > 0) {
                $already = $this->daily[$teacherId.'|'.$placement->day] ?? [];
                unset($already[$event->index]);
                if (count($already) + 1 > $this->maxPerDay) {
                    $kinds['daily']++;
                }
            }
            if ($this->checkAvailability) {
                foreach ($this->ctx->instructorUnavailableAvailabilityByInstructorId[$teacherId] ?? [] as $window) {
                    if ($placement->meets($window)) {
                        $kinds['closed']++;
                        break;
                    }
                }
            }
        }

        return $kinds;
    }

    /**
     * The lectures in the way of a placement: in its room (with the room's
     * turnaround), teaching with one of its teachers, or of its section.
     * A teacher's day past its limit or a closed time is not a lecture that
     * could be moved, so neither names one.
     *
     * @return list<int> event indexes
     */
    public function blockers(PlacementEvent $event, Placement $placement): array
    {
        $keys = [];
        if ($this->checkRoom || $this->turnaround > 0) {
            $keys['r|'.$placement->roomId.'|'.$placement->day] = $this->turnaround;
        }
        if ($this->checkSection) {
            $keys['s|'.$event->courseSectionId.'|'.$placement->day] = 0;
        }
        if ($this->checkTeacher) {
            foreach ($event->teacherIds() as $teacherId) {
                $keys['t|'.$teacherId.'|'.$placement->day] = 0;
            }
        }
        $found = [];
        foreach ($keys as $key => $gap) {
            foreach ($this->busy[$key] ?? [] as $index => [$start, $end, $weeks]) {
                if ($index !== $event->index
                    && $placement->startMin < $end + $gap && $start < $placement->endMin + $gap
                    && WeekPattern::overlaps($weeks, $placement->weeks)) {
                    $found[$index] = true;
                }
            }
        }

        return array_keys($found);
    }

    /** The lectures held in one key's day that the placement would run into. */
    private function overlapping(string $key, Placement $placement, int $self, int $gap = 0): int
    {
        $count = 0;
        foreach ($this->busy[$key] ?? [] as $index => [$start, $end, $weeks]) {
            if ($index === $self) {
                continue;
            }
            // A room's turnaround widens each lecture by the minutes it needs after it.
            if ($placement->startMin < $end + $gap && $start < $placement->endMin + $gap
                && WeekPattern::overlaps($weeks, $placement->weeks)) {
                $count++;
            }
        }

        return $count;
    }
}
