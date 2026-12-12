<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SampleUniversitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Everything the timetable board reads before it will believe a week is sound.
 *
 * The board checks each generated lecture against lists it fetches separately:
 * the rooms, the courses and their sections, and the teaching roster. A refused
 * list comes back empty, and an empty list makes every lookup miss — so when
 * `/admin/instructors` was closed to the coordinator, every single lecture in a
 * clean generated week was reported as a conflict. The cause was a permission,
 * not the scheduler, and these hold that door open.
 *
 * The other half matters just as much: reading the roster must not quietly turn
 * into reading the account directory.
 */
class CoordinatorBoardAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());
    }

    public function test_the_coordinator_can_read_everything_the_board_validates_against(): void
    {
        foreach ([
            '/api/admin/instructors',
            '/api/admin/rooms',
            '/api/admin/courses',
            '/api/admin/semesters',
            '/api/admin/faculties',
            '/api/admin/departments',
            '/api/admin/specializations',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertOk();
        }
    }

    public function test_the_roster_arrives_with_somebody_in_it(): void
    {
        // An empty list is what a refusal looks like to the board, so "200 OK"
        // on its own would not have caught the fault this test exists for.
        $rows = $this->getJson('/api/admin/instructors')->assertOk()->json();

        $this->assertNotEmpty($rows);
        $this->assertSame(\App\Models\Instructor::query()->count(), count($rows));
    }

    public function test_reading_the_roster_is_not_reading_the_account_directory(): void
    {
        // The coordinator schedules teachers; they do not administer accounts,
        // and students' records are none of their business.
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/students')->assertForbidden();
    }

    public function test_the_coordinator_cannot_change_the_structure_they_can_read(): void
    {
        $this->postJson('/api/admin/faculties', [
            'code' => 'new',
            'name_ar' => 'كلية',
            'name_en' => 'Faculty',
            'graduation_hours' => 120,
            'studying_level' => 'bachelor',
            'color' => '#123456',
        ])->assertForbidden();

        $this->postJson('/api/admin/instructors', [
            'full_name' => 'د. اختبار',
            'email' => 'test@optitime.local',
        ])->assertForbidden();
    }

    public function test_the_roster_permission_is_its_own_thing(): void
    {
        $this->assertContains('instructors.view', RbacSeeder::codes());

        // Granted to the two roles that need it, and to nobody else.
        $this->assertContains('instructors.view', RbacSeeder::GRANTS['admin']);
        $this->assertContains('instructors.view', RbacSeeder::GRANTS['coordinator']);
        $this->assertNotContains('instructors.view', RbacSeeder::GRANTS['student']);
        $this->assertNotContains('instructors.view', RbacSeeder::GRANTS['instructor']);

        // And it is not a second name for users.view.
        $this->assertNotContains('users.view', RbacSeeder::GRANTS['coordinator']);
    }
}
