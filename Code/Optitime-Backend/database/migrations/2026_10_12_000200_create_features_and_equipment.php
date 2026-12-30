<?php

use App\Authorization\PermissionNames;
use App\Models\Feature;
use App\Support\Resources\AssetTags;
use App\Support\Resources\LegacyKit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 5 (resources), step 2: room features and equipment.
 *
 * v1 kept kit as counted kinds ("Projector, 22") installed in rooms, with no
 * way to say how many a room held or which unit was where. The plan splits it
 * in two:
 * - features: what a room offers, from a catalogue (projector, smart board,
 *   computers, sound system…), each held in a quantity (28 computers). The
 *   timetable will match a section's needs against these.
 * - equipment: each unit on its own, with an asset tag, the room it is in (or
 *   none, meaning the store), its state, and whether it can be carried.
 *
 * On a database with v1 kit:
 * - kit a room has one of (a projector, a screen, a printer) puts one unit in
 *   each room it was installed in and the rest in the store: Projector 22 in
 *   18 rooms leaves four in the store. Kit a room holds many of (computers,
 *   benches, lab devices, microphones) is shared out equally between its
 *   rooms, never more than a room's seats, and the rest goes to the store:
 *   112 computers in five labs give each lab 22 (a room always gets at
 *   least one, even when v1 recorded fewer units than rooms);
 * - each unit is tagged from its category (PRJ-0001) and keeps the kind's
 *   names, owning faculty and state (unavailable becomes out of service);
 *   laptops, wireless microphones and VR sets are marked portable;
 * - a room with kit that is also a feature gets that feature, in the number
 *   of units it received (a lab with 22 desktop computers has 22 computers);
 * - v1's resources and room_resources tables are removed;
 * - the resources.* permissions keep their codes and grants, and are now
 *   named for equipment.
 */
