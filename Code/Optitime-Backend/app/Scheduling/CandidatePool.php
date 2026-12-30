<?php

namespace App\Scheduling;

/**
 * Every place one lecture could go, held as its starts and the rooms each
 * start may use rather than as one object per place.
 *
 * A lecture of a faculty has thousands of places (some seventy starts in a
 * week, forty or more rooms that fit it). Kept as an object each, one
 * faculty's lectures took 600 MB — and the pre-check and the engine each
 * built their own copy — so a term's generation ran out of memory before it
 * placed anything, and the job sat at its first step until it was written
 * off. A place is now made when it is asked for, from the shared
 * `PlacementCache`, so the same place is always the same object.
 *
 * The places keep the order the engines always had: the starts in the order
 * given (reading order, unless an engine ranked them), and within a start
 * the rooms in the order given.
 *
 * @implements \IteratorAggregate<int, Placement>
 */
final class CandidatePool implements \Countable, \IteratorAggregate
{
    /** @var list<string> */
    private array $cellKeys;

    /** @var list<int> where each start's places begin in the flat order */
    private array $offsets = [];

    private int $count = 0;

    /** Rooms at every start when each start has the same number of them, else 0. */
    private int $uniform = 0;

    /**
     * @param  list<GridCell>  $cells  the starts, none of them without a room
     * @param  list<list<string>>  $roomIds  the rooms each start may use, by start
     */
    public function __construct(
        private readonly array $cells,
        private readonly array $roomIds,
        private readonly PlacementCache $places,
    ) {
        $this->cellKeys = array_map(PlacementCache::keyOf(...), $cells);
        $width = null;
        foreach ($roomIds as $rooms) {
            $this->offsets[] = $this->count;
            $this->count += count($rooms);
            $width = $width === null || $width === count($rooms) ? count($rooms) : -1;
        }
        $this->uniform = $width !== null && $width > 0 ? $width : 0;
    }

    public static function empty(): self
    {
        return new self([], [], new PlacementCache);
    }

    public function count(): int
    {
        return $this->count;
    }

    public function isEmpty(): bool
    {
        return $this->count === 0;
    }

    /** The place at a position in the flat order (0 to count - 1). */
    public function at(int $position): Placement
    {
        if ($position < 0 || $position >= $this->count) {
            throw new \OutOfRangeException("No place {$position} among {$this->count}.");
        }
        if ($this->uniform > 0) {
            $cell = intdiv($position, $this->uniform);
            $room = $position - $cell * $this->uniform;
        } else {
            // The last start that begins at or before the position.
            $low = 0;
            $high = count($this->offsets) - 1;
            while ($low < $high) {
                $mid = intdiv($low + $high + 1, 2);
                if ($this->offsets[$mid] <= $position) {
                    $low = $mid;
                } else {
                    $high = $mid - 1;
                }
            }
            $cell = $low;
            $room = $position - $this->offsets[$cell];
        }

        return $this->places->at($this->cellKeys[$cell], $this->cells[$cell], $this->roomIds[$cell][$room]);
    }

    /** @return \Generator<int, Placement> every place, in order, numbered from 0 */
    public function getIterator(): \Generator
    {
        $position = 0;
        foreach ($this->cells as $c => $cell) {
            $key = $this->cellKeys[$c];
            foreach ($this->roomIds[$c] as $roomId) {
                yield $position++ => $this->places->at($key, $cell, $roomId);
            }
        }
    }

    /** @return list<Placement> every place, in order */
    public function all(): array
    {
        return iterator_to_array($this->getIterator(), false);
    }

    /** @return list<GridCell> the starts, in order — each once */
    public function cells(): array
    {
        return $this->cells;
    }

    /** @return list<string> the rooms a start may use, in order */
    public function roomsAt(int $cell): array
    {
        return $this->roomIds[$cell] ?? [];
    }

    /** The place at a start (by its position in `cells()`) in a room. */
    public function place(int $cell, string $roomId): Placement
    {
        return $this->places->at($this->cellKeys[$cell], $this->cells[$cell], $roomId);
    }
}
