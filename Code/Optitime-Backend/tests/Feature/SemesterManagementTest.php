<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SemesterManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail());
    }

    private function newSemester(array $overrides = []): array
    {
        return $this->postJson('/api/admin/semesters', array_merge([
            'code' => '2027-s1',
            'name' => 'Spring 2027',
            'academic_year' => '2026/2027',
            'start_date' => '2027-02-01',
            'end_date' => '2027-06-30',
            'is_active' => false,
        ], $overrides))->assertCreated()->json();
    }

    public function test_the_list_reports_what_each_semester_holds(): void
    {
        $current = Semester::query()->where('is_active', true)->firstOrFail();

        $row = collect($this->getJson('/api/admin/semesters')->assertOk()->json())
            ->firstWhere('id', $current->id);

        $this->assertSame(CourseOffering::query()->where('semester_id', $current->id)->count(), $row['offerings_count']);
        $this->assertSame(SemesterSchedulePlan::query()->where('semester_id', $current->id)->count(), $row['plans_count']);
        $this->assertArrayHasKey('lectures_count', $row);
        $this->assertArrayHasKey('graded_count', $row);
        $this->assertTrue($row['is_active']);
        $this->assertSame([], $row['overlaps']);
    }

    public function test_only_one_semester_is_ever_current(): void
    {
        $first = Semester::query()->where('is_active', true)->firstOrFail();
        $second = $this->newSemester(['is_active' => true]);

        $this->assertTrue($second['is_active']);
        $this->assertFalse((bool) Semester::query()->findOrFail($first->id)->is_active);
        $this->assertSame(1, Semester::query()->where('is_active', true)->count());

        // And the same holds when an existing one is switched on.
        $this->postJson("/api/admin/semesters/{$first->id}/current")
            ->assertOk()
            ->assertJsonPath('switched_off', 1)
            ->assertJsonPath('semester.is_active', true);

        $this->assertSame(1, Semester::query()->where('is_active', true)->count());
        $this->assertTrue((bool) Semester::query()->findOrFail($first->id)->is_active);
    }

    public function test_switching_one_on_through_an_update_switches_the_others_off(): void
    {
        $first = Semester::query()->where('is_active', true)->firstOrFail();
        $second = $this->newSemester();

        $this->putJson("/api/admin/semesters/{$second['id']}", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('is_active', true);

        $this->assertFalse((bool) Semester::query()->findOrFail($first->id)->is_active);
        $this->assertSame(1, Semester::query()->where('is_active', true)->count());
    }

    public function test_the_current_semester_is_not_deleted(): void
    {
        $current = Semester::query()->where('is_active', true)->firstOrFail();

        $this->deleteJson("/api/admin/semesters/{$current->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'is_current');

        $this->assertDatabaseHas('semesters', ['id' => $current->id]);
    }

    public function test_a_semester_holding_offerings_or_timetables_is_not_deleted(): void
    {
        $row = $this->newSemester();
        $courseId = \App\Models\Course::query()->value('id');
        CourseOffering::query()->create(['course_id' => $courseId, 'semester_id' => $row['id'], 'is_active' => true]);

        $this->deleteJson("/api/admin/semesters/{$row['id']}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('offerings_count', 1);

        $this->assertDatabaseHas('semesters', ['id' => $row['id']]);

        // A timetable counts too, even an empty draft.
        CourseOffering::query()->where('semester_id', $row['id'])->delete();
        SemesterSchedulePlan::query()->create(['semester_id' => $row['id'], 'status' => 'draft']);

        $this->deleteJson("/api/admin/semesters/{$row['id']}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('plans_count', 1);
    }

    public function test_an_empty_semester_that_is_not_current_is_deleted(): void
    {
        $row = $this->newSemester(['code' => 'empty-term']);

        $this->deleteJson("/api/admin/semesters/{$row['id']}")->assertOk();

        $this->assertDatabaseMissing('semesters', ['id' => $row['id']]);
    }

    public function test_the_code_is_unique_whatever_its_case(): void
    {
        $existing = Semester::query()->firstOrFail();

        $this->postJson('/api/admin/semesters', [
            'code' => strtoupper($existing->code),
            'name' => 'Duplicate',
            'academic_year' => '2026/2027',
            'start_date' => '2027-02-01',
            'end_date' => '2027-06-30',
        ])->assertStatus(422)->assertJsonValidationErrors('code');

        // Its own code is not a duplicate of itself.
        $this->putJson("/api/admin/semesters/{$existing->id}", ['code' => $existing->code])->assertOk();
    }

    public function test_the_term_has_to_make_sense(): void
    {
        $this->postJson('/api/admin/semesters', [
            'code' => 'backwards',
            'name' => 'Backwards',
            'academic_year' => '2026/2027',
            'start_date' => '2027-06-30',
            'end_date' => '2027-02-01',
        ])->assertStatus(422)->assertJsonValidationErrors('end_date');

        $this->postJson('/api/admin/semesters', [
            'code' => 'endless',
            'name' => 'Endless',
            'academic_year' => '2026/2027',
            'start_date' => '2027-02-01',
            'end_date' => '2035-02-01',
        ])->assertStatus(422)->assertJsonValidationErrors('end_date');

        // A partial update cannot invert a stored term either.
        $row = $this->newSemester(['code' => 'partial']);
        $this->putJson("/api/admin/semesters/{$row['id']}", ['end_date' => '2026-01-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('end_date');
    }

    public function test_terms_that_cover_the_same_days_are_reported(): void
    {
        $current = Semester::query()->where('is_active', true)->firstOrFail();
        $overlapping = $this->newSemester([
            'code' => 'overlap',
            'start_date' => $current->start_date->toDateString(),
            'end_date' => $current->end_date->toDateString(),
        ]);

        $rows = collect($this->getJson('/api/admin/semesters')->assertOk()->json());

        $this->assertContains($current->id, $rows->firstWhere('id', $overlapping['id'])['overlaps']);
        $this->assertContains($overlapping['id'], $rows->firstWhere('id', $current->id)['overlaps']);
    }
}
