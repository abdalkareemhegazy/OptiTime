<?php

namespace Tests\Feature\Identity;

use App\Models\AccessToken;
use App\Models\AuditLog;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use IdentityTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityWorld();
    }

    /** An administrator signed in on a device and confirmed a moment ago. */
    private function adminToken(): string
    {
        $admin = $this->makeUser('admin', ['email' => 'root@example.edu']);
        $token = $this->signIn($admin->email)->json('token');
        $this->bearer($token)->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();

        return $token;
    }

    public function test_an_administrator_sees_the_system_as_somebody_else(): void
    {
        $token = $this->adminToken();
        $coordinator = $this->makeUser('coordinator');

        $session = $this->bearer($token)->postJson('/api/auth/impersonate/'.$coordinator->id)->assertOk();

        $this->assertSame($coordinator->id, $session->json('user.id'));
        $this->assertSame('root@example.edu', $session->json('impersonator.email'));
        $borrowed = $session->json('token');

        $this->bearer($borrowed)->getJson('/api/coordinator/schedules')->assertOk();
        $this->bearer($borrowed)->getJson('/api/admin/users')->assertStatus(403);
        $me = $this->bearer($borrowed)->getJson('/api/auth/me')->assertOk();
        $this->assertSame('root@example.edu', $me->json('impersonator.email'));

        $started = AuditLog::query()->where('action', 'auth.impersonation_started')->firstOrFail();
        $this->assertSame($coordinator->id, $started->target_id);
    }

    public function test_work_done_while_impersonating_says_who_was_at_the_keys(): void
    {
        $token = $this->adminToken();
        $admin = AccessToken::query()->firstOrFail()->tokenable;
        $coordinator = $this->makeUser('coordinator');
        $borrowed = $this->bearer($token)->postJson('/api/auth/impersonate/'.$coordinator->id)->json('token');

        $this->bearer($borrowed)->putJson('/api/me/preferences', ['theme' => 'dark'])->assertOk();

        $entry = AuditLog::query()->where('action', 'profile.preferences_update')->firstOrFail();
        $this->assertSame($coordinator->id, $entry->actor_user_id);
        $this->assertSame($admin->id, $entry->metadata['impersonator_id']);
    }

    public function test_stopping_hands_the_administrator_their_own_session_back(): void
    {
        $token = $this->adminToken();
        $coordinator = $this->makeUser('coordinator');
        $borrowed = $this->bearer($token)->postJson('/api/auth/impersonate/'.$coordinator->id)->json('token');

        $back = $this->bearer($borrowed)->postJson('/api/auth/impersonate/stop')->assertOk();

        $this->assertSame('root@example.edu', $back->json('user.email'));
        $this->assertNull($back->json('impersonator'));
        $this->bearer($borrowed)->getJson('/api/auth/me')->assertStatus(401);
        $this->bearer($back->json('token'))->getJson('/api/admin/users')->assertOk();
        $this->assertTrue(AuditLog::query()->where('action', 'auth.impersonation_stopped')->exists());

        // Stopping is only for a borrowed session.
        $this->bearer($back->json('token'))->postJson('/api/auth/impersonate/stop')
            ->assertStatus(409)
            ->assertJsonPath('code', 'AUTH_NOT_IMPERSONATING');
    }

    public function test_some_accounts_can_never_be_borrowed(): void
    {
        $token = $this->adminToken();
        $admin = AccessToken::query()->firstOrFail()->tokenable;
        $otherAdmin = $this->makeUser('admin');
        $founding = $this->makeUser('coordinator');
        $founding->forceFill(['is_protected' => true])->save();
        $closed = $this->makeUser('coordinator', ['status' => 'inactive']);

        foreach ([
            [$admin, 'self'],
            [$otherAdmin, 'administrator'],
            [$founding, 'protected'],
            [$closed, 'inactive'],
        ] as [$target, $reason]) {
            $this->bearer($token)->postJson('/api/auth/impersonate/'.$target->id)
                ->assertStatus(403)
                ->assertJsonPath('code', 'AUTH_IMPERSONATION_NOT_ALLOWED')
                ->assertJsonPath('details.reason', $reason);
        }
    }

    public function test_it_takes_the_permission_and_a_fresh_confirmation(): void
    {
        $coordinator = $this->makeUser('coordinator');
        $target = $this->makeUser('instructor');
        $token = $this->signIn($coordinator->email)->json('token');

        $this->bearer($token)->postJson('/api/auth/impersonate/'.$target->id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'GEN_FORBIDDEN')
            ->assertJsonPath('details.permission', 'users.impersonate');

        $admin = $this->makeUser('admin');
        $adminToken = $this->signIn($admin->email)->json('token');
        $this->bearer($adminToken)->postJson('/api/auth/impersonate/'.$target->id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_STEP_UP_REQUIRED');
    }

    public function test_a_borrowed_session_cannot_borrow_again(): void
    {
        $token = $this->adminToken();
        $coordinator = $this->makeUser('coordinator');
        $coordinator->role->permissions()->syncWithoutDetaching(
            Permission::query()->where('code', 'users.impersonate')->pluck('id')
        );
        $borrowed = $this->bearer($token)->postJson('/api/auth/impersonate/'.$coordinator->id)->json('token');
        $this->bearer($borrowed)->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();

        $this->bearer($borrowed)->postJson('/api/auth/impersonate/'.$this->makeUser('instructor')->id)
            ->assertStatus(403)
            ->assertJsonPath('details.reason', 'already_impersonating');
    }

    public function test_a_pending_password_change_does_not_stop_the_administrator(): void
    {
        $token = $this->adminToken();
        $newcomer = $this->makeUser('coordinator', ['must_change_password' => true]);
        $borrowed = $this->bearer($token)->postJson('/api/auth/impersonate/'.$newcomer->id)->json('token');

        $this->bearer($borrowed)->getJson('/api/coordinator/schedules')->assertOk();
    }
}
