<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Room;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\AdminAccountSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The account an installation is guaranteed to be reachable through.
 *
 * "The last active administrator" protects whichever admin happens to be last,
 * which is not the same as protecting the account the system was set up with:
 * create a second administrator and the first becomes deletable, and a chain of
 * demotions can leave a database nobody can sign in to. The founding account is
 * marked instead, and the mark is not something an API request can set or clear.
 */
class ProtectedAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::query()->where('email', 'admin@optitime.local')->firstOrFail();
    }

    /* ---- What a clean installation comes up with ---------------------------- */

    public function test_a_clean_seed_creates_the_staff_accounts_and_nothing_else(): void
    {
        $this->seed(DatabaseSeeder::class);

        // One who can set the place up, one who can run it, one who can read
        // what they produced. Nobody else.
        $this->assertSame(3, User::query()->count(), 'a fresh install has exactly three accounts');
        $this->assertSame(
            ['admin', 'coordinator', 'executive'],
            User::query()->with('role')->get()->pluck('role.code')->sort()->values()->all(),
        );

        $admin = $this->admin();
        $this->assertTrue($admin->is_protected);
        $this->assertTrue($admin->is_active);
        $this->assertSame('admin', $admin->role->code);
        // Arabic first, with the English name beside it.
        $this->assertSame('مدير النظام', $admin->full_name);
        $this->assertSame('System Administrator', $admin->name_en);
        $this->assertNotNull($admin->settings, 'the account has its notification settings row');

        // The academic structure is configuration and is seeded; the demo
        // world — rooms, students, courses — is not.
        $this->assertSame(0, Room::query()->count());
        $this->assertSame(0, Student::query()->count());
        $this->assertSame(0, Course::query()->count());
    }

    public function test_the_administrator_holds_what_it_needs_and_no_more(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = $this->admin();
        foreach (RbacSeeder::GRANTS['admin'] as $code) {
            $this->assertTrue($admin->canPermission($code), "the administrator should hold {$code}");
        }

        $rest = array_diff(RbacSeeder::codes(), RbacSeeder::GRANTS['admin']);
        foreach ($rest as $code) {
            $this->assertFalse($admin->canPermission($code), "the administrator should not hold {$code}");
        }
    }

    public function test_the_administrator_cannot_open_a_screen_meant_for_a_record_it_lacks(): void
    {
        $this->seed(DatabaseSeeder::class);
        Sanctum::actingAs($this->admin());

        // These used to be in the administrator's sidebar and answer 403 —
        // a link in the navigation that could only fail.
        foreach ([
            '/api/instructor/weekly-schedule',
            '/api/instructor/lecture-requests',
            '/api/instructor/availabilities',
            '/api/student/weekly-schedule',
            '/api/student/grades',
            '/api/exams/sessions',
            '/api/management/reports/classroom-occupancy',
        ] as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_the_administrator_can_still_grant_itself_anything(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        // The escape hatch: the role keeps roles.update, so a permission left
        // out of the grant list is one audited change away.
        $role = Role::query()->where('code', 'admin')->with('permissions:id,code')->firstOrFail();
        $wanted = Permission::query()->where('code', 'schedules.view')->firstOrFail();

        $this->putJson('/api/admin/roles/'.$role->id, [
            'permission_ids' => [...$role->permissions->pluck('id')->all(), $wanted->id],
        ])->assertOk();

        $this->assertTrue($admin->fresh()->canPermission('schedules.view'));
    }

    public function test_the_seeder_uses_the_password_it_is_given(): void
    {
        $this->seed(DatabaseSeeder::class);

        // The seeder has no default password: left to itself it generates a
        // random one, and this sign-in would fail. It passing is the proof that
        // ADMIN_PASSWORD was read and used.
        $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            'password' => env('ADMIN_PASSWORD'),
        ])->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            'password' => 'not-the-password',
        ])->assertStatus(401)->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $before = $this->admin();
        $hash = $before->password_hash;

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, User::query()->count(), 'a re-seed adds nobody');
        $after = $this->admin();
        $this->assertSame((string) $before->id, (string) $after->id, 'the same account, not a second one');
        $this->assertSame($hash, $after->password_hash, 'a re-seed does not reset the password');
    }

    public function test_reseeding_restores_protection_and_the_way_in(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Something got at the row directly and shut the account out.
        $admin = $this->admin();
        $admin->forceFill([
            'is_protected' => false,
            'is_active' => false,
            'role_id' => Role::query()->where('code', 'student')->value('id'),
        ])->save();

        $this->seed(AdminAccountSeeder::class);

        $restored = $this->admin();
        $this->assertTrue($restored->is_protected);
        $this->assertTrue($restored->is_active);
        $this->assertSame('admin', $restored->role->code);
    }

    /* ---- What the API may and may not do to it ------------------------------ */

    public function test_the_founding_account_cannot_be_deleted(): void
    {
        $this->seed(TestingSeeder::class);
        $other = $this->secondAdmin();
        Sanctum::actingAs($other);

        $response = $this->deleteJson('/api/admin/users/'.$this->admin()->id);

        $response->assertStatus(422)->assertJsonPath('code', 'USR_PROTECTED_ACCOUNT');
        $this->assertNotNull(User::query()->find($this->admin()->id));
    }

    public function test_the_founding_account_cannot_be_switched_off(): void
    {
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs($this->secondAdmin());

        $this->putJson('/api/admin/users/'.$this->admin()->id, ['is_active' => false])
            ->assertStatus(422)
            ->assertJsonPath('code', 'USR_PROTECTED_ACCOUNT');

        $this->assertTrue($this->admin()->fresh()->is_active);
    }

    public function test_the_founding_account_cannot_be_moved_to_another_role(): void
    {
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs($this->secondAdmin());

        $studentRole = Role::query()->where('code', 'student')->value('id');
        $this->putJson('/api/admin/users/'.$this->admin()->id, ['role_id' => $studentRole])
            ->assertStatus(422)
            ->assertJsonPath('code', 'USR_PROTECTED_ACCOUNT');

        $this->assertSame('admin', $this->admin()->fresh()->role->code);
    }

    public function test_the_founding_account_can_still_be_renamed_and_repassworded(): void
    {
        $this->seed(TestingSeeder::class);
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/users/'.$admin->id, [
            'full_name' => 'Deanship IT',
            'email' => 'it@university.edu',
            'password' => 'a-much-better-password-2',
        ])->assertOk();

        $fresh = User::query()->findOrFail($admin->id);
        $this->assertSame('Deanship IT', $fresh->full_name);
        $this->assertSame('it@university.edu', $fresh->email);
        $this->assertTrue(Hash::check('a-much-better-password-2', $fresh->password_hash));
        $this->assertTrue($fresh->is_protected, 'it stays protected through an edit');
    }

    public function test_protection_cannot_be_granted_or_revoked_through_the_api(): void
    {
        $this->seed(TestingSeeder::class);
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        // Neither on the way in...
        $created = $this->postJson('/api/admin/users', [
            'full_name' => 'Ordinary Admin',
            'email' => 'ordinary@optitime.local',
            'password' => 'password-enough-3',
            'role_id' => Role::query()->where('code', 'admin')->value('id'),
            'is_protected' => true,
        ]);
        $created->assertCreated();
        $this->assertFalse(
            User::query()->where('email', 'ordinary@optitime.local')->firstOrFail()->is_protected,
            'a request cannot make itself protected',
        );

        // ...nor on the way out.
        $this->putJson('/api/admin/users/'.$admin->id, ['is_protected' => false])->assertOk();
        $this->assertTrue($this->admin()->fresh()->is_protected);
    }

    /* ---- The demo world stays out of a real installation -------------------- */

    public function test_the_demo_seeder_creates_no_administrator(): void
    {
        $this->seed(TestingSeeder::class);

        $admins = User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->get();

        $this->assertCount(1, $admins, 'the demo data must not add a second administrator');
        $this->assertTrue($admins->first()->is_protected);
    }

    /** A second administrator, so the protection is what refuses and not the last-admin rule. */
    private function secondAdmin(): User
    {
        $user = new User([
            'role_id' => Role::query()->where('code', 'admin')->value('id'),
            'full_name' => 'Second Admin',
            'email' => 'second-admin@optitime.local',
            'is_active' => true,
        ]);
        $user->password_hash = Hash::make('second-admin-password');
        $user->save();

        return $user;
    }
}
