<?php

namespace App\Actions\Identity;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\SessionService;
use Illuminate\Http\Request;

/**
 * The last step of signing in, after the password and any second factor:
 * a token for this device, the time and address recorded, the trail written.
 */
final class CompleteSignInAction
{
    public function __construct(private readonly SessionService $sessions) {}

    /**
     * @param  string  $method  password | totp | recovery_code
     * @return array<string, mixed>
     */
    public function handle(User $user, Request $request, string $identifier, string $method): array
    {
        $token = $this->sessions->issue($user, $request);

        // Recorded so administrators can see who still uses their account.
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => substr((string) $request->ip(), 0, 45),
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->saveQuietly();

        AttemptLoginAction::recordAttempt($request, $identifier, $user, true);

        AuditLogger::record(
            action: 'auth.login',
            user: $user,
            entity: User::class,
            entityId: $user->id,
            payload: ['email' => $user->email, 'method' => $method],
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );

        return $this->sessions->payload($user, $token->plainTextToken);
    }
}
