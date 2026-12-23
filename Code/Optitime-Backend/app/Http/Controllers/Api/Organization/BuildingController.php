<?php

namespace App\Http\Controllers\Api\Organization;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\Room;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The buildings on each campus (API reference §5: `/buildings`).
 *
 * A building is where rooms are. Its rooms can be given from this side too,
 * the way equipment is installed from either the room or the equipment: the
 * list sent replaces the building's rooms, and a room taken out of the list
 * is left in no building rather than deleted. Doing that changes rooms, so it
 * also needs the permission to edit rooms.
 *
 * Switching a building off takes its rooms out of the timetable (see
 * `Room::effectiveStatus`) without touching the rooms' own status, so turning
 * it back on restores every room as it was.
 */
class BuildingController extends Controller
{
    /** No campus building has more floors than this; past it the number is a slip. */
    public const MAX_FLOORS = 200;

    public function index(Request $request): JsonResponse
    {
        $rows = $this->loaded(Building::query())
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->string('campus_id')->toString()))
            ->orderBy('code')
            ->get()
            ->map(fn (Building $building) => $this->present($building));

        return response()->json($rows->values()->all());
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->present($this->loaded(Building::query())->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        [$data, $roomIds] = $this->validated($request, null);

        $building = DB::transaction(function () use ($data, $roomIds) {
            $building = Building::query()->create($data);
            if ($roomIds !== null) {
                $this->placeRooms($building, $roomIds);
            }

            return $building;
        });

        AuditLogger::log($request->user(), 'buildings.create', Building::class, $building->id,
            $data + ($roomIds !== null ? ['room_ids' => $roomIds] : []), $request);

        return response()->json($this->present($this->loaded(Building::query())->findOrFail($building->id)), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $building = Building::query()->findOrFail($id);
        [$data, $roomIds] = $this->validated($request, $building);

        DB::transaction(function () use ($building, $data, $roomIds) {
            if ($data !== []) {
                $building->update($data);
            }
            if ($roomIds !== null) {
                $this->placeRooms($building, $roomIds);
            }
        });

        AuditLogger::log($request->user(), 'buildings.update', Building::class, $building->id,
            $data + ($roomIds !== null ? ['room_ids' => $roomIds] : []), $request);

        return response()->json($this->present($this->loaded(Building::query())->findOrFail($building->id)));
    }

    /**
     * A building with rooms in it stays: the rooms carry lectures, and they
     * have to be moved to another building (or to none) first. Faculties
     * housed here simply stop having a home building.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $building = Building::query()->withCount(['rooms', 'faculties'])->findOrFail($id);
        if ($building->rooms_count > 0) {
            throw BusinessRuleException::of('ORG_HAS_DEPENDENTS', 422, details: [
                'rooms_count' => (int) $building->rooms_count,
                'faculties_count' => (int) $building->faculties_count,
            ]);
        }

        // Said here rather than left to the foreign key, which not every
        // database adds to a table that already existed.
        $freed = $building->faculties()->pluck('id')->all();
        DB::transaction(function () use ($building) {
            $building->faculties()->update(['building_id' => null]);
            $building->delete();
        });
        AuditLogger::log($request->user(), 'buildings.delete', Building::class, $id, [
            'code' => $building->code,
            'name_ar' => $building->name_ar,
            'name_en' => $building->name_en,
            'faculties_without_home' => $freed,
        ], $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>|null} the fields, and
     *                                                              the rooms to place when they were sent
     */
    private function validated(Request $request, ?Building $building): array
    {
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $sometimes = $building ? ['sometimes'] : [];

        $data = $request->validate([
            'campus_id' => [...$sometimes, 'required', 'uuid', 'exists:campuses,id'],
            'code' => [...$sometimes, 'required', 'string', 'min:1', 'max:10', 'regex:'.CampusController::CODE_PATTERN,
                Rule::unique('buildings', 'code')->ignore($building?->id)],
            'name_ar' => [...$sometimes, 'required', 'string', 'max:150'],
            'name_en' => [...$sometimes, 'required', 'string', 'max:150'],
            'floors_count' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_FLOORS],
            // A point on the map needs both halves.
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'is_active' => ['sometimes', 'boolean'],
            'room_ids' => ['sometimes', 'array'],
            'room_ids.*' => ['uuid', 'distinct', 'exists:rooms,id'],
        ]);

        $roomIds = null;
        if (array_key_exists('room_ids', $data)) {
            if (! $request->user()?->canPermission('rooms.update')) {
                throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: ['permission' => 'rooms.update']);
            }
            $roomIds = array_values(array_map('strval', (array) $data['room_ids']));
        }
        unset($data['room_ids']);

        return [$data, $roomIds];
    }

    /**
     * The rooms in the list are in this building now, wherever they were;
     * the ones it had that are not in the list are in no building.
     *
     * @param  list<string>  $roomIds
     */
    private function placeRooms(Building $building, array $roomIds): void
    {
        Room::query()
            ->where('building_id', $building->id)
            ->whereNotIn('id', $roomIds)
            ->update(['building_id' => null]);

        if ($roomIds !== []) {
            Room::query()->whereIn('id', $roomIds)->update(['building_id' => $building->id]);
        }
    }

    /**
     * @param  Builder<Building>  $query
     * @return Builder<Building>
     */
    private function loaded($query)
    {
        return $query->with([
            'campus:id,is_active',
            'rooms:id,building_id,type,capacity,status',
            'faculties:id,building_id',
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Building $building): array
    {
        $rooms = $building->rooms;
        // Counted by family, so the ten kinds of room still add up to classrooms,
        // halls and labs, and the rest (exam halls, study and meeting rooms).
        $byType = fn (string $family) => $rooms->filter(fn (Room $room) => $room->family() === $family)->count();

        return [
            'id' => $building->id,
            'campus_id' => $building->campus_id,
            'code' => $building->code,
            'name_ar' => $building->name_ar,
            'name_en' => $building->name_en,
            'floors_count' => (int) $building->floors_count,
            'latitude' => $building->latitude,
            'longitude' => $building->longitude,
            'is_active' => (bool) $building->is_active,
            // Off because the building is, or because its campus is.
            'in_service' => $building->inService(),
            'rooms_count' => $rooms->count(),
            'classes_count' => $byType('class'),
            'labs_count' => $byType('lab'),
            'halls_count' => $byType('hall'),
            'others_count' => $byType('other'),
            'seats' => (int) $rooms->sum('capacity'),
            // Rooms that are out of use on their own account.
            'offline_rooms_count' => $rooms->filter(fn (Room $room) => strtolower((string) $room->status) !== 'available')->count(),
            'room_ids' => $rooms->pluck('id')->values()->all(),
            'faculty_ids' => $building->faculties->pluck('id')->values()->all(),
            'created_at' => $building->created_at?->toIso8601String(),
            'updated_at' => $building->updated_at?->toIso8601String(),
        ];
    }
}
