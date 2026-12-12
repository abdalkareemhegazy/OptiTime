<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\CoordinatorAccountSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The account that builds the timetable.
 *
 * An installation seeded with only an administrator can be set up but not run:
 * generating, editing and publishing a timetable, reviewing apologies and
 * make-ups, and keeping the rooms, courses, sections and equipment all sit with
 * the coordinator, and the administrator deliberately holds none of it.
 */
class CoordinatorAccountTest extends TestCase
{
    use RefreshDatabase;

    private function coordinator(): User
    {
        return User::query()->where('email', 'coordinator@optitime.local')->firstOrFail();
    }

    public function test_a_clean_seed_creates_it_alongside_the_administrator(): void
    {
        $this->seed(DatabaseSeeder::class);

        $coordinator = $this->coordinator();
        $this->assertSame('coordinator', $coordinator->role->code);
        $this->assertTrue($coordinator->is_active);
        // Arabic first, with the English name beside it.
        $this->assertSame('منسق الجداول والموارد', $coordinator->full_name);
        $this->assertSame('Schedule and Resource Coordinator', $coordinator->name_en);
        $this->assertNotNull($coordinator->settings, 'the account has its notification settings row');
    }

    public function test_it_is_an_ordinary_account_the_administrator_can_replace(): void
    {
        $this->seed(DatabaseSeeder::class);
        $coordinator = $this->coordinator();

        // Unlike the founding administrator, the post changes hands.
        $this->assertFalse($coordinator->is_protected);

        Sanctum::actingAs(User::query()->where('email', 'admin@optitime.local')->firstOrFail());
        $this->deleteJson('/api/admin/users/'.$coordinator->id)->assertOk();
        $this->assertNull(User::query()->find($coordinator->id));
    }

    public function test_the_seeder_uses_the_password_it_is_given(): void
    {
        $this->seed(DatabaseSeeder::class);

        // No default password lives in the seeder: left alone it generates a
        // random one, and this sign-in would fail.
        $this->postJson('/api/auth/login', [
            'email' => 'coordinator@optitime.local',
            'password' => env('COORDINATOR_PASSWORD'),
        ])->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/auth/login', [
            'email' => 'coordinator@optitime.local',
            'password' => 'not-the-password',
        ])->assertStatus(401)->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');
    }

    public function test_seeding_twice_leaves_it_alone(): void
    {
        $this->seed(DatabaseSeeder::class);
        $before = $this->coordinator();

        $this->seed(CoordinatorAccountSeeder::class);

        $after = $this->coordinator();
        $this->assertSame((string) $before->id, (string) $after->id);
        $this->assertSame($before->password_hash, $after->password_hash);
        $this->assertSame(
            1,
            User::query()->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))->count(),
        );
    }

    /* ---- What the post can and cannot reach --------------------------------- */

    public function test_it_holds_exactly_the_coordinator_grant(): void
    {
        $this->seed(DatabaseSeeder::class);
        $coordinator = $this->coordinator();

        foreach (RbacSeeder::GRANTS['coordinator'] as $code) {
            $this->assertTrue($coordinator->canPermission($code), "the coordinator should hold {$code}");
        }
        $rest = array_diff(RbacSeeder::codes(), RbacSeeder::GRANTS['coordinator']);
        foreach ($rest as $code) {
            $this->assertFalse($coordinator->canPermission($code), "the coordinator should not hold {$code}");
        }
    }

    public function test_it_can_reach_every_screen_its_own_home_page_reads(): void
    {
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs($this->coordinator());

        // Exactly what the coordinator dashboard fetches. A refusal on any of
        // them is a panel that silently reads as "nothing here".
        foreach ([
            '/api/coordinator/schedule-board-context',
            '/api/admin/semesters',
            '/api/admin/rooms',
            '/api/admin/resources',
            '/api/admin/courses',
            '/api/admin/sections',
            '/api/coordinator/lecture-requests',
            '/api/coordinator/schedules',
        ] as $path) {
            $this->getJson($path)->assertOk();
        }
    }

    public function test_it_is_the_only_role_that_can_build_a_timetable(): void
    {
        $this->seed(TestingSeeder::class);

        $admin = User::query()->where('email', 'admin@optitime.local')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->getJson('/api/coordinator/schedules')->assertForbidden();

        Sanctum::actingAs($this->coordinator());
        $this->getJson('/api/coordinator/schedules')->assertOk();
    }

    public function test_it_cannot_reach_the_screens_that_are_not_its_job(): void
    {
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs($this->coordinator());

        foreach ([
            '/api/admin/users',                                  // staffing is the administrator's
            '/api/admin/roles',                                  // and so are permissions
            '/api/admin/audit-logs',
            '/api/exams/sessions',                               // the exams office's
            '/api/management/reports/classroom-occupancy',       // management's
            '/api/instructor/weekly-schedule',                   // answers for a record it has no row in
            '/api/student/grades',
        ] as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_the_demo_seeder_adds_no_second_coordinator(): void
    {
        $this->seed(TestingSeeder::class);

        $this->assertSame(
            1,
            User::query()->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))->count(),
            'the demo data must not add a second coordinator',
        );
    }

    public function test_a_replacement_coordinator_works_the_same(): void
    {
        $this->seed(TestingSeeder::class);
        $admin = User::query()->where('email', 'admin@optitime.local')->firstOrFail();
        Sanctum::actingAs($admin);

        // The post changing hands: an administrator makes the new one.
        $this->postJson('/api/admin/users', [
            'full_name' => 'New Coordinator',
            'email' => 'new-coordinator@optitime.local',
            'password' => 'a-fine-password-1',
            'role_id' => Role::query()->where('code', 'coordinator')->value('id'),
        ])->assertCreated();

        $replacement = User::query()->where('email', 'new-coordinator@optitime.local')->firstOrFail();
        Sanctum::actingAs($replacement);
        $this->getJson('/api/coordinator/schedules')->assertOk();
        $this->getJson('/api/coordinator/lecture-requests')->assertOk();
    }
}
