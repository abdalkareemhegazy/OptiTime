<?php

namespace App\Scheduling;

/**
 * One object for each place in the week — a start in a room — however many
 * lectures could go there.
 *
 * The engines tell two places apart with `===`, and the genetic search keys
 * its cache on the objects' ids, so a place asked for twice must be the same
 * object both times. Holding them here keeps them alive for the whole run,
 * which is also what keeps those ids from being reused.
 */
final class PlacementCache
{
    /** @var array<string, array<string, Placement>> by start (day|start|end), then room */
    private array $places = [];

    public function get(GridCell $cell, string $roomId): Placement
    {
        return $this->places[self::keyOf($cell)][$roomId] ??= Placement::fromGridCell($cell, $roomId);
    }

    /** The same, for a start whose key the caller already holds. */
    public function at(string $cellKey, GridCell $cell, string $roomId): Placement
    {
        return $this->places[$cellKey][$roomId] ??= Placement::fromGridCell($cell, $roomId);
    }

    public static function keyOf(GridCell $cell): string
    {
        return $cell->day.'|'.$cell->startMin.'|'.$cell->endMin;
    }
}
