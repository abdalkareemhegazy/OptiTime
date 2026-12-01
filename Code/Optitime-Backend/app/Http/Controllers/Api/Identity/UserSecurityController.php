<?php

namespace App\Http\Controllers\Api\Identity;

use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\AdminGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What an administrator can do about another account's security: lift a
 * lock, send a reset code, end its sessions, clear a lost authenticator, and
 * read its sign-in history and trail.
 */
class UserSecurityController extends Controller
{
    public function unlock(Request $request, string $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);
        if (! $user->isLockedOut() && $user->statusEnum() !== UserStatus::Locked && (int) $user->failed_login_attempts === 0) {
            throw BusinessRuleException::of('USR_NOT_LOCKED', 409);
        }

        $changes = ['failed_login_attempts' => 0, 'locked_until' => null];
        if ($user->statusEnum() === UserStatus::Locked) {
            $changes['status'] = UserStatus::Active->value;
        }
        $user->forceFill($changes)->save();

        $this->audit($request, $user, 'users.unlock');

        return response()->json($this->state($user->fresh()));
    }

    /** E-mails the person a code to choose a new password themselves. */
    public function sendResetCode(Request $request, string $id, AuthController $auth): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        // The message goes out in the language the person reads, not the
        // administrator's.
        $locale = app()->getLocale();
        app()->setLocale(in_array($user->locale, ['ar', 'en'], true) ? $user->locale : $locale);
        try {
            $auth->issueOtp($user->email, 'forgot_password', ['user_id' => (string) $user->id]);
        } finally {
            app()->setLocale($locale);
        }

        $this->audit($request, $user, 'users.password_reset_sent');

        return response()->json(['sent' => true]);
    }

    public function sessions(string $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        return response()->json(SessionController::describe($user, SessionController::tokensOf($user)));
    }

    /** Signs the account out everywhere. */
    public function endSessions(Request $request, string $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);
        if ((string) $user->id === (string) $request->user()->id) {
            throw BusinessRuleException::of('USR_SELF_TARGET', 422);
        }

        $ended = SessionController::tokensQuery($user)->delete();
        $this->audit($request, $user, 'users.sessions_ended', ['count' => $ended]);

        return response()->json(['ended' => $ended]);
    }

    /** For a person who lost their authenticator: they set it up again at next sign-in. */
    public function resetTwoFactor(Request $request, string $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);
        if (! $user->hasTwoFactorEnabled()) {
            throw BusinessRuleException::of('AUTH_2FA_NOT_ENABLED', 409);
        }
        if ((string) $user->id === (string) $request->user()->id) {
            throw BusinessRuleException::of('USR_SELF_TARGET', 422);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        SessionController::tokensQuery($user)->delete();

        $this->audit($request, $user, 'users.two_factor_reset');

        return response()->json($this->state($user->fresh()));
    }

    public function loginAttempts(string $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        return response()->json(
            LoginAttempt::query()
                ->where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(['id', 'identifier', 'ip', 'user_agent', 'succeeded', 'failure_reason', 'created_at'])
        );
    }

    /** What this person did, and what was done to their account. */
    public function auditTrail(string $id): JsonResponse
    {
        $target = User::query()->findOrFail($id);

        return response()->json(
            AuditLog::query()
                ->where(fn ($q) => $q->where('actor_user_id', $target->id)->orWhere('target_id', $target->id))
                ->with('actor:id,full_name,email')
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
        );
    }

    /** @param  array<string, mixed>  $extra */
    private function audit(Request $request, User $user, string $action, array $extra = []): void
    {
        AuditLogger::record(
            action: $action,
            user: $request->user(),
            entity: User::class,
            entityId: $user->id,
            payload: ['email' => $user->email] + $extra,
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );
    }

    /** @return array<string, mixed> */
    private function state(User $user): array
    {
        return [
            'id' => $user->id,
            'status' => $user->status,
            'is_active' => (bool) $user->is_active,
            'failed_login_attempts' => (int) $user->failed_login_attempts,
            'locked_until' => $user->locked_until,
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'is_administrator' => AdminGuard::isAdministrator($user),
        ];
    }
}
