<?php

namespace App\Actions\Identity;

use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\LoginAttempt;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\PermissionResolver;
use App\Services\Identity\SessionService;
use App\Services\System\MaintenanceMode;
use App\Services\System\SettingsService;
use App\Support\Identity\EmployeeNumbers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The first step of signing in: who is this, and is the password right.
 *
 * A person may sign in with their e-mail, their university number or their
 * employee number. Wrong passwords are counted per account and lock it for a
 * while once they reach the limit; every attempt, good or bad, is written to
 * `login_attempts`. An account with two-factor sign-in gets a short-lived
 * challenge instead of a token.
 */
final class AttemptLoginAction
{
    public function __construct(private readonly CompleteSignInAction $complete) {}

    /**
     * @return array<string, mixed> the signed-in session, or a two-factor challenge
     */
    public function handle(Request $request, string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        $user = self::findByIdentifier($identifier);

        if (! $user) {
            $this->fail($request, $identifier, null, 'invalid_credentials', str_contains($identifier, '@') ? 'unknown_email' : 'unknown_identifier');
            throw BusinessRuleException::of('AUTH_INVALID_CREDENTIALS', 401);
        }

        $this->releaseExpiredLock($user);

        if ($user->isLockedOut()) {
            $this->fail($request, $identifier, $user, 'locked');
            throw $this->lockedException($user);
        }

        if (! Hash::check($password, (string) $user->password_hash)) {
            $this->countFailure($user);
            $this->fail($request, $identifier, $user, 'invalid_credentials', 'wrong_password');

            if ($user->isLockedOut()) {
                AuditLogger::record(
                    action: 'auth.account_locked',
                    user: $user,
                    entity: User::class,
                    entityId: $user->id,
                    payload: ['email' => $user->email, 'minutes' => self::lockoutMinutes()],
                    request: $request,
                    subject: (string) ($user->full_name ?: $user->email),
                );
                throw $this->lockedException($user);
            }

            throw BusinessRuleException::of('AUTH_INVALID_CREDENTIALS', 401, details: [
                'attempts_left' => max(0, self::maxAttempts() - (int) $user->failed_login_attempts),
            ]);
        }

        if (! $user->statusEnum()->allowsAccess()) {
            $this->fail($request, $identifier, $user, 'inactive', 'account_inactive');
            throw BusinessRuleException::of('AUTH_ACCOUNT_INACTIVE', 403);
        }

        // A role that is switched off grants nothing, so an account whose every
        // role is off has nothing it could do once signed in.
        if (PermissionResolver::for($user)->assignments()->isEmpty()) {
            $this->fail($request, $identifier, $user, 'inactive', 'role_inactive');
            throw BusinessRuleException::of('AUTH_ROLE_INACTIVE', 403);
        }

        // While the system is closed for maintenance only the people doing the
        // maintenance get in; the password was right, so say why, not "wrong".
        $maintenance = MaintenanceMode::instance();
        if ($maintenance->isActive() && ! $maintenance->canBypass($user)) {
            $this->fail($request, $identifier, $user, 'maintenance');
            $state = $maintenance->state();
            throw BusinessRuleException::of('GEN_MAINTENANCE', 503, details: [
                'ends_at' => $state['ends_at'],
                'message_ar' => $state['message_ar'],
                'message_en' => $state['message_en'],
            ]);
        }

        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->saveQuietly();

        if ($user->hasTwoFactorEnabled()) {
            return $this->challenge($user, $identifier);
        }

        return $this->complete->handle($user, $request, $identifier, 'password');
    }

    /** E-mail, university number or employee number → the account. */
    public static function findByIdentifier(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return User::query()->where('email', strtolower($identifier))->first();
        }

        $user = User::query()->where('username', $identifier)->first();
        if ($user) {
            return $user;
        }

        // A teacher or any other employee, by the number on their account;
        // typed in any case, it is kept in capitals.
        $user = User::query()->where('employee_number', EmployeeNumbers::normalize($identifier))->first();
        if ($user) {
            return $user;
        }

