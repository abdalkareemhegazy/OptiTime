<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Department;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\Student;
use App\Models\User;
use App\Services\ScheduleSessionStudentAssignmentService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentManagementTest extends TestCase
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
            'full_name' => 'Noor Al Khatib',
            'email' => 'noor@optitime.local',
            'password' => 'a-good-password-1',
            'department_id' => Department::query()->value('id'),
            'completed_hours' => 60,
            'year_level' => 3,
            'study_status' => 'regular',
        ], $overrides);
    }

    /** The seeder ships no timetable, so a published plan with one session is built here. */
    private function publishedPlanWithRoster(): SemesterSchedulePlan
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
            'room_id' => Room::query()->where('type', '!=', 'lab')->value('id'),
            'section_instructor_id' => $csi->id,
            'course_offering_id' => $offering->id,
            'day_value' => 'sun',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);

        app(ScheduleSessionStudentAssignmentService::class)->syncForPlan($plan->id);

        return $plan;
    }

    public function test_the_list_reports_the_roster_and_the_marks(): void
    {
        $this->publishedPlanWithRoster();
        $roster = ScheduleSessionStudent::query()->firstOrFail();
        $rows = collect($this->getJson('/api/admin/students')->assertOk()->json());
        $row = $rows->firstWhere('id', $roster->student_id);

        $this->assertNotNull($row, 'the student on a roster is missing from the list');
        $this->assertGreaterThan(0, $row['sessions_count']);
        $this->assertArrayHasKey('graded_count', $row);
        $this->assertArrayHasKey('courses_count', $row);
        $this->assertArrayHasKey('last_login_at', $row);
        $this->assertIsInt($row['completed_hours']);
        $this->assertIsInt($row['year_level']);
    }

    public function test_a_student_is_created_with_a_university_number_and_settings(): void
    {
        $response = $this->postJson('/api/admin/students', $this->payload(['university_number' => '']))
            ->assertCreated();

        $id = $response->json('id');
        $this->assertNotEmpty($response->json('university_number'));
        $this->assertDatabaseHas('user_settings', ['user_id' => $id]);
        $this->assertNotNull(User::query()->find($id)->password_updated_at);
    }

    public function test_the_university_number_is_saved_and_stays_unique(): void
    {
        $id = $this->postJson('/api/admin/students', $this->payload(['university_number' => 'UNI-2026-777']))
            ->assertCreated()
            ->json('id');
        $this->assertDatabaseHas('students', ['user_id' => $id, 'university_number' => 'UNI-2026-777']);

        // The same number cannot be handed to a second student.
        $this->postJson('/api/admin/students', $this->payload([
            'email' => 'other@optitime.local',
            'university_number' => 'UNI-2026-777',
        ]))->assertStatus(422)->assertJsonValidationErrors('university_number');

        // And it can still be edited on the student who holds it.
        $this->putJson("/api/admin/students/{$id}", ['university_number' => 'UNI-2026-778'])->assertOk();
        $this->assertDatabaseHas('students', ['user_id' => $id, 'university_number' => 'UNI-2026-778']);
    }

    public function test_hours_and_year_level_are_bounded(): void
    {
        $this->postJson('/api/admin/students', $this->payload(['completed_hours' => 5000]))
            ->assertStatus(422)->assertJsonValidationErrors('completed_hours');

        $this->postJson('/api/admin/students', $this->payload(['year_level' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors('year_level');

        // The programme may run up to ten years, so year ten is valid.
        $this->postJson('/api/admin/students', $this->payload(['year_level' => 10]))->assertCreated();
    }

    public function test_a_regular_student_must_have_a_department(): void
    {
        $this->postJson('/api/admin/students', $this->payload(['department_id' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('department_id');

        // A graduated student no longer needs one.
        $this->postJson('/api/admin/students', $this->payload([
            'department_id' => null,
            'study_status' => 'graduated',
        ]))->assertCreated();
    }

    public function test_a_graded_student_is_not_deleted(): void
    {
        $this->publishedPlanWithRoster();
        $roster = ScheduleSessionStudent::query()->firstOrFail();
        $roster->update(['grade_entered_at' => now(), 'total' => 78, 'letter_grade' => 'B']);

        $this->deleteJson("/api/admin/students/{$roster->student_id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'has_grades')
            ->assertJsonPath('graded_count', 1);

        $this->assertDatabaseHas('students', ['user_id' => $roster->student_id]);
    }

    public function test_a_student_without_marks_is_deleted(): void
    {
        $id = $this->postJson('/api/admin/students', $this->payload())->assertCreated()->json('id');

        $this->deleteJson("/api/admin/students/{$id}")->assertOk();
        $this->assertDatabaseMissing('students', ['user_id' => $id]);
        $this->assertDatabaseMissing('users', ['id' => $id]);
    }

    public function test_a_graduated_student_takes_no_seat(): void
    {
        $plan = $this->publishedPlanWithRoster();

        $seated = ScheduleSessionStudent::query()
            ->whereHas('session', fn ($q) => $q->where('schedule_plan_id', $plan->id))
            ->pluck('student_id')
            ->unique();
        $this->assertNotEmpty($seated, 'the plan has no roster to test with');

        $graduated = Student::query()->whereIn('user_id', $seated)->firstOrFail();
        $graduated->update(['study_status' => 'graduated']);

        app(ScheduleSessionStudentAssignmentService::class)->syncForPlan($plan->id);

        $this->assertSame(0, ScheduleSessionStudent::query()
            ->whereHas('session', fn ($q) => $q->where('schedule_plan_id', $plan->id))
            ->where('student_id', $graduated->user_id)
            ->count(), 'a graduated student still takes a seat in the timetable');
    }

    public function test_a_switched_off_student_takes_no_seat(): void
    {
        $plan = $this->publishedPlanWithRoster();

        $seated = ScheduleSessionStudent::query()
            ->whereHas('session', fn ($q) => $q->where('schedule_plan_id', $plan->id))
            ->pluck('student_id')
            ->unique();
        $this->assertNotEmpty($seated, 'the plan has no roster to test with');

        $student = Student::query()->whereIn('user_id', $seated)->firstOrFail();
        $student->user->update(['is_active' => false]);

        app(ScheduleSessionStudentAssignmentService::class)->syncForPlan($plan->id);

        $this->assertSame(0, ScheduleSessionStudent::query()
            ->whereHas('session', fn ($q) => $q->where('schedule_plan_id', $plan->id))
            ->where('student_id', $student->user_id)
            ->count(), 'a switched-off student still takes a seat in the timetable');
    }
}
