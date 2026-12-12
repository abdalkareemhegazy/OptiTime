<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Resource;
use App\Models\Room;
use App\Models\ScheduleSetting;
use App\Models\User;
use Database\Seeders\CampusSeeder;
use Database\Seeders\SampleUniversitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Rooms enough to hold the week, and the kit that is in them.
 *
 * "Enough" is arithmetic, not a feeling: the catalogue needs so many hours of
 * lectures and so many of practicals, a room is free for so many slots, and the
 * biggest lecture needs a room that seats it. The tests below do that sum rather
 * than assert a row count, so changing the catalogue fails here if the campus
 * can no longer hold it.
 */
class CampusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);
    }

    /** Teaching hours one room offers in a week, from the schedule settings. */
    private function teachingHoursPerRoom(): int
    {
        $settings = ScheduleSetting::query()->with(['studyDays', 'breakTimes'])->firstOrFail();
        $minutes = fn (string $t) => ((int) substr($t, 0, 2)) * 60 + (int) substr($t, 3, 2);

        $span = $minutes((string) $settings->day_end) - $minutes((string) $settings->day_start);
        $breaks = $settings->breakTimes->where('enabled', true)->reduce(
            fn ($carry, $b) => $carry + ($minutes((string) $b->end_time) - $minutes((string) $b->start_time)),
            0,
        );
        $days = $settings->studyDays->where('enabled', true)->count();

        return intdiv($span - $breaks, 60) * $days;
    }

    /** @return array{theory:int, lab:int} weekly hours the catalogue needs. */
    private function demand(): array
    {
        $theory = 0;
        $lab = 0;
        foreach (CourseSection::query()->with('course')->get() as $section) {
            $course = $section->course;
            if ($section->section_type === 'lab') {
                $lab += (int) ($course->lab_consumed_hours ?? $course->required_hours);
            } else {
                $theory += (int) ($course->room_consumed_hours ?? $course->required_hours);
            }
        }

        return ['theory' => $theory, 'lab' => $lab];
    }

    /* ---- Buildings ---------------------------------------------------------- */

    public function test_every_room_sits_in_a_named_building(): void
    {
        $this->assertSame(0, Room::query()->whereNull('location_ar')->orWhere('location_ar', '')->count());

        $buildings = Room::query()->distinct()->pluck('location_ar');
        $this->assertCount(count(CampusSeeder::BUILDINGS), $buildings);

        foreach (CampusSeeder::BUILDINGS as $building) {
            $rooms = Room::query()->where('location_ar', $building['name_ar'])->get();
            $this->assertCount(count($building['rooms']), $rooms);

            // Both languages, or an English reader sees an Arabic building name.
            foreach ($rooms as $room) {
                $this->assertSame($building['name_en'], $room->location_en);
                $this->assertNotSame('', trim((string) $room->name_en));
            }
        }
    }

    /* ---- Enough to hold the week -------------------------------------------- */

    public function test_there_are_enough_teaching_rooms_for_the_lectures(): void
    {
        $demand = $this->demand()['theory'];
        $supply = Room::query()->where('status', 'available')->whereIn('type', ['class', 'hall'])->count()
            * $this->teachingHoursPerRoom();

        $this->assertGreaterThan(
            $demand,
            $supply,
            "the week needs {$demand} lecture hours and the campus offers {$supply}",
        );
        // Comfortably, not exactly: a campus at the brink has one answer at best.
        $this->assertLessThan(
            0.75,
            $demand / $supply,
            'the teaching rooms are more than three quarters full before anything is placed',
        );
    }

    public function test_there_are_enough_labs_for_the_practicals(): void
    {
        $demand = $this->demand()['lab'];
        $supply = Room::query()->where('status', 'available')->where('type', 'lab')->count()
            * $this->teachingHoursPerRoom();

        $this->assertGreaterThan($demand, $supply, "the week needs {$demand} lab hours, the campus offers {$supply}");
        $this->assertLessThan(0.75, $demand / $supply, 'the labs are more than three quarters full');
    }

    public function test_the_biggest_lecture_has_a_room_that_seats_it(): void
    {
        foreach (CourseSection::query()->with('course')->get() as $section) {
            $kind = $section->section_type === 'lab' ? ['lab'] : ['class', 'hall'];
            $fits = Room::query()
                ->where('status', 'available')
                ->whereIn('type', $kind)
                ->where('capacity', '>=', $section->capacity)
                ->count();

            $this->assertGreaterThan(
                0,
                $fits,
                "nothing seats {$section->section_name} of {$section->course->code} ({$section->capacity} seats)",
            );
        }
    }

    public function test_a_room_that_is_out_of_service_is_not_counted_on(): void
    {
        // One is deliberately under maintenance, and the sums above exclude it.
        $this->assertGreaterThan(0, Room::query()->where('status', '!=', 'available')->count());
    }

    /* ---- The kit ------------------------------------------------------------ */

    public function test_the_inventory_records_at_least_what_is_installed(): void
    {
        foreach (Resource::query()->get() as $resource) {
            $inRooms = DB::table('room_resources')->where('resource_id', $resource->id)->count();
            $this->assertGreaterThanOrEqual(
                $inRooms,
                (int) $resource->quantity,
                "{$resource->name_ar} is in {$inRooms} rooms but the store records {$resource->quantity}",
            );
        }
    }

    public function test_every_lab_carries_the_kit_its_work_needs(): void
    {
        foreach (Room::query()->where('type', 'lab')->get() as $lab) {
            $kit = DB::table('room_resources')->where('room_id', $lab->id)->count();
            $this->assertGreaterThan(0, $kit, "{$lab->name_ar} is a lab with nothing in it");
        }
    }

    public function test_most_teaching_rooms_can_show_something(): void
    {
        $projector = Resource::query()->where('type', 'projector')->firstOrFail();
        $teaching = Room::query()->whereIn('type', ['class', 'hall'])->get();

        $withOne = $teaching->filter(
            fn ($room) => DB::table('room_resources')
                ->where('room_id', $room->id)
                ->where('resource_id', $projector->id)
                ->exists()
        );

        $this->assertGreaterThan(
            $teaching->count() * 0.7,
            $withOne->count(),
            'most lecture rooms should have a projector',
        );
        // And not all of them, or an "unequipped room" case never gets exercised.
        $this->assertLessThan($teaching->count(), $withOne->count());
    }

    public function test_re_seeding_adds_no_rooms_and_no_duplicate_kit(): void
    {
        $rooms = Room::query()->count();
        $resources = Resource::query()->count();
        $links = DB::table('room_resources')->count();

        $this->seed(CampusSeeder::class);

        $this->assertSame($rooms, Room::query()->count());
        $this->assertSame($resources, Resource::query()->count());
        $this->assertSame($links, DB::table('room_resources')->count());
    }

    /* ---- What it looks like from the screens -------------------------------- */

    public function test_the_coordinator_sees_the_rooms_and_their_buildings(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        $rooms = collect($this->getJson('/api/admin/rooms')->assertOk()->json());
        $this->assertSame(Room::query()->count(), $rooms->count());

        $hall = $rooms->firstWhere('name_ar', 'مدرج المؤتمرات');
        $this->assertNotNull($hall);
        $this->assertSame('المبنى المركزي', $hall['location_ar']);
        $this->assertNotEmpty($hall['resource_ids'] ?? [], 'the hall arrived with no kit listed');
    }

    public function test_the_rooms_screen_measures_against_the_same_week_the_sums_do(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        $row = collect($this->getJson('/api/admin/rooms')->assertOk()->json())->first();

        // A room's booking meter, the readiness panel and the sums above all
        // divide by the same week, or the same campus reads three ways.
        $this->assertSame(
            $this->teachingHoursPerRoom() * 60,
            (int) $row['open_minutes_per_week'],
            'the rooms screen measures a booking against a different week than the settings define',
        );
    }

    public function test_nothing_now_blocks_a_timetable_from_being_generated(): void
    {
        // The readiness panel checks exactly these, and rooms were the last gap.
        $this->assertGreaterThan(0, \App\Models\Semester::query()->where('is_active', true)->count());
        $this->assertGreaterThan(0, Room::query()->where('status', 'available')->count());
        $this->assertGreaterThan(0, Course::query()->count());
        $this->assertSame(0, CourseSection::query()->whereDoesntHave('instructors')->count());
        $this->assertGreaterThan(0, ScheduleSetting::query()->count());
    }
}
