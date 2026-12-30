<?php

namespace App\Services\Resources;

use App\Models\Equipment;
use App\Models\EquipmentEvent;
use App\Models\EquipmentLoan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes down what happened to units of equipment: where each was and what it
 * was, and where and what it is now (EquipmentEvent). Called before the units
 * change, with what they will be; a unit that stays as it was leaves nothing.
 */
final class EquipmentTrail
{
    /**
     * @param  iterable<array{unit: Equipment, room_id: ?string, status: string}>  $changes  each unit as it is, and what it will be
     */
    public static function keep(iterable $changes, ?User $by, ?string $reason = null, ?string $note = null): void
    {
        $rows = [];
        foreach ($changes as ['unit' => $unit, 'room_id' => $room, 'status' => $status]) {
            if ($unit->room_id === $room && $unit->status === $status) {
                continue;
            }
            $rows[] = self::row($unit->id, EquipmentEvent::kindOf($unit->status, $status), $by, $reason, $note) + [
                'from_room_id' => $unit->room_id,
                'to_room_id' => $room,
                'from_status' => $unit->status,
                'to_status' => $status,
            ];
        }
        self::write($rows);
    }

    /**
     * Units just put on record, in the room (or store) they start in.
     *
     * @param  list<string>  $ids
     */
    public static function added(array $ids, ?string $roomId, string $status, ?User $by): void
    {
        self::write(array_map(fn (string $id) => self::row($id, 'added', $by, null, null) + [
            'from_room_id' => null,
            'to_room_id' => $roomId,
            'from_status' => null,
            'to_status' => $status,
        ], $ids));
    }

    /** Loans given another day to end, or none; one that already ends then leaves nothing. @param  iterable<EquipmentLoan>  $loans */
    public static function extended(iterable $loans, ?string $due, User $by): void
    {
        $rows = [];
        foreach ($loans as $loan) {
            $before = $loan->due_on?->toDateString();
            if ($before !== $due) {
                $rows[] = self::row($loan->equipment_id, 'extended', $by, null, null) + ['due_from' => $before, 'due_to' => $due];
            }
        }
        EquipmentEvent::query()->insert($rows);
    }

    /** @return array<string, mixed> */
    private static function row(string $unitId, string $kind, ?User $by, ?string $reason, ?string $note): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'equipment_id' => $unitId,
            'kind' => $kind,
            'reason' => $reason,
            'note' => $note === null ? null : mb_substr($note, 0, 500),
            'made_by' => $by?->id,
            'created_at' => now(),
        ];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private static function write(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $rooms = array_filter([...array_column($rows, 'from_room_id'), ...array_column($rows, 'to_room_id')]);
        $codes = $rooms === [] ? [] : DB::table('rooms')->whereIn('id', array_unique($rooms))->pluck('code', 'id')->all();
        foreach (array_chunk($rows, 500) as $chunk) {
            EquipmentEvent::query()->insert(array_map(fn (array $row) => $row + [
                'from_place' => $codes[$row['from_room_id']] ?? null,
                'to_place' => $codes[$row['to_room_id']] ?? null,
            ], $chunk));
        }
    }
}
