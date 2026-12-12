<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Which terms a student can ask about.
 *
 * Their marks could only ever be fetched for a term whose id was already
 * known, so the grades page could show the term that happens to be running and
 * nothing else — a student's earlier results existed and were unreachable.
 */
class StudentGradeTermsTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->student = User::query()->where('email', 'student1@optitime.local')->firstOrFail();
    }

    /** A published lecture in `$semester` that this student sits on. */
    private function enrolIn(Semester $semester): void
    {
        $csi = CourseSectionInstructor::query()->with('section')->firstOrFail();
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $csi->section->course_id, 'semester_id' => $semester->id],
            ['is_active' => true],
        );
        $plan = SemesterSchedulePlan::query()->firstOrCreate([
            'semester_id' => $semester->id,
            'status' => 'published',
        ]);
        $session = ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => Room::query()->value('id'),
            'section_instructor_id' => $csi->id,
            'course_offering_id' => $offering->id,
            'day_value' => 'sun',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);
        ScheduleSessionStudent::query()->create([
            'schedule_session_id' => $session->id,
            'student_id' => $this->student->id,
            'assignment_source' => 'auto',
            'oral' => 0,
            'lab' => 0,
            'midterm' => 0,
            'final' => 0,
            'total' => 0,
            'letter_grade' => 'F',
            'grade_entered_at' => null,
        ]);
    }

    private function makeTerm(string $code, string $start, string $end, bool $active): Semester
    {
        return Semester::query()->create([
            'code' => $code,
            'name' => "Term {$code}",
            'academic_year' => '2026/2027',
            'start_date' => $start,
            'end_date' => $end,
            'is_active' => $active,
        ]);
    }

    public function test_only_terms_the_student_has_marks_in_are_listed(): void
    {
        $mine = Semester::query()->firstOrFail();
        $this->enrolIn($mine);
        // A term that exists but holds nothing of this student's.
        $this->makeTerm('OTHER', '2025-02-01', '2025-06-15', false);

        Sanctum::actingAs($this->student);
        $response = $this->getJson('/api/student/semesters')->assertOk();

        $response->assertJsonCount(1);
        $response->assertJsonPath('0.id', $mine->id);
    }

    public function test_terms_are_listed_newest_first(): void
    {
        $current = Semester::query()->firstOrFail();
        $current->update(['start_date' => '2026-09-01', 'end_date' => '2027-01-15']);
        $earlier = $this->makeTerm('EARLIER', '2026-02-01', '2026-06-15', false);

        $this->enrolIn($current);
        $this->enrolIn($earlier);

        Sanctum::actingAs($this->student);
        $response = $this->getJson('/api/student/semesters')->assertOk();

        $response->assertJsonCount(2);
        // The term a student is most likely to want is the one they are in.
        $response->assertJsonPath('0.id', $current->id);
        $response->assertJsonPath('1.id', $earlier->id);
    }

    public function test_a_student_with_no_marks_gets_an_empty_list(): void
    {
        Sanctum::actingAs($this->student);

        $this->getJson('/api/student/semesters')->assertOk()->assertJsonCount(0);
    }

    public function test_only_an_account_allowed_to_see_grades_may_ask(): void
    {
        $teacher = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'instructor'))
            ->firstOrFail();
        Sanctum::actingAs($teacher);

        $this->getJson('/api/student/semesters')->assertStatus(403);
    }
}
