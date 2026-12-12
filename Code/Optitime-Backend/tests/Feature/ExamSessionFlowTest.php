<?php

namespace Tests\Feature;

use App\Models\Course;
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
 * Working through a sitting: see it, mark it, close it, reopen it.
 *
 * Closing was a one-way door that swung wider than it looked — marking one
 * sitting done closed every sitting of its whole section, set the entry status
 * to "closed", and nothing in the system could set it back. It also closed
 * happily over students nobody had marked, turning "no mark" into a nought.
 */
class ExamSessionFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->officer = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'exam_officer'))
            ->firstOrFail();
        $this->semester = Semester::query()->firstOrFail();
    }

    /** A published sitting with `$count` students on it. */
    private function sitting(int $count = 2, ?string $day = 'sun'): ScheduleSession
    {
        $csi = CourseSectionInstructor::query()->with('section')->firstOrFail();
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $csi->section->course_id, 'semester_id' => $this->semester->id],
            ['is_active' => true],
        );
        $plan = SemesterSchedulePlan::query()->firstOrCreate([
            'semester_id' => $this->semester->id,
            'status' => 'published',
        ]);

        $session = ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => Room::query()->value('id'),
            'section_instructor_id' => $csi->id,
            'course_offering_id' => $offering->id,
            'day_value' => $day,
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);

        $students = User::query()->whereHas('student')->take($count)->get();
        foreach ($students as $student) {
            ScheduleSessionStudent::query()->create([
                'schedule_session_id' => $session->id,
                'student_id' => $student->id,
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

        return $session;
    }

    private function markEveryone(ScheduleSession $session): void
    {
        ScheduleSessionStudent::query()
            ->where('schedule_session_id', $session->id)
            ->update([
                'oral' => 20,
                'lab' => 20,
                'midterm' => 20,
                'final' => 20,
                'total' => 80,
                'letter_grade' => 'B',
                'grade_entered_at' => now(),
            ]);
    }

    public function test_a_sitting_reports_how_far_along_it_is(): void
    {
        Sanctum::actingAs($this->officer);
        $session = $this->sitting(2);
        Course::query()
            ->whereKey($session->courseOffering->course_id)
            ->update(['name_ar' => 'برمجة 1', 'name_en' => 'Programming 1']);

        // One of the two has a mark.
        ScheduleSessionStudent::query()
            ->where('schedule_session_id', $session->id)
            ->limit(1)
            ->update(['grade_entered_at' => now(), 'total' => 70]);

        $response = $this->getJson('/api/exams/sessions?semester_id='.$this->semester->id)->assertOk();

        $response->assertJsonPath('state', 'published');
        $row = collect($response->json('sessions'))->firstWhere('schedule_session_id', $session->id);
        $this->assertNotNull($row, 'the sitting is listed');
        $this->assertSame(2, $row['students']);
        $this->assertSame(1, $row['graded']);
        $this->assertSame(1, $row['remaining'], 'the officer can see what is left to do');
        // Both names travel; `name` alone resolves to English.
        $this->assertSame('برمجة 1', $row['course']['name_ar']);
        $this->assertSame('Programming 1', $row['course']['name_en']);
        $this->assertFalse($row['is_done']);
    }

    public function test_a_semester_with_no_published_plan_says_so(): void
    {
        Sanctum::actingAs($this->officer);
        $bare = Semester::query()->create([
            'code' => 'BARE',
            'name' => 'Bare term',
            'academic_year' => '2026/2027',
            'start_date' => '2026-02-01',
            'end_date' => '2026-06-15',
            'is_active' => false,
        ]);

        $this->getJson('/api/exams/sessions?semester_id='.$bare->id)
            ->assertOk()
            ->assertJsonPath('state', 'not_published')
            ->assertJsonCount(0, 'sessions');
    }

    public function test_a_sitting_with_unmarked_students_is_not_closed(): void
    {
        Sanctum::actingAs($this->officer);
        $session = $this->sitting(2);

        $response = $this->postJson('/api/exams/sessions/close', [
            'schedule_session_id' => $session->id,
        ])->assertStatus(422);

        // Closing over an unmarked student would make "nobody marked this" into
        // a nought that counts, and nothing could undo it.
        $this->assertSame('incomplete', $response->json('code'));
        $this->assertSame(2, $response->json('remaining'));
        $this->assertNull($session->fresh()->grades_marked_done_at, 'the sitting stays open');
    }

    public function test_a_fully_marked_sitting_closes(): void
    {
        Sanctum::actingAs($this->officer);
        $session = $this->sitting(2);
        $this->markEveryone($session);

        $this->postJson('/api/exams/sessions/close', ['schedule_session_id' => $session->id])
            ->assertOk()
            ->assertJsonPath('is_done', true)
            ->assertJsonPath('remaining', 0);

        $fresh = $session->fresh();
        $this->assertNotNull($fresh->grades_marked_done_at);
        $this->assertSame('closed', (string) $fresh->grades_entry_status);
    }

    public function test_closing_one_sitting_leaves_the_rest_of_the_section_alone(): void
    {
        Sanctum::actingAs($this->officer);
        $first = $this->sitting(1, 'sun');
        $second = $this->sitting(1, 'mon');
        $this->markEveryone($first);

        $this->postJson('/api/exams/sessions/close', ['schedule_session_id' => $first->id])
            ->assertOk();

        // Both sittings belong to the same section; only the one named closed.
        $this->assertNotNull($first->fresh()->grades_marked_done_at);
        $this->assertNull(
            $second->fresh()->grades_marked_done_at,
            'the other sitting of the same section is untouched',
        );
    }

    public function test_a_closed_sitting_refuses_more_marks_until_it_is_reopened(): void
    {
        Sanctum::actingAs($this->officer);
        $session = $this->sitting(1);
        $this->markEveryone($session);
        $this->postJson('/api/exams/sessions/close', ['schedule_session_id' => $session->id])->assertOk();

        $student = ScheduleSessionStudent::query()->where('schedule_session_id', $session->id)->firstOrFail();
        $refused = $this->postJson('/api/exams/grades', [
            'schedule_session_id' => $session->id,
            'student_id' => $student->student_id,
            'oral' => 25,
        ])->assertStatus(422);
        $this->assertSame('closed', $refused->json('code'));

        // The way back, which did not exist at all.
        $this->postJson('/api/exams/sessions/reopen', ['schedule_session_id' => $session->id])
            ->assertOk()
            ->assertJsonPath('is_done', false);

        $this->postJson('/api/exams/grades', [
            'schedule_session_id' => $session->id,
            'student_id' => $student->student_id,
            'oral' => 25,
            'lab' => 25,
            'midterm' => 25,
            'final' => 25,
        ])->assertOk()->assertJsonPath('total', 100);
    }

    public function test_a_sitting_that_is_not_closed_cannot_be_reopened(): void
    {
        Sanctum::actingAs($this->officer);
        $session = $this->sitting(1);

        $response = $this->postJson('/api/exams/sessions/reopen', [
            'schedule_session_id' => $session->id,
        ])->assertStatus(422);

        $this->assertSame('not_closed', $response->json('code'));
    }

    public function test_the_roster_of_one_sitting_is_returned_with_its_context(): void
    {
        Sanctum::actingAs($this->officer);
        $session = $this->sitting(2);

        $response = $this->getJson('/api/exams/grades?schedule_session_id='.$session->id)->assertOk();

        $response->assertJsonPath('session.schedule_session_id', $session->id);
        $response->assertJsonPath('session.students', 2);
        $response->assertJsonPath('session.graded', 0);
        $response->assertJsonCount(2, 'students');
        // Nobody has been marked, and a zero total must not read as a mark.
        $response->assertJsonPath('students.0.graded', false);

        $numbers = array_column($response->json('students'), 'university_number');
        $sorted = $numbers;
        sort($sorted);
        $this->assertSame($sorted, $numbers, 'a mark sheet reads by university number');
    }

    public function test_only_an_exams_account_may_work_through_sittings(): void
    {
        $teacher = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'instructor'))
            ->firstOrFail();
        Sanctum::actingAs($teacher);

        $this->getJson('/api/exams/sessions?semester_id='.$this->semester->id)->assertStatus(403);
        $this->postJson('/api/exams/sessions/close', [
            'schedule_session_id' => '00000000-0000-0000-0000-000000000000',
        ])->assertStatus(403);
    }
}
