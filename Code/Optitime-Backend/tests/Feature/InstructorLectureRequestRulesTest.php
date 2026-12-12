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
 * What makes a requested date meaningful.
 *
 * All of these rules lived in the dialog and nowhere else: the API asked only
 * that the date be a date. Anything that did not come through that form — a
 * second client, a tab left open until the date went stale, a direct call —
 * could store a request for a day in the past, on a weekday the lecture is not
 * taught, outside the term, or the very same request twice.
 */
class InstructorLectureRequestRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private ScheduleSession $lecture;

    private Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->teacher = User::query()->where('email', 'instructor1@optitime.local')->firstOrFail();

        $this->semester = Semester::query()->firstOrFail();
        // A term wide enough that only the tests which mean to fall outside it do.
        $this->semester->update([
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(6)->toDateString(),
        ]);

        $this->lecture = $this->lectureFor($this->teacher, 'sun');
    }

    /** A published lecture on `$day`, taught by this account. */
    private function lectureFor(User $user, string $day): ScheduleSession
    {
        $csi = CourseSectionInstructor::query()
            ->whereHas('instructor', fn ($q) => $q->where('user_id', $user->id))
            ->with('section')
            ->firstOrFail();

        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $csi->section->course_id, 'semester_id' => $this->semester->id],
            ['is_active' => true],
        );

        $plan = SemesterSchedulePlan::query()->firstOrCreate([
            'semester_id' => $this->semester->id,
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

    private function ask(array $body)
    {
        return $this->postJson('/api/instructor/lecture-requests', $body);
    }

    private function apology(string $date, ?string $sessionId = null): array
    {
        return [
            'schedule_session_id' => $sessionId ?? $this->lecture->id,
            'request_type' => 'apology',
            'requested_date' => $date,
            'note' => 'A family matter',
        ];
    }

    private function makeup(string $date, string $start = '10:00', string $end = '11:00', ?string $room = null): array
    {
        return array_filter([
            'schedule_session_id' => $this->lecture->id,
            'request_type' => 'makeup',
            'requested_date' => $date,
            'requested_start' => $start,
            'requested_end' => $end,
            'requested_room_id' => $room,
            'note' => 'Repeating the missed session',
        ], fn ($value) => $value !== null);
    }

    /* ---- A make-up says when, for how long and where --------------------------- */

    public function test_a_makeup_without_its_hours_is_refused(): void
    {
        Sanctum::actingAs($this->teacher);

        $this->ask([
            'schedule_session_id' => $this->lecture->id,
            'request_type' => 'makeup',
            'requested_date' => now()->next('Monday')->toDateString(),
            'note' => 'Some time that day',
        ])->assertStatus(422)->assertJsonValidationErrors(['requested_start', 'requested_end']);
    }

    public function test_a_makeup_is_stored_with_what_it_proposes(): void
    {
        Sanctum::actingAs($this->teacher);
        $room = Room::query()->where('status', 'available')->value('id');

        $this->ask($this->makeup(now()->next('Monday')->toDateString(), '10:00', '11:30', $room))
            ->assertCreated()
            ->assertJsonPath('requested_room.id', $room);

        $row = LectureRequest::query()->firstOrFail();
        $this->assertSame('10:00', substr((string) $row->requested_start, 0, 5));
        $this->assertSame('11:30', substr((string) $row->requested_end, 0, 5));
        $this->assertSame($room, (string) $row->requested_room_id);

        // And the teacher's own list carries it back.
        $listed = collect($this->getJson('/api/instructor/lecture-requests')->assertOk()->json())->first();
        $this->assertSame('10:00', substr((string) $listed['requested_start'], 0, 5));
    }

    public function test_a_makeup_outside_the_teaching_day_is_refused(): void
    {
        Sanctum::actingAs($this->teacher);

        // The teaching day this test is about, stated rather than assumed:
        // Sunday to Thursday, eight to four, lunch from twelve to one.
        $settings = \App\Models\ScheduleSetting::query()->orderBy('created_at')->firstOrFail();
        $settings->update(['day_start' => '08:00', 'day_end' => '16:00', 'step_minutes' => 30]);
        $settings->studyDays()->delete();
        foreach (['sun', 'mon', 'tue', 'wed', 'thu'] as $day) {
            $settings->studyDays()->create(['day_value' => $day, 'enabled' => true]);
        }
        $settings->breakTimes()->delete();
        $settings->breakTimes()->create([
            'break_key' => 'lunch', 'start_time' => '12:00', 'end_time' => '13:00', 'enabled' => true,
        ]);

        // Friday is not a study day; 12:00 to 13:00 is the lunch break; 15:00
        // to 17:00 runs past the end of the day.
        foreach ([
            [now()->next('Friday')->toDateString(), '10:00', '11:00'],
            [now()->next('Monday')->toDateString(), '12:00', '13:00'],
            [now()->next('Monday')->toDateString(), '15:00', '17:00'],
        ] as [$date, $start, $end]) {
            $response = $this->ask($this->makeup($date, $start, $end))->assertStatus(422);
            $this->assertSame('makeup_not_teachable', $response->json('code'), "{$date} {$start}-{$end}");
        }
        $this->assertSame(0, LectureRequest::query()->count());
    }

    public function test_a_makeup_on_top_of_another_of_the_teachers_lectures_is_refused(): void
    {
        Sanctum::actingAs($this->teacher);
        $other = $this->lectureFor($this->teacher, 'mon');
        $other->update(['start_time' => '10:00:00', 'end_time' => '11:00:00']);

        $response = $this->ask($this->makeup(now()->next('Monday')->toDateString(), '10:30', '11:30'))
            ->assertStatus(422);

        $this->assertSame('makeup_clashes_own_lecture', $response->json('code'));
        $this->assertSame('10:00', $response->json('start'));
    }

    public function test_a_makeup_in_a_room_already_taken_is_refused(): void
    {
        Sanctum::actingAs($this->teacher);
        $room = (string) $this->lecture->room_id;
        $teaching = CourseSectionInstructor::query()->pluck('instructor_id')->unique();
        $someoneElse = User::query()
            ->where('id', '!=', $this->teacher->id)
            ->whereHas('instructor', fn ($q) => $q->whereIn('id', $teaching))
            ->firstOrFail();
        $taken = $this->lectureFor($someoneElse, 'mon');
        $taken->update(['room_id' => $room, 'start_time' => '13:00:00', 'end_time' => '14:00:00']);

        $response = $this->ask($this->makeup(now()->next('Monday')->toDateString(), '13:00', '14:00', $room))
            ->assertStatus(422);

        $this->assertSame('makeup_room_busy', $response->json('code'));
    }

    public function test_an_apology_says_why_in_a_word_that_can_be_counted(): void
    {
        Sanctum::actingAs($this->teacher);

        $this->ask($this->apology(now()->next('Sunday')->toDateString()) + ['reason_code' => 'conference'])
            ->assertCreated();
        $this->assertSame('conference', LectureRequest::query()->value('reason_code'));

        $this->ask($this->apology(now()->next('Sunday')->addWeek()->toDateString()) + ['reason_code' => 'holiday'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason_code');
    }

    public function test_an_apology_on_the_day_the_lecture_is_taught_is_stored(): void
    {
        Sanctum::actingAs($this->teacher);

        $this->ask($this->apology(now()->next('Sunday')->toDateString()))
            ->assertCreated();

        $this->assertSame(1, LectureRequest::query()->count());
    }

    public function test_a_date_that_has_already_passed_is_refused(): void
    {
        Sanctum::actingAs($this->teacher);

        $response = $this->ask($this->apology(now()->subWeek()->next('Sunday')->toDateString()))
            ->assertStatus(422);

        $this->assertSame('requested_date_not_future', $response->json('code'));
        $this->assertSame(0, LectureRequest::query()->count());
    }

    public function test_today_is_not_far_enough_ahead(): void
    {
        Sanctum::actingAs($this->teacher);

        // Asking to miss a lecture that is happening today is not a request,
        // it is an absence; the rule the dialog enforced was "in the future".
        $response = $this->ask($this->apology(now()->toDateString()))->assertStatus(422);

        $this->assertSame('requested_date_not_future', $response->json('code'));
    }

    public function test_an_apology_must_fall_on_the_weekday_of_its_lecture(): void
    {
        Sanctum::actingAs($this->teacher);

        $response = $this->ask($this->apology(now()->next('Monday')->toDateString()))
            ->assertStatus(422);

        $this->assertSame('day_mismatch', $response->json('code'));
        // The day travels with the refusal so the page can name it in Arabic.
        $this->assertSame('sun', $response->json('day'));
    }

    public function test_a_makeup_may_be_held_on_another_day(): void
    {
        Sanctum::actingAs($this->teacher);

        // The point of a makeup is that it is not when the lecture normally is.
        $this->ask($this->makeup(now()->next('Monday')->toDateString()))->assertCreated();
    }

    public function test_a_date_outside_the_term_is_refused(): void
    {
        Sanctum::actingAs($this->teacher);
        $this->semester->update(['end_date' => now()->addWeek()->toDateString()]);

        $response = $this->ask($this->apology(now()->addMonths(2)->next('Sunday')->toDateString()))
            ->assertStatus(422);

        $this->assertSame('outside_semester', $response->json('code'));
        $this->assertSame($this->semester->fresh()->end_date->toDateString(), $response->json('end_date'));
    }

    public function test_the_same_request_is_not_stored_twice(): void
    {
        Sanctum::actingAs($this->teacher);
        $date = now()->next('Sunday')->toDateString();

        $this->ask($this->apology($date))->assertCreated();
        $response = $this->ask($this->apology($date))->assertStatus(422);

        $this->assertSame('duplicate', $response->json('code'));
        $this->assertSame(1, LectureRequest::query()->count(), 'the first request stands alone');
    }

    public function test_the_same_day_may_carry_an_apology_and_a_makeup(): void
    {
        Sanctum::actingAs($this->teacher);
        $date = now()->next('Sunday')->toDateString();

        // Two different things are being asked for; only a repeat of the same
        // one is a duplicate.
        $this->ask($this->apology($date))->assertCreated();
        $this->ask($this->makeup($date, '13:00', '14:00'))->assertCreated();

        $this->assertSame(2, LectureRequest::query()->count());
    }

    public function test_moving_a_waiting_request_into_the_past_is_refused(): void
    {
        Sanctum::actingAs($this->teacher);
        $this->ask($this->apology(now()->next('Sunday')->toDateString()))->assertCreated();
        $row = LectureRequest::query()->firstOrFail();

        // Editing was the way around every rule above: ask for a date that
        // passes, then quietly change it to one that does not.
        $response = $this->putJson("/api/instructor/lecture-requests/{$row->id}", [
            'requested_date' => now()->subWeek()->next('Sunday')->toDateString(),
            'note' => 'Moved',
        ])->assertStatus(422);

        $this->assertSame('requested_date_not_future', $response->json('code'));
        $this->assertSame(
            now()->next('Sunday')->toDateString(),
            $row->fresh()->requested_date->toDateString(),
            'the date that was accepted stands',
        );
    }

    public function test_a_lecture_somebody_else_teaches_is_not_found(): void
    {
        $otherInstructor = Instructor::query()
            ->where('user_id', '!=', $this->teacher->id)
            ->whereNotNull('user_id')
            ->first();
        if (! $otherInstructor) {
            $this->markTestSkipped('the seed holds only one instructor');
        }
        $otherUser = User::query()->findOrFail($otherInstructor->user_id);
        $theirLecture = $this->lectureFor($otherUser, 'mon');

        Sanctum::actingAs($this->teacher);

        $this->ask($this->apology(now()->next('Monday')->toDateString(), $theirLecture->id))
            ->assertStatus(404);
        $this->assertSame(0, LectureRequest::query()->count());
    }
}
