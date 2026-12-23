<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Campuses and the buildings on them (plan: organization, campuses and
 * buildings).
 *
 * Until now a building was only the text a room carried as its location, so
 * "Engineering Building" was written once per room, could be spelt two ways,
 * and could not be closed, located on a map or given a code. A building is now
 * a row of its own, and a room and a faculty point at one.
 *
 * Existing rooms keep where they are. Every distinct location already written
 * on a room becomes a building on one campus, and the room is placed in it.
 * The room's location then means where inside the building it is (a floor, a
 * wing), which is empty for the rooms moved here because the building's name
 * was all the location said. `down()` writes the building's name back.
 *
 * Deleting a campus that still has buildings, or a building that still has
 * rooms, is refused by the API; the foreign keys say the same thing to anyone
 * writing to the database directly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campuses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 10)->unique();
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            $table->string('address_ar', 255)->nullable();
            $table->string('address_en', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('buildings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campus_id')->constrained('campuses')->restrictOnDelete();
            // Short and unique across campuses: it will prefix room codes.
            $table->string('code', 10)->unique();
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            $table->unsignedSmallInteger('floors_count')->default(1);
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->foreignUuid('building_id')->nullable()->after('faculty_id')
                ->constrained('buildings')->restrictOnDelete();
        });

        Schema::table('faculties', function (Blueprint $table) {
            // Where the faculty is housed; its rooms may be anywhere.
            $table->foreignUuid('building_id')->nullable()->after('color')
                ->constrained('buildings')->nullOnDelete();
        });

        $this->moveLocationsIntoBuildings();
    }

    public function down(): void
    {
        // The building's name goes back to being the room's location, unless
        // the room has been given a location of its own since.
        $rooms = DB::table('rooms')
            ->join('buildings', 'buildings.id', '=', 'rooms.building_id')
            ->select('rooms.id', 'rooms.location_ar', 'rooms.location_en', 'buildings.name_ar', 'buildings.name_en')
            ->get();
        foreach ($rooms as $room) {
            DB::table('rooms')->where('id', $room->id)->update([
                'location_ar' => $this->joined($room->name_ar, $room->location_ar),
                'location_en' => $this->joined($room->name_en, $room->location_en),
            ]);
        }

        Schema::table('faculties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('building_id');
        });
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('building_id');
        });
        Schema::dropIfExists('buildings');
        Schema::dropIfExists('campuses');
    }

    private function moveLocationsIntoBuildings(): void
    {
        $locations = DB::table('rooms')
            ->whereNotNull('location_ar')
            ->where('location_ar', '!=', '')
            ->select('location_ar')
            ->distinct()
            ->orderBy('location_ar')
            ->pluck('location_ar');

        if ($locations->isEmpty()) {
            return;
        }

        $now = now();
        $campusId = (string) Str::uuid();
        DB::table('campuses')->insert([
            'id' => $campusId,
            'code' => 'MAIN',
            'name_ar' => 'الحرم الرئيسي',
            'name_en' => 'Main campus',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($locations->values() as $index => $nameAr) {
            // The English location of the same rooms, where one was written.
            $nameEn = (string) DB::table('rooms')
                ->where('location_ar', $nameAr)
                ->whereNotNull('location_en')
                ->where('location_en', '!=', '')
                ->value('location_en');

            $buildingId = (string) Str::uuid();
            DB::table('buildings')->insert([
                'id' => $buildingId,
                'campus_id' => $campusId,
                'code' => 'B'.($index + 1),
                'name_ar' => mb_substr((string) $nameAr, 0, 150),
                'name_en' => mb_substr($nameEn !== '' ? $nameEn : (string) $nameAr, 0, 150),
                'floors_count' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('rooms')->where('location_ar', $nameAr)->update([
                'building_id' => $buildingId,
                'location_ar' => null,
                'location_en' => null,
            ]);
        }
    }

    private function joined(?string $building, ?string $inside): string
    {
        $inside = trim((string) $inside);

        return $inside === '' ? (string) $building : $building.' - '.$inside;
    }
};
