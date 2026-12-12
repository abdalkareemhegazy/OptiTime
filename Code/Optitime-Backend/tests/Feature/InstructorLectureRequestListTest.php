<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\LectureRequest;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * What a teacher's own list of requests has to carry.
 *
 * The list could name the course but never which sitting of it a request was
 * about: the session travels with each row, but without its room a teacher
 * reading two requests for the same course cannot tell them apart — and the
 * screen cannot check that an apology falls on the lecture's weekday.
 */
class InstructorLectureRequestListTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->teacher = User::query()->where('email', 'instructor1@optitime.local')->firstOrFail();
    }

    private function lectureFor(User $user, string $day): ScheduleSession
    {
        $semesterId = Semester::query()->value('id');
        $csi = CourseSectionInstructor::query()
            ->whereHas('instructor', fn ($q) => $q->where('user_id', $user->id))
            ->with('section')
            ->firstOrFail();
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $csi->section->course_id, 'semester_id' => $semesterId],
            ['is_active' => true],
        );
        $plan = SemesterSchedulePlan::query()->firstOrCreate([
            'semester_id' => $semesterId,
            'status' => 'published',
        ]);

        return ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => Room::query()->value('id'),
            'section_instructor_id' => $csi->id,
            'course_offering_id' => $offering->id,
            'day_value' => $day,
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);
    }

    private function requestOn(ScheduleSession $session, string $instructorId): LectureRequest
    {
        return LectureRequest::query()->create([
            'schedule_session_id' => $session->id,
            'instructor_id' => $instructorId,
            'request_type' => 'apology',
            'requested_date' => now()->addWeek()->toDateString(),
            'note' => 'A family matter',
            'status' => 'pending',
        ]);
    }

    public function test_a_request_says_which_lecture_it_is_about(): void
    {
        Sanctum::actingAs($this->teacher);
        $instructorId = (string) Instructor::query()->where('user_id', $this->teacher->id)->value('id');
        $session = $this->lectureFor($this->teacher, 'sun');
        $this->requestOn($session, $instructorId);

        $response = $this->getJson('/api/instructor/lecture-requests')->assertOk();

        $response->assertJsonPath('0.schedule_session.day_value', 'sun');
        $response->assertJsonPath('0.schedule_session.start_time', '08:00:00');
        // Without the room, two sittings of one course read identically. The
        // room arrives as a plain model, so it carries its two name columns —
        // `name` is an accessor and is never serialised.
        $room = Room::query()->whereKey($session->room_id)->firstOrFail();
        $response->assertJsonPath('0.schedule_session.room.name_ar', $room->name_ar);
        $response->assertJsonPath('0.schedule_session.room.name_en', $room->name_en);
        $this->assertNotNull($response->json('0.schedule_session.course_offering.course.code'));
        $this->assertNotNull($response->json('0.schedule_session.section_instructor.section.section_name'));
    }

    public function test_the_list_holds_only_the_readers_own_requests(): void
    {
        $otherInstructor = Instructor::query()
            ->where('user_id', '!=', $this->teacher->id)
            ->whereNotNull('user_id')
            ->first();
        if (! $otherInstructor) {
            $this->markTestSkipped('the seed holds only one instructor');
        }

        $mine = (string) Instructor::query()->where('user_id', $this->teacher->id)->value('id');
        $this->requestOn($this->lectureFor($this->teacher, 'sun'), $mine);
        $theirUser = User::query()->findOrFail($otherInstructor->user_id);
        $this->requestOn($this->lectureFor($theirUser, 'mon'), (string) $otherInstructor->id);

        Sanctum::actingAs($this->teacher);
        $response = $this->getJson('/api/instructor/lecture-requests')->assertOk();

        $response->assertJsonCount(1);
        $response->assertJsonPath('0.instructor_id', $mine);
    }
}
