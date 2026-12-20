<?php

namespace Tests\Feature\Identity;

use App\Models\AccessToken;
use App\Models\PasswordHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PasswordAndSessionTest extends TestCase
{
    use IdentityTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityWorld();
    }

    private function changePassword(string $token, string $current, string $next)
    {
        return $this->bearer($token)->postJson('/api/auth/change-password', [
            'current_password' => $current,
            'password' => $next,
            'password_confirmation' => $next,
        ]);
    }

    public function test_a_new_password_needs_letters_and_digits(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');

        $this->changePassword($token, self::PASSWORD, 'onlyletters')->assertStatus(422)->assertJsonValidationErrors('password');
        $this->changePassword($token, self::PASSWORD, '1234567890')->assertStatus(422)->assertJsonValidationErrors('password');
        $this->changePassword($token, self::PASSWORD, 'short1')->assertStatus(422)->assertJsonValidationErrors('password');
        $this->changePassword($token, self::PASSWORD, 'letters-and-digits-9')->assertOk();
    }

    public function test_the_current_password_must_be_right(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');

        $this->changePassword($token, 'not-my-password-1', 'brand-new-pass-2')
            ->assertStatus(422)
            ->assertJsonPath('code', 'AUTH_CURRENT_PASSWORD_INVALID')
            ->assertJsonValidationErrors('current_password');
    }

    public function test_the_last_five_passwords_cannot_be_chosen_again(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');

        // The one in use right now counts.
        $this->changePassword($token, self::PASSWORD, self::PASSWORD)
            ->assertStatus(422)
            ->assertJsonPath('code', 'AUTH_PASSWORD_REUSED');

        $current = self::PASSWORD;
        foreach (['rotation-pass-1', 'rotation-pass-2', 'rotation-pass-3', 'rotation-pass-4', 'rotation-pass-5'] as $next) {
            $this->changePassword($token, $current, $next)->assertOk();
            $current = $next;
        }

        $this->changePassword($token, $current, 'rotation-pass-2')->assertStatus(422)->assertJsonPath('code', 'AUTH_PASSWORD_REUSED');
        // Only five are remembered: the first is free again.
        $this->assertSame(5, PasswordHistory::query()->where('user_id', $user->id)->count());
        $this->changePassword($token, $current, self::PASSWORD)->assertOk();
    }

    public function test_changing_the_password_signs_every_other_device_out(): void
    {
        $user = $this->makeUser('coordinator');
        $phone = $this->signIn($user->email)->json('token');
        $laptop = $this->signIn($user->email)->json('token');

        $this->changePassword($laptop, self::PASSWORD, 'after-the-leak-3')->assertOk();

        $this->bearer($laptop)->getJson('/api/auth/me')->assertOk();
        $this->bearer($phone)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_an_account_told_to_change_its_password_reaches_nothing_else(): void
    {
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/users', [
            'full_name' => 'New Hire',
            'email' => 'new.hire@example.edu',
            'password' => 'temporary-pass-1',
            'role_id' => $this->role('coordinator')->id,
            'must_change_password' => true,
        ])->assertCreated();

        $token = $this->signIn('new.hire@example.edu', 'temporary-pass-1')
            ->assertOk()
            ->assertJsonPath('security.must_change_password', true)
            ->json('token');

        $this->bearer($token)->getJson('/api/schedule-versions')
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_PASSWORD_CHANGE_REQUIRED');
        // Who am I, and the way out, stay open.
        $this->bearer($token)->getJson('/api/auth/me')->assertOk();

        $this->changePassword($token, 'temporary-pass-1', 'my-own-pass-4')
            ->assertOk()
            ->assertJsonPath('security.must_change_password', false);
        $this->bearer($token)->getJson('/api/schedule-versions')->assertOk();
    }

    public function test_a_password_an_administrator_sets_is_temporary_unless_it_is_their_own(): void
    {
        $admin = $this->makeUser('admin');
        $other = $this->makeUser('coordinator');
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/users/'.$other->id, ['password' => 'set-by-admin-5'])->assertOk();
        $this->assertTrue($other->fresh()->must_change_password);
        $this->assertTrue(Hash::check('set-by-admin-5', $other->fresh()->password_hash));

        $this->putJson('/api/admin/users/'.$admin->id, ['password' => 'my-own-choice-6'])->assertOk();
        $this->assertFalse($admin->fresh()->must_change_password);
    }

    public function test_the_device_list_names_each_session_and_marks_this_one(): void
    {
        $user = $this->makeUser('coordinator');
        $this->signIn($user->email, self::PASSWORD, ['X-Device-Name' => 'Safari · iOS']);
        $current = $this->signIn($user->email, self::PASSWORD, ['X-Device-Name' => 'Chrome · Windows'])->json('token');

        $sessions = collect($this->bearer($current)->getJson('/api/auth/sessions')->assertOk()->json());

        $this->assertCount(2, $sessions);
        $this->assertSame(['Chrome · Windows'], $sessions->where('is_current', true)->pluck('device')->all());
        $this->assertSame(['Safari · iOS'], $sessions->where('is_current', false)->pluck('device')->all());
        $this->assertArrayNotHasKey('token', $sessions->first());
    }

    public function test_one_device_can_be_signed_out_from_another(): void
    {
        $user = $this->makeUser('coordinator');
        $phone = $this->signIn($user->email)->json('token');
        $laptop = $this->signIn($user->email)->json('token');
        $phoneId = explode('|', $phone)[0];

        $this->bearer($laptop)->deleteJson('/api/auth/sessions/'.$phoneId)->assertOk();
        $this->bearer($phone)->getJson('/api/auth/me')->assertStatus(401);
        $this->bearer($laptop)->getJson('/api/auth/me')->assertOk();

        // Nobody ends a session that is not theirs.
        $stranger = $this->makeUser('coordinator');
        $strangerToken = $this->signIn($stranger->email)->json('token');
        $this->bearer($strangerToken)->deleteJson('/api/auth/sessions/'.explode('|', $laptop)[0])
            ->assertStatus(404)
            ->assertJsonPath('code', 'AUTH_SESSION_NOT_FOUND');
    }

    public function test_signing_out_everywhere_can_keep_this_device(): void
    {
        $user = $this->makeUser('coordinator');
        $this->signIn($user->email);
        $this->signIn($user->email);
        $current = $this->signIn($user->email)->json('token');

        $this->bearer($current)->postJson('/api/auth/logout-all', ['keep_current' => true])->assertOk()->assertJsonPath('ended', 2);
        $this->assertSame(1, AccessToken::query()->count());
        $this->bearer($current)->postJson('/api/auth/logout-all')->assertOk()->assertJsonPath('ended', 1);
        $this->assertSame(0, AccessToken::query()->count());
    }

    public function test_an_administrator_sees_and_ends_another_accounts_sessions(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');
        Sanctum::actingAs($this->makeUser('admin'));

        $this->getJson('/api/admin/users/'.$user->id.'/sessions')->assertOk()->assertJsonCount(1);
        $this->deleteJson('/api/admin/users/'.$user->id.'/sessions')->assertOk()->assertJsonPath('ended', 1);

        $this->bearer($token)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_an_administrator_lifts_a_lock(): void
    {
        $user = $this->makeUser('coordinator');
        for ($i = 1; $i <= 5; $i++) {
            $this->signIn($user->email, 'wrong-pass-'.$i);
        }
        Sanctum::actingAs($this->makeUser('admin'));

        $this->postJson('/api/admin/users/'.$user->id.'/unlock')
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('locked_until', null);
        $this->postJson('/api/admin/users/'.$user->id.'/unlock')->assertStatus(409)->assertJsonPath('code', 'USR_NOT_LOCKED');

        $this->signIn($user->email)->assertOk();
    }

    public function test_the_reset_code_resets_the_password_lifts_the_lock_and_signs_out(): void
    {
        $user = $this->makeUser('coordinator', ['email' => 'forgetful@example.edu']);
        $old = $this->signIn($user->email)->json('token');
        for ($i = 1; $i <= 5; $i++) {
            $this->signIn($user->email, 'wrong-pass-'.$i);
        }

        $this->postJson('/api/auth/forgot-password', ['email' => 'forgetful@example.edu'])->assertOk();
        // The code is only in the e-mail; the test reads the hash's row and
        // replaces it with a known one.
        DB::table('auth_otps')->where('email', 'forgetful@example.edu')->update(['otp_hash' => Hash::make('123456')]);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'forgetful@example.edu',
            'otp' => '123456',
            'password' => 'fresh-start-8',
            'password_confirmation' => 'fresh-start-8',
        ])->assertOk();

        $this->bearer($old)->getJson('/api/auth/me')->assertStatus(401);
        $this->signIn($user->email, 'fresh-start-8')->assertOk();
    }

    public function test_the_forgot_password_answer_is_the_same_for_unknown_addresses(): void
    {
        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.edu'])->assertOk()->assertJsonPath('sent', true);
        $this->assertSame(0, DB::table('auth_otps')->count());
    }

    public function test_language_and_theme_follow_the_account(): void
    {
        $user = $this->makeUser('coordinator');
        $token = $this->signIn($user->email)->json('token');

        $this->bearer($token)->putJson('/api/me/preferences', ['locale' => 'en', 'theme' => 'dark'])
            ->assertOk()
            ->assertJson(['locale' => 'en', 'theme' => 'dark']);
        $this->bearer($token)->putJson('/api/me/preferences', ['theme' => 'neon'])->assertStatus(422);

        // With no Accept-Language, the account's language is used.
        $this->bearer($token)->getJson('/api/semesters/not-a-uuid')
            ->assertHeader('Content-Language', 'en');
    }
}