return new class extends Migration
{
    /** The permissions' names before this step, for the rollback. */
    private const OLD_NAMES = [
        'resources.view' => ['عرض الموارد', 'View resources'],
        'resources.create' => ['إنشاء الموارد', 'Create resources'],
        'resources.update' => ['تعديل الموارد', 'Edit resources'],
        'resources.delete' => ['حذف الموارد', 'Delete resources'],
    ];

    public function up(): void
    {
        Schema::create('features', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 40)->unique();
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            $table->string('icon', 40)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('room_features', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('room_id')->constrained('rooms')->cascadeOnDelete();
            // A feature some room holds cannot be deleted from the catalogue.
            $table->foreignUuid('feature_id')->constrained('features')->restrictOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->timestamps();
            $table->unique(['room_id', 'feature_id']);
        });

        Schema::create('equipment', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('asset_tag', AssetTags::MAX)->unique();
            $table->string('name_ar', 150);
            $table->string('name_en', 150)->nullable();
            $table->string('category', 40)->default('other');
            // Null: the central store's, which every college draws on.
            $table->foreignUuid('faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            // Null: in the store, in no room.
            $table->foreignUuid('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->boolean('is_portable')->default(false);
            $table->string('status', 20)->default('available');
            $table->string('serial_number', 80)->nullable();
            $table->date('purchased_on')->nullable();
            $table->date('warranty_until')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['category', 'status']);
        });

        $featureIds = $this->seedCatalogue();

        if (Schema::hasTable('resources')) {
            $this->convertLegacyKit($featureIds);
            Schema::dropIfExists('room_resources');
            Schema::dropIfExists('resources');
        }

        foreach (array_keys(self::OLD_NAMES) as $code) {
            [$nameAr, $nameEn] = PermissionNames::for($code);
            DB::table('permissions')->where('code', $code)->update(['name_ar' => $nameAr, 'name_en' => $nameEn]);
        }
    }

    public function down(): void
    {
        Schema::create('resources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name_ar', 190);
            $table->string('name_en', 190);
            $table->string('type', 80);
            $table->foreignUuid('faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            $table->integer('quantity')->default(0);
            $table->string('location_ar', 190)->nullable();
            $table->string('location_en', 190)->nullable();
            $table->string('status', 30)->default('available');
            $table->text('notes_ar')->nullable();
            $table->text('notes_en')->nullable();
            $table->timestamps();
        });

        Schema::create('room_resources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignUuid('resource_id')->constrained('resources')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['room_id', 'resource_id']);
        });

        $this->foldIntoKinds();

        foreach (self::OLD_NAMES as $code => [$nameAr, $nameEn]) {
            DB::table('permissions')->where('code', $code)->update(['name_ar' => $nameAr, 'name_en' => $nameEn]);
        }

        Schema::dropIfExists('equipment');
        Schema::dropIfExists('room_features');
        Schema::dropIfExists('features');
    }

    /** @return array<string, string> key => id */
    private function seedCatalogue(): array
    {
        $ids = [];
        $sort = 0;
        foreach (Feature::STANDARD as $key => [$nameAr, $nameEn, $icon]) {
            $id = (string) Str::uuid();
            DB::table('features')->insert([
                'id' => $id,
                'key' => $key,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'icon' => $icon,
                'sort' => $sort += 10,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $ids[$key] = $id;
        }

        return $ids;
    }

    /** @param  array<string, string>  $featureIds */
    private function convertLegacyKit(array $featureIds): void
    {
        $rooms = DB::table('rooms')->get(['id', 'code', 'capacity'])->keyBy(fn ($room) => (string) $room->id);
        $links = DB::table('room_resources')->get(['room_id', 'resource_id'])->groupBy(fn ($link) => (string) $link->resource_id);
        $kinds = DB::table('resources')->orderBy('created_at')->orderBy('name_en')->get();

        $counters = [];
        $held = [];
        foreach ($kinds as $kind) {
            $category = LegacyKit::categoryFor($kind->type, $kind->name_en, $kind->name_ar);
            $feature = LegacyKit::featureFor($kind->type, $kind->name_en, $kind->name_ar);

            $roomIds = collect($links->get((string) $kind->id, collect()))
                ->pluck('room_id')
                ->map(fn ($id) => (string) $id)
                ->filter(fn ($id) => $rooms->has($id))
                ->unique()
                ->sortBy(fn ($id) => (string) $rooms[$id]->code)
                ->values();

            $quantity = max(0, (int) $kind->quantity);
            $share = $roomIds->isEmpty() || ! LegacyKit::manyPerRoom($kind->type)
                ? 1
                : max(1, intdiv($quantity, $roomIds->count()));
            $placed = [];
            foreach ($roomIds as $roomId) {
                $placed[$roomId] = min($share, max(1, (int) $rooms[$roomId]->capacity));
            }
            $inStore = max(0, $quantity - array_sum($placed));

            $common = [
                'name_ar' => (string) $kind->name_ar,
                'name_en' => (string) $kind->name_en,
                'category' => $category,
                'faculty_id' => $kind->faculty_id,
                'is_portable' => LegacyKit::isPortable($kind->type, $kind->name_en, $kind->name_ar),
                'status' => LegacyKit::statusFor($kind->status),
            ];
            $notes = $this->notesOf($kind);
            $storeNotes = $this->joined([$this->joined([$kind->location_ar, $kind->location_en], ' / '), $notes]);

            $units = [];
            foreach ($placed as $roomId => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $units[] = $common + ['room_id' => $roomId, 'notes' => $notes];
                }
                if ($feature !== null) {
                    $held[$roomId][$feature] = ($held[$roomId][$feature] ?? 0) + $count;
                }
            }
            for ($i = 0; $i < $inStore; $i++) {
                $units[] = $common + ['room_id' => null, 'notes' => $storeNotes];
            }

            $tags = AssetTags::next($category, count($units), $counters);
            $rows = [];
            foreach ($units as $index => $unit) {
                $rows[] = $unit + [
                    'id' => (string) Str::uuid(),
                    'asset_tag' => $tags[$index],
                    'created_at' => $kind->created_at ?? now(),
                    'updated_at' => now(),
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('equipment')->insert($chunk);
            }
        }

        $rows = [];
        foreach ($held as $roomId => $features) {
            foreach ($features as $key => $count) {
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'room_id' => $roomId,
                    'feature_id' => $featureIds[$key],
                    'quantity' => min(65535, $count),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('room_features')->insert($chunk);
        }
    }

    /**
     * The rollback: units of the same names, category and faculty become one
     * counted kind again, installed in every room one of them is in. The
     * type comes back from the category and the names; retired units are not
     * counted. Features a room was given by hand, with no unit behind them,
     * have nowhere to go in v1 and are not kept.
     */
    private function foldIntoKinds(): void
    {
        $groups = DB::table('equipment')
            ->where('status', '!=', 'retired')
            ->orderBy('asset_tag')
            ->get()
            ->groupBy(fn ($unit) => implode('|', [$unit->name_ar, $unit->name_en, $unit->category, $unit->faculty_id]));

        foreach ($groups as $units) {
            $first = $units->first();
            $statuses = $units->pluck('status')->unique()->values();
            $status = match (true) {
                $statuses->all() === ['maintenance'] => 'maintenance',
                $statuses->all() === ['out_of_service'] => 'unavailable',
                default => 'available',
            };

            $id = (string) Str::uuid();
            DB::table('resources')->insert([
                'id' => $id,
                'name_ar' => mb_substr((string) $first->name_ar, 0, 190),
                'name_en' => mb_substr((string) ($first->name_en ?: $first->name_ar), 0, 190),
                'type' => LegacyKit::typeFor((string) $first->category, $first->name_en, $first->name_ar),
                'faculty_id' => $first->faculty_id,
                'quantity' => $units->count(),
                'status' => $status,
                'created_at' => $first->created_at,
                'updated_at' => now(),
            ]);

            $rows = $units->pluck('room_id')->filter()->unique()->map(fn ($roomId) => [
                'id' => (string) Str::uuid(),
                'room_id' => $roomId,
                'resource_id' => $id,
                'created_at' => now(),
            ])->values()->all();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('room_resources')->insert($chunk);
            }
        }
    }

    /** v1 notes in both languages, as one text. */
    private function notesOf(object $kind): ?string
    {
        return $this->joined([$kind->notes_ar, $kind->notes_en]);
    }

    /** @param  list<?string>  $parts */
    private function joined(array $parts, string $glue = "\n"): ?string
    {
        $parts = array_values(array_unique(array_filter(array_map(fn ($part) => trim((string) $part), $parts), fn ($part) => $part !== '')));

        return $parts === [] ? null : implode($glue, $parts);
    }
};
