<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Resource;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResourceManagementTest extends TestCase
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
            'name_ar' => 'جهاز عرض',
            'name_en' => 'Projector',
            'type' => 'projector',
            'quantity' => 3,
            'status' => 'available',
        ], $overrides);
    }

    public function test_the_list_reports_where_each_resource_is_installed(): void
    {
        $resource = Resource::query()->create($this->payload());
        $rooms = Room::query()->limit(2)->pluck('id');
        $resource->rooms()->sync($rooms->all());

        $rows = collect($this->getJson('/api/admin/resources')->assertOk()->json());
        $row = $rows->firstWhere('id', $resource->id);

        $this->assertSame(2, $row['rooms_count']);
        $this->assertEqualsCanonicalizing($rooms->all(), $row['room_ids']);
        // Three units, two of them fitted somewhere.
        $this->assertSame(1, $row['spare_quantity']);
        $this->assertIsInt($row['quantity']);
    }

    public function test_a_resource_is_created_with_its_rooms(): void
    {
        $rooms = Room::query()->limit(2)->pluck('id')->all();

        $response = $this->postJson('/api/admin/resources', $this->payload(['room_ids' => $rooms]))
            ->assertCreated();

        $this->assertSame(2, $response->json('rooms_count'));
        $this->assertSame(1, $response->json('spare_quantity'));
        $this->assertDatabaseCount('room_resources', 2);
    }

    public function test_equipment_cannot_be_installed_in_more_rooms_than_it_has_units(): void
    {
        $rooms = Room::query()->limit(3)->pluck('id')->all();

        $this->postJson('/api/admin/resources', $this->payload(['quantity' => 2, 'room_ids' => $rooms]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('room_ids');

        // Two rooms for two units is fine.
        $id = $this->postJson('/api/admin/resources', $this->payload([
            'quantity' => 2,
            'room_ids' => array_slice($rooms, 0, 2),
        ]))->assertCreated()->json('id');

        // And the stock cannot later be cut below what is already installed.
        $this->putJson("/api/admin/resources/{$id}", ['quantity' => 1])
            ->assertStatus(422)
            ->assertJsonValidationErrors('room_ids');
    }

    public function test_a_room_cannot_claim_equipment_that_has_no_spare_unit(): void
    {
        $resource = Resource::query()->create($this->payload(['quantity' => 1]));
        $rooms = Room::query()->limit(2)->get();
        $resource->rooms()->sync([$rooms[0]->id]);

        $this->putJson("/api/admin/rooms/{$rooms[1]->id}", ['resource_ids' => [$resource->id]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('resource_ids');

        // The room that already has it can be saved again without a complaint.
        $this->putJson("/api/admin/rooms/{$rooms[0]->id}", ['resource_ids' => [$resource->id]])
            ->assertOk();
    }

    public function test_the_status_is_limited_to_the_states_the_screens_know(): void
    {
        $this->postJson('/api/admin/resources', $this->payload(['status' => 'whatever']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->postJson('/api/admin/resources', $this->payload(['status' => 'maintenance']))
            ->assertCreated();
    }

    public function test_the_quantity_is_bounded(): void
    {
        $this->postJson('/api/admin/resources', $this->payload(['quantity' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');

        $this->postJson('/api/admin/resources', $this->payload(['quantity' => -1]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');
    }

    public function test_a_resource_installed_in_rooms_is_not_deleted(): void
    {
        $resource = Resource::query()->create($this->payload());
        $resource->rooms()->sync(Room::query()->limit(2)->pluck('id')->all());

        $this->deleteJson("/api/admin/resources/{$resource->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('rooms_count', 2);

        $this->assertDatabaseHas('resources', ['id' => $resource->id]);
    }

    public function test_a_resource_in_no_room_is_deleted(): void
    {
        $resource = Resource::query()->create($this->payload());

        $this->deleteJson("/api/admin/resources/{$resource->id}")->assertOk();
        $this->assertDatabaseMissing('resources', ['id' => $resource->id]);
    }

    public function test_a_room_holding_scheduled_sessions_is_not_deleted(): void
    {
        $semesterId = Semester::query()->value('id');
        $csi = CourseSectionInstructor::query()->with('section.course')->firstOrFail();
        $offering = CourseOffering::query()
            ->where('course_id', $csi->section->course_id)
            ->where('semester_id', $semesterId)
            ->firstOrFail();
        $room = Room::query()->where('type', '!=', 'lab')->firstOrFail();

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
            'end_time' => '09:00:00',
        ]);

        $this->deleteJson("/api/admin/rooms/{$room->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('sessions_count', 1);

        $this->assertDatabaseHas('rooms', ['id' => $room->id]);
        $this->assertDatabaseCount('schedule_sessions', 1);
    }

    public function test_an_empty_room_is_deleted(): void
    {
        $room = Room::query()->create([
            'name_ar' => 'قاعة فارغة',
            'name_en' => 'Spare hall',
            'type' => 'hall',
            'capacity' => 40,
            'status' => 'available',
        ]);

        $this->deleteJson("/api/admin/rooms/{$room->id}")->assertOk();
        $this->assertDatabaseMissing('rooms', ['id' => $room->id]);
    }
}
