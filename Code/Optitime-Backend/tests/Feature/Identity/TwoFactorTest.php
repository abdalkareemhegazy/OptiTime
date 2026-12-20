<?php

namespace Tests\Feature\Identity;

use App\Models\AuditLog;
use App\Services\Identity\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use IdentityTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityWorld();
    }

    public function test_the_codes_match_the_rfc_6238_reference(): void
    {
        $service = app(TwoFactorService::class);
        // "12345678901234567890" in base 32, the RFC's SHA-1 test key.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', $service->codeAt($secret, intdiv(59, 30)));
        $this->assertSame('081804', $service->codeAt($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', $service->codeAt($secret, intdiv(1234567890, 30)));
        $this->assertSame('279037', $service->codeAt($secret, intdiv(2000000000, 30)));
    }

    public function test_setting_up_changes_nothing_until_a_code_is_confirmed(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');

        $setup = $this->bearer($token)->postJson('/api/auth/2fa/setup')->assertOk();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $setup->json('secret'));
        $this->assertStringStartsWith('otpauth://totp/OptiTime%3A', $setup->json('otpauth_uri'));
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        $this->bearer($token)->postJson('/api/auth/2fa/confirm', ['code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'AUTH_2FA_INVALID');

        $code = app(TwoFactorService::class)->codeAt($setup->json('secret'), intdiv(time(), 30));
        $confirmed = $this->bearer($token)->postJson('/api/auth/2fa/confirm', ['code' => $code])->assertOk();

        $this->assertCount(8, $confirmed->json('recovery_codes'));
        $this->assertTrue($confirmed->json('session.security.two_factor_enabled'));
        $fresh = $user->fresh();
        $this->assertTrue($fresh->hasTwoFactorEnabled());
        // Stored encrypted, never as the plain secret.
        $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertStringNotContainsString($setup->json('secret'), (string) $raw);
        $this->assertTrue(AuditLog::query()->where('action', 'auth.two_factor_enabled')->exists());
    }

    public function test_signing_in_then_asks_for_a_code(): void
    {
        $user = $this->makeUser('coordinator');
        $this->enableTwoFactor($user);

        $challenge = $this->signIn($user->email)->assertOk();
        $this->assertTrue($challenge->json('requires_2fa'));
        $this->assertNull($challenge->json('token'));

        $this->postJson('/api/auth/2fa/challenge', [
            'challenge_token' => $challenge->json('challenge_token'),
            'code' => '111111',
        ])->assertStatus(401)->assertJsonPath('code', 'AUTH_2FA_INVALID')->assertJsonPath('details.attempts_left', 4);

        $this->travel(31)->seconds();
        $session = $this->postJson('/api/auth/2fa/challenge', [
            'challenge_token' => $challenge->json('challenge_token'),
            'code' => $this->totp($user),
        ])->assertOk();

        $this->assertNotEmpty($session->json('token'));
        $this->assertSame('totp', AuditLog::query()->where('action', 'auth.login')->latest('created_at')->value('metadata')['method']);

        // The challenge is used up.
        $this->postJson('/api/auth/2fa/challenge', [
            'challenge_token' => $challenge->json('challenge_token'),
            'code' => $this->totp($user),
        ])->assertStatus(401)->assertJsonPath('code', 'AUTH_2FA_CHALLENGE_EXPIRED');
    }

    public function test_a_code_is_never_accepted_twice(): void
    {
        $user = $this->makeUser('coordinator');
        $this->enableTwoFactor($user);
        $this->travel(31)->seconds();
        $code = $this->totp($user);

        $first = $this->signIn($user->email)->json('challenge_token');
        $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $first, 'code' => $code])->assertOk();

        $second = $this->signIn($user->email)->json('challenge_token');
        $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $second, 'code' => $code])
            ->assertStatus(401)
            ->assertJsonPath('code', 'AUTH_2FA_INVALID');
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->makeUser('coordinator');
        $codes = $this->enableTwoFactor($user)['recovery_codes'];

        $challenge = $this->signIn($user->email)->json('challenge_token');
        $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $challenge, 'recovery_code' => strtolower($codes[0])])
            ->assertOk()
            ->assertJsonPath('security.recovery_codes_left', 7);

        $again = $this->signIn($user->email)->json('challenge_token');
        $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $again, 'recovery_code' => $codes[0]])
            ->assertStatus(401);
    }

    public function test_too_many_wrong_codes_close_the_challenge(): void
    {
        $user = $this->makeUser('coordinator');
        $this->enableTwoFactor($user);
        $challenge = $this->signIn($user->email)->json('challenge_token');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $challenge, 'code' => '00000'.$i])->assertStatus(401);
        }
        $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $challenge, 'code' => $this->totp($user)])
            ->assertStatus(401)
            ->assertJsonPath('code', 'AUTH_2FA_CHALLENGE_EXPIRED');
    }

    public function test_the_challenge_expires(): void
    {
        $user = $this->makeUser('coordinator');
        $this->enableTwoFactor($user);
        $challenge = $this->signIn($user->email)->json('challenge_token');

        $this->travel(6)->minutes();

        $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $challenge, 'code' => $this->totp($user)])
            ->assertStatus(401)
            ->assertJsonPath('code', 'AUTH_2FA_CHALLENGE_EXPIRED');
    }

    public function test_turning_it_off_asks_who_you_are_first(): void
    {
        $user = $this->makeUser('coordinator');
        $this->enableTwoFactor($user);
        $this->travel(11)->minutes();
        $challenge = $this->signIn($user->email)->json('challenge_token');
        $token = $this->postJson('/api/auth/2fa/challenge', ['challenge_token' => $challenge, 'code' => $this->totp($user)])->json('token');
        $this->travel(11)->minutes();

        $this->bearer($token)->deleteJson('/api/auth/2fa')
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_STEP_UP_REQUIRED')
            ->assertJsonPath('details.method', 'two_factor');

        $this->bearer($token)->postJson('/api/auth/step-up', ['code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'AUTH_STEP_UP_INVALID');
        $this->bearer($token)->postJson('/api/auth/step-up', ['code' => $this->totp($user)])->assertOk();

        $this->bearer($token)->deleteJson('/api/auth/2fa')->assertOk()->assertJsonPath('security.two_factor_enabled', false);
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_without_two_factor_the_password_confirms_a_step_up(): void
    {
        $admin = $this->makeUser('admin');
        $token = $this->signIn($admin->email)->json('token');
        $other = $this->makeUser('coordinator');

        $this->bearer($token)->postJson('/api/auth/impersonate/'.$other->id)
            ->assertStatus(403)
            ->assertJsonPath('details.method', 'password');
        $this->bearer($token)->postJson('/api/auth/step-up', ['password' => 'wrong-one-1'])->assertStatus(422);
        $this->bearer($token)->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();
        $this->bearer($token)->postJson('/api/auth/impersonate/'.$other->id)->assertOk();
    }

    public function test_a_role_can_require_it_and_holds_the_account_until_it_is_on(): void
    {
        $this->role('coordinator')->update(['requires_two_factor' => true]);
        $user = $this->makeUser('coordinator');

        $session = $this->signIn($user->email)->assertOk();
        $this->assertTrue($session->json('security.two_factor_setup_required'));
        $token = $session->json('token');

        $this->bearer($token)->getJson('/api/schedule-versions')
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_2FA_SETUP_REQUIRED');

        $secret = $this->bearer($token)->postJson('/api/auth/2fa/setup')->assertOk()->json('secret');
        $code = app(TwoFactorService::class)->codeAt($secret, intdiv(time(), 30));
        $this->bearer($token)->postJson('/api/auth/2fa/confirm', ['code' => $code])->assertOk();

        $this->bearer($token)->getJson('/api/schedule-versions')->assertOk();

        // And it cannot be switched off while the role requires it.
        $this->bearer($token)->deleteJson('/api/auth/2fa')
            ->assertStatus(409)
            ->assertJsonPath('code', 'AUTH_2FA_REQUIRED_BY_ROLE');
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        $user = $this->makeUser('coordinator');
        $enabled = $this->enableTwoFactor($user);

        $fresh = $this->bearer($enabled['token'])->postJson('/api/auth/2fa/recovery-codes')->assertOk()->json('recovery_codes');

        $this->assertCount(8, $fresh);
        $this->assertEmpty(array_intersect($fresh, $enabled['recovery_codes']));
        $this->bearer($enabled['token'])->getJson('/api/auth/2fa')->assertOk()->assertJsonPath('recovery_codes_left', 8);
    }

    public function test_an_administrator_clears_a_lost_authenticator(): void
    {
        $user = $this->makeUser('coordinator');
        $this->enableTwoFactor($user);
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/admin/users/'.$user->id.'/two-factor')->assertStatus(403)->assertJsonPath('code', 'AUTH_STEP_UP_REQUIRED');
        $this->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();
        $this->deleteJson('/api/admin/users/'.$user->id.'/two-factor')->assertOk()->assertJsonPath('two_factor_enabled', false);

        $this->signIn($user->email)->assertOk()->assertJsonMissingPath('requires_2fa');
    }
}
