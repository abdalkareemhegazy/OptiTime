<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use App\Services\ScheduleGenerateService;
use Database\Seeders\SampleUniversitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Getting a generated week as far as published.
 *
 * Generation and publication check different things, and the gap between them
 * is where a timetable goes to die. Publishing refuses a week in which anybody
 * teaches more hours than their contract allows. A week in which somebody
 * teaches fewer than their minimum is published and the shortfall reported:
 * a teacher's hours come from the sections they are assigned, not from where
 * the lectures are put, so no timetable can raise them — refusing the week for
 * it only kept every student without one.
 *
 * The seeded contracts came from each person's working week, which says how
 * much they could teach and nothing about how much there is to teach, so they
 * added up to far more teaching than the catalogue contains. Every generated
 * week was therefore unpublishable, and said so with a list of instructor ids.
 *
 * These go the whole way: generate, save, publish, and check the arithmetic
 * that makes it possible in the first place.
 */
class SchedulePublishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);
    }

    private function semesterId(): string
    {
        return (string) Semester::query()->where('is_active', true)->firstOrFail()->id;
    }

    /**
     * Weekly hours each instructor is actually given this term: their sections
     * of courses on offer, which are the only ones a timetable can place.
     */
    private function taughtHours(): array
    {
        $offered = CourseOffering::query()
            ->where('semester_id', $this->semesterId())
            ->where('is_active', true)
            ->pluck('course_id')
            ->map(fn ($id) => (string) $id)
            ->flip()
            ->all();

        $hours = [];
        foreach (CourseSectionInstructor::query()->with('section.course')->get() as $link) {
            $course = $link->section?->course;
            if ($course === null || ! isset($offered[(string) $course->id])) {
                continue;
            }
            $h = $link->section->section_type === 'lab'
                ? (int) ($course->lab_consumed_hours ?? $course->required_hours)
                : (int) ($course->room_consumed_hours ?? $course->required_hours);
            $hours[(string) $link->instructor_id] = ($hours[(string) $link->instructor_id] ?? 0) + max(1, $h);
        }

        return $hours;
    }

    /* ---- The arithmetic that has to hold ------------------------------------ */

    public function test_the_staff_are_not_contracted_for_teaching_that_does_not_exist(): void
    {
        $taught = $this->taughtHours();
        $available = array_sum($taught);
        $promised = (int) Instructor::query()->sum('min_work_hours_per_week');

        $this->assertLessThanOrEqual(
            $available,
            $promised,
            "the staff are contracted for {$promised} hours a week between them but there are only "
            ."{$available} hours of teaching, so no timetable can ever satisfy every contract",
        );
    }

    public function test_every_contract_fits_the_teaching_its_holder_was_given(): void
    {
        $taught = $this->taughtHours();

        foreach (Instructor::query()->with('user')->get() as $instructor) {
            $actual = $taught[(string) $instructor->id] ?? 0;
            $name = (string) ($instructor->user?->full_name ?? $instructor->id);

            $this->assertGreaterThanOrEqual(
                (int) $instructor->min_work_hours_per_week,
                $actual,
                "{$name} teaches {$actual}h but is contracted for at least {$instructor->min_work_hours_per_week}h",
            );
            $this->assertLessThanOrEqual(
                (int) $instructor->max_work_hours_per_week,
                $actual,
                "{$name} teaches {$actual}h but is contracted for at most {$instructor->max_work_hours_per_week}h",
            );
        }
    }

    public function test_somebody_with_nothing_to_teach_is_promised_nothing(): void
    {
        // Everybody the seeder hires is given sections, so the case has to be
        // built: an instructor with no teaching must not be held to a minimum
        // they were never given work for, or one idle colleague would make the
        // whole institution's timetable unpublishable.
        $user = new User([
            'role_id' => \App\Models\Role::query()->where('code', 'instructor')->value('id'),
            'department_id' => \App\Models\Department::query()->value('id'),
            'full_name' => 'د. بلا نصاب',
            'email' => 'idle.instructor@optitime.local',
            'is_active' => true,
        ]);
        $user->password_hash = \Illuminate\Support\Facades\Hash::make('irrelevant-for-this-test');
        $user->save();

        $idle = Instructor::query()->create([
            'user_id' => $user->id,
            'specialization_id' => \App\Models\Specialization::query()->value('id'),
            'min_work_hours_per_week' => 12,
            'max_work_hours_per_week' => 20,
        ]);

        $this->seed(\Database\Seeders\TeachingStaffSeeder::class);

        $this->assertSame(0, ($this->taughtHours()[(string) $idle->id] ?? 0));
        $this->assertSame(
            0,
            (int) $idle->fresh()->min_work_hours_per_week,
            'an instructor with no sections is still held to a minimum',
        );
    }

    /* ---- The whole way through ---------------------------------------------- */

    public function test_a_generated_week_can_be_saved_and_published(): void
    {
        $coordinator = User::query()->where('email', 'coordinator@optitime.local')->firstOrFail();
        Sanctum::actingAs($coordinator);

        $result = (new ScheduleGenerateService)->generate(
            'backtracking', $this->semesterId(), null, null, null, null, 7, null, null, null,
        );
        $this->assertTrue($result['success'], (string) ($result['reason'] ?? ''));

        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $this->semesterId(),
            'status' => 'draft',
        ]);

        $sessions = array_map(fn ($row) => [
            'room_id' => $row['room_id'],
            'section_instructor_id' => $row['section_instructor_id'],
            'course_offering_id' => $row['course_offering_id'],
            'day' => $row['day'],
            'start' => $row['start'],
            'end' => $row['end'],
        ], $result['sessions']);

        $this->putJson("/api/coordinator/schedules/{$plan->id}/sessions", ['sessions' => $sessions])
            ->assertOk();
        $this->assertSame(
            count($sessions),
            ScheduleSession::query()->where('schedule_plan_id', $plan->id)->count(),
        );

        // The step that was refused.
        $response = $this->putJson("/api/coordinator/schedules/{$plan->id}", ['status' => 'published']);
        $response->assertOk();

        $this->assertSame('published', (string) $plan->fresh()->status);
    }

    /** A generated week, saved as a draft plan, ready to publish. */
    private function savedWeek(): SemesterSchedulePlan
    {
        $result = (new ScheduleGenerateService)->generate(
            'backtracking', $this->semesterId(), null, null, null, null, 7, null, null, null,
        );
        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $this->semesterId(),
            'status' => 'draft',
        ]);
        $sessions = array_map(fn ($row) => [
            'room_id' => $row['room_id'],
            'section_instructor_id' => $row['section_instructor_id'],
            'course_offering_id' => $row['course_offering_id'],
            'day' => $row['day'],
            'start' => $row['start'],
            'end' => $row['end'],
        ], $result['sessions']);
        $this->putJson("/api/coordinator/schedules/{$plan->id}/sessions", ['sessions' => $sessions])->assertOk();

        return $plan;
    }

    public function test_publishing_still_refuses_a_week_that_overworks_somebody(): void
    {
        // The rule that is kept: nobody is published into more teaching than
        // their contract allows. Put one instructor on a maximum below what
        // they teach, and publication must refuse — and say which check did.
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());
        $plan = $this->savedWeek();

        $victim = CourseSectionInstructor::query()->value('instructor_id');
        Instructor::query()->whereKey($victim)->update([
            'min_work_hours_per_week' => 0,
            'max_work_hours_per_week' => 1,
        ]);

        $this->putJson("/api/coordinator/schedules/{$plan->id}", ['status' => 'published'])
            ->assertStatus(422)
            ->assertJsonPath('meta.hard_breakdown.instructor_max_weekly_load', 1);
        $this->assertNotSame('published', (string) $plan->fresh()->status);
    }

    public function test_somebody_below_their_minimum_does_not_hold_the_week_back(): void
    {
        // An impossible minimum used to make the institution's timetable
        // unpublishable. The timetable cannot give anybody more hours than
        // their sections carry, so the week is published and the screen names
        // the shortfall instead.
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());
        $plan = $this->savedWeek();

        $victim = CourseSectionInstructor::query()->value('instructor_id');
        Instructor::query()->whereKey($victim)->update(['min_work_hours_per_week' => 50]);

        $this->putJson("/api/coordinator/schedules/{$plan->id}", ['status' => 'published'])
            ->assertOk()
            ->assertJsonPath('status', 'published');
    }

    public function test_saving_a_draft_is_not_held_to_the_contracts(): void
    {
        // A draft is work in progress; only publication is a commitment.
        $coordinator = User::query()->where('email', 'coordinator@optitime.local')->firstOrFail();
        Sanctum::actingAs($coordinator);

        $victim = CourseSectionInstructor::query()->value('instructor_id');
        Instructor::query()->whereKey($victim)->update(['min_work_hours_per_week' => 90]);

        $result = (new ScheduleGenerateService)->generate(
            'backtracking', $this->semesterId(), null, null, null, null, 7, null, null, null,
        );
        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $this->semesterId(),
            'status' => 'draft',
        ]);
        $sessions = array_map(fn ($row) => [
            'room_id' => $row['room_id'],
            'section_instructor_id' => $row['section_instructor_id'],
            'course_offering_id' => $row['course_offering_id'],
            'day' => $row['day'],
            'start' => $row['start'],
            'end' => $row['end'],
        ], $result['sessions']);

        $this->putJson("/api/coordinator/schedules/{$plan->id}/sessions", ['sessions' => $sessions])
            ->assertOk();
    }
}
