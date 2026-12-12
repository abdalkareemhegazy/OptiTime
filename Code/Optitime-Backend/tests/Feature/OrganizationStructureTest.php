<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\ScheduleSetting;
use App\Models\Semester;
use App\Models\User;
use App\Services\ScheduleGenerateService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizationStructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail());
    }

    private function faculty(): Faculty
    {
        return Faculty::query()->orderBy('code')->firstOrFail();
    }

    public function test_the_list_reports_what_each_faculty_and_department_holds(): void
    {
        $faculty = collect($this->getJson('/api/admin/faculties')->assertOk()->json())->firstWhere('id', $this->faculty()->id);
        $department = collect($this->getJson('/api/admin/departments')->assertOk()->json())->first();

        $this->assertGreaterThan(0, $faculty['departments_count']);
        $this->assertSame($faculty['departments_count'], $faculty['active_departments_count']);
        $this->assertGreaterThan(0, $faculty['courses_count']);
        $this->assertGreaterThan(0, $faculty['members_count']);
        $this->assertGreaterThan(0, $department['courses_count']);
        $this->assertArrayHasKey('members_count', $department);
    }

    public function test_duplicate_codes_come_back_as_field_errors(): void
    {
        $faculty = $this->faculty();

        $this->postJson('/api/admin/faculties', [
            'code' => $faculty->code,
            'name_ar' => 'كلية مكررة',
            'name_en' => 'Duplicate faculty',
        ])->assertStatus(422)->assertJsonValidationErrors('code');

        // Its own code stays valid while editing it.
        $this->putJson('/api/admin/faculties/'.$faculty->id, ['code' => $faculty->code, 'name_en' => 'Renamed'])
            ->assertOk();
    }

    public function test_colour_and_icon_size_are_validated(): void
    {
        $payload = ['code' => 'art', 'name_ar' => 'فنون', 'name_en' => 'Arts'];

        $this->postJson('/api/admin/faculties', $payload + ['color' => 'blue'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('color');

        $this->postJson('/api/admin/faculties', $payload + ['icon_url' => str_repeat('a', 60001)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('icon_url');

        $this->postJson('/api/admin/faculties', $payload + ['studying_level' => 99])
            ->assertStatus(422)
            ->assertJsonValidationErrors('studying_level');
    }

    public function test_a_faculty_holding_courses_or_members_is_not_deleted(): void
    {
        $faculty = $this->faculty();

        $response = $this->deleteJson('/api/admin/faculties/'.$faculty->id)
            ->assertStatus(422)
            ->assertJson(['code' => 'has_dependents']);

        $this->assertGreaterThan(0, $response->json('courses_count'));
        $this->assertDatabaseHas('faculties', ['id' => $faculty->id]);
    }

    public function test_a_department_holding_courses_is_not_deleted(): void
    {
        $department = Department::query()->firstOrFail();

        $this->deleteJson('/api/admin/departments/'.$department->id)
            ->assertStatus(422)
            ->assertJson(['code' => 'has_dependents']);
        $this->assertDatabaseHas('departments', ['id' => $department->id]);
    }

    public function test_an_empty_faculty_goes_with_its_empty_departments(): void
    {
        $faculty = Faculty::query()->create([
            'code' => 'arts',
            'name_ar' => 'الآداب',
            'name_en' => 'Arts',
        ]);
        $department = Department::query()->create([
            'faculty_id' => $faculty->id,
            'code' => 'history',
            'name_ar' => 'التاريخ',
            'name_en' => 'History',
        ]);

        $this->deleteJson('/api/admin/faculties/'.$faculty->id)->assertOk();

        $this->assertDatabaseMissing('faculties', ['id' => $faculty->id]);
        $this->assertDatabaseMissing('departments', ['id' => $department->id]);
    }

    public function test_a_department_can_move_to_another_faculty(): void
    {
        $target = Faculty::query()->create(['code' => 'science', 'name_ar' => 'العلوم', 'name_en' => 'Science']);
        $department = Department::query()->firstOrFail();

        $this->putJson('/api/admin/departments/'.$department->id, ['faculty_id' => $target->id])->assertOk();

        $this->assertSame($target->id, $department->fresh()->faculty_id);
        // Its courses move with it.
        $this->assertGreaterThan(0, $target->courses()->count());
    }

    public function test_courses_of_a_switched_off_faculty_are_left_out_of_generation(): void
    {
        // One offering is enough to tell "planned" from "skipped".
        $keep = CourseOffering::query()->where('is_active', true)->firstOrFail();
        CourseOffering::query()->where('id', '!=', $keep->id)->update(['is_active' => false]);

        $service = app(ScheduleGenerateService::class);
        $semesterId = (string) Semester::query()->where('is_active', true)->value('id');
        $settingsId = (string) ScheduleSetting::query()->orderBy('created_at')->value('id');
        $run = fn () => $service->generate('backtracking', $semesterId, null, $settingsId, null, null, 42);

        $before = count($run()['sessions'] ?? []);
        $this->assertGreaterThan(0, $before);

        $facultyId = Course::query()
            ->whereKey($keep->course_id)
            ->with('department')
            ->firstOrFail()
            ->department
            ->faculty_id;
        Faculty::query()->whereKey($facultyId)->update(['is_active' => false]);

        $this->assertSame(0, count($run()['sessions'] ?? []));
    }
}
