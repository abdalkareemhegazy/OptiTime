<?php

use App\Models\Room;
use App\Support\Resources\RoomCodes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 5 (resources), step 1: what a room is.
 *
 * Rooms gain a code ("ENG-101"), a floor, the plan's ten kinds of room in
 * place of v1's three, an exam capacity kept apart from the teaching one, a
 * seat map for exam seating, a home department, and three switches: whether
 * the room is accessible, whether it joins the weekly timetable, and whether
 * people can book it.
 *
 * On a database with rooms already:
 * - "class" becomes a classroom and "hall" a lecture hall. A "lab" fitted with
 *   computers becomes a computer lab and any other lab an engineering lab;
 *   either can be changed on the rooms screen.
 * - Each room is given a code from its building's code and the number in its
 *   name, or a letter for its kind and a count when the name has no number.
 * - A number in the name also gives the floor (Room 204 is on floor 2); rooms
 *   without one are left with no floor.
 * - The exam capacity is set to half the seats (every other seat taken).
 * - Every room stays accessible and on the timetable, and none is bookable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->after('id');
            $table->foreignUuid('department_id')->nullable()->after('faculty_id')
                ->constrained('departments')->nullOnDelete();
            $table->smallInteger('floor')->nullable()->after('building_id');
            $table->unsignedSmallInteger('exam_capacity')->default(0)->after('capacity');
            $table->unsignedSmallInteger('seat_rows')->nullable()->after('exam_capacity');
            $table->unsignedSmallInteger('seat_columns')->nullable()->after('seat_rows');
            $table->boolean('is_accessible')->default(true)->after('status');
            $table->boolean('is_schedulable')->default(true)->after('is_accessible');
            $table->boolean('is_bookable')->default(false)->after('is_schedulable');
        });

        $this->describeExistingRooms();

        Schema::table('rooms', function (Blueprint $table) {
            // NULLs never collide, so the column can stay nullable at the
            // database level while every room the system writes has a code.
            $table->unique('code');
            $table->index(['type', 'capacity']);
        });
    }

    public function down(): void
    {
        // The ten kinds folded back into v1's three: an exam hall is a hall,
        // study and meeting rooms are classrooms.
        foreach (DB::table('rooms')->get(['id', 'type']) as $room) {
            $type = (string) $room->type;
            $old = match (Room::TYPES[$type] ?? null) {
                'class', 'hall', 'lab' => Room::TYPES[$type],
                'other' => $type === 'exam_hall' ? 'hall' : 'class',
                default => $type,
            };
            DB::table('rooms')->where('id', $room->id)->update(['type' => $old]);
        }

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropIndex(['type', 'capacity']);
            $table->dropConstrainedForeignId('department_id');
        });
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn([
                'code', 'floor', 'exam_capacity', 'seat_rows', 'seat_columns',
                'is_accessible', 'is_schedulable', 'is_bookable',
            ]);
        });
    }

    private function describeExistingRooms(): void
    {
        // Labs with computers installed are computer labs. (v1's kit tables
        // are gone once step 2 has run; nothing is left to describe then.)
        $computing = ! Schema::hasTable('room_resources') ? [] : DB::table('room_resources')
            ->join('resources', 'resources.id', '=', 'room_resources.resource_id')
            ->where('resources.type', 'computer')
            ->pluck('room_resources.room_id')
            ->mapWithKeys(fn ($id) => [(string) $id => true])
            ->all();

        $rooms = DB::table('rooms')
            ->leftJoin('buildings', 'buildings.id', '=', 'rooms.building_id')
            ->get(['rooms.id', 'rooms.type', 'rooms.name_ar', 'rooms.name_en', 'rooms.capacity', 'buildings.code as building_code'])
            ->sort(fn ($a, $b) => strcmp((string) $a->building_code, (string) $b->building_code)
                ?: strnatcasecmp((string) $a->name_en, (string) $b->name_en))
            ->values();

        $taken = [];
        foreach ($rooms as $room) {
            $type = match ((string) $room->type) {
                'class' => 'classroom',
                'hall' => 'lecture_hall',
                'lab' => isset($computing[(string) $room->id]) ? 'computer_lab' : 'engineering_lab',
                default => array_key_exists((string) $room->type, Room::TYPES) ? (string) $room->type : 'classroom',
            };
            $code = RoomCodes::suggest($room->building_code, (string) $room->name_en, (string) $room->name_ar, $type, $taken);
            $taken[$code] = true;

            DB::table('rooms')->where('id', $room->id)->update([
                'type' => $type,
                'code' => $code,
                'floor' => RoomCodes::floorFrom((string) $room->name_en, (string) $room->name_ar),
                'exam_capacity' => min(65535, RoomCodes::defaultExamCapacity($type, (int) $room->capacity)),
            ]);
        }
    }
};
