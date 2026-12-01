<?php

namespace App\Http\Controllers\Api\Identity;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\AdminGuard;
use App\Services\Identity\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Signing in as somebody else, to see exactly what they see.
 *
 * The session opened this way is marked with who opened it, every entry the
 * trail records during it says so, and a banner in the interface stays up
 * until it is closed. Another administrator, the founding account, an account
 * that is switched off, or oneself can never be the target.
 */
class ImpersonationController extends Controller
{
    public function __construct(private readonly SessionService $sessions) {}

    public function start(Request $request, string $userId): JsonResponse
    {
        $actor = $request->user();
        $current = SessionService::currentToken($actor);
        $target = User::query()->findOrFail($userId);

        $refused = match (true) {
            (bool) $current?->impersonator_id => 'already_impersonating',
            (string) $target->id === (string) $actor->id => 'self',
            (bool) $target->is_protected => 'protected',
            ! $target->statusEnum()->allowsAccess() => 'inactive',
            AdminGuard::isAdministrator($target) => 'administrator',
            default => null,
        };
        if ($refused !== null) {
            throw BusinessRuleException::of('AUTH_IMPERSONATION_NOT_ALLOWED', 403, details: ['reason' => $refused]);
        }

        $token = $this->sessions->issue($target, $request, $actor);

        AuditLogger::record(
            action: 'auth.impersonation_started',
            user: $actor,
            entity: User::class,
            entityId: $target->id,
            payload: ['email' => $target->email, 'full_name' => $target->full_name],
            request: $request,
            subject: (string) ($target->full_name ?: $target->email),
        );

        return response()->json($this->sessions->payload($target, $token->plainTextToken));
    }

    /** Closes the borrowed session and hands the administrator their own back. */
    public function stop(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = SessionService::currentToken($user);
        if (! $current?->impersonator_id) {
            throw BusinessRuleException::of('AUTH_NOT_IMPERSONATING', 409);
        }

        $impersonator = User::query()->find($current->impersonator_id);
        $current->delete();

        AuditLogger::record(
            action: 'auth.impersonation_stopped',
            user: $impersonator,
            entity: User::class,
            entityId: $user->id,
            payload: ['email' => $user->email, 'full_name' => $user->full_name],
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );

        // An administrator switched off in the meantime does not get a session back.
        if (! $impersonator || ! $impersonator->statusEnum()->allowsAccess()) {
            return response()->json(['signed_out' => true]);
        }

        $token = $this->sessions->issue($impersonator, $request);

        return response()->json($this->sessions->payload($impersonator, $token->plainTextToken));
    }
}
