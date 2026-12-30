<?php

namespace App\Support\Resources;

use App\Models\Building;
use App\Models\Room;

/**
 * A room's code, and what its number says about it.
 *
 * A code is how a room is written on a timetable, a door and an exam card:
 * the building's code and the room's number ("ENG-101"). A room whose name
 * carries no number gets a letter for its kind and the next free count
 * ("ENG-L2" for a second lab), and a room in no building starts with "RM".
 * Codes are capitals, digits and dashes, at most twenty characters.
 */
final class RoomCodes
{
    public const MAX = 20;

    /** Capitals and digits, dashes inside; no dash first or last. */
    public const PATTERN = '/^[A-Z0-9](?:[A-Z0-9-]{0,18}[A-Z0-9])?$/';

    /** The letter a room without a number is counted under, by its kind. */
    private const LETTERS = ['class' => 'C', 'hall' => 'H', 'lab' => 'L', 'other' => 'X'];

    private const DIGITS = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    /** A code as it is kept: capitals, Western digits, one dash where spaces, dots or slashes were. */
    public static function normalize(string $code): string
    {
        $code = strtoupper(strtr(trim($code), self::DIGITS));
        $code = preg_replace('/[\s._\/\\\\]+/u', '-', $code) ?? $code;
        $code = preg_replace('/-+/', '-', $code) ?? $code;

        return trim($code, '-');
    }

    /** The room number a name carries: "Room 101", "قاعة ٢٠٤" → 101, 204. Three or four digits. */
    public static function numberIn(string ...$names): ?string
    {
        foreach ($names as $name) {
            if (preg_match('/(?<!\d)(\d{3,4})(?!\d)/', strtr($name, self::DIGITS), $match)) {
                return $match[1];
            }
        }

        return null;
    }

    /** The floor a room number gives, by the usual rule: 204 is on floor 2, 1105 on floor 11. */
    public static function floorFrom(string ...$names): ?int
    {
        $number = self::numberIn(...$names);

        return $number === null ? null : intdiv((int) $number, 100);
    }

    /** Seats at an exam: a whole exam hall, anywhere else every other seat. */
    public static function defaultExamCapacity(string $type, int $capacity): int
    {
        return max(0, $type === 'exam_hall' ? $capacity : intdiv($capacity, 2));
    }

    /**
     * A free code for a room.
     *
     * @param  array<string, true>  $taken  the codes already in use, in capitals
     */
    public static function suggest(?string $buildingCode, string $nameEn, string $nameAr, string $type, array $taken): string
    {
        $prefix = substr(self::normalize((string) $buildingCode), 0, 10) ?: 'RM';

        $number = self::numberIn($nameEn, $nameAr);
        if ($number !== null) {
            return self::free($prefix.'-'.$number, $taken);
        }

        $letter = self::LETTERS[Room::familyOf($type)];
        for ($n = 1; ; $n++) {
            $candidate = $prefix.'-'.$letter.$n;
            if (! isset($taken[$candidate])) {
                return $candidate;
            }
        }
    }

    /** A free code for a room about to be saved, against every code already used. */
    public static function suggestFor(Room $room): string
    {
        $building = $room->building_id ? Building::query()->whereKey($room->building_id)->value('code') : null;

        return self::suggest(
            $building,
            (string) $room->name_en,
            (string) $room->name_ar,
            (string) $room->type,
            self::taken($room->exists ? (string) $room->getKey() : null),
        );
    }

    /**
     * The codes in use, but for one room's own.
     *
     * @return array<string, true>
     */
    public static function taken(?string $exceptRoomId = null): array
    {
        return Room::query()
            ->whereNotNull('code')
            ->when($exceptRoomId, fn ($q) => $q->where('id', '!=', $exceptRoomId))
            ->pluck('code')
            ->mapWithKeys(fn ($code) => [strtoupper((string) $code) => true])
            ->all();
    }

    /** The code itself, or itself with "-2", "-3"… when it is taken. */
    private static function free(string $code, array $taken): string
    {
        $code = substr($code, 0, self::MAX);
        if (! isset($taken[$code])) {
            return $code;
        }
        for ($n = 2; ; $n++) {
            $suffix = '-'.$n;
            $candidate = substr($code, 0, self::MAX - strlen($suffix)).$suffix;
            if (! isset($taken[$candidate])) {
                return $candidate;
            }
        }
    }
}
