<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\ScheduleSetting;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name_ar' => 'قاعة الاختبار',
            'name_en' => 'Test hall',
            'type' => 'hall',
            'capacity' => 120,
            'status' => 'available',
        ], $overrides);
    }

    private function placeSessionIn(Room $room): SemesterSchedulePlan
    {
        $semesterId = Semester::query()->value('id');
        $csi = CourseSectionInstructor::query()->with('section.course')->firstOrFail();
        $offering = CourseOffering::query()
            ->where('course_id', $csi->section->course_id)
            ->where('semester_id', $semesterId)
            ->firstOrFail();

        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $semesterId,
            'status' => 'published',
        ]);
        ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => $room->id,
            'section_instructor_id' => $csi->id,
            'course_offering_id' => $offering->id,
            'day_value' => 'sun',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);

        return $plan;
    }

    public function test_the_list_reports_the_week_each_room_carries(): void
    {
        $room = Room::query()->where('type', '!=', 'lab')->firstOrFail();
        $this->placeSessionIn($room);

        $rows = collect($this->getJson('/api/admin/rooms')->assertOk()->json());
        $row = $rows->firstWhere('id', $room->id);

        $this->assertSame(1, $row['sessions_count']);
        $this->assertSame(120, $row['booked_minutes']);
        // A week of open teaching time exists to measure the booking against.
        $this->assertGreaterThan(0, $row['open_minutes_per_week']);
        $this->assertGreaterThan(0, $row['study_days']);
        $this->assertArrayHasKey('resource_ids', $row);
    }

    public function test_the_week_a_room_offers_leaves_out_the_time_a_break_closes(): void
    {
        $settings = ScheduleSetting::query()->orderBy('created_at')->firstOrFail();
        $settings->update(['day_start' => '08:00', 'day_end' => '16:00', 'gap_minutes' => 0]);
        $settings->studyDays()->update(['enabled' => false]);
        $settings->studyDays()->limit(5)->update(['enabled' => true]);
        $settings->breakTimes()->delete();
        $settings->breakTimes()->create([
            'break_key' => 'lunch',
            'start_time' => '12:00',
            'end_time' => '13:00',
            'enabled' => true,
        ]);

        $row = collect($this->getJson('/api/admin/rooms')->assertOk()->json())->first();

        // Eight hours a day, less the lunch hour nothing may be taught in:
        // seven hours a day, five days.
        $this->assertSame(7 * 60 * 5, $row['open_minutes_per_week']);
        $this->assertSame(5, $row['study_days']);
    }

    public function test_two_breaks_that_overlap_close_one_stretch_between_them(): void
    {
        $settings = ScheduleSetting::query()->orderBy('created_at')->firstOrFail();
        $settings->update(['day_start' => '08:00', 'day_end' => '16:00', 'gap_minutes' => 0]);
        $settings->studyDays()->update(['enabled' => false]);
        $settings->studyDays()->limit(5)->update(['enabled' => true]);
        $settings->breakTimes()->delete();
        $settings->breakTimes()->create([
            'break_key' => 'lunch',
            'start_time' => '12:00',
            'end_time' => '13:00',
            'enabled' => true,
        ]);
        $settings->breakTimes()->create([
            'break_key' => 'prayer',
            'start_time' => '12:30',
            'end_time' => '13:30',
            'enabled' => true,
        ]);

        $row = collect($this->getJson('/api/admin/rooms')->assertOk()->json())->first();

        // 12:00 to 13:30 is an hour and a half shut, not two and a half.
        $this->assertSame((int) ((8 - 1.5) * 60) * 5, $row['open_minutes_per_week']);
    }

    public function test_a_disabled_break_closes_nothing(): void
    {
        $settings = ScheduleSetting::query()->orderBy('created_at')->firstOrFail();
        $settings->update(['day_start' => '08:00', 'day_end' => '16:00', 'gap_minutes' => 0]);
        $settings->studyDays()->update(['enabled' => false]);
        $settings->studyDays()->limit(5)->update(['enabled' => true]);
        $settings->breakTimes()->delete();
        $settings->breakTimes()->create([
            'break_key' => 'lunch',
            'start_time' => '12:00',
            'end_time' => '13:00',
            'enabled' => false,
        ]);

        $row = collect($this->getJson('/api/admin/rooms')->assertOk()->json())->first();

        $this->assertSame(8 * 60 * 5, $row['open_minutes_per_week']);
    }

    public function test_the_list_reports_the_sections_a_room_is_too_small_for(): void
    {
        $room = Room::query()->orderBy('capacity')->firstOrFail();
        // One section nobody's smallest room can hold.
        $section = CourseSection::query()->firstOrFail();
        $section->update(['capacity' => $room->capacity + 500]);

        $rows = collect($this->getJson('/api/admin/rooms')->assertOk()->json());
        $row = $rows->firstWhere('id', $room->id);

        $this->assertGreaterThanOrEqual(1, $row['sections_too_large']);
        $this->assertSame($room->capacity + 500, $row['largest_section']);
        $this->assertGreaterThan(0, $row['sections_total']);

        // The biggest room in the list is the one that can still hold it.
        $biggest = Room::query()->orderByDesc('capacity')->firstOrFail();
        $biggestRow = $rows->firstWhere('id', $biggest->id);
        $this->assertLessThanOrEqual($row['sections_too_large'], $biggestRow['sections_too_large']);
    }

    public function test_the_capacity_is_bounded(): void
    {
        $this->postJson('/api/admin/rooms', $this->payload(['capacity' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('capacity');

        $this->postJson('/api/admin/rooms', $this->payload(['capacity' => 99999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('capacity');
    }

    public function test_the_type_and_status_are_limited_to_what_the_generator_knows(): void
    {
        $this->postJson('/api/admin/rooms', $this->payload(['type' => 'studio']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');

        $this->postJson('/api/admin/rooms', $this->payload(['status' => 'whatever']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        foreach (['class', 'lab', 'hall'] as $index => $type) {
            $this->postJson('/api/admin/rooms', $this->payload([
                'type' => $type,
                'name_en' => "Room {$type}",
                'name_ar' => "قاعة {$index}",
            ]))->assertCreated();
        }
    }

    public function test_a_room_is_created_with_its_equipment(): void
    {
        $resourceId = \App\Models\Resource::query()->create([
            'name_ar' => 'جهاز عرض',
            'name_en' => 'Projector',
            'type' => 'projector',
            'quantity' => 5,
            'status' => 'available',
        ])->id;

        $response = $this->postJson('/api/admin/rooms', $this->payload(['resource_ids' => [$resourceId]]))
            ->assertCreated();

        $this->assertSame([$resourceId], $response->json('resource_ids'));
        $this->assertSame(0, $response->json('sessions_count'));
    }

    public function test_a_room_holding_sessions_is_not_deleted(): void
    {
        $room = Room::query()->where('type', '!=', 'lab')->firstOrFail();
        $this->placeSessionIn($room);

        $this->deleteJson("/api/admin/rooms/{$room->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('sessions_count', 1);

        $this->assertDatabaseHas('rooms', ['id' => $room->id]);
        $this->assertDatabaseCount('schedule_sessions', 1);
    }

    public function test_switching_a_room_off_keeps_its_sessions(): void
    {
        $room = Room::query()->where('type', '!=', 'lab')->firstOrFail();
        $this->placeSessionIn($room);

        // Taking a room out of service is the safe alternative to deleting it.
        $this->putJson("/api/admin/rooms/{$room->id}", ['status' => 'maintenance'])->assertOk();

        $this->assertDatabaseHas('rooms', ['id' => $room->id, 'status' => 'maintenance']);
        $this->assertDatabaseCount('schedule_sessions', 1);
    }
}
