<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use App\Services\Identity\SessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive actions ask the person to confirm who they are first.
 *
 * Confirming (`POST /auth/step-up`, with a two-factor code, or the password
 * when two-factor sign-in is off) opens a short window on this device only.
 * The interface answers AUTH_STEP_UP_REQUIRED with a confirmation dialog and
 * repeats the request.
 */
class EnsureStepUpVerified
{
    public function __construct(private readonly SessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $this->sessions->hasSteppedUp($user)) {
            throw BusinessRuleException::of('AUTH_STEP_UP_REQUIRED', 403, details: [
                'method' => $user->hasTwoFactorEnabled() ? 'two_factor' : 'password',
            ]);
        }

        return $next($request);
    }
}
