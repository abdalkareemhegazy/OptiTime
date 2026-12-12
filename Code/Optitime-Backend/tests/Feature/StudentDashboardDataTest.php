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
 * What a student's home screen is built from.
 *
 * A student may call exactly two endpoints, and both were answering with less
 * than the screens need: the week could not say which of three silences an
 * empty timetable was, and neither could say a course's name in Arabic. The
 * marks could not distinguish a zero somebody entered from a mark nobody has.
 */
class StudentDashboardDataTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->student = User::query()->where('email', 'student1@optitime.local')->firstOrFail();
    }

    /** A published lecture this student sits on, with the given mark state. */
    private function enrol(?string $enteredAt, int $total = 0, string $letter = 'F'): ScheduleSession
    {
        $semesterId = Semester::query()->value('id');
        $csi = CourseSectionInstructor::query()->with('section')->firstOrFail();
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $csi->section->course_id, 'semester_id' => $semesterId],
            ['is_active' => true],
        );
        $plan = SemesterSchedulePlan::query()->firstOrCreate([
            'semester_id' => $semesterId,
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
            'total' => $total,
            'letter_grade' => $letter,
            'grade_entered_at' => $enteredAt,
        ]);

        return $session;
    }

    public function test_the_week_carries_both_names_and_says_it_is_published(): void
    {
        Sanctum::actingAs($this->student);
        $session = $this->enrol(null);
        $session->load('courseOffering.course', 'sectionInstructor.section');
        Course::query()->whereKey($session->courseOffering->course_id)->update([
            'name_ar' => 'برمجة 1',
            'name_en' => 'Programming 1',
        ]);

        $response = $this->getJson('/api/student/weekly-schedule')->assertOk();

        $response->assertJsonPath('state', 'published');
        $response->assertJsonPath('items.0.day_value', 'sun');
        $response->assertJsonPath(
            'items.0.section.section_name',
            $session->sectionInstructor->section->section_name,
        );
        // Both names travel, so an Arabic screen is not handed the English one.
        $response->assertJsonPath('items.0.section.course.name_ar', 'برمجة 1');
        $response->assertJsonPath('items.0.section.course.name_en', 'Programming 1');

        $room = Room::query()->whereKey($session->room_id)->firstOrFail();
        $response->assertJsonPath('items.0.room.name_ar', $room->name_ar);
        $response->assertJsonPath('items.0.room.name_en', $room->name_en);
    }

    public function test_an_empty_week_says_which_silence_it_is(): void
    {
        Sanctum::actingAs($this->student);

        // A term is running and nobody has published a timetable for it, which
        // is a different answer from "you are enrolled on nothing".
        $response = $this->getJson('/api/student/weekly-schedule')->assertOk();

        $response->assertJsonPath('state', 'not_published');
        $response->assertJsonPath('schedule', null);
        $response->assertJsonCount(0, 'items');
    }

    public function test_marks_are_asked_for_without_naming_the_term(): void
    {
        Sanctum::actingAs($this->student);
        $this->enrol('2026-09-12 09:00:00', 88, 'A');

        // The term used to be required, so a home screen had to know its id
        // before it could ask anything at all.
        $response = $this->getJson('/api/student/grades')->assertOk();

        $response->assertJsonCount(1);
        $response->assertJsonPath('0.total', 88);
        $response->assertJsonPath('0.graded', true);
    }

    public function test_a_mark_nobody_entered_is_not_a_zero(): void
    {
        Sanctum::actingAs($this->student);
        $this->enrol(null, 0, 'F');

        $response = $this->getJson('/api/student/grades')->assertOk();

        // Both rows read as a total of 0; only the stamp tells them apart, and
        // an average taken over the unmarked ones would simply be wrong.
        $response->assertJsonPath('0.total', 0);
        $response->assertJsonPath('0.graded', false);
        $response->assertJsonPath('0.grade_entered_at', null);
    }

    public function test_marks_carry_both_course_names(): void
    {
        Sanctum::actingAs($this->student);
        $session = $this->enrol('2026-09-12 09:00:00', 70, 'B');
        $session->load('courseOffering.course');
        Course::query()->whereKey($session->courseOffering->course_id)->update([
            'name_ar' => 'بنى معطيات',
            'name_en' => 'Data Structures',
        ]);

        $response = $this->getJson('/api/student/grades')->assertOk();

        $response->assertJsonPath('0.section.course.name_ar', 'بنى معطيات');
        $response->assertJsonPath('0.section.course.name_en', 'Data Structures');
    }

    public function test_a_student_sees_only_their_own_marks(): void
    {
        $other = User::query()
            ->whereHas('student')
            ->where('id', '!=', $this->student->id)
            ->first();
        if (! $other) {
            $this->markTestSkipped('the seed holds only one student');
        }

        $session = $this->enrol('2026-09-12 09:00:00', 88, 'A');
        ScheduleSessionStudent::query()->create([
            'schedule_session_id' => $session->id,
            'student_id' => $other->id,
            'assignment_source' => 'auto',
            'oral' => 0,
            'lab' => 0,
            'midterm' => 0,
            'final' => 0,
            'total' => 31,
            'letter_grade' => 'F',
            'grade_entered_at' => '2026-09-12 09:00:00',
        ]);

        Sanctum::actingAs($this->student);
        $response = $this->getJson('/api/student/grades')->assertOk();

        $response->assertJsonCount(1);
        $response->assertJsonPath('0.total', 88);
    }
}
