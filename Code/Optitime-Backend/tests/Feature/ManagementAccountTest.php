<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ManagementAccountSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The account senior management reads the institution through.
 *
 * Its defining property is that it changes nothing: every permission it holds
 * is a read. Somebody has to be able to see how hard the rooms and the staff
 * are being worked without also being able to move a lecture, and a post that
 * could do both would make the separation meaningless.
 */
class ManagementAccountTest extends TestCase
{
    use RefreshDatabase;

    private function management(): User
    {
        return User::query()->where('email', 'management@optitime.local')->firstOrFail();
    }

    public function test_a_clean_seed_creates_the_three_staff_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, User::query()->count());
        $this->assertSame(
            ['admin', 'coordinator', 'executive'],
            User::query()->with('role')->get()->pluck('role.code')->sort()->values()->all(),
        );

        $row = $this->management();
        $this->assertTrue($row->is_active);
        $this->assertFalse($row->is_protected, 'the post changes hands');
        // Arabic first, with the English name beside it.
        $this->assertSame('الإدارة العليا', $row->full_name);
        $this->assertSame('Senior Management', $row->name_en);
        $this->assertNotNull($row->settings);
    }

    public function test_the_seeder_uses_the_password_it_is_given(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/auth/login', [
            'email' => 'management@optitime.local',
            'password' => env('MANAGEMENT_PASSWORD'),
        ])->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/auth/login', [
            'email' => 'management@optitime.local',
            'password' => 'not-the-password',
        ])->assertStatus(401)->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');
    }

    public function test_seeding_twice_leaves_it_alone(): void
    {
        $this->seed(DatabaseSeeder::class);
        $before = $this->management();

        $this->seed(ManagementAccountSeeder::class);

        $after = $this->management();
        $this->assertSame((string) $before->id, (string) $after->id);
        $this->assertSame($before->password_hash, $after->password_hash);
    }

    public function test_it_holds_exactly_the_management_grant(): void
    {
        $this->seed(DatabaseSeeder::class);
        $row = $this->management();

        foreach (RbacSeeder::GRANTS['executive'] as $code) {
            $this->assertTrue($row->canPermission($code), "management should hold {$code}");
        }
        foreach (array_diff(RbacSeeder::codes(), RbacSeeder::GRANTS['executive']) as $code) {
            $this->assertFalse($row->canPermission($code), "management should not hold {$code}");
        }
    }

    /**
     * The whole point of the post: it can look at everything it is shown and
     * change none of it.
     */
    public function test_every_permission_it_holds_is_a_read(): void
    {
        $this->seed(DatabaseSeeder::class);

        $writes = Permission::query()
            ->whereIn('action', ['create', 'update', 'delete', 'publish', 'generate'])
            ->pluck('code')
            ->all();

        $held = RbacSeeder::GRANTS['executive'];
        $writing = array_values(array_intersect($held, $writes));

        // `profile.update` and `notifications.update` are the account's own
        // settings, not the institution's records.
        $ownAccount = ['profile.update', 'notifications.update'];
        $this->assertSame(
            [],
            array_values(array_diff($writing, $ownAccount)),
            'senior management holds a permission that changes the institution: '
            .implode(', ', array_diff($writing, $ownAccount)),
        );
    }

    public function test_it_can_reach_every_reading_its_screens_take(): void
    {
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs($this->management());

        foreach ([
            '/api/management/reports/overview',
            '/api/management/semesters',
            '/api/management/reports/classroom-occupancy',
            '/api/management/reports/lab-utilization',
            '/api/management/reports/study-hours-distribution',
            '/api/management/reports/peak-periods',
            '/api/management/reports/resource-utilization',
            '/api/management/reports/compliance-restrictions',
            '/api/admin/courses',
            '/api/admin/semesters',
        ] as $path) {
            $this->getJson($path)->assertOk();
        }
    }

    public function test_it_cannot_change_anything_it_can_see(): void
    {
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs($this->management());

        $course = Course::query()->firstOrFail();
        $this->putJson('/api/admin/courses/'.$course->id, ['name_en' => 'Renamed'])->assertForbidden();
        $this->deleteJson('/api/admin/courses/'.$course->id)->assertForbidden();

        $semester = Semester::query()->firstOrFail();
        $this->putJson('/api/admin/semesters/'.$semester->id, ['name' => 'Renamed'])->assertForbidden();

        // And nothing of anybody else's job.
        foreach ([
            '/api/admin/users',
            '/api/admin/roles',
            '/api/admin/audit-logs',
            '/api/coordinator/schedules',
            '/api/exams/sessions',
            '/api/instructor/weekly-schedule',
            '/api/student/grades',
        ] as $path) {
            $this->getJson($path)->assertForbidden();
        }

        $this->assertSame('Course 1', $course->fresh()->name_en, 'nothing was renamed');
    }

    public function test_the_demo_seeder_adds_no_second_management_account(): void
    {
        $this->seed(TestingSeeder::class);

        $this->assertSame(
            1,
            User::query()->whereHas('role', fn ($q) => $q->where('code', 'executive'))->count(),
        );
    }

    public function test_a_replacement_reads_the_same(): void
    {
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->where('email', 'admin@optitime.local')->firstOrFail());

        $this->postJson('/api/admin/users', [
            'full_name' => 'New Dean',
            'email' => 'dean@optitime.local',
            'password' => 'a-fine-password-1',
            'role_id' => Role::query()->where('code', 'executive')->value('id'),
        ])->assertCreated();

        Sanctum::actingAs(User::query()->where('email', 'dean@optitime.local')->firstOrFail());
        $this->getJson('/api/management/reports/overview')->assertOk();
    }
}
