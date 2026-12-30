<?php

namespace App\Support\Scheduling;

use App\Models\Room;
use Carbon\CarbonInterface;

/**
 * One sitting of a lecture held elsewhere than its room, or not at all, on
 * one date, and what decided it: the coordinator's answer to a problem with
 * the room (`room_problem`), or an approved resource request for a room
 * (`resource_request`).
 */
final class SittingChange
{
    public function __construct(
        public readonly string $sessionId,
        public readonly string $date,
        /** moved | cancelled */
        public readonly string $decision,
        public readonly ?string $roomId,
        public readonly ?Room $room,
        /** room_problem | resource_request */
        public readonly string $source,
        public readonly string $sourceId,
        public readonly string $reference,
        /** When it was decided: the latest decision for a sitting stands. */
        public readonly ?CarbonInterface $at,
    ) {}

    public function key(): string
    {
        return $this->sessionId.'|'.$this->date;
    }
}
