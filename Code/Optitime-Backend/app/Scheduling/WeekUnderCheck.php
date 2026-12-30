<?php

namespace App\Scheduling;

/**
 * A week of lectures read for checking (Phase 6, step 8): the settings, the
 * time grid, every room, the lectures as the engines see them and where each
 * sits, and the context they are judged in (the teachers' hours, the other
 * colleges' timetables, the sections that share students, the scoped rules).
 *
 * The board's check of every move, a version's conflicts and quality, and the
 * suggestions for mending a conflict all read the same one, so they cannot
 * disagree about what the week is.
 */
final class WeekUnderCheck
{
    /** @var array<string, int>|null */
    private ?array $indexByRow = null;

    /**
     * @param  list<GridCell>  $gridCells
     * @param  list<RoomRef>  $rooms
     * @param  array<string, RoomRef>  $roomById
     * @param  array<int, PlacementEvent>  $events
     * @param  array<int, Placement>  $assignments  where each lecture sits, by its event index
     */
    public function __construct(
        public readonly ScheduleSettings $settings,
        public readonly TimeGrid $grid,
        public readonly array $gridCells,
        public readonly array $rooms,
        public readonly array $roomById,
        public readonly array $events,
        public readonly array $assignments,
        public readonly SchedulingContext $ctx,
    ) {}

    /** The event index of a lecture, by the id its row came with; null when no row has it. */
    public function indexOf(string $rowId): ?int
    {
        if ($this->indexByRow === null) {
            $this->indexByRow = [];
            foreach ($this->events as $event) {
                if ($event->rowId !== null && $event->rowId !== '') {
                    $this->indexByRow[$event->rowId] = $event->index;
                }
            }
        }

        return $this->indexByRow[$rowId] ?? null;
    }

    /** The id a lecture's row came with, by its event index. */
    public function rowIdOf(int $index): ?string
    {
        return $this->events[$index]->rowId ?? null;
    }

    /** The same week with some lectures elsewhere. */
    public function with(array $moves): self
    {
        $assignments = $this->assignments;
        foreach ($moves as $index => $placement) {
            $assignments[$index] = $placement;
        }

        return new self($this->settings, $this->grid, $this->gridCells, $this->rooms, $this->roomById, $this->events, $assignments, $this->ctx);
    }
}
