<?php

namespace Tests\Feature\Scheduling;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\ScheduleGenerationJob;
use App\Models\SchedulingConstraint;
use App\Models\Semester;
use App\Models\User;
use App\Scheduling\Placement;
use App\Scheduling\PlacementEvent;
use App\Scheduling\ScopedConstraints;
use App\Scheduling\ScopedRuleCatalogue;
use App\Scheduling\TimeUtil;
use App\Services\Scheduling\ScopedConstraintStore;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Rules that belong to one thing: a teacher who gives at most four hours a
 * day, a room closed on Thursday afternoons, a department that would rather
 * teach in the morning.
 */
class ScopedConstraintsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    protected function adminToken(): string
    {
        return $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            'password' => env('ADMIN_PASSWORD'),
        ])->assertOk()->json('token');
    }

    /** One lecture, so the rules have something to be about. */
    private function event(int $index, string $instructorId, string $courseId = 'course-1', ?string $departmentId = null, ?string $facultyId = null): PlacementEvent
    {
        return new PlacementEvent(
            index: $index,
            rowId: null,
            courseId: $courseId,
            courseSectionId: 'section-'.$index,
            instructorId: $instructorId,
            courseOfferingId: 'offering-1',
            sectionInstructorId: 'csi-'.$index,
            enrollment: 20,
            requiresLab: false,
            courseCode: 'CE101',
            courseName: 'Course',
            departmentId: $departmentId,
            facultyId: $facultyId,
        );
    }

    private function at(string $day, string $start, string $end, string $roomId = 'room-1'): Placement
    {
        [$sh, $sm] = array_map('intval', explode(':', $start));
        [$eh, $em] = array_map('intval', explode(':', $end));

        return new Placement($day, $sh * 60 + $sm, $eh * 60 + $em, $roomId);
    }

    public function test_a_teacher_may_be_held_to_a_maximum_of_hours_a_day(): void
    {
        $rules = ScopedConstraints::fromRows([[
            'scope_type' => 'instructor',
            'scope_id' => 'teacher-a',
            'rule_key' => 'max_daily_hours',
            'value' => ['hours' => 4],
            'is_hard' => true,
            'weight' => 1,
        ]]);

        $events = [
            0 => $this->event(0, 'teacher-a'),
            1 => $this->event(1, 'teacher-a'),
            2 => $this->event(2, 'teacher-b'),
        ];

        // Four hours exactly is not over the line.
        $within = $rules->breaches([
            0 => $this->at('sunday', '08:00', '10:00'),
            1 => $this->at('sunday', '10:00', '12:00'),
        ], $events);
        $this->assertSame([], $within);

        // Five is, and the rule says nothing about the other teacher.
        $over = $rules->breaches([
            0 => $this->at('sunday', '08:00', '11:00'),
            1 => $this->at('sunday', '11:00', '13:00'),
            2 => $this->at('sunday', '08:00', '16:00'),
        ], $events);
        $this->assertCount(1, $over);
        $this->assertSame('max_daily_hours', $over[0]['rule']);
        $this->assertTrue($over[0]['hard']);
        $this->assertSame([0, 1], $over[0]['indexes']);
    }

    public function test_a_short_break_does_not_end_a_stretch_of_teaching(): void
    {
        $rules = ScopedConstraints::fromRows([[
            'scope_type' => 'instructor',
            'scope_id' => 'teacher-a',
            'rule_key' => 'max_consecutive_hours',
            'value' => ['hours' => 3],
            'is_hard' => true,
            'weight' => 1,
        ]]);

        $events = [0 => $this->event(0, 'teacher-a'), 1 => $this->event(1, 'teacher-a')];

        // Ten minutes between them is not a rest: four hours together.
        $together = $rules->breaches([
            0 => $this->at('sunday', '08:00', '10:00'),
            1 => $this->at('sunday', '10:10', '12:10'),
        ], $events);
        $this->assertCount(1, $together);

        // An hour apart is two separate stretches of two hours each.
        $apart = $rules->breaches([
            0 => $this->at('sunday', '08:00', '10:00'),
            1 => $this->at('sunday', '11:00', '13:00'),
        ], $events);
        $this->assertSame([], $apart);
    }

    public function test_a_room_can_be_closed_for_a_window(): void
    {
        $rules = ScopedConstraints::fromRows([[
            'scope_type' => 'room',
            'scope_id' => 'lab-1',
            'rule_key' => 'no_classes_window',
            'value' => ['day' => 'thursday', 'start' => '12:00', 'end' => '16:00'],
            'is_hard' => true,
            'weight' => 1,
        ]]);

        $events = [0 => $this->event(0, 'teacher-a'), 1 => $this->event(1, 'teacher-a')];

        $inside = $rules->breaches([0 => $this->at('thursday', '13:00', '15:00', 'lab-1')], $events);
        $this->assertCount(1, $inside);

        // Another room, another day, and a lecture that ends as it opens.
        $clear = $rules->breaches([
            0 => $this->at('thursday', '13:00', '15:00', 'lab-2'),
            1 => $this->at('thursday', '10:00', '12:00', 'lab-1'),
        ], $events);
        $this->assertSame([], $clear);

        $otherDay = $rules->breaches([0 => $this->at('sunday', '13:00', '15:00', 'lab-1')], $events);
        $this->assertSame([], $otherDay);
    }

    public function test_a_window_with_no_day_closes_every_day(): void
    {
        $rules = ScopedConstraints::fromRows([[
            'scope_type' => 'global',
            'scope_id' => null,
            'rule_key' => 'no_classes_window',
            'value' => ['day' => '', 'start' => '13:00', 'end' => '14:00'],
            'is_hard' => false,
            'weight' => 3,
        ]]);

        $events = [0 => $this->event(0, 'teacher-a'), 1 => $this->event(1, 'teacher-b')];
        $breaches = $rules->breaches([
            0 => $this->at('sunday', '13:30', '15:00'),
            1 => $this->at('wednesday', '12:00', '13:30'),
        ], $events);

        $this->assertCount(2, $breaches);
        // A wish, not a wall, and worth what its weight says.
        $this->assertFalse($breaches[0]['hard']);
        $this->assertSame(3, $breaches[0]['weight']);
    }

    public function test_a_rule_about_a_department_or_a_college_reaches_its_courses(): void
    {
        $rules = ScopedConstraints::fromRows([
            [
                'scope_type' => 'department',
                'scope_id' => 'dept-1',
                'rule_key' => 'preferred_days',
                'value' => ['days' => ['sunday', 'monday']],
                'is_hard' => true,
                'weight' => 1,
            ],
            [
                'scope_type' => 'faculty',
                'scope_id' => 'fac-1',
                'rule_key' => 'max_weekly_days',
                'value' => ['days_count' => 2],
                'is_hard' => true,
                'weight' => 1,
            ],
        ]);

        $events = [
            0 => $this->event(0, 'teacher-a', 'course-1', 'dept-1', 'fac-1'),
            1 => $this->event(1, 'teacher-b', 'course-2', 'dept-1', 'fac-1'),
            2 => $this->event(2, 'teacher-c', 'course-3', 'dept-2', 'fac-2'),
        ];

        $breaches = $rules->breaches([
            0 => $this->at('sunday', '08:00', '10:00'),
            1 => $this->at('wednesday', '08:00', '10:00'),
            2 => $this->at('thursday', '08:00', '10:00'),
        ], $events);

        $keys = array_column($breaches, 'rule');
        // The Wednesday lecture is outside the department's preferred days.
        $this->assertContains('preferred_days', $keys);
        // And the college's two lectures sit on two days, which is allowed.
        $this->assertNotContains('max_weekly_days', $keys);
    }

    public function test_a_rule_that_names_no_thing_is_about_nobody(): void
    {
        $rules = ScopedConstraints::fromRows([[
            'scope_type' => 'instructor',
            'scope_id' => null,
            'rule_key' => 'max_daily_hours',
            'value' => ['hours' => 1],
            'is_hard' => true,
            'weight' => 1,
        ]]);

        $breaches = $rules->breaches(
            [0 => $this->at('sunday', '08:00', '16:00')],
            [0 => $this->event(0, 'teacher-a')],
        );

        // Widening it to everybody would be a rule nobody wrote.
        $this->assertSame([], $breaches);
    }

    public function test_half_written_rules_are_dropped_rather_than_obeyed(): void
    {
        $rules = ScopedConstraints::fromRows([
            ['scope_type' => 'global', 'scope_id' => null, 'rule_key' => 'max_daily_hours', 'value' => ['hours' => 0], 'is_hard' => true, 'weight' => 1],
            ['scope_type' => 'global', 'scope_id' => null, 'rule_key' => 'no_classes_window', 'value' => ['start' => '14:00', 'end' => '12:00'], 'is_hard' => true, 'weight' => 1],
            ['scope_type' => 'global', 'scope_id' => null, 'rule_key' => 'not_a_rule', 'value' => [], 'is_hard' => true, 'weight' => 1],
        ]);

        $this->assertTrue($rules->isEmpty());
    }

    public function test_the_screen_saves_and_reads_back_a_list_of_rules(): void
    {
        $token = $this->adminToken();
        $room = Room::query()->firstOrFail();
        $instructor = Instructor::query()->firstOrFail();

        $saved = $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/api/admin/scheduling-constraints', ['rules' => [
                [
                    'scope_type' => 'instructor',
                    'scope_id' => (string) $instructor->id,
                    'rule_key' => 'max_daily_hours',
                    'value' => ['hours' => 4],
                    'is_hard' => true,
                    'weight' => 1,
                    'is_active' => true,
                ],
                [
                    'scope_type' => 'room',
                    'scope_id' => (string) $room->id,
                    'rule_key' => 'no_classes_window',
                    'value' => ['day' => 'thu', 'start' => '12:00', 'end' => '16:00'],
                    'is_hard' => false,
                    'weight' => 5,
                    'is_active' => true,
                ],
            ]])->assertOk();

        $this->assertCount(2, $saved->json('rules'));
        // The room's name comes back with the rule, so the screen need not
        // fetch every room to show what a rule is about.
        $byKey = collect($saved->json('rules'))->keyBy('rule_key');
        $this->assertNotSame('', $byKey['no_classes_window']['scope_name']);
        $this->assertFalse($byKey['no_classes_window']['orphaned']);
        // Days are stored the way the scheduler spells them.
        $this->assertSame('thursday', $byKey['no_classes_window']['value']['day']);

        // Saving again with one row keeps that row's id and drops the other.
        $keep = collect($saved->json('rules'))->firstWhere('rule_key', 'max_daily_hours');
        $second = $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/api/admin/scheduling-constraints', ['rules' => [$keep]])
            ->assertOk();

        $this->assertCount(1, $second->json('rules'));
        $this->assertSame($keep['id'], $second->json('rules.0.id'));
        $this->assertSame(1, SchedulingConstraint::query()->count());
    }

    public function test_a_rule_about_something_that_does_not_exist_is_refused(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->putJson('/api/admin/scheduling-constraints', ['rules' => [[
                'scope_type' => 'instructor',
                'scope_id' => '11111111-2222-3333-4444-555555555555',
                'rule_key' => 'max_daily_hours',
                'value' => ['hours' => 4],
            ]]])
            ->assertStatus(422)
            ->assertJsonPath('code', 'GEN_VALIDATION_FAILED');

        $this->assertSame(0, SchedulingConstraint::query()->count());
    }

    public function test_a_rule_may_not_be_attached_to_a_thing_it_makes_no_sense_for(): void
    {
        $room = Room::query()->firstOrFail();

        // "Preferred days" is about who teaches, not about a room.
        $this->assertFalse(ScopedRuleCatalogue::allowsScope('preferred_days', 'room'));

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->putJson('/api/admin/scheduling-constraints', ['rules' => [[
                'scope_type' => 'room',
                'scope_id' => (string) $room->id,
                'rule_key' => 'preferred_days',
                'value' => ['days' => ['sunday']],
            ]]])
            ->assertStatus(422);
    }

    /**
     * The whole way through: a rule written on the screen changes where the
     * generator is willing to put a lecture.
     */
    public function test_the_generator_keeps_out_of_a_closed_window(): void
    {
        $coordinator = User::query()->where('email', 'coordinator@optitime.local')->firstOrFail();
        Sanctum::actingAs($coordinator);

        // The first hour is closed for everybody, so nothing may start in it.
        SchedulingConstraint::query()->create([
            'scope_type' => 'global',
            'scope_id' => null,
            'rule_key' => 'no_classes_window',
            'value' => ['day' => '', 'start' => '08:00', 'end' => '09:00'],
            'is_hard' => true,
            'weight' => 1,
            'is_active' => true,
        ]);

        $semesterId = (string) Semester::query()->value('id');
        $csi = CourseSectionInstructor::query()
            ->whereHas('section', fn ($q) => $q->where('section_type', 'room'))
            ->with('section')
            ->firstOrFail();
        $offering = CourseOffering::query()
            ->where('course_id', $csi->section->course_id)
            ->where('semester_id', $semesterId)
            ->firstOrFail();

        $this->postJson('/api/schedule/generate', [
            'algorithm' => 'backtracking',
            'semester_id' => $semesterId,
            'seed' => 7,
            'baseDraft' => ['sessions' => [[
                'course_offering_id' => $offering->id,
                'section_instructor_id' => $csi->id,
            ]]],
        ])->assertStatus(202);

        $this->artisan('schedule-generation:process --limit=1')->assertExitCode(0);

        $job = ScheduleGenerationJob::query()->latest('created_at')->firstOrFail();
        $result = (array) $job->result_payload;
        $this->assertTrue(
            (bool) ($result['success'] ?? false),
            'the week could still be built: '.json_encode($result['meta'] ?? $result, JSON_UNESCAPED_UNICODE),
        );

        $sessions = (array) ($result['sessions'] ?? []);
        $this->assertNotEmpty($sessions);
        foreach ($sessions as $session) {
            $this->assertGreaterThanOrEqual(
                9 * 60,
                TimeUtil::toMinutes((string) ($session['start'] ?? '00:00')),
                'nothing may be placed inside the closed hour',
            );
        }
    }

    public function test_only_the_active_rules_reach_the_solver(): void
    {
        $instructor = Instructor::query()->firstOrFail();
        SchedulingConstraint::query()->create([
            'scope_type' => 'instructor',
            'scope_id' => (string) $instructor->id,
            'rule_key' => 'max_daily_hours',
            'value' => ['hours' => 4, 'minutes' => 240],
            'is_hard' => true,
            'weight' => 1,
            'is_active' => false,
        ]);

        $this->assertTrue(ScopedConstraintStore::active()->isEmpty());

        SchedulingConstraint::query()->update(['is_active' => true]);
        $this->assertFalse(ScopedConstraintStore::active()->isEmpty());
    }
}
