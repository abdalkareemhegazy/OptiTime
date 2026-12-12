<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\CourseOffering;
use App\Models\CourseSection;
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
 * Reviewing a lecture request.
 *
 * A request has three states — waiting, approved, refused — and only a waiting
 * one can be decided. The API also accepted the word "accepted" alongside
 * "approved", which meant one outcome could be stored under two names and the
 * screens had no wording for the second.
 */
class LectureRequestReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $coordinator;

    private Instructor $instructor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->coordinator = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))
            ->firstOrFail();
        $this->instructor = Instructor::query()->firstOrFail();
    }

    /** A lecture this instructor teaches, and a request to miss or repeat it. */
    private function makeRequest(string $status = 'pending'): LectureRequest
    {
        $assignment = CourseSectionInstructor::query()
            ->where('instructor_id', $this->instructor->id)
            ->first();

        if (! $assignment) {
            $section = CourseSection::query()->firstOrFail();
            $assignment = CourseSectionInstructor::query()->create([
                'section_id' => $section->id,
                'instructor_id' => $this->instructor->id,
            ]);
        }

        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $semesterId = Semester::query()->value('id');
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $section->course_id, 'semester_id' => $semesterId],
            ['is_active' => true],
        );
        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $semesterId,
            'status' => 'published',
        ]);
        $session = ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => Room::query()->value('id'),
            'section_instructor_id' => $assignment->id,
            'course_offering_id' => $offering->id,
            'day_value' => 'sun',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);

        return LectureRequest::query()->create([
            'schedule_session_id' => $session->id,
            'instructor_id' => $this->instructor->id,
            'request_type' => 'apology',
            'requested_date' => now()->addWeek()->toDateString(),
            'note' => 'A family matter',
            'status' => $status,
            'reviewed_at' => $status === 'pending' ? null : now(),
        ]);
    }

    private function review(string $id, array $body)
    {
        return $this->putJson("/api/coordinator/lecture-requests/{$id}", $body);
    }

    public function test_a_waiting_request_is_decided_and_the_instructor_is_told(): void
    {
        Sanctum::actingAs($this->coordinator);
        $row = $this->makeRequest();
        AppNotification::query()->delete();

        $this->review($row->id, ['status' => 'approved', 'review_note' => 'Agreed'])->assertOk();

        $row->refresh();
        $this->assertSame('approved', $row->status);
        $this->assertSame('Agreed', $row->review_note);
        $this->assertNotNull($row->reviewed_at, 'the decision is stamped with its time');

        $this->assertSame(
            1,
            AppNotification::query()
                ->where('user_id', $this->instructor->user_id)
                ->where('type', 'lecture_request_reviewed')
                ->count(),
            'the instructor who asked is told what was decided',
        );
    }

    public function test_one_outcome_is_stored_under_one_name(): void
    {
        Sanctum::actingAs($this->coordinator);
        $row = $this->makeRequest();

        // "accepted" is still taken from older callers, and means the same
        // thing; the screens should never have to know two words for it.
        $this->review($row->id, ['status' => 'accepted'])->assertOk();

        $this->assertSame('approved', $row->refresh()->status);
    }

    public function test_a_decided_request_is_not_decided_again(): void
    {
        Sanctum::actingAs($this->coordinator);
        $row = $this->makeRequest('approved');

        $response = $this->review($row->id, ['status' => 'rejected'])->assertStatus(422);

        // A code as well as a sentence, so the page can say why in its own words.
        $this->assertSame('not_pending', $response->json('code'));
        $this->assertSame('approved', $response->json('status'));
        $this->assertSame('approved', $row->refresh()->status, 'the decision stands');
    }

    public function test_saving_the_same_decision_again_only_updates_the_note(): void
    {
        Sanctum::actingAs($this->coordinator);
        $row = $this->makeRequest('rejected');

        $this->review($row->id, ['status' => 'rejected', 'review_note' => 'Room was taken'])
            ->assertOk();

        $row->refresh();
        $this->assertSame('rejected', $row->status);
        $this->assertSame('Room was taken', $row->review_note);
    }

    public function test_an_already_approved_request_still_answers_to_accepted(): void
    {
        Sanctum::actingAs($this->coordinator);
        $row = $this->makeRequest('accepted');

        // A row stored under the older word is not locked out of its own state.
        $this->review($row->id, ['status' => 'approved', 'review_note' => 'Still fine'])->assertOk();

        $this->assertSame('approved', $row->refresh()->status);
    }

    public function test_only_a_reviewer_may_decide(): void
    {
        $teacher = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', 'instructor'))
            ->firstOrFail();
        Sanctum::actingAs($teacher);
        $row = $this->makeRequest();

        $this->review($row->id, ['status' => 'approved'])->assertStatus(403);
        $this->assertSame('pending', $row->refresh()->status);
    }

    public function test_a_nonsense_status_is_refused(): void
    {
        Sanctum::actingAs($this->coordinator);
        $row = $this->makeRequest();

        $this->review($row->id, ['status' => 'maybe'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }
}
