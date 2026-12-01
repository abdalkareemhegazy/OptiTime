<?php

namespace App\Services\Identity;

use App\Exceptions\BusinessRuleException;
use App\Models\PasswordHistory;
use App\Models\User;
use App\Services\System\SettingsService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * What a password must be, and the one place a password is ever set.
 *
 * Every path that changes a password (self-service, forced change on first
 * sign-in, reset by e-mailed code, an administrator setting a temporary one)
 * goes through `apply()`, so the history check and the history itself cannot
 * be skipped by one of them.
 */
final class PasswordPolicy
{
    /** Validation rules for a new password, with its confirmation where asked. */
    public static function rules(bool $confirmed = true): array
    {
        $rules = [
            'required',
            'string',
            'max:191',
            Password::min((int) SettingsService::value('security.password_min_length'))->letters()->numbers(),
        ];
        if ($confirmed) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }

    /**
     * Refuses a password the account used recently (its current one included).
     *
     * @throws BusinessRuleException AUTH_PASSWORD_REUSED
     */
    public function assertNotReused(User $user, string $plain): void
    {
        $keep = (int) SettingsService::value('security.password_history');
        $recent = ($keep > 0
            ? PasswordHistory::query()
                ->where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->limit($keep)
                ->pluck('password_hash')
            : collect())
            ->push($user->password_hash)
            ->filter();

        foreach ($recent as $hash) {
            if (Hash::check($plain, (string) $hash)) {
                throw BusinessRuleException::of(
                    'AUTH_PASSWORD_REUSED',
                    422,
                    errors: ['password' => [BusinessRuleException::messageFor('AUTH_PASSWORD_REUSED')]],
                );
            }
        }
    }

    /**
     * Sets a new password: checks the history, stores the hash, and says
     * whether it must be changed again at the next sign-in. The model records
     * it in the history (see User::booted).
     */
    public function apply(User $user, string $plain, bool $mustChange = false, bool $checkHistory = true): void
    {
        if ($checkHistory && $user->exists) {
            $this->assertNotReused($user, $plain);
        }

        $user->forceFill([
            'password_hash' => Hash::make($plain),
            'password_updated_at' => now(),
            'must_change_password' => $mustChange,
        ])->save();
    }
}
