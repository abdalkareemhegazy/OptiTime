<?php

namespace Tests\Feature;

use App\Models\CourseSectionInstructor;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        // An administrator like any other. The founding account is protected,
        // and the rules that protect it are ProtectedAdminTest's business; the
        // self and last-admin rules below need an account they can act on.
        $this->admin = User::factory()->create([
            'role_id' => $this->role('admin')->id,
            'full_name' => 'Working Admin',
            'email' => 'working-admin@optitime.local',
        ]);
        Sanctum::actingAs($this->admin);
    }

    private function role(string $code): Role
    {
        return Role::query()->where('code', $code)->firstOrFail();
    }

    private function userWithRole(string $code): User
    {
        return User::query()->whereHas('role', fn ($q) => $q->where('code', $code))->firstOrFail();
    }

    public function test_the_list_carries_the_role_and_the_teaching_load(): void
    {
        $rows = collect($this->getJson('/api/admin/users')->assertOk()->json());
        $instructor = $rows->first(fn ($row) => ($row['role']['code'] ?? '') === 'instructor');

        $this->assertArrayHasKey('sidebar_color', $instructor['role']);
        $this->assertArrayHasKey('section_assignments_count', $instructor);
        $this->assertArrayHasKey('last_login_at', $instructor);
        // Password hashes never leave the server.
        $this->assertArrayNotHasKey('password_hash', $instructor);
    }

    public function test_an_account_is_created_with_its_settings_row(): void
    {
        $response = $this->postJson('/api/admin/users', [
            'full_name' => 'Nour Admin',
            'email' => 'nour@optitime.local',
            'password' => 'a-good-password-1',
            'role_id' => $this->role('executive')->id,
        ])->assertCreated();

        $this->assertDatabaseHas('user_settings', ['user_id' => $response->json('id')]);
        $this->assertTrue($response->json('is_active'));
        $this->assertNotNull(User::query()->find($response->json('id'))->password_updated_at);
    }

    public function test_duplicate_emails_and_short_passwords_are_field_errors(): void
    {
        $this->postJson('/api/admin/users', [
            'full_name' => 'Copy',
            'email' => $this->admin->email,
            'password' => 'a-good-password-1',
            'role_id' => $this->role('executive')->id,
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson('/api/admin/users', [
            'full_name' => 'Short',
            'email' => 'short@optitime.local',
            'password' => 'abc',
            'role_id' => $this->role('executive')->id,
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_you_cannot_switch_off_demote_or_delete_your_own_account(): void
    {
        $this->putJson('/api/admin/users/'.$this->admin->id, ['is_active' => false])
            ->assertStatus(422)
            ->assertJson(['code' => 'USR_SELF_TARGET']);

        $this->putJson('/api/admin/users/'.$this->admin->id, ['role_id' => $this->role('executive')->id])
            ->assertStatus(422)
            ->assertJson(['code' => 'USR_SELF_TARGET']);

        $this->deleteJson('/api/admin/users/'.$this->admin->id)
            ->assertStatus(422)
            ->assertJson(['code' => 'USR_SELF_TARGET']);

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_renaming_your_own_account_still_works(): void
    {
        $this->putJson('/api/admin/users/'.$this->admin->id, ['full_name' => 'Renamed Admin'])->assertOk();

        $this->assertSame('Renamed Admin', $this->admin->fresh()->full_name);
    }

    public function test_the_last_active_administrator_is_protected(): void
    {
        // A database from before the founding account carried its mark: the
        // last-admin rule is the only thing standing between it and nobody
        // being able to sign in.
        User::query()->where('is_protected', true)->each(
            fn (User $row) => $row->forceFill(['is_protected' => false, 'is_active' => false])->save()
        );

        $otherAdmin = User::factory()->create(['role_id' => $this->role('admin')->id]);
        Sanctum::actingAs($otherAdmin);

        // While two exist, one may be switched off.
        $this->putJson('/api/admin/users/'.$this->admin->id, ['is_active' => false])->assertOk();

        // The remaining one may not: nobody could manage the system afterwards.
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/admin/users/'.$otherAdmin->id, ['is_active' => false])
            ->assertStatus(422)
            ->assertJson(['code' => 'USR_LAST_ADMIN']);
        $this->deleteJson('/api/admin/users/'.$otherAdmin->id)
            ->assertStatus(422)
            ->assertJson(['code' => 'USR_LAST_ADMIN']);
        $this->putJson('/api/admin/users/'.$otherAdmin->id, ['role_id' => $this->role('executive')->id])
            ->assertStatus(422)
            ->assertJson(['code' => 'USR_LAST_ADMIN']);
    }

    public function test_an_account_that_still_teaches_is_not_deleted(): void
    {
        $assignment = CourseSectionInstructor::query()->with('instructor')->firstOrFail();
        $teacher = User::query()->findOrFail($assignment->instructor->user_id);

        $response = $this->deleteJson('/api/admin/users/'.$teacher->id)
            ->assertStatus(422)
            ->assertJson(['code' => 'USR_HAS_DEPENDENTS']);

        $this->assertGreaterThan(0, $response->json('details.sections_count'));
        $this->assertDatabaseHas('users', ['id' => $teacher->id]);
    }

    public function test_an_account_without_teaching_is_deleted(): void
    {
        $user = User::factory()->create(['role_id' => $this->role('executive')->id]);

        $this->deleteJson('/api/admin/users/'.$user->id)->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_a_switched_off_account_cannot_sign_in_or_use_its_token(): void
    {
        $member = User::factory()->create(['role_id' => $this->role('coordinator')->id]);
        Sanctum::actingAs($member);
        $this->getJson('/api/coordinator/schedules')->assertSuccessful();

        Sanctum::actingAs($this->admin);
        $this->putJson('/api/admin/users/'.$member->id, ['is_active' => false])->assertOk();

        // The token it already holds stops working at once.
        Sanctum::actingAs($member->fresh());
        $this->getJson('/api/coordinator/schedules')->assertStatus(403);

        $this->postJson('/api/auth/login', ['email' => $member->email, 'password' => 'password'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_ACCOUNT_INACTIVE');
    }

    public function test_signing_in_records_the_time(): void
    {
        $member = User::factory()->create(['role_id' => $this->role('executive')->id]);
        $this->assertNull($member->last_login_at);

        $this->postJson('/api/auth/login', ['email' => $member->email, 'password' => 'password'])->assertOk();

        $this->assertNotNull($member->fresh()->last_login_at);
    }
}
