<?php

namespace Tests\Feature;

use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Models\ScheduleSetting;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InstructorManagementTest extends TestCase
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
            'full_name' => 'Dr. Lina Haddad',
            'email' => 'lina@optitime.local',
            'password' => 'a-good-password-1',
            'specialization_id' => Specialization::query()->value('id'),
            'min_work_hours_per_week' => 4,
            'max_work_hours_per_week' => 20,
        ], $overrides);
    }

    public function test_the_list_reports_the_teaching_load_and_the_availability(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $rows = collect($this->getJson('/api/admin/instructors')->assertOk()->json());
        $row = $rows->firstWhere('id', $assignment->instructor_id);

        $this->assertGreaterThan(0, $row['sections_count']);
        // Their week costs the hours their sections carry, whatever shape the
        // lectures end up taking.
        $this->assertSame(0, $row['planned_weekly_minutes'] % 60);
        $this->assertGreaterThan(0, $row['planned_weekly_minutes']);
        $this->assertFalse($row['availability']['has_profile']);
        $this->assertNotNull($row['specialization']['name_ar']);
        $this->assertArrayHasKey('last_login_at', $row);
    }

    public function test_blocked_hours_on_the_grid_are_counted(): void
    {
        $instructor = Instructor::query()->firstOrFail();
        $profile = InstructorAvailabilityProfile::query()->create(['instructor_id' => $instructor->id]);
        InstructorAvailabilityCell::query()->create([
            'availability_profile_id' => $profile->id,
            'day_value' => 'sun',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'status' => 'unavailable',
        ]);
        InstructorAvailabilityCell::query()->create([
            'availability_profile_id' => $profile->id,
            'day_value' => 'mon',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'status' => 'preferred',
        ]);

        $row = collect($this->getJson('/api/admin/instructors')->json())->firstWhere('id', $instructor->id);

        $this->assertTrue($row['availability']['has_profile']);
        $this->assertSame(120, $row['availability']['unavailable_minutes']);
        $this->assertSame(60, $row['availability']['preferred_minutes']);
    }

    public function test_an_instructor_is_created_with_an_account_and_a_profile(): void
    {
        $response = $this->postJson('/api/admin/instructors', $this->payload())->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'lina@optitime.local', 'is_active' => true]);
        $this->assertDatabaseHas('user_settings', ['user_id' => $response->json('user_id')]);
        $this->assertSame('instructor', User::query()->find($response->json('user_id'))->role->code);
        $this->assertNotNull(User::query()->find($response->json('user_id'))->password_updated_at);
        $this->assertSame(0, $response->json('sections_count'));
    }

    public function test_weekly_hours_are_bounded_and_ordered(): void
    {
        $this->postJson('/api/admin/instructors', $this->payload([
            'min_work_hours_per_week' => 20,
            'max_work_hours_per_week' => 10,
        ]))->assertStatus(422)->assertJsonValidationErrors('max_work_hours_per_week');

        $this->postJson('/api/admin/instructors', $this->payload(['max_work_hours_per_week' => 200]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('max_work_hours_per_week');

        // The rule also holds when only one side is edited: this instructor keeps
        // a minimum of ten hours, so a maximum below it is refused.
        $instructor = Instructor::query()->firstOrFail();
        $instructor->update(['min_work_hours_per_week' => 10, 'max_work_hours_per_week' => 20]);
        $this->putJson('/api/admin/instructors/'.$instructor->id, ['max_work_hours_per_week' => 4])
            ->assertStatus(422)
            ->assertJsonValidationErrors('max_work_hours_per_week');
        $this->putJson('/api/admin/instructors/'.$instructor->id, ['min_work_hours_per_week' => 25])
            ->assertStatus(422)
            ->assertJsonValidationErrors('max_work_hours_per_week');
    }

    public function test_duplicate_emails_are_field_errors(): void
    {
        $taken = User::query()->whereHas('role', fn ($q) => $q->where('code', 'instructor'))->value('email');

        $this->postJson('/api/admin/instructors', $this->payload(['email' => $taken]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_an_instructor_who_still_teaches_is_not_deleted(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();

        $response = $this->deleteJson('/api/admin/instructors/'.$assignment->instructor_id)
            ->assertStatus(422)
            ->assertJson(['code' => 'has_dependents']);

        $this->assertGreaterThan(0, $response->json('sections_count'));
        $this->assertDatabaseHas('instructors', ['id' => $assignment->instructor_id]);
    }

    public function test_an_instructor_without_sections_is_deleted_with_their_account(): void
    {
        $created = $this->postJson('/api/admin/instructors', $this->payload())->assertCreated();

        $this->deleteJson('/api/admin/instructors/'.$created->json('id'))->assertOk();

        $this->assertDatabaseMissing('instructors', ['id' => $created->json('id')]);
        $this->assertDatabaseMissing('users', ['id' => $created->json('user_id')]);
    }

    public function test_editing_keeps_the_account_and_the_profile_in_step(): void
    {
        $instructor = Instructor::query()->with('user')->firstOrFail();

        $this->putJson('/api/admin/instructors/'.$instructor->id, [
            'full_name' => 'Dr. Renamed',
            'is_active' => false,
            'max_work_hours_per_week' => 30,
        ])->assertOk()->assertJsonPath('is_active', false);

        $this->assertSame('Dr. Renamed', $instructor->user->fresh()->full_name);
        $this->assertSame(30, $instructor->fresh()->max_work_hours_per_week);
    }
}
