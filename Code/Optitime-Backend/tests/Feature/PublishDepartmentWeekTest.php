<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\SemesterSchedulePlan;
use App\Models\Semester;
use App\Models\User;
use App\Services\ScheduleGenerateService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A week is built department by department, and published that way.
 *
 * Publishing used to measure a week against every section in the institution,
 * so a coordinator who generated Informatics and pressed Publish was told that
 * eighty sections of other departments had no lectures — and nothing could be
 * published until the whole university had been generated. A week is now judged
 * complete for the departments it contains, all of their sections.
 */
class PublishDepartmentWeekTest extends TestCase
{
    use RefreshDatabase;

    private string $semesterId;

    private string $departmentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        $this->semesterId = (string) Semester::query()->where('is_active', true)->value('id');
        $offering = CourseOffering::query()
            ->where('semester_id', $this->semesterId)
            ->where('is_active', true)
            ->with('course')
            ->firstOrFail();
        $this->departmentId = (string) $offering->course->department_id;
    }

    /** @return list<array<string, string>> one department's generated week, as the board sends it */
    private function departmentWeek(): array
    {
        $result = (new ScheduleGenerateService)->generate(
            'backtracking',
            $this->semesterId,
            null,
            null,
            null,
            null,
            4242,
            null,
            null,
            ['department_id' => $this->departmentId],
        );
        $this->assertTrue($result['success'], (string) ($result['reason'] ?? 'generation failed'));

        return array_map(fn (array $session): array => [
            'day' => $session['day'],
            'start' => $session['start'],
            'end' => $session['end'],
            'room_id' => $session['room_id'],
            'section_instructor_id' => $session['section_instructor_id'],
            'course_offering_id' => $session['course_offering_id'],
        ], $result['sessions']);
    }

    private function planWith(array $sessions): string
    {
        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $this->semesterId,
            'status' => 'draft',
        ]);
        $this->putJson("/api/coordinator/schedules/{$plan->id}/sessions", ['sessions' => $sessions])
            ->assertOk();

        return (string) $plan->id;
    }

    public function test_a_whole_department_is_published_without_waiting_for_the_others(): void
    {
        $week = $this->departmentWeek();
        $this->assertNotEmpty($week);

        $planId = $this->planWith($week);

        $this->putJson("/api/coordinator/schedules/{$planId}", ['status' => 'published'])
            ->assertOk()
            ->assertJsonPath('status', 'published');
    }

    public function test_half_a_department_is_not_published(): void
    {
        $week = $this->departmentWeek();
        $this->assertGreaterThan(1, count($week), 'the department needs more than one lecture for this');

        $planId = $this->planWith(array_slice($week, 0, intdiv(count($week), 2)));

        $response = $this->putJson("/api/coordinator/schedules/{$planId}", ['status' => 'published']);

        $response->assertStatus(422);
        $this->assertGreaterThan(0, (int) $response->json('meta.hard_breakdown.required_sessions'));
        $this->assertSame('draft', (string) SemesterSchedulePlan::query()->findOrFail($planId)->status);
    }

    public function test_an_empty_week_is_not_published(): void
    {
        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $this->semesterId,
            'status' => 'draft',
        ]);

        $this->putJson("/api/coordinator/schedules/{$plan->id}", ['status' => 'published'])
            ->assertStatus(422);
    }
}
