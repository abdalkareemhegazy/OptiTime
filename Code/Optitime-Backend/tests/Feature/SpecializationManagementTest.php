<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SpecializationManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail());
    }

    private function newSpecialization(array $overrides = []): array
    {
        return $this->postJson('/api/admin/specializations', array_merge([
            'code' => 'net',
            'name_ar' => 'الشبكات',
            'name_en' => 'Networks',
            'is_active' => true,
        ], $overrides))->assertCreated()->json();
    }

    /** A lecture for one teacher of one section, in a plan of the given status. */
    private function placeLecture(CourseSectionInstructor $assignment, string $status = 'published'): ScheduleSession
    {
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $semesterId = Semester::query()->value('id');
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $section->course_id, 'semester_id' => $semesterId],
            ['is_active' => true],
        );
        $plan = SemesterSchedulePlan::query()->create(['semester_id' => $semesterId, 'status' => $status]);

        return ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => Room::query()->value('id'),
            'section_instructor_id' => $assignment->id,
            'course_offering_id' => $offering->id,
            'day_value' => 'sun',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);
    }

    public function test_the_list_reports_the_staff_standing_on_each_specialization(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $this->placeLecture($assignment);
        $specializationId = Instructor::query()->findOrFail($assignment->instructor_id)->specialization_id;

        $row = collect($this->getJson('/api/admin/specializations')->assertOk()->json())
            ->firstWhere('id', $specializationId);

        $this->assertSame(Instructor::query()->where('specialization_id', $specializationId)->count(), $row['instructors_count']);
        $this->assertGreaterThan(0, $row['sections_count']);
        $this->assertSame(1, $row['lectures_count']);
        $this->assertArrayHasKey('active_instructors_count', $row);
    }

    public function test_a_specialization_with_teaching_staff_is_not_deleted(): void
    {
        $instructor = Instructor::query()->firstOrFail();
        $specializationId = $instructor->specialization_id;

        $this->deleteJson("/api/admin/specializations/{$specializationId}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('instructors_count', Instructor::query()->where('specialization_id', $specializationId)->count());

        $this->assertDatabaseHas('specializations', ['id' => $specializationId]);
        $this->assertDatabaseHas('instructors', ['id' => $instructor->id]);
    }

    public function test_the_staff_move_to_another_specialization_as_it_is_deleted(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $lecture = $this->placeLecture($assignment);
        $instructor = Instructor::query()->findOrFail($assignment->instructor_id);
        $from = $instructor->specialization_id;
        $target = $this->newSpecialization();
        $staff = Instructor::query()->where('specialization_id', $from)->count();

        $this->deleteJson("/api/admin/specializations/{$from}", ['move_to' => $target['id']])
            ->assertOk()
            ->assertJsonPath('moved_instructors', $staff);

        $this->assertDatabaseMissing('specializations', ['id' => $from]);
        // Everyone kept their account, their sections and their lectures.
        $this->assertSame($target['id'], Instructor::query()->findOrFail($instructor->id)->specialization_id);
        $this->assertSame($staff, Instructor::query()->where('specialization_id', $target['id'])->count());
        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
        $this->assertDatabaseHas('course_section_instructors', ['id' => $assignment->id]);
    }

    public function test_the_staff_cannot_be_moved_onto_a_switched_off_specialization(): void
    {
        $from = Instructor::query()->firstOrFail()->specialization_id;
        $target = $this->newSpecialization(['is_active' => false]);

        $this->deleteJson("/api/admin/specializations/{$from}", ['move_to' => $target['id']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('move_to');

        $this->deleteJson("/api/admin/specializations/{$from}", ['move_to' => $from])
            ->assertStatus(422)
            ->assertJsonValidationErrors('move_to');

        $this->assertDatabaseHas('specializations', ['id' => $from]);
    }

    public function test_a_specialization_nobody_teaches_under_is_deleted(): void
    {
        $row = $this->newSpecialization(['code' => 'idle', 'name_en' => 'Idle']);

        $this->deleteJson("/api/admin/specializations/{$row['id']}")
            ->assertOk()
            ->assertJsonPath('moved_instructors', 0);

        $this->assertDatabaseMissing('specializations', ['id' => $row['id']]);
    }

    public function test_the_code_is_unique_whatever_its_case(): void
    {
        $existing = Specialization::query()->firstOrFail();

        $this->postJson('/api/admin/specializations', [
            'code' => strtoupper($existing->code),
            'name_ar' => 'تكرار',
            'name_en' => 'Duplicate',
        ])->assertStatus(422)->assertJsonValidationErrors('code');

        // Its own code is not a duplicate of itself.
        $this->putJson("/api/admin/specializations/{$existing->id}", ['code' => $existing->code])->assertOk();
    }

    public function test_a_specialization_needs_a_code_and_both_names(): void
    {
        $this->postJson('/api/admin/specializations', ['code' => '  '])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code', 'name_ar', 'name_en']);
    }

    public function test_an_instructor_cannot_be_put_under_a_switched_off_specialization(): void
    {
        $retired = $this->newSpecialization(['code' => 'old', 'name_en' => 'Retired', 'is_active' => false]);
        $instructor = Instructor::query()->firstOrFail();

        $this->putJson("/api/admin/instructors/{$instructor->id}", ['specialization_id' => $retired['id']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('specialization_id');

        $this->postJson('/api/admin/instructors', [
            'full_name' => 'New Teacher',
            'email' => 'new.teacher@optitime.local',
            'password' => 'secret-passw0rd',
            'specialization_id' => $retired['id'],
            'min_work_hours_per_week' => 4,
            'max_work_hours_per_week' => 12,
        ])->assertStatus(422)->assertJsonValidationErrors('specialization_id');

        // Saving an instructor who already sits under it changes nothing else.
        $instructor->forceFill(['specialization_id' => $retired['id']])->save();
        $this->putJson("/api/admin/instructors/{$instructor->id}", [
            'specialization_id' => $retired['id'],
            'max_work_hours_per_week' => 15,
        ])->assertOk();
    }

    public function test_switching_a_specialization_off_keeps_its_staff(): void
    {
        $instructor = Instructor::query()->firstOrFail();

        $this->putJson("/api/admin/specializations/{$instructor->specialization_id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('is_active', false)
            ->assertJsonPath('instructors_count', Instructor::query()->where('specialization_id', $instructor->specialization_id)->count());

        $this->assertDatabaseHas('instructors', ['id' => $instructor->id, 'specialization_id' => $instructor->specialization_id]);
    }
}