        // A student whose number was never copied into the username.
        $studentUserId = Student::query()->where('university_number', $identifier)->value('user_id');

        return $studentUserId ? User::query()->find($studentUserId) : null;
    }

    /** @return array<string, mixed> */
    private function challenge(User $user, string $identifier): array
    {
        $token = Str::random(64);
        $minutes = max(1, (int) SettingsService::value('security.two_factor_challenge_minutes'));

        Cache::put(self::challengeKey($token), [
            'user_id' => $user->id,
            'identifier' => $identifier,
            'attempts' => 0,
        ], now()->addMinutes($minutes));

        return [
            'requires_2fa' => true,
            'challenge_token' => $token,
            'expires_in' => $minutes * 60,
        ];
    }

    public static function challengeKey(string $token): string
    {
        return 'two-factor:challenge:'.hash('sha256', $token);
    }

    private function countFailure(User $user): void
    {
        $failures = (int) $user->failed_login_attempts + 1;
        $changes = ['failed_login_attempts' => $failures];

        if ($failures >= self::maxAttempts()) {
            $changes['locked_until'] = now()->addMinutes(self::lockoutMinutes());
            if ($user->statusEnum() === UserStatus::Active) {
                $changes['status'] = UserStatus::Locked->value;
            }
        }

        $user->forceFill($changes)->save();
    }

    /** A lock that has run out is lifted by the next attempt, not by a job. */
    private function releaseExpiredLock(User $user): void
    {
        if ($user->locked_until !== null && ! $user->isLockedOut()) {
            $changes = ['locked_until' => null, 'failed_login_attempts' => 0];
            if ($user->statusEnum() === UserStatus::Locked) {
                $changes['status'] = UserStatus::Active->value;
            }
            $user->forceFill($changes)->save();
        }
    }

    private function lockedException(User $user): BusinessRuleException
    {
        $seconds = max(1, (int) now()->diffInSeconds($user->locked_until, false));

        return BusinessRuleException::of(
            'AUTH_ACCOUNT_LOCKED',
            423,
            ['minutes' => (int) ceil($seconds / 60)],
            ['retry_after' => $seconds, 'locked_until' => $user->locked_until?->toIso8601String()],
            headers: ['Retry-After' => (string) $seconds],
        );
    }

    /**
     * @param  string  $reason  the plan's vocabulary for `login_attempts`
     *                          (invalid_credentials | locked | inactive | 2fa_failed)
     * @param  string|null  $detail  the finer reason the audit trail has always
     *                               given (wrong_password, unknown_email, …)
     */
    private function fail(Request $request, string $identifier, ?User $user, string $reason, ?string $detail = null): void
    {
        self::recordAttempt($request, $identifier, $user, false, $reason);

        // Signing in was once not recorded at all, so a run of failed attempts
        // left no trace anywhere an administrator could see it.
        AuditLogger::record(
            action: 'auth.login_failed',
            user: $user,
            entity: User::class,
            entityId: $user?->id,
            payload: ['email' => $user?->email ?? $identifier, 'reason' => $detail ?? $reason],
            request: $request,
            subject: $user?->email ?? $identifier,
        );
    }

    public static function recordAttempt(Request $request, string $identifier, ?User $user, bool $succeeded, ?string $reason = null): void
    {
        LoginAttempt::query()->create([
            'identifier' => Str::limit($identifier, 191, ''),
            'user_id' => $user?->id,
            'ip' => Str::limit((string) $request->ip(), 45, ''),
            'user_agent' => SessionService::headerText($request->userAgent(), 255),
            'succeeded' => $succeeded,
            'failure_reason' => $reason,
        ]);
    }

    public static function maxAttempts(): int
    {
        return max(1, (int) SettingsService::value('security.max_login_attempts'));
    }

    public static function lockoutMinutes(): int
    {
        return max(1, (int) SettingsService::value('security.lockout_minutes'));
    }
}
