<?php

namespace Tests\Feature;

use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSectionInstructorsSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    protected function adminToken(): string
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            // The founding administrator is seeded from the environment, not
            // with the demo world's shared password.
            'password' => env('ADMIN_PASSWORD'),
        ]);
        $response->assertOk();

        return $response->json('token');
    }

    public function test_admin_can_sync_section_instructors_and_response_includes_instructors(): void
    {
        $token = $this->adminToken();
        $section = CourseSection::query()->firstOrFail();
        $instructorIds = Instructor::query()->take(2)->pluck('id')->values()->all();
        $this->assertNotEmpty($instructorIds);

        CourseSectionInstructor::query()->where('section_id', $section->id)->delete();

        $response = $this->postJson('/api/admin/sections/'.$section->id.'/instructors', [
            'instructor_ids' => $instructorIds,
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);

        $response->assertOk();
        $response->assertJsonPath('id', $section->id);
        $ids = collect($response->json('instructors'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing($instructorIds, $ids);

        $this->assertSame(
            count($instructorIds),
            CourseSectionInstructor::query()->where('section_id', $section->id)->count()
        );
    }
}
