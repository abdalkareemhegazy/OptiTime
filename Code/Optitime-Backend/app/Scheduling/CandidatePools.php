<?php

namespace App\Scheduling;

/**
 * Every place a lecture could go: each start its length fits (on the grid's
 * step, inside the day, clear of the breaks) in each room that may take it —
 * allowed for its course, in service, big enough, a lab for a lab, and not
 * held by another faculty's timetable in force.
 *
 * Places inside every teacher's open hours come first; when a teacher closed
 * all of them, the rest are kept, so the lecture can still be placed and the
 * validator says what it costs.
 *
 * Each lecture's places are a `CandidatePool`: its starts and the rooms each
 * may use. Lectures of the same course and size share their list of rooms,
 * and lectures of the same length and teachers their list of starts, so a
 * term's pools take a few megabytes where one object per place took
 * gigabytes.
 */
final class CandidatePools
{
    private readonly PlacementCache $places;

    /** Whether a lecture's open places come first (the teachers' availability is a hard rule). */
    private readonly bool $checkAvailability;

    /** @var array<string, list<string>> the rooms that suit a lecture, by course, size and kind */
    private array $suitable = [];

    /** @var array<string, array{0: list<GridCell>, 1: list<list<string>>}> each start's free rooms, by length and room list */
    private array $byStart = [];

    /**
     * @param  list<RoomRef>  $rooms
     */
    private function __construct(
        private readonly ScheduleSettings $settings,
        private readonly array $rooms,
        private readonly TimeGrid $grid,
        private readonly SchedulingContext $ctx,
    ) {
        $this->places = new PlacementCache;
        $this->checkAvailability = $settings->isHardEnabled('instructor_availability');
    }

    /**
     * @param  array<int, PlacementEvent>  $events
     * @param  list<RoomRef>  $rooms
     * @param  callable|null  $progress  fn(float $fraction): void, now and then while it works
     * @return array<int, CandidatePool> by event index
     */
    public static function build(
        ScheduleSettings $settings,
        array $events,
        array $rooms,
        TimeGrid $grid,
        SchedulingContext $ctx,
        ?callable $progress = null,
    ): array {
        $builder = new self($settings, $rooms, $grid, $ctx);
        $pools = [];
        $total = max(1, count($events));
        $done = 0;
        foreach ($events as $event) {
            $pools[$event->index] = $builder->poolFor($event);
            if ($progress !== null && ++$done % 100 === 0) {
                $progress($done / $total);
            }
        }

        return $pools;
    }

    /**
     * @param  list<RoomRef>  $rooms
     */
    public static function forEvent(
        ScheduleSettings $settings,
        PlacementEvent $event,
        array $rooms,
        TimeGrid $grid,
        SchedulingContext $ctx,
    ): CandidatePool {
        return (new self($settings, $rooms, $grid, $ctx))->poolFor($event);
    }

    private function poolFor(PlacementEvent $event): CandidatePool
    {
        [$cells, $roomIds] = $this->startsFor($event);
        if ($this->checkAvailability && $cells !== []) {
            $openCells = [];
            $openRooms = [];
            foreach ($cells as $c => $cell) {
                if (self::teachersFreeAt($event, $cell, $this->ctx)) {
                    $openCells[] = $cell;
                    $openRooms[] = $roomIds[$c];
                }
            }
            if ($openCells !== []) {
                return new CandidatePool($openCells, $openRooms, $this->places);
            }
        }

        return new CandidatePool($cells, $roomIds, $this->places);
    }

    /**
     * The starts a lecture's length fits, each with the suitable rooms free
     * at it; a start with none is left out.
     *
     * @return array{0: list<GridCell>, 1: list<list<string>>}
     */
    private function startsFor(PlacementEvent $event): array
    {
        $roomsKey = $event->courseId.'|'.$event->enrollment.'|'.($event->requiresLab ? 'lab' : 'room');
        $roomIds = $this->suitable[$roomsKey] ??= array_values(array_map(
            static fn (RoomRef $room) => $room->id,
            array_filter($this->rooms, fn (RoomRef $room) => self::roomSuits($this->settings, $event, $room)),
        ));
        $duration = $event->duration($this->settings);
        $key = $duration.'|'.$roomsKey;
        if (isset($this->byStart[$key])) {
            return $this->byStart[$key];
        }

        $cells = [];
        $rooms = [];
        if ($roomIds !== []) {
            $busy = $this->ctx->roomBusyWindowsByRoomId !== [];
            foreach ($this->grid->cellsFor($duration) as $cell) {
                $free = $roomIds;
                if ($busy) {
                    $free = array_values(array_filter(
                        $roomIds,
                        fn (string $roomId) => ! $this->ctx->roomTakenElsewhere($this->places->get($cell, $roomId)),
                    ));
                    if ($free === []) {
                        continue;
                    }
                }
                $cells[] = $cell;
                $rooms[] = $free;
            }
        }

        return $this->byStart[$key] = [$cells, $rooms];
    }

    /** Whether a room may take the lecture at all, whenever it is. */
    public static function roomSuits(ScheduleSettings $settings, PlacementEvent $event, RoomRef $room): bool
    {
        // A room belonging to one college is not another's: a week built for
        // every college at once put Informatics lectures in the Business
        // building, on the other branch. A room belonging to none is shared.
        if ($room->facultyId !== null && $event->facultyId !== null && $room->facultyId !== $event->facultyId) {
            return false;
        }
        if (! $settings->isRoomAllowedForCourse($event->courseId, $room->id)) {
            return false;
        }
        if ($settings->isHardEnabled('room_status_available') && strtolower($room->status) !== 'available') {
            return false;
        }
        if ($settings->isHardEnabled('room_capacity') && $event->enrollment > $room->capacity) {
            return false;
        }
        // Seats let run short for a run (Phase 6, step 7): never by more than a quarter.
        if ($settings->relaxedRule() === 'room_capacity'
            && $event->enrollment * (1 - Relaxation::CAPACITY_SHORTFALL) > $room->capacity) {
            return false;
        }
        if ($settings->isCapacityThresholdHard() && $room->capacity > 0
            && $event->enrollment / $room->capacity > $settings->capacityThreshold()) {
            return false;
        }

        return ! ($settings->isHardEnabled('lab_for_lab') && $event->requiresLab && ! $room->isLab);
    }

    /** Whether every teacher on the meeting is free there (only a closed time is out of bounds). */
    public static function teachersFree(PlacementEvent $event, Placement $placement, SchedulingContext $ctx): bool
    {
        foreach ($event->teacherIds() as $teacherId) {
            foreach ($ctx->instructorUnavailableAvailabilityByInstructorId[$teacherId] ?? [] as $window) {
                if ($placement->meets($window)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** The same, for a start: whether it falls in a teacher's closed time does not depend on the room. */
    public static function teachersFreeAt(PlacementEvent $event, GridCell $cell, SchedulingContext $ctx): bool
    {
        return self::teachersFree($event, Placement::fromGridCell($cell, ''), $ctx);
    }
}
