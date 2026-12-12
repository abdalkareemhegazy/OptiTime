<?php

namespace Tests\Feature\Identity;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use App\Services\Identity\TwoFactorService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

/**
 * A small world for the identity tests: the roles, a faculty with a
 * department, and accounts made on demand. Much faster than the full demo
 * seed, which these tests do not need.
 */
trait IdentityTestHelpers
{
    protected const PASSWORD = 'correct-horse-7';

    protected Faculty $faculty;

    protected Department $department;

    protected function setUpIdentityWorld(): void
    {
        $this->seed(RbacSeeder::class);
        $this->faculty = Faculty::query()->create([
            'code' => 'ENG', 'name_ar' => 'كلية الهندسة', 'name_en' => 'Engineering',
        ]);
        $this->department = Department::query()->create([
            'faculty_id' => $this->faculty->id, 'code' => 'CE', 'name_ar' => 'الهندسة المدنية', 'name_en' => 'Civil engineering',
        ]);
    }

    protected function role(string $code): Role
    {
        return Role::query()->where('code', $code)->firstOrFail();
    }

    /** @param  array<string, mixed>  $attributes */
    protected function makeUser(string $roleCode, array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role_id' => $this->role($roleCode)->id,
            'password_hash' => Hash::make(self::PASSWORD),
        ]);
    }

    /** @param  array<string, string>  $headers */
    protected function signIn(string $identifier, string $password = self::PASSWORD, array $headers = []): TestResponse
    {
        return $this->withHeaders($headers)->postJson('/api/auth/login', [
            'identifier' => $identifier,
            'password' => $password,
        ]);
    }

    protected function bearer(string $token): static
    {
        // The guard remembers the last user it resolved; a new token must be
        // looked up afresh, as it would be in a separate request.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /** The code the account's authenticator would show at a given step. */
    protected function totp(User $user, int $offsetSteps = 0): string
    {
        $service = app(TwoFactorService::class);

        return $service->codeAt((string) $user->fresh()->two_factor_secret, intdiv(time(), 30) + $offsetSteps);
    }

    /** Turns two-factor sign-in on for an account, the way the screens do it. */
    protected function enableTwoFactor(User $user): array
    {
        $token = $this->signIn($user->email)->assertOk()->json('token');
        $secret = $this->bearer($token)->postJson('/api/auth/2fa/setup')->assertOk()->json('secret');
        $code = app(TwoFactorService::class)->codeAt($secret, intdiv(time(), 30));

        $codes = $this->bearer($token)->postJson('/api/auth/2fa/confirm', ['code' => $code])
            ->assertOk()
            ->json('recovery_codes');

        return ['token' => $token, 'recovery_codes' => $codes, 'secret' => $secret];
    }
}
