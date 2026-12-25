<?php

namespace App\Support\Resources;

use App\Models\Room;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The largest room a lecture can be given, and the largest lab.
 *
 * Read as the generator chooses rooms (`CandidatePools::roomSuits`): a
 * college's lectures go to its own rooms and to those belonging to no college,
 * never to another college's, and only to rooms in service, in an open
 * building, kept on the weekly timetable. A section with more seats than that
 * fits nowhere, however large the university's halls are.
 *
 * @phpstan-type Limits array{rooms: int, labs: int, largest_room: int, largest_lab: int}
 */
final class RoomLimits
{
    /** @var array<string, Limits> by college; '' for the rooms belonging to none */
    private array $own = [];

    public function __construct()
    {
        $rows = DB::table('rooms as room')
            ->leftJoin('buildings as building', 'building.id', '=', 'room.building_id')
            ->leftJoin('campuses as campus', 'campus.id', '=', 'building.campus_id')
            ->where('room.status', 'available')
            ->where('room.is_schedulable', true)
            ->where(fn (Builder $place) => $place->whereNull('room.building_id')
                ->orWhere(fn (Builder $open) => $open->where('building.is_active', true)->where('campus.is_active', true)))
            ->groupBy('room.faculty_id', 'room.type')
            ->selectRaw('room.faculty_id, room.type, count(*) as rooms, max(room.capacity) as largest')
            ->get();

        foreach ($rows as $row) {
            $lab = Room::familyOf($row->type) === 'lab';
            $this->own[(string) $row->faculty_id] = self::both($this->own[(string) $row->faculty_id] ?? self::none(), [
                'rooms' => (int) $row->rooms,
                'labs' => $lab ? (int) $row->rooms : 0,
                'largest_room' => (int) $row->largest,
                'largest_lab' => $lab ? (int) $row->largest : 0,
            ]);
        }
    }

    /**
     * What a college's lectures can be given: its own rooms and the shared ones.
     *
     * @return Limits
     */
    public function of(string $facultyId): array
    {
        return self::both($this->own[$facultyId] ?? self::none(), $this->own[''] ?? self::none());
    }

    /** @return Limits */
    private static function none(): array
    {
        return ['rooms' => 0, 'labs' => 0, 'largest_room' => 0, 'largest_lab' => 0];
    }

    /**
     * @param  Limits  $one
     * @param  Limits  $other
     * @return Limits
     */
    private static function both(array $one, array $other): array
    {
        return [
            'rooms' => $one['rooms'] + $other['rooms'],
            'labs' => $one['labs'] + $other['labs'],
            'largest_room' => max($one['largest_room'], $other['largest_room']),
            'largest_lab' => max($one['largest_lab'], $other['largest_lab']),
        ];
    }
}
