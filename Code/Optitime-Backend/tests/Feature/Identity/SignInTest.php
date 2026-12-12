<?php

namespace Tests\Feature\Identity;

use App\Models\AccessToken;
use App\Models\AuditLog;
use App\Models\LoginAttempt;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use IdentityTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityWorld();
    }

    public function test_an_account_signs_in_with_its_email_and_gets_the_whole_session(): void
    {
        $user = $this->makeUser('coordinator', ['email' => 'Nour@Example.edu']);

        $response = $this->signIn('nour@example.edu')->assertOk();

        $this->assertNotEmpty($response->json('token'));
        $this->assertSame($user->id, $response->json('user.id'));
        $this->assertSame('coordinator', $response->json('roles.0.key'));
        $this->assertTrue($response->json('roles.0.is_primary'));
        $this->assertSame('global', $response->json('roles.0.scope_type'));
        $this->assertContains('schedules.view', $response->json('permissions'));
        $this->assertFalse($response->json('security.must_change_password'));
        $this->assertFalse($response->json('security.two_factor_enabled'));
        $this->assertNull($response->json('impersonator'));
        // The shape the older screens read is still there.
        $this->assertSame('coordinator', $response->json('user.role.code'));
    }

    public function test_a_student_signs_in_with_their_university_number(): void
    {
        $user = $this->makeUser('student');
        Student::query()->create(['user_id' => $user->id, 'university_number' => '2026-CE-0042']);

        $this->assertSame('2026-CE-0042', $user->fresh()->username);
        $this->assertSame('student', $user->fresh()->user_type);

        $this->signIn('2026-CE-0042')->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_the_old_email_field_still_signs_in(): void
    {
        $user = $this->makeUser('coordinator');

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_a_wrong_password_is_refused_counted_and_recorded(): void
    {
        $user = $this->makeUser('coordinator');

        $this->signIn($user->email, 'not-it-at-all-1')
            ->assertStatus(401)
            ->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS')
            ->assertJsonPath('details.attempts_left', 4);

        $this->assertSame(1, $user->fresh()->failed_login_attempts);
        $attempt = LoginAttempt::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertFalse($attempt->succeeded);
        $this->assertSame('invalid_credentials', $attempt->failure_reason);
        $audit = AuditLog::query()->where('action', 'auth.login_failed')->firstOrFail();
        $this->assertSame('wrong_password', $audit->metadata['reason']);
    }

    public function test_an_unknown_email_is_refused_the_same_way(): void
    {
        $this->signIn('nobody@example.edu')
            ->assertStatus(401)
            ->assertJsonPath('code', 'AUTH_INVALID_CREDENTIALS');

        $this->assertSame('unknown_email', AuditLog::query()->where('action', 'auth.login_failed')->value('metadata')['reason']);
        $this->assertSame(1, LoginAttempt::query()->whereNull('user_id')->count());
    }

    public function test_five_wrong_passwords_lock_the_account_for_a_while(): void
    {
        $user = $this->makeUser('coordinator');

        for ($i = 1; $i <= 4; $i++) {
            $this->signIn($user->email, 'wrong-pass-'.$i)->assertStatus(401);
        }
        $this->signIn($user->email, 'wrong-pass-5')
            ->assertStatus(423)
            ->assertJsonPath('code', 'AUTH_ACCOUNT_LOCKED')
            ->assertHeader('Retry-After');

        $this->assertSame('locked', $user->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'auth.account_locked')->exists());

        // Even the right password waits for the lock to run out.
        $this->signIn($user->email)->assertStatus(423);

        $this->travel(16)->minutes();
        $this->signIn($user->email)->assertOk();
        $fresh = $user->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertSame(0, $fresh->failed_login_attempts);
        $this->assertNull($fresh->locked_until);
    }

    public function test_a_locked_account_keeps_the_session_it_already_has(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');

        for ($i = 1; $i <= 5; $i++) {
            $this->signIn($user->email, 'wrong-pass-'.$i);
        }

        // Somebody guessing at the password must not throw the owner out.
        $this->bearer($token)->getJson('/api/auth/me')->assertOk();
    }

    public function test_a_switched_off_or_suspended_account_is_refused(): void
    {
        $off = $this->makeUser('coordinator', ['status' => 'inactive']);
        $suspended = $this->makeUser('coordinator', ['status' => 'suspended']);

        $this->signIn($off->email)->assertStatus(403)->assertJsonPath('code', 'AUTH_ACCOUNT_INACTIVE');
        $this->signIn($suspended->email)->assertStatus(403)->assertJsonPath('code', 'AUTH_ACCOUNT_INACTIVE');
        $this->assertFalse($off->fresh()->is_active);
        $this->assertFalse($suspended->fresh()->is_active);
    }

    public function test_switching_an_account_off_ends_its_token_at_once(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');

        $user->forceFill(['status' => 'inactive'])->save();

        $this->bearer($token)->getJson('/api/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_ACCOUNT_INACTIVE');
    }

    public function test_errors_come_in_the_language_asked_for_with_a_trace_id(): void
    {
        $user = $this->makeUser('coordinator');

        $arabic = $this->signIn($user->email, 'wrong-pass-1', ['Accept-Language' => 'ar'])->assertStatus(401);
        $this->assertSame('بيانات الدخول غير صحيحة.', $arabic->json('message'));
        $this->assertSame('ar', $arabic->headers->get('Content-Language'));
        $this->assertSame($arabic->headers->get('X-Request-Id'), $arabic->json('trace_id'));

        $english = $this->signIn($user->email, 'wrong-pass-2', ['Accept-Language' => 'en-GB,en;q=0.9'])->assertStatus(401);
        $this->assertSame('The sign-in details are not correct.', $english->json('message'));

        // Validation messages too, attribute names included.
        $missing = $this->withHeaders(['Accept-Language' => 'ar'])->postJson('/api/auth/login', ['identifier' => 'x@y.z'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'GEN_VALIDATION_FAILED');
        $this->assertSame('حقل كلمة المرور مطلوب.', $missing->json('errors.password.0'));
    }

    public function test_no_token_and_a_dead_token_are_told_apart(): void
    {
        $this->getJson('/api/auth/me')->assertStatus(401)->assertJsonPath('code', 'AUTH_UNAUTHENTICATED');
        $this->bearer('1|not-a-real-token')->getJson('/api/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'AUTH_TOKEN_EXPIRED');
    }

    public function test_a_device_left_unused_for_two_weeks_is_signed_out(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');
        $this->bearer($token)->getJson('/api/auth/me')->assertOk();

        AccessToken::query()->update(['last_used_at' => now()->subDays(15)]);

        $this->bearer($token)->getJson('/api/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'AUTH_TOKEN_EXPIRED');
    }

    public function test_every_role_of_an_account_that_is_switched_off_keeps_it_out(): void
    {
        $user = $this->makeUser('coordinator');
        $this->role('coordinator')->update(['is_active' => false]);

        $this->signIn($user->email)->assertStatus(403)->assertJsonPath('code', 'AUTH_ROLE_INACTIVE');
    }

    public function test_a_device_name_sent_as_latin_1_is_stored_as_readable_text(): void
    {
        $user = $this->makeUser('coordinator');

        // What a browser sends for "Chrome · Windows": the dot as one byte, 0xB7.
        $token = $this->signIn($user->email, self::PASSWORD, [
            'X-Device-Name' => "Chrome \xB7 Windows",
            'User-Agent' => "Agent \xB7 1",
        ])->assertOk()->json('token');

        $this->assertSame('Chrome · Windows', AccessToken::query()->firstOrFail()->name);
        $this->bearer($token)->getJson('/api/auth/sessions')
            ->assertOk()
            ->assertJsonPath('0.device', 'Chrome · Windows')
            ->assertJsonPath('0.user_agent', 'Agent · 1');
    }

    public function test_a_successful_sign_in_is_recorded_with_its_device(): void
    {
        $user = $this->makeUser('coordinator');

        $this->signIn($user->email, self::PASSWORD, ['X-Device-Name' => 'Firefox · Windows', 'User-Agent' => 'TestAgent/1.0'])->assertOk();

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->last_login_at);
        $this->assertNotNull($fresh->last_login_ip);
        $token = AccessToken::query()->firstOrFail();
        $this->assertSame('Firefox · Windows', $token->name);
        $this->assertSame('TestAgent/1.0', $token->user_agent);
        $this->assertTrue(LoginAttempt::query()->where('user_id', $user->id)->where('succeeded', true)->exists());
        $this->assertSame('password', AuditLog::query()->where('action', 'auth.login')->value('metadata')['method']);
    }
}
