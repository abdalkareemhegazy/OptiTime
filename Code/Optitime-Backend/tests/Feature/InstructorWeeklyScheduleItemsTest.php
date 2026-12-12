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

class InstructorWeeklyScheduleItemsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    private function teacher(): User
    {
        return User::query()->where('email', 'instructor1@optitime.local')->firstOrFail();
    }

    /** A published lecture for this teacher, and the ids it was built from. */
    private function publishLecture(User $instructorUser, string $semesterId): ScheduleSession
    {
        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $semesterId,
            'status' => 'published',
        ]);

        $csi = CourseSectionInstructor::query()
            ->whereHas('instructor', fn ($q) => $q->where('user_id', $instructorUser->id))
            ->with('section.course')
            ->firstOrFail();
        $offering = CourseOffering::query()
            ->where('course_id', $csi->section->course_id)
            ->where('semester_id', $semesterId)
            ->firstOrFail();
        $roomId = Room::query()->where('type', '!=', 'lab')->value('id');

        return ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => $roomId,
            'section_instructor_id' => $csi->id,
            'course_offering_id' => $offering->id,
            'day_value' => 'sun',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);
    }

    public function test_instructor_weekly_includes_students_list_for_each_session(): void
    {
        $instructorUser = $this->teacher();
        Sanctum::actingAs($instructorUser);

        $semesterId = Semester::query()->value('id');
        $session = $this->publishLecture($instructorUser, $semesterId);

        $studentUser = User::query()->where('email', 'student1@optitime.local')->firstOrFail();
        ScheduleSessionStudent::query()->create([
            'schedule_session_id' => $session->id,
            'student_id' => $studentUser->id,
            'assignment_source' => 'auto',
            'oral' => 0,
            'lab' => 0,
            'midterm' => 0,
            'final' => 0,
            'total' => 0,
            'letter_grade' => 'F',
            'grade_entered_at' => null,
        ]);

        $response = $this->getJson('/api/instructor/weekly-schedule?semester_id='.$semesterId);
        $response->assertOk();
        $response->assertJsonCount(1, 'items');
        $response->assertJsonPath('items.0.id', $session->id);
        $response->assertJsonCount(1, 'items.0.students');
        $response->assertJsonPath('items.0.students.0.id', $studentUser->id);
    }

    public function test_a_lecture_carries_the_section_name_and_both_course_names(): void
    {
        $instructorUser = $this->teacher();
        Sanctum::actingAs($instructorUser);

        $semesterId = Semester::query()->value('id');
        $session = $this->publishLecture($instructorUser, $semesterId);
        $session->load('sectionInstructor.section', 'courseOffering.course');
        $course = $session->courseOffering->course;
        // A course whose two names differ, so a screen leading with the wrong
        // one is visible rather than a coincidence.
        Course::query()->whereKey($course->id)->update([
            'name_ar' => 'برمجة 1',
            'name_en' => 'Programming 1',
        ]);

        $response = $this->getJson('/api/instructor/weekly-schedule?semester_id='.$semesterId);

        $response->assertOk();
        $response->assertJsonPath('state', 'published');
        // The section has a name; screens were falling back to printing its id.
        $response->assertJsonPath(
            'items.0.section.section_name',
            $session->sectionInstructor->section->section_name,
        );
        // Both names travel, so an Arabic screen is not handed the English one.
        $response->assertJsonPath('items.0.section.course.name_ar', 'برمجة 1');
        $response->assertJsonPath('items.0.section.course.name_en', 'Programming 1');
        $response->assertJsonPath('items.0.day_value', 'sun');
    }

    public function test_an_empty_week_says_which_silence_it_is(): void
    {
        $instructorUser = $this->teacher();
        Sanctum::actingAs($instructorUser);
        $semesterId = Semester::query()->value('id');

        // A term is running, but nobody has published a timetable for it. That
        // is a different answer from "you have no lectures", and the screen
        // could not tell the two apart while both arrived as an empty list.
        $response = $this->getJson('/api/instructor/weekly-schedule?semester_id='.$semesterId);

        $response->assertOk();
        $response->assertJsonPath('state', 'not_published');
        $response->assertJsonPath('schedule', null);
        $response->assertJsonCount(0, 'items');
    }

    public function test_a_published_week_reports_only_what_the_screens_read(): void
    {
        $instructorUser = $this->teacher();
        Sanctum::actingAs($instructorUser);
        $semesterId = Semester::query()->value('id');
        $this->publishLecture($instructorUser, $semesterId);

        $response = $this->getJson('/api/instructor/weekly-schedule?semester_id='.$semesterId);

        $response->assertOk();
        $response->assertJsonPath('schedule.status', 'published');
        // Working notes and the coordinator's choice of algorithm are not a
        // teacher's business and no longer travel with their timetable.
        $response->assertJsonMissingPath('schedule.notes');
        $response->assertJsonMissingPath('schedule.selected_algorithm');
    }
}
