<?php

namespace Tests\Feature\System;

use App\Models\User;
use Tests\Feature\Identity\IdentityTestHelpers;

/** Accounts for the system tests: an administrator, confirmed or not, and others. */
trait SystemTestHelpers
{
    use IdentityTestHelpers;

    protected User $admin;

    protected function setUpSystemWorld(): void
    {
        $this->setUpIdentityWorld();
        $this->admin = $this->makeUser('admin', ['email' => 'root@example.edu']);
    }

    /** A signed-in administrator's token; confirmed a moment ago when asked. */
    protected function adminToken(bool $steppedUp = false): string
    {
        $token = $this->signIn($this->admin->email)->assertOk()->json('token');
        if ($steppedUp) {
            $this->bearer($token)->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();
        }

        return $token;
    }

    protected function tokenFor(string $roleCode, array $attributes = []): string
    {
        $user = $this->makeUser($roleCode, $attributes);

        return $this->signIn($user->email)->assertOk()->json('token');
    }
}
